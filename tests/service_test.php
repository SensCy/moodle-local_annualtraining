<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

use local_annualtraining\local\access;
use local_annualtraining\local\cycle;
use local_annualtraining\local\service;
use local_annualtraining\local\reminders;
use local_annualtraining\local\report;

/** @covers \local_annualtraining\local\service
 * @covers \local_annualtraining\local\access
 * @covers \local_annualtraining\local\reminders
 * @covers \local_annualtraining\local\report
 */
final class service_test extends \advanced_testcase {
    private function fixture(): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $g = $this->getDataGenerator();
        $course = $g->create_course();
        $activity = $g->create_module('h5pactivity', ['course' => $course->id, 'enabletracking' => 1]);
        $field = $g->create_custom_profile_field(['shortname' => 'employeestatus', 'name' => 'Employee Status',
            'datatype' => 'menu', 'param1' => "Staff\nDirector", 'locked' => 1]);
        $staff = $g->create_user(['profile_field_employeestatus' => 'Staff']);
        $director = $g->create_user(['profile_field_employeestatus' => 'Director']);
        $outsider = $g->create_user(['profile_field_employeestatus' => 'Director']);
        foreach ([$staff, $director] as $user) {
            $g->enrol_user($user->id, $course->id, 'student');
        }
        $cohort = $g->create_cohort();
        foreach ([$staff, $director] as $user) {
            cohort_add_member($cohort->id, $user->id);
        }
        $p = (object)['courseid' => $course->id, 'cmid' => $activity->cmid, 'enabled' => 1, 'reminders' => 1,
            'statusfieldid' => $field->id, 'staffvalue' => 'Staff', 'directorvalue' => 'Director',
            'requirepass' => 0, 'timezone' => 'America/New_York',
            'timecreated' => time(), 'timemodified' => time()];
        $p->id = $DB->insert_record('local_annualtraining_program', $p);
        return [$p, $staff, $director, $outsider, $activity, $cohort];
    }

    public function test_report_access_and_profile_lock(): void {
        global $DB;
        [$p, $staff, $director, $outsider] = $this->fixture();
        $this->assertFalse(access::can_report($p, $staff));
        $this->assertTrue(access::can_report($p, $director));
        $this->assertFalse(access::can_report($p, $outsider));
        $DB->set_field('user_info_field', 'locked', 0, ['id' => $p->statusfieldid]);
        $this->assertFalse(access::can_report($p, $director));
        $this->assertFalse(access::is_participant($p, $staff));
        $this->assertFalse(access::is_participant($p, $director));
        $DB->set_field('user_info_field', 'locked', 1, ['id' => $p->statusfieldid]);
        $DB->set_field('user_info_field', 'signup', 1, ['id' => $p->statusfieldid]);
        $this->assertFalse(access::can_report($p, $director));
    }

    public function test_staff_cannot_query_csv_data(): void {
        [$p, $staff] = $this->fixture();
        $this->expectException(\moodle_exception::class);
        report::where($p, $staff, 2026, 'all');
    }

    public function test_roster_contains_staff_and_directors_with_no_activity_views(): void {
        global $DB;
        [$p, $staff, $director] = $this->fixture();
        service::sync_roster($p, time());
        service::sync_roster($p, time());
        $this->assertEquals(2, $DB->count_records('local_annualtraining_record', ['programid' => $p->id]));
        foreach ([$staff, $director] as $user) {
            $r = $DB->get_record('local_annualtraining_record', ['programid' => $p->id, 'userid' => $user->id]);
            $this->assertEquals(0, $r->startedat);
            $this->assertEquals(0, $r->completiontime);
        }
    }

    public static function participant_roles(): array {
        return ['Staff' => [false], 'Director' => [true]];
    }

    /** @dataProvider participant_roles */
    public function test_rollover_carries_recent_completion_once_and_preserves_history(bool $isdirector): void {
        global $DB;
        [$p, $staff, $director, , $activity] = $this->fixture();
        $staff = $isdirector ? $director : $staff;
        $before = strtotime('2026-09-30 12:00:00 UTC');
        $old = service::sync_user($p, $staff, $before, true);
        $DB->insert_record('h5pactivity_attempts', (object)['h5pactivityid' => $activity->id,
            'userid' => $staff->id, 'attempt' => 1, 'timecreated' => $before + 60, 'timemodified' => $before + 60,
            'completion' => 1, 'success' => 1, 'rawscore' => 1, 'maxscore' => 1]);
        $old = service::sync_user($p, $staff, $before + 61);
        $this->assertEquals($before + 60, $old->completiontime);
        $now = strtotime('2026-10-01 04:00:00 UTC');
        $new = service::sync_user($p, $staff, $now, true);
        $this->assertNotEquals($old->id, $new->id);
        $this->assertEquals($old->completiontime, $new->completiontime);
        $this->assertEquals($old->attemptid, $new->attemptid);
        $this->assertEquals(0, $new->startedat);
        $this->assertEquals($before + 60, $DB->get_field('local_annualtraining_record', 'completiontime', ['id' => $old->id]));
        $this->assertEquals(1, $DB->count_records('h5pactivity_attempts', ['h5pactivityid' => $activity->id]));
        $sink = $this->redirectMessages();
        $this->assertFalse(reminders::send($p, $new->id, $now + 86400));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $next = service::sync_user($p, $staff, cycle::for_year(2027, $p->timezone)->start, true);
        $this->assertEquals(0, $next->completiontime);
        $this->assertGreaterThan(0, $next->startedat);
    }

    /** @dataProvider participant_roles */
    public function test_reminders_are_weekly_and_stop_after_completion(bool $isdirector): void {
        global $DB;
        [$p, $staff, $director, , $activity] = $this->fixture();
        $staff = $isdirector ? $director : $staff;
        $now = cycle::for_year(2026, $p->timezone)->start + 86400;
        $r = service::sync_user($p, $staff, $now, true);
        $sink = $this->redirectMessages();
        $this->assertTrue(reminders::send($p, $r->id, $now));
        $this->assertFalse(reminders::send($p, $r->id, $now + 60));
        $this->assertTrue(reminders::send($p, $r->id, $now + 7 * 86400));
        $DB->insert_record('h5pactivity_attempts', (object)['h5pactivityid' => $activity->id,
            'userid' => $staff->id, 'attempt' => 1, 'timecreated' => $now + 8 * 86400,
            'timemodified' => $now + 8 * 86400, 'completion' => 1, 'success' => 1]);
        $this->assertFalse(reminders::send($p, $r->id, $now + 14 * 86400));
        $this->assertCount(2, $sink->get_messages());
        $sink->close();
    }

    public function test_suspended_user_is_not_reminded(): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $r = service::sync_user($p, $staff, time());
        $DB->set_field('user', 'suspended', 1, ['id' => $staff->id]);
        $sink = $this->redirectMessages();
        $this->assertFalse(reminders::send($p, $r->id, time()));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    public function test_wrong_course_director_cannot_read_another_clients_records(): void {
        [$p, $staff, $director, $outsider] = $this->fixture();
        $othercourse = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($outsider->id, $othercourse->id, 'student');
        service::sync_user($p, $staff, time());
        $this->expectException(\moodle_exception::class);
        report::count($p, $outsider, cycle::for_time(time(), $p->timezone)->year, 'all');
    }

    public function test_privacy_deletes_only_approved_user(): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $second = $this->getDataGenerator()->create_user(['profile_field_employeestatus' => 'Staff']);
        $this->getDataGenerator()->enrol_user($second->id, $p->courseid, 'student');
        service::sync_user($p, $staff, time());
        service::sync_user($p, $second, time());
        $context = \context_course::instance($p->courseid);
        $contexts = \local_annualtraining\privacy\provider::get_contexts_for_userid($staff->id);
        $this->assertContains((int)$context->id, array_map('intval', $contexts->get_contextids()));
        $approved = new \core_privacy\local\request\approved_contextlist($staff, 'local_annualtraining', [$context->id]);
        \local_annualtraining\privacy\provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('local_annualtraining_record', ['userid' => $staff->id]));
        $this->assertTrue($DB->record_exists('local_annualtraining_record', ['userid' => $second->id]));
    }

    public function test_configuration_form_accepts_locked_status_field(): void {
        [$p] = $this->fixture();
        $form = new \local_annualtraining\form\program_form(null,
            ['course' => get_course($p->courseid), 'program' => $p]);
        $this->assertSame([], $form->validation((array)$p, []));
    }

    public function test_native_launch_clears_only_own_resume_state_once_per_cycle(): void {
        global $DB;
        [$p, $staff, $director] = $this->fixture();
        $context = \context_module::instance($p->cmid);
        $state = (object)['component' => 'mod_h5pactivity', 'userid' => $staff->id, 'itemid' => $context->id,
            'stateid' => 'state', 'statedata' => '{"progress":90}', 'timecreated' => time() - 100];
        $oldid = $DB->insert_record('xapi_states', $state);
        $other = clone $state;
        $other->userid = $director->id;
        $otherid = $DB->insert_record('xapi_states', $other);
        $this->setUser($staff);
        $cm = get_coursemodule_from_id('h5pactivity', $p->cmid);
        $manager = \mod_h5pactivity\local\manager::create_from_coursemodule($cm);
        $manager->set_module_viewed(get_course($p->courseid));
        $this->assertFalse($DB->record_exists('xapi_states', ['id' => $oldid]));
        $this->assertTrue($DB->record_exists('xapi_states', ['id' => $otherid]));
        $newid = $DB->insert_record('xapi_states', $state);
        $manager->set_module_viewed(get_course($p->courseid));
        $this->assertTrue($DB->record_exists('xapi_states', ['id' => $newid]));
        $period = cycle::for_time(time(), $p->timezone);
        service::sync_user($p, $staff, $period->end, true);
        $this->assertFalse($DB->record_exists('xapi_states', ['id' => $newid]));
        $this->assertTrue($DB->record_exists('xapi_states', ['id' => $otherid]));
    }

    /** @dataProvider participant_roles */
    public function test_native_statement_event_records_completion(bool $isdirector): void {
        global $DB;
        [$p, $staff, $director, , $activity] = $this->fixture();
        $staff = $isdirector ? $director : $staff;
        $now = time();
        $record = service::sync_user($p, $staff, $now, true);
        $attemptid = $DB->insert_record('h5pactivity_attempts', (object)['h5pactivityid' => $activity->id,
            'userid' => $staff->id, 'attempt' => 1, 'timecreated' => $now, 'timemodified' => $now,
            'completion' => 1, 'success' => 1]);
        \mod_h5pactivity\event\statement_received::create([
            'objectid' => $activity->id, 'context' => \context_module::instance($p->cmid),
            'userid' => $staff->id, 'other' => [],
        ])->trigger();
        $saved = $DB->get_record('local_annualtraining_record', ['id' => $record->id]);
        $this->assertEquals($attemptid, $saved->attemptid);
        $this->assertEquals($now, $saved->completiontime);
    }

    public function test_scheduled_task_assigns_and_reminds_every_active_participant_once(): void {
        global $DB;
        [$p, $staff, $director] = $this->fixture();
        $unclassified = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($unclassified->id, $p->courseid, 'student');
        $sink = $this->redirectMessages();
        $task = new \local_annualtraining\task\process_training();
        $task->execute();
        $task->execute();
        $this->assertEquals(3, $DB->count_records('local_annualtraining_record', ['programid' => $p->id]));
        $messages = $sink->get_messages();
        $this->assertCount(3, $messages);
        $this->assertEqualsCanonicalizing([$staff->id, $director->id, $unclassified->id], array_column($messages, 'useridto'));
        $this->assertFalse(access::can_report($p, $unclassified));
        $sink->close();
    }

    public function test_promotion_keeps_requirement_and_report_without_extra_learner_tab(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/local/annualtraining/lib.php');
        [$p, $staff] = $this->fixture();
        $record = service::sync_user($p, $staff, time());
        $DB->set_field('user_info_data', 'data', 'Director', ['fieldid' => $p->statusfieldid, 'userid' => $staff->id]);
        $this->assertEquals($record->id, service::sync_user($p, $staff, time())->id);
        $this->assertTrue(access::is_participant($p, $staff));
        $this->assertTrue(access::can_report($p, $staff));
        $this->setUser($staff);
        $navigation = new \navigation_node(['text' => 'Course']);
        \local_annualtraining_extend_navigation_course($navigation, get_course($p->courseid),
            \context_course::instance($p->courseid));
        $urls = [];
        foreach ($navigation->children as $node) {
            $urls[] = $node->action->out(false);
        }
        $this->assertNotContains((new \moodle_url('/local/annualtraining/view.php', ['courseid' => $p->courseid]))->out(false), $urls);
        $this->assertContains((new \moodle_url('/local/annualtraining/report.php', ['courseid' => $p->courseid]))->out(false), $urls);
        $sink = $this->redirectMessages();
        $this->assertTrue(reminders::send($p, $record->id, time()));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $activityurl = (new \moodle_url('/mod/h5pactivity/view.php', ['id' => $p->cmid]))->out(false);
        $this->assertEquals($activityurl, $messages[0]->contexturl);
        $this->assertStringContainsString($activityurl, $messages[0]->fullmessage);
        $sink->close();
    }
}
