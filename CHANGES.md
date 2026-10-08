# Release history

## 0.4.2

- Change the reminder email instruction to: "Please watch the interactive video and complete the required questions:"

Upgrade in place; there are no schema or reminder-behaviour changes from 0.4.1.

## 0.4.1

- Remove the My annual training tab from course navigation. Participants open the native H5P activity from the course; Directors retain Annual training report access.
- Link new reminders directly to the configured H5P activity. Existing emailed status-page links remain usable.
- Keep annual assignments, completion rules and weekly reminders unchanged, including the requirement for Directors.

Upgrade in place; there are no schema changes from 0.4.0.

## 0.4.0

- Require training for all active enrolled participants, including Directors and users with another or missing Employee Status. Include them in assignments, completion tracking, totals, learner navigation and weekly reminders. Retain cohort report permissions and service-account exclusions.
- Show Employee Status as a separate sortable report/CSV column instead of exempting non-Staff users. Remove the Not required filter and the obsolete Staff audience setting from setup.
- Confirm the existing 60-day October exception applies to both consecutive periods for Staff and Directors, preserving the original completion date and preventing another carry-forward the following year.
- Split User into First Name and Last Name in the report and CSV. Both name columns are sortable; last name A–Z remains the default.
- Remove visible sort arrows from the report headings while retaining clickable sorting and screen-reader sort information.

Upgrade in place. No schema changes from 0.3.x; existing records and programme settings are retained. New current-year assignments are created during the next enabled roster sync.

## 0.3.1

- Make every report column heading clickable, toggling ascending/descending order and showing the active direction. Default to last name, then first name, A–Z.
- Preserve sorting in year/status filters, page links and the complete CSV export. Changing the sort returns to the first page. Retain 50-user pages and deterministic ordering for tied values.
- Sort status/course-access labels as displayed and keep blank dates at the end. Validate sort keys and directions against fixed allowlists.

Upgrade in place; there are no schema changes from 0.3.0.

## 0.3.0

- Recognize authorized manual completion overrides for the configured H5P activity, including existing overrides imported when tracking next runs. Use the recipient, original Moodle approval date and approving user; stop reminders and show an explicit manual-completion status.
- Apply the 60-day October exception to manual approvals without carrying the same approval indefinitely. Support withdrawing manual credit in the open cycle while preserving closed-year evidence and recorded H5P completions.
- Add completion source and approver to CSV exports and Moodle privacy handling. Keep the simplified eight-column report and 50-user pages.
- Add two evidence fields through an in-place schema upgrade. Existing H5P completions are identified as H5P evidence without changing their dates, scores or attempt references.

## 0.2.1

- Remove the long introductory paragraph from the annual training report.
- Remove H5P attempt ID and Reminders queued from the on-screen table; retain both in the CSV export and saved evidence.
- Keep the report at 50 users per page, with Moodle's next/previous page navigation when more users match the selected filters.

Upgrade in place; no database schema changes are required.

## 0.2.0

- Count a qualifying completion of the selected H5P activity within the 60 calendar days before October 1 toward the entire new annual cycle. Preserve the original date and attempt ID, retain saved resume state and suppress reminders for that cycle. The same original completion cannot carry forward again the following October.
- Show Directors all members of their Moodle cohorts who are enrolled in the PCI course, even when tracking is paused. Include enrolled Directors and non-Staff users with explicit statuses; exclude non-enrolled members and do not automatically enrol or assign anyone. Apply the same cohort and course-enrolment boundary to HTML, CSV, filters and totals. Directors must be actively enrolled in the training course and share an actual Moodle cohort with the people they oversee.
- Exclude email addresses ending in `@senscyscore.com`, case-insensitively, from reports, totals, CSV exports, new training assignments and reminders. Retain any existing evidence in the database.
- Keep historical evidence accessible to administrators/managers when a user leaves a cohort or course; Directors see history only within their current cohort membership and course enrolments.

Upgrade 0.1.0 in place and complete Moodle's Notifications upgrade step. No schema migration or uninstall is needed. Existing settings and records remain. If **Tracking is paused** appears, enable annual tracking in the course setup to start recording completion; the roster is visible while paused.

## 0.1.0

Initial version with course-specific annual H5P completion records, October renewal, weekly reminders, Director reports and CSV export.
