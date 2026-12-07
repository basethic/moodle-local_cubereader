<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\external;
defined('MOODLE_INTERNAL') || die();
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
final class preparation extends \core_external\external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Source course-module ID'),
            'action' => new external_value(PARAM_ALPHA, 'plan or finish'),
            'sourcehash' => new external_value(PARAM_ALPHANUM, 'Text version; empty for initial plan'),
            'automated' => new external_value(PARAM_BOOL, 'Use prepared content without individual review'),
        ]);
    }
    public static function execute(int $cmid, string $action, string $sourcehash, bool $automated): array {
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'action', 'sourcehash', 'automated'));
        self::validate_context(\context_module::instance($p['cmid']));
        return ['payload' => \local_cubereader\util::json(\local_cubereader\preparation::run(
            $p['cmid'], $p['action'], $p['sourcehash'], $p['automated']))];
    }
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['payload' => new external_value(PARAM_RAW, 'Preparation plan or completed package URL')]);
    }
}
