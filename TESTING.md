# Testing and staging acceptance

Target: Moodle 4.5, native `mod_h5pactivity`, PHP 8.1 or newer as supported by the installed Moodle patch release. See `VALIDATION.md` for the checks actually executed for this build.

## Automated tests

In a Moodle development installation with PHPUnit configured:

```sh
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite local_annualtraining_testsuite
```

The test suite covers annual timezone boundaries, the inclusive 60-day exception cutoff, leap years/DST, exception evidence and reminder suppression, weekly intervals, failed-send retry delays, new-attempt requirements, optional success enforcement, CSV formula protection, report authorization, cohort isolation, course enrolment and deduplication, paused rosters, service-account exclusion, profile lock/signup protection, history preservation, native H5P events and clearing only the correct learner's resume state once each year.

## Staging acceptance with the actual H5P package

1. Create two courses and two company cohorts representing two clients. In the first course enrol one Staff and one Director, plus an account without Employee Status. Add them to the first company cohort, along with an unenrolled user and a service account whose email ends in `@senscyscore.com`. Enrol a different Director only in the second course and add them to the second cohort. Configure the first course's H5P video. Keep reminders off initially.
2. Open the report as the first Director. All their enrolled cohort members except the service account appear; non-enrolled members are absent. Enrolled people not required to train have explicit statuses. Verify the other-course Director, ordinary Staff and the user without status cannot access either the HTML report or CSV URL. Enrol the second Director in the first course too: they must still only see enrolled members of their own cohort, not the first company's users. Remove their cohort membership: their report must be empty with an explanation. Confirm HTML and CSV match, including totals and filters.
3. In a separate browser session, open the native activity as Staff, including directly from the course page. Finish the real video and required interactions/submission. Confirm the annual status changes to Complete and the report shows the completion timestamp. Download the CSV to verify the attempt ID. Merely opening the video and answering an incomplete child interaction must not mark it complete.
4. Enable pass enforcement in a fresh test programme if you intend to use it. Confirm a completed-but-failed attempt does not count and a whole-activity completed-and-successful attempt does. Rules cannot be changed after assignments exist.
5. Enable reminders with a test SMTP sink. Run the scheduled task twice. An incomplete, active Staff account receives one notification, and completed staff/directors receive none. After seven days the next reminder becomes due. A suspended or unenrolled user receives none. Confirm receipt through your real SMTP configuration separately before production activation.
6. Test rollover on an isolated test instance with its clock controlled across October 1 in the configured timezone. Do not change a production server's clock. For a user with no qualifying completion in the previous 60 calendar days, the new annual record is pending and the first video launch clears old saved progress. A qualifying completion exactly at the 60-day cutoff or later, before October 1, must instead satisfy the entire new cycle, keep the original date/attempt ID, retain resume state and suppress all reminders. One second before the cutoff must not qualify. The same original completion must not satisfy the following October. Incomplete attempts, a different activity and failed attempts when passing is required must not qualify.
7. Check that the standard Moodle activity/course completion tick can remain complete from prior years while **My annual training** correctly shows the new requirement. Make the annual status page the staff-facing link so these two concepts are clear.
8. Unlock Employee Status temporarily on staging. Directors must lose report access and new training processing must stop. Relock it and verify recovery. Only trusted administrators may edit these values.
9. Exercise Moodle privacy export and deletion for a test learner. Only the approved learner/context should be affected. Historical non-completers should remain after ordinary unenrolment. Deleting the course or uninstalling this plugin intentionally removes its annual records.
10. Review the course navigation in your installed theme. If it hides custom course nodes, use the direct links in `README.md` in your course introduction. Confirm the selected H5P activity is accessible throughout the training period.
11. Pause tracking before any assignments exist. Directors must still see all enrolled members of their current cohorts. Opening the report/CSV must not create assignments, enrol people or send reminders. Enable tracking, keeping reminders off: enrolled Staff become assigned, Directors remain not required, unenrolled members stay absent and service accounts remain excluded. Suspend an account and check its course-access label.
12. Upgrade a copy of 0.1.0 in place. Confirm settings and historical assignments remain intact. Removing someone from a Director's current cohort or unenrolling them from the course must remove them from that Director's HTML and CSV views while preserving their saved historical record for Moodle managers/admins.

13. Check that the long introductory paragraph, H5P attempt ID column and Reminders queued column are absent from the on-screen report. With more than 50 matching users on staging, verify that each page contains at most 50 users and Next/Previous links preserve the selected training year and status. The CSV must include every matching user, the attempt ID and reminder count.

14. As an administrator or other user authorized to override activity completion, mark the configured H5P activity complete for Staff in Moodle's Activity completion report. The annual report must immediately show Complete (manual override), the original approval date, and no H5P attempt ID. CSV must identify the approving user and completion source. Verify reminders stop, an existing pre-upgrade override is imported, and ordinary learner self-completion does not count. Change the manual override to incomplete and verify the current annual manual credit is withdrawn. Reapprove and verify the new date is recorded. Test the inclusive 60-day boundary and the following two October cycles; the same dated approval must not satisfy the second renewal. Other activities and courses must remain unaffected.

Do not infer successful full-video viewing solely from a generic H5P completion flag. Validate the actual content's required interactions, skipping rules, end-of-video submission and saved-state behaviour against your client's training acceptance criteria.
