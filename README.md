# Attendance Journeys session restriction

This optional Moodle availability condition requires the corresponding Attendance Journeys development release
(1.3.0 RC1, build 2026120801 or later). The target compatibility range is Moodle 4.5 to 5.3.

1. Install Attendance Journeys under `mod/attendancejourneys`.
2. Install this condition under `availability/condition/ajsession`.
3. In an activity or course section, open **Restrict access → Add restriction → Attendance at a session**.
4. Select the session. Each option identifies the source activity, journey if available, session name and date.
5. Save and verify access using test participants.

Only officially recorded full attendance meets a positive condition. A pending self-declaration, a partial attendance
record, an absence, a justified absence and an exemption do not meet it. Moodle reevaluates access from the saved record.
A correction may remove access to the activity. Existing submissions are retained.

Conditions can be combined using Moodle’s restriction sets. A cancelled, deleted or unresolved session does not
satisfy the condition. After restoring or copying a course, check that each restriction points to its intended session,
particularly when the attendance activity was excluded from the backup.

The condition stores the source identifiers in Moodle’s availability settings. It reads the relevant participant’s
attendance record from Attendance Journeys and has no separate personal data tables.
