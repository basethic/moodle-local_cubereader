<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
function local_cubereader_extend_settings_navigation($settingsnav, $context): void {
    global $PAGE;
    if ($context->contextlevel !== CONTEXT_MODULE || !$PAGE->cm || !in_array($PAGE->cm->modname, ['page', 'cubereader'], true)
            || !\local_cubereader\util::can_manage($PAGE->cm, $context)) {
        return;
    }
    $parent = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING) ?: $settingsnav;
    $parent->add(get_string('manage', 'local_cubereader'),
        new moodle_url('/local/cubereader/manage.php', ['id' => $PAGE->cm->id]), navigation_node::TYPE_SETTING);
}
function local_cubereader_extend_navigation_course($navigation, $course, $context): void {
    if (has_capability('moodle/course:manageactivities', $context)) {
        $navigation->add(get_string('coursehub', 'local_cubereader'),
            new moodle_url('/local/cubereader/index.php', ['courseid' => $course->id]), navigation_node::TYPE_CUSTOM);
    }
}
function local_cubereader_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;
    if ($context->contextlevel !== CONTEXT_MODULE || $filearea !== 'pronunciation' || !$cm
            || !in_array($cm->modname, ['page', 'cubereader'], true)) {
        return false;
    }
    require_login($course, false, $cm);
    require_capability('local/cubereader:lookup', $context);
    if ($cm->modname === 'cubereader') { require_capability('mod/cubereader:view', $context); }
    $config = \local_cubereader\util::source_config($cm);
    if (!(int)get_config('local_cubereader', 'enabled') || !$config->enabled) {
        return false;
    }
    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $record = $DB->get_record('local_cubereader_audio', ['id' => $itemid, 'cmid' => $cm->id]);
    if ($args || !$record || (!empty($config->approvedonly) && empty($record->reviewed)
            && !\local_cubereader\util::can_manage($cm, $context))) {
        return false;
    }
    // The URL must still correspond to a current, permitted card (old bookmarks must not bypass review).
    if (!\local_cubereader\quality::audio_is_current($cm->id, $record)) { return false; }
    $file = get_file_storage()->get_file($context->id, 'local_cubereader', 'pronunciation', $itemid, '/', $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
