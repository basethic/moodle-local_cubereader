<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
if ($hassiteconfig) {
    $settings = new admin_settingpage('local_cubereader', get_string('pluginname', 'local_cubereader'));
    $settings->add(new admin_setting_configcheckbox('local_cubereader/enabled',
        get_string('enabled', 'local_cubereader'), get_string('enabled_desc', 'local_cubereader'), 1));
    $settings->add(new admin_setting_configselect('local_cubereader/connectionmode',
        get_string('connectionmode', 'local_cubereader'), get_string('connectionmode_desc', 'local_cubereader'),
        'custom', ['cubeai' => get_string('connection_cubeai', 'local_cubereader'),
            'custom' => get_string('connection_custom', 'local_cubereader')]));
    $settings->add(new admin_setting_configtext('local_cubereader/apiurl', 'API endpoint',
        get_string('apiurl_desc', 'local_cubereader'), 'https://api.deepseek.com/chat/completions', PARAM_URL));
    $settings->add(new admin_setting_configpasswordunmask('local_cubereader/apikey', 'API key', '', ''));
    $settings->add(new admin_setting_configtext('local_cubereader/model', 'Model',
        get_string('model_desc', 'local_cubereader'), '', PARAM_TEXT));
    $settings->add(new admin_setting_configcheckbox('local_cubereader/jsonmode', 'JSON response_format',
        get_string('jsonmode_desc', 'local_cubereader'), 1));
    foreach (['timeout' => 12, 'hourlylimit' => 40, 'teacherhourlylimit' => 400, 'dailylimit' => 2000] as $key => $value) {
        $settings->add(new admin_setting_configtext('local_cubereader/' . $key,
            get_string($key, 'local_cubereader'), get_string($key . '_desc', 'local_cubereader'), $value, PARAM_INT));
    }
    $settings->add(new admin_setting_configcheckbox('local_cubereader/batchbackground',
        get_string('batchbackground', 'local_cubereader'),
        get_string('batchbackground_desc', 'local_cubereader'), 0));
    $settings->add(new admin_setting_configselect('local_cubereader/batchperrun',
        get_string('batchperrun', 'local_cubereader'),
        get_string('batchperrun_desc', 'local_cubereader'), 2,
        [1 => '1', 2 => '2', 3 => '3', 4 => '4']));
    $ADMIN->add('localplugins', $settings);
}
