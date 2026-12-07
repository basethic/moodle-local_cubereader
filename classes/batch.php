<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();

/** Guarded, idempotent creation of HIDDEN CubeReader course activities from plain-text JSON stories. */
final class batch {
    public const MAX_ITEMS = 25;
    public const MAX_BYTES = 450000;

    /** Parse user supplied data, without creating or editing any Moodle records. */
    public static function decode(string $json): array {
        if (strlen($json) > self::MAX_BYTES || trim($json) === '') {
            throw new \InvalidArgumentException('The JSON file is empty or larger than 450 KB.');
        }
        try {
            $data = json_decode($json, true, 20, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Invalid JSON syntax.');
        }
        if (!is_array($data) || array_diff(array_keys($data), ['version','stories']) || count($data) !== 2 || ($data['version'] ?? null) !== 1
                || !is_array($data['stories']) || !array_is_list($data['stories'])
                || count($data['stories']) < 1 || count($data['stories']) > self::MAX_ITEMS) {
            throw new \InvalidArgumentException('Expected {"version":1,"stories":[...]}, containing 1–25 stories.');
        }
        $result = []; $keys = [];
        foreach ($data['stories'] as $index => $raw) {
            $n = $index + 1;
            if (!is_array($raw) || array_diff(array_keys($raw), ['key','name','section','cefr','voice','text'])
                    || !isset($raw['key'],$raw['name'],$raw['section'],$raw['cefr'],$raw['voice'],$raw['text'])) {
                throw new \InvalidArgumentException("Story {$n}: required fields are key, name, section, cefr, voice, text.");
            }
            foreach (['key','name','cefr','voice','text'] as $field) {
                if (!is_string($raw[$field])) { throw new \InvalidArgumentException("Story {$n}: {$field} must be text."); }
            }
            $key = $raw['key'];
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,79}$/D', $key) || isset($keys[$key])) {
                throw new \InvalidArgumentException("Story {$n}: key must be unique, 2–80 lower-case letters, digits, - or _.");
            }
            $keys[$key] = true;
            if (!is_int($raw['section']) || $raw['section'] < 0 || $raw['section'] > 30) {
                throw new \InvalidArgumentException("Story {$n}: section must be an integer from 0 to 30.");
            }
            $name = trim($raw['name']);
            if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 180 || $name !== strip_tags($name)) {
                throw new \InvalidArgumentException("Story {$n}: name must be plain text, 2–180 characters.");
            }
            if (!in_array($raw['cefr'], ['A1','A2','B1','B2'], true)
                    || !in_array($raw['voice'], language::profile('en','bg')['voices'], true)) {
                throw new \InvalidArgumentException("Story {$n}: invalid CEFR or British English voice.");
            }
            $text = trim(str_replace(["\r\n", "\r"], "\n", $raw['text']));
            if (mb_strlen($text, 'UTF-8') < 35 || mb_strlen($text, 'UTF-8') > 20000) {
                throw new \InvalidArgumentException("Story {$n}: text must contain 35–20,000 characters.");
            }
            $html = self::story_html($text);
            // Use the exact live tokenizer and settings, before any course mutation.
            try {
                $manifest = source::from_html($html, $raw['cefr'], 'en-GB', 'en', 'bg');
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException("Story {$n}: unsupported text or token count.");
            }
            $result[] = ['key' => $key, 'name' => $name, 'section' => $raw['section'],
                'cefr' => $raw['cefr'], 'voice' => $raw['voice'], 'html' => $html,
                'sourcehash' => $manifest['sourcehash'], 'words' => count($manifest['tokens']),
                'expressions' => count(preparation::expressions($manifest))];
        }
        return $result;
    }

    /** Escapes imported text so JSON cannot insert active HTML, embedded files or scripts. */
    public static function story_html(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $parts = preg_split('/\n\s*\n/u', $text);
        $paragraphs = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') { $paragraphs[] = '<p>' . nl2br(s($part), false) . '</p>'; }
        }
        return '<div class="cube-reader" lang="en">' . implode("\n", $paragraphs) . '</div>';
    }

    /** Reject mismatched reuse of the same stable key, without changing an old exercise. */
    public static function preview(array $stories, int $courseid): array {
        global $DB;
        $result = [];
        foreach ($stories as $story) {
            $row = $DB->get_record('local_cubereader_batchitem',
                ['courseid' => $courseid, 'itemkey' => $story['key']]);
            $status = 'new';
            if ($row) {
                $cm = $DB->get_record('course_modules', ['id' => $row->cmid]);
                $activity = $cm ? $DB->get_record('cubereader', ['id' => $cm->instance, 'course' => $courseid]) : false;
                $section = $cm ? $DB->get_record('course_sections', ['id' => $cm->section, 'course' => $courseid]) : false;
                $currenthash = '';
                if ($activity) {
                    try {
                        $now = source::from_html($activity->content, $activity->cefr, $activity->accent,
                            $activity->sourcelang, $activity->targetlang);
                        $currenthash = $now['sourcehash'];
                    } catch (\Throwable $e) {
                        $currenthash = '';
                    }
                }
                if (!$cm || !$activity || !$section || (int)$section->section !== $story['section'] || $cm->deletioninprogress
                        || !hash_equals($story['sourcehash'], $row->sourcehash)
                        || !hash_equals($story['sourcehash'], $currenthash)
                        || $activity->name !== $story['name'] || $activity->voice !== $story['voice']
                        || $activity->cefr !== $story['cefr']) {
                    $status = 'conflict';
                } else {
                    $status = 'exists';
                }
            }
            $result[] = $story + ['status' => $status, 'cmid' => $row->cmid ?? 0];
        }
        return $result;
    }

    /** One transaction per activity; existing keys are never overwritten. */
    public static function import(array $stories, \stdClass $course, int $actorid): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:manageactivities', $context);
        require_capability('mod/cubereader:addinstance', $context);
        $lock = \core\lock\lock_config::get_lock_factory('local_cubereader')
            ->get_lock('batch-import-' . $course->id, 10);
        if (!$lock) { throw new \moodle_exception('pending', 'local_cubereader'); }
        try {
            $plan = self::preview($stories, $course->id);
            foreach ($plan as $row) {
                if ($row['status'] === 'conflict') {
                    throw new \InvalidArgumentException('Existing key "' . $row['key']
                        . '" differs from the imported story. Nothing was imported.');
                }
            }
            $module = $DB->get_record('modules', ['name' => 'cubereader'], '*', MUST_EXIST);
            $created = []; $skipped = [];
            foreach ($plan as $row) {
                if ($row['status'] === 'exists') { $skipped[] = $row['key']; continue; }
                // Must happen within the lock; create course sections only when needed.
                course_create_sections_if_missing($course, $row['section']);
                $info = (object)['modulename' => 'cubereader', 'module' => $module->id,
                    'course' => $course->id, 'section' => $row['section'], 'visible' => 0,
                    'visibleoncoursepage' => 1, 'name' => $row['name'], 'intro' => '',
                    'introformat' => FORMAT_HTML, 'content' => $row['html'], 'contentformat' => FORMAT_HTML,
                    'sourcelang' => 'en', 'targetlang' => 'bg', 'cefr' => $row['cefr'],
                    'accent' => 'en-GB', 'voice' => $row['voice'], 'enabled' => 1,
                    'allowlive' => 0, 'approvedonly' => 0, 'groupmode' => 0, 'groupingid' => 0,
                    'completion' => 0, 'showdescription' => 0, 'add' => 'cubereader'];
                $transaction = $DB->start_delegated_transaction();
                $saved = add_moduleinfo($info, $course);
                $cmid = (int)$saved->coursemodule;
                $DB->insert_record('local_cubereader_batchitem', (object)[
                    'courseid' => $course->id, 'itemkey' => $row['key'], 'cmid' => $cmid,
                    'sourcehash' => $row['sourcehash'], 'status' => 'imported',
                    'userid' => $actorid, 'lasterror' => '', 'timecreated' => time(), 'timemodified' => time(),
                ]);
                $transaction->allow_commit();
                $created[] = ['key' => $row['key'], 'cmid' => $cmid];
            }
            return ['created' => $created, 'skipped' => $skipped];
        } finally { $lock->release(); }
    }

    /** Build a manifest without require_login, for a trusted Moodle ad-hoc task only. */
    public static function worker_manifest(\stdClass $item): array {
        global $DB;
        $cm = $DB->get_record('course_modules', ['id' => $item->cmid, 'course' => $item->courseid], '*', MUST_EXIST);
        $module = $DB->get_record('modules', ['id' => $cm->module], '*', MUST_EXIST);
        if ($module->name !== 'cubereader' || !empty($cm->deletioninprogress)) {
            throw new \InvalidArgumentException('Batch activity is missing or is being deleted.');
        }
        $data = $DB->get_record('cubereader', ['id' => $cm->instance, 'course' => $item->courseid], '*', MUST_EXIST);
        $manifest = source::from_html($data->content, $data->cefr, $data->accent, $data->sourcelang, $data->targetlang);
        if (!hash_equals($item->sourcehash, $manifest['sourcehash'])) {
            throw new \InvalidArgumentException('Story was edited after batch import; review it before restarting preparation.');
        }
        return $manifest + ['cmid' => (int)$item->cmid, 'voice' => $data->voice,
            'approvedonly' => (bool)$data->approvedonly, 'allowlive' => (bool)$data->allowlive,
            'canmanage' => true, 'modname' => 'cubereader'];
    }

    /** Computed readiness, not an unverified optimistic flag from a task. */
    public static function readiness(\stdClass $item): array {
        global $DB;
        try {
            $manifest = self::worker_manifest($item);
            $entries = $DB->get_records('local_cubereader_entry',
                ['cmid' => $item->cmid, 'sourcehash' => $manifest['sourcehash']]);
            $state = preparation::state($manifest, $entries, provider::fingerprint(provider::profile()));
            $keys = audio::present_keys((int)$item->cmid);
            $needed = [];
            foreach ($entries as $entry) {
                if (empty($entry->reviewed) && !hash_equals($entry->providerhash,
                        provider::fingerprint(provider::profile()))) { continue; }
                $card = json_decode($entry->payload, true, 16, JSON_THROW_ON_ERROR);
                $needed[audio::key($manifest, $card)] = true;
            }
            $voiced = count(array_intersect_key($needed, $keys));
            $context = \context_module::instance($item->cmid);
            $narration = (bool)\mod_cubereader\activity::media($context, 'narration');
            return ['valid' => true, 'total' => $state['total'], 'cards' => $state['prepared'],
                'missing' => count($state['missing']) + count($state['missingphrases']),
                'audio' => $voiced, 'needed_audio' => count($needed), 'narration' => $narration,
                'ready' => !$state['missing'] && !$state['missingphrases'] && count($needed) === $voiced && $narration,
                'cardsready' => !$state['missing'] && !$state['missingphrases']];
        } catch (\Throwable $e) {
            return ['valid' => false, 'error' => 'Story changed, removed or unsupported. Open its editor to resolve.',
                'total' => 0, 'cards' => 0, 'missing' => 0, 'audio' => 0, 'needed_audio' => 0, 'narration' => false,
                'ready' => false, 'cardsready' => false];
        }
    }

    /** Explicitly adopt an intentionally edited story into the tracking registry. Never changes the activity. */
    public static function adopt(int $courseid, int $itemid): void {
        global $DB;
        $item = $DB->get_record('local_cubereader_batchitem',
            ['id' => $itemid, 'courseid' => $courseid], '*', MUST_EXIST);
        $cm = $DB->get_record('course_modules', ['id' => $item->cmid, 'course' => $courseid], '*', MUST_EXIST);
        $module = $DB->get_record('modules', ['id' => $cm->module], '*', MUST_EXIST);
        if ($module->name !== 'cubereader' || !empty($cm->deletioninprogress)) {
            throw new \InvalidArgumentException('Cannot adopt a deleted or non-CubeReader activity.');
        }
        $activity = $DB->get_record('cubereader', ['id' => $cm->instance, 'course' => $courseid], '*', MUST_EXIST);
        $manifest = source::from_html($activity->content, $activity->cefr, $activity->accent,
            $activity->sourcelang, $activity->targetlang);
        $DB->update_record('local_cubereader_batchitem', (object)[
            'id' => $itemid, 'sourcehash' => $manifest['sourcehash'], 'status' => 'imported',
            'lasterror' => '', 'timemodified' => time()]);
    }

    /** Queues a single-course bounded background worker. Cron must be enabled separately by admin. */
    public static function queue(int $courseid): int {
        global $DB;
        if (!(int)util::config('batchbackground', 0)) {
            throw new \InvalidArgumentException('Background preparation is disabled in CubeReader site settings.');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_cubereader')
            ->get_lock('batch-queue-' . $courseid, 10);
        if (!$lock) { throw new \moodle_exception('pending', 'local_cubereader'); }
        try {
            $rows = $DB->get_records('local_cubereader_batchitem', ['courseid' => $courseid], 'id ASC');
            $queued = 0;
            foreach ($rows as $item) {
                if (in_array($item->status, ['queued', 'processing', 'complete'], true)) { continue; }
                $ready = self::readiness($item);
                if (!$ready['valid'] || $ready['cardsready']) { continue; }
                $DB->update_record('local_cubereader_batchitem', (object)[
                    'id' => $item->id, 'status' => 'queued', 'lasterror' => '', 'timemodified' => time()]);
                $queued++;
            }
            if ($DB->record_exists('local_cubereader_batchitem', ['courseid' => $courseid, 'status' => 'queued'])) {
                self::schedule($courseid);
            }
            return $queued;
        } finally { $lock->release(); }
    }

    public static function schedule(int $courseid, int $delay = 0, bool $dedupe = true): void {
        $task = new \local_cubereader\task\prepare_batch();
        $task->set_custom_data(['courseid' => $courseid]);
        if ($delay) { $task->set_next_run_time(time() + $delay); }
        // Serialised via generation lock; the worker schedules exactly one successor.
        \core\task\manager::queue_adhoc_task($task, $dedupe);
    }
}
