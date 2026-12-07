<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
function cubereader_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_BACKUP_MOODLE2 => true,
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_GRADE_HAS_GRADE => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_CONTENT,
        default => null,
    };
}
function cubereader_get_editor_options($context): array {
    return ['subdirs' => false, 'maxfiles' => 20, 'maxbytes' => 0, 'context' => $context, 'noclean' => false];
}
function cubereader_add_instance($data, $mform = null): int {
    return \mod_cubereader\activity::save($data, false);
}
function cubereader_update_instance($data, $mform = null): bool {
    \mod_cubereader\activity::save($data, true);
    return true;
}
function cubereader_delete_instance($id): bool {
    global $DB;
    if (!$record = $DB->get_record('cubereader', ['id' => $id])) { return false; }
    $cm = get_coursemodule_from_instance('cubereader', $id);
    if ($cm) {
        $DB->delete_records('local_cubereader_batchitem', ['cmid' => $cm->id]);
        foreach (['entry', 'audio'] as $suffix) { $DB->delete_records('local_cubereader_' . $suffix, ['cmid' => $cm->id]); }
        \core_completion\api::update_completion_date_event($cm->id, 'cubereader', $id, null);
    }
    $DB->delete_records('cubereader', ['id' => $id]);
    return true;
}
function cubereader_get_coursemodule_info($cm) {
    global $DB;
    if (!$record = $DB->get_record('cubereader', ['id' => $cm->instance])) { return null; }
    $info = new cached_cm_info(); $info->name = $record->name;
    if ($cm->showdescription) { $info->content = format_module_intro('cubereader', $record, $cm->id, false); }
    return $info;
}
function cubereader_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel !== CONTEXT_MODULE || !$cm || $cm->modname !== 'cubereader'
            || !in_array($filearea, ['content', 'narration', 'cover'], true)) { return false; }
    require_login($course, false, $cm);
    require_capability('mod/cubereader:view', $context);
    $itemid = (int)array_shift($args);
    if ($itemid !== 0) { return false; }
    $filename = array_pop($args); $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_cubereader', $filearea, 0, $filepath, $filename);
    if (!$file || $file->is_directory()) { return false; }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
