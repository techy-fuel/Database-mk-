# Changelog

## Shared hosting (2026-12-31)

- The system can run on shared hosting such as Hostinger, as decided by the project owner, besides a VPS. See DEPLOYMENT_GUIDE_SHARED_HOSTING.md.
- MariaDB is supported as well as MySQL.
- `app:cron` does background work and the nightly backup from one cron job.
- `app:backup`, `app:backup-key` and `app:restore`: encrypted backups without root access or other programs.
- A release file with everything ready, and an update script.
- Installed as a demo on Hostinger. The guide now names the right PHP path and the risk of sharing an account with other websites.

## Phase 7: Security and final checks (2026-12-31)

**Closed after an independent review of the code** (only the point about sign-in attempts concerned people without an account)

- Whoever manages users can hand out only departments and branches they have themselves, and cannot change accounts that reach further.
- Alumni profile and contact notes can be changed, searched and exported only by departments the person graduated from.
- A former department sees "Moved to another department" instead of a student's later status and reason for leaving, and cannot restore such a person.
- A merge can be undone only by its author or someone who sees everybody.
- A campaign pauses if its event is changed or cancelled after approval.
- The audit log hides personal details from anyone who may not see all people.
- Accented spellings of an email address no longer give extra sign-in attempts, and response time no longer reveals which addresses have an account.
- Logs and the list of failed tasks no longer keep names or numbers from database errors.
- Two administrators can no longer switch each other off at the same moment.
- `cbor-php`, a library behind the sign-in package, updated on the day a security notice about it appeared.

**Fixed**

- A file with a Department column but no Branch column could not be imported, because the list of branches stayed empty.
- One far too long city name no longer blocks a whole import; that row is reported.

**New**

- Encrypted nightly backup, restore and update scripts, and ready server files in `deploy/`.
- `php artisan app:check` tells whether a server is ready and healthy. Administrators see a warning on the dashboard if backups, background work or disk space need attention.

## Phase 6: Reporting (2026-12-31)

- Dashboard: registered people, current and former students, alumni, teachers and staff; charts by department, branch, graduation year and city; recently added people, recent imports, latest campaigns. Each user sees only what their permissions and departments allow.
- People report: overview, departments, branches, courses, gender, cities, admission and graduation years, for everybody or one department or branch.
- Campaign report for any period, with test runs in a separate table.
- Every figure is counted when the page opens. Figures about people open the list of exactly those people.
- Reports as Excel files with real numbers, recorded in the audit log, and as PDF through the browser's print window, in English and Urdu.
- New permission `reports.view` for administrators and department users.
- "Former student" as a category in the people list, saved filters and audiences.
- An address that only accepts saved forms now shows the normal "not found" page instead of a bare error.

## Phase 5: Communication (2026-12-31)

- Consent for notices and for promotional messages, recorded separately for each number and address, with who agreed, how and when. Entries are added, never changed.
- A guardian must agree for anyone under 18, and for current students without a date of birth.
- Audiences by category, status, department, branch, course, session, graduation or admission year, city, country, gender and event registration.
- Message templates in Urdu and English with fields such as name and event; WhatsApp templates can be sent to Meta for approval.
- Campaigns: preview with reasons for everyone left out, approval, scheduling, stopping, resuming, results, and one more try for failed messages.
- WhatsApp through Meta's official Cloud API, and email. Both start in test mode, in which nothing is sent and results say "Tested, not sent".
- Delivery reports, STOP replies, WhatsApp's own marketing switch, and an unsubscribe link in every email.
- Opt-out list, consent and message history on each person, "Announce" on events, waiting approvals on the dashboard.
- Imports can read a consent column. A yes never overrides an earlier no.
- Merging two people keeps a no given by either.
- Excel reader updated to 4.33.3, which closes three security advisories.

## Phase 4: Alumni network (2026-12-29)

- A graduation is recorded by itself when a student is marked as graduated, linked to the student record. Old graduates without a student record can be added by hand or imported.
- Graduation years in Hijri, Gregorian or both.
- Alumni directory with search by year, department, branch, course, occupation, city and country, and Excel export.
- Alumni profile (occupation, organisation, city, country) and contact history.
- Events for the whole institution, a department or a branch: audience, number of places, registration, attendance, cancellation, and event history on each person.
- Alumni count and upcoming events on the dashboard.
- "Today" now follows Karachi time. Before, dates entered between midnight and 5 am were refused as being in the future.
- Branch name corrected to مدرسہ نسیمہ نور (Madrasa Naseema Noor).

## Phase 3: Data migration (2026-12-29)

- Import from Excel (.xlsx) and CSV: automatic recognition of Urdu and English headings, column matching, checking, correcting, approval, history.
- Every filled row is kept with its original cells and its outcome. Rows not saved can be downloaded with the reason.
- Nothing is guessed: damaged numbers, unclear dates and unknown departments or cities are reported.
- Duplicate check within the file and against everybody. A person decides: new, update, or skip. Updating never overwrites existing details.
- Possible duplicates screen with side-by-side comparison, merging, and undo.
- A question before adding someone who resembles an existing person.
- Export of the filtered people list to Excel, with chosen columns, recorded in the audit log.
- Imported contacts have consent *unknown*, so they do not count as agreement to receive messages.

## Phase 2: Central database (2026-12-29)

- People with contacts, guardians, a private photo and extra fields defined by the institution.
- Student records with enrolment history: promote, transfer, correct, suspend, graduate, leave, readmit.
- Teachers and staff, with encrypted confidential notes behind their own permission, and other connections such as donors.
- Search across Urdu and Arabic spellings, names in English letters, phone, email and registration number; filters, sorting, saved filters.
- Archive and restore. People are never deleted.
- Institution setup: departments, branches, courses, classes, academic sessions, cities, extra fields.
- Markaz added as the main campus, with all 22 departments.
- The institution's own wordmark replaces the plain text name.
- Dashboard counts of current students, teachers and staff.

## Phase 1: Foundation (2026-12-29)

- Sign-in with throttling, two-step verification, recovery codes, device list and sign-in history.
- Users, roles, permissions, and department/branch scopes.
- Append-only audit log.
- The 22 departments and 6 branches confirmed by the project owner.
- Interface in English (default) and Urdu, with the approved brand tokens.
- Commands to create an administrator and recover an account. Automated checks on every push.

## Phase 0: Audit and planning (2026-12-29)

- Repository and website audits, architecture, database design, roadmap and brand proposals.
