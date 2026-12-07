<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
$functions = [
    'local_cubereader_favourites' => [
        'classname' => '\local_cubereader\external\favourites', 'methodname' => 'execute',
        'description' => 'List and update personal learning words.', 'type' => 'write', 'ajax' => true,
        'capabilities' => 'local/cubereader:lookup',
    ],
    'local_cubereader_preparation' => [
        'classname' => '\local_cubereader\external\preparation', 'methodname' => 'execute',
        'description' => 'Plan and finish a teacher-authorised automatic TTS package.', 'type' => 'write', 'ajax' => true,
        'capabilities' => 'local/cubereader:manage',
    ],
    'local_cubereader_manifest' => [
        'classname' => '\local_cubereader\external\manifest', 'methodname' => 'execute',
        'description' => 'Read an authorised Page word manifest.', 'type' => 'read', 'ajax' => true,
        'capabilities' => 'local/cubereader:lookup',
    ],
    'local_cubereader_lookup' => [
        'classname' => '\local_cubereader\external\lookup', 'methodname' => 'execute',
        'description' => 'Read or generate a contextual lexical card.', 'type' => 'write', 'ajax' => true,
        'capabilities' => 'local/cubereader:lookup',
    ],
];
