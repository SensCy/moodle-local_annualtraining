<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** Annual assignments and completion evidence, independent of Moodle's lifetime completion tick. */
final class service {
    /** Find a configured course programme. */
    public static function program(int $courseid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_annualtraining_program', ['courseid' => $courseid]) ?: null;
    }

    /** Validate the configured native H5P activity before processing any learners. */
    public static function activity(\stdClass $program): ?\stdClass {
        global $DB;
        $cm = get_coursemodule_from_id('h5pactivity', $program->cmid, $program->courseid);
        if (!$cm || !empty($cm->deletioninprogress) ||
                !$DB->get_field('h5pactivity', 'enabletracking', ['id' => $cm->instance])) {
            return null;
        }
        return $cm;
    }

    /** Per-person lock shared by event observers, reporting and the scheduled task. */
    public static function lock(int $programid, int $userid): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('local_annualtraining');
        $lock = $factory->get_lock($programid . ':' . $userid, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'local_annualtraining');
        }
        return $lock;
    }

    /** Create/reconcile an annual assignment; on launch discard only saved H5P resume state. */
    public static function sync_user(\stdClass $program, \stdClass $user, int $now, bool $launch = false): ?\stdClass {
        global $DB;
        if (!$program->enabled || !access::is_participant($program, $user) || !($cm = self::activity($program))) {
            return null;
        }
        $lock = self::lock((int)$program->id, (int)$user->id);
        try {
            $period = cycle::for_time($now, $program->timezone);
            $conditions = ['programid' => $program->id, 'userid' => $user->id,
                'cycleyear' => $period->year];
            $record = $DB->get_record('local_annualtraining_record', $conditions);
            if (!$record) {
                $record = (object)($conditions + [
                    'cyclestart' => $period->start, 'cycleend' => $period->end,
                    'timeassigned' => $now, 'startedat' => 0, 'completiontime' => 0,
                    'completionsource' => '', 'completedby' => 0, 'attemptid' => 0,
                    'rawscore' => 0, 'maxscore' => 0, 'lastreminded' => 0, 'lastattempted' => 0, 'remindercount' => 0,
                ]);
                $record->id = $DB->insert_record('local_annualtraining_record', $record);
            }
            // Apply the October exception before clearing progress or sending any reminders.
            $record = self::reconcile($program, $record, $cm, $now);
            if ($launch && !$record->startedat && !$record->completiontime) {
                // Moodle fires course_module_viewed before constructing the player. Clearing state
                // here starts the new year's video afresh without deleting previous attempts/grades.
                $handler = \core_xapi\handler::create('mod_h5pactivity');
                $handler->wipe_states(\context_module::instance($cm->id)->id, $user->id);
                $record->startedat = $now;
                $DB->update_record('local_annualtraining_record', $record);
                return self::reconcile($program, $record, $cm, $now);
            }
            return $record;
        } finally {
            $lock->release();
        }
    }

    /** Reconcile annual evidence while holding the participant lock. Closed-year credits are retained. */
    public static function reconcile(\stdClass $program, \stdClass $record, \stdClass $cm, ?int $now = null): \stdClass {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $now = $now ?? time();
        // Keep closed-year evidence and genuine H5P completions. Manual corrections affect the open year only.
        if ($record->completiontime && (($record->completionsource ?? '') !== 'manual' || $record->cycleend <= $now)) {
            return $record;
        }
        $manual = $DB->get_record('course_modules_completion', ['coursemoduleid' => $cm->id, 'userid' => $record->userid]);
        // Moodle sets overrideby only for a user with moodle/course:overridecompletion permission.
        // Ordinary automatic ticks and learner self-completion have no approving user and never qualify.
        if ($manual && !empty($manual->overrideby) &&
                in_array((int)$manual->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true) &&
                $manual->timemodified >= cycle::grace_start((int)$record->cyclestart, $program->timezone) &&
                $manual->timemodified < $record->cycleend && $manual->timemodified <= $now) {
            if (!$record->completiontime) {
                $record->completiontime = $manual->timemodified;
                $record->completionsource = 'manual';
                $record->completedby = $manual->overrideby;
                $record->attemptid = 0;
                $record->rawscore = 0;
                $record->maxscore = 0;
                $DB->update_record('local_annualtraining_record', $record);
            }
            return $record;
        }
        // A later explicit incomplete/failed override revokes manual credit for the current cycle.
        // Do not erase evidence merely because a core row was deleted or changed automatically.
        if ($record->completiontime && $manual && !empty($manual->overrideby) &&
                !in_array((int)$manual->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true) &&
                $manual->timemodified >= $record->completiontime && $manual->timemodified < $record->cycleend &&
                $manual->timemodified <= $now) {
            $record->completiontime = 0;
            $record->completionsource = '';
            $record->completedby = 0;
            $DB->update_record('local_annualtraining_record', $record);
        }
        if ($record->completiontime) {
            return $record;
        }
        // Read the original native attempt, never a previous year's carried-forward record.
        // Its original date prevents the same completion from satisfying successive renewals.
        $params = ['activity' => $cm->instance, 'user' => $record->userid,
            'start' => cycle::grace_start((int)$record->cyclestart, $program->timezone), 'end' => $record->cyclestart];
        $sql = 'SELECT * FROM {h5pactivity_attempts}
                 WHERE h5pactivityid = :activity AND userid = :user AND completion = 1
                   AND timecreated >= :start AND timecreated < :end';
        if ($program->requirepass) {
            $sql .= ' AND success = 1';
        }
        $recent = $DB->get_records_sql($sql . ' ORDER BY timecreated DESC, id DESC', $params, 0, 1);
        if ($attempt = reset($recent)) {
            return self::save_completion($record, $attempt);
        }
        if (!$record->startedat) {
            return $record;
        }
        $params = ['activity' => $cm->instance, 'user' => $record->userid,
            'start' => max($record->cyclestart, $record->startedat), 'end' => $record->cycleend];
        $sql = 'SELECT * FROM {h5pactivity_attempts}
                 WHERE h5pactivityid = :activity AND userid = :user AND completion = 1
                   AND timecreated >= :start AND timecreated < :end';
        if ($program->requirepass) {
            $sql .= ' AND success = 1';
        }
        $attempts = $DB->get_records_sql($sql . ' ORDER BY timecreated ASC, id ASC', $params, 0, 1);
        $attempt = reset($attempts);
        if ($attempt && cycle::accepts($record, $attempt, (bool)$program->requirepass)) {
            return self::save_completion($record, $attempt);
        }
        return $record;
    }

    /** Preserve the original evidence date, including when it predates this annual cycle. */
    private static function save_completion(\stdClass $record, \stdClass $attempt): \stdClass {
        global $DB;
        $record->completiontime = $attempt->timecreated;
        $record->completionsource = 'h5p';
        $record->completedby = 0;
        $record->attemptid = $attempt->id;
        $record->rawscore = $attempt->rawscore ?? 0;
        $record->maxscore = $attempt->maxscore ?? 0;
        $DB->update_record('local_annualtraining_record', $record);
        return $record;
    }

    /** Populate this year's roster including people who have never opened the activity. */
    public static function sync_roster(\stdClass $program, int $now): void {
        global $DB;
        if (!$program->enabled || !access::fields_valid($program) || !self::activity($program)) {
            return;
        }
        $context = \context_course::instance($program->courseid);
        [$enrolledsql, $params] = get_enrolled_sql($context, '', 0, true);
        $users = $DB->get_recordset_sql("SELECT u.* FROM {user} u
            JOIN ($enrolledsql) enrolled ON enrolled.id = u.id WHERE u.deleted = 0 AND u.suspended = 0", $params);
        try {
            foreach ($users as $user) {
                self::sync_user($program, $user, $now);
            }
        } finally {
            $users->close();
        }
    }

    /** Recover missed completion events even after a user unenrols or a year ends. */
    public static function reconcile_pending(\stdClass $program): void {
        global $DB;
        if (!($cm = self::activity($program))) {
            return;
        }
        $records = $DB->get_recordset_select('local_annualtraining_record',
            'programid = ? AND completiontime = 0', [$program->id]);
        try {
            foreach ($records as $record) {
                $lock = self::lock((int)$program->id, (int)$record->userid);
                try {
                    $fresh = $DB->get_record('local_annualtraining_record', ['id' => $record->id], '*', MUST_EXIST);
                    self::reconcile($program, $fresh, $cm);
                } finally {
                    $lock->release();
                }
            }
        } finally {
            $records->close();
        }
    }
}
