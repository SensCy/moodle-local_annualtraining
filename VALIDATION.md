# Build validation

Target runtime: Moodle **4.5.14+ (Build: 20260916)**, PHP **8.2.33**, MariaDB **10.11.16**, in an isolated local test installation.

- Plugin installation: passed on the target Moodle build.
- PHP syntax: all 23 PHP files passed (including tests).
- Database definition: passed validation against Moodle's `xmldb.xsd`.
- Literal plugin language references: resolved.
- Standalone calendar/reminder-rule/CSV tests: **6 tests, 27 assertions passed** with PHPUnit 9.6.36.
- Full Moodle suite: **18 tests, 64 assertions passed** with PHPUnit 9.6.34 (3 minutes 5 seconds). This includes the scheduled task, reminder deduplication and stopping after completion, director/staff and cross-course access, retained yearly history, native H5P launch/statement events, per-user annual resume-state clearing, configuration validation and scoped privacy deletion.
- ZIP structure and packaged source checks: passed; one top-level `annualtraining/` directory.

The integration fixtures use Moodle's native H5P activity generator and simulated completed attempt records. The client's actual Interactive Video, installed theme, enrolment configuration and SMTP delivery have not been tested. Follow `TESTING.md` on staging before enabling production reminders. No live Moodle site was modified.
