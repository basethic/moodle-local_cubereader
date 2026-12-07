<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Runs the actual export.php route with isolated Moodle page/DB doubles. No database or network.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$plugin = realpath(__DIR__ . '/..');
$fixture = ['plugin' => $plugin, 'manifest' => ['cmid' => 17, 'sourcehash' => 'current', 'voice' => 'george', 'accent' => 'en-GB',
    'tokens' => array_fill(0, 139, ['word' => 'story']), 'canmanage' => true,
    'approvedonly' => ($argv[1] ?? '') !== 'legacy'], 'entries' => [], 'download' => $argv[2] ?? '', 'batch' => $argv[3] ?? ''];
$card = ['surface' => 'shy', 'ipa' => '/ʃaɪ/', 'tts_text' => 'shy', 'translation_bg' => 'срамежлив'];
if (($argv[1] ?? 'mixed') !== 'empty') {
    $fixture['entries'][] = (object)['id' => 7, 'sourcehash' => 'current', 'payload' => json_encode($card), 'reviewed' => 0];
}
if (in_array($argv[1] ?? 'mixed', ['mixed', 'changed'], true)) {
    $card['surface'] = $card['tts_text'] = 'recently'; $card['ipa'] = '/ˈriːsəntli/'; $card['translation_bg'] = 'наскоро';
    $fixture['entries'][] = (object)['id' => 8, 'sourcehash' => 'current', 'payload' => json_encode($card), 'reviewed' => 1];
    $fixture['entries'][] = (object)['id' => 9, 'sourcehash' => 'current', 'payload' => json_encode($card), 'reviewed' => 1];
}
if (($argv[1] ?? '') === 'changed') { $fixture['entries'][1]->payload = str_replace('recently', 'just now', $fixture['entries'][1]->payload); }
$fixture['entries'][] = (object)['id' => 10, 'sourcehash' => 'old', 'payload' => json_encode($card), 'reviewed' => 1];
$dir = sys_get_temp_dir() . '/cr-export-' . bin2hex(random_bytes(8));
mkdir($dir . '/local/cubereader', 0700, true); mkdir($dir . '/lib');
file_put_contents($dir . '/lib/filelib.php', '<?php');
file_put_contents($dir . '/fixture.php', '<?php return ' . var_export($fixture, true) . ';');
copy(__DIR__ . '/fixtures/editorial_moodle_stub.php', $dir . '/config.php');
$route = getenv('CUBEREADER_TEST_ROUTE') === 'prepare' ? 'prepare' : 'export';
copy($plugin . '/' . $route . '.php', $dir . '/local/cubereader/' . $route . '.php');
register_shutdown_function(static function() use ($dir): void {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($dir);
});
require($dir . '/local/cubereader/' . $route . '.php');
