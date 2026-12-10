# Guide to Explaining the eTiket System

This guide helps you present eTiket to a supervisor, colleagues or an
evaluation panel. It follows an order that is easy to follow: start with the
problem, then the roles, then the life of a ticket, then the supporting
features, and finally a demo. Each section has **what to say**, **what to
show** and **questions you may be asked**.

Estimated time: 20 to 30 minutes including the demo. If time is short, use
sections 1, 2, 4, 5 and 11 only.

Demo accounts (the password for all of them is `password`):

| Role | Username | Who |
|---|---|---|
| User | `user` (or staff ID `10234`) | Aiman Hakim, Bahagian Pengurusan Harta, Jabatan Penilaian dan Pengurusan Harta |
| Admin | `admin` | Liliwaty binti Sulaiman, Pembantu Tadbir, Unit Pentadbiran BTM (also `halimah.ibrahim`, `azizi.aziz`) |
| Ketua Unit | `ketuaunit` | Azani Hafizi bin Abdul Rahim, Ketua Unit Sistem dan Aplikasi (Norzawani bin Jusoh, Unit Infrastruktur dan Keselamatan ICT, is `norzawani.jusoh`) |
| PIC | `pic` | Muhammad Syakir bin Mohd Sukor, Penolong Pegawai Teknologi Maklumat (the other six PICs are the rest of the BTM staff list) |
| Vendor | `vendor` | Farhan Zaki, Pembekal ePBT Sdn Bhd (demo) |
| Ketua Bahagian | `superadmin` | Muhammad Anas bin Abd Rahim, Ketua Bahagian Teknologi Maklumat |

Before presenting, re-import `schema.sql` through phpMyAdmin so the demo data
is back to its starting state, and make sure Mailpit is running at
`http://localhost:8025` so you can show the e-mails.

---

## 1. Opening: the problem being solved

**What to say**

"Until now, IT complaints at the council came in by phone, WhatsApp or
e-mail. There was no central record, no reference number, and no way to know
how long a complaint had been waiting. When two people reported the same
problem, both were handled separately. When an IT staff member went on
leave, anything sent to them got stuck.

eTiket is an internal IT service-management system for the council. Every
problem becomes a numbered ticket with a priority, an owner, a time target,
and a full record of every change. It is built with PHP and MySQL, with no
external framework, and runs on the council's own server, so no data leaves
the council network."

**What to show**

The login page only. Point out the EN / BM language switch in the corner and
mention that the whole system exists in both languages and each person
chooses their own.

**Questions you may be asked**

- *Does it need the internet?* No. It runs entirely on the internal network.
  Only outgoing e-mail needs the council's mail server.
- *What does the licence cost?* Nothing. All the code belongs to the council.

---

## 2. Three roles and the central helpdesk model

**What to say**

"There are three roles. One login page for everyone; the account's role
decides what is seen.

**Users** are any council staff. They submit tickets, track their own
tickets, and reopen a ticket if the problem comes back. They do not set
priorities and cannot see other people's tickets.

**Admins** are the helpdesk coordinators. They triage, set the priority,
pick an available PIC (the list shows who handles that system and how many
tickets each already has), merge duplicates, and manage user accounts.

**PICs** are the IT technicians. Each sees only their own queue and works
the ticket: In Progress, On Hold, With Vendor, Resolved.

**Vendors** are outside companies with their own login. They see only the
tickets passed to their company, update their reference and expected date,
talk to IT on a channel the submitter does not see, and send the ticket back
when fixed.

**Ketua Unit** are the unit heads inside Bahagian Teknologi Maklumat. The
Admin refers each ticket to a Ketua Unit, who decides whether a PIC fixes it
or a vendor is needed, and who checks the fix when it comes back.

**Ketua Bahagian** is the head of Bahagian Teknologi Maklumat (the account
role is still called Ketua Bahagian). They finish every checked ticket and
inform the submitter, manage admin and Ketua Unit accounts, and control
system settings. There can be more than one, for example the head and a
deputy, so leave never blocks a ticket.

The system runs as a **central IT helpdesk**. That means all admins are one
IT team that sees tickets from every department. A Pengurusan Harta staff member
with an iHadir problem does not need to know who looks after that system;
the ticket reaches the whole IT team and whoever is suitable picks it up. If
one day a large department gets its own IT staff, there is a switch in
System settings to change to a per-department model, where admins see only
their own department."

**What to show**

Sign in as `user`, show the short sidebar (Dashboard, Submit ticket, My
tickets). Sign out, sign in as `superadmin`, show the full sidebar with the
gold "System administration" section. Say: "Gold only appears for things
that affect the whole council."

**Questions you may be asked**

- *Why not give each department its own admin?* Because these systems are
  built and maintained by the IT department. The central model avoids
  tickets getting stuck in a department that cannot fix them.
- *Can users be assigned work?* No. Only admins can receive assignments.
  Users report and track.

---

## 3. Accounts: who creates them

**What to say**

"Nobody registers themselves. The chain is: the database creates the first
Ketua Bahagian, Ketua Bahagian create Admin, PIC and vendor accounts, and Admins
create user accounts. Every new account gets a temporary password that is
shown once to the creator and sent by e-mail; the person is forced to change
it at first sign-in.

Sign-in is planned to use staff e-PBT IDs, so there is no self-service
registration and nothing for staff to fill in: once the e-PBT integration
is connected, a person signs in with the ID they already have."

**What to show**

1. Sign in as `superadmin`. Open Manage PICs and show the systems each PIC
   handles. Open Vendor accounts and show that each is tied to a vendor
   company.
2. Open Manage users, click Add user, and show the temporary-password notice
   that appears after creating one.

**Questions you may be asked**

- *How does a new staff member get in?* Today an Admin creates the account
  during onboarding. Once e-PBT sign-in is connected, their existing ID
  works on the first day.
- *Is it safe to send a temporary password by e-mail?* It goes to an
  official work address and the system forces a change at first sign-in.

---

## 4. The life of a ticket, from submission to closure

**What to say**

"A ticket has two separate axes: **priority** and **status**.

Priority starts empty, called Needs triage. Users do not choose their own
priority. They pick the system and the module from lists and describe the
problem. The admin decides High, Medium or Low after reading the ticket.

Status moves: Open, With Unit Head, In Progress, On Hold or With Vendor if
needed, Resolved, Verified, and Closed. The PIC or vendor takes it to
Resolved, the Ketua Unit checks it (Verified), and only the Ketua Bahagian
finishes it. That gives two checkpoints before a ticket counts as done.

Ticket numbers use the submitter's department code and a running number,
for example `PPH-PH-0035` means the 35th ticket from Bahagian Pengurusan Harta, Jabatan Penilaian dan Pengurusan Harta.
The code is proposed by the system when a new department is added, can be
changed until the first ticket is issued, and is then locked so references
already printed stay valid."

Step by step:

1. **The user submits.** System and module from two dropdowns, the
   description, an optional screenshot (pasted with Ctrl+V or chosen), and
   an optional file for anything heavier. While typing, the system warns if
   a similar ticket exists (section 5).
2. **The system processes it in one transaction.** The number is issued
   under a row lock so two simultaneous submissions cannot collide. IT
   admins are told by bell and e-mail. The submitter gets a confirmation
   e-mail.
3. **Auto-triage, then the admin refers.** At submission the keyword
   rules read the problem description and set High, Medium or Low (Medium if
   nothing matches) and the SLA clock starts. The admin's job is to refer the
   ticket to a Ketua Unit; the list shows whose unit looks after that system
   and how many tickets each holds.
4. **The Ketua Unit decides.** The "Assigned to" list shows PICs and vendors
   together. Internal: pick a PIC, and the ticket moves to In Progress.
   External: pick the vendor and enter the vendor's reference number and
   promised date; the ticket goes **With Vendor**, priority becomes High, the
   SLA clock pauses and the user is told who has it. A PIC who cannot fix a
   ticket picks a vendor in the same list.
5. **The PIC or vendor fixes it.** The PIC writes resolution notes and marks
   Resolved; if the PIC cannot fix it, they pass it to the vendor, who sends
   it back when done. Either way the ticket lands on Resolved and the Ketua
   Unit is told.
6. **The Ketua Unit checks.** "Check the fix" on the dashboard or the ticket
   page: "Checked — pass to Ketua Bahagian" (status Verified), or Send back
   with a note, which returns the ticket to the PIC.
7. **The Ketua Bahagian finishes.** The "To finish" panel lists checked
   tickets. One click "Finish and inform the submitter": the ticket is
   Closed, the submitter gets the e-mail, and the Submitter contacts panel
   offers a one-click Gmail message for a personal note.
8. **Both sides can comment.** The ticket page has a Comments panel: the
   user asks or adds details, the admin replies, and each side is notified
   by bell and e-mail. Admins can also leave an internal note the user does
   not see. Say: "No more chasing by phone; the conversation is on the
   ticket."
9. **The user can reopen** within 30 days if the problem comes back. The
   ticket returns to the admins with the user's reason.

**What to show**

Sign in as `user`, choose system "SISTEM EPBT" and module
"Sewaan", and describe "Rental invoice cannot be generated, the
page freezes". Watch
the similar-ticket warning appear (PPH-PH-0001 has the same problem). Choose
"It's different, submit anyway". Show the new number `PPH-PH-0002`.

Sign in as `admin`, open that ticket and refer it to Ketua Unit Azani Hafizi.
Sign in as `ketuaunit`, assign PIC Syakir. Sign in as `pic`, write notes and
mark Resolved. Back as `ketuaunit`, "Checked — pass to Ketua Bahagian". As
`superadmin`, "Finish and inform the submitter", then show the e-mail in
Mailpit and the Gmail link on the dashboard.

**Questions you may be asked**

- *Why can't the PIC close tickets themselves?* Two independent checks: the
  Ketua Unit confirms the fix is real, the Ketua Bahagian confirms the
  submitter is informed. It also gives management a picture of each unit's
  quality of work.
- *What if the Ketua Bahagian never finishes?* The ticket stays in the "To
  finish" panel and the reminder bell; a deputy with the same role can
  finish it.

---

## 5. Similar-ticket detection and merging

This is the section to explain most carefully, because it is the one people
most often ask "how does the system know?" about.

**What to say**

"The system compares two things: the **system and module** chosen and the **meaningful
words** in the description and steps.

First, the text is split into words. Words shorter than three letters are
dropped. About a hundred filler words in Malay and English are also dropped:
'tidak', 'boleh', 'sistem', 'masalah', 'the', 'cannot', 'error' and so on.
This matters; without it, almost every ticket would look similar because
they all contain 'cannot'.

Second, the system looks at tickets still open from the last 60 days. In the
central model that means tickets from every department, because the same
network failure gets reported by Pengurusan Harta and Kewangan at the same time.

Third, each candidate ticket is scored: one point for every meaningful word
in common, and two extra points if the system and module are the same. A
ticket counts as similar if the module is the same and at least one word
matches, or if three or more words match even when the module differs. The second rule
catches people who name the module differently but describe the same
failure.

The warning appears in three places. While the user types, an 'Already
reported?' list appears under the description with the matching words. When
they press Submit, the same check runs on the server and the form comes back
with two buttons: 'It's the same problem, don't submit' or 'It's different,
submit anyway'. Nothing is created until they choose. And on the ticket
page, admins see a 'Duplicate of another ticket?' panel with a Merge option.

Merging never deletes anything. The duplicate is closed and marked Merged
with a link to the original. The duplicate's submitter becomes a follower of
the original, so every update to the original reaches both people, and they
can open the original from their own My tickets list."

**What to show**

Use the `PPH-PH-0002` ticket just submitted. As `admin`, open it, show the
"Duplicate of another ticket?" panel listing PPH-PH-0001 with the shared words.
Click "Merge into PPH-PH-0001", confirm. Show the banner on PPH-PH-0002 and the
"Merged into this ticket" list on PPH-PH-0001. Sign in as `user` and show that
PPH-PH-0001 now appears in My tickets as a followed ticket.

**Questions you may be asked**

- *What if the system is wrong and they really are different?* The warning
  is only a warning. The user can submit anyway, and the admin is never
  obliged to merge.
- *Can the thresholds be changed?* Yes, those two rules are the only things
  to adjust, in the code in `includes/similar.php`. They can be moved into
  System settings if needed.

---

## 6. Priority and keyword suggestions

**What to say**

"Users are not trusted to choose their own priority, because everyone
thinks their own problem is the most important. Instead the system sets it
automatically from keywords, and the PIC corrects it if needed after reading
the problem.

The suggestion comes from a keyword list in System settings, in both
languages. For example 'seluruh pejabat' or 'cannot log in' suggest High;
'slow' suggests Medium. Whole words only, any case. If nothing matches,
the ticket is Medium.

The audit log records any later change alongside what the rules had set, so
after a few months the council can see whether the keyword list needs
improving. Ketua Bahagian can
add, disable or delete keywords without touching code."

**What to show**

As `superadmin`, System settings, Priority keywords panel. Add a new
keyword, for example "counter" with High. Go back to a ticket needing triage
and click "Run suggestions again".

---

## 7. Service-level targets, On Hold, Overdue and Escalated

**What to say**

"Each priority has two targets in hours, set by the Ketua Bahagian: a response
target, which is when work must start, and a resolution target. The
defaults are High 4 and 24 hours, Medium 8 and 72 hours, Low 24 and 120
hours.

The clock starts when the admin sets the priority, not when the ticket is
submitted, so a slow triage does not punish the admin who picks up the
ticket. But slow triage still shows in the reports.

If an admin has to wait for a vendor or spare parts, they put the ticket On
Hold with a reason that must be filled in. The clock stops. When work
resumes, the clock runs again and the time on hold is recorded.

A ticket past its resolution target is marked Overdue with a red badge in
every list, and the admins are told. If it goes past the target by an extra
grace period, 24 hours by default, it is flagged "Amaran: terlalu lewat": it appears
in the red alert panel on the Ketua Bahagian dashboard and the Ketua Bahagian is told. These
notifications are generated only once per ticket and person, so there is no
flood of bells."

**What to show**

The ticket page, Service level panel. Change status to On Hold, show the
reason box that appears, save, show the panel change to "Paused". The
`superadmin` dashboard, the too-late alert panel.

---

## 8. Notifications and e-mail

**What to say**

"Every event produces one notification per recipient and one e-mail per
recipient. The person who did the action does not get a notification about
their own action.

The notification text is built from a type and parameters when it is
displayed, not when it is created. That is why a user who switches language
today sees old notifications in the new language.

E-mails are queued in the database and sent a few at a time on each page
load, or by a scheduled script. If the mail server is down, the website does
not slow down; the system backs off for five minutes and retries. Four
e-mails use templates that the Ketua Bahagian can edit: ticket received, ticket
resolved, new account, and password reset request."

**What to show**

The bell in the top bar with the unread count. The Notifications page with
the "Unread only" filter. Mailpit with the list of e-mails in both
languages. System settings, E-mail delivery panel, the "Send test e-mail to
me" button.

---

## 9. System settings

**What to say**

"All settings are on one page, for Ketua Bahagian only, and every change is
audited. None of them needs a programmer."

List the panels in page order:

1. **Modules**: the systems that can be reported. Add a new name, switch on
   or off, remove if no ticket refers to it.
2. **Security policy**: fixed by council policy and shown read-only
   (12-character passwords, 15-minute sessions, no auto-close so every
   ticket is verified by a Ketua Bahagian); only the support model (central or
   per-department) is editable.
3. **Departments and ticket codes**: add a department; the code is proposed
   automatically from the name, for example "Jabatan Perancangan Bandar"
   becomes JPB, and can be changed until the first ticket is issued.
4. **Service-level targets**: hours per priority.
6. **Priority keywords**.
7. **E-mail delivery**: status, queue, test, retry.
8. **Notification templates**.

**What to show**

The Departments and ticket codes panel. Type "Jabatan Perancangan Bandar"
and show the code JPB appearing live with the preview "JPB-0001". Change it
to "PLAN" to show it can be overridden. Do not save if you want the demo
data to stay clean.

---

## 10. Security and the audit log

**What to say**

"Every meaningful action writes one audit row: who, what, the target, the
department, the IP address and the time. Sign-ins and sign-outs, every
ticket change, every account change, every setting, every export. The Super
Admin can search it and export it to CSV.

Technically: CSRF tokens on every form, passwords stored as hashes, all
output escaped against cross-site scripting, every database query scoped by
role inside the SQL itself, uploads checked by real file type and never
executable, and the configuration folder protected from web access."

**What to show**

The Audit log page as `superadmin`. Search "Approved" to show the account
approval from earlier.

---

## 11. Full demo script (12 minutes)

If you want one continuous story instead of section by section, follow this
order. Each step is one screen.

1. **Login page.** Show the language switch and the five demo accounts.
2. **Sign in as `superadmin`.** Open Manage PICs: the technicians and the
   systems each handles. Open Vendor accounts.
3. **Mailpit.** Keep it open in a second tab for the e-mails that follow.
4. **Sign out.**
5. **Sign in as `user`.** Submit a ticket for SISTEM EPBT, module
   Sewaan. Show
   the similar-ticket warning while typing. Submit anyway. Number
   `PPH-PH-0002`.
6. **Sign in as `admin`.** Dashboard shows the ticket waiting for a Ketua
   Unit. Open PPH-PH-0002, show the duplicate panel, merge into PPH-PH-0001. Open
   PPH-PH-0001 and refer it to Ketua Unit Azani Hafizi.
7. **Sign in as `ketuaunit`.** Dashboard shows PPH-PH-0001 to decide and
   KEW-AKN-0001 to check (PIC Suhairi already fixed it). Assign PIC Suhairi to
   PPH-PH-0001, then "Checked — pass to Ketua Bahagian" on KEW-AKN-0001.
8. **Sign in as `superadmin`.** The "To finish" panel shows KEW-AKN-0001. Click
   "Finish and inform the submitter". Show the e-mail in Mailpit.
9. **Sign in as `user`.** My tickets shows PPH-PH-0001 Closed with the "Problem
   not fixed?" option to reopen.
10. **Sign in as `superadmin`.** The audit log shows the whole story from
    top to bottom. Finish on System settings as proof that nothing needs a
    programmer.

---

## 12. Hard questions and their answers

**"Why not use existing software like Jira or Freshdesk?"**
Recurring licence costs, data stored abroad, and features far beyond what
the council needs. eTiket is built specifically around the council's
process, in Malay, and can be changed by the IT team itself.

**"What if the server fails?"**
The system depends only on PHP and MySQL. A normal database backup restores
everything. The `schema.sql` file recreates the structure from nothing in
seconds.

**"Can it grow to other departments or other systems?"**
Departments and modules are added from System settings without code. Ticket
codes are proposed automatically.

**"Will users actually use it?"**
No training is needed: one form with five fields, in their language, with a
warning if the problem is already reported. And they get an e-mail on every
change, so they do not need to sign in to know the status.

**"How do we know the IT team is performing?"**
The ticket report and the vendor report with Excel and PDF downloads, the per-ticket list with time to fix, the tickets-per-day chart with spike
explanations, and the audit log that records suggested versus chosen
priorities.

**"What is missing?"**
Answer honestly. There is no two-factor authentication; sign-in will use
e-PBT IDs once that integration is done. There is no mobile app, but the
website works on a phone. There is no Active Directory integration yet;
accounts are managed inside the system.

---

## 12a. Reports, the Admin's desk and PICs

**What to say**

"The Laporan menu has two pages. The ticket report, for Admin, Ketua Unit and the Ketua
Bahagian: key figures, tickets opened per day, where the tickets stand, every ticket of the period
in one list, and breakdowns by department, system, PIC, Ketua Unit, submitter and module. The
vendor report, for Admin, the Ketua Bahagian and each vendor for its own company: every ticket
passed to a vendor, when it went out and who sent it, when it came back, time with the vendor,
and the ones overdue against the expected date. Both download as Excel and PDF, or print, and the
generators are built into the system with no extra software.

The Ketua Bahagian can also cover the Admin's desk: unreferred tickets appear on their dashboard
with the same referral panel the Admin uses, and 'View as Admin' shows the dashboard exactly as
the Admin sees it. A PIC can submit a ticket like any staff member; it lands in My tickets, not in
their queue."

**What to show**

The ticket report, switch the period to This year, click Download PDF. The vendor report as
`vendor`. The `superadmin` dashboard, the Admin's desk panel, then View as Admin.

---

## 13. Closing

**What to say**

"In short: every complaint becomes a numbered ticket that cannot get lost.
The IT team sees everything in one place, with suggested priorities, clear
time targets, and warnings before anything slips. The head of IT confirms
every resolution. Users always know the status of their complaint. And
everything is recorded.

The system is ready for a trial in one department, and can be extended to
the whole council from System settings alone."

Then open the floor for questions. Keep Mailpit and the Audit log open in
separate tabs; most questions can be answered by showing one of them.
