<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\task;
defined('MOODLE_INTERNAL') || die();

use local_annualtraining\local\access;
use local_annualtraining\local\service;
use local_annualtraining\local\reminders;

/** Hourly reconciliation and delivery of notifications due at seven-day intervals. */
class process_training extends \core\task\scheduled_task {
    public function get_name() {
        return get_string('taskname', 'local_annualtraining');
    }

    public function execute() {
        global $DB;
        $now = time();
        $failed = false;
        foreach ($DB->get_records('local_annualtraining_program', ['enabled' => 1]) as $program) {
            try {
                if (!access::fields_valid($program) || !service::activity($program)) {
                    throw new \moodle_exception('invalidconfiguration', 'local_annualtraining');
                }
                service::sync_roster($program, $now);
                service::reconcile_pending($program);
                if (!$program->reminders) {
                    continue;
                }
                $records = $DB->get_recordset_select('local_annualtraining_record',
                    'programid = ? AND completiontime = 0 AND cyclestart <= ? AND cycleend > ?',
                    [$program->id, $now, $now]);
                try {
                    foreach ($records as $record) {
                        try {
                            reminders::send($program, (int)$record->id, $now);
                        } catch (\Throwable $e) {
                            $failed = true;
                            mtrace('Annual training record ' . $record->id . ': ' . $e->getMessage());
                        }
                    }
                } finally {
                    $records->close();
                }
            } catch (\Throwable $e) {
                $failed = true;
                mtrace('Annual training course ' . $program->courseid . ': ' . $e->getMessage());
            }
        }
        if ($failed) {
            throw new \moodle_exception('taskfailed', 'local_annualtraining');
        }
    }
}
