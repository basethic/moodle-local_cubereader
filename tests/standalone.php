<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Run with PHP 8.1+ and dom, mbstring, zip extensions; no Moodle database is required.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('MOODLE_INTERNAL', true);
class moodle_exception extends Exception {
    public function __construct($code, $component = '') { parent::__construct($code); }
}
require_once(__DIR__ . '/../classes/util.php');
require_once(__DIR__ . '/../classes/language.php');
require_once(__DIR__ . '/../classes/source.php');
require_once(__DIR__ . '/../classes/provider.php');
require_once(__DIR__ . '/../classes/audio.php');
require_once(__DIR__ . '/../classes/examples.php');
require_once(__DIR__ . '/fixtures/synthetic_wav.php');
use local_cubereader\source;
use local_cubereader\provider;
use local_cubereader\audio;
use local_cubereader\util;
$count = 0;
function check($condition, string $message): void {
    global $count;
    if (!$condition) { throw new RuntimeException($message); }
    $count++;
}
function rejects(callable $callable, string $message): void {
    try { $callable(); } catch (moodle_exception $error) { check(true, $message); return; }
    check(false, $message);
}
$example = json_decode(\local_cubereader\examples::asset('example.json'), true);
$manifest = source::from_html($example['html']);
$manifest['cmid'] = 17; $manifest['voice'] = 'george';
check(count($manifest['tokens']) === 122, 'Extract the complete original demonstration.');
check(str_starts_with($manifest['text'], 'Maya visits a small library') && str_ends_with($manifest['text'], 'again next week.'), 'Preserve source beginning and ending.');
check(source::from_html('<p>Hello</p><p>world.</p>')['text'] === 'Hello world.', 'Block elements separate words.');
$inline = source::from_html('<div class="cube-reader"><p>😀 A mis<strong>take</strong> isn’t bad.</p><audio>ignore</audio><a href="/">ignore</a></div><p>Not the story.</p>');
check($inline['text'] === "😀 A mistake isn't bad.", 'Canonical text handles inline nodes, apostrophes, emoji and excluded media.');
check($inline['tokens'][1]['word'] === 'mistake' && $inline['tokens'][1]['start'] === 4, 'Offsets count Unicode code points.');
rejects(fn() => source::from_html('<div class="cube-reader">One.</div><div class="cube-reader">Two.</div>'), 'Reject ambiguous roots.');
rejects(fn() => source::target($manifest, -1, 0), 'Reject negative token ids.');
rejects(fn() => source::target($manifest, 0, 8), 'Reject overlong phrases.');
rejects(fn() => source::target($manifest, 1, 99999), 'Reject fabricated positions.');
rejects(fn() => source::from_html('<p>Hello world.</p>', 'A2', 'en-GB', 'fr', 'bg'), 'Do not pretend an untested language is supported.');
$two = source::from_html('<p>One two. Three four.</p>');
rejects(fn() => source::target($two, 1, 2), 'Reject phrases across sentences.');
check(source::target($two, 0, 1)['surface'] === 'One two', 'Select an exact server-owned phrase.');
check($manifest['sourcehash'] !== source::from_html($example['html'], 'B1')['sourcehash'], 'Level invalidates context version.');
check($manifest['sourcehash'] !== source::from_html($example['html'] . 'Changed.')['sourcehash'], 'Content change invalidates cards.');
$entries = [];
foreach ($manifest['tokens'] as $token) {
    $word = strtolower($token['word']);
    if (!isset($example['cards'][$word])) { continue; }
    $target = source::target($manifest, $token['id'], $token['id']);
    $raw = $example['cards'][$word]; $raw['surface'] = $target['surface'];
    $card = provider::validate_card($raw, $target);
    check($card['surface'] === $target['surface'], 'Validate supplied curated card.');
    $entries[] = (object)['sourcehash' => $manifest['sourcehash'], 'payload' => util::json($card),
        'unitstart' => $token['id'], 'unitend' => $token['id']];
    $bad = $raw; $bad['translation_bg'] = '<script>alert(1)</script>';
    rejects(fn() => provider::validate_card($bad, $target), 'Reject model HTML.');
    $bad = $raw; $bad['surface'] = 'another word';
    rejects(fn() => provider::validate_card($bad, $target), 'Reject wrong target.');
    $bad = $raw; $bad['ipa'] = '';
    rejects(fn() => provider::validate_card($bad, $target), 'Require IPA.');
}
$export = audio::export_data($manifest, $entries, 'qa010');
check(count($export['manifest']['items']) === 5, 'Deduplicate repeated words for TTS.');
check($export['map']['items'][0]['context'] !== '', 'Sidecar context comes from the real server-owned sentence.');
check(array_sum(array_column($export['map']['items'], 'occurrences')) === count($entries), 'Deduplication retains the full occurrence count.');
check(!array_diff(array_keys($export['manifest']), ['version', 'voice', 'speed', 'target_peak_dbfs', 'leading_padding_ms', 'trailing_padding_ms', 'items']), 'Manifest contains only the Cube TTS v0.5.9 contract fields.');
foreach ($export['manifest']['items'] as $item) {
    check($item['mode'] === 'isolated_word' && $item['speed'] === 1.0, 'Isolated-word mode is explicit.');
}
$strict = $manifest; $strict['approvedonly'] = true;
check(count(audio::export_data($strict, $entries, 'qa030')['manifest']['items']) === 5, 'TTS preparation includes drafts even when publication remains reviewed-only.');
$reviewed = array_map(static function($entry) { $out = clone $entry; $out->reviewed = 1; return $out; }, $entries);
check(count(audio::export_data($strict, $reviewed, 'qa020')['manifest']['items']) === 5, 'Reviewed cards can be exported for TTS.');
check($export['manifest']['target_peak_dbfs'] === -3, 'TTS peak level is explicit.');
check($export['review']['ipa_is_not_sent_to_tts'] === true, 'Report distinguishes contextual IPA from text-only TTS input.');
$ambiguous = $entries[0]; $firstcard = json_decode($ambiguous->payload, true);
$firstcard['surface'] = $firstcard['tts_text'] = 'read'; $firstcard['ipa'] = '/riːd/';
$ambiguous = (object)['sourcehash' => $manifest['sourcehash'], 'payload' => util::json($firstcard)];
$secondcard = $firstcard; $secondcard['ipa'] = '/red/';
$variants = audio::export_data($strict, [$ambiguous, (object)['sourcehash' => $manifest['sourcehash'], 'payload' => util::json($secondcard)]], 'variants');
check(count($variants['manifest']['items']) === 2, 'Different IPA variants are never merged into one recording identity.');
check(in_array('multiple_ipa', $variants['review']['items'][0]['pronunciation_flags']), 'Flag identical TTS text with different contextual IPA.');
check(in_array('heteronym', $variants['review']['items'][0]['pronunciation_flags']), 'Flag known heteronyms without blocking export.');
check(in_array('weak_form', audio::pronunciation_flags(['surface' => 'a'])), 'Flag function words whose isolated reading may differ from contextual IPA.');
check(in_array('contraction', audio::pronunciation_flags(['surface' => "I'm"])), 'Contractions are explicit in the non-blocking report.');
$card = json_decode($entries[0]->payload, true);
$key = audio::key($manifest, $card);
$changed = $card; $changed['ipa'] = '/other/';
check($key !== audio::key($manifest, $changed), 'IPA binds audio identity.');
$changed = $manifest; $changed['voice'] = 'lewis';
check($key !== audio::key($changed, $card), 'Voice binds audio identity.');
foreach (array_keys($example['cards']) as $word) {
    $bytes = cubereader_test_wav($word);
    check(audio::validate_wav($bytes)['duration'] > 0.25, 'Validate complete synthetic PCM WAV.');
    rejects(fn() => audio::validate_wav(substr($bytes, 0, -20)), 'Reject a truncated WAV.');
    $broken = $bytes; $broken[strlen($broken) - 1] = "\1";
    rejects(fn() => audio::validate_wav($broken), 'Reject damaged padding.');
}
check(provider::valid_url('https://api.deepseek.com/chat/completions', false), 'Accept a configured public HTTPS endpoint.');
foreach (['http://api.deepseek.com', 'https://127.0.0.1/a', 'https://10.0.0.1/a', 'https://localhost/a',
        'https://user:pass@example.com/a', 'https://example.com:8443/a', 'https://[::1]/a'] as $url) {
    check(!provider::valid_url($url, false), 'Reject unsafe endpoint: ' . $url);
}
$profile = ['apiurl' => 'https://api.deepseek.com/chat/completions', 'model' => 'configured-model', 'jsonmode' => true, 'apikey' => 'secret-one'];
$hash = provider::fingerprint($profile); $profile['apikey'] = 'secret-two';
check($hash === provider::fingerprint($profile), 'Credential rotation does not invalidate shared cards.');
// Verify the actual response boundary for teacher-only review URLs and learner drafts.
require_once(__DIR__ . '/../classes/lookup_service.php');
class moodle_url {
    private string $url;
    public function __construct($path, $params) { $this->url = $path . '?' . http_build_query($params); }
    public function out($escaped = true) { return $this->url; }
}
$DB = new class { public function get_record($table, $params) { return false; } };
$entry = clone $reviewed[0]; $entry->id = 7;
$strict['canmanage'] = true;
$response = \local_cubereader\lookup_service::response($entry, $strict, 1, true);
check(str_ends_with(json_decode($response['payload'], true)['edit_url'], 'edit.php?id=7'), 'Teachers receive the exact card review link.');
$strict['canmanage'] = false;
$response = \local_cubereader\lookup_service::response($entry, $strict, 2, true);
check(!isset(json_decode($response['payload'], true)['edit_url']), 'Learners do not receive editorial links.');
$entry->reviewed = 0;
$response = \local_cubereader\lookup_service::response($entry, $strict, 3, true);
check($response['status'] === 'notprepared' && $response['payload'] === '', 'Editorial learners receive neither draft text nor review links.');
if (isset($argv[1])) { file_put_contents($argv[1], util::json($manifest)); }
echo json_encode(['status' => 'PASS', 'assertions' => $count, 'tokens' => count($manifest['tokens']),
    'tts_items' => count($export['manifest']['items'])], JSON_PRETTY_PRINT) . PHP_EOL;
