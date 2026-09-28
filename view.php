<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');

use local_annualtraining\local\access;
use local_annualtraining\local\cycle;
use local_annualtraining\local\service;

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$program = service::program($courseid);
if (!$program || !$program->enabled || !access::is_participant($program, $USER)) {
    throw new moodle_exception('trainingunavailable', 'local_annualtraining');
}
$cm = service::activity($program);
if (!$cm) {
    throw new moodle_exception('trainingunavailable', 'local_annualtraining');
}
require_login($course, false, $cm);
require_capability('mod/h5pactivity:submit', context_module::instance($cm->id));
$PAGE->set_url('/local/annualtraining/view.php', ['courseid' => $courseid]);
$PAGE->set_context(context_course::instance($courseid));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('mytraining', 'local_annualtraining'));
$PAGE->set_heading(format_string($course->fullname));
$record = service::sync_user($program, $USER, time());
$period = cycle::for_time(time(), $program->timezone);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mytraining', 'local_annualtraining') . ' ' . s($period->label));
if ($record->completiontime) {
    $messagekey = $record->completiontime < $record->cyclestart ? 'completedrecently' : 'completedon';
    if ($record->completionsource === 'manual') {
        $messagekey = $record->completiontime < $record->cyclestart ? 'completedmanualrecently' : 'completedmanualon';
    }
    echo $OUTPUT->notification(get_string($messagekey, 'local_annualtraining',
        userdate($record->completiontime, '', $program->timezone)), 'success');
} else {
    echo $OUTPUT->notification(get_string('learnerintro', 'local_annualtraining'), 'info');
}
echo $OUTPUT->single_button(new moodle_url('/mod/h5pactivity/view.php', ['id' => $cm->id]),
    get_string('watchvideo', 'local_annualtraining'), 'get');
echo $OUTPUT->footer();
