<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$id = required_param('id', PARAM_INT);
[$cm, $course, $context] = \local_cubereader\util::setup_page($id, true);
$PAGE->set_url('/local/cubereader/prepare.php', ['id' => $id]);
$PAGE->set_context($context); $PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('prepare', 'local_cubereader')); $PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
\local_cubereader\authoring::automation_setup($id);
$manifest = \local_cubereader\source::load($id, true);
$entries = $DB->get_records('local_cubereader_entry', ['cmid' => $id, 'sourcehash' => $manifest['sourcehash']], 'unitstart, unitend');
$summary = \local_cubereader\authoring::summary($manifest, $entries);
echo $OUTPUT->header();
echo html_writer::start_div('cr-author');
echo \local_cubereader\authoring::header($cm, get_string('automationtitle', 'local_cubereader'));
echo \local_cubereader\authoring::steps($id, 'prepare');
echo \local_cubereader\authoring::automation_panel($id);
echo html_writer::div(get_string('ttscounts', 'local_cubereader', (object)$summary), 'cr-summary-line');
echo html_writer::div(html_writer::tag('h3', get_string('autonext', 'local_cubereader'))
    . html_writer::tag('p', get_string('autonexthelp', 'local_cubereader')), 'cr-panel cr-panel-muted');
echo html_writer::end_div(); echo $OUTPUT->footer();
