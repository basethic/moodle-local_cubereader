<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');
$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$batch = optional_param('batch', '', PARAM_ALPHANUMEXT);
$complete = optional_param('complete', 0, PARAM_INT);
$onlymissing = optional_param('onlymissing', 0, PARAM_BOOL);
$sourcehash = optional_param('sourcehash', '', PARAM_ALPHANUM);
[$cm, $course, $context] = \local_cubereader\util::setup_page($id, true);
$manifest = \local_cubereader\source::load($id, true);
$entries = $DB->get_records('local_cubereader_entry', ['cmid' => $id, 'sourcehash' => $manifest['sourcehash']], 'unitstart, unitend');
if ($complete) {
    if (!hash_equals($manifest['sourcehash'], $sourcehash)) { throw new moodle_exception('sourcechanged', 'local_cubereader'); }
    $state = \local_cubereader\preparation::state($manifest, $entries,
        \local_cubereader\provider::fingerprint(\local_cubereader\provider::profile()));
    if ($state['missing'] || $state['missingphrases']) { throw new moodle_exception('preparationincomplete', 'local_cubereader'); }
}
$identity = \local_cubereader\audio::export_data($manifest, $entries, 'identity');
$fingerprint = substr(hash('sha256', \local_cubereader\util::json($identity)), 0, 12);
// Both download buttons on one preflight page must describe the same filenames.
$batchvalid = preg_match('/^[0-9]{8}_[0-9]{6}_[a-f0-9]{12}$/D', $batch)
    && hash_equals($fingerprint, substr($batch, -12));
$batchchanged = $batch !== '' && !$batchvalid;
if (!$batchvalid) { $batch = gmdate('Ymd_His') . '_' . $fingerprint; }
if ($batchchanged) { $download = ''; }
$export = \local_cubereader\audio::export_data($manifest, $entries, $batch);
// Optional production optimisation: avoid regenerating bytes already imported for this activity.
if ($onlymissing) {
    $known = \local_cubereader\audio::present_keys($id);
    $remaining = [];
    foreach ($export['map']['items'] as $row) {
        if (!isset($known[$row['audiokey']])) { $remaining[$row['filename']] = true; }
    }
    $export['manifest']['items'] = array_values(array_filter($export['manifest']['items'],
        static fn($item) => isset($remaining[$item['filename']])));
}
$ttscount = count($export['manifest']['items']);
$parts = \local_cubereader\audio::split_manifest($export['manifest']);

$summary = \local_cubereader\authoring::summary($manifest, $entries);
if ($ttscount && in_array($download, ['zip', 'json'], true)) {
    $dir = make_request_directory();
    if ($download === 'json' && $ttscount > 100) {
        throw new moodle_exception('invalidselection', 'local_cubereader');
    }
    if ($download === 'json') {
        $path = $dir . '/tts-manifest.json';
        file_put_contents($path, \local_cubereader\util::json($export['manifest']));
        send_temp_file($path, 'tts-manifest.json');
    }
    $path = $dir . '/cubereader-tts.zip';
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { throw new moodle_exception('cannotcreatetempdir'); }
    if ($ttscount <= 100) {
        $zip->addFromString('tts-manifest.json', \local_cubereader\util::json($export['manifest']));
    } else {
        $index = ['format' => 'cubereader-tts-parts-v1', 'total' => $ttscount,
            'parts' => [], 'sourcehash' => $manifest['sourcehash']];
        foreach ($parts as $i => $piece) {
            $filename = sprintf('tts-manifest-part-%03d.json', $i + 1);
            $zip->addFromString($filename, \local_cubereader\util::json($piece));
            $index['parts'][] = ['filename' => $filename, 'items' => count($piece['items'])];
        }
        $zip->addFromString('tts-batch-index.json', \local_cubereader\util::json($index));
    }
    $zip->addFromString('cubereader-audio-map.json', \local_cubereader\util::json($export['map']));
    $zip->addFromString('cubereader-pronunciation-review.json', \local_cubereader\util::json($export['review']));
    $zip->addFromString('README.txt', get_string('ttsexportreadme', 'local_cubereader'));
    $zip->close();
    send_temp_file($path, 'cubereader_tts_' . $id . '.zip');
}
$PAGE->set_url('/local/cubereader/export.php', ['id' => $id]);
$PAGE->set_context($context); $PAGE->set_cm($cm, $course);
$PAGE->set_title(get_string('exporttts', 'local_cubereader')); $PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
\local_cubereader\authoring::automation_setup($id);
echo $OUTPUT->header();
echo html_writer::start_div('cr-author');
echo \local_cubereader\authoring::header($cm, get_string('exporttts', 'local_cubereader'));
echo \local_cubereader\authoring::steps($id, 'export');
echo \local_cubereader\authoring::automation_panel($id);
echo html_writer::start_div('cr-panel');
echo html_writer::tag('h3', get_string('ttsreadiness', 'local_cubereader'));
if ($batchchanged) { echo html_writer::div(get_string('ttsbatchchanged', 'local_cubereader'), 'cr-callout'); }
echo html_writer::div(get_string('ttscounts', 'local_cubereader', (object)$summary), 'cr-summary-line');
if ($ttscount > 100) {
    echo html_writer::div(get_string('ttssplitnotice', 'local_cubereader', $ttscount), 'alert alert-info');
}
if (!$summary['cards']) {
    echo html_writer::tag('p', get_string('ttsneedcards', 'local_cubereader'));
    echo html_writer::link(new moodle_url('/local/cubereader/prepare.php', ['id' => $id]),
        get_string('prepare', 'local_cubereader'), ['class' => 'btn btn-primary']);
} else if (!$ttscount) {
    echo html_writer::tag('p', get_string('ttsnomissing', 'local_cubereader'));
    echo html_writer::link(new moodle_url('/local/cubereader/export.php', ['id' => $id]),
        get_string('ttsdownloadall', 'local_cubereader'), ['class' => 'btn btn-outline-primary']);
} else {
    echo html_writer::tag('p', get_string('ttsready', 'local_cubereader', $ttscount));
    echo html_writer::tag('p', get_string('ttsallcards', 'local_cubereader'));
    echo html_writer::start_div('cr-actions');
    $formats = $ttscount > 100 ? ['zip' => 'downloadttszip']
        : ['zip' => 'downloadttszip', 'json' => 'downloadttsjson'];
    foreach ($formats as $format => $label) {
        echo html_writer::link(new moodle_url('/local/cubereader/export.php',
            ['id' => $id, 'download' => $format, 'batch' => $batch, 'onlymissing' => $onlymissing]),
            get_string($label, 'local_cubereader'), ['class' => 'btn ' . ($format === 'zip' ? 'btn-primary' : 'btn-outline-primary')]);
    }
    if (!$onlymissing) {
        echo html_writer::link(new moodle_url('/local/cubereader/export.php', ['id' => $id, 'onlymissing' => 1]),
            get_string('ttsdownloadmissing', 'local_cubereader'), ['class' => 'btn btn-outline-secondary']);
    } else {
        echo html_writer::link(new moodle_url('/local/cubereader/export.php', ['id' => $id]),
            get_string('ttsdownloadall', 'local_cubereader'), ['class' => 'btn btn-link']);
    }
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo html_writer::div(html_writer::tag('h3', get_string('ttsnext', 'local_cubereader'))
    . html_writer::tag('p', get_string('ttsnexthelp', 'local_cubereader')), 'cr-panel cr-panel-muted');
echo html_writer::end_div(); echo $OUTPUT->footer();
