<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** Weekly notifications; Moodle's message queue is responsible for actual delivery. */
final class reminders {
    /** Recheck current access and completion while holding the shared participant lock. */
    public static function send(\stdClass $program, int $recordid, int $now): bool {
        global $DB, $CFG;
        require_once($CFG->libdir . '/messagelib.php');
        if (!$program->enabled || !$program->reminders || !($cm = service::activity($program))) {
            return false;
        }
        $record = $DB->get_record('local_annualtraining_record', ['id' => $recordid, 'programid' => $program->id], '*', MUST_EXIST);
        $lock = service::lock((int)$program->id, (int)$record->userid);
        try {
            $record = $DB->get_record('local_annualtraining_record', ['id' => $recordid], '*', MUST_EXIST);
            $user = \core_user::get_user($record->userid);
            if (!$user || !access::is_participant($program, $user)) {
                return false;
            }
            $record = service::reconcile($program, $record, $cm, $now);
            if (!cycle::reminder_due($record, $now)) {
                return false;
            }
            $course = get_course($program->courseid);
            $cminfo = get_fast_modinfo($course, $user->id)->get_cm($cm->id);
            if (!$course->visible || !$cminfo->uservisible ||
                    !has_capability('mod/h5pactivity:submit', \context_module::instance($cm->id), $user, false)) {
                return false;
            }
            $record->lastattempted = $now;
            $DB->update_record('local_annualtraining_record', $record);
            $url = new \moodle_url('/local/annualtraining/view.php', ['courseid' => $program->courseid]);
            $a = (object)[
                'name' => fullname($user), 'course' => format_string($course->fullname, true,
                    ['context' => \context_course::instance($course->id)]),
                'cycle' => $record->cycleyear . '/' . ($record->cycleyear + 1), 'url' => $url->out(false),
            ];
            $message = new \core\message\message();
            $message->component = 'local_annualtraining';
            $message->name = 'reminder';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string_manager()->get_string('remindersubject', 'local_annualtraining', $a, $user->lang);
            $message->fullmessage = get_string_manager()->get_string('reminderbody', 'local_annualtraining', $a, $user->lang);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('pluginname', 'local_annualtraining');
            $message->courseid = $program->courseid;
            if (!message_send($message)) {
                return false;
            }
            $record->lastreminded = $now;
            $record->remindercount++;
            $DB->update_record('local_annualtraining_record', $record);
            return true;
        } finally {
            $lock->release();
        }
    }
}
