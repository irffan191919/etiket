# eTiket — PHP + MySQL

Role-based internal IT service management system for a local government IT
department, rebuilt from the static prototype as a plain PHP 8 + MySQL 8
application (PDO, no framework, no Composer dependencies).

## Running it on Laragon

1. Keep this folder at `C:\laragon\www\eticket`.
2. Start Laragon (Apache + MySQL).
3. Open phpMyAdmin (`http://localhost/phpmyadmin`), go to **Import**, choose
   `schema.sql` and click **Go**. The script creates the `eticket` database,
   all tables and the sample data. Re-importing it resets everything.
4. Check `config/config.php`. The defaults match a stock Laragon install
   (`127.0.0.1:3306`, user `root`, empty password, database `eticket`).
5. Browse to `http://eticket.test` (Laragon's automatic virtual host) or
   `http://localhost/eticket` if your Apache document root is `C:\laragon\www`.

No build step, no Composer, no dependencies beyond PHP's bundled extensions (PDO, mbstring, openssl, fileinfo).

## Demo accounts

Every seeded account uses the password `password`.

| Username     | Role        | Department              |
|--------------|-------------|-------------------------|
| `user`       | User        | Bahagian Pengurusan Harta (Jabatan Penilaian dan Pengurusan Harta) |
| `admin`      | Admin (helpdesk coordinator) | Bahagian Teknologi Maklumat |
| `ketuaunit`  | Ketua Unit  | Bahagian Teknologi Maklumat (also `rahim.osman`) |
| `pic`        | PIC         | Bahagian Teknologi Maklumat (Muhammad Syakir; the other PICs sign in as `suhairi.bakar`, `azizah.idris`, `shahril.hashim`, `syafiq.amerudin`, `danial.fitri`, `thariq.mukhlis`) |
| `vendor`     | Vendor      | Pembekal ePBT Sdn Bhd (demo) |
| `superadmin` | Ketua Bahagian (Super Admin) | Bahagian Teknologi Maklumat |

You can also sign in with any seeded e-mail address (for example
`devi.shankar@mbas.gov.my`, an Admin in the IT helpdesk). The demo strip above
the login form is switched off with `show_demo_note => false` in
`config/config.php`.

## Project layout

```
config/config.php        DB credentials + app settings (kept out of the web root by .htaccess)
schema.sql               Database schema and sample data (import via phpMyAdmin)
includes/
  bootstrap.php          Loads config, opens the PDO connection, starts the session, enforces session timeout
  helpers.php            Escaping, URLs, flash messages, CSRF, settings, audit log, badges, CSV
  auth.php               current_user(), require_login(), require_role(), attempt_login()
  tickets.php            Ticket queries, overdue/escalated rules, 14-day trend, notifications, table renderer
  accounts.php           Shared screen used by Manage users and Manage admins
  triage.php             Keyword-rule priority suggestion (offline)
  notifications.php      Stored per-person notifications: create, render, mark read, time-based sync
  mail.php               E-mail queue, templates, and the SMTP client
  similar.php            Duplicate detection, followers, and merge_ticket()
  workflow.php           Resolve → confirm / send back → close, and auto-close
  sla.php                Service-level targets, hold-time accounting, overdue/alert rules
  report-common.php      Period and system filter, tickets of the period, vendor hand-over trail (shared by both reports)
  xlsx.php, pdf.php      In-house Excel (.xlsx) and PDF writers, no external library
api/similar.php          JSON endpoint behind the live "Already reported?" hint
cron/send-mail.php       Sends the e-mail queue; schedule it in Task Scheduler
  i18n.php               t(), tn(), language switch helpers
  lang/ms.php            Bahasa Melayu dictionary (English string => Malay)
  layout/                head.php, header.php (sidebar + top bar), footer.php
assets/css/app.css       Styles ported from the prototype
assets/js/app.js         Notifications, global search, modals, bulk bar, dropzone, live table filter
api/search.php           JSON endpoint behind the global search box
uploads/                 Screenshot uploads (script execution blocked by .htaccess)

index.php                Redirects to login or dashboard
login.php / logout.php / forgot-password.php
dashboard.php            Role-specific dashboard
submit-ticket.php        User only
my-tickets.php           User only
ticket.php               Ticket detail (view for Users, manage for Admin/Super Admin)
manage-tickets.php       Admin (own department) / Super Admin (all), with bulk actions
manage-users.php         Admin (own department, or all in central mode) / Super Admin (all)
manage-admins.php        Super Admin only
settings.php             Super Admin only
audit-log.php            Super Admin only
profile.php              All roles (opened by clicking your name at the bottom of the sidebar)
notifications.php        Notification inbox, all roles (opened from the bell)
export.php               CSV export for tickets and the audit log
reports.php              Ticket report: Admin, Ketua Unit (own unit), Ketua Bahagian; Excel, PDF, print
reports-vendor.php       Vendor report: Admin, Ketua Bahagian, and each vendor for its own tickets
```

## Staff ID sign-in

Staff sign in with their MBAS staff ID (`users.staff_id`, unique; the demo
accounts carry 5-digit IDs such as 10234 for `user`). The username and e-mail
still work, and vendor logins have no staff ID. System settings > Security
policy > **Sign-in source** decides where the password is checked:

- **eTiket password**: the hash in `users.password_hash`; new accounts get a
  temporary password. Vendor logins and the Ketua Bahagian fallback use it.
- **Active Directory / LDAP**: `ldap_bind` as the staff ID against the server in
  `config/config.php` (`auth.ldap`). eTiket stores no passwords.
- **REST API MBAS, MySTAFF > Verify** (`https://rest.mbas.gov.my`, v1.5.1),
  the default after `schema.sql` is imported: eTiket POSTs `{"username": <staff ID>, "password": <typed>, "source": "auto"}`
  to `/api/mystaff/verify` with its bearer token (`auth.api.token`, issued by
  Bahagian Teknologi Maklumat; or a service account logged in through
  `auth.api.login_path`, token cached in `settings.mbas_api_token`). The API
  checks the password against ePBT (`SPBT.STD_USER`) first, then Active
  Directory. A 200 with `"verified": true` signs the person in; `false`, 401,
  422, 429, 503 or no answer refuse. **First sign-in creates the eTiket
  account** from the `staff` object in the reply (name, e-mail, phone; the
  department is matched by name to the Jabatan and, if given, the Bahagian;
  otherwise `auth.api.default_department_id`), so no staff list has to be
  imported. If the API is unreachable (no answer or 503) a Ketua Bahagian can
  still sign in with the eTiket password. System settings shows the live
  answer of `/api/mystaff/status` (which of ePBT / AD can answer) and the last
  API error. The server sends only its own certificate, so
  `config/certs/ca-bundle.pem` adds the intermediate (`auth.api.ca_file`).

**Which Jabatan and Bahagian a staff member belongs to** comes from the same
profile (`mystaff_department_match()` in `includes/auth.php`). Names are matched
tolerantly: case, punctuation, "&" vs "dan", BHG / JAB / SEK / CAW
abbreviations and the leading word (Jabatan, Bahagian, Unit, Seksyen, Cawangan)
are ignored. Search order: overrides in `auth.api.department_map`; the Bahagian
inside the person's own Jabatan (every Jabatan has a "Unit Pentadbiran", so the
Jabatan decides); the Bahagian anywhere (Pejabat Datuk Bandar ones are top
level); the Jabatan itself; then `auth.api.default_department_id`. An exact name
always beats "one name contains the other", so Bahagian Penguatkuasaan never
lands in Bahagian GIS dan Penguatkuasaan. What the API sent and where eTiket
put the person is written to the audit log as a line starting `MySTAFF:`; use
those lines to fill `department_map` for names ePBT spells its own way. A User
still sitting on a whole Jabatan is placed again at every sign-in; IT roles and
anyone the helpdesk has put in a Bahagian by hand are never moved.

**Senarai staf (HR).** System settings > Staff list (HR) takes the HR staff list
as CSV or Excel (.xlsx; needs PHP's `zip` extension, enabled in Laragon's
php.ini). Columns are found by heading in any order: No. Staf, Nama, Jabatan,
Bahagian, plus Emel and No. Tel when present (a phone on the list fills in
accounts that have none; the e-mail is used at provisioning when MySTAFF
sends none). Each row is matched to the organisation chart with the same tolerant
matcher and stored in `staff_directory` (staff number -> department). The list
wins over the MySTAFF profile for User accounts: it is applied at every sign-in
in every mode, when an account is created from MySTAFF, and to existing
accounts the moment the file is imported. Admin, Ketua Unit, PIC and Ketua
Bahagian accounts are never moved by it. Rows whose Bahagian cannot be matched
are listed back so HR's spelling can be added to `auth.api.department_map`.
Re-upload whenever staff move; existing rows are updated.

With the eTiket password or LDAP the account must already exist (role,
department, e-mail); with MySTAFF it is created on first sign-in as a User.
The Ketua Bahagian promotes Admin, Ketua Unit and PIC accounts with the **Change
role** picker on every row of Manage users / PICs / Ketua Unit / admins (not
vendor logins). Moving someone into an IT role also moves the account to
Bahagian Teknologi Maklumat, because those four roles are all IT staff; moving
them back to User keeps the department for the Ketua Bahagian to correct. The
person is notified, the new menu applies on their next page load, the change is
audited, nobody can change their own role, and the last active Ketua Bahagian
cannot be demoted.

**Acting Ketua Bahagian.** On Manage Ketua Unit the Ketua Bahagian can make a
Ketua Unit *acting Ketua Bahagian* (`users.acting_head`). They keep their role
and their unit's tickets but gain every Ketua Bahagian power: the admin menu,
system settings, Manage admins, the audit log, finishing any ticket. Remove it
the same way when the Ketua Bahagian is back; both steps are audited.

**Delegating to Ketua Unit.** System settings > Security policy > *Ketua Unit may
manage operational settings and accounts* gives every Ketua Unit an "Operational
settings" menu (systems and modules, vendors, staff list, SLA targets, priority
keywords, e-mail delivery, templates) plus Manage PICs and Vendor accounts, so
the helpdesk is not blocked while the Ketua Bahagian is away. Security policy,
departments, MySTAFF codes, Admin and Ketua Unit accounts and the audit log stay
with the Ketua Bahagian; a Ketua Unit can only move people between User and PIC.
Everything is audited under the name of whoever made the change.

## Departments

Departments follow the official MBAS organisation chart (berkuatkuasa 7 Jun 2026)
and have two levels. A top-level department has a code of its own (KHP) and
numbers its tickets KHP-0001 onwards. A Bahagian or Unit under a Jabatan
(`departments.parent_id`) has a short suffix shown after the Jabatan's code
(KHP-IT) and numbers its own tickets KHP-IT-0001 onwards. Codes only have to be
unique among siblings, so every Jabatan can have a "UP" Unit Pentadbiran.

| Top level | Bahagian / Unit under it |
|-----------|--------------------------|
| KHP Jabatan Khidmat Pengurusan | KHP-SM Sumber Manusia · KHP-PTB Pentadbiran · **KHP-IT Teknologi Maklumat** (every Admin, Ketua Unit, PIC and Super Admin sits here) · KHP-CPS Cawangan Pokok Sena · KHP-UP Unit Pentadbiran |
| PKS Jabatan Perancangan Korporat dan Strategik | PKS-PS Perancangan Strategik · PKS-KKK Kualiti dan Komunikasi Korporat · PKS-UP |
| KEW Jabatan Kewangan | KEW-HSL Hasil · KEW-AKN Akaun · KEW-BB Bayaran dan Belanjawan · KEW-UP |
| PPH Jabatan Penilaian dan Pengurusan Harta | PPH-PNL Penilaian · PPH-PH Pengurusan Harta · PPH-COB Unit Pesuruhjaya Bangunan · PPH-UP |
| PPB Jabatan Perancangan Pembangunan | PPB-KP Kawalan Perancangan · PPB-RP Rancangan Pembangunan · PPB-GIS GIS dan Penguatkuasaan · PPB-UP |
| KEJ Jabatan Kejuruteraan | KEJ-PKA Pembangunan dan Kerja Awam · KEJ-JL Jalan dan Lalulintas · KEJ-PS Perparitan dan Saliran · KEJ-ME Mekanikal dan Elektrikal · KEJ-UP |
| KES Jabatan Kesihatan Persekitaran | KES-PB Perkhidmatan Bandar · KES-LSN Pelesenan · KES-PP Pasar dan Penjaja · KES-KPK Kawalan Penyakit / Promosi Kesihatan / Inspektorat · KES-UGC Unit Gerak Cepat · KES-UP |
| PKM Jabatan Pembangunan Kemasyarakatan | PKM-SKL Sukan, Komuniti dan LA21 · PKM-PK Pelancongan dan Kebudayaan · PKM-UP |
| KWB Jabatan Kawalan Bangunan | KWB-BBP Bangunan Baru dan Penguatkuasaan · KWB-AKB Arkitek dan Kawalan Bangunan · KWB-UP |
| Pejabat Datuk Bandar | AUD Audit Dalam · UUD Undang-Undang · OSC Pusat Setempat · BBK Bekalan dan Kontrak · PKU Penguatkuasaan · UTC UTC Kedah · INT Integriti · LSR Landskap dan Rekreasi |

System settings > Departments and ticket codes can add a top-level department
or a Bahagian / Unit under any Jabatan; the suffix is proposed from the name
and can be changed until the first ticket is issued. Per-department scoping
(the "per-department IT teams" support model) treats a Jabatan and everything
under it as one department.

## Systems and modules

The 26 systems are seeded from the Sistem tab of Webnet MBAS
(172.16.33.18/webnetmbas/sistem): SISTEM EPBT, ICT CENTRE, ISEDAR, ESUBMISSION,
EPBAY, IHADIR, IREP, ESIM, EKLINIK, ITREE, EGL, EDEPOSIT, SISTEM EDATALAND (OSC),
SISTEM PEMANTAUAN KEBERSIHAN, EBOOK BELANJAWAN, SISTEM ISO ONLINE, SISTEM SYNOLOGY
MBAS, REST API MBAS, PBTPAY, HRMIS 2.0, FAST MBAS, PORTAL MBAS, EMEL RASMI MBAS,
SISTEM EPA, SISTEM MYMESYUARAT and EJKT (EPROFAIL). Each has a "Umum" and a "Log Masuk / Akses" module. Where a system's own
public page names its modules they were copied from there: ePBT / FAST (Cukai
Taksiran, Lesen, Sewaan, Kompaun, Bil Pelbagai, Pengiklanan), e-SIM JPP (Pengurusan
KMTT, Penguatkuasaan & Notis, Pengurusan Bayaran, Pengurusan Taman, Laporan,
Paparan Awam), iSedar (Aduan Baru, Semak Aduan, Aduan GIS), iHadir (Kehadiran,
Alasan Kehadiran, Kakitangan, Laporan, Aduan Sistem), eKlinik (Permohonan
Tuntutan, Semakan Status & Baki, Laporan Tuntutan), eDeposit (Deposit, Cagaran),
EPA (Penguatkuasaan, Flexi Parking). ICT CENTRE holds the network / printer / PC problems handled by IT (modules Pemacu Kongsi / Rangkaian, Wi-Fi, VPN, Pencetak, Sidang Video, Komputer / Laptop), and
EMEL RASMI MBAS the e-mail ones. Systems that show only a login page keep the two
generic modules (Umum, Log Masuk / Akses) until their owner supplies the menu.
Confirm the modules against each system's own menu and adjust them from
System settings > Systems and modules. Sample tickets and the three demo vendors
are fictional.

## Reopening and Bahasa Melayu

- **Reopening.** A submitter can reopen a Resolved or Closed ticket from the
  ticket page within 30 days (`REOPEN_WINDOW_DAYS` in `includes/tickets.php`)
  by giving a short reason. The ticket moves to the `Reopened` status, keeps
  its history, is counted as open for overdue and escalation, and shows a
  "Reopened N times" badge. Admins can also set `Reopened` from the status
  dropdown. Admins and Super Admins get a bell notification for reopened tickets.
- **Bahasa Melayu.** Every interface string passes through `t()` in
  `includes/i18n.php`; the dictionary is `includes/lang/ms.php`. The EN / BM
  switch sits in the top bar and on the login page, and the choice is saved
  on the account (`users.language`) and on the Profile page. Timeline notes
  and audit entries are stored in English as the system record; the standard
  timeline phrases are translated on display. The Malay is deliberately plain
  and polite so that older staff can follow it: "Halaman Utama" not "Papan
  Pemuka", "Lewat" not "Tertunggak", "Gambar skrin" not "Tangkapan skrin",
  "Makluman" not "Pemberitahuan", "Di Pihak Vendor" for With Vendor, "Amaran:
  terlalu lewat" for Escalated, "Matikan / Hidupkan" for disable / enable, "Pegawai
  Bertanggungjawab" for PIC and "Pembekal" for Vendor. Module names are stored in
  Malay (Umum, Log Masuk / Akses, Pencetak …) because they are data, not labels.

## Auto-triage and priority

Submitters do not pick a priority. They choose the **system** and the
**module** from lists, describe the problem, and optionally attach a
screenshot and a file. At submission `rule_triage_ticket()` runs the
**keyword rules** (System settings > Priority keywords): the problem
description (only what the person wrote; system and module names are
excluded so "payroll" does not make every Payroll ticket High) is scanned
for whole-word, case-insensitive matches in
English or Bahasa Melayu, the highest matching priority is **set on the
ticket** (Medium if nothing matches, `AUTO_TRIAGE_DEFAULT`), the matched
words are stored in `tickets.rule_priority` / `rule_reason`, and the SLA
clock starts (`priority_set_at`, `priority_set_by` NULL = automatic). The
Admin then only assigns a PIC; the PIC or an Admin can change the priority
after reading the problem (audited with what the rules had said). Setting
the status to With Vendor raises the priority to High automatically.
Vendors never change priorities. There is no "Needs triage" state any more.

## Service-level targets and On Hold

- **Targets per priority** live in System settings > Service-level targets:
  a response target (hours until work starts, i.e. the first move to In
  Progress) and a resolution target (hours until Resolved), plus an
  escalation grace period. Defaults: High 4 h / 24 h, Medium 8 h / 72 h,
  Low 24 h / 120 h, escalate 24 h after the target passes. Logic is in
  `includes/sla.php`.
- **The clock starts when the priority is set**, so slow triage counts
  against the department. Every ticket page has a Service level panel with
  both targets, the due time, and "Due in…", "Late by…", "Met, … to spare"
  or "Paused while on hold".
- **Overdue** now means past the resolution target, for any priority;
  **Escalated** means still open 24 hours (the grace period) past it: shown as the
  red "Amaran: terlalu lewat" badge, listed in the alert panel on the Ketua Bahagian
  dashboard, and notified once per ticket.
- **On Hold** is a status for tickets waiting on something outside IT
  (vendor, parts, the user). It requires a reason, pauses the SLA clock
  (time on hold accumulates in `hold_seconds` and is excluded), drops the
  ticket out of overdue counts, and tells the submitter why. Taking it off
  hold resumes the clock and notifies again.

## Submitter contacts on the dashboard

The admin and Super Admin dashboards show a **Submitter contacts** panel:
recent tickets split into *Not finished* and *Finished* (resolved or closed
in the last 14 days), each with the submitter's e-mail as a compose link
(`mailto_submitter()` in `includes/helpers.php`). For a finished ticket the
message is fully written: "your ticket … has been resolved and verified by
the IT team on …", the resolution notes, and the 30-day reopen reminder, so
the admin only presses Send. For an open ticket only the greeting and
ticket line are filled in. System settings > E-mail delivery > "Compose
e-mails in" decides where the click opens: the PC's default mail app
(`mailto:`), **Gmail on the web** or **Outlook on the web**, both of which
open a new tab with the address, subject and body pre-filled
(`mail_compose_target` setting, `compose_mail_link()`). The same link
appears under the title on every ticket page for admins and PICs.

## Comments on a ticket

Every ticket page has a Comments panel (`includes/comments.php`,
`ticket_comments` table). The submitter, followers and the IT admins post
there; admins can tick **Internal note**, which only Admins and Super Admins
see. A submitter's comment notifies the assignee (or every IT admin if the
ticket is unassigned) plus followers; an admin's comment notifies the
submitter, followers and assignee; an internal note notifies the assignee
only. Comments are audited, bump the ticket's `updated_at`, and are refused
on a merged ticket (comment on the original instead). The submitter's view of
a ticket is kept simple: details, comments and the reopen box. The activity
timeline, service-level clock and summary panels are shown to admins only.

## Vendor stage (With Vendor)

For problems IT cannot fix itself, the assigned admin sets the status to
**With Vendor**, picks the vendor (System settings > Vendors; each system
can name a default vendor that is pre-selected) and records the vendor's own
reference number and the date they promised. Stored in
`tickets.vendor_id` / `vendor_ref` / `vendor_expected` / `vendor_since`;
the time spent with vendors accumulates in `vendor_seconds`. While With
Vendor the SLA clock is paused (`sla_hold_seconds()` includes vendor time,
`sla_vendor_seconds()` reports it separately), the ticket leaves the
overdue counts, and the submitter and followers are notified with the
vendor, reference and expected date. The ticket page shows those details
(the expected date turns red once passed) and gives admins a mailto link to
the vendor contact. Moving the ticket to any other status banks the vendor
time and notifies "back from vendor". Dashboards show a "With vendor" count,
Manage tickets can filter on the status, and the CSV export carries the
vendor, reference and hours with vendor.

## Ticket flow: Admin → Ketua Unit → PIC or vendor → Ketua Unit checks → Ketua Bahagian finishes

1. **User** in any Bahagian submits the ticket. It is auto-triaged and the
   helpdesk Admins are told.
2. **Admin** (Bahagian Teknologi Maklumat) refers it to a **Ketua Unit**
   (status *With Unit Head*, `tickets.unit_head_id`). The list shows the unit
   heads whose unit looks after the ticket's system first, with their open
   counts. Admins do not assign PICs themselves.
3. **Ketua Unit** decides in one *Assigned to* list that shows PICs and vendors
   together: internal, by picking a **PIC** (the ticket moves to In Progress by
   itself), or external, by picking a **vendor** (status With Vendor, priority
   High, SLA clock pauses).
4. **PIC** works it and marks **Resolved**. If the PIC cannot fix it, they pick a
   vendor in the same list; the **vendor** fixes it and sends it back, which
   also lands on Resolved, with the PIC still on the ticket.
5. **Ketua Unit** checks the fix: *Checked — pass to Ketua Bahagian* (status
   **Verified**, `verified_by` / `verified_at`) or *Send back* with a note,
   which returns the ticket to In Progress and tells the PIC.
6. **Ketua Bahagian** (role `superadmin`, the head of Bahagian Teknologi
   Maklumat) finishes a Verified ticket: *Finish and inform the submitter*
   sets **Closed**, writes "Closure confirmed by …", queues the "ticket
   finished" e-mail to the submitter, and the dashboard's *Submitter contacts*
   panel offers a one-click Gmail message for a personal note. Only Verified
   tickets can be finished; a Ketua Unit cannot finish and a Resolved ticket
   that nobody checked is refused.
7. Once a ticket is Verified or Closed, only the Ketua Bahagian can move it;
   the submitter can reopen it within 30 days.

Ketua Unit accounts are created by the Ketua Bahagian on *Manage Ketua Unit*
and, like PICs, tick the systems their unit looks after. The Ketua Unit's own
pages are the dashboard (to decide, in hand, to check) and *Your unit*.
Auto-close is fixed at never.

**Super Admin accounts.** Manage admins lists both Admins and Ketua Bahagian
accounts and has a Role choice when adding or editing. You cannot change your
own role, and the last active Ketua Bahagian can be neither demoted nor
deactivated, so the system can never be left without one.

## Notifications inbox

The bell is a real per-person inbox backed by the `notifications` table, not
a computed count. Each row stores a message type plus JSON parameters and is
rendered with `t()` when displayed, so a Malay-speaking admin and an
English-speaking submitter each read the same event in their own language.

- **Events that notify:** new ticket (department admins), assignment (the
  assignee, and the submitter), priority set, status change, resolution
  notes, reopen (department admins and the assignee), bulk actions, and a
  welcome message for a newly created account. The person performing the
  action is never notified about their own action.
- **Time-based ones** (overdue to department admins, the too-late alert to the
  Ketua Bahagian) are generated by `sync_time_based_notifications()` when an admin
  loads a page, at most every 10 minutes per session, and de-duplicated with
  a key so a ticket only notifies each person once.
- **Bell panel:** unread count, the latest eight (unread highlighted), "Mark
  all read", and "View all notifications". Clicking an item marks it read
  and opens the related ticket.
- **Inbox page** (`notifications.php`): full history with an unread filter,
  pagination and mark-all-read. Read notifications older than 90 days are
  pruned automatically.
- The same table is the natural place to hook e-mail sending later: the
  notification templates in System settings map onto these event types.

## E-mail delivery

Every notification is also e-mailed to its recipient, in that person's
language, and four of the events use the editable templates in System
settings: ticket received (to the submitter), ticket resolved, new account
(the welcome message) and password reset request. Department admins are
also notified in-app when someone asks for a reset.

- **How it sends.** `includes/mail.php` is a small SMTP client with no
  dependencies: EHLO, optional STARTTLS or SSL, optional AUTH LOGIN, one
  multipart message (plain text + HTML). Nothing sends inline: messages go
  into the `mail_queue` table, and up to five are sent on each page load.
  A failure is retried up to three times, then marked failed with the error;
  after a failure the page-load sending backs off for five minutes so a dead
  mail server never slows the site.
- **For reliability**, schedule `cron/send-mail.php` in Windows Task
  Scheduler every few minutes. It clears backlogs and retries after outages
  even when nobody is using the site:

  ```
  C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe C:\laragon\www\eticket\cron\send-mail.php
  ```

- **Configuration** is the `mail` block in `config/config.php`. The defaults
  point at Laragon's Mailpit (port 1025), which catches every message locally;
  read them at http://localhost:8025. For the council mail server set host,
  port, username, password and encryption (`tls` for 587, `ssl` for 465), and
  set `app_url` so links in e-mails use the public address.
- **System settings > E-mail delivery** shows the status and queue counts,
  sends a test message to you, retries failed ones, and lists the last ten
  deliveries. The Super Admin dashboard's health panel shows the same status.

## Duplicate warning and merging

- **Warning on submit.** As a submitter types, `api/similar.php` compares the
  module and description with open tickets in their department from the last
  60 days (shared meaningful words, English or Malay, with a bonus for the
  same module) and shows "Already reported?" under the description. On
  submit the same check runs server-side; if anything matches, the form comes
  back with the matches and two buttons: stop, or "It's different — submit
  anyway". An uploaded screenshot survives that round trip (its path is
  signed so it cannot be tampered with). Matching lives in
  `includes/similar.php`; tune the thresholds there.
- **Merging.** On an open ticket, admins see "Duplicate of another ticket?"
  with the same matches and a one-click "Merge into …", plus a box to type
  any ticket number in their scope. Merging closes the duplicate, sets
  `tickets.merged_into`, writes both timelines and the audit log, and adds
  the duplicate's submitter to `ticket_followers` of the original. Followers
  see the original in My tickets and receive its notifications and e-mails
  from then on. Merged tickets show a "Merged" badge and a banner linking to
  the original; the original lists what was merged into it. A ticket that
  has itself been merged cannot be a merge target.

## Ticket numbering

Tickets are shown and searched by a reference of the form `PPH-PH-0035`: the
department's short code plus a running number that counts up per department
and never resets. Codes live in `departments.code` (LIC, FIN, HR, PWD, CIT);
the counter is `departments.ticket_seq`. The number is issued by
`next_ticket_reference()` inside the same transaction as the insert, with a
row lock so two simultaneous submissions can't collide. The internal
auto-increment id stays as the database key and is what URLs use, but
`ticket.php?id=PPH-PH-0035` also works.

Departments and their codes are managed in System settings > Departments and
ticket codes (Super Admin). When you type a new department's name the system
proposes a code (`propose_department_code()` in `includes/helpers.php`, mirrored
in `assets/js/app.js`): initials of the words for multi-word names ("Jabatan
Perancangan Bandar" -> JPB), the first three letters for a single word
("Kewangan" -> KEW), with a digit appended if the result is taken. You can
overwrite the proposal with an official abbreviation before saving. Codes are
2 to 5 letters or digits, must be unique, and are **locked once the
department's first ticket has been issued**, because references such as
`KEJ-JL-0035` are already in e-mails and on paper.

## Systems, modules and uploads

The submit form has two dropdowns: **System affected** (the enabled rows of
the `systems` table) and **Module** (the `modules` rows of that system,
filled in by JavaScript from `window.MODULES_BY_SYSTEM` and validated again
on the server). Both are maintained in System settings > Systems and
modules: add a system (it starts with a "Umum" module), add modules
under it as chips, switch a system off to hide it from the form, and remove
a system or module only while no ticket refers to it. Tickets store the
names in `tickets.system` / `tickets.module`. Systems have no ticket code;
numbering comes from the department.

Uploads: the **screenshot** field takes PNG, JPG or WebP up to 5 MB and
accepts a paste (Ctrl+V) straight from the clipboard; the **attach a file**
field takes PDF, DOC/DOCX, XLS/XLSX, CSV, TXT, ZIP or MP4 up to 20 MB for
anything heavier. Limits and types are in `config/config.php`
(`max_upload_bytes`, `allowed_mimes`, `max_attachment_bytes`,
`allowed_attachment_mimes`). Both are checked by real MIME type, renamed
randomly, kept across the duplicate-confirmation step with a signed path,
and served from `uploads/` with PHP execution disabled.

## Security policy (fixed)

The council's policy is fixed in `schema.sql` and shown read-only on System
settings > Security policy: minimum password length **12**, session timeout
**15 minutes**, and auto-close **never** (`auto_close_days = 0`), so every
resolved ticket waits for a Super Admin to verify and finish it. Only the
support-model switch on that panel is editable. There is no two-factor
authentication; sign-in uses the staff ID and ePBT password through REST API
MBAS (see Sign-in source above).

## Support model: central helpdesk or per-department

System settings > Security policy has a **Support model** switch
(`support_model` setting, default `central`):

- **Central IT helpdesk** (default). One IT team supports everyone: every
  Admin sees every ticket from every department, can be assigned any ticket,
  receives every "new ticket" / reopen / password-reset notification, and
  manages User accounts in all departments. Bulk
  reassign works across departments, and the duplicate warning and merge
  compare tickets from all departments. Users still belong to their own
  department and ticket numbers keep that department's code (`PPH-PH-0035`), so
  reports and the dashboard still break volume down by department.
- **Per-department IT teams**. Each department's Admins see only their own
  department's tickets and users, and only they are notified about it.

Super Admins see everything in both models. The switch is read through
`is_central_helpdesk()` in `includes/helpers.php`; the functions that
honour it are `ticket_scope()`, `staff_for_department()`,
`department_admin_ids()`, `similar_tickets()`,
`merge_ticket()` and the account scope in `includes/accounts.php`.

## Business rules implemented

- **Scope**: Users see only their own tickets; Admins see their department
  (or everything in the central helpdesk model); Super Admins see everything.
  Enforced in SQL on every page and in the API.
- **Overdue** = past the resolution target of its priority, any status that is
  still open. **Escalated** ("Amaran: terlalu lewat") = still open 24 h past that
  target; such tickets appear in the red alert panel on the Ketua Bahagian
  dashboard and in the bell notifications.
- **Bulk actions** on Manage tickets: reassign (enabled only when every
  selected ticket is in one department, and checked again server-side), mark
  resolved, close. Each writes to every ticket's timeline and one audit entry.
- **Roles** (`users.role`): `user` reports; `admin` is the helpdesk
  coordinator (triage, choose the PIC, merge, user accounts); `pic` is an
  IT technician who sees only tickets assigned to them (`my-queue.php`) and
  may set In Progress, On Hold, With Vendor or Resolved; `vendor` is an
  outside company's login (`users.vendor_id`) that sees only tickets passed
  to that company (`vendor-tickets.php`), can update its reference and
  expected date, leave notes on the IT + vendor channel, and send the
  ticket back to IT as fixed; `superadmin` confirms resolutions and manages
  Admin, PIC (`manage-pics.php`, with the systems each PIC handles in
  `user_systems`) and vendor accounts (`manage-vendor-users.php`).
- **Assignees** are PICs only. `pics_for_ticket()` lists those who handle
  the ticket's system first, then by fewest open tickets. Admins are never
  assigned tickets; the admin dashboard shows "Waiting for a PIC" instead.
- **Comment audiences**: `all`, `it` (internal note) or `vendor` (IT and
  the vendor's account). Vendor accounts always post to the vendor channel.
- **Accounts**: adding one generates a temporary password shown once; the
  person is forced to change it at first sign-in. Deactivation asks for
  confirmation; reactivation is one click. You cannot deactivate yourself.
  There is no self-registration: sign-in is planned to use e-PBT IDs.
- **System settings** drive real behaviour: disabled systems drop out of the
  submit form, the minimum password length is enforced on password
  change, and the session timeout signs idle users out. New departments and
  modules are added there too (see Ticket numbering).
- **Audit log** records sign-ins, ticket changes, account changes, settings
  edits and CSV exports, with the IP address.
- **Uploads** are checked by real MIME type, limited to 5 MB (screenshot) or
  20 MB (attached file), renamed randomly and served from `uploads/` with PHP
  execution disabled.
- CSRF tokens on every form; passwords hashed with `password_hash()`;
  all output escaped.

## Adapting it

- Change departments, modules and templates directly in the database or in
  `schema.sql` before importing.
- To send real e-mail from the notification templates, hook a mailer into the
  places that call `audit()` after ticket submission / resolution.
- Set `'debug' => false` in `config/config.php` before exposing it beyond your
  machine.

## Reports

Two pages under the **Laporan** menu (a hover sub-menu in the sidebar), both with the same
period presets (last 30 days, this month, last month, this year, or any two dates) and a system
filter, counted by the date the ticket was submitted:

- **Laporan tiket** (`reports.php`): Admin, Ketua Unit (their unit's tickets only) and the Ketua
  Bahagian. Key figures, tickets opened per day (per week for periods over 62 days) with
  above-average days in red and open tickets by department, status and priority, the full list of
  every ticket in the period (system and module, where it came from, Ketua Unit, who handled it,
  fixed and closed dates, time to fix with late ones in red), then breakdowns by department,
  system, PIC, Ketua Unit, submitter and module.
- **Laporan pembekal** (`reports-vendor.php`): Admin, the Ketua Bahagian and each vendor for its
  own company's tickets (no other vendor's figures). How many tickets went to a vendor and the
  share of all tickets, still with the vendor, returned, overdue against the expected date, average
  time with the vendor, by vendor and by system, and every vendor ticket with when it was sent and
  by whom, returned and closed. Sent and returned dates come from the ticket history.

Both pages print cleanly and download as **Excel** (one sheet per section, numbers stay numbers)
and **PDF** (A4 landscape, tables wrap and continue with their heading, page numbers in the
footer). The writers are `includes/xlsx.php` (a zip of XML parts, needs PHP's `zip` extension) and
`includes/pdf.php` (standard Helvetica fonts, so text outside Windows-1252 prints as `?`); no
Composer package. `export=1` still returns the old CSV.

## Ketua Bahagian covering the Admin, and PICs reporting problems

- The Ketua Bahagian dashboard has a **Meja Admin** panel listing tickets nobody has referred
  yet; an unreferred ticket shows the Ketua Bahagian the Admin's referral panel (Ketua Unit tiles)
  instead of the Monitor panel. The sidebar's **Lihat sebagai Admin** (`dashboard.php?view=admin`)
  renders the dashboard exactly as the Admin sees it, with a banner and a way back. Acting Ketua
  Bahagian (`is_super()`) get the same.
- A **PIC can submit tickets** like any staff member (Hantar tiket, Tiket saya in their menu and a
  panel on their dashboard). Their queue (`my-queue.php`) stays assigned tickets only; `ticket_scope()`
  for a PIC covers assigned tickets plus the ones they submitted, and they may reopen their own.
- Sidebar sections are **Meja Admin**, **Tiket dan pengguna** and **Pentadbiran sistem**; the four
  account pages sit under one **Akaun** sub-menu (Admin, Ketua Unit, PIC, Pembekal).

## Testing

Two suites, both run against a live site (default `http://localhost`) and both snapshot the
database first and restore it afterwards, so they leave the data exactly as they found it.

- **Smoke test (backend process)**, plain PHP, no dependencies:

  ```
  php tests/smoke/smoke.php
  ```

  Signs in as every role, loads every page and checks for PHP errors, validates the submit
  form, then drives two tickets end to end over HTTP (user → Admin → Ketua Unit → PIC → finished,
  and the vendor path) checking the database, the notifications and the e-mail queue after each
  step, plus authorisation (a vendor or another user cannot open the ticket, a PIC cannot finish
  it), the two report pages with their Excel and PDF downloads, who may open the vendor report,
  the delegation switch and the acting Ketua Bahagian. 112 checks, about a minute.

- **UI test (Playwright)**, drives the installed Microsoft Edge, no browser download:

  ```
  cd tests/ui
  npm install
  npx playwright test            # add --headed to watch, npm run report to open the HTML report
  ```

  Sign-in and language switch, the searchable system picker and form validation, a ticket with
  a screenshot appearing in My tickets, and the two full flows clicked through the real screens
  of each role. Set `ETIKET_BASE_URL` to test another address; `ETIKET_PHP` and
  `ETIKET_MYSQL_BIN` point at PHP and the MySQL client if they are not under `C:\laragon`.
