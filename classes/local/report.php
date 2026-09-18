<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** All report queries are constrained by an authorized course programme and cycle. */
final class report {
    public static function where(\stdClass $program, \stdClass $viewer, int $year, string $status): array {
        access::require_report($program, $viewer);
        $where = 'r.programid = :program AND r.cycleyear = :year';
        $params = ['program' => $program->id, 'year' => $year];
        if ($status === 'complete') {
            $where .= ' AND r.completiontime > 0';
        } else if ($status === 'pending') {
            $where .= ' AND r.completiontime = 0';
        }
        return [$where, $params];
    }

    public static function rows(\stdClass $program, \stdClass $viewer, int $year, string $status,
            int $offset = 0, int $limit = 0): \moodle_recordset {
        global $DB;
        [$where, $params] = self::where($program, $viewer, $year, $status);
        return $DB->get_recordset_sql("SELECT r.*, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                u.middlename, u.alternatename, u.email, u.deleted, u.suspended
            FROM {local_annualtraining_record} r JOIN {user} u ON u.id = r.userid
            WHERE $where ORDER BY u.lastname, u.firstname, r.id", $params, $offset, $limit);
    }

    public static function count(\stdClass $program, \stdClass $viewer, int $year, string $status): int {
        global $DB;
        [$where, $params] = self::where($program, $viewer, $year, $status);
        return $DB->count_records_sql("SELECT COUNT(1) FROM {local_annualtraining_record} r WHERE $where", $params);
    }

    /** Escape spreadsheet formula prefixes, including leading whitespace/control characters. */
    public static function csv_cell($value): string {
        $value = (string)$value;
        return preg_match('/^[\x00-\x20]*[=+@-]/u', $value) || preg_match('/^[\t\r\n]/', $value) ? "'" . $value : $value;
    }

    public static function headings(): array {
        return array_map(function($key) { return get_string($key, 'local_annualtraining'); },
            ['person', 'email', 'cycle', 'status', 'assigned', 'completed', 'attempt', 'lastreminded', 'remindercount']);
    }

    public static function values(\stdClass $row, string $timezone): array {
        $date = function($time) use ($timezone) {
            return $time ? userdate($time, '%Y-%m-%d %H:%M:%S', $timezone) : '';
        };
        return [
            $row->deleted ? get_string('deleteduser', 'local_annualtraining', $row->userid) : fullname($row),
            $row->deleted ? '' : $row->email, $row->cycleyear . '/' . ($row->cycleyear + 1),
            get_string($row->completiontime ? 'complete' : 'pending', 'local_annualtraining'),
            $date($row->timeassigned), $date($row->completiontime), $row->attemptid ?: '',
            $date($row->lastreminded), $row->remindercount,
        ];
    }
}
