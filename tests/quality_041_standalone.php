<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// CubeReader 0.4.1: phrase-inclusive quality counters, without Moodle bootstrap.
namespace local_cubereader {
    final class audio {
        public static function key(array $manifest, array $card): string {
            return 'audio:' . strtolower($card['surface']);
        }
    }
}
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    define('MOODLE_INTERNAL', true);
    require __DIR__ . '/../classes/preparation.php';
    require __DIR__ . '/../classes/quality.php';
    function get_string($key, $component = '') { return $key; }
    class html_writer {
        public static function tag($tag, $value) { return "<$tag>$value</$tag>"; }
        public static function div($value, $class = '') { return '<div class="' . $class . '">' . $value . '</div>'; }
    }
    $manifest = [
        'cmid' => 10, 'sourcehash' => 'example',
        'tokens' => [
            ['id' => 0, 'word' => 'Of', 'sentence' => 0],
            ['id' => 1, 'word' => 'course', 'sentence' => 0],
            ['id' => 2, 'word' => 'I', 'sentence' => 0],
            ['id' => 3, 'word' => 'agree', 'sentence' => 0],
        ],
    ];
    $entries = [
        (object)['unitstart' => 0, 'unitend' => 0, 'reviewed' => 1,
            'payload' => json_encode(['surface' => 'Of'])],
        (object)['unitstart' => 0, 'unitend' => 1, 'reviewed' => 0,
            'payload' => json_encode(['surface' => 'Of course'])],
    ];
    $DB = new class($entries) {
        public function __construct(private array $entries) {}
        public function get_records($table, $args) {
            if ($table === 'local_cubereader_entry') { return $this->entries; }
            if ($table === 'local_cubereader_audio') {
                return [(object)['audiokey' => 'audio:of course']];
            }
            return [];
        }
    };
    $html = \local_cubereader\quality::dashboard($manifest);
    $checks = [
        '<strong>5</strong><span>qualitywords</span>',
        '<strong>2</strong><span>qualitydrafts</span>',
        '<strong>1</strong><span>qualityapproved</span>',
        '<strong>1</strong><span>qualityaudio</span>',
    ];
    foreach ($checks as $expected) {
        if (!str_contains($html, $expected)) { throw new \RuntimeException('Quality count missing: ' . $expected); }
    }
    echo json_encode(['status' => 'PASS', 'checks' => count($checks), 'phrases' => 1]);
}
