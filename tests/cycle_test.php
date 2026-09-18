<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining;
defined('MOODLE_INTERNAL') || die();

use local_annualtraining\local\cycle;
use local_annualtraining\local\report;

/** @covers \local_annualtraining\local\cycle */
final class cycle_test extends \basic_testcase {
    public function test_october_boundary_uses_configured_timezone(): void {
        $before = strtotime('2026-10-01 03:59:59 UTC');
        $this->assertSame(2025, cycle::for_time($before, 'America/New_York')->year);
        $current = cycle::for_time($before + 1, 'America/New_York');
        $this->assertSame(2026, $current->year);
        $this->assertSame($before + 1, $current->start);
        $this->assertSame(strtotime('2027-10-01 04:00:00 UTC'), $current->end);
        $this->assertSame(2026, cycle::for_time($before, 'UTC')->year);
    }

    public function test_leap_year_and_dst_use_calendar_boundaries(): void {
        $period = cycle::for_year(2023, 'Europe/London');
        $this->assertSame(strtotime('2023-09-30 23:00:00 UTC'), $period->start);
        $this->assertSame(strtotime('2024-09-30 23:00:00 UTC'), $period->end);
    }

    public function test_sixty_day_exception_uses_local_calendar_days(): void {
        $period = cycle::for_year(2026, 'America/New_York');
        $this->assertSame(strtotime('2026-08-02 04:00:00 UTC'), cycle::grace_start($period->start, 'America/New_York'));
        $period = cycle::for_year(2026, 'Pacific/Auckland');
        $this->assertSame(strtotime('2026-08-01 12:00:00 UTC'), cycle::grace_start($period->start, 'Pacific/Auckland'));
    }

    public function test_weekly_reminders_stop_on_completion_and_cycle_end(): void {
        $r = (object)['cyclestart' => 100, 'cycleend' => 2000000, 'lastreminded' => 100,
            'lastattempted' => 100, 'completiontime' => 0];
        $this->assertFalse(cycle::reminder_due($r, 604899));
        $this->assertTrue(cycle::reminder_due($r, 604900));
        $this->assertFalse(cycle::reminder_due($r, 2000000));
        $r->completiontime = 200;
        $this->assertFalse(cycle::reminder_due($r, 604900));
    }

    public function test_failed_delivery_retries_after_one_hour(): void {
        $r = (object)['cyclestart' => 100, 'cycleend' => 2000000, 'lastreminded' => 0,
            'lastattempted' => 100, 'completiontime' => 0];
        $this->assertFalse(cycle::reminder_due($r, 3699));
        $this->assertTrue(cycle::reminder_due($r, 3700));
    }

    public function test_only_new_complete_attempts_qualify(): void {
        $r = (object)['cyclestart' => 100, 'cycleend' => 1000, 'startedat' => 150];
        $a = (object)['timecreated' => 149, 'completion' => 1, 'success' => 1];
        $this->assertFalse(cycle::accepts($r, $a, false));
        $a->timecreated = 150;
        $this->assertTrue(cycle::accepts($r, $a, true));
        $a->success = 0;
        $this->assertFalse(cycle::accepts($r, $a, true));
        $this->assertTrue(cycle::accepts($r, $a, false));
        $a->completion = 0;
        $this->assertFalse(cycle::accepts($r, $a, false));
        $a->completion = 1;
        $a->timecreated = 1000;
        $this->assertFalse(cycle::accepts($r, $a, false));
        $r->startedat = 0;
        $a->timecreated = 200;
        $this->assertFalse(cycle::accepts($r, $a, false));
    }

    /** @covers \local_annualtraining\local\report::csv_cell */
    public function test_csv_neutralizes_formula_prefixes(): void {
        foreach (['=1+1', '+SUM(A1)', '-2+3', '@SUM(A1)', '  =1', "\t=1"] as $value) {
            $this->assertSame("'" . $value, report::csv_cell($value));
        }
        $this->assertSame('Ordinary name', report::csv_cell('Ordinary name'));
    }
}
