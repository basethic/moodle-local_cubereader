<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class examples {
    /** Read the original, text-only demonstration fixture. */
    public static function asset(string $name): string {
        if ($name !== 'example.json') { throw new \coding_exception('Invalid fixture name'); }
        $bytes = file_get_contents(__DIR__ . '/../examples/english/' . $name . '.php');
        $marker = "__halt_compiler();\n";
        $position = strpos($bytes, $marker);
        if ($position === false) { throw new \coding_exception('Invalid protected fixture'); }
        return substr($bytes, $position + strlen($marker));
    }
    /** Creates a separate hidden native Page. Existing H5P activities are not modified. */
    public static function create_english(\stdClass $course): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/modlib.php');
        $example = json_decode(self::asset('example.json'), true, 32, JSON_THROW_ON_ERROR);
        $module = $DB->get_record('modules', ['name' => 'page'], '*', MUST_EXIST);
        $content = '<div class="cube-reader-story">'
            . '<h2 class="cube-reader-ignore">A visit to the library</h2>'
            . '<div class="cube-reader" lang="en">' . $example['html'] . '</div></div>';
        $info = (object)['modulename' => 'page', 'module' => $module->id, 'course' => $course->id,
            'section' => 0, 'visible' => 0, 'visibleoncoursepage' => 1, 'name' => 'Library visit [CubeReader demo]',
            'intro' => '', 'introformat' => FORMAT_HTML, 'content' => $content, 'contentformat' => FORMAT_HTML,
            'display' => 0, 'printintro' => 0, 'printheading' => 0, 'printlastmodified' => 0,
            'popupwidth' => 620, 'popupheight' => 450,
            'groupmode' => 0, 'groupingid' => 0, 'completion' => 0, 'showdescription' => 0, 'add' => 'page'];
        $transaction = $DB->start_delegated_transaction();
        $info = add_moduleinfo($info, $course);
        $cmid = (int)$info->coursemodule;
        $DB->insert_record('local_cubereader_page', (object)['cmid' => $cmid, 'courseid' => $course->id,
            'enabled' => 1, 'cefr' => 'A2', 'accent' => 'en-GB', 'voice' => 'george', 'allowlive' => 0,
            'timecreated' => time(), 'timemodified' => time()]);
        $manifest = source::load($cmid, true);
        foreach ($manifest['tokens'] as $token) {
            $word = strtolower($token['word']);
            if (!isset($example['cards'][$word])) { continue; }
            $target = source::target($manifest, $token['id'], $token['id']);
            $raw = $example['cards'][$word];
            $raw['surface'] = $target['surface'];
            $card = provider::validate_card($raw, $target);
            // Curated example data, identified independently from AI drafts.
            lookup_service::store($manifest, $token['id'], $token['id'], $card, true);
        }
        $transaction->allow_commit();
        rebuild_course_cache($course->id, true);
        return $cmid;
    }
}
