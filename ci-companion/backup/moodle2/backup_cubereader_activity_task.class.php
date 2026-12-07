<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/backup_cubereader_stepslib.php');
class backup_cubereader_activity_task extends backup_activity_task {
    protected function define_my_settings() {}
    protected function define_my_steps() {
        $this->add_step(new backup_cubereader_activity_structure_step('cubereader_structure', 'cubereader.xml'));
    }
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace('/(' . $base . '\/mod\/cubereader\/view.php\?id=)([0-9]+)/', '$@CUBEREADERVIEWBYID*$2@$', $content);
        return preg_replace('/(' . $base . '\/mod\/cubereader\/index.php\?id=)([0-9]+)/', '$@CUBEREADERINDEX*$2@$', $content);
    }
}
