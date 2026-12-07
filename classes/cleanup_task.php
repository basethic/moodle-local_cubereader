<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class cleanup_task extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('cleanup', 'local_cubereader');
    }
    public function execute(): void {
        global $DB;
        $DB->delete_records_select('local_cubereader_limit', 'expires < :now', ['now' => time()]);
    }
}
