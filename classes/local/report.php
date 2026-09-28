<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** Live cohort rosters and historical evidence use the same scope for HTML, totals and CSV. */
final class report {
    /** Maximum number of people on each page of the on-screen report. */
    public const PAGE_SIZE = 50;

    /** Allowed sort keys, in the same order as the on-screen columns. */
    public static function sort_columns(): array {
        return ['firstname' => 'firstname', 'lastname' => 'lastname', 'email' => 'email',
            'employeestatus' => 'employeestatus', 'enrolmentstatus' => 'enrolment',
            'cycleyear' => 'cycle', 'trainingstatus' => 'status', 'timeassigned' => 'assigned',
            'completiontime' => 'completed', 'lastreminded' => 'lastreminded'];
    }

    public static function validate_sort(string $sort, string $direction): void {
        if (!isset(self::sort_columns()[$sort]) || !in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \invalid_parameter_exception('Invalid report sort');
        }
    }

    /** Sorting always starts on page one, retaining the year and status filter. */
    public static function sortable_headings(\moodle_url $url, string $sort, string $direction): array {
        self::validate_sort($sort, $direction);
        $headings = [];
        foreach (self::sort_columns() as $column => $key) {
            $active = $sort === $column;
            $next = $active && $direction === 'ASC' ? 'DESC' : 'ASC';
            $link = new \moodle_url($url);
            $link->remove_params('page', 'download');
            $link->params(['sort' => $column, 'dir' => $next]);
            $label = get_string($key, 'local_annualtraining');
            $title = get_string($next === 'ASC' ? 'sortbyx' : 'sortbyxreverse', 'core', $label);
            $cell = new \html_table_cell(\html_writer::link($link, s($label),
                ['title' => $title, 'aria-label' => $title]));
            $cell->header = true;
            if ($active) {
                $cell->attributes['aria-sort'] = $direction === 'ASC' ? 'ascending' : 'descending';
            }
            $headings[] = $cell;
        }
        return $headings;
    }

    /** Fixed SQL identifiers only; translated status labels are bound as parameters. */
    private static function ordering(string $sort, string $direction): array {
        self::validate_sort($sort, $direction);
        $params = [];
        $expression = "roster.$sort";
        if ($sort === 'enrolmentstatus' || $sort === 'trainingstatus') {
            $keys = $sort === 'enrolmentstatus' ? ['enrolled', 'inactiveenrolment', 'suspended', 'notenrolled'] :
                ['complete', 'completegrace', 'completemanual', 'completemanualgrace',
                    'pending', 'unassigned', 'notenrolled', 'inactive'];
            if ($sort === 'trainingstatus') {
                $expression = "CASE WHEN roster.completiontime > 0 THEN
                    CASE WHEN roster.completionsource = 'manual' THEN
                        CASE WHEN roster.completiontime < roster.cyclestart THEN 'completemanualgrace'
                            ELSE 'completemanual' END
                    WHEN roster.completiontime < roster.cyclestart THEN 'completegrace' ELSE 'complete' END
                    ELSE roster.trainingstatus END";
            }
            $cases = [];
            foreach ($keys as $key) {
                $param = 'sortlabel' . count($params);
                $cases[] = "WHEN '$key' THEN :$param";
                $params[$param] = get_string($key, 'local_annualtraining');
            }
            $expression = "CASE $expression " . implode(' ', $cases) . " ELSE '' END";
        }
        if ($sort === 'employeestatus') {
            $expression = "CASE WHEN roster.employeestatus = '' THEN :sortnotset ELSE roster.employeestatus END";
            $params['sortnotset'] = get_string('statusnotset', 'local_annualtraining');
        }
        $order = "$expression $direction";
        if (in_array($sort, ['timeassigned', 'completiontime', 'lastreminded'], true)) {
            // Keep blank dates together at the end in either direction.
            $order = "CASE WHEN COALESCE(roster.$sort, 0) = 0 THEN 1 ELSE 0 END ASC, $order";
        }
        $names = match ($sort) {
            'firstname' => "roster.lastname $direction",
            'lastname' => "roster.firstname $direction",
            default => 'roster.lastname ASC, roster.firstname ASC',
        };
        return ["$order, $names, roster.id ASC", $params];
    }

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
            'field' => $program->statusfieldid,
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
        $statusvalue = $DB->sql_compare_text('d.data', 255);
        $sql = "SELECT u.id, u.id AS userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                u.middlename, u.alternatename, u.email, u.deleted, u.suspended,
                COALESCE($statusvalue, '') AS employeestatus,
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
                    ELSE 'unassigned' END AS trainingstatus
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
        foreach (['complete', 'pending', 'unassigned', 'notenrolled', 'inactive'] as $key) {
            $options[$key] = get_string($key, 'local_annualtraining');
        }
        return $options;
    }

    public static function rows(\stdClass $program, \stdClass $viewer, int $year, string $status,
            int $offset = 0, int $limit = 0, string $sort = 'lastname', string $direction = 'ASC'): \moodle_recordset {
        global $DB;
        [$order, $sortparams] = self::ordering($sort, $direction);
        [$where, $params] = self::where($program, $viewer, $year, $status);
        [$source, $sourceparams] = self::source($program, $viewer, $year);
        return $DB->get_recordset_sql("SELECT roster.* FROM ($source) roster WHERE $where
            ORDER BY $order", $params + $sourceparams + $sortparams, $offset, $limit);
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
        $keys = ['firstname', 'lastname', 'email', 'employeestatus', 'enrolment', 'cycle', 'status', 'assigned', 'completed'];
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
            $row->deleted ? get_string('deleteduser', 'local_annualtraining', $row->userid) : $row->firstname,
            $row->deleted ? '' : $row->lastname,
            $row->deleted ? '' : $row->email,
            $row->deleted ? '' : (($row->employeestatus ?? '') !== '' ? $row->employeestatus :
                get_string('statusnotset', 'local_annualtraining')),
            get_string($row->enrolmentstatus, 'local_annualtraining'),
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
