<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
function xmldb_local_cubereader_upgrade($oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();
    if ($oldversion < 2026101501) {
        $table = new xmldb_table('local_cubereader_page');
        $fields = [
            new xmldb_field('sourcelang', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'en', 'allowlive'),
            new xmldb_field('targetlang', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'bg', 'sourcelang'),
            new xmldb_field('approvedonly', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'targetlang'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) { $dbman->add_field($table, $field); }
        }
        $table = new xmldb_table('local_cubereader_audio');
        $field = new xmldb_field('reviewed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'sha256');
        if (!$dbman->field_exists($table, $field)) { $dbman->add_field($table, $field); }
        upgrade_plugin_savepoint(true, 2026101501, 'local', 'cubereader');
    }
    if ($oldversion < 2026101502) {
        // JavaScript startup fix only; existing stories, cards and media are unchanged.
        upgrade_plugin_savepoint(true, 2026101502, 'local', 'cubereader');
    }
    if ($oldversion < 2026101503) {
        upgrade_plugin_savepoint(true, 2026101503, 'local', 'cubereader');
    }
    if ($oldversion < 2026101504) {
        upgrade_plugin_savepoint(true, 2026101504, 'local', 'cubereader');
    }
    if ($oldversion < 2026101505) {
        upgrade_plugin_savepoint(true, 2026101505, 'local', 'cubereader');
    }
    if ($oldversion < 2026101603) {
        $table = new xmldb_table('local_cubereader_batchitem');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('itemkey', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sourcehash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'imported');
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('lasterror', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, '');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
            $table->add_index('course-key', XMLDB_INDEX_UNIQUE, ['courseid', 'itemkey']);
            $table->add_index('cmid', XMLDB_INDEX_UNIQUE, ['cmid']);
            $table->add_index('course-status', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'status']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026101603, 'local', 'cubereader');
    }
    return true;
}
