<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_cubereader\privacy\provider;

/**
 * Context isolation and erasure of personal reading vocabulary.
 *
 * @covers \local_cubereader\privacy\provider
 * @covers \local_cubereader\saved_words
 * @covers \local_cubereader\observer
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    public function test_saved_words_contexts_export_and_erasure(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $a = $gen->create_user();
        $b = $gen->create_user();
        $one = $gen->create_module('page', ['course' => $course->id]);
        $two = $gen->create_module('page', ['course' => $course->id]);
        $ctx1 = \context_module::instance($one->cmid);
        $ctx2 = \context_module::instance($two->cmid);
        set_user_preference(saved_words::name($one->cmid), '["library"]', $a->id);
        set_user_preference(saved_words::name($one->cmid), '["book"]', $b->id);
        set_user_preference(saved_words::name($two->cmid), '["window"]', $a->id);
        set_user_preference('unrelated_plugin_preference', 'keep', $a->id);

        // Compare numeric IDs, not PHP's driver-dependent int/string representation.
        $contexts = array_map('intval', provider::get_contexts_for_userid($a->id)->get_contextids());
        $expected = [(int)$ctx1->id, (int)$ctx2->id];
        sort($contexts);
        sort($expected);
        $this->assertSame($expected, $contexts, 'Only the two expected activity contexts must be discovered.');
        $list = new userlist($ctx1, 'local_cubereader');
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $list->get_userids());

        $approved = new approved_contextlist($a, 'local_cubereader', [$ctx1->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($ctx1)->get_data([get_string('pluginname', 'local_cubereader')]);
        $this->assertSame('["library"]', $data->saved_words_json);

        provider::delete_data_for_user($approved);
        $this->assertNull(saved_words::get($one->cmid, $a->id));
        $this->assertSame('["book"]', saved_words::get($one->cmid, $b->id));
        $this->assertSame('["window"]', saved_words::get($two->cmid, $a->id));
        provider::delete_data_for_users(new approved_userlist($ctx1, 'local_cubereader', [$b->id]));
        $this->assertNull(saved_words::get($one->cmid, $b->id));

        set_user_preference(saved_words::name($one->cmid), '["desk"]', $a->id);
        set_user_preference(saved_words::name($one->cmid), '["chair"]', $b->id);
        provider::delete_data_for_all_users_in_context($ctx1);
        $this->assertNull(saved_words::get($one->cmid, $a->id));
        $this->assertNull(saved_words::get($one->cmid, $b->id));
        $this->assertSame('["window"]', saved_words::get($two->cmid, $a->id));
        $this->assertSame('keep', get_user_preferences('unrelated_plugin_preference', null, $a->id));
    }

    public function test_deleted_activity_and_legacy_orphan(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user = $gen->create_user();
        $page = $gen->create_module('page', ['course' => $course->id]);
        $other = $gen->create_module('page', ['course' => $course->id]);
        set_user_preference(saved_words::name($page->cmid), '["desk"]', $user->id);
        set_user_preference(saved_words::name($other->cmid), '["keep"]', $user->id);
        course_delete_module($page->cmid);
        $this->assertNull(saved_words::get($page->cmid, $user->id));
        $this->assertSame('["keep"]', saved_words::get($other->cmid, $user->id));

        // Simulate an existing record left behind by a pre-fix installation.
        set_user_preference(saved_words::name($page->cmid), '["legacy"]', $user->id);
        $context = \context_user::instance($user->id);
        $contexts = array_map('intval', provider::get_contexts_for_userid($user->id)->get_contextids());
        $expected = [(int)$context->id, (int)\context_module::instance($other->cmid)->id];
        sort($contexts);
        sort($expected);
        $this->assertSame($expected, $contexts, 'Discover both the orphan user context and the surviving activity.');
        $approved = new approved_contextlist($user, 'local_cubereader', [$context->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_cubereader')]);
        $this->assertCount(1, $data->records);
        $this->assertSame('["legacy"]', $data->records[0]->value);
        provider::delete_data_for_user($approved);
        $this->assertNull(saved_words::get($page->cmid, $user->id));
        $this->assertSame('["keep"]', saved_words::get($other->cmid, $user->id));
    }
}
