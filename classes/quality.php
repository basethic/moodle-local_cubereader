<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
/** Editorial status is explicit; format validation is never a claim of linguistic accuracy. */
final class quality {
    public static function audio_is_current(int $cmid, \stdClass $audio): bool {
        global $DB;
        $manifest = source::load($cmid);
        $entries = $DB->get_records('local_cubereader_entry', ['cmid' => $cmid, 'sourcehash' => $manifest['sourcehash']]);
        foreach ($entries as $entry) {
            if (!empty($manifest['approvedonly']) && !$manifest['canmanage'] && !$entry->reviewed) { continue; }
            $card = json_decode($entry->payload, true, 16, JSON_THROW_ON_ERROR);
            if (hash_equals($audio->audiokey, audio::key($manifest, $card))) { return true; }
        }
        return false;
    }
    public static function audio_label(array $manifest, array $card): string {
        global $DB;
        $row = $DB->get_record('local_cubereader_audio', ['cmid' => $manifest['cmid'], 'audiokey' => audio::key($manifest, $card)]);
        return get_string(!$row ? 'audiomissing' : (!empty($row->reviewed) ? 'audioreviewed' : 'audiounreviewed'), 'local_cubereader');
    }
    public static function dashboard(array $manifest): string {
        global $DB;
        $entries = $DB->get_records('local_cubereader_entry', ['cmid' => $manifest['cmid'], 'sourcehash' => $manifest['sourcehash']]);
        $audio = $DB->get_records('local_cubereader_audio', ['cmid' => $manifest['cmid']]);
        $audios = [];
        foreach ($audio as $record) { $audios[$record->audiokey] = $record; }
        // Each word AND each curated expression is an independent learning unit.
        $expected = [];
        foreach ($manifest['tokens'] as $token) {
            $expected[$token['id'] . ':' . $token['id']] = true;
        }
        foreach (preparation::expressions($manifest) as $expression) {
            $expected[$expression['start'] . ':' . $expression['end']] = true;
        }
        $words = []; $approved = 0; $voiced = 0;
        foreach ($entries as $entry) {
            $unit = $entry->unitstart . ':' . $entry->unitend;
            if (!isset($expected[$unit]) || isset($words[$unit])) { continue; }
            $words[$unit] = true;
            if ($entry->reviewed) { $approved++; }
            $card = json_decode($entry->payload, true, 16, JSON_THROW_ON_ERROR);
            $key = audio::key($manifest, $card);
            if (isset($audios[$key])) { $voiced++; }
        }
        $stats = ['qualitywords' => count($expected), 'qualitydrafts' => count($words),
            'qualityapproved' => $approved, 'qualityaudio' => $voiced];
        $html = '';
        foreach ($stats as $label => $number) {
            $html .= \html_writer::div(\html_writer::tag('strong', (string)$number)
                . \html_writer::tag('span', get_string($label, 'local_cubereader')), 'cr-stat');
        }
        return \html_writer::div($html, 'cr-quality')
            . \html_writer::div(get_string('qualityhelp', 'local_cubereader'), 'alert alert-info');
    }
}
