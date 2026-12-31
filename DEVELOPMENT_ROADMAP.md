# Development Roadmap

Status: **approved 2026-12-29**. All phases, 0 to 7, are complete in the code. Installation on the institution's server is still to be done. Each phase ends with a summary, file list, database changes, test results, known issues, updated docs and a commit.

## 1. Proposed architecture

```mermaid
flowchart LR
  U[Browser: React + Inertia, RTL/LTR] -->|session + CSRF| W[Laravel application]
  X[Future mobile app / portals] -->|Sanctum token| A[REST API /api/v1]
  A --> S
  W --> S[Domain services + policies + scopes]
  S --> D[(MySQL 8)]
  S --> F[Private file storage]
  S --> Q[Queue]
  Q --> K[Workers: imports, exports, campaigns]
  K --> D
  K --> M{Message driver}
  M -->|default| MO[Mock driver]
  M -->|credentials + switch| WA[WhatsApp Cloud API / SMTP]
  WA -->|signed webhooks| W
```

One Laravel application (a modular monolith). Business rules live in domain services shared by web and API, so neither can bypass permissions.

| Layer | Choice | Verified release, 2026-12-29 |
|---|---|---|
| Runtime | PHP 8.4 (minimum 8.3) | tests run on both |
| Framework | Laravel 13 | 13.49.0, PHP ^8.3 |
| API auth | Sanctum, added with the first API consumer | 4.5.0 |
| Web auth | Laravel Fortify | 1.45 |
| UI bridge | Inertia.js 3 | server 3.8.0, React adapter 3.12.0 |
| UI | React 19 + TypeScript | Inertia 3 requires React 19, so not React 18 |
| Styling | Tailwind CSS 4, logical properties | 4.3.5 |
| Database | MySQL 8 | |
| Permissions | spatie/laravel-permission | 8.6.7 |
| Spreadsheets | openspout/openspout, used directly | 4.33 |
| Phone validation | giggsey/libphonenumber-for-php | 9.0.46 |
| PDF | The browser's own print window with a print layout | Urdu checked in Chromium; no PDF software to install or update on the server |
| Charts | Own HTML and CSS bars and columns | Bars and columns are all that is needed, so no chart library |
| Queue | Database driver first, Redis if volume requires | |

The REST API starts with what is needed: webhooks, and read endpoints when a consumer exists. The admin interface uses Inertia routes and does not need a duplicate API.

## 2. Phases

| Phase | Scope | Done when |
|---|---|---|
| **0 Audit & planning** | Audit, brand extraction, architecture, schema | You approve the documents and palette |
| **1 Foundation** | Laravel setup, CI, login, 2FA for administrators, login history, roles, permissions, scopes, audit log, users screen, layout, Urdu/English switching, tokens | A department user is refused other departments' data by automated test; layout is correct in RTL and LTR |
| **2 Central database** | Branches, departments, courses, classes, sessions, people, contacts, guardians, students, enrolments, employment, search, saved filters | Transfer keeps history; search works across Urdu keyboard variants |
| **3 Data migration** | Upload, preview, mapping, validation, duplicates, resolution, approval, history, error report, exports, merge tool | A large file imports on the queue; every row is accounted for |
| **4 Alumni network** | Graduations, alumni profiles, directory, events, registration, attendance | A graduate links to the original student record with no second profile |
| **5 Communication** | Consent, suppressions, segments, templates, campaigns, mock driver, email, WhatsApp driver, webhooks, retries | Tests prove no message reaches anyone without the required consent |
| **6 Reporting** | Dashboard, charts, PDF/Excel reports | Every figure equals a query over fixture data |
| **7 Security & QA** | Security review, permission matrix, load test, restore drill, deployment | A backup is restored to a clean server and checked. Done on a test machine; to be repeated on the real server |

Consent and suppression tables are created in Phase 2, not 5, so the Phase 3 import can record consent source from the first file. Basic audit logging starts in Phase 1 for the same reason.

## 3. Initial permission matrix

Permissions are granular; these are the starting role presets.

| Capability | Administration | Department user | Media team |
|---|---|---|---|
| People: view / create / edit | All | Assigned scope | Name and needed contact, approved audiences only |
| Archive people | Yes | No | No |
| Confidential employment data | Separate permission | No | No |
| Import | Yes, and approve | If granted, scope only | No |
| Export | Yes, logged | If granted, scope only, logged | Campaign reports without contact details |
| Merge duplicates | Yes | Suggest only | No |
| Audiences | Create, approve | No | Create, request approval |
| Campaigns | All | No | Create, manage; approval rule is decision Q9 |
| Users, roles, settings, audit log | Yes | No | No |

## 4. Testing

Automated feature tests for each module against MySQL (not SQLite, whose collation and full-text behaviour differ), a permission test per route, and Playwright browser checks at desktop and mobile widths in Urdu and English. Test data is synthetic; real personal data never enters the repository.

## 5. Decisions made (2026-12-29)

| # | Question | Decision |
|---|---|---|
| D1 | PHP version on the server | 8.4. Current releases of Pest 5, spatie/laravel-backup 10 and OpenSpout 5 require it. 8.3 works with older releases of these |
| D2 | Hosting | A VPS in the institution's name. Queue workers and scheduled tasks are unreliable on shared hosting |

## 6. Information needed from the institution

**Answered:** English is the default language; the project owner is the first administrator; *Maahad ul Khalil Al Islami* is the official English spelling; the website's 22 departments and 6 branches are confirmed.

**Answered for Phase 2 (2026-12-29):** the main campus is called Markaz and runs every department; both Hijri and Gregorian dates are shown; everyone who may view a student sees contacts and photos; +92 is the default country code; the institution may use Jameel Noori Nastaleeq. The wordmark was taken from an official poster supplied by the project owner.

**Answered (2026-12-29):** the branch is مدرسہ نسیمہ نور, Naseema Noor. The website still shows نسیبہ and should be corrected there.

**Still open**

- Q3. The original wordmark file as SVG. The current one is a picture taken from a poster.
- Q4. Which departments run at the six other branches, the courses and classes, and English department names. All can be entered under Institution setup.
- Q5. Student statuses: active, suspended, graduated and left are in use until others are requested.
- Q7. Registration number format. Any text is accepted for now, and must be unique.
- Q14. The answer said Markaz is one of the six branches, but the website's six do not include Bahadurabad. It is recorded separately as the main campus. Is that right?

**Before importing real data**

- Q8. Two or three real department spreadsheets, with personal details replaced, and the approximate total number of records. The import was built and tested with invented files only.
- Q15. How long uploaded spreadsheets and their rows should be kept. They are kept until this is decided.

**From Phase 4**

- Q16. Should department users create events for their own department? Now they can only view events; administrators create them. It is one tick under Roles.

**From Phase 5: needed before real messages are sent**

Phase 5 uses the careful choice until these are answered.

- Q9. Must an administrator approve every campaign before it is sent? Now: yes, always.
- Q10. Meta Business verification, WhatsApp number and email provider: do these exist? Now: test mode.
- Q11. Age at which a student consents personally rather than through a guardian, and legal advice for the applicable country. Now: 18, set by `MESSAGING_CONSENT_AGE`.
- Q12. Retention period for former students' and staff records.
