# Changelog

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
