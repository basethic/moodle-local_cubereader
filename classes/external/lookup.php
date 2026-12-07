<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\external;
defined('MOODLE_INTERNAL') || die();
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
final class lookup extends \core_external\external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'CubeReader or legacy Page course-module id'),
            'sourcehash' => new external_value(PARAM_ALPHANUM, 'Hash returned by the manifest'),
            'start' => new external_value(PARAM_INT, 'First token id'),
            'end' => new external_value(PARAM_INT, 'Last token id'),
            'requestid' => new external_value(PARAM_INT, 'Client sequence number'),
        ]);
    }
    public static function execute(int $cmid, string $sourcehash, int $start, int $end, int $requestid): array {
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'sourcehash', 'start', 'end', 'requestid'));
        self::validate_context(\context_module::instance($p['cmid']));
        return \local_cubereader\lookup_service::run($p['cmid'], $p['sourcehash'], $p['start'], $p['end'], $p['requestid']);
    }
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'ready, pending or notprepared'),
            'payload' => new external_value(PARAM_RAW, 'Validated card JSON, or empty'),
            'cached' => new external_value(PARAM_BOOL, 'Existing card'),
            'requestid' => new external_value(PARAM_INT, 'Client sequence number'),
        ]);
    }
}
