# Testing Report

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
