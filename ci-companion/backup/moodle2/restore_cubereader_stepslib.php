<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
class restore_cubereader_activity_structure_step extends restore_activity_structure_step {
    protected function define_structure() {
        return $this->prepare_activity_structure([new restore_path_element('cubereader', '/activity/cubereader')]);
    }
    protected function process_cubereader($data) {
        global $DB;
        $data = (object)$data; unset($data->id);
        $data->course = $this->get_courseid();
        \local_cubereader\language::validate_settings($data);
        $this->apply_activity_instance($DB->insert_record('cubereader', $data));
    }
    protected function after_execute() {
        foreach (['intro', 'content', 'narration', 'cover'] as $area) { $this->add_related_files('mod_cubereader', $area, null); }
    }
}
