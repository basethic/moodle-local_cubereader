<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;

defined('MOODLE_INTERNAL') || die();

/** Personal vocabulary preferences, scoped to a course-module ID. */
final class saved_words {
    public const PREFIX = 'local_cubereader_saved_';

    public static function name(int $cmid): string {
        if ($cmid < 1) {
            throw new \invalid_parameter_exception('Invalid course module');
        }
        return self::PREFIX . $cmid;
    }

    /** Return the raw preference, or null when no preference exists. */
    public static function get(int $cmid, int $userid): ?string {
        $value = get_user_preferences(self::name($cmid), null, $userid);
        return is_string($value) ? $value : null;
    }

    /** Delete the exact preference through Moodle, including preference-cache invalidation. */
    public static function remove(int $cmid, int $userid): void {
        unset_user_preference(self::name($cmid), $userid);
    }

    /** Remove this activity's preferences for all owners without touching other activities. */
    public static function remove_module(int $cmid): void {
        global $DB;
        $name = self::name($cmid);
        $after = 0;
        do {
            $records = $DB->get_records_select('user_preferences', 'name = :name AND id > :after',
                ['name' => $name, 'after' => $after], 'id ASC', 'id,userid', 0, 100);
            foreach ($records as $record) {
                unset_user_preference($name, (int)$record->userid);
                $after = (int)$record->id;
            }
        } while (count($records) === 100);
    }

    /** Match a preference to an existing module context using portable SQL. */
    public static function context_name_sql(): string {
        global $DB;
        return $DB->sql_concat(':savedprefix', $DB->sql_cast_to_char('ctx.instanceid'));
    }

    /** Legacy preferences whose original activity/context no longer exists. */
    public static function orphaned(int $userid): array {
        global $DB;
        $namesql = self::context_name_sql();
        $like = $DB->sql_like('p.name', ':savedlike', true);
        $records = $DB->get_records_sql("SELECT p.id, p.name, p.value
              FROM {user_preferences} p
             WHERE p.userid = :userid AND $like
               AND NOT EXISTS (SELECT 1 FROM {context} ctx
                                WHERE ctx.contextlevel = :modulelevel AND p.name = $namesql)",
            ['userid' => $userid, 'savedlike' => $DB->sql_like_escape(self::PREFIX) . '%',
                'modulelevel' => CONTEXT_MODULE, 'savedprefix' => self::PREFIX]);
        return array_values(array_filter($records, static function($record): bool {
            return preg_match('/^local_cubereader_saved_[1-9][0-9]*$/D', $record->name) === 1;
        }));
    }

    public static function remove_orphaned(int $userid): void {
        foreach (self::orphaned($userid) as $record) {
            unset_user_preference($record->name, $userid);
        }
    }
}
