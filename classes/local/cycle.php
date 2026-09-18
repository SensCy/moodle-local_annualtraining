<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\local;
defined('MOODLE_INTERNAL') || die();

/** October-to-September calendar periods, in the configured course timezone. */
final class cycle {
    /** Return inclusive start and exclusive end (calendar arithmetic handles DST). */
    public static function for_time(int $time, string $timezone): \stdClass {
        $date = (new \DateTimeImmutable('@' . $time))->setTimezone(new \DateTimeZone($timezone));
        $year = (int)$date->format('Y') - ((int)$date->format('n') < 10 ? 1 : 0);
        return self::for_year($year, $timezone);
    }

    /** Construct one annual period. */
    public static function for_year(int $year, string $timezone): \stdClass {
        $start = new \DateTimeImmutable($year . '-10-01 00:00:00', new \DateTimeZone($timezone));
        return (object)[
            'year' => $year,
            'start' => $start->getTimestamp(),
            'end' => $start->modify('+1 year')->getTimestamp(),
            'label' => $year . '/' . ($year + 1),
        ];
    }

    /** The inclusive start of the 60 calendar days immediately before October 1. */
    public static function grace_start(int $cyclestart, string $timezone): int {
        return (new \DateTimeImmutable('@' . $cyclestart))->setTimezone(new \DateTimeZone($timezone))
            ->modify('-60 days')->getTimestamp();
    }

    /** Normal reminders recur seven elapsed days after the previous accepted message. */
    public static function reminder_due(\stdClass $record, int $now): bool {
        return !$record->completiontime && $now >= $record->cyclestart && $now < $record->cycleend &&
            (!$record->lastreminded || $record->lastreminded <= $now - 7 * 86400) &&
            (!$record->lastattempted || $record->lastattempted <= $now - 3600);
    }

    /** A completed submission must belong to this period and follow the annual launch. */
    public static function accepts(\stdClass $record, \stdClass $attempt, bool $requirepass): bool {
        return $record->startedat > 0 && (int)$attempt->completion === 1 &&
            (!$requirepass || (int)$attempt->success === 1) &&
            $attempt->timecreated >= max($record->startedat, $record->cyclestart) &&
            $attempt->timecreated < $record->cycleend;
    }
}
