# Database Design

Status: **approved 2026-12-29**. Implemented: Access, Organisation, People, Students (without graduations and alumni), Employment, `communication_consents`, `suppressions`, `saved_filters`, imports, duplicates, merges, `export_logs` and `audit_logs`. The rest follows with its phase. Target: MySQL 8, InnoDB, `utf8mb4` / `utf8mb4_0900_ai_ci`.

## 1. Principles

1. **One human, one `people` row.** Student, graduate, teacher and staff are *records attached to* a person, not separate copies of that person. A graduate who returns to teach keeps one profile.
2. **History is added, not overwritten.** A transfer closes one enrolment and opens another.
3. **Category is derived.** "Current student", "alumnus", "teacher" come from the attached records, so a stored label can never contradict them.
4. **Every foreign key is enforced.** Lookup rows in use can be deactivated, not deleted (`RESTRICT`).
5. **Merges and imports are transactional and traceable.** Nothing merges automatically on name similarity.

## 2. Relationships

```mermaid
erDiagram
  branches ||--o{ branch_department : offers
  departments ||--o{ branch_department : "offered at"
  departments ||--o{ courses : owns
  courses ||--o{ classes : has
  people ||--o{ person_contacts : has
  people ||--o{ guardianships : "is ward in"
  people ||--o{ student_records : has
  student_records ||--o{ enrollments : "history of"
  classes ||--o{ enrollments : places
  academic_sessions ||--o{ enrollments : during
  people ||--o| alumni_records : has
  people ||--o{ graduations : earned
  student_records |o--o{ graduations : "results in"
  people ||--o{ employment_records : has
  people ||--o{ communication_consents : gives
  people ||--o{ event_registrations : makes
  events ||--o{ event_registrations : has
  audience_segments ||--o{ campaigns : targets
  message_templates ||--o{ campaigns : uses
  campaigns ||--o{ campaign_recipients : snapshots
  campaign_recipients ||--o{ message_logs : attempts
  import_batches ||--o{ import_records : contains
  people |o--o{ import_records : "created or matched"
  users ||--o{ user_scopes : "limited to"
  users ||--o{ audit_logs : acts
```

## 3. Tables

All tables have `id` (BIGINT) and timestamps unless noted. **SD** = soft deletes.

### Access

| Table | Key columns | Notes |
|---|---|---|
| `users` SD | name, email (unique), password, must_change_password, locale, is_active, two-factor columns, last_login_at | System login; most people never have one. `person_id` is added with `people` in Phase 2 |
| `roles`, `permissions` and pivots | standard `spatie/laravel-permission` tables | Code checks permissions, never role names |
| `user_scopes` | user_id, department_id?, branch_id? | A check constraint forbids a row with both empty. See section 4 |
| `login_history` | user_id?, email_attempted, event (login/logout/failed/failed_2fa), ip, user_agent, occurred_at | Includes failures |
| `password_reset_tokens` | Laravel standard | Required by the authentication library; no public reset page exists |
| `sessions` | Laravel database sessions | Allows remote sign-out |

### Organisation

| Table | Key columns | Notes |
|---|---|---|
| `branches` SD | code (unique), name_ur, name_en?, name_ar?, city, address, is_active | |
| `departments` SD | code (unique), name_ur, name_en?, name_ar?, is_active | |
| `branch_department` | branch_id, department_id (unique pair) | A department may run at several branches |
| `courses` SD | department_id, code, names, is_active | |
| `classes` SD | course_id, branch_id, names, sort_order, is_active | |
| `academic_sessions` | name (unique), hijri_label?, starts_on, ends_on, is_current | Gregorian dates for logic, optional Hijri label for display |

The 22 departments and 6 branches from the website were confirmed on 2026-12-29 and are seeded, using the website's page addresses as codes. English names are empty until supplied. Markaz, the main Bahadurabad campus, is a `branches` row with `is_main` set. All 22 departments are linked to it; it is not counted among the 6 branches. Links for the other branches are entered under Institution setup.

### People

| Table | Key columns | Notes |
|---|---|---|
| `people` SD | public_id (unique), full_name, full_name_latin?, father_name, name_search, father_name_search, gender?, date_of_birth?, city_id?, area?, address?, country_code?, photo_file_id?, notes?, merged_into_id?, created_by, updated_by | `*_search` hold normalised text, see section 5 |
| `person_contacts` | person_id, type (mobile/whatsapp/email/landline), value_raw, value_normalized, belongs_to (self/guardian/other), is_primary, is_valid | Many per person. Indexed, **not** unique: siblings share a guardian's number |
| `cities` | names, country_code | Avoids "Karachi / کراچی / Krachi" breaking city reports |
| `guardianships` | person_id, guardian_name, relation, contact_id?, guardian_person_id?, is_primary | Needed for minors |
| `person_associations` | person_id, association_type, department_id?, branch_id?, starts_on?, ends_on? | Donors, visitors, "other associated individuals" |
| `custom_fields`, `custom_field_values` | key, label, data_type, applies_to, is_required, is_sensitive; person_id, value | Admin-configurable optional fields |
| `files` | disk, path, original_name, mime, size, sha256, uploaded_by | Private disk; served by authorised routes only |

`public_id` format, e.g. a prefix and sequence, is for the institution to decide. It never encodes category or branch, since both change.

### Students and alumni

| Table | Key columns | Notes |
|---|---|---|
| `student_records` SD | person_id, registration_no? (unique), admitted_on?, admission_year, status (active/graduated/left/suspended), left_on?, leaving_reason? | A re-admitted student may have two |
| `enrollments` | student_record_id, branch_id, department_id, course_id, class_id?, academic_session_id, starts_on, ends_on?, end_reason (promoted/transferred/completed/left) | The transfer and promotion history |
| `graduations` | person_id, student_record_id?, department_id?, course_id?, graduation_year, certificate_no? | A person can graduate from Hifz and later from another course. `student_record_id` is null for old graduates with no student file |
| `alumni_records` SD | person_id (unique), occupation?, organisation?, current_city_id?, current_country?, directory_visibility, engagement_notes? | Networking profile |
| `alumni_engagements` | person_id, type, event_id?, occurred_on, note, recorded_by | Engagement history |

### Employment

| Table | Key columns | Notes |
|---|---|---|
| `employment_records` SD | person_id, kind (teacher/staff), department_id?, branch_id?, designation, status, joined_on, ended_on? | One table instead of `teacher_records` + `staff_records`; see section 7 |
| `employment_private` | employment_record_id (unique), encrypted confidential fields, previous_service | Separate table and permission, so it is not loaded by accident |

### Events

| Table | Key columns |
|---|---|
| `events` SD | title, description, starts_at, ends_at, location, branch_id?, audience_segment_id?, capacity?, status |
| `event_registrations` | event_id, person_id (unique pair), registered_at, attendance (unknown/present/absent), marked_by |

### Communication

| Table | Key columns | Notes |
|---|---|---|
| `communication_consents` | person_id, contact_id?, channel, purpose (promotional/institutional), status, source, consented_at?, withdrawn_at?, given_by (self/guardian), recorded_by | Append-only; the latest row is the current state |
| `suppressions` | channel, value_normalized (unique pair), reason, created_at | Opt-out by *number*, so re-importing a person cannot undo it |
| `audience_segments` | name, filter_json, created_by, approved_by?, approved_at? | Media Team may use approved segments only |
| `message_templates` | channel, name, language, body, variables, purpose, provider_template_id?, provider_status | WhatsApp approval state mirrored from Meta |
| `campaigns` SD | name, channel, purpose, segment_id, template_id, status, driver (mock/live), scheduled_at?, approved_by? | `driver` is stored so a mock campaign can never be reported as sent |
| `campaign_recipients` | campaign_id, person_id, contact_id, status, skip_reason? | Unique (campaign_id, contact_id); snapshot at launch |
| `message_logs` | campaign_recipient_id, attempt, provider_message_id? (unique), status, error_code?, queued/sent/delivered/read/failed timestamps | |
| `webhook_events` | provider, dedupe_key (unique), payload, processed_at? | Makes repeated webhooks harmless |

### Import, audit, settings

| Table | Key columns | Notes |
|---|---|---|
| `import_batches` | file_id, department_id?, branch_id?, target, column_mapping, status, row counts, uploaded_by, approved_by? | |
| `import_records` | batch_id, row_number, raw_json, mapped_json, status (valid/invalid/duplicate/imported/skipped), errors_json, resolution?, person_id? | Every source row is kept and accounted for |
| `duplicate_candidates` | person_a_id, person_b_id (unique pair), score, reasons_json, status, reviewed_by? | |
| `person_merges` | kept_person_id, merged_person_id, snapshot_json, merged_by | Snapshot makes a wrong merge recoverable |
| `saved_filters` | user_id, name, module, filter_json, is_shared | |
| `export_logs` | user_id, module, filter_json, columns_json, row_count, format | |
| `audit_logs` | user_id?, action, auditable type/id, old_values, new_values, ip, user_agent, created_at | No update/delete path in the application |
| `system_settings` | key (unique), value, is_encrypted | API secrets stay in `.env`, not here |

### Changes made while building Phase 2

| Change | Reason |
|---|---|
| No `public_id`; the record number is `id` | No format was requested, and registration numbers already identify students |
| `guardianships` has no `contact_id` | A contact is marked as belonging to the guardian instead |
| `photo_path` on `people` instead of a `files` table | Photos are the only files so far; `files` comes with imports |
| `custom_fields` has names, type, required and active only | The other planned columns had no use yet |
| Courses, classes and cities have `is_active` instead of soft deletes | They are switched off, never deleted |
| `enrollments.open_key` (generated, unique) | The database itself refuses two open enrolments for one student record |
| `users.person_id` not added | Only the future student portal needs it |
| Consent and suppression tables have no screens yet | Import (Phase 3) and messaging (Phase 5) use them |

### Changes made while building Phase 3

| Change | Reason |
|---|---|
| `import_batches` holds `path`, `sha256` and one `options` column (sheet, heading row, columns, values for every row) | There is no `files` table; the settings are always read together. Counts are calculated from the rows, so they cannot be wrong |
| Import status: mapping, checking, review, submitted, importing, done, failed, discarded | Follows the approval steps |
| Row status: ready, duplicate, invalid, skipped, imported, updated | "Updated" is an existing person who was completed |
| `import_records` also has `matches`, `match_person_id` and `notes` | What it resembled, who was chosen, and what was kept or added |
| `duplicate_candidates.reason` instead of a score | A reason can be explained; a number suggests a certainty that does not exist |
| `person_merges.undone_at` | A merge can be undone from the person's page |
| `export_logs` has no `format` | Excel is the only format |
| `queue` retry time raised to 35 minutes | A second worker must not repeat a long import |

A merge moves records, new contacts, guardians and consent history to the kept person and fills only empty details. The other row stays, hidden, with `merged_into_id` set. A withdrawn consent on either of two merged people stays withdrawn; undoing the merge restores both.

### Changes made while building Phase 4

| Change | Reason |
|---|---|
| `graduations` has `branch_id`, and `student_record_id` is unique | Needed for the department and branch limit; one student record gives one graduation |
| `graduations.hijri_year`; a check constraint asks for at least one year | Old records often have only the Hijri year. It is never converted, because one Hijri year touches two Gregorian years |
| Alumni are people with a graduation; `alumni_records` holds only occupation, organisation and country | No second profile, and no status that could disagree |
| No `current_city_id` | `people.city_id` already says where a person lives |
| No `directory_visibility` | The directory is internal and follows people access. It will be needed if a public directory is ever wanted |
| `alumni_engagements` has no `event_id` | Attendance is read from `event_registrations` instead of being copied |
| `events.audience` is a category instead of a segment | Registration decides who is invited; audiences for messages are separate (Phase 5) |
| `events` has `department_id` and no soft delete | Decides who may change it; events are cancelled, never deleted |
| Times are stored in Karachi time | `APP_TIMEZONE`; Pakistan has no daylight saving time |

### Changes made while building Phase 5

New tables: `audience_segments`, `message_templates`, `campaigns`, `campaign_recipients`, `message_logs`, `webhook_events`.

| Change | Reason |
|---|---|
| `communication_consents.value_normalized` | Consent belongs to one number or address, not to whichever one the person has later. Existing rows were filled from their contacts |
| `suppressions.recorded_by` | Shows who entered an opt-out |
| `campaigns.audience` holds a copy of the filters and the approver | Changing an audience later cannot change what was approved. Since Phase 7 it also holds the event details used in the message; sending pauses if they change |
| `campaigns.driver` (mock or live), fixed at approval | A test can never become a real sending |
| `campaign_recipients` is unique per person and per address in a campaign | The database itself refuses a second message |
| People left out are stored with a reason | "Why did they not get it?" can be answered later |
| Recipient status `simulated` and `unknown` | Test runs are never called sent; interrupted messages are not repeated |
| `message_logs` has one row per attempt | Shows every try with its error |
| `webhook_events` holds only a fingerprint | Enough to ignore repeats without storing personal data |

**Who may receive a message**

| | WhatsApp | Email |
|---|---|---|
| Notice | Consent to notices or to promotional messages | Unless declined |
| Promotional | Consent to promotional messages | Consent to promotional messages |

The latest entry counts; *unknown* entries are ignored. An entry in `suppressions` blocks everything. Under 18, or a current student without a date of birth, only a guardian's consent counts. The rules are applied when the list is made and again right before each message.

### Changes made while building Phase 6

No table or column was added. Figures are counted from the records each time, not stored. The new permission `reports.view` is added by the seeder during an update.

| Term | Meaning in every report |
|---|---|
| Current student | Has a student record with status *active* |
| Former student | Graduated or left, and has no active or suspended student record |
| Alumni | Has a recorded graduation, also when studying again |
| Current teacher or staff | Has an appointment that has not ended |
| By department or branch | Each person counts once in each place they belong to, so places can add up to more than the total |

Archived people are not counted. A graduation with only a Hijri year is listed under that year, because one Hijri year touches two Gregorian years.

## 4. Row-level access

- Permissions decide **what** a user may do; `user_scopes` decide **to whose records**.
- A scope row with both columns set means that department *at that branch*. With only one set, it means all of that department, or all of that branch. No rows means no access, unless the user has `people.view-all`.
- A person is visible to a department user if any enrolment, graduation, employment or association falls in scope. Attached records outside scope are hidden.
- Applied in one shared query scope plus policies, so search, export, dashboard and API use the same rule.

## 5. Search and duplicate detection

Urdu text typed on different keyboards looks identical but differs in bytes. Before writing `*_search`, the application will:

- map Arabic `ي ى` to `ی`, `ك` to `ک`, `ه` forms to `ہ`, and forms of alef to `ا`;
- strip diacritics, tatweel and zero-width characters;
- remove spaces and punctuation, since "عبد الرحمن" and "عبدالرحمن" are one name, and lower-case Latin text.

Phones are stored as typed and also in E.164 form. The default country is Pakistan (`PHONE_REGION`).

| Signal | Outcome |
|---|---|
| Same registration number | Strong match: block, require resolution |
| Same phone or email **and** similar name | Probable duplicate: warn |
| Same name, father's name and date of birth | Probable duplicate: warn |
| Same phone, different name | Possible family: information only |
| Similar name alone | Never flagged as a match by itself |

An authorised user always decides: create new, update existing, or skip.

## 6. Indexes beyond keys

- `people`: (name_search), (father_name_search), (city_id)
- `person_contacts`: (value_normalized, type), (person_id, type)
- `enrollments`: (department_id, branch_id, ends_on), (student_record_id, starts_on)
- `graduations`: (graduation_year, department_id)
- `employment_records`: (kind, status, department_id)
- `communication_consents`: (person_id, channel, purpose, id)
- `campaign_recipients`: (campaign_id, status)
- `audit_logs`: (auditable_type, auditable_id), (user_id, created_at)

## 7. Differences from the suggested table list

| Change | Reason |
|---|---|
| `teacher_records` + `staff_records` → `employment_records` | Same fields; a person moving between teaching and administration keeps one service history |
| Added `enrollments` | Transfers cannot keep history if department sits on the student row |
| Added `graduations` | One person may complete several courses |
| Added `user_scopes` | Roles alone cannot express "this department at this branch" |
| Added `suppressions` | An opt-out must survive deletion and re-import |
| Added `duplicate_candidates`, `person_merges` | Needed for reviewable, reversible merging |
| Added `guardianships` | Needed for minors' consent |

## 8. Future modules

Fees, attendance and examinations attach to `enrollments`; the parent portal attaches to `guardianships`; the student portal attaches to `users.person_id`. No tables are created for them now.
