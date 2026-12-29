# User Roles and Permissions

Two things decide access:

- **Permissions** say what a user may do. They come from roles.
- **Scope** says whose records: departments, branches, or a department at one branch.

## Permissions in Phase 1

| Permission | Allows | Administration | Department user | Media team |
|---|---|---|---|---|
| `users.view` | View users | Yes | | |
| `users.manage` | Create and change users | Yes | | |
| `roles.manage` | Change roles and permissions | Yes | | |
| `audit.view` | Audit log and sign-in history | Yes | | |
| `organisation.view` | Departments and branches in scope | Yes | Yes | |
| `people.view-all` | Lift the scope limit | Yes | | |

These are starting values. Administrators can change the last two roles and add new ones. The media team has only the dashboard and their own account until the communication module exists. Each later phase adds its own permissions.

## Scope

| Row | Meaning |
|---|---|
| Department only | That department at every branch |
| Branch only | Every department at that branch |
| Both | That department at that branch only |
| No rows | Nothing |

## Safeguards

- Nobody can change their own role, scope or status, so the last administrator cannot be locked out.
- Nobody can change an account, or grant a role, with permissions they do not hold themselves.
- The Administration role always has every permission.
- Anyone who manages users or roles must use two-step verification.
- A new user, or one whose password was reset, must choose their own password first.
- Deactivating a user signs them out at once. Users are deactivated, not deleted, to keep history.
