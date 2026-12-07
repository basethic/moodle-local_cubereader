<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class source_test extends \advanced_testcase {
    public function test_context_bound_selection_and_invalidation(): void {
        $manifest = source::from_html('<p>She sat on the bank. The bank is near home.</p>');
        $target = source::target($manifest, 4, 4);
        $this->assertSame('bank', $target['surface']);
        $this->assertSame('She sat on the bank.', $target['sentence']);
        $this->assertNotSame($manifest['sourcehash'], source::from_html('<p>She went to the bank.</p>')['sourcehash']);
        $this->expectException(\moodle_exception::class);
        source::target($manifest, 4, 5);
    }
    public function test_html_media_and_unicode_offsets(): void {
        $manifest = source::from_html('<div class="cube-reader">😀 mis<strong>take</strong> isn’t bad.<audio>Skip</audio></div><p>Skip</p>');
        $this->assertSame("😀 mistake isn't bad.", $manifest['text']);
        $this->assertSame(2, $manifest['tokens'][0]['start']);
    }
    public function test_unauthorised_page_access_is_rejected(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['guest' => 0]);
        $page = $generator->create_module('page', ['course' => $course->id, 'content' => '<p>Private story.</p>']);
        $user = $generator->create_user();
        $this->setUser($user);
        $this->expectException(\moodle_exception::class);
        source::load($page->cmid);
    }
}
