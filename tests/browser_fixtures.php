<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Emits real server manifests and language strings for the isolated browser regression test.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('MOODLE_INTERNAL', true);
class moodle_exception extends Exception {}
require_once(__DIR__ . '/../classes/util.php');
require_once(__DIR__ . '/../classes/language.php');
require_once(__DIR__ . '/../classes/source.php');
require_once(__DIR__ . '/../classes/preparation.php');
require_once(__DIR__ . '/../classes/examples.php');
$string = [];
require(__DIR__ . '/../lang/bg/local_cubereader.php');
function get_string($key, $component = '') {
    global $string;
    return $string[$key] ?? '[[' . $key . ']]';
}
class html_writer {
    public static function tag($tag, $content, $attributes) {
        $attrs = '';
        foreach ($attributes as $name => $value) { $attrs .= ' ' . $name . '="' . htmlspecialchars((string)$value, ENT_QUOTES) . '"'; }
        return '<' . $tag . $attrs . '>' . $content . '</' . $tag . '>';
    }
}
$story = "<p>I'm a bit shy. We talk every day.</p>";
$sources = [
    'explicit' => '<div class="cube-reader">' . $story . '</div>',
    'media' => '<div class="cube-reader-story"><audio class="cube-reader-ignore" controls></audio>' . $story . '</div>',
    'nested' => '<h2>Outside the selected story</h2><div class="cube-reader">' . $story . '</div>',
    'unicode' => '<div class="cube-reader"><p>😀 A mis<strong>take</strong> isn’t bad.</p></div>',
    'english' => json_decode(\local_cubereader\examples::asset('example.json'), true)['html'],
];
$out = ['strings' => $string, 'config_html' => \local_cubereader\util::reader_config_html(17), 'fixtures' => []];
foreach ($sources as $key => $html) {
    $manifest = \local_cubereader\source::from_html($html);
    $manifest['expressions'] = \local_cubereader\preparation::expressions($manifest);
    $manifest += ['cmid' => 17, 'canmanage' => true, 'allowlive' => true, 'approvedonly' => false];
    $out['fixtures'][$key] = ['html' => $html, 'manifest' => $manifest];
}
echo \local_cubereader\util::json($out);
