<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_annualtraining\form;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');

use local_annualtraining\local\access;
use local_annualtraining\local\service;

/** Per-course setup; evidence rules are immutable once the first assignment exists. */
class program_form extends \moodleform {
    public function definition() {
        global $DB;
        $mform = $this->_form;
        $course = $this->_customdata['course'];
        $program = $this->_customdata['program'];
        $activities = [];
        foreach (get_fast_modinfo($course)->get_instances_of('h5pactivity') as $cm) {
            $activities[$cm->id] = format_string($cm->name);
        }
        $fields = [];
        foreach ($DB->get_records('user_info_field', null, 'name ASC') as $field) {
            if (in_array($field->datatype, ['text', 'menu'], true)) {
                $fields[$field->id] = $field->name . ' (' . $field->shortname . ')';
            }
        }
        $mform->addElement('hidden', 'courseid', $course->id);
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('select', 'cmid', get_string('activity', 'local_annualtraining'), $activities);
        $mform->addRule('cmid', null, 'required');
        $mform->addElement('select', 'statusfieldid', get_string('statusfield', 'local_annualtraining'), $fields);
        $mform->addHelpButton('statusfieldid', 'statusfield', 'local_annualtraining');
        // Retain the legacy database value without presenting it as an audience restriction.
        $mform->addElement('hidden', 'staffvalue', $program->staffvalue ?? 'Staff');
        $mform->setType('staffvalue', PARAM_TEXT);
        foreach (['directorvalue' => 'Director'] as $name => $default) {
            $mform->addElement('text', $name, get_string($name, 'local_annualtraining'), ['size' => 35]);
            $mform->setType($name, PARAM_TEXT);
            $mform->setDefault($name, $default);
            $mform->addRule($name, null, 'required');
            $mform->addRule($name, null, 'maxlength', 255);
        }
        $mform->addElement('select', 'timezone', get_string('timezone', 'local_annualtraining'), \core_date::get_list_of_timezones());
        $mform->setDefault('timezone', \core_date::get_server_timezone());
        $mform->addElement('advcheckbox', 'requirepass', get_string('requirepass', 'local_annualtraining'));
        $mform->addHelpButton('requirepass', 'requirepass', 'local_annualtraining');
        $mform->addElement('advcheckbox', 'enabled', get_string('enabled', 'local_annualtraining'));
        $mform->addElement('advcheckbox', 'reminders', get_string('reminders', 'local_annualtraining'));
        $mform->addElement('static', 'remindernote', '', get_string('remindernote', 'local_annualtraining'));
        if ($program && $DB->record_exists('local_annualtraining_record', ['programid' => $program->id])) {
            $mform->addElement('static', 'frozennote', '', get_string('frozennote', 'local_annualtraining'));
            $mform->hardFreeze(['cmid', 'statusfieldid', 'staffvalue', 'directorvalue', 'timezone', 'requirepass']);
        }
        $this->add_action_buttons();
    }

    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $program = (object)$data;
        $program->courseid = $this->_customdata['course']->id;
        $program->staffvalue = trim($program->staffvalue);
        $program->directorvalue = trim($program->directorvalue);
        if (!access::fields_valid($program)) {
            $errors['statusfieldid'] = get_string('lockedfieldsrequired', 'local_annualtraining');
        }
        if (!service::activity($program)) {
            $errors['cmid'] = get_string('trackingrequired', 'local_annualtraining');
        }
        try {
            new \DateTimeZone($program->timezone);
        } catch (\Exception $e) {
            $errors['timezone'] = get_string('invalidtimezone', 'local_annualtraining');
        }
        $existing = $this->_customdata['program'];
        if ($existing && $DB->record_exists('local_annualtraining_record', ['programid' => $existing->id])) {
            foreach (['cmid', 'statusfieldid', 'staffvalue', 'directorvalue', 'timezone', 'requirepass'] as $field) {
                if ((string)$program->$field !== (string)$existing->$field) {
                    $errors[$field] = get_string('frozennote', 'local_annualtraining');
                }
            }
        }
        return $errors;
    }
}
