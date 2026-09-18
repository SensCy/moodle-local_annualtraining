<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
admin_externalpage_setup('local_annualtraining');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'local_annualtraining'));
echo html_writer::tag('p', get_string('indexintro', 'local_annualtraining'));
$table = new html_table();
$table->head = [get_string('course'), get_string('enabled', 'local_annualtraining'), get_string('actions')];
foreach ($DB->get_records('local_annualtraining_program') as $program) {
    $course = $DB->get_record('course', ['id' => $program->courseid]);
    if (!$course) {
        continue;
    }
    $params = ['courseid' => $course->id];
    $table->data[] = [format_string($course->fullname), get_string($program->enabled ? 'yes' : 'no'),
        html_writer::link(new moodle_url('/local/annualtraining/manage.php', $params), get_string('settings')) . ' | ' .
        html_writer::link(new moodle_url('/local/annualtraining/report.php', $params), get_string('report', 'local_annualtraining'))];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
