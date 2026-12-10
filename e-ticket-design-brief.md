# eTicket — Design Brief

A clean, professional, role-based internal IT service management system for a local government IT department. One shared login and one connected system; the interface reshapes based on the logged-in account's role: **User**, **Admin**, or **Super Admin**.

---

## 1. Roles & access model

Three roles, same login screen, same visual language throughout. Role is determined by the account, not chosen by the person signing in.

| Role | Can do |
|---|---|
| **User** | Submit tickets, track their own tickets, edit their own profile |
| **Admin** | Everything a User's department needs handled: manage tickets and manage user accounts **within their own department**. Does *not* submit or personally track tickets — they're staff who resolve tickets, not staff who file them. |
| **Super Admin** | Everything system-wide: all departments' tickets, all admin accounts, system settings, and the audit trail. Also does not submit/track personal tickets. |

**Workflow logic:** User files a ticket → Admin resolves it for their department → Super Admin has visibility and control over the whole system, including who gets to be an Admin.

---

## 2. Screens & sidebar navigation

Left sidebar, items change by role. Icons + labels, active item marked with a colored left border.

**User sees:**
- Dashboard
- Submit Ticket
- My Tickets
- Profile

**Admin sees everything a User sees, *except* Submit Ticket / My Tickets, plus a "Department tools" section:**
- Dashboard
- Profile
- Manage Tickets *(department-scoped)*
- Manage Users *(department-scoped)*

**Super Admin sees everything Admin sees, plus a visually distinct "System administration" section:**
- Dashboard, Profile, Manage Tickets *(all departments)*, Manage Users *(all departments)*
- **System Settings**
- **Manage Admins**
- **Audit Log**

The System Administration section carries a thin gold rule above it and a small "System-wide" pill next to the section label — same components and layout as everywhere else, just flagged as higher-privilege.

---

## 3. Screen-by-screen behavior

### Login
One form: username/email, password, "Forgot password?" link. Same screen regardless of role — the account determines what the person sees next, not a choice on this screen.

### Dashboard (same layout, different content per role)
- **User:** stat cards for tickets submitted / still open / resolved / tasks assigned; a "recent ticket status" table.
- **Admin:** department-level stat cards (open, in progress, overdue, active users in department); a table of tickets needing attention.
- **Super Admin:** system-wide stat cards (open tickets, overdue high-priority, active admins, uptime); an **escalated tickets panel** (red-bordered, only appears when something needs review); a **14-day ticket volume trend chart** (bar chart, spike days highlighted, with a one-line insight tying the spike to a real ticket); a system health summary panel (gold, System-wide); an open-tickets-by-department breakdown table.

### Submit Ticket (User only)
Fields: system/module affected (free-text with autocomplete suggestions, not a locked dropdown), priority (High/Medium/Low as a segmented control, color-coded), problem description, steps to reproduce, screenshot upload (dropzone).

### Manage Tickets (Admin: own department · Super Admin: all departments)
- Search + status filter + **CSV export**.
- Table shows priority, status, an **Overdue** tag (High priority, still open, 2+ days old) or a more severe **Escalated** tag (4+ days old — auto-surfaces on the Super Admin dashboard for review), assignee, and department (Super Admin view only).
- **Bulk actions:** checkbox per row + select-all → a bar appears to reassign (only enabled when all selected tickets share one department, since staff belong to a single department), mark resolved, or close selected, all at once.
- Opening a ticket shows: full description/steps, a status dropdown, an **assigned-to** dropdown (scoped to that ticket's department staff), resolution notes, and a running **activity timeline** logging every change (submitted → assigned → status changes → resolution updates).
- Every action (single or bulk) writes to that ticket's timeline and to the system Audit Log.

### Manage Users (Admin: own department · Super Admin: all departments)
Add / edit / deactivate accounts. **Deactivating requires a confirmation dialog** (reactivating is a single click, since it isn't destructive).

### Manage Admins (Super Admin only — System-wide styling)
Same account actions as Manage Users, but for Admin accounts specifically, across every department.

### System Settings (Super Admin only — System-wide styling)
Module enable/disable toggles, a notification-template list, and security policy controls (minimum password length, session timeout, require 2FA for admin accounts). Saving shows an inline confirmation.

### Audit Log (Super Admin only — System-wide styling)
Searchable table: who did what, to what, when, in which department. Includes **CSV export**.

### Profile (all roles)
Editable name and phone number, read-only email/role/department, and a change-password form.

---

## 4. Cross-cutting features

- **Notifications bell** (top bar) — role-aware: Users see updates on their own tickets; Admins see open/overdue counts for their department; Super Admins see escalated + overdue counts system-wide, plus system notices (e.g. backup completion).
- **Global search** (top bar) — searches tickets (scoped to what the role can see) and, for Admin/Super Admin, people too. Selecting a ticket result opens its detail view directly.
- **CSV export** wherever a role manages a list of records (tickets, audit log).

---

## 5. Visual design

- **Palette:** deep navy (`#0A2540`) for the sidebar and headers; teal (`#0E7C86`) for primary actions and active nav state; a near-white paper background (`#F5F8F9`); muted ink tones for text. Status colors: red (high priority / overdue / escalated), amber (medium / in progress), green (low / resolved / active).
- **Privilege accent:** a muted gold (`#9C6B15`) is reserved *exclusively* for Super-Admin-only screens (System Settings, Manage Admins, Audit Log) and their "System-wide" badge — never used elsewhere, so it stays meaningful.
- **Typography:** one family throughout (Public Sans), differentiated by weight and size rather than by switching typefaces or relying on all-caps labels.
- **Layout:** fixed left sidebar (~260px), top bar with search and notifications, content area built mostly from tables and cards rather than heavy card-grids. Same shell and components across all three roles — only the gold accent and badge mark a higher-privilege screen, never a different layout or font.
- Sidebar and content backgrounds always stretch to the full height of the window, regardless of how little content is on a given screen.

---

## 6. Prototype notes (if rebuilt as a working demo, not a live system)

- All data lives in memory (no real backend); a visible "prototype note" strip explains this, separate from the actual product chrome.
- Demo logins: username `user`, `admin`, or `superadmin` (any password) sign into that role's sample account.
- CSV export runs client-side (Blob + download link).
