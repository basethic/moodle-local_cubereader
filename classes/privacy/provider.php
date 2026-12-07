<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\privacy;
defined('MOODLE_INTERNAL') || die();
use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use local_cubereader\saved_words;
final class provider implements \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider, \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_cubereader_entry', [
            'usermodified' => 'privacy:editor', 'payload' => 'privacy:card',
            'timemodified' => 'privacy:time'], 'privacy:entries');
        $collection->add_database_table('local_cubereader_batchitem', [
            'userid' => 'privacy:editor', 'itemkey' => 'privacy:batchkey',
            'timecreated' => 'privacy:time', 'timemodified' => 'privacy:time'], 'privacy:batchitems');
        $collection->add_database_table('local_cubereader_limit', [
            'userid' => 'privacy:quotauser', 'hits' => 'privacy:quotahits', 'expires' => 'privacy:quotaexpires'], 'privacy:limits');
        // These are activity-scoped records stored in Moodle's preferences table.
        $collection->add_database_table('user_preferences', [
            'userid' => 'privacy:saveduserid', 'name' => 'privacy:savedcontext',
            'value' => 'privacy:savedvalue'], 'privacy:savedwords');
        $collection->add_external_location_link('ai_provider', ['surface' => 'privacy:surface',
            'context' => 'privacy:context', 'level' => 'privacy:level', 'accent' => 'privacy:accent'], 'privacy:external');
        $collection->add_subsystem_link('core_files', [], 'privacy:files');
        return $collection;
    }
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        $list->add_from_sql('SELECT DISTINCT ctx.id FROM {context} ctx JOIN {local_cubereader_entry} e
            ON e.cmid = ctx.instanceid WHERE ctx.contextlevel = :level AND e.usermodified = :userid',
            ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        $list->add_from_sql('SELECT DISTINCT ctx.id FROM {context} ctx JOIN {local_cubereader_batchitem} b
            ON b.courseid = ctx.instanceid WHERE ctx.contextlevel = :level AND b.userid = :userid',
            ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        if ($DB->record_exists('local_cubereader_limit', ['userid' => $userid])) {
            $list->add_from_sql('SELECT id FROM {context} WHERE contextlevel = :level', ['level' => CONTEXT_SYSTEM]);
        }
        $namesql = saved_words::context_name_sql();
        $list->add_from_sql("SELECT DISTINCT ctx.id FROM {context} ctx JOIN {user_preferences} p
            ON p.name = $namesql WHERE ctx.contextlevel = :level AND p.userid = :userid",
            ['savedprefix' => saved_words::PREFIX, 'level' => CONTEXT_MODULE, 'userid' => $userid]);
        if (saved_words::orphaned($userid)) {
            $list->add_from_sql('SELECT id FROM {context} WHERE contextlevel = :level AND instanceid = :userid',
                ['level' => CONTEXT_USER, 'userid' => $userid]);
        }
        return $list;
    }
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $saved = null;
            if ($context->contextlevel === CONTEXT_MODULE) {
                $saved = saved_words::get((int)$context->instanceid, $userid);
                $records = $DB->get_records('local_cubereader_entry', ['cmid' => $context->instanceid, 'usermodified' => $userid],
                    'id', 'id,payload,timemodified');
            } else if ($context->contextlevel === CONTEXT_COURSE) {
                $records = $DB->get_records('local_cubereader_batchitem',
                    ['courseid' => $context->instanceid, 'userid' => $userid],
                    'id', 'id,itemkey,cmid,status,timecreated,timemodified');
            } else if ($context->contextlevel === CONTEXT_SYSTEM) {
                $records = $DB->get_records('local_cubereader_limit', ['userid' => $userid], 'id', 'id,hits,expires');
            } else if ($context->contextlevel === CONTEXT_USER && (int)$context->instanceid === (int)$userid) {
                $records = saved_words::orphaned($userid);
            } else { continue; }
            $data = ['records' => array_values($records)];
            if ($saved !== null) {
                $data['saved_words_json'] = $saved;
            }
            writer::with_context($context)->export_data([get_string('pluginname', 'local_cubereader')], (object)$data);
        }
    }
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel === CONTEXT_MODULE) {
            $DB->set_field('local_cubereader_entry', 'usermodified', 0, ['cmid' => $context->instanceid]);
            saved_words::remove_module((int)$context->instanceid);
        } else if ($context->contextlevel === CONTEXT_COURSE) {
            $DB->set_field('local_cubereader_batchitem', 'userid', 0, ['courseid' => $context->instanceid]);
        } else if ($context->contextlevel === CONTEXT_SYSTEM) {
            $DB->delete_records_select('local_cubereader_limit', 'userid > 0');
        } else if ($context->contextlevel === CONTEXT_USER) {
            saved_words::remove_orphaned((int)$context->instanceid);
        }
    }
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_MODULE) {
                $DB->set_field('local_cubereader_entry', 'usermodified', 0,
                    ['cmid' => $context->instanceid, 'usermodified' => $userid]);
                saved_words::remove((int)$context->instanceid, $userid);
            } else if ($context->contextlevel === CONTEXT_COURSE) {
                $DB->set_field('local_cubereader_batchitem', 'userid', 0,
                    ['courseid' => $context->instanceid, 'userid' => $userid]);
            } else if ($context->contextlevel === CONTEXT_SYSTEM) {
                $DB->delete_records('local_cubereader_limit', ['userid' => $userid]);
            } else if ($context->contextlevel === CONTEXT_USER && (int)$context->instanceid === (int)$userid) {
                saved_words::remove_orphaned($userid);
            }
        }
    }
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel === CONTEXT_MODULE) {
            $userlist->add_from_sql('usermodified', 'SELECT DISTINCT usermodified FROM {local_cubereader_entry}
                WHERE cmid = :cmid AND usermodified > 0', ['cmid' => $context->instanceid]);
            $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {user_preferences}
                WHERE name = :name AND userid > 0', ['name' => saved_words::name((int)$context->instanceid)]);
        } else if ($context->contextlevel === CONTEXT_COURSE) {
            $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {local_cubereader_batchitem}
                WHERE courseid = :courseid AND userid > 0', ['courseid' => $context->instanceid]);
        } else if ($context->contextlevel === CONTEXT_SYSTEM) {
            $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {local_cubereader_limit} WHERE userid > 0', []);
        } else if ($context->contextlevel === CONTEXT_USER && saved_words::orphaned((int)$context->instanceid)) {
            $userlist->add_from_sql('id', 'SELECT id FROM {user} WHERE id = :userid',
                ['userid' => $context->instanceid]);
        }
    }
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $ids = $userlist->get_userids();
        if (!$ids) { return; }
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $context = $userlist->get_context();
        if ($context->contextlevel === CONTEXT_MODULE) {
            $params['cmid'] = $context->instanceid;
            $DB->set_field_select('local_cubereader_entry', 'usermodified', 0,
                'cmid = :cmid AND usermodified ' . $sql, $params);
            foreach ($ids as $userid) {
                saved_words::remove((int)$context->instanceid, (int)$userid);
            }
        } else if ($context->contextlevel === CONTEXT_COURSE) {
            $params['courseid'] = $context->instanceid;
            $DB->set_field_select('local_cubereader_batchitem', 'userid', 0,
                'courseid = :courseid AND userid ' . $sql, $params);
        } else if ($context->contextlevel === CONTEXT_SYSTEM) {
            $DB->delete_records_select('local_cubereader_limit', 'userid ' . $sql, $params);
        } else if ($context->contextlevel === CONTEXT_USER &&
                in_array((int)$context->instanceid, array_map('intval', $ids), true)) {
            saved_words::remove_orphaned((int)$context->instanceid);
        }
    }
}
