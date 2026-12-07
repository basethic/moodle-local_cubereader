<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\external;
defined('MOODLE_INTERNAL') || die();
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
final class manifest extends \core_external\external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['cmid' => new external_value(PARAM_INT, 'CubeReader or legacy Page course-module id')]);
    }
    public static function execute(int $cmid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        self::validate_context(\context_module::instance($params['cmid']));
        $manifest = \local_cubereader\source::load($params['cmid']);
        // Publish the server-authoritative phrase boundaries to the reader.
        // The JS client must not maintain a competing expression catalogue.
        $manifest['expressions'] = \local_cubereader\preparation::expressions($manifest);
        // Sentences are already part of the visible text. No profile or credential is returned.
        return ['payload' => \local_cubereader\util::json($manifest)];
    }
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['payload' => new external_value(PARAM_RAW, 'Versioned word manifest JSON')]);
    }
}
