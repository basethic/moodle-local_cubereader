<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
$courseid = required_param('courseid', PARAM_INT);
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);
$context = context_course::instance($courseid);
require_capability('moodle/course:manageactivities', $context);
require_capability('mod/page:addinstance', $context);
if (!data_submitted()) { throw new moodle_exception('invalidrequest'); }
require_sesskey();
$lock = \core\lock\lock_config::get_lock_factory('local_cubereader')->get_lock('example:' . $courseid, 0);
if (!$lock) { throw new moodle_exception('pending', 'local_cubereader'); }
try {
    $cmid = \local_cubereader\examples::create_english($course);
} finally { $lock->release(); }
redirect(new moodle_url('/local/cubereader/manage.php', ['id' => $cmid]), get_string('examplecreated', 'local_cubereader'));
