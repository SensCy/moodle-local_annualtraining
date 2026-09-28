<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Annual training';
$string['annualtraining:manage'] = 'Configure annual training and view all course training records';
$string['configure'] = 'Annual training setup';
$string['report'] = 'Annual training report';
$string['mytraining'] = 'My annual training';
$string['activity'] = 'H5P video activity';
$string['statusfield'] = 'Employee Status profile field';
$string['statusfield_help'] = 'Choose the text or dropdown Employee Status profile field. Every active enrolled participant must complete training, including Directors and users without a status. The saved Director value grants cohort report access. Set Is this field locked? to Yes and Display on signup page? to No so users cannot give themselves director access. Matching is exact and case-sensitive after trimming spaces; a field default alone does not grant report access.';
$string['staffvalue'] = 'Staff value';
$string['directorvalue'] = 'Director value';
$string['timezone'] = 'Annual cycle timezone';
$string['requirepass'] = 'Also require H5P success (passed)';
$string['requirepass_help'] = 'Automatic H5P completion requires the whole activity to report completion. Enable this only if your package also reports success=true after meeting your pass criteria. Merely opening the activity or obtaining a score is insufficient. Authorized manual completion overrides are accepted separately from this H5P passing rule.';
$string['enabled'] = 'Enable annual tracking';
$string['reminders'] = 'Enable weekly reminders';
$string['remindernote'] = 'The first reminder is due on the next hourly scheduled run. Incomplete participants, including Directors, receive another reminder every seven days. Moodle cron and working email delivery are required. Reminders stop after this year\'s qualifying completion.';
$string['frozennote'] = 'The activity, report-access configuration, timezone and completion rule cannot change once annual records exist. This protects the meaning of historical evidence. You can pause tracking or reminders. Use a new course for a different programme.';
$string['setupintro'] = 'Annual training runs from October 1 through September 30. A qualifying completion of this activity within the 60 calendar days before October 1 also satisfies the new year. Select a native H5P activity with attempt tracking enabled. Directors see members of their current cohorts; put each Director in the appropriate client cohort. Moodle\'s standard completion ticks and historical H5P attempts are retained. Test with a staff account before enabling reminders.';
$string['indexintro'] = 'Open the client course and select Annual training setup from its course navigation (under More in some themes). Enrol the client\'s Staff and Directors in that course. Configured courses are listed below. Use separate courses for additional clients.';
$string['lockedfieldsrequired'] = 'Select a locked text or dropdown Employee Status profile field that is not displayed on signup, and a non-empty Director value for report access.';
$string['trackingrequired'] = 'Select a native H5P activity in this course with Enable attempt tracking set to Yes.';
$string['invalidtimezone'] = 'Choose a valid timezone.';
$string['invalidconfiguration'] = 'Annual training needs attention: check that the selected H5P activity still exists with attempt tracking enabled, and that the Employee Status field exists, is locked and is not displayed on signup.';
$string['reportdenied'] = 'This report is available only to enrolled Directors and authorized Moodle administrators/managers.';
$string['trainingunavailable'] = 'Annual training is unavailable or you are not an eligible active participant in this course.';
$string['locktimeout'] = 'Annual training is being updated. Please try again shortly.';
$string['taskfailed'] = 'Some annual training records could not be processed. See the scheduled task log.';
$string['taskname'] = 'Update annual training and send due reminders';
$string['messageprovider:reminder'] = 'Mandatory annual training reminders';
$string['remindersubject'] = 'Annual training reminder: {$a->course} ({$a->cycle})';
$string['reminderbody'] = 'Hello {$a->name},

Your mandatory annual training for {$a->course}, cycle {$a->cycle}, is not yet complete.

Please watch the interactive video and finish its required interactions:
{$a->url}

You will receive a reminder every week until you complete this cycle\'s training. A new cycle begins each October 1.';
$string['learnerintro'] = 'Please complete the interactive video for this October-to-September training year. The first launch of a new year starts the video afresh. Finish the required interactions and submit the result. Return here to check your annual completion.';
$string['completedon'] = 'Your training for this year is complete. Completion recorded: {$a}.';
$string['completedrecently'] = 'Your training for this year is satisfied by your completion on {$a}, within the 60 days before October 1. You do not need to repeat it this training year.';
$string['watchvideo'] = 'Open training video';
$string['cohortscope'] = 'Enrolled members of these cohorts: {$a}.';
$string['nocohort'] = 'Your account is not a member of a cohort. Ask an administrator to add you to your company cohort. No other users are shown until that membership is set.';
$string['paused'] = 'Tracking is paused. The roster is still visible, but no new assignments, completion processing or reminders run. An administrator can enable annual tracking in Annual training setup.';
$string['person'] = 'User';
$string['firstname'] = 'First Name';
$string['lastname'] = 'Last Name';
$string['employeestatus'] = 'Employee Status';
$string['statusnotset'] = 'Not set';
$string['enrolment'] = 'Course access';
$string['enrolled'] = 'Active';
$string['inactiveenrolment'] = 'Inactive enrolment';
$string['suspended'] = 'Account suspended';
$string['email'] = 'Email';
$string['cycle'] = 'Training year';
$string['status'] = 'Status';
$string['assigned'] = 'Assigned on';
$string['completed'] = 'Completed on';
$string['attempt'] = 'H5P attempt ID';
$string['lastreminded'] = 'Last reminder queued';
$string['remindercount'] = 'Reminders queued';
$string['complete'] = 'Complete';
$string['completegrace'] = 'Complete (60-day exception)';
$string['completemanual'] = 'Complete (manual override)';
$string['completemanualgrace'] = 'Complete (manual override, 60-day exception)';
$string['completionsource'] = 'Completion source';
$string['completedby'] = 'Approved by';
$string['sourcemanual'] = 'Manual completion override';
$string['sourceh5p'] = 'H5P attempt';
$string['approverremoved'] = 'Approval identity removed';
$string['manualapprovals'] = 'Manual approvals';
$string['completedmanualon'] = 'Your training for this year was marked complete by an authorized user on {$a}.';
$string['completedmanualrecently'] = 'Your training was marked complete by an authorized user on {$a}, within the 60 days before October 1. You do not need to repeat it this training year.';
$string['pending'] = 'Not completed';
$string['unassigned'] = 'Not assigned';
$string['notenrolled'] = 'Not actively enrolled';
$string['inactive'] = 'Account suspended';
$string['deleteduser'] = 'Deleted user #{$a}';
$string['summary'] = '{$a->total} users shown. {$a->complete} completed / {$a->assigned} assigned ({$a->percent}%). {$a->pending} assigned users have not completed.';
$string['exportcsv'] = 'Download CSV';
$string['privacy:metadata:record'] = 'Annual training assignments, completion evidence and reminder counters.';
$string['privacy:metadata:userid'] = 'The participant to whom this record belongs.';
$string['privacy:metadata:programid'] = 'The training programme and course.';
$string['privacy:metadata:cycleyear'] = 'The calendar year in which this annual cycle starts.';
$string['privacy:metadata:cyclestart'] = 'Start of the annual period.';
$string['privacy:metadata:cycleend'] = 'Exclusive end of the annual period.';
$string['privacy:metadata:timeassigned'] = 'When the person was assigned this annual requirement.';
$string['privacy:metadata:startedat'] = 'When the person first opened the annual video and its resume state was cleared.';
$string['privacy:metadata:completiontime'] = 'When Moodle received the qualifying H5P completion or recorded an authorized manual completion override.';
$string['privacy:metadata:completionsource'] = 'Whether the annual completion came from an H5P attempt or an authorized manual override.';
$string['privacy:metadata:completedby'] = 'The Moodle user who manually approved completion; zero for H5P completions or an erased identity.';
$string['privacy:metadata:attemptid'] = 'Identifier of the qualifying H5P attempt.';
$string['privacy:metadata:rawscore'] = 'Score reported by the qualifying attempt.';
$string['privacy:metadata:maxscore'] = 'Maximum score reported by the qualifying attempt.';
$string['privacy:metadata:lastreminded'] = 'When the last reminder was accepted by Moodle messaging.';
$string['privacy:metadata:lastattempted'] = 'When the plugin last attempted to send a reminder.';
$string['privacy:metadata:remindercount'] = 'Number of reminders accepted by Moodle for the annual period.';
$string['privacy:metadata:core_message'] = 'Sends training reminders through Moodle messaging.';
$string['privacy:metadata:core_xapi'] = 'Clears the learner\'s H5P resume state on the first video launch of each annual cycle.';
