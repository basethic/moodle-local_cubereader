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
        return $list;
    }
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_MODULE) {
                $records = $DB->get_records('local_cubereader_entry', ['cmid' => $context->instanceid, 'usermodified' => $userid],
                    'id', 'id,payload,timemodified');
            } else if ($context->contextlevel === CONTEXT_COURSE) {
                $records = $DB->get_records('local_cubereader_batchitem',
                    ['courseid' => $context->instanceid, 'userid' => $userid],
                    'id', 'id,itemkey,cmid,status,timecreated,timemodified');
            } else if ($context->contextlevel === CONTEXT_SYSTEM) {
                $records = $DB->get_records('local_cubereader_limit', ['userid' => $userid], 'id', 'id,hits,expires');
            } else { continue; }
            writer::with_context($context)->export_data([get_string('pluginname', 'local_cubereader')],
                (object)['records' => array_values($records)]);
        }
    }
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel === CONTEXT_MODULE) {
            $DB->set_field('local_cubereader_entry', 'usermodified', 0, ['cmid' => $context->instanceid]);
        } else if ($context->contextlevel === CONTEXT_COURSE) {
            $DB->set_field('local_cubereader_batchitem', 'userid', 0, ['courseid' => $context->instanceid]);
        } else if ($context->contextlevel === CONTEXT_SYSTEM) {
            $DB->delete_records_select('local_cubereader_limit', 'userid > 0');
        }
    }
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_MODULE) {
                $DB->set_field('local_cubereader_entry', 'usermodified', 0,
                    ['cmid' => $context->instanceid, 'usermodified' => $userid]);
            } else if ($context->contextlevel === CONTEXT_COURSE) {
                $DB->set_field('local_cubereader_batchitem', 'userid', 0,
                    ['courseid' => $context->instanceid, 'userid' => $userid]);
            } else if ($context->contextlevel === CONTEXT_SYSTEM) {
                $DB->delete_records('local_cubereader_limit', ['userid' => $userid]);
            }
        }
    }
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel === CONTEXT_MODULE) {
            $userlist->add_from_sql('usermodified', 'SELECT DISTINCT usermodified FROM {local_cubereader_entry}
                WHERE cmid = :cmid AND usermodified > 0', ['cmid' => $context->instanceid]);
        } else if ($context->contextlevel === CONTEXT_COURSE) {
            $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {local_cubereader_batchitem}
                WHERE courseid = :courseid AND userid > 0', ['courseid' => $context->instanceid]);
        } else if ($context->contextlevel === CONTEXT_SYSTEM) {
            $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {local_cubereader_limit} WHERE userid > 0', []);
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
        } else if ($context->contextlevel === CONTEXT_COURSE) {
            $params['courseid'] = $context->instanceid;
            $DB->set_field_select('local_cubereader_batchitem', 'userid', 0,
                'courseid = :courseid AND userid ' . $sql, $params);
        } else if ($context->contextlevel === CONTEXT_SYSTEM) {
            $DB->delete_records_select('local_cubereader_limit', 'userid ' . $sql, $params);
        }
    }
}
