<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$id = required_param('id', PARAM_INT);
[$cm, $course, $context] = \local_cubereader\util::setup_page($id, true);
$PAGE->set_url('/local/cubereader/manage.php', ['id' => $id]);
$PAGE->set_context($context);
$PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('manage', 'local_cubereader'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
\local_cubereader\authoring::automation_setup($id);
$returnurl = \local_cubereader\util::view_url($cm);
$existing = $cm->modname === 'cubereader' ? \local_cubereader\util::source_config($cm)
    : $DB->get_record('local_cubereader_page', ['cmid' => $id]);
$form = new \local_cubereader\form\page_settings();
$form->set_data($existing ? (object)array_merge((array)$existing, ['id' => $id])
    : (object)['id' => $id, 'enabled' => 1, 'allowlive' => 1, 'cefr' => 'A2', 'accent' => 'en-GB', 'voice' => 'george']);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $row = (object)['cmid' => $id, 'courseid' => $course->id, 'enabled' => (int)$data->enabled,
        'cefr' => $data->cefr, 'accent' => $data->accent, 'voice' => $data->voice,
        'allowlive' => (int)$data->allowlive, 'approvedonly' => (int)$data->approvedonly, 'timemodified' => time()];
    \local_cubereader\language::validate_settings($row);
    if ($existing) {
        $row->id = $existing->id;
        if ($cm->modname === 'cubereader') { unset($row->cmid, $row->courseid); }
        $DB->update_record($cm->modname === 'cubereader' ? 'cubereader' : 'local_cubereader_page', $row);
    } else {
        $row->timecreated = time(); $DB->insert_record('local_cubereader_page', $row);
    }
    redirect(new moodle_url('/local/cubereader/manage.php', ['id' => $id]), get_string('saved', 'local_cubereader'));
}
echo $OUTPUT->header();
echo html_writer::start_div('cr-author');
echo \local_cubereader\authoring::header($cm, get_string('reviewcards', 'local_cubereader'));
echo \local_cubereader\authoring::steps($id, 'manage');
echo html_writer::link(new moodle_url('/local/cubereader/batch.php', ['courseid' => $course->id]),
    get_string('batchtitle', 'local_cubereader'), ['class' => 'btn btn-outline-secondary mb-3']);
if ($existing) { echo \local_cubereader\authoring::automation_panel($id); }
if ($existing) {
    $manifest = \local_cubereader\source::load($id, true);
    echo \local_cubereader\quality::dashboard($manifest);
    echo html_writer::link(new moodle_url('/course/modedit.php', ['update' => $id]),
        get_string('editstory', 'local_cubereader'), ['class' => 'btn btn-outline-primary mb-3']);
    $entries = $DB->get_records('local_cubereader_entry', ['cmid' => $id, 'sourcehash' => $manifest['sourcehash']], 'unitstart, unitend');
    $summary = \local_cubereader\authoring::summary($manifest, $entries);
    echo html_writer::start_div('cr-panel');
    echo html_writer::tag('h3', get_string('reviewcards', 'local_cubereader'));
    echo html_writer::tag('p', get_string('reviewhelp', 'local_cubereader'));
    echo html_writer::div(get_string('ttscounts', 'local_cubereader', (object)$summary), 'cr-summary-line');
    echo html_writer::start_div('cr-actions');
    if ($summary['firstdraft']) {
        echo html_writer::link(\local_cubereader\authoring::review_url($id, $summary),
            get_string('reviewdrafts', 'local_cubereader', $summary['drafts']), ['class' => 'btn btn-primary']);
    }
    echo html_writer::link(new moodle_url('/local/cubereader/prepare.php', ['id' => $id]), get_string('prepare', 'local_cubereader'), ['class' => 'btn btn-primary mr-2']);
    echo html_writer::link(new moodle_url('/local/cubereader/export.php', ['id' => $id]), get_string('exporttts', 'local_cubereader'), ['class' => 'btn btn-secondary mr-2']);
    echo html_writer::link(new moodle_url('/local/cubereader/import.php', ['id' => $id]), get_string('importaudio', 'local_cubereader'), ['class' => 'btn btn-secondary']);
    echo html_writer::end_div();
    $table = new html_table();
    $table->attributes['class'] = 'generaltable cr-card-table';
    $table->head = [get_string('word', 'local_cubereader'), 'IPA', get_string('translation', 'local_cubereader'),
        get_string('status', 'local_cubereader'), get_string('audiostatus', 'local_cubereader'), ''];
    foreach ($entries as $entry) {
        $card = json_decode($entry->payload, true);
        $table->data[] = [s($card['surface']), s($card['ipa']), s($card['translation_bg']),
            html_writer::span(get_string($entry->reviewed ? 'reviewed' : 'generated', 'local_cubereader'),
                'cr-card-review ' . ($entry->reviewed ? 'cr-reviewed' : 'cr-draft')),
            \local_cubereader\quality::audio_label($manifest, $card),
            html_writer::link(new moodle_url('/local/cubereader/edit.php', ['id' => $entry->id]), get_string('edit'))];
    }
    if ($entries) { echo html_writer::div(html_writer::table($table), 'cr-table-scroll'); }
    echo html_writer::end_div();
}
echo html_writer::start_tag('details', ['class' => 'cr-panel cr-settings'] + (!$existing ? ['open' => 'open'] : []));
echo html_writer::tag('summary', get_string('readersettings', 'local_cubereader'));
echo html_writer::tag('p', get_string('managementintro', 'local_cubereader'));
$form->display();
echo html_writer::end_tag('details');
echo html_writer::end_div(); echo $OUTPUT->footer();
