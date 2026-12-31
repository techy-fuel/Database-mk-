# معہد الخلیل الاسلامی: Management System

Centralised people, alumni, import and communication management for Maahad ul Khalil Al Islami.

**Status: Phase 6 (reporting) complete. Messages are in test mode.** No real WhatsApp message or email has ever been sent; that needs the institution's own accounts. Working now: dashboard with charts, people and campaign reports with Excel and PDF, consent records, audiences, templates, campaigns with approval, delivery reports and opt-outs, graduations, alumni directory, events and attendance, Excel and CSV import with checking and approval, duplicate review and merging, Excel export, people, students with transfer and promotion history, teachers and staff, other connections, photos, search and saved filters, institution setup, and the Phase 1 foundation (sign-in with two-step verification, users, roles, department/branch limits, audit log, English and Urdu). Security review, backups, a restore test and deployment follow in Phase 7.

Built with Laravel 13, Inertia, React 19, TypeScript, Tailwind 4 and MySQL 8.

| Document | Purpose |
|---|---|
| [INSTALLATION_GUIDE.md](INSTALLATION_GUIDE.md) | Set up a copy, create the first administrator |
| [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) | Put it on a server |
| [USER_ROLES_AND_PERMISSIONS.md](USER_ROLES_AND_PERMISSIONS.md) | Who can do what |
| [DEVELOPMENT_ROADMAP.md](DEVELOPMENT_ROADMAP.md) | Architecture, phases, open questions |
| [DATABASE_DESIGN.md](DATABASE_DESIGN.md) | Schema |
| [API_DOCUMENTATION.md](API_DOCUMENTATION.md) | WhatsApp webhook, unsubscribe link, API status |
| [TESTING_REPORT.md](TESTING_REPORT.md) · [CHANGELOG.md](CHANGELOG.md) | Test results and history |
| [PROJECT_AUDIT.md](PROJECT_AUDIT.md) · [WEBSITE_BRAND_AUDIT.md](WEBSITE_BRAND_AUDIT.md) · [BRAND_GUIDELINES.md](BRAND_GUIDELINES.md) | Phase 0 findings and design rules |

Never commit real student, staff or alumni data, passwords or keys to this repository.
