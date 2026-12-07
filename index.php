<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$courseid = required_param('courseid', PARAM_INT);
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);
$context = context_course::instance($courseid);
require_capability('moodle/course:manageactivities', $context);
$PAGE->set_url('/local/cubereader/index.php', ['courseid' => $courseid]); $PAGE->set_context($context); $PAGE->set_course($course);
$PAGE->set_title(get_string('coursehub', 'local_cubereader')); $PAGE->set_heading(format_string($course->fullname));
echo $OUTPUT->header(); echo $OUTPUT->heading(get_string('coursehub', 'local_cubereader'));
echo $OUTPUT->notification(get_string('hubintro', 'local_cubereader'), 'info');
echo html_writer::link(new moodle_url('/local/cubereader/batch.php', ['courseid' => $courseid]),
    get_string('batchtitle', 'local_cubereader'), ['class' => 'btn btn-primary mb-3']);
if (\core_component::get_plugin_directory('mod', 'cubereader') && has_capability('mod/cubereader:addinstance', $context)) {
    echo html_writer::link(new moodle_url('/course/modedit.php', ['add' => 'cubereader', 'course' => $courseid,
        'section' => 0, 'return' => 0]), get_string('addactivity', 'local_cubereader'), ['class' => 'btn btn-primary mb-3']);
}
if (has_capability('mod/page:addinstance', $context)) {
    echo $OUTPUT->single_button(new moodle_url('/local/cubereader/create.php', ['courseid' => $courseid]),
        get_string('createexample', 'local_cubereader'), 'post');
}
$table = new html_table();
$table->head = [get_string('name'), get_string('activitytype', 'local_cubereader'),
    get_string('section', 'local_cubereader'), get_string('status', 'local_cubereader'), ''];
$modinfo = get_fast_modinfo($course);
$instances = $modinfo->get_instances_of('page');
if (\core_component::get_plugin_directory('mod', 'cubereader')) { $instances = array_merge($instances, $modinfo->get_instances_of('cubereader')); }
foreach ($instances as $cm) {
    $modulecontext = context_module::instance($cm->id);
    if (!has_capability('local/cubereader:manage', $modulecontext)) { continue; }
    $config = $cm->modname === 'cubereader' ? \local_cubereader\util::source_config($cm)
        : $DB->get_record('local_cubereader_page', ['cmid' => $cm->id]);
    $table->data[] = [html_writer::link(\local_cubereader\util::view_url($cm), format_string($cm->name)),
        $cm->modname === 'cubereader' ? 'CubeReader' : get_string('modulename', 'page'),
        format_string(get_section_name($course, $cm->sectionnum)),
        get_string($config && $config->enabled ? 'enabled' : 'disabled', 'local_cubereader'),
        html_writer::link(new moodle_url('/local/cubereader/manage.php', ['id' => $cm->id]), get_string('manage', 'local_cubereader'))];
}
echo html_writer::table($table); echo $OUTPUT->footer();
