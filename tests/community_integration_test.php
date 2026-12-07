<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;

/**
 * Test native activity creation, access boundaries, and deletion against real Moodle.
 *
 * @covers \local_cubereader\source
 * @covers \local_cubereader\lookup_service
 * @covers \local_cubereader\external\favourites
 * @covers \mod_cubereader\activity
 */
final class community_integration_test extends \advanced_testcase {
    public function test_activity_lifecycle_and_permissions(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_user();
        $outsider = $gen->create_user();
        $teacher = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        set_config('enabled', 1, 'local_cubereader');
        set_config('connectionmode', 'custom', 'local_cubereader');
        $module = $DB->get_record('modules', ['name' => 'cubereader'], '*', MUST_EXIST);
        $info = (object)['modulename' => 'cubereader', 'module' => $module->id,
            'course' => $course->id, 'section' => 0, 'visible' => 1,
            'visibleoncoursepage' => 1, 'name' => 'Library reading', 'intro' => '',
            'introformat' => FORMAT_HTML, 'content' => '<p>We read a book.</p>', 'contentformat' => FORMAT_HTML,
            'sourcelang' => 'en', 'targetlang' => 'bg', 'cefr' => 'A2',
            'accent' => 'en-GB', 'voice' => 'lewis', 'enabled' => 1,
            'allowlive' => 0, 'approvedonly' => 1, 'groupmode' => 0, 'groupingid' => 0,
            'completion' => 0, 'showdescription' => 0, 'add' => 'cubereader'];
        $saved = add_moduleinfo($info, $course);
        $cmid = (int)$saved->coursemodule;
        $context = \context_module::instance($cmid);
        $this->assertTrue($DB->record_exists('cubereader', ['id' => $saved->instance]));
        $this->setUser($teacher);
        $manifest = source::load($cmid);
        $this->assertTrue($manifest['canmanage']);
        $this->assertSame('We read a book.', $manifest['text']);
        $this->setUser($student);
        $manifest = source::load($cmid);
        $this->assertFalse($manifest['canmanage']);
        $this->assertFalse(has_capability('local/cubereader:manage', $context));
        $response = lookup_service::run($cmid, $manifest['sourcehash'], 3, 3, 1);
        $this->assertSame('notprepared', $response['status']);
        $result = \local_cubereader\external\favourites::execute($cmid, 'add', 'book');
        $this->assertSame(['book'], json_decode($result['payload'], true));

        $this->setUser($outsider);
        try {
            source::load($cmid);
            $this->fail('Non-enrolled user unexpectedly read the activity');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->errorcode);
        }
        $this->setAdminUser();
        course_delete_module($cmid);
        $this->assertFalse($DB->record_exists('cubereader', ['id' => $saved->instance]));
        $this->assertNull(saved_words::get($cmid, $student->id));
    }
}
