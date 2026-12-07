<div align="center">

# 🛡️ Campus Safety Log

### *See something? Log it. Track it. Close it.*

**Student Incident, Safety & Hazard Report Log**
A campus safety portal where a cracked stairwell becomes a tracked, assigned and *resolved* case, with a paper trail every step of the way.

![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%7C%208-4479A1?logo=mysql&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-10.3%2B-003545?logo=mariadb&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3?logo=bootstrap&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-bundled-FF6384?logo=chartdotjs&logoColor=white)
![Offline](https://img.shields.io/badge/works-100%25%20offline-2ea44f)
![Composer](https://img.shields.io/badge/Composer-not%20needed-lightgrey)

</div>

---

## 🌱 The idea

Every campus has them: the flickering light on the 2nd floor, the wet floor nobody mopped, the gate that never quite closes. Most get mentioned in hallway chatter and forgotten.

**Campus Safety Log** gives each of those problems a home. A student reports it in under a minute. Staff assess it, assign it, act on it and close it. Everyone can watch it move.

```
   👩‍🎓 Student reports        🧑‍💼 Staff assess          🔧 Action taken           ✅ Closed
 ┌──────────────────┐     ┌──────────────────┐     ┌──────────────────┐     ┌──────────────────┐
 │  REPORTED        │ ──▶ │  ASSESSED        │ ──▶ │  ACTION TAKEN    │ ──▶ │  CLOSED          │
 │  "Spill, Lab 2"  │     │  severity + owner│     │  fix in progress │     │  logged forever  │
 └──────────────────┘     └──────────────────┘     └──────────────────┘     └──────────────────┘
         📸 photo evidence · 💬 comments · 🕓 full timeline at every stage
```

---

## ✨ What you get

| | |
|---|---|
| 📝 **Quick reporting** | Title, severity (Low / Medium / High), location, exact spot, date/time and an evidence photo |
| 🚦 **A real workflow** | Four statuses, assignment to staff, comments and a progress tracker on every report |
| 📊 **Live dashboard** | Trend chart, severity / status / location breakdowns and stat tiles with sparklines |
| 🔍 **Find anything** | Search, filters and pagination across every report |
| 📄 **Exports, no libraries** | PDF and Word (`.docx`) written in pure PHP, CSV for logs, and printable single reports |
| 🗺️ **Campus Locations** | Buildings, zones and known exact spots |
| 📰 **News & advisories** | Pinned safety alerts, drafts and announcements |
| 🕵️ **Logs & History** | Activity log plus complete incident history, with exports |
| 🔐 **Role-based access** | Three roles, with a permission switchboard for each Moderator |
| 🌗 **Glass UI** | Deep-green dark mode, frosted light mode, animated login intro, phone-friendly tables |

---

## 🚀 Get it running in 5 steps

**1. Drop the folder** into your web root (`htdocs/` for XAMPP, `/var/www/html/` on Linux).
**2. Start Apache + MySQL.**
**3. Import the database:**

```bash
mysql -u root -p < database/schema.sql
```
…or use phpMyAdmin → **Import** → `database/schema.sql`.

> ⚠️ **Heads up:** `schema.sql` *drops and recreates* all five tables (`users`, `campus_locations`, `incident_reports`, `report_updates`, `news`). Run it on a database you want to keep and you'll lose it.

**4. Check `config/config.php`.** Defaults are XAMPP's: user `root`, empty password.
**5. Visit** `http://localhost/student-incident-safety-hazard-report-log/` and sign in. 🎉

<details>
<summary><b>🧪 No Apache? Use PHP's built-in server</b></summary>

```bash
mysql -u root -p < database/schema.sql
php -S localhost:8080 router.php
# → http://localhost:8080
```
Always include `router.php`. It keeps `uploads/`, `includes/`, `config/` and `database/` private (the built-in server ignores `.htaccess`).
</details>

<details>
<summary><b>⚙️ Configuration reference</b></summary>

Edit `config/config.php`, or set an environment variable with the same name.

| Setting | Default |
|---|---|
| `DB_HOST` / `DB_PORT` | `localhost` / `3306` |
| `DB_NAME` | `incident_log` |
| `DB_USER` / `DB_PASS` | `root` / *(empty)* |
| `APP_TIMEZONE` | `Asia/Manila` |
| `UPLOAD_MAX_BYTES` | 3 MB (JPEG, PNG, WebP, GIF) |
| `LOGIN_MAX_ATTEMPTS` / `LOGIN_LOCK_SECONDS` | `5` / `300` |
| `AUTHOR_*`, `OFFICE_HOURS` | Content of the Author page |

**Needs:** PHP 8.1+ with `pdo_mysql`, `mbstring`, `fileinfo`, and a writable `uploads/` folder.
</details>

---

## 🎭 Meet the demo cast

Try the system from every seat.

| Role | Email | Password |
|---|---|---|
| 👑 System Administrator | `admin@university.edu` | `Admin@123` |
| 🛠️ Moderator | `safety@university.edu` | `Admin@123` |
| 🎓 Student | `maria.santos@student.university.edu` | `Student@123` |
| 🎓 Student | `juan.reyes@student.university.edu` | `Student@123` |
| 🎓 Student | `angela.bautista@student.university.edu` | `Student@123` |
| 🎓 Student | `paolo.garcia@student.university.edu` | `Student@123` |
| 🎓 Student | `kristine.mendoza@student.university.edu` | `Student@123` |

The sample world comes with **10 locations · 29 incident reports · 123 history entries**.
🔑 **Change these passwords before any real use.**

---

## 🔐 Who can do what

There are exactly three roles. Every page, modal and action is checked **on the server**, so editing a URL or crafting a request gets you a refusal, not a peek.

| | 🎓 Student | 🛠️ Moderator | 👑 Sys Admin |
|---|:---:|:---:|:---:|
| Submit reports with photos | ✅ | ✅ | ✅ |
| Read News, Locations, About, Author | ✅ | ✅ | ✅ |
| See reports, dashboard, logs | own only | all, *if permitted* | all |
| Edit / delete reports | own, while *Reported* | any, *if permitted* | any |
| Assign, change status, comment on any report | ➖ | *if permitted* | ✅ |
| Manage News and Locations | ➖ | *if permitted* | ✅ |
| Files page (view / download photos) | own reports | *if permitted* | ✅ plus upload, replace, delete |
| User Management, roles, permissions | ➖ | ➖ | ✅ |

### 🎛️ The Moderator switchboard
The System Administrator ticks exactly what each Moderator may do:

`View all reports` · `Assess & manage reports` · `Edit / delete reports` · `Manage locations` · `Manage news` · `View logs & history` · `Moderate comments` · `View uploaded files`

Anything that touches reports implies *View all reports*. A Moderator with **no** boxes ticked behaves like a student.

### 🔒 The photo vault
Nothing in `uploads/` can be opened by URL. Every picture goes through `file.php`, which asks "who are you, and is this yours?" first. Evidence from other students gets a polite **403**.

---

## 🗂️ Map of the project

```
📦 student-incident-safety-hazard-report-log
 ┣ 🏠 index · login · register · logout
 ┣ 📊 dashboard.php          analytics & charts
 ┣ ✍️ submit_report.php       new report form
 ┣ 📋 reports.php             list · search · filters · PDF/Word export
 ┣ ⚡ report_actions.php      create / update / delete / manage / comment
 ┣ 🪟 report_detail · report_timeline · report_edit_form · report_manage_form   (modal fragments)
 ┣ 🖨️ print_report.php        single report → print / PDF / Word
 ┣ 💬 updates.php             the live update feed
 ┣ 📍 locations · location_view
 ┣ 📰 news.php
 ┣ 🕵️ logs.php                activity log + incident history
 ┣ 🗃️ files.php · file.php    file browser + gatekeeper
 ┣ 👥 users.php               sys admin only
 ┣ 🙋 profile.php · about.php · author.php
 ┣ 🆘 reset_password.php      CLI-only password rescue
 ┣ 🚦 router.php              for `php -S`
 ┣ ⚙️ config/config.php
 ┣ 🧠 includes/               bootstrap (session, PDO, CSRF, auth), header/footer, forms,
 ┃                            pager, pdf.php, docx.php, schema_extra.php
 ┣ 🗄️ database/               schema.sql · migrate_*.sql · restore_passwords.sql
 ┣ 🎨 assets/                 css · js · intro video · bundled vendor libs
 ┗ 🔒 uploads/                private evidence photos & avatars
```

### 🧱 The five tables

```
 users ─────┬──< incident_reports >── campus_locations
            │          │
            │          └──< report_updates   (cascade: delete a report, its history goes too)
            └──< news                         (author set to NULL if the user is deleted)
```

Primary and foreign keys, unique keys (email, student ID, report code, building name), ENUM and `CHECK` constraints, indexed filters, and `created_at` / `updated_at` on everything that matters.

---

## 🧰 Security, in plain words

- 🔑 Passwords are hashed with bcrypt, and need 8+ characters with letters and numbers.
- 💉 Every SQL query is a PDO prepared statement; every output is HTML-escaped.
- 🎫 A CSRF token guards every POST; the session ID is regenerated on login; cookies are HttpOnly + SameSite.
- 🚪 Five wrong passwords lock the login for five minutes.
- 📸 Uploads must pass MIME and image-content checks (3 MB max). They get random file names and can't execute scripts.
- 📑 CSV exports neutralise spreadsheet-formula injection.
- 🧱 `config/`, `includes/`, `database/` and `uploads/` ship with `.htaccess` deny rules. **On Nginx**, add equivalent `deny` rules.
- 🖥️ `reset_password.php` refuses to run from a browser.

### 🤔 Decisions worth knowing
- **Delete a report** and its history goes with it. For an audit trail, set it to *Closed* instead.
- **Delete a user** and their reports, history and photos go too, in one all-or-nothing transaction. Set them *inactive* to keep everything.
- **A location with reports** can't be deleted. Mark it *inactive*.
- On the dashboard, **Resolved** = *Closed*, **Pending** = *Reported*, **Under Assessment** = *Assessed*.
- Authorised staff can move a report to *any* status, even re-open a closed one. Every change is logged.

---

## 🎨 Make it yours

- **Author page:** the `AUTHOR_*` constants in `config/config.php`
- **Colours & theme:** CSS variables at the top of `assets/css/style.css`. The ☀️/🌙 button toggles light and dark and remembers your choice.
- **Zone types:** `ZONE_TYPES` in `includes/bootstrap.php` and the ENUM in `schema.sql`
- **Login intro video:** swap `assets/media/intro.mp4` and `intro.webm`. It plays once per tab. Add `?intro=1` to the login URL to replay it, or press Esc / Enter to skip.

### ⬆️ Upgrading an older copy
Open any page. The app converts the old `admin` role to Moderator and adds the News table and avatar column by itself. Prefer doing it by hand? Use `database/migrate_roles.sql` and `database/migrate_news_avatar.sql`.

---

## 🩹 When things go sideways

| Symptom | Remedy |
|---|---|
| 🔌 "Cannot connect to the database" | Start MySQL, check `config/config.php`, confirm `schema.sql` was imported |
| 💥 Blank page / 500 | Use PHP 8.1+ and enable `pdo_mysql`, `mbstring`, `fileinfo` |
| 📷 Photo won't upload | Make `uploads/` writable; set `upload_max_filesize` to at least 3M |
| 🙈 Can't log in | Run `database/restore_passwords.sql`, or `php reset_password.php --demo` |
| ⏳ Locked out | Wait 5 minutes or clear the site's cookies |
| 🔧 Set one password | `php reset_password.php user@example.edu NewPass1` |

---

<div align="center">

### 👨‍💻 Built by **Jacob John A. Ferrer Jr.**
*BS Information Technology · College of Information Technology Education*
*Nueva Vizcaya State University*

<sub>Made so that small hazards get seen before they become big incidents. 🌿</sub>

</div>
