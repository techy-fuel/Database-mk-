# User Roles and Permissions

Two things decide access:

- **Permissions** say what a user may do. They come from roles.
- **Scope** says whose records: departments, branches, or a department at one branch.

## Permissions

| Permission | Allows | Administration | Department user | Media team |
|---|---|---|---|---|
| `users.view` | View users | Yes | | |
| `users.manage` | Create and change users | Yes | | |
| `roles.manage` | Change roles and permissions | Yes | | |
| `audit.view` | Audit log and sign-in history | Yes | | |
| `organisation.view` | Departments and branches in scope | Yes | Yes | |
| `organisation.manage` | Change institution setup | Yes | | |
| `people.view` | View people in scope, including contacts and photos | Yes | Yes | |
| `people.manage` | Add and change people in scope | Yes | Yes | |
| `people.archive` | Archive and restore people | Yes | | |
| `employment.private` | Previous service and confidential notes | Yes | | |
| `imports.create` | Upload and check files, send them for approval | Yes | | |
| `imports.approve` | Approve an import, which saves people | Yes | | |
| `people.merge` | Find, compare and merge duplicates, undo a merge | Yes | | |
| `people.export` | Export the people list to Excel | Yes | | |
| `events.view` | See events and, with `people.view`, participants in scope | Yes | Yes | |
| `events.manage` | Create events in scope, register people, mark attendance | Yes | | |
| `campaigns.manage` | Prepare campaigns, audiences and templates; see results as numbers | Yes | | Yes |
| `campaigns.approve` | Approve audiences (with `people.view`) and campaigns, opt-outs, channels | Yes | | |
| `reports.view` | With `people.view`: people report in scope, on screen, as Excel or PDF | Yes | Yes | |
| `people.view-all` | Lift the scope limit | Yes | | |

These are starting values. Administrators can change the last two roles and add new ones. An update grants a new starting permission once, when it first exists; later changes made by the institution are kept.

## Scope

| Row | Meaning |
|---|---|
| Department only | That department at every branch |
| Branch only | Every department at that branch |
| Both | That department at that branch only |
| No rows | Nothing |

## How scope applies to people

- A person is visible if any of their records, past or present, is in scope. Everyone else answers "not found".
- Somebody in two departments is visible to both, but each sees only its own records. Filters follow the same rule.
- A department may change a person only while a current record is in its scope. After a transfer it can still look, not edit, and sees "Moved to another department" instead of the later status.
- The alumni profile and contact notes belong to the departments the person graduated from.
- Users can place people only within their own scope, so transfers to another department are done by an administrator.
- As decided on 2026-12-29, contacts and photos of female students have no extra restriction: anyone who may view the person sees them.

## Imports, duplicates and exports

- An import places people only where its **uploader** may place them, whoever approves it.
- Users see only their own uploads. An approver who sees every department sees all uploads.
- Someone with both import permissions may approve their own upload.
- If a row resembles someone in another department, the uploader is told that such a person exists, not who. An administrator decides.
- When a department adds someone by hand who resembles a person elsewhere, nothing is shown to the department. The pair appears under Possible duplicates for the administrator.
- Merging needs permission to change both people. Undoing is for whoever merged, or someone who sees everybody.
- An export contains exactly what the user's list shows, never confidential staff notes. Every export and downloaded report is recorded in the audit log.

## Alumni and events

- The alumni directory needs `people.view` and follows the same scope. Each department sees only its own graduations of a person.
- A department keeps the right to update its own graduates.
- Everyone with `events.view` sees every event and how many people are registered. Names are shown only for people in the user's scope.
- Only someone who sees every department can create an event for the whole institution. Others choose their own department or branch.

## Messages

- The media team sees how many people a campaign reaches and why others are left out, never names or numbers. The list of recipients needs `people.view` and shows only people in the user's scope.
- An audience contains only people its **approver** may see. Changing its filters removes the approval. How many people it holds is shown only after approval.
- Every campaign needs approval. Someone with both permissions may approve their own.
- Consent is recorded on the person's page by whoever may change that person. Lifting an opt-out needs `campaigns.approve` and a reason.
- Keys are entered on the server only. The screens show the names of missing settings, never values.

## Reports

- A report holds figures and no names. Department users get figures for their own departments only.
- The campaign report needs `campaigns.manage`, so the media team sees results as numbers without anyone's details.
- Recently added people and recent imports appear on the dashboard only for those who may open them.
- Every Excel report is recorded in the audit log. Printing happens on the user's computer and is not recorded.

## Safeguards

- Nobody can change their own role, scope or status, so the last administrator cannot be locked out.
- Nobody can change an account, or grant a role, with permissions they do not hold themselves.
- Nobody can hand out departments or branches they do not have, or change an account that reaches further than their own.
- The audit log shows personal details only to those who may see all people. Others see that something changed, when and by whom.
- The Administration role always has every permission.
- Anyone who manages users or roles must use two-step verification.
- A new user, or one whose password was reset, must choose their own password first.
- Deactivating a user signs them out at once. Users are deactivated, not deleted, to keep history.
