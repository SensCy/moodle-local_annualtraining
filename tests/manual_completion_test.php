<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining;
defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

use local_annualtraining\local\cycle;
use local_annualtraining\local\service;
use local_annualtraining\local\reminders;
use local_annualtraining\local\report;

/**
 * @covers \local_annualtraining\observer
 * @covers \local_annualtraining\local\service
 * @covers \local_annualtraining\local\report
 * @covers \local_annualtraining\privacy\provider
 */
final class manual_completion_test extends \advanced_testcase {
    private function fixture(): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablecompletion', 1);
        $g = $this->getDataGenerator();
        $course = $g->create_course(['enablecompletion' => 1]);
        $activity = $g->create_module('h5pactivity', ['course' => $course->id, 'enabletracking' => 1,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $field = $g->create_custom_profile_field(['shortname' => 'employeestatus', 'name' => 'Employee Status',
            'datatype' => 'menu', 'param1' => "Staff\nDirector", 'locked' => 1]);
        $staff = $g->create_user(['profile_field_employeestatus' => 'Staff']);
        $g->enrol_user($staff->id, $course->id, 'student');
        $p = (object)['courseid' => $course->id, 'cmid' => $activity->cmid, 'enabled' => 1, 'reminders' => 1,
            'statusfieldid' => $field->id, 'staffvalue' => 'Staff', 'directorvalue' => 'Director',
            'requirepass' => 1, 'timezone' => 'America/New_York', 'timecreated' => time(), 'timemodified' => time()];
        $p->id = $DB->insert_record('local_annualtraining_program', $p);
        return [$p, $staff, $activity, $course];
    }

    /** Simulate a stored Moodle override predating installation or a missed/bulk event. */
    private function stored_override(int $cmid, int $userid, int $when, int $state = COMPLETION_COMPLETE,
            ?int $actor = null): void {
        global $DB;
        $data = (object)['coursemoduleid' => $cmid, 'userid' => $userid, 'completionstate' => $state,
            'viewed' => 0, 'timemodified' => $when, 'overrideby' => $actor ?? get_admin()->id];
        if ($id = $DB->get_field('course_modules_completion', 'id', ['coursemoduleid' => $cmid, 'userid' => $userid])) {
            $data->id = $id;
            $DB->update_record('course_modules_completion', $data);
        } else {
            $DB->insert_record('course_modules_completion', $data);
        }
    }

    public static function participant_statuses(): array {
        return ['Staff' => ['Staff'], 'Director' => ['Director']];
    }

    /** @dataProvider participant_statuses */
    public function test_moodle_override_event_credits_recipient_and_stops_reminders(string $status): void {
        global $DB;
        [$p, $staff, , $course] = $this->fixture();
        $DB->set_field('user_info_data', 'data', $status, ['fieldid' => $p->statusfieldid, 'userid' => $staff->id]);
        $cm = get_coursemodule_from_id('h5pactivity', $p->cmid);
        $completion = new \completion_info($course);
        $before = time();
        $completion->update_state($cm, COMPLETION_COMPLETE, $staff->id, true);
        $record = $DB->get_record('local_annualtraining_record', ['programid' => $p->id, 'userid' => $staff->id], '*', MUST_EXIST);
        $this->assertGreaterThanOrEqual($before, (int)$record->completiontime);
        $this->assertSame('manual', $record->completionsource);
        $this->assertEquals(get_admin()->id, $record->completedby);
        $this->assertEquals(0, $record->attemptid);
        $this->assertEquals(0, $record->startedat);
        $this->assertFalse($DB->record_exists('local_annualtraining_record', ['userid' => get_admin()->id]));
        $sink = $this->redirectMessages();
        $this->assertFalse(reminders::send($p, $record->id, time()));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $rows = report::rows($p, get_admin(), $record->cycleyear, 'complete');
        try {
            $row = $rows->current();
            $this->assertContains(get_string('completemanual', 'local_annualtraining'), report::values($row, $p->timezone));
            $csv = report::values($row, $p->timezone, true);
            $this->assertCount(count(report::headings(true)), $csv);
            $this->assertContains(fullname(get_admin()) . ' (#' . get_admin()->id . ')', $csv);
        } finally {
            $rows->close();
        }
    }

    public function test_existing_override_imports_without_launch_and_preserves_resume_state(): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $when = time() - 60;
        $this->stored_override($p->cmid, $staff->id, $when);
        $stateid = $DB->insert_record('xapi_states', (object)['component' => 'mod_h5pactivity', 'userid' => $staff->id,
            'itemid' => \context_module::instance($p->cmid)->id, 'stateid' => 'state',
            'statedata' => '{"progress":90}', 'timecreated' => $when]);
        service::sync_roster($p, time());
        $record = service::sync_user($p, $staff, time(), true);
        $this->assertEquals($when, $record->completiontime);
        $this->assertEquals(0, $record->startedat);
        $this->assertTrue($DB->record_exists('xapi_states', ['id' => $stateid]));
        $this->assertEquals(1, $DB->count_records('local_annualtraining_record', ['programid' => $p->id]));
    }

    public function test_ordinary_ticks_and_failed_or_future_overrides_do_not_count(): void {
        [$p, $staff] = $this->fixture();
        $now = time();
        foreach ([[COMPLETION_COMPLETE, 0, $now - 60], [COMPLETION_COMPLETE_FAIL, get_admin()->id, $now - 60],
                [COMPLETION_INCOMPLETE, get_admin()->id, $now - 60], [COMPLETION_COMPLETE, get_admin()->id, $now + 60]] as $case) {
            $this->stored_override($p->cmid, $staff->id, $case[2], $case[0], $case[1]);
            $this->assertEquals(0, service::sync_user($p, $staff, $now)->completiontime);
        }
        $this->stored_override($p->cmid, $staff->id, $now - 60, COMPLETION_COMPLETE_PASS);
        $this->assertEquals($now - 60, service::sync_user($p, $staff, $now)->completiontime);
    }

    public function test_reminder_rechecks_a_manual_approval_when_its_event_was_missed(): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $now = time();
        $record = service::sync_user($p, $staff, $now);
        $this->assertEquals(0, $record->completiontime);
        $this->stored_override($p->cmid, $staff->id, $now - 10);
        $sink = $this->redirectMessages();
        $this->assertFalse(reminders::send($p, $record->id, $now));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $saved = $DB->get_record('local_annualtraining_record', ['id' => $record->id], '*', MUST_EXIST);
        $this->assertEquals($now - 10, $saved->completiontime);
        $this->assertSame('manual', $saved->completionsource);
    }

    public function test_learner_self_completion_does_not_grant_annual_credit_or_override_permission(): void {
        global $DB;
        [$p, $staff, , $course] = $this->fixture();
        $this->setUser($staff);
        $cm = get_coursemodule_from_id('h5pactivity', $p->cmid);
        $completion = new \completion_info($course);
        $completion->update_state($cm, COMPLETION_COMPLETE, $staff->id);
        $this->assertEquals(0, $DB->count_records('local_annualtraining_record'));
        $this->assertEquals(0, service::sync_user($p, $staff, time())->completiontime);
        $this->expectException(\required_capability_exception::class);
        $completion->update_state($cm, COMPLETION_INCOMPLETE, $staff->id, true);
    }

    public function test_upgrade_adds_evidence_fields_without_changing_existing_h5p_results(): void {
        global $DB, $CFG;
        [$p, $staff] = $this->fixture();
        $this->preventResetByRollback();
        $record = service::sync_user($p, $staff, time());
        $record->completiontime = time() - 60;
        $record->attemptid = 123;
        $record->rawscore = 3;
        $record->maxscore = 4;
        $DB->update_record('local_annualtraining_record', $record);
        $manager = $DB->get_manager();
        $table = new \xmldb_table('local_annualtraining_record');
        foreach (['completedby', 'completionsource'] as $name) {
            $manager->drop_field($table, new \xmldb_field($name));
        }
        set_config('version', 2026092200, 'local_annualtraining');
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/annualtraining/db/upgrade.php');
        $this->assertTrue(xmldb_local_annualtraining_upgrade(2026092200));
        $saved = $DB->get_record('local_annualtraining_record', ['id' => $record->id], '*', MUST_EXIST);
        $this->assertSame('h5p', $saved->completionsource);
        $this->assertEquals(0, $saved->completedby);
        foreach (['completiontime', 'attemptid', 'rawscore', 'maxscore', 'timeassigned', 'cycleyear'] as $field) {
            $this->assertEquals($record->$field, $saved->$field);
        }
        $this->assertTrue(xmldb_local_annualtraining_upgrade(2026092201));
        $this->assertEquals(2026092201, get_config('local_annualtraining', 'version'));
    }

    public function test_cutoff_is_inclusive_and_override_does_not_carry_forward_twice(): void {
        [$p, $staff] = $this->fixture();
        $period = cycle::for_year(2026, $p->timezone);
        $cutoff = cycle::grace_start($period->start, $p->timezone);
        $this->stored_override($p->cmid, $staff->id, $cutoff - 1);
        $this->assertEquals(0, service::sync_user($p, $staff, $period->start)->completiontime);
        $this->stored_override($p->cmid, $staff->id, $cutoff);
        $record = service::sync_user($p, $staff, $period->start, true);
        $this->assertEquals($cutoff, $record->completiontime);
        $this->assertEquals(get_admin()->id, $record->completedby);
        $this->assertEquals(0, $record->startedat);
        $this->assertEquals(0, service::sync_user($p, $staff, $period->end)->completiontime);
    }

    public function test_native_incomplete_override_revokes_open_year_manual_credit(): void {
        global $DB;
        [$p, $staff, , $course] = $this->fixture();
        $cm = get_coursemodule_from_id('h5pactivity', $p->cmid);
        $completion = new \completion_info($course);
        $completion->update_state($cm, COMPLETION_COMPLETE, $staff->id, true);
        $completion->update_state($cm, COMPLETION_INCOMPLETE, $staff->id, true);
        $record = $DB->get_record('local_annualtraining_record', ['programid' => $p->id, 'userid' => $staff->id], '*', MUST_EXIST);
        $this->assertEquals(0, $record->completiontime);
        $this->assertSame('', $record->completionsource);
        $this->assertEquals(0, $record->completedby);
        $this->assertTrue(cycle::reminder_due($record, time()));
        $completion->update_state($cm, COMPLETION_COMPLETE, $staff->id, true);
        $this->assertGreaterThan(0, service::sync_user($p, $staff, time())->completiontime);
    }

    /** @dataProvider participant_statuses */
    public function test_reversal_preserves_closed_year_but_removes_carried_manual_credit(string $status): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $DB->set_field('user_info_data', 'data', $status, ['fieldid' => $p->statusfieldid, 'userid' => $staff->id]);
        $period = cycle::for_year(2026, $p->timezone);
        $when = $period->start - 86400;
        $this->stored_override($p->cmid, $staff->id, $when);
        $old = service::sync_user($p, $staff, $when);
        $current = service::sync_user($p, $staff, $period->start);
        $this->assertEquals($when, $old->completiontime);
        $this->assertEquals($when, $current->completiontime);
        $this->stored_override($p->cmid, $staff->id, $period->start + 60, COMPLETION_INCOMPLETE);
        $current = service::sync_user($p, $staff, $period->start + 60);
        $this->assertEquals(0, $current->completiontime);
        $cm = service::activity($p);
        $old = service::reconcile($p, $old, $cm, $period->start + 60);
        $this->assertEquals($when, $old->completiontime);
        $this->assertEquals($when, $DB->get_field('local_annualtraining_record', 'completiontime', ['id' => $old->id]));
    }

    public function test_paused_excluded_and_other_activity_overrides_are_not_assigned(): void {
        global $DB;
        [$p, $staff, , $course] = $this->fixture();
        $g = $this->getDataGenerator();
        $othercourse = $g->create_course(['enablecompletion' => 1]);
        $other = $g->create_module('h5pactivity', ['course' => $othercourse->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $g->enrol_user($staff->id, $othercourse->id, 'student');
        (new \completion_info($othercourse))->update_state(get_coursemodule_from_id('h5pactivity', $other->cmid),
            COMPLETION_COMPLETE, $staff->id, true);
        $this->assertEquals(0, $DB->count_records('local_annualtraining_record'));
        $p->enabled = 0;
        $DB->update_record('local_annualtraining_program', $p);
        (new \completion_info($course))->update_state(get_coursemodule_from_id('h5pactivity', $p->cmid),
            COMPLETION_COMPLETE, $staff->id, true);
        $this->assertEquals(0, $DB->count_records('local_annualtraining_record'));
        $p->enabled = 1;
        $DB->update_record('local_annualtraining_program', $p);
        $staff->email = 'service@senscyscore.com';
        $DB->set_field('user', 'email', $staff->email, ['id' => $staff->id]);
        service::sync_roster($p, time());
        $this->assertEquals(0, $DB->count_records('local_annualtraining_record'));
    }

    public function test_h5p_evidence_is_not_replaced_by_manual_override(): void {
        global $DB;
        [$p, $staff, $activity] = $this->fixture();
        $now = time();
        $record = service::sync_user($p, $staff, $now - 120, true);
        $attemptid = $DB->insert_record('h5pactivity_attempts', (object)['h5pactivityid' => $activity->id,
            'userid' => $staff->id, 'attempt' => 1, 'timecreated' => $now - 60, 'timemodified' => $now - 60,
            'completion' => 1, 'success' => 1]);
        $record = service::sync_user($p, $staff, $now);
        $this->stored_override($p->cmid, $staff->id, $now);
        $record = service::sync_user($p, $staff, $now);
        $this->assertSame('h5p', $record->completionsource);
        $this->assertEquals($attemptid, $record->attemptid);
        $this->assertEquals($now - 60, $record->completiontime);
        $this->assertEquals(0, $record->completedby);
    }

    public function test_privacy_erases_approver_identity_without_removing_learner_credit(): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $approver = $this->getDataGenerator()->create_user();
        $this->stored_override($p->cmid, $staff->id, time() - 60, COMPLETION_COMPLETE, $approver->id);
        $record = service::sync_user($p, $staff, time());
        $context = \context_course::instance($p->courseid);
        $contexts = \local_annualtraining\privacy\provider::get_contexts_for_userid($approver->id);
        $this->assertContains((int)$context->id, array_map('intval', $contexts->get_contextids()));
        $approved = new \core_privacy\local\request\approved_contextlist($approver, 'local_annualtraining', [$context->id]);
        \local_annualtraining\privacy\provider::delete_data_for_user($approved);
        $saved = $DB->get_record('local_annualtraining_record', ['id' => $record->id], '*', MUST_EXIST);
        $this->assertEquals(0, $saved->completedby);
        $this->assertEquals($record->completiontime, $saved->completiontime);
        $this->assertSame('manual', $saved->completionsource);
        $this->assertEquals(0, service::sync_user($p, $staff, time())->completedby);
    }
}
