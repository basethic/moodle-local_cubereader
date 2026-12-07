<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/restore_cubereader_stepslib.php');
class restore_cubereader_activity_task extends restore_activity_task {
    protected function define_my_settings() {}
    protected function define_my_steps() {
        $this->add_step(new restore_cubereader_activity_structure_step('cubereader_structure', 'cubereader.xml'));
    }
    public static function define_decode_contents() {
        return [new restore_decode_content('cubereader', ['intro', 'content'], 'cubereader')];
    }
    public static function define_decode_rules() {
        return [new restore_decode_rule('CUBEREADERVIEWBYID', '/mod/cubereader/view.php?id=$1', 'course_module'),
            new restore_decode_rule('CUBEREADERINDEX', '/mod/cubereader/index.php?id=$1', 'course')];
    }
    public static function define_restore_log_rules() { return []; }
    public static function define_restore_log_rules_for_course() { return []; }
}
