<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace mod_cubereader\privacy;
defined('MOODLE_INTERNAL') || die();
/** Shared learning content; learner completion and logs are owned by Moodle core. */
final class provider implements \core_privacy\local\metadata\provider {
    public static function get_metadata(\core_privacy\local\metadata\collection $collection): \core_privacy\local\metadata\collection {
        $collection->add_subsystem_link('core_files', [], 'privacy:files');
        return $collection;
    }
}
