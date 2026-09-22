<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\privacy;
defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/** Export and erase stored annual evidence through Moodle's privacy subsystem. */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $fields = [];
        foreach (['userid', 'programid', 'cycleyear', 'cyclestart', 'cycleend',
                'timeassigned', 'startedat', 'completiontime', 'completionsource', 'completedby', 'attemptid', 'rawscore', 'maxscore',
                'lastreminded', 'lastattempted', 'remindercount'] as $field) {
            $fields[$field] = 'privacy:metadata:' . $field;
        }
        $collection->add_database_table('local_annualtraining_record', $fields, 'privacy:metadata:record');
        $collection->link_subsystem('core_message', 'privacy:metadata:core_message');
        $collection->link_subsystem('core_xapi', 'privacy:metadata:core_xapi');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT DISTINCT ctx.id FROM {context} ctx
            JOIN {local_annualtraining_program} p ON p.courseid = ctx.instanceid
            JOIN {local_annualtraining_record} r ON r.programid = p.id
            WHERE ctx.contextlevel = :level AND (r.userid = :learner OR (r.completedby = :approver AND r.completedby > 0))',
            ['level' => CONTEXT_COURSE, 'learner' => $userid, 'approver' => $userid]);
        return $list;
    }

    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            $records = $DB->get_records_sql('SELECT r.* FROM {local_annualtraining_record} r
                JOIN {local_annualtraining_program} p ON p.id = r.programid
                WHERE p.courseid = :course AND r.userid = :userid ORDER BY r.cycleyear, r.id',
                ['course' => $context->instanceid, 'userid' => $contextlist->get_user()->id]);
            if ($records) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_annualtraining')],
                    (object)['records' => array_values($records)]);
            }
            $approvals = $DB->get_records_sql('SELECT r.id, r.cycleyear, r.completiontime FROM {local_annualtraining_record} r
                JOIN {local_annualtraining_program} p ON p.id = r.programid
                WHERE p.courseid = :course AND r.completedby = :approver AND r.completedby > 0 ORDER BY r.id',
                ['course' => $context->instanceid, 'approver' => $contextlist->get_user()->id]);
            if ($approvals) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_annualtraining'),
                    get_string('manualapprovals', 'local_annualtraining')], (object)['approvals' => array_values($approvals)]);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context->contextlevel == CONTEXT_COURSE) {
            self::delete_in_course((int)$context->instanceid);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_COURSE) {
                self::delete_in_course((int)$context->instanceid, [$contextlist->get_user()->id]);
            }
        }
    }

    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT r.userid FROM {local_annualtraining_record} r
            JOIN {local_annualtraining_program} p ON p.id = r.programid WHERE p.courseid = :course',
            ['course' => $context->instanceid]);
        $userlist->add_from_sql('completedby', 'SELECT r.completedby FROM {local_annualtraining_record} r
            JOIN {local_annualtraining_program} p ON p.id = r.programid
            WHERE p.courseid = :course AND r.completedby > 0', ['course' => $context->instanceid]);
    }

    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context()->contextlevel == CONTEXT_COURSE && $userlist->get_userids()) {
            self::delete_in_course((int)$userlist->get_context()->instanceid, $userlist->get_userids());
        }
    }

    private static function delete_in_course(int $courseid, ?array $userids = null): void {
        global $DB;
        $where = 'programid IN (SELECT id FROM {local_annualtraining_program} WHERE courseid = :course)';
        $params = ['course' => $courseid];
        if ($userids !== null) {
            if (!$userids) {
                return;
            }
            [$sql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'privacyuser');
            // Erase an approver's identity without deleting somebody else's completion evidence.
            $DB->set_field_select('local_annualtraining_record', 'completedby', 0,
                $where . ' AND completedby ' . $sql, $params + $userparams);
            $where .= ' AND userid ' . $sql;
            $params += $userparams;
        }
        $DB->delete_records_select('local_annualtraining_record', $where, $params);
    }
}
