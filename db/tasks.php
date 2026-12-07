<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
$tasks = [[
    'classname' => '\local_cubereader\cleanup_task', 'blocking' => 0,
    'minute' => 'R', 'hour' => '3', 'day' => '*', 'month' => '*', 'dayofweek' => '*',
]];
