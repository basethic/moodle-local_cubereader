<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();
final class player {
    public static function keys(): array {
        return array_map(static fn($key) => 'player' . $key, array_keys(self::strings()));
    }
    public static function strings(): array {
        $out = [];
        foreach (['play', 'pause', 'back', 'forward', 'seek', 'speed', 'mute', 'unmute', 'title', 'error'] as $key) {
            $out[$key] = get_string('player' . $key, 'local_cubereader');
        }
        return $out;
    }
}
