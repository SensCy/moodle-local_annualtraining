# Release history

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
