# Build validation: 0.2.0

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
