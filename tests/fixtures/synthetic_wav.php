<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Byte-level test fixture only, not pronunciation audio.
if (PHP_SAPI !== 'cli' || !defined('MOODLE_INTERNAL')) { http_response_code(404); exit; }
function cubereader_test_wav(string $label = 'fixture'): string {
    $frequency = 200 + (crc32($label) % 400);
    $data = str_repeat("\0", 2880);
    for ($i = 0; $i < 9600; $i++) {
        $sample = (int)round(7000 * sin(2 * M_PI * $frequency * $i / 24000));
        $data .= pack('v', $sample & 0xffff);
    }
    $data .= str_repeat("\0", 7680);
    return 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16)
        . 'data' . pack('V', strlen($data)) . $data;
}
