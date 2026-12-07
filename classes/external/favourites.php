<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\external;
defined('MOODLE_INTERNAL') || die();
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
final class favourites extends \core_external\external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'action' => new external_value(PARAM_ALPHA, 'list, add or remove'),
            'surface' => new external_value(PARAM_TEXT, 'Displayed word or expression'),
        ]);
    }
    public static function execute(int $cmid, string $action, string $surface): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'action', 'surface'));
        self::validate_context(\context_module::instance($p['cmid']));
        // Load verifies access to the underlying activity and source.
        $manifest = \local_cubereader\source::load($p['cmid']);
        require_capability('local/cubereader:lookup', \context_module::instance($cmid));
        if (!in_array($action, ['list', 'add', 'remove'], true)) {
            throw new \invalid_parameter_exception('Invalid favourite action');
        }
        $name = \local_cubereader\saved_words::name($cmid);
        $items = json_decode(get_user_preferences($name, '[]', $USER->id), true);
        if (!is_array($items)) { $items = []; }
        $items = array_values(array_filter($items, 'is_string'));
        $surface = trim($surface);
        if ($action !== 'list') {
            if ($surface === '' || mb_strlen($surface, 'UTF-8') > 100) {
                throw new \invalid_parameter_exception('Invalid word');
            }
            // Old saved items must remain removable even if a teacher edited the story.
            // Only NEW saved items need to match the current server-owned text.
            if ($action === 'add' && mb_stripos($manifest['text'], $surface, 0, 'UTF-8') === false) {
                throw new \invalid_parameter_exception('Word not found in story');
            }
            $items = array_values(array_filter($items, static fn($word) => $word !== $surface));
            if ($action === 'add') { array_unshift($items, $surface); }
            $items = array_slice($items, 0, 150);
            if ($items) {
                set_user_preference($name, json_encode($items, JSON_UNESCAPED_UNICODE), $USER->id);
            } else {
                \local_cubereader\saved_words::remove($cmid, (int)$USER->id);
            }
        }
        return ['payload' => json_encode($items, JSON_UNESCAPED_UNICODE)];
    }
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['payload' => new external_value(PARAM_RAW, 'Personal saved words JSON')]);
    }
}
