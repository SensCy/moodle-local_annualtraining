# Annual training for Moodle 4.5

`local_annualtraining` adds October-to-September training records, weekly reminders and director reports to a native Moodle H5P activity. Release 0.1.0 is intended for staging validation before production installation.

## Behaviour

- One programme and one native `mod_h5pactivity` activity per course. Use a dedicated course for each client.
- Active enrolled users whose saved Employee Status value is **Staff** are assigned annually, including those who have never opened the video. Directors are report viewers and are not assigned training by this release.
- The annual period starts **October 1 at midnight in the configured timezone**, ending at the following October 1. The status page and report select the new period automatically. Cron creates its full roster and sends reminders on its next hourly run.
- A person's first H5P launch in each period clears their saved H5P resume state. Their previous H5P attempts, grades and completion evidence are retained. The new annual record requires a completed submission received after this launch and within the period. Existing pre-installation attempts are not imported.
- Completion requires the whole H5P attempt to report `completion=1`. Optionally also require `success=1`. A page view, a child-question answer or a Moodle completion tick alone does not qualify.
- The first reminder is due on the next scheduled run after assignment. Another is due seven elapsed days after the previous accepted notification. Completed users, suspended/deleted accounts, inactive enrolments, Directors and inaccessible activities are excluded.
- Staff can see their own current-year status. The report and CSV require either an actively enrolled Director or the trusted Moodle `local/annualtraining:manage` capability. The profile field must be locked; unlocking/deleting it fails closed for staff/directors and stops new tracking/reminders.
- Reports include completed and incomplete annual assignments, completion timestamps, attempt IDs and reminder counters. Historical incomplete assignments remain even if a person leaves the course. User names/email are their current Moodle identity, not a separate historical identity snapshot.

### Annual completion versus Moodle completion

**The plugin's annual record is the source of truth for reminders and these reports.** It does not reset Moodle's standard activity-completion tick, course-completion record or gradebook. Those lifetime records may still show complete from a previous year. Link staff to **My annual training** for their current annual requirement. This avoids deleting the previous year's evidence or affecting other course activities.

## Install and configure

1. Back up the site/database and install on staging first. Upload `local_annualtraining-0.1.0.zip` under **Site administration → Plugins → Install plugins**, or place the `annualtraining` directory in `<moodle>/local/annualtraining` and visit Notifications.
2. In **Site administration → Users → Accounts → User profile fields**, find **Employee Status**. It must be a text or dropdown field. Set **Is this field locked? = Yes** and **Display on signup page? = No**. Populate explicit saved values `Staff` or `Director` on the relevant users (matching is case-sensitive). The default value alone does not grant access. Administrators or trusted import processes manage this field. Review any existing Director values if learners could previously edit this field.
3. Enrol the client's staff and directors in their dedicated course. Directors can retain the ordinary Student role; this plugin grants report access through Employee Status. Do not give staff the Moodle Manager role or the `local/annualtraining:manage` capability. That is an intentional administrative bypass.
4. Add your **native H5P activity** to the course and enable **attempt tracking**. Embedded H5P in a Page/Label and the third-party `mod_hvp` activity are not supported. Make sure your Interactive Video emits a whole-activity completion result. Test required interactions, submission/end screen and seeking behaviour with a real staff account. Optional pass enforcement requires the package to report H5P success; it does not read a separate gradebook pass threshold.
5. From the course navigation (often **More**), open **Annual training setup**. Select the H5P activity and Employee Status field. Defaults are `Staff` and `Director`. Confirm the annual timezone, initially enable tracking and leave reminders off while testing.
6. Use a Staff test account to open the video, complete it and check **My annual training**. Use a Director test account to check **Annual training report** and CSV. Verify a Staff account is denied the report URL, including `download=1`.
7. Enable reminders after validating SMTP and the cron schedule. Under **Site administration → Server → Tasks → Scheduled tasks**, find **Update annual training and send due reminders**. It runs hourly at a randomized minute. The email processor is configured as forced by default; review site notification settings if changed by administrators.

Direct links (replace `123` with the course ID):

- Staff: `/local/annualtraining/view.php?courseid=123`
- Directors: `/local/annualtraining/report.php?courseid=123`
- Configuration: `/local/annualtraining/manage.php?courseid=123`
- Site overview: `/local/annualtraining/index.php`

## Historical evidence and operations

No October deletion job is used. Each new period creates new assignment records, and completed records retain their first qualifying attempt reference, timestamp and score. Evidence rules are frozen after the first assignment so that changing configuration cannot reinterpret historical results. Tracking and reminder switches remain editable.

Start using the plugin before the period you need to report. It does not reconstruct historical enrolments or historical non-completers, and cannot know about enrolments that begin and end entirely between roster runs. If cron is offline during an entire period, that period's missing roster cannot be inferred afterward. Previously recorded evidence is retained; missed completion events for known assignments can be reconciled from existing H5P attempts.

Reminders use Moodle Messaging. Counters mean **accepted by Moodle**, not proof of SMTP delivery or email receipt. A failed send retries no sooner than an hour later. Locks prevent overlapping normal task runs from sending the same due reminder. As with ordinary notification systems, an abrupt crash after message acceptance but before saving the counter can cause a duplicate on retry. There is also a small race if a user finishes while a reminder is already being sent.

Pausing tracking preserves records and stops new processing. No email is sent by opening the report or changing settings; sends run in cron only. Changing the activity's actual H5P package in place changes the content without changing this plugin's evidence rules: use a new course for a materially different programme, and retain backups of each content version for your audit needs.

Data is retained until an authorized Moodle privacy deletion, course deletion or plugin uninstall. Deleting a course deletes its programme and annual records; retain/archive the original course when you need its history. Moodle's Privacy API can export/delete annual records. Take database backups; a CSV report alone is not a complete Moodle backup. This local plugin's configuration/evidence is not included in ordinary course backup/restore; restoring a course requires fresh configuration and does not duplicate the original programme's history. Uninstalling the plugin deletes its tables.

## Testing

See [TESTING.md](TESTING.md) for automated checks and staging acceptance steps. This plugin records the results Moodle receives from H5P; your package's content, completion rules and client acceptance criteria determine what those results establish.

## API references

- [Moodle 4.5 native H5P xAPI handler](https://github.com/moodle/moodle/blob/MOODLE_405_STABLE/mod/h5pactivity/classes/xapi/handler.php)
- [Moodle scheduled tasks](https://moodledev.io/docs/4.5/apis/subsystems/task/scheduled)
- [Moodle Privacy API](https://moodledev.io/docs/4.5/apis/subsystems/privacy)

License: GNU GPL version 3 or later.
