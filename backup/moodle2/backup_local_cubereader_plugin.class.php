<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
/** Module-level extension also preserves CubeReader data on legacy Page duplicates. */
class backup_local_cubereader_plugin extends backup_local_plugin {
    protected function define_module_plugin_structure(): void {
        if (!in_array($this->task->get_modulename(), ['page', 'cubereader'], true)) { return; }
        $plugin = $this->get_plugin_element();
        $root = new backup_nested_element($this->get_recommended_name(), [], ['contextid']);
        $plugin->add_child($root);
        $root->set_source_array([(object)['contextid' => $this->task->get_contextid()]]);
        $config = new backup_nested_element('readerconfig', ['id'], ['enabled', 'cefr', 'accent', 'voice',
            'allowlive', 'sourcelang', 'targetlang', 'approvedonly', 'timecreated', 'timemodified']);
        $root->add_child($config);
        $config->set_source_table('local_cubereader_page', ['cmid' => backup::VAR_MODID]);
        $cards = new backup_nested_element('cards');
        $entry = new backup_nested_element('card', ['id'], ['sourcehash', 'cachekey', 'unitstart', 'unitend',
            'payload', 'providerhash', 'reviewed', 'usermodified', 'timecreated', 'timemodified']);
        $root->add_child($cards); $cards->add_child($entry);
        $userinfo = $this->get_setting_value('userinfo');
        $editor = $userinfo ? 'usermodified' : '0 AS usermodified';
        $entry->set_source_sql('SELECT id, sourcehash, cachekey, unitstart, unitend, payload, providerhash,
            reviewed, ' . $editor . ', timecreated, timemodified FROM {local_cubereader_entry} WHERE cmid = ?', [backup::VAR_MODID]);
        if ($userinfo) { $entry->annotate_ids('user', 'usermodified'); }
        $audio = new backup_nested_element('audios');
        $file = new backup_nested_element('audio', ['id'], ['audiokey', 'filename', 'sha256', 'reviewed', 'timecreated']);
        $root->add_child($audio); $audio->add_child($file);
        $file->set_source_table('local_cubereader_audio', ['cmid' => backup::VAR_MODID]);
        $file->annotate_files('local_cubereader', 'pronunciation', 'id');
    }
}
