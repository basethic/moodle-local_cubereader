<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Offline no-Moodle contract checks. Real Moodle installation/cron QA still required. */
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    define('MOODLE_INTERNAL', true);
    if (!function_exists('mb_strlen')) { function mb_strlen($s, $enc='UTF-8') { return strlen($s); } }
    function s($v) { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    function check(bool $value, string $message): void {
        static $checks = 0;
        if (!$value) { throw new \RuntimeException('FAIL ' . $message); }
        echo 'PASS ' . ++$checks . ': ' . $message . "\n";
    }
    function failcheck(callable $fn, string $message): void {
        try { $fn(); } catch (\InvalidArgumentException $e) { check(true, $message); return; }
        check(false, $message);
    }
}
namespace local_cubereader {
    class language {
        public static function profile(string $source, string $target): array {
            return ['voices' => ['george','lewis']];
        }
    }
    class source {
        public static function from_html(string $html, string $level, string $accent, string $a, string $b): array {
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tokens = array_map(static fn($word, $i) => ['id' => $i, 'word' => $word, 'sentence' => 0],
                preg_split('/\s+/', trim($text)), range(0, count(preg_split('/\s+/', trim($text)))-1));
            return ['sourcehash' => hash('sha256', $text . $level . $accent), 'tokens' => $tokens];
        }
    }
    class preparation { public static function expressions(array $m): array { return []; } }
    require_once(__DIR__ . '/../classes/batch.php');
    require_once(__DIR__ . '/../classes/audio.php');
}
namespace {
    $one = ['key'=>'unit-01','name'=>'First & <Unsafe> Test','section'=>0,
        'cefr'=>'A1','voice'=>'lewis','text'=>'I meet my friend at the station. We talk about our new English course.'];
    failcheck(fn()=>\local_cubereader\batch::decode(json_encode(['version'=>1,'stories'=>[$one]], JSON_UNESCAPED_UNICODE)), 'HTML title rejected');
    $one['name'] = 'First & Safe Test';
    $sample = ['version'=>1,'stories'=>[$one]];
    $entries = \local_cubereader\batch::decode(json_encode($sample));
    check(count($entries) === 1, 'one story parsed');
    check($entries[0]['words'] >= 10, 'token count');
    check(str_contains($entries[0]['html'], 'cube-reader'), 'correct reader container');
    check(str_contains($entries[0]['html'], '&amp;') === false, 'text unchanged in safe sample');
    $xss = $one; $xss['text'] = 'Some English words and <script>alert("X")</script> remain plain text after import.';
    $sanitised = \local_cubereader\batch::story_html($xss['text']);
    check(str_contains($sanitised, '&lt;script&gt;'), 'unsafe HTML escaped');
    check(!str_contains($sanitised, '<script>'), 'script never executable');
    $two = $one; $two['name'] = 'Second';
    failcheck(fn()=>\local_cubereader\batch::decode(json_encode(['version'=>1,'stories'=>[$one,$two]])), 'duplicate key rejected');
    $two['key'] = 'unit-02'; $two['section'] = 31;
    failcheck(fn()=>\local_cubereader\batch::decode(json_encode(['version'=>1,'stories'=>[$two]])), 'unsafe section rejected');
    $two['section'] = 1; $two['voice'] = 'unapproved';
    failcheck(fn()=>\local_cubereader\batch::decode(json_encode(['version'=>1,'stories'=>[$two]])), 'unknown voice rejected');
    $two['voice'] = 'lewis'; $two['unknown'] = 'value';
    failcheck(fn()=>\local_cubereader\batch::decode(json_encode(['version'=>1,'stories'=>[$two]])), 'unknown fields rejected');
    failcheck(fn()=>\local_cubereader\batch::decode('invalid JSON'), 'invalid JSON rejected');
    failcheck(fn()=>\local_cubereader\batch::decode(str_repeat('x', 450001)), 'size limit enforced');
    $items = array_map(static fn($i) => ['filename'=>'t'.$i.'.wav','id'=>(string)$i,'text'=>'hello'], range(1, 201));
    $foraudio = ['version'=>'cubereader-test','voice'=>'lewis','items'=>$items];
    foreach ([1,100,101,201] as $size) {
        $foraudio['items'] = array_slice($items, 0, $size);
        $parts = \local_cubereader\audio::split_manifest($foraudio);
        check(count($parts) === (int)ceil($size/100), "audio $size split count");
        check(array_sum(array_map(static fn($chunk) => count($chunk['items']),$parts)) === $size, "audio $size no missing items");
        check(max(array_map(static fn($chunk) => count($chunk['items']),$parts)) <= 100, "audio $size bounded");
    }
    echo "Batch 0.5.0 standalone contract complete.\n";
}
