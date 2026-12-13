<div align="center">

# 🎓 SPPU Grade Tracker

**Marks, SGPA, CGPA, PDF marksheets and machine-learning insights for SPPU Computer Engineering.**

![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-F7DF1E?logo=javascript&logoColor=black)
![XAMPP](https://img.shields.io/badge/runs%20on-XAMPP-FB7A24?logo=xampp&logoColor=white)
![ML](https://img.shields.io/badge/ML-pure%20PHP-3d5af1)

[Features](#-features) · [Screenshots](#-screenshots) · [Quick start](#-quick-start-xampp-on-windows) · [How the AI works](#-how-the-ai-works) · [Troubleshooting](#-troubleshooting)

</div>

---

Teachers enter marks per subject and the app does the rest: grades, **SGPA and CGPA**, class rank, analytics, printable **PDF marksheets**, and **machine learning** that groups students, predicts missing marks and flags unusual ones. It is built with **PHP, MySQL and vanilla JavaScript/CSS**, runs on a plain XAMPP install, and needs no Composer or npm.

## 📸 Screenshots

<table>
  <tr>
    <td width="50%"><img src="screenshots/dashboard.png" alt="Student dashboard"><br><b>Dashboard</b><br>Pass/fail status bar, class SGPA, pass rate, live search, filters and class rank.</td>
    <td width="50%"><img src="screenshots/analytics.png" alt="Class analytics"><br><b>Class analytics</b><br>Subject averages, grade distribution, easiest and toughest subject.</td>
  </tr>
  <tr>
    <td width="50%"><img src="screenshots/ai-insights.png" alt="AI insights"><br><b>AI insights</b><br>Student group, the cheapest marks to gain for a higher SGPA, and unusual-mark detection.</td>
    <td width="50%"><img src="screenshots/csv-export.png" alt="CSV export opened in Excel"><br><b>CSV export</b><br>Marks, totals, percentage, SGPA, result and rank, ready for Excel.</td>
  </tr>
  <tr><td colspan="2"><img src="screenshots/marksheet.png" alt="Marksheet"><br><b>Marksheet</b></td></tr>
</table>

## ✨ Features

### 📚 Results and grading
- Add, edit and delete students. Enter marks per subject with a **live grade and SGPA preview**.
- SPPU 10-point grading with credit-weighted **SGPA**, pass or fail per subject (pass mark 40), and a class rank.
- Each marksheet compares every subject with the class average.

### 🗓️ Semesters and CGPA
- Switch semester and exam year from the sidebar. Every semester has its own subject list.
- Semester history and a credit-weighted **CGPA** across complete semesters.

### 📥 Import, export and PDF
- **Bulk CSV import** with a template and a preview. Nothing is saved until you confirm, and a failure part-way saves nothing at all.
- **CSV export** with spreadsheet formulas neutralised.
- **PDF marksheets** for one student or the whole class. The PDF writer is plain PHP, with no library.

### 🤖 Analytics and AI
- Pass rate, grade distribution, subject averages, SGPA spread, division comparison and a subject correlation heatmap.
- **Machine learning in pure PHP**, with no extra installs (see [How the AI works](#-how-the-ai-works)).
- **Optional Claude assistant** for written feedback and a chat about the class data. Names and roll numbers are never sent.

### 🔐 Accounts and security
- Teacher login with hashed passwords. Five wrong attempts lock the account for 5 minutes.
- Admins manage teachers and subjects. The default admin must change the password on first sign-in.
- CSRF protection on every form, prepared SQL statements, escaped output, and account changes that apply immediately, even to open sessions.

### 🛠️ Admin tools
- A **System check** page that tests PHP, files, the database and PDF generation on your own server.
- Dark mode, search, filters and sortable tables.

## 🧠 How the AI works

Everything below runs **offline inside PHP**. Only the optional written feedback and chat use Claude.

| Technique | What it does here |
|---|---|
| **K-means clustering** | Groups students by their whole marks profile: Top tier, On track, Needs support |
| **K-nearest neighbours** | Predicts marks and SGPA for subjects not entered yet |
| **Outlier detection** | Flags unusual marks, which also catches typing mistakes |
| **Linear regression** | Powers the what-if predictor and the correlation heatmap |
| **Greedy planner** | Finds the cheapest marks to gain for the biggest SGPA lift |

The ML code was checked against NumPy and scikit-learn (see [Testing](#-testing)). With a small class the results are only a rough guide, and they get better as you add students.

## 🚀 Quick start (XAMPP on Windows)

**Requirements:** PHP 7.4 or newer (tested on 8.3) with `mysqli`, `mbstring`, `json` and `session`, plus MySQL 5.7+ or MariaDB 10.3+. XAMPP includes all of these.

**1. Get the code**
```
git clone https://github.com/tabassumzari/Student-Grade-Tracker.git C:\xampp\htdocs\student_grade_tracker
```

**2. Create your config file.** The real `config.php` is not in Git because it holds secrets.
```
cd C:\xampp\htdocs\student_grade_tracker
copy includes\config.example.php includes\config.php
```
The XAMPP defaults (`root` and an empty password) already work.

**3. Start Apache and MySQL** in the XAMPP Control Panel.

**4. Import the database.** Open http://localhost/phpmyadmin, click **Import**, choose `database.sql`, then click **Import**. It creates sample students, subjects and an admin account.

**5. Open the app** at http://localhost/student_grade_tracker/ and sign in:

| Username | Password |
|---|---|
| `admin` | `admin123` |

You are asked to choose a new password straight away.

> **Warning:** importing `database.sql` again resets students and marks to the sample data. To add the login system to an older database without touching your data, run `upgrade_auth.sql` instead.

### Optional: turn on the Claude features
Put your key in `includes/config.php`, or set it as an environment variable, which is safer:
```
setx ANTHROPIC_API_KEY "your-key-here"
```
Never commit a real key. If you get an SSL certificate error, download `cacert.pem` and set `curl.cainfo` in `php.ini`.

## 📖 How to use it

1. **Add students**, or import them from CSV.
2. **Enter marks** for the semester. The SGPA ring updates as you type.
3. Open a **marksheet** for grades, rank, CGPA and a PDF download.
4. Use **Analytics** for class charts and **AI insights** for groups, predictions and study plans.

### CSV import format
Download the template from the **Import CSV** page. The first row is a header:

```csv
roll_no,name,division,email,CS501,CS502,CS503,CS504,CS505,CS506
22CE101,Asha Kulkarni,A,asha@example.com,78,82,69,74,88,91
```

- `roll_no` is required and matches existing students. `name` is required for new students.
- Subject columns use the codes of the semester you are viewing. Blank mark cells leave existing marks unchanged.
- Comma, semicolon and tab files work, and so do Excel's CSV files. Limits: 1 MB and 2000 rows.

### SPPU grading scale

| Marks | Grade | Points |
|---|---|---|
| 90–100 | O | 10 |
| 80–89 | A+ | 9 |
| 70–79 | A | 8 |
| 60–69 | B+ | 7 |
| 50–59 | B | 6 |
| 40–49 | C | 5 |
| Below 40 | F | 0 |

`SGPA = Σ(grade point × credits) ÷ Σ credits`

## 🗂️ Project structure

```
index.php  login.php  logout.php  change_password.php
add_student.php  edit_student.php  delete_student.php
add_result.php  view_student.php  analytics.php
import.php  export_csv.php  marksheet_pdf.php
ai_insights.php  ai_api.php
manage_subjects.php  manage_users.php  set_term.php  diagnose.php
database.sql  upgrade_auth.sql  upgrade_terms.sql

includes/    config.php (not in Git)  config.example.php  header.php  footer.php
             ml.php  pdf.php  ai_client.php  student_form.php  student_validate.php
assets/      css/style.css   js/app.js  js/marks.js  js/ai.js
screenshots/ images used in this README
tests/       automated test scripts
```

**Database tables:** `students`, `subjects` (with a `semester` column), `results` (unique per student, subject, year and semester) and `users`.

## ✅ Testing

The `tests/` folder holds the scripts used to check the project: functional flows, authentication, import and PDF features, failure paths, a database upgrade test, browser-level UI checks, and a cross-check of the ML code against NumPy and scikit-learn. They need PHP, MariaDB or MySQL and curl in a Linux-style shell. The UI test needs `npm i jsdom`, and the ML cross-check needs Python with numpy and scikit-learn. Run the scripts one at a time, because they share one database.

## 🩺 Troubleshooting

| Problem | Fix |
|---|---|
| "Can't reach the database" | Start MySQL in XAMPP and check `DB_USER` and `DB_PASS` in `includes/config.php`. |
| White page or an error about `config.php` | You skipped step 2. Copy `config.example.php` to `config.php`. |
| Locked out after wrong passwords | Wait 5 minutes. |
| Forgot the only admin password | In phpMyAdmin run `DELETE FROM users;`, then import `upgrade_auth.sql` to get `admin` / `admin123` back. |
| PDF download is blank or fails | Sign in as admin and open **System check** in the sidebar. It shows what is wrong. |
| A name shows `?` in the PDF | The PDF can only print Latin letters. Add an English spelling of the name. |

## ⚠️ Known limitations

- PDF marksheets cannot print Devanagari or other non-Latin scripts. The web pages, print view and CSV are not affected.
- The PDF is system-generated and is **not** an official university document.
- With a small class, ML groups and predictions are only a rough guide.

## 💡 Ideas for later

Attendance tracking, email or WhatsApp result notifications, and a student self-service portal.

## 👩‍💻 Author

Built by **Tabassum** as a mini project for SPPU Third Year Computer Engineering.
Source: https://github.com/tabassumzari/Student-Grade-Tracker