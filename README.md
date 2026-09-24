# Annual training for Moodle 4.5

`local_annualtraining` adds October-to-September training records, weekly reminders and director reports to a native Moodle H5P activity. Release 0.3.1 is intended for staging validation before production installation.

## Behaviour

- One programme and one native `mod_h5pactivity` activity per course. Use a dedicated course for each client.
- Active enrolled users whose saved Employee Status value is **Staff** are assigned annually, including those who have never opened the video. Directors are report viewers and are not assigned training by this release. Email addresses ending in `@senscyscore.com` (case-insensitive) are excluded from assignments, reminders, report rows, totals and CSV exports, including historical reports. Existing records for those accounts are retained in the database.
- The annual period starts **October 1 at midnight in the configured timezone**, ending at the following October 1. The status page and report select the new period automatically. Cron creates its full roster and sends reminders on its next hourly run.
- A qualifying native H5P completion in the **60 calendar days immediately before October 1** satisfies the entire new annual cycle. The cutoff is inclusive; October 1 itself belongs to the new cycle. For October 1, 2026 in America/New_York, completions from August 2, 2026 at midnight through September 30 qualify. The report labels these **Complete (60-day exception)** and keeps the original completion date and attempt ID. These users receive no reminders for that cycle and their saved resume state is retained. The original attempt date prevents carrying that completion forward again the following year. This exception can recognize native attempts made before plugin installation, but only from the selected activity and satisfying the configured completion/pass rule.
- For other staff, the first H5P launch in each period clears their saved H5P resume state. Their previous H5P attempts, grades and completion evidence are retained. Their annual record requires a completed submission received after this launch and within the period. Attempts outside the 60-day exception are not imported without a qualifying annual launch.
- Automatic completion requires the whole H5P attempt to report `completion=1`. Optionally also require `success=1`. A page view, a child-question answer or an ordinary Moodle completion tick alone does not qualify. An authorized manual completion override is an alternative, as described below.
- The first reminder is due on the next scheduled run after assignment. Another is due seven elapsed days after the previous accepted notification. Completed users, suspended/deleted accounts, inactive enrolments, Directors and inaccessible activities are excluded.
- Staff can see their own current-year status. The report and CSV require either an actively enrolled Director or the trusted Moodle `local/annualtraining:manage` capability. Directors see only people sharing at least one of their current Moodle cohorts **and enrolled in the PCI course**. Multiple shared cohorts are combined without duplicate users. A Director with no cohort sees an explanation and no users, never the entire course. Cohort membership is the company access boundary within the course: do not put Directors in broad cross-company cohorts unless they should see those enrolled members. The profile field must be locked; unlocking/deleting it fails closed for staff/directors and stops new tracking/reminders.
- The **current-year** Director report shows all enrolled cohort members, including Directors, non-Staff users and suspended accounts. People who are not enrolled in the course are excluded. Course access and training status are shown separately. Merely appearing in this roster does not assign anyone. The roster stays visible while tracking is paused; unassigned staff show **Not assigned**. Only saved assignments count in the completion percentage. HTML, filters, totals, pagination and CSV use the same restrictions.
- Earlier years show saved annual assignments, not a reconstruction of today's entire cohort. Directors can see historical records only for people still sharing one of their current cohorts and still enrolled in the course. Managers/admins see the course enrolments and retain access to all saved assignments, including former cohort members and unenrolled staff. User identity, course access and cohort scope reflect current Moodle data; they are not historical snapshots.

### Annual completion versus Moodle completion

The on-screen report shows up to **50 users per page**, sorted by **last name A–Z** by default. Click any column heading to sort, and click it again to reverse the order. **First Name** and **Last Name** are separate sortable columns in the report and separate fields in the CSV. Names with the same last name are ordered by first name. Changing columns returns to page one. Sorting is retained through year/status filters, page navigation and CSV downloads. Status and course access sort by their displayed labels; blank dates stay at the end in either direction. The CSV includes all matching users and retains the H5P attempt ID and reminder count, which are omitted from the on-screen table. It also includes completion source and the approving user's name and Moodle ID for manual completions.

**The plugin's annual record is the source of truth for reminders and these reports.** It does not reset Moodle's standard activity-completion tick, course-completion record or gradebook. Those lifetime records may still show complete from a previous year. Link staff to **My annual training** for their current annual requirement. This avoids deleting the previous year's evidence or affecting other course activities.

### Manual completion overrides

In the configured course's **Activity completion** report, a user with Moodle's `moodle/course:overridecompletion` permission can mark the selected H5P activity complete for a Staff participant. The plugin records that approval for the participant, using Moodle's override date and approving user. The annual status becomes **Complete (manual override)**, and reminders stop. No H5P attempt or passing score is invented; an explicit authorized approval also works when H5P pass enforcement is enabled. Learner self-completion and ordinary automatic Moodle ticks do not qualify.

Existing complete overrides for the selected activity are picked up when the annual report opens, the participant's status is checked, or the scheduled task runs. Tracking must be enabled. The native override must be dated in that annual cycle or within its preceding 60-day window. A recent override satisfies the next October cycle once; its original date prevents indefinite renewal. Overrides on other activities/courses, excluded service accounts, and users outside the Staff audience do not create assignments.

Changing a manual override back to incomplete or failed withdraws manual credit from the open annual cycle. Closed-year records and already-recorded H5P completion evidence remain intact; a qualifying H5P attempt can independently satisfy the requirement. Reapproving records the new approval date. Moodle's standard event log contains the override/reversal actions; the plugin retains the completion evidence for each annual record. Merely deleting a Moodle completion row does not erase saved annual evidence.

To approve a new year when the Moodle tick is already complete from an older year outside the 60-day window, mark it incomplete and then complete again. Simply leaving an old tick checked does not create a new approval. Only a still-stored native override can be imported; overwritten or deleted historical overrides cannot be reconstructed. Paused tracking resumes from Moodle's latest saved state.

## Install and configure

1. Back up the site/database and install on staging first. Upload `local_annualtraining-0.3.1.zip` under **Site administration → Plugins → Install plugins**, or place the `annualtraining` directory in `<moodle>/local/annualtraining` and visit Notifications. Upgrade an existing installation in place; do not uninstall it. Upgrading from before 0.3.0 adds completion-source and approving-user fields while preserving existing settings, assignments, completion dates and H5P evidence. Upgrading from 0.3.0 has no schema changes.
2. In **Site administration → Users → Accounts → User profile fields**, find **Employee Status**. It must be a text or dropdown field. Set **Is this field locked? = Yes** and **Display on signup page? = No**. Populate explicit saved values `Staff` or `Director` on the relevant users (matching is case-sensitive). The default value alone does not grant access. Administrators or trusted import processes manage this field. Review any existing Director values if learners could previously edit this field.
3. Enrol the client's staff and directors in their dedicated course. Under **Site administration → Users → Accounts → Cohorts**, add both Directors and the client's users to the same company cohort. Directors can retain the ordinary Student role; this plugin grants report access through Employee Status and scopes rows through shared cohort membership. Do not give staff the Moodle Manager role or the `local/annualtraining:manage` capability. That is an intentional administrative bypass.
4. Add your **native H5P activity** to the course and enable **attempt tracking**. Embedded H5P in a Page/Label and the third-party `mod_hvp` activity are not supported. Make sure your Interactive Video emits a whole-activity completion result. Test required interactions, submission/end screen and seeking behaviour with a real staff account. Optional pass enforcement requires the package to report H5P success; it does not read a separate gradebook pass threshold.
5. From the course navigation (often **More**), open **Annual training setup**. Select the H5P activity and Employee Status field. Defaults are `Staff` and `Director`. Confirm the annual timezone, initially enable tracking and leave reminders off while testing.
6. Use a Staff test account to open the video, complete it and check **My annual training**. Use a Director test account to check **Annual training report** and CSV. Verify a Staff account is denied the report URL, including `download=1`.
7. Enable reminders after validating SMTP and the cron schedule. Under **Site administration → Server → Tasks → Scheduled tasks**, find **Update annual training and send due reminders**. It runs hourly at a randomized minute. The email processor is configured as forced by default; review site notification settings if changed by administrators.

If the report says **Tracking is paused**, enable **Enable annual tracking** in the course's **Annual training setup** to begin creating assignments and recording completions. You can leave **Enable weekly reminders** off while testing. Paused tracking still shows the live cohort roster, but it does not mark new completions or apply new exceptions until tracking resumes.

Direct links (replace `123` with the course ID):

- Staff: `/local/annualtraining/view.php?courseid=123`
- Directors: `/local/annualtraining/report.php?courseid=123`
- Configuration: `/local/annualtraining/manage.php?courseid=123`
- Site overview: `/local/annualtraining/index.php`

## Historical evidence and operations

No October deletion job is used. Each new period creates new assignment records. Completed records retain their H5P attempt reference, timestamp and score, or their manual approval date and approving user. Closed-year evidence is preserved. Evidence settings are frozen after the first assignment so that changing configuration cannot reinterpret historical results. Tracking and reminder switches remain editable.

Start using the plugin before the period you need to report. It does not reconstruct historical enrolments or historical non-completers, and cannot know about enrolments that begin and end entirely between roster runs. If cron is offline during an entire period, that period's missing roster cannot be inferred afterward. Previously recorded evidence is retained; missed completion events for known assignments can be reconciled from existing H5P attempts.

Reminders use Moodle Messaging. Counters mean **accepted by Moodle**, not proof of SMTP delivery or email receipt. A failed send retries no sooner than an hour later. Locks prevent overlapping normal task runs from sending the same due reminder. As with ordinary notification systems, an abrupt crash after message acceptance but before saving the counter can cause a duplicate on retry. There is also a small race if a user finishes while a reminder is already being sent.

Pausing tracking preserves records and stops new processing; the current cohort roster remains visible. No email is sent by opening the report or changing settings; sends run in cron only. Changing the activity's actual H5P package in place changes the content without changing this plugin's evidence rules: use a new course for a materially different programme, and retain backups of each content version for your audit needs. The 60-day exception is based on the selected activity's stored attempts, so replacing its content in place does not invalidate those prior attempts.

Data is retained until an authorized Moodle privacy deletion, course deletion or plugin uninstall. Deleting a course deletes its programme and annual records; retain/archive the original course when you need its history. Moodle's Privacy API can export/delete annual records. Take database backups; a CSV report alone is not a complete Moodle backup. This local plugin's configuration/evidence is not included in ordinary course backup/restore; restoring a course requires fresh configuration and does not duplicate the original programme's history. Uninstalling the plugin deletes its tables.

## Testing

See [TESTING.md](TESTING.md) for automated checks and staging acceptance steps. This plugin records the results Moodle receives from H5P; your package's content, completion rules and client acceptance criteria determine what those results establish.

## API references

- [Moodle 4.5 native H5P xAPI handler](https://github.com/moodle/moodle/blob/MOODLE_405_STABLE/mod/h5pactivity/classes/xapi/handler.php)
- [Moodle scheduled tasks](https://moodledev.io/docs/4.5/apis/subsystems/task/scheduled)
- [Moodle Privacy API](https://moodledev.io/docs/4.5/apis/subsystems/privacy)

License: GNU GPL version 3 or later.
