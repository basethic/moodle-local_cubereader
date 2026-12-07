<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\task;
defined('MOODLE_INTERNAL') || die();

/** Safe ad-hoc background card preparation, one small slice at a time. */
final class prepare_batch extends \core\task\adhoc_task {
    public function execute(): void {
        global $DB;
        if (!(int)\local_cubereader\util::config('batchbackground', 0)) { return; }
        $courseid = (int)($this->get_custom_data()->courseid ?? 0);
        if ($courseid < 1) { return; }
        $factory = \core\lock\lock_config::get_lock_factory('local_cubereader');
        $lock = $factory->get_lock('batch-worker-' . $courseid, 0);
        if (!$lock) { return; } // Another worker owns the course queue.
        $continue = false;
        try {
            $items = $DB->get_records_select('local_cubereader_batchitem',
                'courseid = :courseid AND (status = :queued OR status = :processing)',
                ['courseid' => $courseid, 'queued' => 'queued', 'processing' => 'processing'],
                'id ASC', '*', 0, 1);
            if (!$items) { return; }
            $item = reset($items);
            $generationlock = $factory->get_lock('generation', 0);
            if (!$generationlock) {
                $continue = true;
                return;
            }
            try {
                $DB->update_record('local_cubereader_batchitem', (object)[
                    'id' => $item->id, 'status' => 'processing', 'timemodified' => time()]);
                $manifest = \local_cubereader\batch::worker_manifest($item);
                $profile = \local_cubereader\provider::profile();
                $hash = \local_cubereader\provider::fingerprint($profile);
                $entries = $DB->get_records('local_cubereader_entry',
                    ['cmid' => $item->cmid, 'sourcehash' => $manifest['sourcehash']]);
                $state = \local_cubereader\preparation::state($manifest, $entries, $hash);
                $targets = [];
                foreach ($state['missing'] as $wordindex) { $targets[] = [$wordindex, $wordindex]; }
                foreach ($state['missingphrases'] as $phrase) { $targets[] = [$phrase['start'], $phrase['end']]; }
                $batchsize = max(1, min(4, (int)\local_cubereader\util::config('batchperrun', 2)));
                foreach (array_slice($targets, 0, $batchsize) as [$start, $end]) {
                    // Count all attempts under the same site-wide quota as manual authoring.
                    \local_cubereader\lookup_service::reserve_quota(true, (int)$item->userid);
                    $target = \local_cubereader\source::target($manifest, $start, $end);
                    $card = \local_cubereader\provider::generate($target, $profile);
                    // AI may have been running while a teacher edited the source.
                    \local_cubereader\batch::worker_manifest($item);
                    \local_cubereader\lookup_service::store($manifest, $start, $end, $card, false, $hash);
                }
                if (count($targets) <= $batchsize) {
                    $DB->update_record('local_cubereader_batchitem', (object)[
                        'id' => $item->id, 'status' => 'cards_ready', 'lasterror' => '', 'timemodified' => time()]);
                }
            } catch (\Throwable $e) {
                $reason = $e instanceof \moodle_exception ? $e->errorcode : 'source_changed_or_generation_failed';
                mtrace('CubeReader batch item ' . $item->id . ' paused: ' . $reason);
                $DB->update_record('local_cubereader_batchitem', (object)[
                    'id' => $item->id, 'status' => 'blocked', 'lasterror' => substr($reason, 0, 100),
                    'timemodified' => time()]);
            } finally {
                $generationlock->release();
            }
            $continue = $DB->record_exists_select('local_cubereader_batchitem',
                'courseid = :courseid AND (status = :queued OR status = :processing)',
                ['courseid' => $courseid, 'queued' => 'queued', 'processing' => 'processing']);
        } finally {
            $lock->release();
            if ($continue && (int)\local_cubereader\util::config('batchbackground', 0)) {
                // Deliberate cooldown to protect smaller hosts. No concurrent API storm.
                \local_cubereader\batch::schedule($courseid, 45, false);
            }
        }
    }
}
