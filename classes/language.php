<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
/** Language policy is separate from the activity and provider. Only tested pairs are enabled. */
final class language {
    public static function profile(string $source = 'en', string $target = 'bg'): array {
        if ($source !== 'en' || $target !== 'bg') {
            throw new \moodle_exception('unsupportedlanguage', 'local_cubereader');
        }
        return ['source' => 'en', 'target' => 'bg', 'source_name' => 'English',
            'target_name' => 'Bulgarian', 'token_pattern' => "/[A-Za-z]+(?:['-][A-Za-z]+)*/u",
            'example_pattern' => '/[A-Za-z]/', 'translation_pattern' => '/[А-Яа-я]/u',
            'accents' => ['en-GB'], 'voices' => ['george', 'lewis', 'isabella', 'alice', 'emma', 'lily', 'daniel', 'fable']];
    }
    public static function validate_settings(\stdClass $data): void {
        $profile = self::profile($data->sourcelang ?? 'en', $data->targetlang ?? 'bg');
        if (!in_array($data->accent, $profile['accents'], true)
                || !in_array($data->voice, $profile['voices'], true)
                || !in_array($data->cefr, ['A1', 'A2', 'B1', 'B2'], true)) {
            throw new \moodle_exception('unsupportedlanguage', 'local_cubereader');
        }
    }
}
