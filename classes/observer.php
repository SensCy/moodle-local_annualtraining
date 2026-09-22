<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining;
defined('MOODLE_INTERNAL') || die();

use local_annualtraining\local\service;

/** Observe native H5P launches and accepted tracking statements. */
final class observer {
    /** A deleted course no longer has a privacy context or an authorized report audience. */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        if ($event->is_restored()) {
            return;
        }
        $program = service::program((int)$event->objectid);
        if ($program) {
            $DB->delete_records('local_annualtraining_record', ['programid' => $program->id]);
            $DB->delete_records('local_annualtraining_program', ['id' => $program->id]);
        }
    }

    public static function viewed(\mod_h5pactivity\event\course_module_viewed $event): void {
        self::process($event, true);
    }

    public static function statement(\mod_h5pactivity\event\statement_received $event): void {
        self::process($event, false);
    }

    /** Moodle has already authorized and saved the override; its recipient is relateduserid. */
    public static function completion_updated(\core\event\course_module_completion_updated $event): void {
        global $DB;
        if ($event->is_restored() || empty($event->other['overrideby'])) {
            return;
        }
        $program = $DB->get_record('local_annualtraining_program',
            ['cmid' => $event->contextinstanceid, 'enabled' => 1]);
        $user = \core_user::get_user($event->relateduserid);
        if ($program && $user) {
            service::sync_user($program, $user, $event->timecreated);
        }
    }

    private static function process(\core\event\base $event, bool $launch): void {
        global $DB;
        if ($event->is_restored()) {
            return;
        }
        $program = $DB->get_record('local_annualtraining_program',
            ['cmid' => $event->contextinstanceid, 'enabled' => 1]);
        $user = \core_user::get_user($event->userid);
        if ($program && $user) {
            service::sync_user($program, $user, $event->timecreated, $launch);
        }
    }
}
