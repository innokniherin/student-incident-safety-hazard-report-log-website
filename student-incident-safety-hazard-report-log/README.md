# Student Incident, Safety & Hazard Report Log

A database-driven campus safety portal. Students report hazards and incidents; the System Administrator and permitted Moderators assess, assign, resolve and document them.

**Stack:** PHP 8.1+ (PDO), MySQL 5.7+/8 or MariaDB 10.3+, HTML5, CSS3, JavaScript, Bootstrap 5, Bootstrap Icons, Chart.js.
Bootstrap, the icons and Chart.js are bundled in `assets/vendor/`, so the site works **offline** (no CDN needed). The interface font is **Work Sans** (SIL OFL), bundled in `assets/vendor/fonts/worksans/` (Regular, Italic, Bold, Bold Italic), so it also works offline. The look is a glass UI (translucent panels, backdrop blur, soft glows) with a deep-green default and a frosted white light mode, both with grass-green accents; everything is driven by CSS variables at the top of `assets/css/style.css`.

---

## 1. Quick setup (XAMPP / WAMP / MAMP / Laragon)

1. **Copy the folder.** Put the `incident-log` folder inside your web root, e.g. `C:\xampp\htdocs\incident-log` (XAMPP) or `/var/www/html/incident-log` (Linux).
2. **Start Apache and MySQL** from the XAMPP control panel.
3. **Import the database.** Choose one:
   - *phpMyAdmin:* open `http://localhost/phpmyadmin` → **Import** → choose `database/schema.sql` → **Go**.
   - *Command line:* `mysql -u root -p < database/schema.sql`

   The script creates the `incident_log` database, all tables, and the sample data.
   > ⚠️ It **drops and recreates** the five tables (users, campus_locations, incident_reports, report_updates, news), so don't re-run it on a database you want to keep.
4. **Check the DB credentials** in `config/config.php` (defaults are XAMPP's: user `root`, empty password). Change `DB_USER` / `DB_PASS` if yours differ.
5. **Open** `http://localhost/incident-log/` and log in.

### No Apache? Use PHP's built-in server
```bash
mysql -u root -p < database/schema.sql
cd incident-log
php -S localhost:8080 router.php
# open http://localhost:8080
```
DB settings can also be supplied as environment variables: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.

### Required PHP extensions
`pdo_mysql`, `mbstring`, `fileinfo` (all enabled by default in XAMPP).

---

## 2. Demo accounts (sample data)

| Role | Email | Password |
|---|---|---|
| System Administrator | `admin@university.edu.ph` | `Admin@123` | - Jacob John A. Ferrer Jr.
| Moderator (limited permissions) | `sirtopet_26@university.edu.ph` | `Admin123@` | - Christopher Gurat
| Student | `ashil_24@university.edu.ph` | `Student@123` | - Ashlye Carolino
| Student | `jopitos_26@university.edu.ph` | `Student@123` | - John Patrick Mangabat
| Student | `rjay_25@student.university.edu` | `Student@123` | - Rhocel Joy Guiner

Sample data: 10 campus locations, 29 incident reports across all severities/statuses (Jan-Nov 2026), and 123 history entries. **Change the admin passwords before any real use.**

---

## 3. Roles and permissions (RBAC)

There are exactly three roles. Access is enforced on the server for every page, form and AJAX endpoint (direct URLs and crafted requests are refused), and the menus and buttons a role may not use are hidden.

| Role | What it is |
|---|---|
| **System Administrator** | Full control of everything: all features, all files, user accounts, roles and moderator permissions. The only role that can open **User Management** and change the author photo. Always holds every permission. |
| **Moderator** (formerly Administrator) | Limited access: only the permissions the System Administrator ticks for that account (below). Cannot open User Management, cannot change roles or permissions (including their own), cannot touch system-wide settings. |
| **Student** | Student features only: submit reports, follow and (while *Reported*) edit/delete their **own** reports, comment on them, read News/Locations/About/Author, edit their own profile. |

**Moderator permissions** (set per account in User Management → Add / Edit user):

| Permission | Allows |
|---|---|
| View all reports | See every report, the dashboard analytics for all reports and report details |
| Assess & manage reports | Assign, change status, post updates on any report (and be chosen as assignee) |
| Edit / delete reports | Edit or delete any report at any stage |
| Manage locations | Add, edit, delete campus locations |
| Manage news | Post, edit, pin, delete news; see drafts |
| View logs & history | Activity log and complete incident history for all reports, with exports |
| Moderate comments | Delete comments in Report Updates |
| View uploaded files | See and download evidence photos of any report (Files page) |

Anything that works on reports automatically includes *View all reports*. A Moderator with no permissions behaves like a student (own reports only).

| Feature | Student | Moderator | System Administrator |
|---|---|---|---|
| Register / log in, edit own profile and password, profile picture, delete own account | ✔ | ✔ | ✔ |
| Read News, Locations, About, Author | ✔ | ✔ | ✔ |
| Submit reports (with photo) | ✔ | ✔ | ✔ |
| View reports, dashboard, logs | own only | all, if permitted | all |
| Edit / delete reports | own, only while *Reported* | any, if permitted | any |
| Assign / change status / comment on any report | – | if permitted | ✔ |
| News and Locations management | – | if permitted | ✔ |
| Files page: view / download uploaded photos | own (inside own reports) | if permitted (view, download) | ✔ view, download, **upload, replace, delete** |
| User Management, roles and permissions | – | – | ✔ |
| Author photo | – | – | ✔ |

**Files:** nothing in `uploads/` is reachable by URL any more. Every picture is delivered by `file.php`, which checks who is asking (the report's owner, a System Administrator, or a Moderator with *View uploaded files*; profile pictures and the author photo are visible to any signed-in user). Evidence files of other students are refused with 403 for everyone else. Apache users are protected by `uploads/.htaccess`; with PHP's built-in server start it with `router.php` (see above).

**Upgrading an existing database:** just open any page, the app converts the old `admin` role automatically (each existing admin becomes a Moderator with all permissions; `admin@university.edu`, or else the oldest one, becomes System Administrator). `database/migrate_roles.sql` does the same by hand in phpMyAdmin.

## 4. Project structure

```
incident-log/
├── index.php                 → redirects to login or dashboard
├── login.php / register.php / logout.php
├── dashboard.php             → greeting, hero trend chart (Chart.js), severity/status/location bars, stat tiles with sparklines (live DB data)
├── submit_report.php         → full report form
├── reports.php               → All Incident Reports: search, pills, filters, pagination
├── report_actions.php        → POST handler: create / update / delete / manage / comment
├── report_detail.php         → modal fragment: details + progress tracker
├── report_timeline.php       → modal fragment: incident timeline
├── report_edit_form.php      → modal fragment: edit form
├── report_manage_form.php    → modal fragment (needs "Assess & manage reports"): assign + status + comment
├── print_report.php          → printable single incident report
├── locations.php / location_view.php   → Campus Locations CRUD + location details
├── updates.php               → Report Updates feed + post update / comment
├── logs.php                  → Logs and History (activity log + incident history, CSV, print)
├── users.php                 → User Management, roles and moderator permissions (System Administrator only)
├── files.php                 → Files: uploaded photos (view/download; sysadmin upload/replace/delete)
├── file.php                  → authenticated delivery of every uploaded file
├── router.php                → router for php -S (blocks uploads/, includes/, config/, database/)
├── profile.php               → My profile: picture (upload/remove), details, change password, delete own account
├── assets/media/intro.mp4|webm → login intro video (your words animation); assets/js/intro.js plays it, then the animated title
├── news.php                  → News: read, search/filter; System Administrator / permitted Moderators post, edit, pin, draft, delete
├── reset_password.php        → command-line password recovery (cannot run from a browser)
├── about.php / author.php    → About, Purpose & Objectives, Author & Contact
├── config/config.php         → DB credentials, upload limits, author details
├── includes/
│   ├── bootstrap.php         → session, PDO, CSRF, auth guards, validation, helpers
│   ├── header.php / footer.php  → layout, sidebar, shared modals
│   ├── schema_extra.php      → News table + avatar column, applied automatically to older databases
│   └── forms.php             → reusable report form
├── database/schema.sql       → tables + constraints + sample data
├── database/restore_passwords.sql, migrate_news_avatar.sql → recovery / optional manual upgrade
├── assets/ (css, js incl. theme.js + app.js, vendor)
└── uploads/                  → evidence photos (script execution blocked)
```

### Database (`database/schema.sql`)

| Table | Purpose | Key relationships |
|---|---|---|
| `users` | System Administrator, Moderator and Student accounts (`role`, moderator `permissions`, bcrypt hashes, `avatar_path`) | – |
| `campus_locations` | buildings, zones and known exact spots | – |
| `incident_reports` | every report | `location_id → campus_locations`, `reporter_id → users`, `assigned_to → users` |
| `report_updates` | status changes, assignments, comments, edits | `report_id → incident_reports` (cascade), `user_id → users` |
| `news` | announcements, safety alerts, advisories (published / draft, pinned) | `author_id → users` (set null on delete) |

Includes primary/foreign keys, unique keys (email, student ID, report code, building name), ENUM-constrained severity/status/role, `CHECK` constraints, indexes on common filters, and `created_at`/`updated_at` timestamps.

---

## 5. Security notes

- Passwords hashed with `password_hash()` (bcrypt); strength rule: 8+ characters with letters and numbers.
- All SQL uses PDO prepared statements; all output is HTML-escaped.
- CSRF token on every POST form; session ID regenerated on login; HttpOnly + SameSite cookies.
- Login lockout: 5 failed attempts lock the session for 5 minutes (`config/config.php`).
- Role checks are enforced on the **server** for every page, fragment and action (students cannot reach other people's reports by changing an ID).
- Photo uploads: MIME + image-content check, 3 MB limit, random file names, and `uploads/` is private (`.htaccess` denies direct access; files are served by `file.php` after an access check).
- CSV export neutralises spreadsheet-formula injection.
- `config/`, `includes/` and `database/` ship with `.htaccess` files denying direct web access (Apache). On Nginx, add equivalent `deny all` rules.

### Design decisions worth knowing
- **Deleting a report** also deletes its history (foreign-key cascade). For an audit trail, staff can instead leave the report in place and set it to *Closed*.
- **Deleting a user** who has submitted reports is allowed for the System Administrator: the confirmation says how many reports go with them, and the user, their reports, history and photos are removed together in one transaction (all or nothing). Setting the account to *inactive* keeps the records. A **location with reports** still can't be deleted; set it to *inactive* instead.
- **Resolved** on the dashboard = status *Closed*; **Pending** = status *Reported*; **Under Assessment** = status *Assessed*.
- System Administrators and permitted Moderators may move a report to any status (including re-opening a closed one); every change is logged.

---

## 6. Customising

- **Author / contact page:** edit the `AUTHOR_*` constants in `config/config.php`.
- **Colours / theme:** CSS variables at the top of `assets/css/style.css`. The UI is a dark management dashboard by default; the sun/moon button in the top bar switches to light (remembered in `localStorage`). Printed reports always use a light sheet.
- **Sidebar pill:** the gliding highlight is plain CSS transitions driven by `assets/js/app.js` (no animation library). It remembers the previous page's item so it glides across page loads; it is skipped when the browser asks for reduced motion.
- **Zone types:** `ZONE_TYPES` in `includes/bootstrap.php` (also the ENUM in `schema.sql`).

## 7. Troubleshooting

**Can't log in?** Run `database/restore_passwords.sql` in phpMyAdmin (restores the demo passwords) or, from the command line, `php reset_password.php --demo`. After 5 wrong attempts the login is locked for 5 minutes; clear the site's cookies or wait.

**Intro animation:** plays once per browser tab on the login page (Skip button, Esc or Enter skips it; `login.php?intro=1` replays it). To change the words video, replace `assets/media/intro.mp4` (and `intro.webm`).

**Author photo:** log in as the System Administrator, open Author and use *Add photo*; it is shown as a rounded square.

**Upgrading an older copy?** Nothing to do: the first page you open adds the News table and the profile-picture column automatically. `database/migrate_news_avatar.sql` does the same by hand if you prefer.


| Problem | Fix |
|---|---|
| "Cannot connect to the database" | Start MySQL, check `config/config.php`, make sure you imported `schema.sql`. |
| Blank page / 500 error | Use PHP 8.1 or newer; enable `pdo_mysql`, `mbstring`, `fileinfo`. |
| Photo upload fails | Ensure `uploads/` is writable by the web server; check `upload_max_filesize` ≥ 3M in `php.ini`. |
| Locked out after failed logins | Wait 5 minutes or clear the browser cookies. |

## UI/UX refinement notes (v3)

- **PDF output** – `Print List` (All Incident Reports), `Print` (Logs and History), and the per-report print links now download a real PDF generated on the server by `includes/pdf.php` (pure PHP, no Composer, no extensions beyond `mbstring` or `iconv`). Lists export *every* record that matches the current filters (up to 5,000), not just the visible page. Single reports use `print_report.php?id=N&pdf=1`; JPEG evidence photos are embedded. The old browser-print page remains available via "Browser print".
- **Pagination** – `includes/pager.php` (`render_pager()`) renders the new « 1 2 3 » control. It sits left of the counter on All Incident Reports and Logs, and under the Update Feed.
- **Logout** – `logout.php` first destroys the session (clears data, expires the cookie, `session_destroy()`), then shows the goodbye animation and forwards to `login.php`. Works for both students and administrators.
- **Clock chip** – time, weekday and `MM/DD/YY` come from the device clock (`assets/js/app.js`).
- **Tables** – every `.table-modern` gets zebra rows, soft headers and a calm hover; on phones rows turn into labelled cards (labels are copied from the headings by `app.js`).
- **Cursor / hover** – the green cursor is kept but sized like the standard Windows pointer; spotlight, glow and lift hover effects were replaced by gentle tints. `assets/js/fx.js` was removed because it only powered the spotlight.
- All styling for this round is the last block in `assets/css/style.css` ("REFINEMENT v3"), so it can be tuned or removed in one place.
