<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Isolated verification of server-side JSON configuration and legacy Page hook registration.
namespace core\hook\output {
    final class before_standard_head_html_generation {
        public string $html = '';
        public function add_html($html): void { $this->html .= $html; }
    }
}
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    define('MOODLE_INTERNAL', true);
    define('MUST_EXIST', 2);
    class html_writer {
        public static function tag($tag, $content, $attributes) {
            $attrs = '';
            foreach ($attributes as $name => $value) { $attrs .= ' ' . $name . '="' . htmlspecialchars((string)$value, ENT_QUOTES) . '"'; }
            return '<' . $tag . $attrs . '>' . $content . '</' . $tag . '>';
        }
    }
    $string = []; require(__DIR__ . '/../lang/bg/local_cubereader.php');
    function get_string($key, $component = '') { global $string; return $string[$key] ?? '[[' . $key . ']]'; }
    function get_config($component, $key) { return 1; }
    function has_capability($capability, $context) { return true; }
    require(__DIR__ . '/../classes/util.php');
    require(__DIR__ . '/../classes/player.php');
    require(__DIR__ . '/../classes/hook_callbacks.php');
    $checks = 0;
    function verify($condition, $label): void {
        global $checks;
        if (!$condition) { throw new \RuntimeException($label); }
        $checks++;
    }
    $html = \local_cubereader\util::reader_config_html(5201);
    $dom = new \DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    $node = $dom->getElementById('cr-config-5201');
    verify($node !== null, 'Configuration has a module-specific ID.');
    verify($node->getAttribute('type') === 'application/json', 'Configuration is inert JSON.');
    $config = json_decode($node->textContent, true, 512, JSON_THROW_ON_ERROR);
    verify($config['cmid'] === 5201 && $config['build'] === '2026101603', 'Configuration identifies the current module and build.');
    verify($config['strings']['readerhint'] === $string['readerhint'], 'Bulgarian strings survive UTF-8 JSON transport.');
    $string['readerhint'] = '</script><script>alert("bad")</script>&';
    $html = \local_cubereader\util::reader_config_html(5201);
    verify(substr_count($html, '</script>') === 1, 'A language value cannot break out of the JSON element.');
    $dom = new \DOMDocument(); @$dom->loadHTML($html);
    $config = json_decode($dom->getElementById('cr-config-5201')->textContent, true, 512, JSON_THROW_ON_ERROR);
    verify($config['strings']['readerhint'] === $string['readerhint'], 'Escaping preserves the exact language value.');
    $requires = new class {
        public array $calls = [];
        public function css($file) {}
        public function strings_for_js($keys, $component) {}
        public function js_call_amd($name, $method, $args = []) { $this->calls[] = [$name, $method, $args]; }
    };
    $DB = new class {
        public function record_exists($table, $find) { return true; }
        public function get_record($table, $find, $fields, $strict) { return (object)['enabled' => 1]; }
    };
    $PAGE = (object)['pagetype' => 'mod-page-view', 'cm' => (object)['id' => 5201, 'modname' => 'page'],
        'context' => (object)[], 'requires' => $requires];
    $hook = new \core\hook\output\before_standard_head_html_generation();
    \local_cubereader\hook_callbacks::before_head($hook);
    verify($requires->calls[0] === ['local_cubereader/reader_runtime_030', 'init', [5201]], 'Legacy Page registers the fresh module ID.');
    verify(str_contains($hook->html, 'cr-config-5201'), 'Legacy Page has configuration in the head.');
    $PAGE->pagetype = 'mod-cubereader-view'; $PAGE->cm->modname = 'cubereader'; $PAGE->cm->instance = 10;
    $hook = new \core\hook\output\before_standard_head_html_generation();
    \local_cubereader\hook_callbacks::before_head($hook);
    verify($requires->calls[2] === ['local_cubereader/reader_runtime_030', 'init', [5201]], 'Activity hook also registers the fresh module ID.');
    verify($hook->html === '', 'Activity view owns its body configuration without duplicate IDs.');
    echo json_encode(['status' => 'PASS', 'assertions' => $checks], JSON_PRETTY_PRINT) . PHP_EOL;
}
