<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->libdir . '/completionlib.php');
$id = required_param('id', PARAM_INT);
[$cm, $course, $context] = \local_cubereader\util::setup_page($id);
if ($cm->modname !== 'cubereader') { throw new moodle_exception('invalidsource', 'local_cubereader'); }
$record = $DB->get_record('cubereader', ['id' => $cm->instance], '*', MUST_EXIST);
$PAGE->set_url('/mod/cubereader/view.php', ['id' => $id]); $PAGE->set_cm($cm, $course); $PAGE->set_context($context);
$PAGE->set_title(format_string($record->name)); $PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
$canmanage = \local_cubereader\util::can_manage($cm, $context);
if ($canmanage) { \local_cubereader\authoring::automation_setup($id); }
if ((int)get_config('local_cubereader', 'enabled') && $record->enabled) {
    $PAGE->requires->js_call_amd('local_cubereader/reader_runtime_030', 'init', [(int)$cm->id]);
}
$PAGE->requires->strings_for_js(\local_cubereader\player::keys(), 'local_cubereader');
$PAGE->requires->js_call_amd('local_cubereader/player', 'init');
$event = \mod_cubereader\event\course_module_viewed::create(['objectid' => $record->id, 'context' => $context]);
$event->add_record_snapshot('course', $course); $event->add_record_snapshot('cubereader', $record); $event->trigger();
$completion = new completion_info($course); $completion->set_module_viewed($cm);
echo $OUTPUT->header();
if ($canmanage || ((int)get_config('local_cubereader', 'enabled') && $record->enabled)) {
    echo \local_cubereader\util::reader_config_html((int)$cm->id);
}
echo html_writer::start_div('cr-activity');
if ($file = \mod_cubereader\activity::media($context, 'cover')) {
    echo html_writer::empty_tag('img', ['class' => 'cr-cover', 'src' => \mod_cubereader\activity::file_url($file)->out(false), 'alt' => '']);
}
if ($canmanage) {
    echo \local_cubereader\authoring::automation_panel($id, false);
    echo html_writer::link(new moodle_url('/local/cubereader/manage.php', ['id' => $id]),
        get_string('manage', 'local_cubereader'), ['class' => 'btn btn-outline-primary mb-3']);
    if ($record->approvedonly) { echo $OUTPUT->notification(get_string('editorialpreview', 'mod_cubereader'), 'info'); }
}
if ($file = \mod_cubereader\activity::media($context, 'narration')) {
    echo html_writer::tag('audio', html_writer::tag('a', get_string('narration', 'mod_cubereader'),
        ['href' => \mod_cubereader\activity::file_url($file)->out(false)]), ['controls' => 'controls', 'preload' => 'metadata',
        'class' => 'cr-native-audio nomediaplugin', 'data-cr-player' => '1',
        'src' => \mod_cubereader\activity::file_url($file)->out(false)]);
}
$content = file_rewrite_pluginfile_urls($record->content, 'pluginfile.php', $context->id, 'mod_cubereader', 'content', 0);
echo html_writer::div(format_text($content, $record->contentformat, ['context' => $context, 'noclean' => false]),
    'cr-story-content', ['lang' => $record->sourcelang, 'data-cubereader-content' => '1']);
echo html_writer::end_div(); echo $OUTPUT->footer();
