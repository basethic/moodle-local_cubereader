<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
class backup_cubereader_activity_structure_step extends backup_activity_structure_step {
    protected function define_structure() {
        $reader = new backup_nested_element('cubereader', ['id'], ['name', 'intro', 'introformat', 'content',
            'contentformat', 'sourcelang', 'targetlang', 'cefr', 'accent', 'voice', 'enabled', 'allowlive',
            'approvedonly', 'timecreated', 'timemodified']);
        $reader->set_source_table('cubereader', ['id' => backup::VAR_ACTIVITYID]);
        foreach (['intro', 'content', 'narration', 'cover'] as $area) { $reader->annotate_files('mod_cubereader', $area, null); }
        return $this->prepare_activity_structure($reader);
    }
}
