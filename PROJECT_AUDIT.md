# Project Audit

Date: 2026-12-29 · Phase 0

## 1. Repository

| Check | Finding |
|---|---|
| Commits, branches | None before this phase; the repository was empty |
| Source code, framework, dependencies | None |
| Database, migrations, data | None |
| Existing features and conventions | None |
| README, licence, CI | None |

There is nothing to preserve and nothing that can be overwritten. This is a new implementation, so the preferred stack in the brief applies. Package compatibility was checked against Packagist and npm; versions are in [DEVELOPMENT_ROADMAP.md](DEVELOPMENT_ROADMAP.md).

If an earlier system, spreadsheet or database exists elsewhere, it was not in this repository and has not been reviewed.

## 2. Development environment

PHP 8.3.6 with `pdo_mysql`, `intl`, `mbstring`, `gd` and `zip`; Composer 2.8.12; Node 22.24. No MySQL server is installed; one is needed before Phase 1 tests can run.

## 3. Official website

Reachable and audited; see [WEBSITE_BRAND_AUDIT.md](WEBSITE_BRAND_AUDIT.md). It publishes totals of over 3,200 students, 364 staff and 1,000 graduates, which suggests a few thousand current records; the volume of older records is unknown.

## 4. Risks

| # | Risk | Impact | Response |
|---|---|---|---|
| R1 | Department spreadsheets are inconsistent (mixed scripts, merged cells, phone numbers damaged by Excel) | High | Keep raw rows, preview and map before import, report every error; get real samples before Phase 3 |
| R2 | Personal data of minors | High | Guardian records, scoped access, private files, minimal collection |
| R3 | Existing phone numbers have no recorded consent | High | Import consent as *unknown*; promotional sending requires explicit consent |
| R4 | WhatsApp needs business verification and template approval by Meta | Medium | Institution starts early; the mock driver keeps development moving |
| R5 | Siblings share a guardian's number | Medium | Phone is never unique and never triggers a merge alone |
| R6 | Urdu keyboard variants defeat search and duplicate checks | Medium | Normalised search columns |
| R7 | Urdu rendering in PDF reports | Low | Solved in Phase 6: PDFs are made by the browser, which draws Urdu as on screen; checked in Chromium |
| R8 | Shared hosting cannot run workers, and other customers use the same machine | Medium | Chosen on 2026-12-31. An account that also holds other websites raises this risk to high for real data: all run as one user. Cron instead of a worker, encrypted backups, weekly download. A VPS stays the safer choice |
| R9 | Media Team or bulk export exposes contacts | High | Approved audiences, export permission, export log |
| R10 | The GitHub repository is **public**, and sits in the `techy-fuel` account while the brief requires institutional control | High | Make it private before Phase 1; agree when to transfer it to an account the institution owns |
| R12 | The website's 5.5 MB Urdu font slows first load, and its licence is unconfirmed | Low | Naskh for dense screens; confirm licence; open-licence fallback |
| R11 | Structure of departments and branches is unconfirmed | Medium | All of it is configurable; nothing is seeded until confirmed |

## 5. Missing information

Listed with deadlines in [DEVELOPMENT_ROADMAP.md, section 6](DEVELOPMENT_ROADMAP.md#6-information-needed-from-the-institution).
