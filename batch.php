<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Course-scoped batch authoring, with preview + explicit confirmation. Nothing is published automatically. */
require_once(__DIR__ . '/../../config.php');
$courseid = required_param('courseid', PARAM_INT);
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);
$context = \context_course::instance($courseid);
require_capability('moodle/course:manageactivities', $context);
require_capability('mod/cubereader:addinstance', $context);
$base = new moodle_url('/local/cubereader/batch.php', ['courseid' => $courseid]);

if (optional_param('template', 0, PARAM_BOOL)) {
    $template = ['version' => 1, 'stories' => [
        ['key' => 'pilot-a1-morning', 'name' => 'My Morning Routine', 'section' => 0, 'cefr' => 'A1',
            'voice' => 'lewis', 'text' => 'Every morning I get up at seven. I wash my face and make breakfast. '
                . 'After breakfast I walk to school with my friend. We talk about our plans for the day.'],
        ['key' => 'pilot-a2-friends', 'name' => 'An Afternoon with Friends', 'section' => 0, 'cefr' => 'A2',
            'voice' => 'lewis', 'text' => 'Last Saturday I met my friends in the park. We wanted to play tennis, '
                . 'but it started to rain. Instead of going home, we visited a small museum and learned something new.'],
    ]];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="cubereader-batch-example.json"');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$PAGE->set_url($base);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_title(get_string('batchtitle', 'local_cubereader'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css('/local/cubereader/styles.css');
$action = optional_param('action', '', PARAM_ALPHA);
$payload = '';
$plan = null;
$result = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if ($action === 'edit') {
            $payload = optional_param('payload', '', PARAM_RAW);
        } else if ($action === 'preview') {
            $payload = optional_param('payload', '', PARAM_RAW);
            $stories = \local_cubereader\batch::decode($payload);
            $plan = \local_cubereader\batch::preview($stories, $courseid);
            $SESSION->cubereaderbatchpreview = (object)[
                'courseid' => $courseid, 'hash' => hash('sha256', $payload), 'time' => time()];
        } else if ($action === 'import') {
            $payload = optional_param('payload', '', PARAM_RAW);
            $preview = $SESSION->cubereaderbatchpreview ?? null;
            if (!$preview || (int)$preview->courseid !== $courseid || time() - $preview->time > 1800
                    || !hash_equals($preview->hash, hash('sha256', $payload))
                    || !optional_param('confirmhidden', 0, PARAM_BOOL)) {
                throw new \InvalidArgumentException('Preview the exact JSON and confirm hidden creation before importing.');
            }
            $stories = \local_cubereader\batch::decode($payload);
            unset($SESSION->cubereaderbatchpreview);
            $result = \local_cubereader\batch::import($stories, $course, (int)$USER->id);
            redirect(new moodle_url('/local/cubereader/batch.php', ['courseid' => $courseid,
                'created' => count($result['created']), 'skipped' => count($result['skipped'])]));
        } else if ($action === 'adopt') {
            $itemid = required_param('itemid', PARAM_INT);
            if (!optional_param('confirmadopt', 0, PARAM_BOOL)) {
                throw new \InvalidArgumentException('Confirm the revised story version first.');
            }
            \local_cubereader\batch::adopt($courseid, $itemid);
            redirect(new moodle_url('/local/cubereader/batch.php', ['courseid' => $courseid]));
        } else if ($action === 'queue') {
            $queued = \local_cubereader\batch::queue($courseid);
            redirect(new moodle_url('/local/cubereader/batch.php', ['courseid' => $courseid,
                'queued' => $queued]));
        }
    } catch (\Throwable $e) {
        if ($e instanceof \InvalidArgumentException) { $error = $e->getMessage(); }
        else { $error = get_string('batchfailed', 'local_cubereader'); }
    }
}

echo $OUTPUT->header();
echo html_writer::start_div('cr-author cr-batch-author');
echo html_writer::tag('h2', get_string('batchtitle', 'local_cubereader'), ['class' => 'cr-author-title']);
echo html_writer::tag('p', get_string('batchintro', 'local_cubereader'), ['class' => 'cr-muted']);
echo html_writer::div(html_writer::link(new moodle_url('/local/cubereader/index.php', ['courseid' => $courseid]),
    get_string('coursehub', 'local_cubereader'), ['class' => 'btn btn-outline-secondary']) . ' '
    . html_writer::link(new moodle_url('/local/cubereader/batch.php', ['courseid' => $courseid, 'template' => 1]),
        get_string('batchtemplate', 'local_cubereader'), ['class' => 'btn btn-outline-primary']), 'cr-actions');
if ($error) { echo $OUTPUT->notification(s($error), 'error'); }
$created = optional_param('created', -1, PARAM_INT);
if ($created >= 0) {
    $skipped = optional_param('skipped', 0, PARAM_INT);
    echo $OUTPUT->notification(get_string('batchresult', 'local_cubereader',
        (object)['created' => $created, 'skipped' => $skipped]), 'success');
}
$queued = optional_param('queued', -1, PARAM_INT);
if ($queued >= 0) {
    echo $OUTPUT->notification(get_string('batchqueued', 'local_cubereader', $queued), 'info');
}
if ($plan === null) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $base->out(false), 'class' => 'cr-panel']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::tag('label', get_string('batchjson', 'local_cubereader'), ['for' => 'cr-batch-payload', 'class' => 'cr-batch-label']);
    echo html_writer::tag('textarea', s($payload), ['id' => 'cr-batch-payload', 'name' => 'payload',
        'rows' => 11, 'class' => 'form-control cr-batch-json', 'required' => 'required',
        'maxlength' => \local_cubereader\batch::MAX_BYTES,
        'placeholder' => '{"version":1,"stories":[{"key":"lesson-01", ...}]}']);
    echo html_writer::tag('p', get_string('batchjsonhelp', 'local_cubereader'), ['class' => 'cr-muted']);
    echo html_writer::tag('button', get_string('batchpreview', 'local_cubereader'),
        ['name' => 'action', 'value' => 'preview', 'type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
} else {
    echo html_writer::start_div('cr-panel');
    echo html_writer::tag('h3', get_string('batchpreviewheading', 'local_cubereader'));
    $table = new html_table();
    $table->head = ['Key', get_string('name'), 'CEFR', get_string('section', 'local_cubereader'),
        get_string('batchunits', 'local_cubereader'), get_string('status')];
    $conflicts = false;
    foreach ($plan as $p) {
        $conflicts = $conflicts || $p['status'] === 'conflict';
        $table->data[] = [s($p['key']), s($p['name']), s($p['cefr']), $p['section'],
            $p['words'] . ' + ' . $p['expressions'], get_string('batchstate_' . $p['status'], 'local_cubereader')];
    }
    echo html_writer::table($table);
    if ($conflicts) {
        echo $OUTPUT->notification(get_string('batchconflict', 'local_cubereader'), 'warning');
    } else {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $base->out(false)]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'payload', 'value' => $payload]);
        echo html_writer::tag('label', html_writer::empty_tag('input',
            ['type' => 'checkbox', 'name' => 'confirmhidden', 'value' => 1, 'required' => 'required'])
            . ' ' . get_string('batchhiddenconfirm', 'local_cubereader'), ['class' => 'cr-batch-label']);
        echo html_writer::tag('button', get_string('batchimport', 'local_cubereader'),
            ['name' => 'action', 'value' => 'import', 'type' => 'submit', 'class' => 'btn btn-primary']);
        echo html_writer::end_tag('form');
    }
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $base->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'payload', 'value' => $payload]);
    echo html_writer::tag('button', get_string('batchback', 'local_cubereader'),
        ['name' => 'action', 'value' => 'edit', 'type' => 'submit', 'class' => 'btn btn-link']);
    echo html_writer::end_tag('form');
    echo html_writer::end_div();
}

$items = $DB->get_records('local_cubereader_batchitem', ['courseid' => $courseid], 'id DESC', '*', 0, 100);
$adoptitemid = optional_param('adopt', 0, PARAM_INT);
if ($adoptitemid && $DB->record_exists('local_cubereader_batchitem', ['id' => $adoptitemid, 'courseid' => $courseid])) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $base->out(false), 'class' => 'cr-panel']);
    foreach (['courseid' => $courseid, 'sesskey' => sesskey(), 'itemid' => $adoptitemid] as $k => $v) {
        echo html_writer::empty_tag('input', ['name' => $k, 'type' => 'hidden', 'value' => $v]);
    }
    echo html_writer::tag('h3', get_string('batchadopttitle', 'local_cubereader'));
    echo html_writer::tag('p', get_string('batchadopthelp', 'local_cubereader'));
    echo html_writer::tag('label', html_writer::empty_tag('input',
        ['type' => 'checkbox', 'name' => 'confirmadopt', 'value' => 1, 'required' => 'required']) . ' '
        . get_string('batchadoptconfirm', 'local_cubereader'));
    echo html_writer::tag('p', html_writer::tag('button', get_string('batchadoptbutton', 'local_cubereader'),
        ['name' => 'action', 'value' => 'adopt', 'type' => 'submit', 'class' => 'btn btn-outline-primary']));
    echo html_writer::end_tag('form');
}
echo html_writer::start_div('cr-panel');
echo html_writer::tag('h3', get_string('batchdashboard', 'local_cubereader'));
if (!$items) {
    echo html_writer::tag('p', get_string('batchempty', 'local_cubereader'));
} else {
    $table = new html_table();
    $table->head = ['Key', get_string('name'), get_string('status'),
        get_string('batchcards', 'local_cubereader'), get_string('batchaudio', 'local_cubereader'), get_string('batchnarration', 'local_cubereader'),
        get_string('batchnext', 'local_cubereader')];
    foreach ($items as $item) {
        $cm = $DB->get_record('course_modules', ['id' => $item->cmid]);
        $activity = $cm ? $DB->get_record('cubereader', ['id' => $cm->instance]) : null;
        $state = \local_cubereader\batch::readiness($item);
        $badge = $state['ready'] ? get_string('batchready', 'local_cubereader')
            : ($state['cardsready'] ? get_string('batchneedsaudio', 'local_cubereader')
            : get_string('batchstate_' . $item->status, 'local_cubereader'));
        if (!$state['valid']) { $badge = get_string('batchstale', 'local_cubereader'); }
        if ($state['valid'] && $state['cardsready'] && $state['audio'] === $state['needed_audio']
                && !$state['narration']) {
            $badge = get_string('batchneednarration', 'local_cubereader');
        }
        $next = '-';
        if ($state['valid']) {
            $nexturl = $state['cardsready'] ? '/local/cubereader/export.php' : '/local/cubereader/prepare.php';
            $next = html_writer::link(new moodle_url($nexturl, ['id' => $item->cmid]),
                get_string($state['cardsready'] ? 'exporttts' : 'prepare', 'local_cubereader'));
            $next .= ' · ' . html_writer::link(new moodle_url('/local/cubereader/import.php', ['id' => $item->cmid]),
                get_string('importaudio', 'local_cubereader'));
            if (!$state['narration']) {
                $next .= ' · ' . html_writer::link(new moodle_url('/course/modedit.php', ['update' => $item->cmid]),
                    get_string('batchaddnarration', 'local_cubereader'));
            }
        }
        if (!$state['valid'] && $activity) {
            $next = html_writer::link(new moodle_url('/local/cubereader/batch.php',
                ['courseid' => $courseid, 'adopt' => $item->id]),
                get_string('batchadoptlink', 'local_cubereader'));
        }
        $label = $activity ? html_writer::link(new moodle_url('/mod/cubereader/view.php', ['id' => $item->cmid]),
            s($activity->name)) : get_string('batchstale', 'local_cubereader');
        $table->data[] = [s($item->itemkey), $label,
            s($badge) . ($item->lasterror ? html_writer::tag('small', s($item->lasterror), ['class' => 'd-block']) : ''),
            $state['cards'] . '/' . $state['total'], $state['audio'] . '/' . $state['needed_audio'],
            $state['narration'] ? '✓' : '—', $next];
    }
    echo html_writer::div(html_writer::table($table), 'cr-table-scroll');
    if ((int)\local_cubereader\util::config('batchbackground', 0)) {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $base->out(false)]);
        foreach (['courseid' => $courseid, 'sesskey' => sesskey()] as $key => $val) {
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $key, 'value' => $val]);
        }
        echo html_writer::tag('button', get_string('batchstartqueue', 'local_cubereader'),
            ['name' => 'action', 'value' => 'queue', 'type' => 'submit', 'class' => 'btn btn-outline-primary']);
        echo html_writer::end_tag('form');
    } else {
        echo html_writer::tag('p', get_string('batchbackgroundoff', 'local_cubereader'), ['class' => 'alert alert-info']);
    }
}
echo html_writer::tag('p', get_string('batchmanualpublication', 'local_cubereader'), ['class' => 'cr-muted']);
echo html_writer::end_div();
echo html_writer::end_div();
echo $OUTPUT->footer();
