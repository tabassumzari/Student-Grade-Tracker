# SPPU Grade Tracker — Mini Project
PHP + MySQL + vanilla JS/CSS · SPPU TE Computer Engineering, Semester V

## Requirements
- **PHP 7.4 or newer** (tested on 8.3) with `mysqli` (mysqlnd), `mbstring`, `json`, `session`. All are on by default in XAMPP.
- **MySQL 5.7+ / MariaDB 10.3+**.
- Optional: `curl` extension + an Anthropic API key for Claude features. Everything else works without it.
- File uploads enabled in `php.ini` (default in XAMPP) for CSV import. `zlib` makes PDFs smaller but is not required.
- Browser needs internet only for Google Fonts (falls back to system fonts offline).
- No Composer, npm or Python needed to run the app.

## Semesters, CSV import and PDF (new)
- **Semester / year switcher** (sidebar): every page, chart, export and AI model follows the term you pick. Each semester has its own subjects (admins edit them on **Subjects**; use a new semester number to create one). Marksheets show a **semester history** and a credit-weighted **CGPA** over complete semesters.
- **Import CSV** (sidebar): download the template, fill it in Excel, upload. You get a preview with row-by-row problems first; nothing is saved until you confirm, and a failure part-way saves nothing at all. Existing students are matched by roll number (blank cells keep the old value). Comma, semicolon and tab files and Excel's Windows-1252 CSVs all work. Limits: 1 MB, 2000 rows.
- **PDF marksheets**: *Download PDF* on a marksheet, or *All marksheets (PDF)* on the dashboard (one page per student). Built in plain PHP, no libraries.
  - The PDF can only print Latin letters. Names in Devanagari or other scripts show as `?` (the marksheet page warns you). Use an English spelling for the PDF. The web UI, print view and CSV are unaffected.
  - The footer says it is system-generated; it is not an official university document.
- **Upgrading an older install:** just copy the new files. The `semester` column is added automatically on first use (or run `upgrade_terms.sql` by hand). Your students and marks are untouched.
- CSV exports now neutralise spreadsheet formulas (a name starting with `=` is written as `'=...`).

## Sign-in (new)
The whole app is private. First login: **username `admin` / password `admin123`**. You are forced to choose a new password straight away.
- Admins add or remove teachers on the **Teachers** page; teachers can do everything except manage accounts.
- Passwords are bcrypt-hashed; 5 wrong attempts lock the account for 5 minutes; sessions are regenerated on login.
- Deleting a teacher, resetting a password or changing a role takes effect immediately, even on open sessions.
- **Already have data?** Don't re-import `database.sql` blindly. Run `upgrade_auth.sql` in phpMyAdmin (SQL tab) to add accounts without touching students or marks. Re-importing `database.sql` keeps your accounts but resets students and marks to the sample data.
- Forgot the only admin password? In phpMyAdmin run `DELETE FROM users;` and re-import `upgrade_auth.sql` to get `admin` / `admin123` back.

## Setup (XAMPP)
1. Start **Apache** and **MySQL**.
2. phpMyAdmin → **Import** → `database.sql` (includes 8 sample students and the admin account).
3. Copy this folder to `C:\xampp\htdocs\student_grade_tracker\`.
4. If your MySQL login differs, edit `includes/config.php`.
5. Open http://localhost/student_grade_tracker/ and sign in with `admin` / `admin123`.

Term (year/semester) and pass mark are constants at the top of `includes/config.php`.

## Structure
```
index.php  import.php  marksheet_pdf.php  set_term.php  manage_subjects.php  login.php  logout.php  change_password.php  manage_users.php  add_student.php  edit_student.php  add_result.php
view_student.php  delete_student.php  analytics.php  export_csv.php  database.sql
includes/  pdf.php  ml.php  ai_client.php  config.php  header.php  footer.php  student_form.php  student_validate.php
assets/    css/style.css   js/app.js   js/marks.js
```

## What's new
- Sidebar layout, dark mode, toasts, animated SGPA ring and bars
- Search, status/division filters and column sorting on the student list
- Edit student, CSV export, printable marksheet
- Class rank, class-average markers per subject, highlights
- Analytics: grade donut, SGPA spread, division comparison, toughest subject, students needing attention
- Live SGPA ring while entering marks; Enter jumps to the next subject
- Security: delete is POST + CSRF token (was a GET link), CSRF on all forms, marks saved in a transaction
- Fixes: analytics N+1 query and unused query removed, SGPA used for ranking, subject count no longer hard-coded to 6

## AI & ML (new)
All in `includes/ml.php`, pure PHP, no installs. Page: **AI insights**.
| Technique | Used for |
|---|---|
| K-means clustering | Groups students by full mark profile (Top tier / On track / Needs support) |
| K-nearest neighbours | Predicts marks and SGPA for subjects not entered yet |
| Additive model + z-score outliers | Flags unusual marks (typos or sudden drops) |
| Pearson correlation, linear regression | Subject heatmap and interactive what-if predictor |
| Greedy optimiser | Cheapest marks to gain the most SGPA, failing subjects first |

**Claude assistant (optional):** per-student feedback and a "Ask your class data" chat.
Set your key in `includes/config.php` (`ANTHROPIC_API_KEY`) or as an environment variable.
Without a key, feedback falls back to an offline rule-based summary and chat is disabled.
Privacy: names, roll numbers and emails are never sent; chat uses pseudonyms (S01, S02…).
XAMPP SSL error? Download `cacert.pem` and set `curl.cainfo` in `php.ini`.
Models learn from your class only, so predictions get better with more students.

## Grading
O 90–100 (10) · A+ 80–89 (9) · A 70–79 (8) · B+ 60–69 (7) · B 50–59 (6) · C 40–49 (5) · F <40 (0)
SGPA = Σ(grade point × credits) ÷ Σ credits. Pass = every subject ≥ 40.

## Viva topics
Prepared statements, UPSERT (`ON DUPLICATE KEY UPDATE`), transactions, CSRF tokens, JOIN/GROUP BY aggregates, credit-weighted SGPA, flash messages via sessions, DOM manipulation, CSS Grid/variables.


## Tests
`tests/` holds every suite used to check this project (they need PHP, MariaDB/MySQL, curl; `ui_jsdom.js` needs `npm i jsdom`; `ml_crosscheck.py` needs numpy + scikit-learn): `functional.sh`, `auth.sh`, `features.sh` (terms, subjects, import, PDF), `ai_endpoint.sh`, `edge_cases.sh`, `migrate.sh`, `ui_run.sh`, `ml_crosscheck.py`. Run each on its own, never two at once (they share one database).
