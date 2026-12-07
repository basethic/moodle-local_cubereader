<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('MOODLE_INTERNAL', true); define('PARAM_FILE', 'file');
class moodle_exception extends Exception {
    public function __construct($code, $component = '') { parent::__construct($code); }
}
class coding_exception extends Exception {}
class context_module { public static function instance($cmid) { return (object)['id' => 101]; } }
class memory_transaction { public function allow_commit() {} }
class memory_database {
    public array $entries = []; public array $audio = [];
    public function get_records($table, $where) { return $this->entries; }
    public function get_record($table, $where) {
        foreach ($this->audio as $row) {
            foreach ($where as $key => $value) { if ($row->$key !== $value) { continue 2; } }
            return clone $row;
        }
        return false;
    }
    public function start_delegated_transaction() { return new memory_transaction(); }
    public function insert_record($table, $row) { $row = clone $row; $row->id = count($this->audio) + 1; $this->audio[$row->id] = $row; return $row->id; }
    public function update_record($table, $row) { $this->audio[$row->id] = clone $row; }
}
class memory_files {
    public array $files = [];
    public function delete_area_files($context, $component, $area, $id) { unset($this->files[$id]); }
    public function create_file_from_string($info, $bytes) { $this->files[$info['itemid']] = $bytes; }
}
function clean_param($value, $type) { return $value; }
function get_file_storage() { global $fs; return $fs; }
foreach (['util', 'language', 'source', 'provider', 'audio', 'examples'] as $class) { require_once(__DIR__ . '/../classes/' . $class . '.php'); }
use local_cubereader\source;
use local_cubereader\provider;
use local_cubereader\audio;
use local_cubereader\examples;
use local_cubereader\util;
require_once(__DIR__ . '/fixtures/synthetic_wav.php');
$DB = new memory_database(); $fs = new memory_files(); $assertions = 0;
function verify($value, $message): void { global $assertions; if (!$value) { throw new RuntimeException($message); } $assertions++; }
function rejects($callback): void { try { $callback(); } catch (moodle_exception $error) { verify(true, 'Rejected'); return; } verify(false, 'Expected rejection'); }
$example = json_decode(examples::asset('example.json'), true);
$manifest = source::from_html($example['html']); $manifest['cmid'] = 17; $manifest['voice'] = 'george';
foreach ($manifest['tokens'] as $token) {
    $word = strtolower($token['word']); if (!isset($example['cards'][$word])) { continue; }
    $target = source::target($manifest, $token['id'], $token['id']);
    $raw = $example['cards'][$word]; $raw['surface'] = $target['surface'];
    $DB->entries[] = (object)['sourcehash' => $manifest['sourcehash'], 'payload' => util::json(provider::validate_card($raw, $target)),
        'unitstart' => $token['id'], 'unitend' => $token['id']];
}
$export = audio::export_data($manifest, $DB->entries, 'importqa010');
$path = tempnam(sys_get_temp_dir(), 'cubereader_audio_');
function bundle($path, $map, $example, $damage = false, $extra = false, $nomap = false, $prefix = ''): void {
    $zip = new ZipArchive(); $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if (!$nomap) { $zip->addFromString($prefix . 'cubereader-audio-map.json', util::json($map)); }
    foreach ($map['items'] as $item) {
        $bytes = cubereader_test_wav(strtolower($item['surface']));
        if ($damage) { $bytes[strlen($bytes) - 1] = "\1"; }
        $zip->addFromString($prefix . $item['filename'], $bytes);
    }
    if ($extra) { $zip->addFromString('../outside.wav', 'invalid'); }
    $zip->close();
}
try {
    bundle($path, $export['map'], $example);
    verify(audio::import_zip($path, $manifest, true) === 5, 'Import the five synthetic WAV test artifacts.');
    verify(audio::import_zip($path, $manifest) === 5, 'Listening confirmation is optional; importing identical bytes preserves prior confirmation.');
    verify(count($DB->audio) === 5 && count($fs->files) === 5, 'Create exactly five pronunciation records and files.');
    foreach ($DB->audio as $id => $row) { verify($row->reviewed === 1, 'Explicit listening confirmation is retained.'); verify(hash('sha256', $fs->files[$id]) === $row->sha256, 'Imported bytes match their checksum.'); }
    verify(audio::import_zip($path, $manifest, true) === 5 && count($DB->audio) === 5, 'Reimport updates matching identities without duplicates.');
    $original = array_map(fn($bytes) => hash('sha256', $bytes), $fs->files);
    $stale = $manifest; $stale['sourcehash'] = str_repeat('a', 64);
    rejects(fn() => audio::import_zip($path, $stale, true));
    $wrongvoice = $manifest; $wrongvoice['voice'] = 'lewis';
    rejects(fn() => audio::import_zip($path, $wrongvoice, true));
    $wrongmap = $export['map']; $wrongmap['accent'] = 'en-US';
    bundle($path, $wrongmap, $example); rejects(fn() => audio::import_zip($path, $manifest, true));
    $wrongmap = $export['map']; $wrongmap['items'][0]['ipa'] = '/wrong/';
    bundle($path, $wrongmap, $example); rejects(fn() => audio::import_zip($path, $manifest, true));
    $wrongmap = $export['map']; $wrongmap['items'][] = $wrongmap['items'][0];
    bundle($path, $wrongmap, $example); rejects(fn() => audio::import_zip($path, $manifest, true));
    bundle($path, $export['map'], $example, false, true);
    rejects(fn() => audio::import_zip($path, $manifest, true));
    bundle($path, $export['map'], $example, true, false);
    rejects(fn() => audio::import_zip($path, $manifest, true));
    verify(array_map(fn($bytes) => hash('sha256', $bytes), $fs->files) === $original, 'A rejected bundle cannot replace existing audio.');
    $DB->audio = []; $fs->files = [];
    $strict = $manifest; $strict['approvedonly'] = true;
    bundle($path, $export['map'], $example, false, false, true, 'tts-result/audio/');
    verify(audio::import_zip($path, $strict) === 5, 'Import draft-card audio in a nested WAV-only TTS ZIP without approval or a map.');
    foreach ($DB->audio as $row) { verify($row->reviewed === 0 && !str_contains($row->filename, '/'), 'Automatic import does not claim human listening and stores a safe basename.'); }
    rejects(fn() => audio::import_zip($path, $wrongvoice));
    rejects(fn() => audio::import_zip($path, $stale));
    $before = array_map(fn($bytes) => hash('sha256', $bytes), $fs->files);
    $originalentries = unserialize(serialize($DB->entries));
    foreach ($DB->entries as $entry) {
        $card = json_decode($entry->payload, true); $card['ipa'] = '/changed/'; $entry->payload = util::json($card);
    }
    rejects(fn() => audio::import_zip($path, $manifest));
    $DB->entries = $originalentries;
    bundle($path, $export['map'], $example, false, false, true);
    $zip = new ZipArchive(); $zip->open($path); $zip->addFromString('other/' . $export['map']['items'][0]['filename'], cubereader_test_wav('shy')); $zip->close();
    rejects(fn() => audio::import_zip($path, $manifest));
    bundle($path, $export['map'], $example, false, false, true);
    $zip = new ZipArchive(); $zip->open($path); $zip->addFromString('unknown.wav', cubereader_test_wav('shy')); $zip->close();
    rejects(fn() => audio::import_zip($path, $manifest));
    verify(array_map(fn($bytes) => hash('sha256', $bytes), $fs->files) === $before, 'Invalid automatic ZIPs cannot replace any audio.');
    bundle($path, $export['map'], $example, false, false, false, 'tts-result/');
    verify(audio::import_zip($path, $manifest, true) === 5, 'Legacy map-based import also supports a containing folder.');
    echo json_encode(['status' => 'PASS', 'assertions' => $assertions,
        'storage' => 'in-memory Moodle File API test double', 'synthetic_wav_files' => 5], JSON_PRETTY_PRINT) . PHP_EOL;
} finally { unlink($path); }
