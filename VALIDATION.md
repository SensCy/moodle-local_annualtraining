# Build validation

## 0.4.2

- The changed language file and version metadata passed PHP 8.1 syntax checks.
- Compared all language strings with 0.4.1: only the requested reminder sentence changed. Rendered the reminder with sample values and verified all placeholders resolve.
- This is a wording-only change. No automated functional suite was rerun and no reminders were sent.

## 0.4.1

Targeted checks in the same isolated Moodle 4.5.14+ / PHP 8.2.33 / MariaDB 10.11.16 runtime:

- **4 tests, 24 assertions passed** with PHPUnit 9.6.34. Verified weekly reminders and stopping after completion for both Staff and Directors, native activity launch, and Director promotion retaining its assignment and report link without the extra learner tab.
- Captured reminder messages link directly to the selected H5P activity in both their body and context URL. No real notifications were sent.
- All **26 PHP files** passed syntax checks on PHP 8.1 and 8.2. Database XML and all 36 literal plugin language references validated.
- No schema or completion-rule changes. The isolated fixture retained its baseline version metadata, as in 0.4.0. The full 50-test suite was not repeated for this navigation and reminder-link update.

## 0.4.0

Integration runtime: Moodle **4.5.14+ (Build: 20260916)**, PHP **8.2.33**, MariaDB **10.11.16**, in the isolated local test site.

- Full plugin suite: **50 tests, 254 assertions passed** with PHPUnit 9.6.34 (9 minutes 29 seconds).
- Staff and Directors both pass native H5P completion, authorized manual completion, weekly reminder/stop-on-completion, and two-period carry-forward checks. The original evidence date survives renewal and cannot satisfy the following October again.
- The scheduled task assigns and reminds Staff, Directors and a user without Employee Status once, without granting the unclassified user report access. Promotion to Director retains the same pending requirement and exposes both learner and report navigation.
- Updated roster checks verify Directors are assigned, the Employee Status value remains visible, paused Directors show Not assigned, and cohort isolation, service-account exclusion, privacy, historical retention, manual reversals and the existing schema migration still work.
- All **26 PHP files** passed syntax checks on PHP 8.1 and 8.2. Database XML and all 36 literal plugin language references validated.
- The existing isolated database/schema was reused because this release has no schema changes from 0.3.x. Its version metadata remained at the fixture baseline while the new functional code and tests ran.

Messages were captured in the test sink. Real SMTP delivery and the client's actual H5P video remain staging acceptance checks in `TESTING.md`.

## 0.3.1

Read-only integration checks used the local Moodle 4.5.11+ installation with PHP 8.1.25 and MariaDB 10.4.32:

- All eight report columns were checked in both directions against the existing 46-user roster. Last name is the default; displayed status/course-access labels, chronological dates and blank dates ordered correctly.
- Paged queries matched the entire ordered result without duplicates or missing users. All eight rendered header links retained course/year/status, toggled the correct direction and reset the page; the active header supplied an accessible sort direction.
- Invalid sort keys and directions were rejected. The enrolled cohort scope, service-account exclusion and four saved completions were preserved; the checks left settings and annual records unchanged.
- PHP syntax and database XML/literal-language-reference checks passed.

This report-only update was verified with targeted checks; the 44-test completion/reminder suite below was not rerun because those processing paths did not change.

## 0.3.0

Target runtime: Moodle **4.5.14+ (Build: 20260916)**, PHP **8.2.33**, MariaDB **10.11.16**, in an isolated local test installation.

- Full plugin PHPUnit suite: **44 tests, 205 assertions passed** with PHPUnit 9.6.34 (7 minutes 56 seconds).
- New coverage exercises Moodle's native completion-override event, recipient/approver attribution, import of existing approvals, rejection of learner self-completion and unauthorized overrides, original timestamps, reminder suppression, the inclusive 60-day boundary and no repeated carry-forward, reversals/reapproval, preservation of closed years and H5P evidence, paused/excluded/unrelated-course scope, and approver privacy erasure.
- The migration test upgrades a populated table without the two new fields, verifies preserved completion dates/scores/attempt references and H5P attribution, and checks that repeating the upgrade is safe.
- Standalone calendar/reminder-rule/CSV tests: **7 tests, 29 assertions passed** with PHPUnit 9.6.36.
- All **26 PHP files** passed syntax checks. The database definition passed Moodle's `xmldb.xsd`; all 35 literal plugin language references resolved.
- The existing cohort visibility, domain exclusion, pagination, scheduled task, access control, privacy and native H5P event tests continue to pass.

Tests use synthetic users and generated H5P activities. They do not establish SMTP delivery or completion behaviour for the client's actual Interactive Video. The schema upgrade is intended to run in place; do not uninstall the existing plugin.

## 0.2.1

Presentation checks used the local Moodle 4.5.11+ installation with PHP 8.1.25:

- All 24 PHP files passed syntax checks; the database XML and literal language references validated.
- Read-only report checks returned the existing 46 visible users with eight on-screen values and ten CSV values per row. The CSV retains the attempt ID and reminder count.
- Moodle's pagination output was checked at 50 and 51 users: no pagination at 50, a Next link at 51, and a Previous link on the second page. Links retain the course, training year and status filter. The existing database query continues to use a 50-row limit.
- The long introductory paragraph is no longer rendered.

These are presentation and read-only integration checks. The full PHPUnit suite was not rerun for this presentation-only update; its prior results are recorded below.

## 0.2.0

Target runtime: Moodle **4.5.14+ (Build: 20260916)**, PHP **8.2.33**, MariaDB **10.11.16**, in an isolated local test installation.

- Plugin installation in Moodle's PHPUnit environment: passed on the target Moodle build.
- PHP syntax: all 24 PHP files passed (including tests).
- Database definition: passed validation against Moodle's `xmldb.xsd`.
- Literal plugin language references: resolved.
- Standalone calendar/reminder-rule/CSV tests: **7 tests, 29 assertions passed** with PHPUnit 9.6.36.
- Full Moodle suite: **32 tests, 139 assertions passed** with PHPUnit 9.6.34 (5 minutes 26 seconds). Coverage includes the inclusive 60-day cutoff, native completion evidence, pass enforcement, no repeated carry-forward, preservation of resume state for exempt staff, reminder suppression, enrolled cohort scope, paused roster visibility, pagination/deduplication, domain exclusions, retained history after cohort removal and unenrolment, and the original scheduled-task/access/privacy/H5P event behaviour. An unconfigured course's H5P progress is also verified unchanged.
- The first integration run found two duplicate attempt numbers in the new test fixtures. The fixtures now allocate distinct attempt numbers; the full suite was rerun successfully with the final enrolled-only cohort scope.
- ZIP structure and packaged source checks: passed; 30 source files under one top-level `annualtraining/` directory, excluding Git metadata and test runtimes.

The integration fixtures use Moodle's native H5P activity generator and simulated completed attempt records. The client's actual Interactive Video, installed theme, enrolment configuration and SMTP delivery have not been tested. Follow `TESTING.md` on staging before enabling production reminders. No live Moodle site was modified.
