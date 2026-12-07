<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class hook_callbacks {
    public static function before_head(\core\hook\output\before_standard_head_html_generation $hook): void {
        global $PAGE, $DB;
        if (!(int)get_config('local_cubereader', 'enabled')
                || !in_array($PAGE->pagetype, ['mod-page-view', 'mod-cubereader-view'], true)) {
            return;
        }
        $cm = $PAGE->cm;
        if (!$cm || !in_array($cm->modname, ['page', 'cubereader'], true)
                || !has_capability('local/cubereader:lookup', $PAGE->context)) {
            return;
        }
        if ($cm->modname === 'page' && !$DB->record_exists('local_cubereader_page', ['cmid' => $cm->id])) {
            return;
        }
        if (!util::source_config($cm)->enabled) { return; }
        $PAGE->requires->css('/local/cubereader/styles.css');
        $PAGE->requires->js_call_amd('local_cubereader/reader_runtime_030', 'init', [(int)$cm->id]);
        // New activities emit their own configuration in view.php. Legacy Pages need it in the head.
        if ($cm->modname === 'page') {
            $hook->add_html(util::reader_config_html((int)$cm->id));
            $PAGE->requires->strings_for_js(player::keys(), 'local_cubereader');
            $PAGE->requires->js_call_amd('local_cubereader/player', 'init');
        }
    }
}
