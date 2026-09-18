<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** Server-side audience and report authorization, shared by HTML and CSV. */
final class access {
    /** The status field used as an access boundary must not be learner editable. */
    public static function fields_valid(\stdClass $program): bool {
        global $DB;
        foreach (array_filter([$program->statusfieldid]) as $id) {
            $field = $DB->get_record('user_info_field', ['id' => $id]);
            if (!$field || !$field->locked || !empty($field->signup) ||
                    !in_array($field->datatype, ['text', 'menu'], true)) {
                return false;
            }
        }
        return !empty($program->statusfieldid) && trim($program->staffvalue) !== '' &&
            trim($program->directorvalue) !== '' && $program->staffvalue !== $program->directorvalue;
    }

    /** Missing explicit profile data never grants access, even if the field has a default. */
    public static function field_value(int $fieldid, int $userid): string {
        global $DB;
        return trim((string)$DB->get_field('user_info_data', 'data', ['fieldid' => $fieldid, 'userid' => $userid]));
    }

    /** Active enrolled accounts only; guest and suspended accounts are excluded. */
    public static function enrolled(\stdClass $program, \stdClass $user): bool {
        return !empty($user->id) && !isguestuser($user) && empty($user->deleted) && empty($user->suspended) &&
            is_enrolled(\context_course::instance($program->courseid), $user, '', true);
    }

    /** A mandatory learner belongs to this course and has the configured staff value. */
    public static function is_staff(\stdClass $program, \stdClass $user): bool {
        return !self::excluded($user) && self::fields_valid($program) && self::enrolled($program, $user) &&
            self::field_value((int)$program->statusfieldid, (int)$user->id) === $program->staffvalue;
    }

    /** Service accounts are not training participants or report rows. */
    public static function excluded(\stdClass $user): bool {
        return str_ends_with(strtolower(trim($user->email ?? '')), '@senscyscore.com');
    }

    /** Trusted Moodle administrators/managers may configure and audit the whole course. */
    public static function can_manage(\stdClass $program, ?\stdClass $user = null): bool {
        return has_capability('local/annualtraining:manage', \context_course::instance($program->courseid), $user);
    }

    /** Report access is explicitly denied to ordinary staff, including direct URL requests. */
    public static function can_report(\stdClass $program, \stdClass $user): bool {
        if (self::can_manage($program, $user)) {
            return true;
        }
        return self::fields_valid($program) && self::enrolled($program, $user) &&
            self::field_value((int)$program->statusfieldid, (int)$user->id) === $program->directorvalue;
    }

    /** Guard the report and every export query. The programme's course is the client boundary. */
    public static function require_report(\stdClass $program, \stdClass $user): void {
        if (!self::can_report($program, $user)) {
            throw new \moodle_exception('reportdenied', 'local_annualtraining');
        }
    }
}
