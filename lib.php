<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

/** Add only the links the current person can actually use. */
function local_annualtraining_extend_navigation_course($navigation, $course, $context) {
    global $USER;
    if (!isloggedin() || isguestuser()) {
        return;
    }
    $program = \local_annualtraining\local\service::program((int)$course->id);
    if (has_capability('local/annualtraining:manage', $context)) {
        $navigation->add(get_string('configure', 'local_annualtraining'),
            new moodle_url('/local/annualtraining/manage.php', ['courseid' => $course->id]), navigation_node::TYPE_SETTING);
    }
    if (!$program) {
        return;
    }
    if (\local_annualtraining\local\access::can_report($program, $USER)) {
        $navigation->add(get_string('report', 'local_annualtraining'),
            new moodle_url('/local/annualtraining/report.php', ['courseid' => $course->id]), navigation_node::TYPE_CUSTOM);
    }
    if ($program->enabled && \local_annualtraining\local\access::is_participant($program, $USER)) {
        $navigation->add(get_string('mytraining', 'local_annualtraining'),
            new moodle_url('/local/annualtraining/view.php', ['courseid' => $course->id]), navigation_node::TYPE_CUSTOM);
    }
}
