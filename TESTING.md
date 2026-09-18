# Testing and staging acceptance

Target: Moodle 4.5, native `mod_h5pactivity`, PHP 8.1 or newer as supported by the installed Moodle patch release. See `VALIDATION.md` for the checks actually executed for this build.

## Automated tests

In a Moodle development installation with PHPUnit configured:

```sh
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite local_annualtraining_testsuite
```

The test suite covers annual timezone boundaries, leap years, weekly intervals, failed-send retry delays, new-attempt requirements, optional success enforcement, CSV formula protection, report authorization, profile lock/signup protection, roster creation for people who never view the activity, history preservation, reminder deduplication, stopping after completion/suspension, native H5P events and clearing only the correct learner's resume state once each year.

## Staging acceptance with the actual H5P package

1. Create two courses representing two clients. In the first course enrol one Staff and one Director, plus an account without Employee Status. Enrol a different Director only in the second course. Configure the first course's H5P video. Keep reminders off initially.
2. Open the report as the enrolled Director. Only assigned Staff appear. Verify the other-course Director, ordinary Staff and the user without status cannot access either the HTML report or its CSV URL.
3. In a separate browser session, open the native activity as Staff, including directly from the course page. Finish the real video and required interactions/submission. Confirm the annual status changes to Complete and the report shows an attempt ID and timestamp. Merely opening the video and answering an incomplete child interaction must not mark it complete.
4. Enable pass enforcement in a fresh test programme if you intend to use it. Confirm a completed-but-failed attempt does not count and a whole-activity completed-and-successful attempt does. Rules cannot be changed after assignments exist.
5. Enable reminders with a test SMTP sink. Run the scheduled task twice. An incomplete, active Staff account receives one notification, and completed staff/directors receive none. After seven days the next reminder becomes due. A suspended or unenrolled user receives none. Confirm receipt through your real SMTP configuration separately before production activation.
6. Test rollover on an isolated test instance with its clock controlled across October 1 in the configured timezone. Do not change a production server's clock. Check both the instant before and after midnight: old evidence remains, a new annual record is pending, and this year's first video launch clears old saved progress. A new whole-video completion should satisfy only the new period.
7. Check that the standard Moodle activity/course completion tick can remain complete from prior years while **My annual training** correctly shows the new requirement. Make the annual status page the staff-facing link so these two concepts are clear.
8. Unlock Employee Status temporarily on staging. Directors must lose report access and new training processing must stop. Relock it and verify recovery. Only trusted administrators may edit these values.
9. Exercise Moodle privacy export and deletion for a test learner. Only the approved learner/context should be affected. Historical non-completers should remain after ordinary unenrolment. Deleting the course or uninstalling this plugin intentionally removes its annual records.
10. Review the course navigation in your installed theme. If it hides custom course nodes, use the direct links in `README.md` in your course introduction. Confirm the selected H5P activity is accessible throughout the training period.

Do not infer successful full-video viewing solely from a generic H5P completion flag. Validate the actual content's required interactions, skipping rules, end-of-video submission and saved-state behaviour against your client's training acceptance criteria.
