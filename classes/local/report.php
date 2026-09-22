<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** Live cohort rosters and historical evidence use the same scope for HTML, totals and CSV. */
final class report {
    /** Maximum number of people on each page of the on-screen report. */
    public const PAGE_SIZE = 50;

    /** A Director's current cohorts define the company boundary within the course. */
    public static function cohorts(\stdClass $program, \stdClass $viewer): array {
        global $DB;
        access::require_report($program, $viewer);
        return $DB->get_records_sql('SELECT c.* FROM {cohort} c
            JOIN {cohort_members} m ON m.cohortid = c.id WHERE m.userid = ? ORDER BY c.name', [$viewer->id]);
    }

    /** Build one row per visible person; opening a paused report does not create assignments. */
    private static function source(\stdClass $program, \stdClass $viewer, int $year): array {
        global $DB;
        access::require_report($program, $viewer);
        $period = cycle::for_time(time(), $program->timezone);
        if ($year < 2000 || $year > $period->year) {
            throw new \invalid_parameter_exception('Invalid report year');
        }
        $context = \context_course::instance($program->courseid);
        [$enrolledsql, $params] = get_enrolled_sql($context);
        [$activesql, $activeparams] = get_enrolled_sql($context, '', 0, true);
        $params += $activeparams + ['program' => $program->id, 'recordyear' => $year, 'displayyear' => $year,
            'field' => $program->statusfieldid, 'staffvalue' => $program->staffvalue,
            'excludedemail' => '%@senscyscore.com'];
        if (access::can_manage($program, $viewer)) {
            $scope = '(enrolled.id IS NOT NULL OR r.id IS NOT NULL)';
        } else {
            $scope = '1 = 0';
            $cohorts = self::cohorts($program, $viewer);
            if ($cohorts) {
                [$insql, $inparams] = $DB->get_in_or_equal(array_keys($cohorts), SQL_PARAMS_NAMED, 'cohort');
                $scope = "enrolled.id IS NOT NULL AND EXISTS
                    (SELECT 1 FROM {cohort_members} m WHERE m.userid = u.id AND m.cohortid $insql)";
                $params += $inparams;
            }
        }
        if ($year !== $period->year) {
            // Do not invent historical non-completers from today's cohort membership.
            $scope .= ' AND r.id IS NOT NULL';
        }
        $staff = $DB->sql_equal('TRIM(d.data)', ':staffvalue');
        $sql = "SELECT u.id, u.id AS userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                u.middlename, u.alternatename, u.email, u.deleted, u.suspended,
                COALESCE(r.id, 0) AS recordid, COALESCE(r.cycleyear, :displayyear) AS cycleyear,
                r.cyclestart, r.timeassigned, r.completiontime, r.completionsource, r.completedby,
                r.attemptid, r.lastreminded, r.remindercount,
                CASE WHEN u.suspended = 1 THEN 'suspended'
                    WHEN active.id IS NOT NULL THEN 'enrolled'
                    WHEN enrolled.id IS NOT NULL THEN 'inactiveenrolment'
                    ELSE 'notenrolled' END AS enrolmentstatus,
                CASE WHEN r.completiontime > 0 THEN 'complete'
                    WHEN r.id IS NOT NULL THEN 'pending'
                    WHEN u.suspended = 1 THEN 'inactive'
                    WHEN active.id IS NULL THEN 'notenrolled'
                    WHEN $staff THEN 'unassigned'
                    ELSE 'notrequired' END AS trainingstatus
            FROM {user} u
            LEFT JOIN {local_annualtraining_record} r ON r.userid = u.id
                AND r.programid = :program AND r.cycleyear = :recordyear
            LEFT JOIN {user_info_data} d ON d.userid = u.id AND d.fieldid = :field
            LEFT JOIN ($enrolledsql) enrolled ON enrolled.id = u.id
            LEFT JOIN ($activesql) active ON active.id = u.id
            WHERE ($scope) AND u.deleted = 0 AND LOWER(TRIM(u.email)) NOT LIKE :excludedemail";
        return [$sql, $params];
    }

    public static function where(\stdClass $program, \stdClass $viewer, int $year, string $status): array {
        access::require_report($program, $viewer);
        if ($status === 'all') {
            return ['1 = 1', []];
        }
        if ($status === 'assigned') {
            return ['roster.recordid > 0', []];
        }
        if (!array_key_exists($status, self::statuses())) {
            throw new \invalid_parameter_exception('Invalid report status');
        }
        return ['roster.trainingstatus = :trainingstatus', ['trainingstatus' => $status]];
    }

    public static function statuses(): array {
        $options = ['all' => get_string('all')];
        foreach (['complete', 'pending', 'unassigned', 'notrequired', 'notenrolled', 'inactive'] as $key) {
            $options[$key] = get_string($key, 'local_annualtraining');
        }
        return $options;
    }

    public static function rows(\stdClass $program, \stdClass $viewer, int $year, string $status,
            int $offset = 0, int $limit = 0): \moodle_recordset {
        global $DB;
        [$where, $params] = self::where($program, $viewer, $year, $status);
        [$source, $sourceparams] = self::source($program, $viewer, $year);
        return $DB->get_recordset_sql("SELECT roster.* FROM ($source) roster WHERE $where
            ORDER BY roster.lastname, roster.firstname, roster.id", $params + $sourceparams, $offset, $limit);
    }

    public static function count(\stdClass $program, \stdClass $viewer, int $year, string $status): int {
        global $DB;
        [$where, $params] = self::where($program, $viewer, $year, $status);
        [$source, $sourceparams] = self::source($program, $viewer, $year);
        return $DB->count_records_sql("SELECT COUNT(1) FROM ($source) roster WHERE $where", $params + $sourceparams);
    }

    /** Escape spreadsheet formula prefixes, including leading whitespace/control characters. */
    public static function csv_cell($value): string {
        $value = (string)$value;
        return preg_match('/^[\x00-\x20]*[=+@-]/u', $value) || preg_match('/^[\t\r\n]/', $value) ? "'" . $value : $value;
    }

    /** Keep attempt references and reminder counts in the CSV export only. */
    public static function headings(bool $export = false): array {
        $keys = ['person', 'email', 'enrolment', 'cycle', 'status', 'assigned', 'completed'];
        if ($export) {
            $keys[] = 'attempt';
        }
        $keys[] = 'lastreminded';
        if ($export) {
            $keys[] = 'remindercount';
            $keys[] = 'completionsource';
            $keys[] = 'completedby';
        }
        return array_map(function($key) { return get_string($key, 'local_annualtraining'); }, $keys);
    }

    public static function values(\stdClass $row, string $timezone, bool $export = false): array {
        $date = function($time) use ($timezone) {
            return $time ? userdate($time, '%Y-%m-%d %H:%M:%S', $timezone) : '';
        };
        $status = $row->trainingstatus;
        if ($row->completiontime && $row->completiontime < $row->cyclestart) {
            $status = 'completegrace';
        }
        if ($row->completiontime && ($row->completionsource ?? '') === 'manual') {
            $status = $row->completiontime < $row->cyclestart ? 'completemanualgrace' : 'completemanual';
        }
        $values = [
            $row->deleted ? get_string('deleteduser', 'local_annualtraining', $row->userid) : fullname($row),
            $row->deleted ? '' : $row->email, get_string($row->enrolmentstatus, 'local_annualtraining'),
            $row->cycleyear . '/' . ($row->cycleyear + 1), get_string($status, 'local_annualtraining'),
            $date($row->timeassigned), $date($row->completiontime),
        ];
        if ($export) {
            $values[] = $row->attemptid ?: '';
        }
        $values[] = $date($row->lastreminded);
        if ($export) {
            $values[] = $row->remindercount ?? 0;
            $values[] = $row->completiontime ? get_string(
                ($row->completionsource ?? '') === 'manual' ? 'sourcemanual' : 'sourceh5p', 'local_annualtraining') : '';
            $approver = !empty($row->completedby) ? \core_user::get_user($row->completedby) : false;
            $values[] = ($row->completionsource ?? '') !== 'manual' ? '' :
                ($approver && !$approver->deleted ? fullname($approver) . ' (#' . $approver->id . ')' :
                    get_string('approverremoved', 'local_annualtraining'));
        }
        return $values;
    }
}
