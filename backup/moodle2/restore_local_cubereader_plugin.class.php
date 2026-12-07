<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
class restore_local_cubereader_plugin extends restore_local_plugin {
    private int $filescontext = 0;
    protected function define_module_plugin_structure(): array {
        return [new restore_path_element('local_cubereader_root', $this->get_pathfor()),
            new restore_path_element('local_cubereader_config', $this->get_pathfor('/readerconfig')),
            new restore_path_element('local_cubereader_card', $this->get_pathfor('/cards/card')),
            new restore_path_element('local_cubereader_audio', $this->get_pathfor('/audios/audio'))];
    }
    public function process_local_cubereader_root($data): void { $this->filescontext = (int)$data['contextid']; }
    public function process_local_cubereader_config($data): void {
        global $DB;
        if ($this->task->get_modulename() !== 'page') { return; }
        $data = (object)$data; unset($data->id);
        $data->cmid = $this->task->get_moduleid(); $data->courseid = $this->task->get_courseid();
        \local_cubereader\language::validate_settings($data);
        $DB->insert_record('local_cubereader_page', $data);
    }
    public function process_local_cubereader_card($data): void {
        global $DB;
        $data = (object)$data; unset($data->id);
        $data->cmid = $this->task->get_moduleid();
        $data->usermodified = empty($data->usermodified) ? 0 : $this->get_mappingid('user', $data->usermodified, 0);
        $DB->insert_record('local_cubereader_entry', $data);
    }
    public function process_local_cubereader_audio($data): void {
        global $DB;
        $data = (object)$data; $oldid = $data->id; unset($data->id);
        $data->cmid = $this->task->get_moduleid();
        $newid = $DB->insert_record('local_cubereader_audio', $data);
        $this->set_mapping('local_cubereader_audio', $oldid, $newid, true, $this->filescontext);
    }
    public function after_restore_module(): void {
        if ($this->filescontext) {
            $this->add_related_files('local_cubereader', 'pronunciation', 'local_cubereader_audio', $this->filescontext);
        }
    }
}
