<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// CLI-only page-rendering test double, not a Moodle integration test.
namespace local_cubereader {
    final class util {
        public static function json($data): string { return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); }
        public static function reader_config_html($cmid): string {
            global $string;
            return \html_writer::tag('script', json_encode(['cmid' => $cmid, 'strings' => $string]), ['type' => 'application/json', 'id' => 'cr-config-' . $cmid]);
        }
        public static function setup_page($id, $manage = false): array {
            if (!$manage) { throw new \RuntimeException('Export must request teacher permission.'); }
            return [(object)['id' => $id, 'modname' => 'cubereader', 'name' => 'English'], (object)['fullname' => 'Cube English'], (object)[]];
        }
        public static function view_url($cm): \moodle_url { return new \moodle_url('/mod/cubereader/view.php', ['id' => $cm->id]); }
    }
    final class source {
        public static function load($id, $manage = false): array { global $fixture; return $fixture['manifest']; }
    }
}
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    define('MOODLE_INTERNAL', true); define('PARAM_INT', 1); define('PARAM_ALPHA', 2); define('PARAM_ALPHANUMEXT', 3); define('PARAM_ALPHANUM', 4); define('PARAM_BOOL', 5);
    $fixture = require(__DIR__ . '/fixture.php');
    $plugin = $fixture['plugin'];
    $CFG = (object)['libdir' => __DIR__ . '/lib'];
    $string = []; require($plugin . '/lang/bg/local_cubereader.php');
    function s($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    function format_string($value) { return $value; }
    function get_string($key, $component = '', $a = null) {
        global $string;
        $value = $string[$key] ?? '[[' . $key . ']]';
        if (is_object($a)) { foreach ((array)$a as $k => $v) { $value = str_replace('{$a->' . $k . '}', (string)$v, $value); } }
        else if ($a !== null) { $value = str_replace('{$a}', (string)$a, $value); }
        return $value;
    }
    function required_param($key, $type) { return $key === 'id' ? 17 : null; }
    function optional_param($key, $default, $type) { global $fixture; return $fixture[$key] ?? $default; }
    function make_request_directory() { return __DIR__; }
    function send_temp_file($path, $filename) {
        echo json_encode(['download' => $filename, 'bytes' => base64_encode(file_get_contents($path))]); exit;
    }
    class moodle_exception extends \RuntimeException {}
    class moodle_url {
        private string $value;
        public function __construct($path, $params = []) { $this->value = $path . ($params ? '?' . http_build_query($params) : ''); }
        public function out($escaped = true) { return $escaped ? s($this->value) : $this->value; }
        public function __toString() { return $this->out(false); }
    }
    class html_writer {
        public static function attrs($attrs) {
            $out = ''; foreach ($attrs as $key => $value) { $out .= ' ' . $key . '="' . s($value) . '"'; } return $out;
        }
        public static function empty_tag($tag, $attrs = []) { return '<' . $tag . self::attrs($attrs) . '>'; }
        public static function span($content, $class = '') { return self::tag('span', $content, ['class' => $class]); }
        public static function tag($tag, $content, $attrs = []) { return '<' . $tag . self::attrs($attrs) . '>' . $content . '</' . $tag . '>'; }
        public static function div($content, $class = '') { return self::tag('div', $content, ['class' => $class]); }
        public static function link($url, $label, $attrs = []) { return self::tag('a', $label, ['href' => (string)$url] + $attrs); }
        public static function start_div($class = '') { return '<div class="' . s($class) . '">'; }
        public static function end_div() { return '</div>'; }
    }
    $PAGE = new class {
        public $requires;
        public function __construct() { $this->requires = new class { public function css($file) {} public function js_call_amd($name, $method, $args) {} }; }
        public function __call($method, $args) {}
    };
    $OUTPUT = new class {
        public function header() { return '<!doctype html><html lang="bg"><head><meta charset="utf-8"></head><body><main id="region-main">'; }
        public function footer() { return '</main></body></html>'; }
    };
    $DB = new class {
        public function get_records($table, $find, $sort = '') { global $fixture; return $fixture['entries']; }
    };
    require($plugin . '/classes/audio.php');
    require($plugin . '/classes/authoring.php');
}
