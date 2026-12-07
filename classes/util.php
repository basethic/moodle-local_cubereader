<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class util {
    public static function json($data): string {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    public static function config(string $key, $default = null) {
        $value = get_config('local_cubereader', $key);
        return $value === false || $value === '' ? $default : $value;
    }
    public static function strings(): array {
        $out = [];
        foreach (['loading', 'close', 'translation', 'example', 'exampletranslation', 'lemma', 'listen',
            'audionotready', 'lookupfailed', 'pending', 'notprepared', 'sourcechanged', 'choosephrase',
            'readerhint', 'dommismatch', 'prepare', 'preparing', 'prepared', 'stop', 'manage', 'retry',
            'audioplayfailed', 'wordnavigation', 'cardreviewed', 'carddraft', 'readerstartfailed', 'reviewcard', 'prepareidle', 'preparestopped', 'prepareresume', 'preparestartfailed', 'cardautomatic', 'savedwords', 'nosavedwords', 'saveword', 'saved', 'removefavourite', 'autopreparing', 'autodone', 'autoresume', 'autodownloading',
            'practiceheading', 'practicestart', 'practicehelp', 'practiceword', 'practiceposition', 'practicemeaning', 'practiceexample', 'practiceinput', 'practicecheck', 'practicehint', 'practicereveal', 'practicehinttext', 'practicecorrect', 'practicesolution', 'practicetry', 'practiceagain', 'practicenext', 'practicemastered', 'practicemissing'] as $key) {
            $out[$key] = get_string($key, 'local_cubereader');
        }
        return $out;
    }
    /** Per-page configuration, independent of M.str and asynchronous language requests. */
    public static function reader_config_html(int $cmid): string {
        $json = json_encode(['cmid' => $cmid, 'build' => '2026101603', 'strings' => self::strings()],
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        return \html_writer::tag('script', $json, ['type' => 'application/json', 'id' => 'cr-config-' . $cmid,
            'class' => 'cube-reader-ignore']);
    }
    public static function setup_page(int $cmid, bool $manage = false): array {
        global $DB;
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        if (!in_array($cm->modname, ['page', 'cubereader'], true)) {
            throw new \moodle_exception('invalidsource', 'local_cubereader');
        }
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        require_login($course, false, $cm);
        $context = \context_module::instance($cm->id);
        require_capability($manage ? 'local/cubereader:manage' : 'local/cubereader:lookup', $context);
        if ($cm->modname === 'cubereader') {
            require_capability($manage ? 'mod/cubereader:manage' : 'mod/cubereader:view', $context);
        }
        return [$cm, $course, $context];
    }
    public static function source_config(object $cm): \stdClass {
        global $DB;
        return $cm->modname === 'cubereader'
            ? $DB->get_record('cubereader', ['id' => $cm->instance], '*', MUST_EXIST)
            : $DB->get_record('local_cubereader_page', ['cmid' => $cm->id], '*', MUST_EXIST);
    }
    public static function view_url(object $cm): \moodle_url {
        return new \moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]);
    }
    public static function can_manage(object $cm, \context $context): bool {
        return has_capability('local/cubereader:manage', $context)
            && ($cm->modname !== 'cubereader' || has_capability('mod/cubereader:manage', $context));
    }
}
