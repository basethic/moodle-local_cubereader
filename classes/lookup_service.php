<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class lookup_service {
    public static function run(int $cmid, string $sourcehash, int $start, int $end, int $requestid): array {
        global $DB;
        $manifest = source::load($cmid);
        if (!hash_equals($manifest['sourcehash'], $sourcehash)) {
            throw new \moodle_exception('sourcechanged', 'local_cubereader');
        }
        $target = source::target($manifest, $start, $end);
        $key = source::cachekey($manifest, $start, $end);
        $profile = provider::profile();
        $profilehash = provider::fingerprint($profile);
        $find = static function() use ($DB, $cmid, $key, $profilehash) {
            $entry = $DB->get_record('local_cubereader_entry', ['cmid' => $cmid, 'cachekey' => $key]);
            return $entry && ($entry->reviewed || hash_equals($entry->providerhash, $profilehash)) ? $entry : false;
        };
        if ($entry = $find()) {
            return self::response($entry, $manifest, $requestid, true);
        }
        // Learners in editorial mode never trigger generation or see AI drafts.
        if (!empty($manifest['approvedonly']) && !$manifest['canmanage']) {
            return ['status' => 'notprepared', 'payload' => '', 'cached' => false, 'requestid' => $requestid];
        }
        if (!$manifest['allowlive'] && !$manifest['canmanage']) {
            return ['status' => 'notprepared', 'payload' => '', 'cached' => false, 'requestid' => $requestid];
        }
        // Read-only requests should never hold the user's session while waiting on a provider.
        \core\session\manager::write_close();
        $factory = \core\lock\lock_config::get_lock_factory('local_cubereader');
        // One generation at a time per installation protects small Moodle hosting plans.
        $lock = $factory->get_lock('generation', 0);
        if (!$lock) {
            return ['status' => 'pending', 'payload' => '', 'cached' => false, 'requestid' => $requestid];
        }
        try {
            if ($entry = $find()) {
                return self::response($entry, $manifest, $requestid, true);
            }
            self::reserve_quota($manifest['canmanage']);
            $card = provider::generate($target, $profile);
            // A teacher may have edited the Page while the HTTP request was in flight.
            $latest = source::load($cmid);
            if (!hash_equals($latest['sourcehash'], $sourcehash)) {
                throw new \moodle_exception('sourcechanged', 'local_cubereader');
            }
            $manifest = $latest;
            $entry = self::store($manifest, $start, $end, $card, false, $profilehash);
            return self::response($entry, $manifest, $requestid, false);
        } finally {
            $lock->release();
        }
    }
    public static function reserve_quota(bool $editor = false, ?int $actorid = null): void {
        global $DB, $USER;
        $now = time();
        $actorid = $actorid ?? (int)$USER->id;
        $hour = (int)floor($now / 3600);
        $day = (int)floor($now / DAYSECS);
        $userlimit = (int)util::config($editor ? 'teacherhourlylimit' : 'hourlylimit', $editor ? 400 : 40);
        $specs = [[$actorid, 'hour:' . $actorid . ':' . $hour, $userlimit, ($hour + 1) * 3600],
            [0, 'day:' . $day, (int)util::config('dailylimit', 2000), ($day + 1) * DAYSECS]];
        $records = [];
        foreach ($specs as [$userid, $name, $limit, $expires]) {
            $key = hash('sha256', $name);
            $record = $DB->get_record('local_cubereader_limit', ['bucketkey' => $key]);
            if ($limit < 1 || ($record && $record->hits >= $limit)) {
                throw new \moodle_exception('quota', 'local_cubereader');
            }
            $records[] = [$record, $key, $userid, $expires];
        }
        // Also expire counters during active use when scheduled cleanup has not run.
        $DB->delete_records_select('local_cubereader_limit', 'expires < :now', ['now' => $now]);
        // Called only while holding the global generation lock; attempts include failed HTTP calls.
        foreach ($records as [$record, $key, $userid, $expires]) {
            if ($record) {
                $DB->set_field('local_cubereader_limit', 'hits', $record->hits + 1, ['id' => $record->id]);
            } else {
                $DB->insert_record('local_cubereader_limit', (object)['bucketkey' => $key, 'userid' => $userid,
                    'hits' => 1, 'expires' => $expires]);
            }
        }
    }
    public static function store(array $manifest, int $start, int $end, array $card, bool $reviewed,
            string $profilehash = '', int $editor = 0): \stdClass {
        global $DB;
        $key = source::cachekey($manifest, $start, $end);
        $existing = $DB->get_record('local_cubereader_entry', ['cmid' => $manifest['cmid'], 'cachekey' => $key]);
        // Generation may never overwrite a teacher correction saved during the network wait.
        if ($existing && $existing->reviewed && !$reviewed) {
            return $existing;
        }
        $record = (object)['cmid' => $manifest['cmid'], 'sourcehash' => $manifest['sourcehash'],
            'cachekey' => $key, 'unitstart' => $start, 'unitend' => $end, 'payload' => util::json($card),
            'providerhash' => $profilehash, 'reviewed' => (int)$reviewed, 'usermodified' => $editor,
            'timemodified' => time()];
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_cubereader_entry', $record);
        } else {
            $record->timecreated = time();
            $record->id = $DB->insert_record('local_cubereader_entry', $record);
        }
        return $record;
    }
    public static function response(\stdClass $entry, array $manifest, int $requestid, bool $cached): array {
        if (!empty($manifest['approvedonly']) && empty($manifest['canmanage']) && !$entry->reviewed) {
            return ['status' => 'notprepared', 'payload' => '', 'cached' => $cached, 'requestid' => $requestid];
        }
        $card = json_decode($entry->payload, true, 16, JSON_THROW_ON_ERROR);
        $card['audio_url'] = audio::url($manifest, $card);
        $card['reviewed'] = (bool)$entry->reviewed;
        if (!empty($manifest['canmanage'])) {
            $card['edit_url'] = (new \moodle_url('/local/cubereader/edit.php', ['id' => $entry->id]))->out(false);
        }
        return ['status' => 'ready', 'payload' => util::json($card), 'cached' => $cached, 'requestid' => $requestid];
    }
}
