<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$id = required_param('id', PARAM_INT);
[$cm, $course, $context] = \local_cubereader\util::setup_page($id, true);
$PAGE->set_url('/local/cubereader/import.php', ['id' => $id]); $PAGE->set_context($context); $PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('importaudio', 'local_cubereader')); $PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
$returnurl = new moodle_url('/local/cubereader/manage.php', ['id' => $id]);
$form = new \local_cubereader\form\audio_import(); $form->set_data(['id' => $id]);
if ($form->is_cancelled()) { redirect($returnurl); }
if ($data = $form->get_data()) {
    $path = make_request_directory() . '/import.zip';
    if (!$form->save_file('audiozip', $path, true)) { throw new moodle_exception('invalidaudiopackage', 'local_cubereader'); }
    $manifest = \local_cubereader\source::load($id, true);
    $count = \local_cubereader\audio::import_zip($path, $manifest, !empty($data->listened));
    redirect($returnurl, get_string('audioimported', 'local_cubereader', $count));
}
echo $OUTPUT->header(); echo html_writer::start_div('cr-author');
echo \local_cubereader\authoring::header($cm, get_string('importaudio', 'local_cubereader'));
echo \local_cubereader\authoring::steps($id, 'import');
echo html_writer::start_div('cr-panel');
echo $OUTPUT->notification(get_string('importintro', 'local_cubereader'), 'info');
$form->display(); echo html_writer::end_div(); echo html_writer::end_div(); echo $OUTPUT->footer();
