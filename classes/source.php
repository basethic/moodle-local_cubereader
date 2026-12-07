<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
/** The server owns the text, offsets and context. Client-supplied prose is never accepted. */
final class source {
    public const TOKENIZER = 1;
    public const SKIP = ['script', 'style', 'audio', 'video', 'iframe', 'object', 'svg', 'button', 'select', 'textarea', 'a'];
    public const BLOCKS = ['p', 'div', 'section', 'article', 'li', 'ul', 'ol', 'h1', 'h2', 'h3', 'h4', 'blockquote', 'table', 'tr', 'td', 'br'];
    public static function normalise(string $text): string {
        $text = str_replace(["\u{2019}", "\u{2018}", "\u{00A0}"], ["'", "'", ' '], $text);
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
    private static function node_text(\DOMNode $node): string {
        if ($node instanceof \DOMText) {
            return $node->nodeValue;
        }
        if ($node instanceof \DOMElement) {
            $tag = strtolower($node->tagName);
            if (in_array($tag, self::SKIP, true) || $node->hasAttribute('hidden')
                    || $node->getAttribute('aria-hidden') === 'true'
                    || preg_match('/(?:^|\s)cube-reader-ignore(?:\s|$)/', $node->getAttribute('class'))) {
                return '';
            }
            $block = in_array($tag, self::BLOCKS, true);
        } else {
            $block = false;
        }
        $text = $block ? ' ' : '';
        foreach ($node->childNodes as $child) {
            $text .= self::node_text($child);
        }
        return $text . ($block ? ' ' : '');
    }
    public static function from_html(string $html, string $cefr = 'A2', string $accent = 'en-GB',
            string $sourcelang = 'en', string $targetlang = 'bg'): array {
        $profile = language::profile($sourcelang, $targetlang);
        if (strlen($html) > 500000) {
            throw new \moodle_exception('texttoolong', 'local_cubereader');
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="utf-8" ?><div id="cr-input-root">' . $html . '</div>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        $xpath = new \DOMXPath($doc);
        $roots = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " cube-reader ")]');
        if ($roots->length > 1) {
            throw new \moodle_exception('multipleroots', 'local_cubereader');
        }
        $root = $roots->length ? $roots->item(0) : $doc->getElementById('cr-input-root');
        $text = self::normalise(self::node_text($root));
        if ($text === '' || mb_strlen($text, 'UTF-8') > 20000) {
            throw new \moodle_exception('texttoolong', 'local_cubereader');
        }
        $sentences = preg_split('/(?<=[.!?])\s+/u', $text, -1, PREG_SPLIT_OFFSET_CAPTURE);
        preg_match_all($profile['token_pattern'], $text, $matches, PREG_OFFSET_CAPTURE);
        $tokens = [];
        foreach ($matches[0] as $i => [$word, $byteoffset]) {
            $sentence = 0;
            foreach ($sentences as $s => $part) {
                if ($part[1] <= $byteoffset) {
                    $sentence = $s;
                } else {
                    break;
                }
            }
            $start = mb_strlen(substr($text, 0, $byteoffset), 'UTF-8');
            $tokens[] = ['id' => $i, 'start' => $start, 'end' => $start + mb_strlen($word, 'UTF-8'),
                'word' => $word, 'sentence' => $sentence];
        }
        if (!$tokens || count($tokens) > 4000) {
            throw new \moodle_exception('texttoolong', 'local_cubereader');
        }
        // Preserve v0.1 English/Bulgarian hashes; future pairs receive a distinct cache namespace.
        $hashinput = [self::TOKENIZER, $text, $cefr, $accent];
        if ($sourcelang !== 'en' || $targetlang !== 'bg') { $hashinput[] = [$sourcelang, $targetlang]; }
        return ['text' => $text, 'tokens' => $tokens, 'sentences' => array_column($sentences, 0),
            'sourcehash' => hash('sha256', util::json($hashinput)),
            'cefr' => $cefr, 'accent' => $accent, 'sourcelang' => $sourcelang,
            'targetlang' => $targetlang, 'explicitroot' => $roots->length === 1];
    }
    public static function load(int $cmid, bool $management = false): array {
        global $DB;
        [$cm, $course, $context] = util::setup_page($cmid, $management);
        $config = util::source_config($cm);
        if (!$management && (!(int)util::config('enabled', 0) || !$config->enabled)) {
            throw new \moodle_exception('disabled', 'local_cubereader');
        }
        $page = $cm->modname === 'cubereader' ? $config
            : $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
        $manifest = self::from_html($page->content, $config->cefr, $config->accent,
            $config->sourcelang ?? 'en', $config->targetlang ?? 'bg');
        $manifest['cmid'] = $cmid;
        $manifest['voice'] = $config->voice;
        $manifest['allowlive'] = (bool)$config->allowlive;
        $manifest['canmanage'] = util::can_manage($cm, $context);
        $manifest['approvedonly'] = !empty($config->approvedonly);
        $manifest['modname'] = $cm->modname;
        return $manifest;
    }
    public static function target(array $manifest, int $start, int $end): array {
        $tokens = $manifest['tokens'];
        if ($start < 0 || $end < $start || $end - $start > 7 || !isset($tokens[$start], $tokens[$end])
                || $tokens[$start]['sentence'] !== $tokens[$end]['sentence']) {
            throw new \moodle_exception('invalidselection', 'local_cubereader');
        }
        $first = $tokens[$start];
        $last = $tokens[$end];
        $surface = mb_substr($manifest['text'], $first['start'], $last['end'] - $first['start'], 'UTF-8');
        if (mb_strlen($surface, 'UTF-8') > 100) {
            throw new \moodle_exception('invalidselection', 'local_cubereader');
        }
        $sentence = $first['sentence'];
        $nearby = array_slice($manifest['sentences'], max(0, $sentence - 1), $sentence ? 3 : 2);
        return ['surface' => $surface, 'sentence' => $manifest['sentences'][$sentence],
            'context' => mb_substr(implode(' ', $nearby), 0, 1800, 'UTF-8'),
            'level' => $manifest['cefr'], 'accent' => $manifest['accent'],
            'sourcelang' => $manifest['sourcelang'] ?? 'en', 'targetlang' => $manifest['targetlang'] ?? 'bg',
            'entry_type' => $start === $end ? 'word' : 'phrase'];
    }
    public static function cachekey(array $manifest, int $start, int $end): string {
        return hash('sha256', $manifest['sourcehash'] . ':' . $start . ':' . $end);
    }
}
