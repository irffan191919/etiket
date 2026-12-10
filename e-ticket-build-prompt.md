Design and build a clean, professional web-based internal IT service management system called **eTicket** for a local government IT department. Build it as a single interactive HTML file (inline CSS + vanilla JS, no backend, all data in-memory) so it can be clicked through as a working prototype.

## Roles

One login screen, one connected system. The interface reshapes based on the logged-in account's role: **User**, **Admin**, or **Super Admin**. Role comes from the account, not a choice on the login screen.

For the prototype, let the login form accept the username `user`, `admin`, or `superadmin` (any password) to sign into that role's sample account. Show a small, clearly-separated "prototype note" strip above the login explaining this — don't make it look like part of the real product.

Workflow logic: a **User** submits a ticket and tracks it. An **Admin** resolves tickets for their own department and manages that department's user accounts — they do not submit or personally track tickets themselves. A **Super Admin** oversees everything system-wide (all departments' tickets, all admin accounts, system settings, audit trail) and also doesn't submit tickets personally.

## Sidebar navigation (role-based)

- **User:** Dashboard, Submit Ticket, My Tickets, Profile
- **Admin:** Dashboard, Profile, plus a "Department tools" section: Manage Tickets (department-scoped), Manage Users (department-scoped)
- **Super Admin:** everything Admin has, plus a visually distinct "System administration" section: System Settings, Manage Admins, Audit Log (all system-wide)

Give the System Administration section a thin gold accent rule and a small "System-wide" badge — same layout and components as the rest of the sidebar, just flagged as higher-privilege.

## Screens

**Login** — username/email, password, "Forgot password?" link.

**Dashboard** (same layout, content varies by role):
- User: stat cards for tickets submitted / open / resolved, tasks assigned; recent ticket status table.
- Admin: department stat cards (open, in progress, overdue, active users); table of tickets needing attention.
- Super Admin: system-wide stat cards; an **escalated tickets panel** (red-bordered, only shows when something needs review); a **14-day ticket volume bar chart** with spike days highlighted and a one-line insight explaining the spike; a gold "system health summary" panel; an open-tickets-by-department table.

**Submit Ticket** (User only) — system/module affected (free-text field with autocomplete suggestions, not a locked dropdown), priority as a High/Medium/Low segmented control (color-coded), problem description, steps to reproduce, screenshot upload dropzone.

**Manage Tickets** (Admin: own department · Super Admin: all departments):
- Search, status filter, CSV export button.
- Table with priority/status badges, an **Overdue** tag (High priority, open, 2+ days old) or a more severe **Escalated** tag (4+ days old, also surfaced on the Super Admin dashboard), assignee, and department (Super Admin view).
- **Bulk actions:** row checkboxes + select-all, revealing a bar to reassign (only enabled when all selected tickets share one department), mark resolved, or close selected tickets together.
- Ticket detail view: description, steps to reproduce, status dropdown, assigned-to dropdown (scoped to that ticket's department staff), resolution notes, and a running **activity timeline** logging every change.
- Every action (single or bulk) logs to the ticket's timeline and to the Audit Log.

**Manage Users** (Admin: own department · Super Admin: all departments) — add/edit/deactivate accounts. Deactivating requires a confirmation dialog; reactivating is one click.

**Manage Admins** (Super Admin only, gold/System-wide styling) — same actions as Manage Users, but for Admin accounts across every department.

**System Settings** (Super Admin only, gold/System-wide styling) — module enable/disable toggles, notification template list, security policy controls (minimum password length, session timeout, require 2FA for admins). Show a confirmation on save.

**Audit Log** (Super Admin only, gold/System-wide styling) — searchable table of who did what, to what, when, in which department. Include CSV export.

**Profile** (all roles) — editable name and phone, read-only email/role/department, change-password form.

## Cross-cutting features

- **Notifications bell** in the top bar, role-aware: Users see updates on their own tickets; Admins see open/overdue counts for their department; Super Admins see escalated + overdue counts system-wide plus system notices.
- **Global search** in the top bar: searches tickets (scoped to what the role can see) and, for Admin/Super Admin, people too; selecting a ticket opens its detail view.
- CSV export wherever a role manages a list (tickets, audit log).

## Visual style

- Calm, trustworthy palette: deep navy for sidebar/headers, teal for primary actions and active nav, near-white paper background, muted ink for text. Status colors: red (high priority/overdue/escalated), amber (medium/in progress), green (low/resolved/active).
- Reserve a muted gold accent *exclusively* for Super-Admin-only screens and their "System-wide" badge — never use it anywhere else, so it stays meaningful.
- One typeface throughout, differentiated by weight and size — no all-caps labels, no second typeface, no letter-spaced eyebrow text.
- Fixed left sidebar (~260px), top bar with search and notifications, content built mostly from tables and cards rather than a heavy card-grid dashboard look.
- Keep the same shell and components across all three roles — only the gold accent and badge should ever mark a higher-privilege screen, never a different layout or font.
- Make sure the sidebar and content backgrounds always stretch to the full height of the browser window, even on screens with very little content — don't let height depend only on the tallest column's own content.
