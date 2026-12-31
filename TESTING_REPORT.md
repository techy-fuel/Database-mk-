# Testing Report

## Shared hosting, 2026-12-31

Test machine with Apache, MariaDB 10.11, PHP 8.3, an ordinary user, and `exec`, `proc_open`, `symlink`, `disk_free_space` and the process functions switched off.

| Check | Result |
|---|---|
| Automated tests on MySQL 8.0 and on MariaDB 10.11 | 245 passed on each |
| Installation from the release file, first administrator, `app:check` | Passed |
| Browser: two-step verification, import of 200 rows through cron, 3.7 MB photo, secure cookies | Passed |
| Update with uploads and settings kept; wrong web folder refused | Passed |
| Backup and restore of 20,000 people on MariaDB, and of a small database on MySQL | All 50 compared tables identical |
| Damaged, cut-off or foreign backup, wrong key | Refused |
| A backup from MariaDB restored into MySQL (moving to a VPS) | Restored, 200 of 200 people |
| Pages with 20,000 people on MariaDB | At most 0.4 s |

**On Hostinger, 2026-12-31:** the release was installed as a demo on a Business plan (PHP 8.3.38, MariaDB 12.3.4, their CDN in front), without real data. Checked from outside in Chromium: sign-in and two-step verification, 22 screens, Urdu, HTTPS and secure cookies, settings and program not reachable, correct visitor address even with a forged header. A file of 200 invented rows was checked by the cron job within 47 seconds and then discarded. The test password and session were made invalid afterwards.

**Not tested on Hostinger:** approving an import, photos, backup, restore, update, load, and the limits of the plan.

## Phase 7, 2026-12-31

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3 | 241 passed, 3,482 assertions |
| Automated tests, MySQL 8.0, PHP 8.4 | Run on GitHub for every push; see the Actions tab |
| Six browser journeys in Chromium | All 131 checks passed |
| Independent security review | 10 findings, 2 medium and 8 low, all closed |
| Permission matrix | Every protected address is tested with and without its permission. A test now fails if a new address is not listed |
| Known vulnerabilities (`composer audit`, `npm audit`) | None, after updating `cbor-php`, whose notice appeared the same day. Checked on every push from now on |

**Load**, on Nginx and PHP-FPM with 20,200 invented people:

| Measured | Result |
|---|---|
| 25 users clicking without pause, 375 requests | 35 pages a second, half within 0.7 s, 95% within 1.0 s, no errors |
| Slowest page alone (people report) | 0.9 s; lists, search and dashboard under 0.3 s |
| Excel export of all 20,200 people | 7 s |

**Restore drill (exit test of this phase).** A backup was restored to a separate empty database and a new application folder:

- all 53 tables have the same checksum as the original, and all files are identical;
- sign-in with the old password and two-step code works, and a photo opens;
- nothing in the backup is readable without the key;
- refused without changing anything: a damaged backup, the wrong key, a database that already holds data, an upload folder that already holds files;
- a backup with a wrong database password fails visibly and removes no older backup.

The first drill failed: right after restoring, the dashboard took more than 15 s, because MySQL had no statistics about the new tables. The script now creates them, and the second drill passed. "Clean" here means a new database and folder on the same test machine, not a second server.

**Not tested:** the institution's own server, the systemd units, a real certificate, copying a backup to another machine, real spreadsheets, real WhatsApp and email accounts, Firefox, Safari, screen readers. No outside company has done a penetration test.

## Phase 6, 2026-12-31

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3 | 228 passed, 3,193 assertions |
| Automated tests, MySQL 8.0, PHP 8.4 | Run on GitHub for every push; see the Actions tab |
| Six browser journeys in Chromium | All 131 checks passed |
| Full people report with 8,000 invented people | 0.3 s to count for an administrator, 0.1 s for one department |
| PDF through the print window, English and Urdu | Pages, headings, tables, bars and Urdu text checked by eye |
| TypeScript check, build, code style | Passed |
| Known vulnerabilities (`composer audit`, `npm audit`) | None |

**Covered (exit test of this phase):** each figure in the people report is compared with a hand-counted set of people that includes someone suspended, someone who left, an old graduate who studies again, a graduate with only a Hijri year, and an archived person. Every number that can be opened is compared with the list it opens, for everybody, for one department, for one department in one branch, and for a department user. Also: departments see only their own figures; the media team sees no names; test campaigns never count as sent; Excel holds the same figures as the page, as real numbers. Three screens were checked for overflow in Urdu at 1300 and 390 px.

**Defects found and fixed:** the graduation table failed on MySQL's strict grouping rule; an address that only accepts saved forms showed a bare error page. Some browser checks occasionally read a page before it was drawn; the checks now wait for it.

**Not tested:** printing from Firefox, Safari and phones, real data, real campaign results, screen readers, a real server.

## Phase 5, 2026-12-31

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3 | 216 passed, 2,746 assertions |
| Automated tests, MySQL 8.0, PHP 8.4 | Run on GitHub for every push; see the Actions tab |
| Five browser journeys in Chromium | All 117 checks passed |
| Audience of 6,000 invented people | Counted in 1.3 s; whole campaign in test mode in 69 s, 53 MB memory |
| Update of an existing database, and back | Consent rows kept and completed |
| TypeScript check, build, code style | Passed |
| Known vulnerabilities (`composer audit`, `npm audit`) | None, after updating the Excel reader |

**Covered (exit test of this phase):** no consent, consent for another purpose, channel or number, withdrawn consent, opt-out, children and guardians, consent withdrawn after approval, archived people, shared numbers, merging. In none of these does a message leave. Also: test mode sends nothing and never says "sent"; approval and scope; scheduling; retries, pausing on a wrong key, interrupted and uncertain messages; forged, repeated and late reports; STOP in English and Urdu, also from people who hide their number; the unsubscribe link; permissions on every route. Eight screens were checked for overflow in Urdu at 1300 and 390 px.

**Not tested:** a real WhatsApp number or email provider. Meta's answers were imitated according to its documentation. Also Firefox and Safari, screen readers, a real server.

**Known limits:** replies other than STOP are not shown; email shows only that the provider accepted it.

## Phase 4, 2026-12-29

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3 | 166 passed, 2,145 assertions |
| Automated tests, MySQL 8.0, PHP 8.4 | Run on GitHub for every push; see the Actions tab |
| Four browser journeys in Chromium | All 90 checks passed |
| Directory with 6,000 invented alumni | Under 30 ms per query on the development machine |
| Update of a database with an existing graduate | The graduation was created and linked |
| TypeScript check, build, code style | Passed |
| Known vulnerabilities (`composer audit`, `npm audit`) | None |

**Covered:** graduating, correcting and undoing; old graduates with only a Hijri year; years that disagree; departments seeing only their own graduates and participants; places and audience; attendance before the day; event times on a device in another time zone; import of old graduates; export; merging and undoing with alumni data and attendance. Six screens were checked for overflow in Urdu at 1300 and 390 px.

**Known issue:** notes and problems on import rows are stored in the language of the person who checked the file, so another user may see them in the other language.

**Not tested:** two people registering for the last place at the same moment (the event is locked for this, but it was not measured), Firefox and Safari, screen readers, a real server.

## Phase 3, 2026-12-29

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3 | 139 passed, 1,622 assertions |
| Automated tests, MySQL 8.0, PHP 8.4 | Run on GitHub for every push; see the Actions tab |
| Three browser journeys in Chromium with a real background worker | All 67 checks passed |
| File with 5,000 invented rows | Checked in 26 s, imported in 93 s: 4,899 added, 100 to correct, 1 possible duplicate, none lost |
| Duplicate search and full export with 4,900 people | 0.4 s and 1.2 s |
| TypeScript check, build, code style | Passed |
| Known vulnerabilities (`composer audit`, `npm audit`) | None |

**Covered:** headings below a title line; Urdu and English headings; damaged phone numbers; impossible and unclear dates; unknown places; unreadable, disguised and wrongly encoded files; duplicates within a file and against saved people; relatives sharing a number; updating without overwriting; graduates, teachers, connections; approval; an import that stopped halfway; a department's limits; formulas in reports and exports; merging, undoing, and chains of merges.

**Defects found and fixed:** correcting a row lost its "looks like row" warning; PHP's default upload limit would have refused files over 2 MB.

**Not tested:** real department spreadsheets, Firefox and Safari, screen readers, a real server.

## Phase 2, 2026-12-29

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3 | 103 passed |
| Automated tests, MySQL 8.0, PHP 8.4 | Run on GitHub for every push; see the Actions tab |
| Two browser journeys in Chromium with production security headers | All 49 checks passed |
| Search and lists with 6,000 invented people | Under 60 ms per query on the development machine |
| TypeScript check, build, code style | Passed |

**Covered:** hidden people cannot be found by list, search, filter, count, address, photo or edit; mixed records show only the user's own part; transfers keep history and refuse impossible dates; the database refuses two open enrolments; nine kinds of Urdu/Arabic spelling differences; phone formats; confidential notes encrypted and absent from the audit log; hidden data removed from photos; archive and restore; setup lists; upgrade from Phase 1. Thirteen screens were checked for overflow in Urdu at 1300 and 390 px.

**Defects found and fixed:** names written with the stretch mark (ـ) did not match in search.

**Not tested:** Firefox and Safari, screen readers, many simultaneous users, a real server.

## Phase 1, 2026-12-29

| Check | Result |
|---|---|
| Automated tests, MySQL 8.0, PHP 8.3.6 | 44 passed, 358 assertions |
| Automated tests, MySQL 8.0, PHP 8.4.29 | 44 passed, 358 assertions |
| Browser run in Chromium with production security headers | All 20 checks passed, no console errors |
| TypeScript check, build, code style | Passed |
| Known vulnerabilities (`composer audit`, `npm audit`) | None |

**Covered:** a department user refused another department's data, in lists and by direct address; every scope shape; permission on every protected route; sign-in, throttling, two-step verification, temporary passwords; creating, changing and deactivating users; search, filters, sorting, pages; privilege escalation; audit content; English/Urdu switching. Nine screens were checked for overflow in Urdu at 1300 and 390 px.

**Defects found and fixed**

1. An `OR` condition in a query could bypass the department limit. The limit now wraps all other conditions.
2. Changing a password failed with a server error because of a missing table. The test had missed it and is now stricter.
3. The users page overflowed on phones in Urdu.

**Not tested:** Firefox and Safari, screen readers, load, a real server deployment, backup and restore.
