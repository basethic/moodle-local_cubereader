<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
$observers = [[
    'eventname' => '\core\event\course_module_deleted',
    'callback' => '\local_cubereader\observer::module_deleted',
]];
