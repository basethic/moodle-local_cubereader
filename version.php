<?php
// This file is part of Moodle - http://moodle.org/
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
$plugin->component = 'local_cubereader';
$plugin->version = 2026101603;
$plugin->requires = 2024100700; // Moodle 4.5; primary pilot target: Moodle 5.1.
$plugin->maturity = MATURITY_ALPHA;
$plugin->release = '0.5.0';
$plugin->dependencies = ['mod_page' => ANY_VERSION];
