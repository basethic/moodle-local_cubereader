<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$id = required_param('id', PARAM_INT);
$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST); require_login($course);
$PAGE->set_url('/mod/cubereader/index.php', ['id' => $id]); $PAGE->set_course($course);
$PAGE->set_title(get_string('modulenameplural', 'mod_cubereader')); $PAGE->set_heading(format_string($course->fullname));
echo $OUTPUT->header(); echo $OUTPUT->heading(get_string('modulenameplural', 'mod_cubereader'));
foreach (get_fast_modinfo($course)->get_instances_of('cubereader') as $cm) {
    if ($cm->uservisible) { echo html_writer::tag('p', html_writer::link($cm->url, format_string($cm->name))); }
}
echo $OUTPUT->footer();
