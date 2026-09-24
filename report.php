<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');

use local_annualtraining\local\access;
use local_annualtraining\local\cycle;
use local_annualtraining\local\service;
use local_annualtraining\local\report;

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$program = service::program($courseid);
if (!$program) {
    throw new moodle_exception('trainingunavailable', 'local_annualtraining');
}
access::require_report($program, $USER); // Always before queries, synchronisation or export.
$period = cycle::for_time(time(), $program->timezone);
$year = optional_param('year', $period->year, PARAM_INT);
$status = optional_param('status', 'all', PARAM_ALPHA);
$page = max(0, optional_param('page', 0, PARAM_INT));
$sort = optional_param('sort', 'lastname', PARAM_ALPHA);
$direction = optional_param('dir', 'ASC', PARAM_ALPHA);
report::validate_sort($sort, $direction);
$download = optional_param('download', false, PARAM_BOOL);
if ($year < 2000 || $year > $period->year || !array_key_exists($status, report::statuses())) {
    throw new invalid_parameter_exception('Invalid report filter');
}
service::sync_roster($program, time());
$params = ['courseid' => $courseid, 'year' => $year, 'status' => $status, 'sort' => $sort, 'dir' => $direction];
$PAGE->set_url('/local/annualtraining/report.php', $params);
$PAGE->set_context(context_course::instance($courseid));
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('report', 'local_annualtraining'));
$PAGE->set_heading(format_string($course->fullname));
if ($download) {
    \core\session\manager::write_close();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="annual-training-' . $courseid . '-' . $year . '.csv"');
    header('Cache-Control: private, no-store');
    $output = fopen('php://output', 'w');
    fputcsv($output, report::headings(true), ',', '"', '');
    $rows = report::rows($program, $USER, $year, $status, 0, 0, $sort, $direction);
    try {
        foreach ($rows as $row) {
            fputcsv($output, array_map([report::class, 'csv_cell'], report::values($row, $program->timezone, true)), ',', '"', '');
        }
    } finally {
        $rows->close();
        fclose($output);
    }
    exit;
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'local_annualtraining'));
$cohorts = access::can_manage($program) ? [] : report::cohorts($program, $USER);
if ($cohorts) {
    $names = array_map(function($cohort) { return format_string($cohort->name); }, $cohorts);
    echo html_writer::tag('p', get_string('cohortscope', 'local_annualtraining', implode(', ', $names)));
} else if (!access::can_manage($program)) {
    echo $OUTPUT->notification(get_string('nocohort', 'local_annualtraining'), 'warning');
}
if (!$program->enabled) {
    echo $OUTPUT->notification(get_string('paused', 'local_annualtraining'), 'warning');
}
if (!access::fields_valid($program) || !service::activity($program)) {
    echo $OUTPUT->notification(get_string('invalidconfiguration', 'local_annualtraining'), 'error');
}
$years = [$period->year => $period->label];
foreach ($DB->get_fieldset_sql('SELECT DISTINCT cycleyear FROM {local_annualtraining_record}
        WHERE programid = ? ORDER BY cycleyear DESC', [$program->id]) as $savedyear) {
    $years[$savedyear] = $savedyear . '/' . ($savedyear + 1);
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => (new moodle_url('/local/annualtraining/report.php'))->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sort', 'value' => $sort]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'dir', 'value' => $direction]);
echo html_writer::label(get_string('cycle', 'local_annualtraining'), 'id_year');
echo html_writer::select($years, 'year', $year, false, ['id' => 'id_year']);
echo html_writer::label(get_string('status', 'local_annualtraining'), 'id_status');
echo html_writer::select(report::statuses(), 'status', $status, false, ['id' => 'id_status']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
$total = report::count($program, $USER, $year, 'all');
$assigned = report::count($program, $USER, $year, 'assigned');
$complete = report::count($program, $USER, $year, 'complete');
$stats = (object)['total' => $total, 'assigned' => $assigned, 'complete' => $complete, 'pending' => $assigned - $complete,
    'percent' => $assigned ? round(100 * $complete / $assigned, 1) : 0];
echo html_writer::tag('p', get_string('summary', 'local_annualtraining', $stats), ['class' => 'mt-3']);
echo html_writer::link(new moodle_url('/local/annualtraining/report.php', $params + ['download' => 1]),
    get_string('exportcsv', 'local_annualtraining'), ['class' => 'btn btn-secondary mb-3']);
if (access::can_manage($program)) {
    echo ' ' . html_writer::link(new moodle_url('/local/annualtraining/manage.php', ['courseid' => $courseid]), get_string('settings'));
}
$table = new html_table();
$table->head = report::sortable_headings($PAGE->url, $sort, $direction);
$rows = report::rows($program, $USER, $year, $status, $page * report::PAGE_SIZE, report::PAGE_SIZE, $sort, $direction);
try {
    foreach ($rows as $row) {
        $table->data[] = array_map('s', report::values($row, $program->timezone));
    }
} finally {
    $rows->close();
}
echo html_writer::start_div('table-responsive');
echo html_writer::table($table);
echo html_writer::end_div();
echo $OUTPUT->paging_bar(report::count($program, $USER, $year, $status), $page, report::PAGE_SIZE, $PAGE->url);
echo $OUTPUT->footer();
