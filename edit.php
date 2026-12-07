<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$id = required_param('id', PARAM_INT);
$entry = $DB->get_record('local_cubereader_entry', ['id' => $id], '*', MUST_EXIST);
[$cm, $course, $context] = \local_cubereader\util::setup_page($entry->cmid, true);
$manifest = \local_cubereader\source::load($cm->id, true);
if (!hash_equals($manifest['sourcehash'], $entry->sourcehash)) {
    throw new moodle_exception('sourcechanged', 'local_cubereader');
}
$target = \local_cubereader\source::target($manifest, $entry->unitstart, $entry->unitend);
$PAGE->set_url('/local/cubereader/edit.php', ['id' => $id]); $PAGE->set_context($context); $PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('savecard', 'local_cubereader')); $PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
$card = json_decode($entry->payload, true);
$form = new \local_cubereader\form\card(null, $target);
$form->set_data((object)array_merge($card, ['id' => $id, 'sourcehash' => $manifest['sourcehash']]));
$returnurl = new moodle_url('/local/cubereader/manage.php', ['id' => $cm->id]);
if ($form->is_cancelled()) { redirect($returnurl); }
if ($data = $form->get_data()) {
    if (!hash_equals($manifest['sourcehash'], $data->sourcehash)) {
        throw new moodle_exception('sourcechanged', 'local_cubereader');
    }
    $input = (array)$data;
    $input['surface'] = $target['surface'];
    $validated = \local_cubereader\provider::validate_card($input, $target);
    if (trim($data->tts_text) === '' || mb_strlen($data->tts_text, 'UTF-8') > 160
            || preg_match('/[<>\x00-\x08]/u', $data->tts_text)) {
        throw new moodle_exception('invalidresponse', 'local_cubereader');
    }
    $validated['tts_text'] = trim($data->tts_text);
    $lock = \core\lock\lock_config::get_lock_factory('local_cubereader')->get_lock('generation', 0);
    if (!$lock) { throw new moodle_exception('pending', 'local_cubereader'); }
    try {
        $latest = \local_cubereader\source::load($cm->id, true);
        if (!hash_equals($latest['sourcehash'], $manifest['sourcehash'])) {
            throw new moodle_exception('sourcechanged', 'local_cubereader');
        }
        \local_cubereader\lookup_service::store($manifest, $entry->unitstart, $entry->unitend, $validated, true, '', $USER->id);
    } finally { $lock->release(); }
    if (!empty($data->nextreview)) {
        $drafts = $DB->get_records('local_cubereader_entry', ['cmid' => $cm->id,
            'sourcehash' => $manifest['sourcehash'], 'reviewed' => 0], 'unitstart, unitend', 'id', 0, 1);
        if ($drafts) { redirect(new moodle_url('/local/cubereader/edit.php', ['id' => reset($drafts)->id])); }
    }
    redirect($returnurl, get_string('saved', 'local_cubereader'));
}
echo $OUTPUT->header(); echo html_writer::start_div('cr-author');
echo \local_cubereader\authoring::header($cm, get_string('reviewcard', 'local_cubereader'));
echo \local_cubereader\authoring::steps($cm->id, 'manage');
echo html_writer::start_div('cr-panel');
echo html_writer::tag('p', get_string('reviewhelp', 'local_cubereader'), ['class' => 'cr-intro']);
$form->display();
echo html_writer::end_div(); echo html_writer::end_div(); echo $OUTPUT->footer();
