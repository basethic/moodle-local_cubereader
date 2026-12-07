<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class observer {
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        saved_words::remove_module((int)$event->objectid);
        foreach (['entry', 'audio', 'page', 'batchitem'] as $suffix) {
            $DB->delete_records('local_cubereader_' . $suffix, ['cmid' => $event->objectid]);
        }
    }
}
