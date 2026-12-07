<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace mod_cubereader\event;
defined('MOODLE_INTERNAL') || die();
class course_module_viewed extends \core\event\course_module_viewed {
    protected function init(): void {
        $this->data['objecttable'] = 'cubereader'; parent::init();
    }
    public static function get_objectid_mapping(): array {
        return ['db' => 'cubereader', 'restore' => 'cubereader'];
    }
}
