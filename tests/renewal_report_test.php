<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

use local_annualtraining\local\access;
use local_annualtraining\local\cycle;
use local_annualtraining\local\report;
use local_annualtraining\local\service;
use local_annualtraining\local\reminders;

/**
 * @covers \local_annualtraining\local\service
 * @covers \local_annualtraining\local\report
 * @covers \local_annualtraining\local\access
 */
final class renewal_report_test extends \advanced_testcase {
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
        $cohort = $g->create_cohort();
        foreach ([$staff, $director] as $user) {
            $g->enrol_user($user->id, $course->id, 'student');
            cohort_add_member($cohort->id, $user->id);
        }
        $p = (object)['courseid' => $course->id, 'cmid' => $activity->cmid, 'enabled' => 1, 'reminders' => 1,
            'statusfieldid' => $field->id, 'staffvalue' => 'Staff', 'directorvalue' => 'Director',
            'requirepass' => 0, 'timezone' => 'America/New_York', 'timecreated' => time(), 'timemodified' => time()];
        $p->id = $DB->insert_record('local_annualtraining_program', $p);
        return [$p, $staff, $director, $activity, $cohort];
    }

    private function attempt(\stdClass $activity, \stdClass $user, int $when, int $complete = 1, int $success = 1): int {
        global $DB;
        $number = $DB->count_records('h5pactivity_attempts', ['h5pactivityid' => $activity->id, 'userid' => $user->id]) + 1;
        return $DB->insert_record('h5pactivity_attempts', (object)['h5pactivityid' => $activity->id,
            'userid' => $user->id, 'attempt' => $number, 'timecreated' => $when, 'timemodified' => $when,
            'completion' => $complete, 'success' => $success, 'rawscore' => $success, 'maxscore' => 1]);
    }

    private function rows(\stdClass $p, \stdClass $viewer, int $year, string $status = 'all',
            int $offset = 0, int $limit = 0): array {
        $records = report::rows($p, $viewer, $year, $status, $offset, $limit);
        try {
            return iterator_to_array($records);
        } finally {
            $records->close();
        }
    }

    public function test_sixty_day_boundary_and_original_native_evidence(): void {
        [$p, $staff, , $activity] = $this->fixture();
        $period = cycle::for_year(2026, $p->timezone);
        $cutoff = cycle::grace_start($period->start, $p->timezone);
        $this->attempt($activity, $staff, $cutoff - 1);
        $record = service::sync_user($p, $staff, $period->start);
        $this->assertEquals(0, $record->completiontime);
        $id = $this->attempt($activity, $staff, $cutoff);
        $record = service::sync_user($p, $staff, $period->start);
        $this->assertEquals($cutoff, $record->completiontime);
        $this->assertEquals($id, $record->attemptid);
        $this->assertEquals(0, $record->startedat);
    }

    public function test_exception_rejects_incomplete_failed_other_activity_and_other_user(): void {
        [$p, $staff, $director, $activity] = $this->fixture();
        $p->requirepass = 1;
        $period = cycle::for_year(2026, $p->timezone);
        $when = $period->start - 86400;
        $other = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $p->courseid]);
        $this->attempt($other, $staff, $when);
        $this->attempt($activity, $director, $when);
        $this->attempt($activity, $staff, $when, 0);
        $this->attempt($activity, $staff, $when, 1, 0);
        $record = service::sync_user($p, $staff, $period->start);
        $this->assertEquals(0, $record->completiontime);
        $this->attempt($activity, $staff, $period->start);
        $this->assertEquals(0, service::sync_user($p, $staff, $period->start)->completiontime);
        $id = $this->attempt($activity, $staff, $when);
        $this->assertEquals($id, service::sync_user($p, $staff, $period->start)->attemptid);
    }

    public function test_exception_keeps_resume_state_and_suppresses_first_reminder(): void {
        global $DB;
        [$p, $staff, , $activity] = $this->fixture();
        $period = cycle::for_year(2026, $p->timezone);
        $this->attempt($activity, $staff, $period->start - 86400);
        $stateid = $DB->insert_record('xapi_states', (object)['component' => 'mod_h5pactivity', 'userid' => $staff->id,
            'itemid' => \context_module::instance($p->cmid)->id, 'stateid' => 'state',
            'statedata' => '{"progress":90}', 'timecreated' => $period->start - 10]);
        $record = service::sync_user($p, $staff, $period->start, true);
        $this->assertTrue($DB->record_exists('xapi_states', ['id' => $stateid]));
        $sink = $this->redirectMessages();
        $this->assertFalse(reminders::send($p, $record->id, $period->start));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    public function test_paused_report_shows_enrolled_cohort_without_assigning_or_enrolling(): void {
        global $DB;
        [$p, $staff, $director, , $cohort] = $this->fixture();
        $p->enabled = 0;
        $DB->set_field('local_annualtraining_program', 'enabled', 0, ['id' => $p->id]);
        $g = $this->getDataGenerator();
        $unenrolled = $g->create_user(['profile_field_employeestatus' => 'Staff']);
        cohort_add_member($cohort->id, $unenrolled->id);
        $outsider = $g->create_user(['profile_field_employeestatus' => 'Staff']);
        $g->enrol_user($outsider->id, $p->courseid, 'student');
        $year = cycle::for_time(time(), $p->timezone)->year;
        service::sync_roster($p, time());
        $rows = $this->rows($p, $director, $year);
        $this->assertCount(2, $rows);
        $this->assertEquals('unassigned', $rows[$staff->id]->trainingstatus);
        $this->assertEquals('unassigned', $rows[$director->id]->trainingstatus);
        $this->assertEquals('Director', $rows[$director->id]->employeestatus);
        $this->assertContains('Director', report::values($rows[$director->id], $p->timezone));
        $this->assertArrayNotHasKey($unenrolled->id, $rows);
        $this->assertArrayNotHasKey($outsider->id, $rows);
        $this->assertEquals(2, report::count($p, $director, $year, 'all'));
        $this->assertEquals(0, report::count($p, $director, $year, 'assigned'));
        $this->assertEquals(2, report::count($p, $director, $year, 'unassigned'));
        $this->assertArrayNotHasKey('notrequired', report::statuses());
        $this->assertEquals(0, report::count($p, $director, $year, 'notenrolled'));
        $this->assertEquals(0, $DB->count_records('local_annualtraining_record'));
        $this->assertFalse(is_enrolled(\context_course::instance($p->courseid), $unenrolled, '', true));
        $this->assertCount(0, $this->rows($p, $director, $year - 1));
    }

    public function test_duplicate_cohort_memberships_do_not_duplicate_rows_or_csv(): void {
        [$p, $staff, $director] = $this->fixture();
        $g = $this->getDataGenerator();
        $cohort = $g->create_cohort();
        foreach ([$staff, $director] as $user) {
            cohort_add_member($cohort->id, $user->id);
        }
        service::sync_roster($p, time());
        $year = cycle::for_time(time(), $p->timezone)->year;
        $this->assertEquals(2, report::count($p, $director, $year, 'all'));
        $this->assertEquals(2, report::count($p, $director, $year, 'assigned'));
        $this->assertCount(2, $this->rows($p, $director, $year, 'pending'));
        $first = $this->rows($p, $director, $year, 'all', 0, 1);
        $second = $this->rows($p, $director, $year, 'all', 1, 1);
        $this->assertNotEquals(key($first), key($second));
        foreach ($this->rows($p, $director, $year) as $row) {
            $this->assertCount(count(report::headings()), report::values($row, $p->timezone));
        }
    }

    public function test_director_without_cohort_never_falls_back_to_entire_course(): void {
        global $DB;
        [$p, $staff, $director] = $this->fixture();
        service::sync_roster($p, time());
        $DB->delete_records('cohort_members', ['userid' => $director->id]);
        $year = cycle::for_time(time(), $p->timezone)->year;
        $this->assertEquals(0, report::count($p, $director, $year, 'all'));
        $this->assertCount(0, $this->rows($p, $director, $year));
        $this->assertCount(0, report::cohorts($p, $director));
    }

    public function test_director_cannot_see_other_cohort_assignments_in_same_course(): void {
        [$p, $staff, $director] = $this->fixture();
        $g = $this->getDataGenerator();
        $othercohort = $g->create_cohort();
        $otherstaff = $g->create_user(['profile_field_employeestatus' => 'Staff']);
        $otherdirector = $g->create_user(['profile_field_employeestatus' => 'Director']);
        foreach ([$otherstaff, $otherdirector] as $user) {
            $g->enrol_user($user->id, $p->courseid, 'student');
            cohort_add_member($othercohort->id, $user->id);
        }
        service::sync_roster($p, time());
        $year = cycle::for_time(time(), $p->timezone)->year;
        $rows = $this->rows($p, $director, $year);
        $this->assertArrayHasKey($staff->id, $rows);
        $this->assertArrayNotHasKey($otherstaff->id, $rows);
        $this->assertArrayNotHasKey($otherdirector->id, $rows);
        $this->assertEquals(2, report::count($p, $director, $year, 'assigned'));
        $rows = $this->rows($p, $otherdirector, $year);
        $this->assertArrayHasKey($otherstaff->id, $rows);
        $this->assertArrayNotHasKey($staff->id, $rows);
        $this->assertArrayNotHasKey($director->id, $rows);
        $this->assertEquals(2, report::count($p, $otherdirector, $year, 'assigned'));
    }

    public function test_unconfigured_activity_launch_keeps_state_and_creates_no_assignment(): void {
        global $DB;
        [$p, $staff] = $this->fixture();
        $g = $this->getDataGenerator();
        $othercourse = $g->create_course();
        $otheractivity = $g->create_module('h5pactivity', ['course' => $othercourse->id, 'enabletracking' => 1]);
        $g->enrol_user($staff->id, $othercourse->id, 'student');
        $stateid = $DB->insert_record('xapi_states', (object)['component' => 'mod_h5pactivity', 'userid' => $staff->id,
            'itemid' => \context_module::instance($otheractivity->cmid)->id, 'stateid' => 'state',
            'statedata' => '{"progress":90}', 'timecreated' => time()]);
        $this->setUser($staff);
        $cm = get_coursemodule_from_id('h5pactivity', $otheractivity->cmid);
        \mod_h5pactivity\local\manager::create_from_coursemodule($cm)->set_module_viewed($othercourse);
        $this->assertTrue($DB->record_exists('xapi_states', ['id' => $stateid]));
        $this->assertEquals(0, $DB->count_records('local_annualtraining_record'));
    }

    public function test_service_domain_excluded_from_history_totals_csv_and_reminders(): void {
        global $DB;
        [$p, $staff, $director, , $cohort] = $this->fixture();
        $now = time();
        $record = service::sync_user($p, $staff, $now);
        $staff->email = 'service@SensCyScore.COM';
        $DB->set_field('user', 'email', $staff->email, ['id' => $staff->id]);
        $this->assertTrue(access::excluded($staff));
        $this->assertNull(service::sync_user($p, $staff, $now));
        $sink = $this->redirectMessages();
        $this->assertFalse(reminders::send($p, $record->id, $now));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $year = cycle::for_time($now, $p->timezone)->year;
        $this->assertCount(1, $this->rows($p, $director, $year));
        $this->assertEquals(0, report::count($p, $director, $year, 'assigned'));
        $DB->set_field('local_annualtraining_record', 'cycleyear', $year - 1, ['id' => $record->id]);
        $this->assertCount(0, $this->rows($p, $director, $year - 1));
        $this->assertCount(0, $this->rows($p, get_admin(), $year - 1));
        $this->assertFalse(access::excluded((object)['email' => 'person@senscyscore.com.example.org']));
        $this->assertFalse(access::excluded((object)['email' => 'person@sub.senscyscore.com']));
    }

    public function test_history_is_preserved_but_director_scope_tracks_current_cohort_membership(): void {
        global $DB;
        [$p, $staff, $director, , $cohort] = $this->fixture();
        $year = cycle::for_time(time(), $p->timezone)->year;
        service::sync_user($p, $staff, cycle::for_year($year - 1, $p->timezone)->start);
        $this->assertCount(1, $this->rows($p, $director, $year - 1));
        $DB->delete_records('cohort_members', ['userid' => $staff->id]);
        $this->assertCount(0, $this->rows($p, $director, $year - 1));
        $this->assertCount(1, $this->rows($p, get_admin(), $year - 1));
        $this->assertEquals(1, $DB->count_records('local_annualtraining_record'));
    }

    public function test_unassigned_unenrolled_cohort_members_are_not_course_report_rows(): void {
        [$p, , , , $cohort] = $this->fixture();
        $g = $this->getDataGenerator();
        $user = $g->create_user();
        cohort_add_member($cohort->id, $user->id);
        $year = cycle::for_time(time(), $p->timezone)->year;
        $rows = $this->rows($p, get_admin(), $year);
        $this->assertCount(2, $rows);
        $this->assertArrayNotHasKey($user->id, $rows);
    }

    public function test_unenrolment_removes_director_rows_but_keeps_manager_history(): void {
        global $DB;
        [$p, $staff, $director] = $this->fixture();
        $year = cycle::for_time(time(), $p->timezone)->year;
        service::sync_user($p, $staff, cycle::for_year($year - 1, $p->timezone)->start);
        $manual = $DB->get_record('enrol', ['courseid' => $p->courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($manual, $staff->id);
        $this->assertCount(0, $this->rows($p, $director, $year - 1));
        $this->assertArrayNotHasKey($staff->id, $this->rows($p, $director, $year));
        $this->assertCount(1, $this->rows($p, get_admin(), $year - 1));
        $this->assertEquals(1, $DB->count_records('local_annualtraining_record'));
    }

    public function test_exception_has_explicit_report_status_and_original_date(): void {
        [$p, $staff, $director, $activity] = $this->fixture();
        $period = cycle::for_time(time(), $p->timezone);
        $when = $period->start - 86400;
        $this->attempt($activity, $staff, $when);
        service::sync_user($p, $staff, time());
        $rows = $this->rows($p, $director, $period->year, 'complete');
        $this->assertCount(1, $rows);
        $values = report::values(reset($rows), $p->timezone);
        $this->assertContains(get_string('completegrace', 'local_annualtraining'), $values);
        $this->assertContains(userdate($when, '%Y-%m-%d %H:%M:%S', $p->timezone), $values);
        $this->assertEquals(1, report::count($p, $director, $period->year, 'complete'));
        $this->assertEquals(0, report::count($p, $director, $period->year, 'pending'));
    }
}
