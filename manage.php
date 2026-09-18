<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');

use local_annualtraining\local\service;

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('local/annualtraining:manage', $context);
$PAGE->set_url('/local/annualtraining/manage.php', ['courseid' => $courseid]);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('configure', 'local_annualtraining'));
$PAGE->set_heading(format_string($course->fullname));
$program = service::program($courseid);
$form = new \local_annualtraining\form\program_form(null, ['course' => $course, 'program' => $program]);
if ($program) {
    $form->set_data($program);
}
if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/view.php', ['id' => $courseid]));
}
if ($data = $form->get_data()) {
    $record = new stdClass();
    foreach (['cmid', 'statusfieldid', 'staffvalue', 'directorvalue', 'timezone', 'requirepass',
            'enabled', 'reminders'] as $field) {
        $record->$field = is_string($data->$field) ? trim($data->$field) : $data->$field;
    }
    $record->courseid = $courseid;
    $record->timemodified = time();
    if ($program) {
        $record->id = $program->id;
        $DB->update_record('local_annualtraining_program', $record);
    } else {
        $record->timecreated = time();
        $DB->insert_record('local_annualtraining_program', $record);
    }
    redirect(new moodle_url('/local/annualtraining/report.php', ['courseid' => $courseid]), get_string('changessaved'));
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('configure', 'local_annualtraining'));
echo $OUTPUT->notification(get_string('setupintro', 'local_annualtraining'), 'info');
$form->display();
echo $OUTPUT->footer();
