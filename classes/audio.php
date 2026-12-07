<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class audio {
    /** DB metadata alone is not enough: verify that an imported stored WAV still exists. */
    public static function present_keys(int $cmid): array {
        global $DB;
        $context = \context_module::instance($cmid);
        $files = get_file_storage()->get_area_files($context->id, 'local_cubereader',
            'pronunciation', false, 'id', false);
        $actual = [];
        foreach ($files as $file) {
            if (!$file->is_directory() && $file->get_filesize() > 0) {
                $actual[$file->get_itemid()][$file->get_filename()] = true;
            }
        }
        $ready = [];
        foreach ($DB->get_records('local_cubereader_audio', ['cmid' => $cmid]) as $row) {
            if (isset($actual[$row->id][$row->filename])) { $ready[$row->audiokey] = true; }
        }
        return $ready;
    }

    public static function key(array $manifest, array $card): string {
        return hash('sha256', util::json([1, $card['surface'], $card['ipa'],
            $card['tts_text'] ?? $card['surface'], $manifest['voice'], $manifest['accent']]));
    }
    public static function url(array $manifest, array $card): string {
        global $DB;
        $row = $DB->get_record('local_cubereader_audio',
            ['cmid' => $manifest['cmid'], 'audiokey' => self::key($manifest, $card)]);
        if (!$row || (!empty($manifest['approvedonly']) && empty($manifest['canmanage']) && empty($row->reviewed))) {
            return '';
        }
        return \moodle_url::make_pluginfile_url(\context_module::instance($manifest['cmid'])->id,
            'local_cubereader', 'pronunciation', $row->id, '/', $row->filename)->out(false);
    }
    public static function export_data(array $manifest, array $entries, ?string $version = null): array {
        $version = $version ?? gmdate('Ymd_His');
        $items = [];
        $map = [];
        foreach ($entries as $entry) {
            if ($entry->sourcehash !== $manifest['sourcehash']) {
                continue;
            }
            // Export is preparation, not publication: editorial drafts are valid TTS inputs.
            $card = json_decode($entry->payload, true, 16, JSON_THROW_ON_ERROR);
            $key = self::key($manifest, $card);
            if (isset($map[$key])) {
                $map[$key]['occurrences']++;
                $map[$key]['card_reviewed'] = $map[$key]['card_reviewed'] || !empty($entry->reviewed);
                continue;
            }
            $filename = 'cr_' . substr($key, 0, 24) . '_' . $version . '.wav';
            $text = trim($card['tts_text'] ?? $card['surface']);
            $mode = preg_match("/^[A-Za-z]+(?:['-][A-Za-z]+)*$/", $text) ? 'isolated_word' : 'normal';
            $items[] = ['id' => 'cr-' . substr($key, 0, 24) . '-' . $version,
                'filename' => $filename, 'text' => $text, 'mode' => $mode, 'voice' => $manifest['voice'], 'speed' => 1.0];
            $map[$key] = ['audiokey' => $key, 'filename' => $filename, 'surface' => $card['surface'],
                'ipa' => $card['ipa'], 'tts_text' => $text,
                'translation' => $card['translation_bg'], 'card_reviewed' => !empty($entry->reviewed),
                'context' => isset($entry->unitstart, $entry->unitend, $manifest['tokens'], $manifest['sentences'])
                    ? mb_substr(source::target($manifest, $entry->unitstart, $entry->unitend)['sentence'], 0, 500, 'UTF-8') : '',
                'occurrences' => 1, 'pronunciation_flags' => self::pronunciation_flags($card)];
        }
        $variants = [];
        foreach ($map as $item) { $variants[mb_strtolower($item['tts_text'], 'UTF-8')][$item['ipa']] = true; }
        $attention = [];
        foreach ($map as &$item) {
            if (count($variants[mb_strtolower($item['tts_text'], 'UTF-8')]) > 1) { $item['pronunciation_flags'][] = 'multiple_ipa'; }
            if ($item['pronunciation_flags']) { $attention[] = $item; }
        }
        unset($item);
        return ['manifest' => ['version' => 'cubereader-' . $version, 'voice' => $manifest['voice'],
            'speed' => 1.0, 'target_peak_dbfs' => -3, 'leading_padding_ms' => 60, 'trailing_padding_ms' => 160, 'items' => $items],
            'map' => ['format' => 'cubereader-audio-v1', 'sourcehash' => $manifest['sourcehash'],
                'voice' => $manifest['voice'], 'accent' => $manifest['accent'], 'items' => array_values($map)],
            'review' => ['format' => 'cubereader-pronunciation-review-v1', 'sourcehash' => $manifest['sourcehash'],
                'text_only_tts' => true, 'ipa_is_not_sent_to_tts' => true, 'recordings' => count($items),
                'attention_count' => count($attention), 'items' => $attention]];
    }
    /** Split any approved TTS manifest into independently valid <=100-item requests. */
    public static function split_manifest(array $manifest): array {
        if (!isset($manifest['version'], $manifest['items']) || !is_array($manifest['items'])) {
            throw new \InvalidArgumentException('Invalid TTS manifest.');
        }
        $chunks = array_chunk($manifest['items'], 100);
        $result = [];
        foreach ($chunks as $i => $items) {
            $part = $manifest;
            if (count($manifest['items']) > 100) {
                $part['version'] .= '-part-' . ($i + 1);
            }
            $part['items'] = $items;
            $result[] = $part;
        }
        return $result;
    }

    public static function pronunciation_flags(array $card): array {
        $word = mb_strtolower($card['surface'], 'UTF-8');
        $flags = [];
        if (in_array($word, ['read', 'live', 'lives', 'lead', 'wind', 'wound', 'tear', 'bow', 'close', 'use', 'used',
                'record', 'present', 'produce', 'object', 'project', 'minute', 'bass', 'row', 'refuse', 'content',
                'desert', 'alternate', 'separate', 'house'], true)) { $flags[] = 'heteronym'; }
        if (in_array($word, ['a', 'an', 'the', 'to', 'of', 'and', 'for', 'can', 'have', 'has', 'had', 'do', 'does',
                'was', 'were', 'as', 'at'], true)) { $flags[] = 'weak_form'; }
        if (str_contains($word, "'")) { $flags[] = 'contraction'; }
        return $flags;
    }
    public static function validate_wav(string $bytes): array {
        if (strlen($bytes) < 44 || strlen($bytes) > 4000000 || substr($bytes, 0, 4) !== 'RIFF'
                || substr($bytes, 8, 4) !== 'WAVE') {
            throw new \moodle_exception('invalidwav', 'local_cubereader');
        }
        $size = strlen($bytes);
        $declared = unpack('Vlength', substr($bytes, 4, 4))['length'] + 8;
        if ($declared !== $size) {
            throw new \moodle_exception('invalidwav', 'local_cubereader');
        }
        $fmt = null;
        $data = null;
        for ($offset = 12; $offset + 8 <= $size;) {
            $tag = substr($bytes, $offset, 4);
            $length = unpack('Vlength', substr($bytes, $offset + 4, 4))['length'];
            if ($length > $size - $offset - 8) {
                throw new \moodle_exception('invalidwav', 'local_cubereader');
            }
            if ($tag === 'fmt ' && $length >= 16) {
                $fmt = unpack('vformat/vchannels/Vrate/Vbyterate/vblock/vbits', substr($bytes, $offset + 8, 16));
            }
            if ($tag === 'data') {
                $data = substr($bytes, $offset + 8, $length);
            }
            $offset += 8 + $length + ($length % 2);
        }
        if (!$fmt || $data === null || $fmt['format'] !== 1 || $fmt['channels'] !== 1 || $fmt['rate'] !== 24000
                || $fmt['bits'] !== 16 || $fmt['block'] !== 2 || $fmt['byterate'] !== 48000
                || strlen($data) % 2 || strlen($data) < 12000 || strlen($data) > 960000) {
            throw new \moodle_exception('invalidwav', 'local_cubereader');
        }
        if (substr($data, 0, 2880) !== str_repeat("\0", 2880)
                || substr($data, -7680) !== str_repeat("\0", 7680)
                || trim($data, "\0") === '') {
            throw new \moodle_exception('invalidwav', 'local_cubereader');
        }
        return ['duration' => strlen($data) / 48000, 'sha256' => hash('sha256', $bytes)];
    }
    public static function save(array $manifest, string $key, string $filename, string $bytes, bool $reviewed = false): void {
        global $DB;
        $qa = self::validate_wav($bytes);
        $filename = clean_param($filename, PARAM_FILE);
        if (!preg_match('/^[a-zA-Z0-9_-]+\.wav$/', $filename) || strlen($filename) > 100) {
            throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
        }
        $context = \context_module::instance($manifest['cmid']);
        $row = $DB->get_record('local_cubereader_audio', ['cmid' => $manifest['cmid'], 'audiokey' => $key]);
        $reviewed = $reviewed || ($row && !empty($row->reviewed) && hash_equals($row->sha256, $qa['sha256']));
        $fs = get_file_storage();
        $transaction = $DB->start_delegated_transaction();
        if ($row) {
            $fs->delete_area_files($context->id, 'local_cubereader', 'pronunciation', $row->id);
            $row->filename = $filename;
            $row->sha256 = $qa['sha256'];
            $row->timecreated = time();
            $row->reviewed = (int)$reviewed;
            $DB->update_record('local_cubereader_audio', $row);
        } else {
            $row = (object)['cmid' => $manifest['cmid'], 'audiokey' => $key,
                'filename' => $filename, 'sha256' => $qa['sha256'], 'timecreated' => time(), 'reviewed' => (int)$reviewed];
            $row->id = $DB->insert_record('local_cubereader_audio', $row);
        }
        $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'local_cubereader',
            'filearea' => 'pronunciation', 'itemid' => $row->id, 'filepath' => '/', 'filename' => $filename,
            'mimetype' => 'audio/wav'], $bytes);
        $transaction->allow_commit();
    }
    public static function import_zip(string $path, array $manifest, bool $listened = false): int {
        global $DB;
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
        }
        try {
            if ($zip->numFiles > 4500) {
                throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
            }
            $total = 0;
            $names = [];
            $byname = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'];
                if (isset($names[$name]) || str_contains($name, '..') || str_contains($name, '\\')
                        || str_starts_with($name, '/') || str_contains($name, ':') || strlen($name) > 160
                        || $stat['size'] > 16000000) {
                    throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
                }
                $names[$name] = true;
                if (!str_ends_with($name, '/')) { $byname[basename($name)][] = $name; }
                $total += $stat['size'];
            }
            if ($total > 100000000) {
                throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
            }
            $entries = $DB->get_records('local_cubereader_entry',
                ['cmid' => $manifest['cmid'], 'sourcehash' => $manifest['sourcehash']]);
            $expected = self::export_data($manifest, $entries)['map']['items'];
            $allowed = array_column($expected, null, 'audiokey');
            if (isset($byname['cubereader-audio-map.json'])) {
                if (count($byname['cubereader-audio-map.json']) !== 1) { throw new \moodle_exception('invalidaudiopackage', 'local_cubereader'); }
                $raw = $zip->getFromName($byname['cubereader-audio-map.json'][0]);
                if (!is_string($raw) || strlen($raw) > 16000000) { throw new \moodle_exception('invalidaudiopackage', 'local_cubereader'); }
                $map = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
                if (($map['format'] ?? '') !== 'cubereader-audio-v1'
                        || ($map['sourcehash'] ?? '') !== $manifest['sourcehash']
                        || ($map['voice'] ?? '') !== $manifest['voice'] || ($map['accent'] ?? '') !== $manifest['accent']
                        || !is_array($map['items'] ?? null)) { throw new \moodle_exception('sourcechanged', 'local_cubereader'); }
            } else {
                // A TTS result ZIP needs no manually inserted map: original filenames bind to current keys.
                $prefixes = [];
                foreach ($allowed as $key => $item) { $prefixes[substr($key, 0, 24)][] = $key; }
                $map = ['items' => []];
                foreach ($byname as $filename => $paths) {
                    if (!preg_match('/\.wav$/i', $filename)) { continue; }
                    if (count($paths) !== 1 || !preg_match('/^cr_([a-f0-9]{24})_[a-zA-Z0-9_-]+\.wav$/D', $filename, $match)
                            || count($prefixes[$match[1]] ?? []) !== 1) {
                        throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
                    }
                    $item = $allowed[$prefixes[$match[1]][0]];
                    $item['filename'] = $filename;
                    $map['items'][] = $item;
                }
            }
            $seen = [];
            $pending = [];
            foreach ($map['items'] as $item) {
                $key = $item['audiokey'] ?? '';
                $filename = $item['filename'] ?? '';
                if (!is_string($key) || !isset($allowed[$key]) || isset($seen[$key]) || !is_string($filename)
                        || strlen($filename) > 100 || !preg_match('/^[a-zA-Z0-9_-]+\.wav$/D', $filename)) {
                    throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
                }
                foreach (['surface', 'ipa', 'tts_text'] as $field) {
                    if (($item[$field] ?? null) !== $allowed[$key][$field]) {
                        throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
                    }
                }
                $seen[$key] = true;
                if (count($byname[$filename] ?? []) !== 1) { throw new \moodle_exception('invalidaudiopackage', 'local_cubereader'); }
                $bytes = $zip->getFromName($byname[$filename][0]);
                if (!is_string($bytes)) {
                    throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
                }
                self::validate_wav($bytes);
                $pending[] = [$key, $filename, $byname[$filename][0]];
            }
            if (!$pending) {
                throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
            }
            // Validate the whole bundle before changing any existing audio.
            $transaction = $DB->start_delegated_transaction();
            foreach ($pending as [$key, $filename, $archivepath]) {
                self::save($manifest, $key, $filename, $zip->getFromName($archivepath), $listened);
            }
            $transaction->allow_commit();
            return count($pending);
        } catch (\JsonException $error) {
            throw new \moodle_exception('invalidaudiopackage', 'local_cubereader');
        } finally {
            $zip->close();
        }
    }
}
