SPPU Grade Tracker

A web app for tracking student marks, SGPA and CGPA for SPPU (Savitribai Phule Pune University) Computer Engineering. Teachers enter marks per semester, and the app calculates grades, ranks students, draws class analytics, prints PDF marksheets, and uses machine learning to flag students who need help.

Built with PHP, MySQL and vanilla JavaScript/CSS. It runs on a plain XAMPP install and needs no Composer or npm.

Screenshots
Dashboard	Marksheet
Dashboard	Marksheet
Analytics	AI insights
Analytics	AI insights
Features

Results and grading

Add, edit and delete students. Enter marks for each subject with a live grade and SGPA preview.
SPPU 10-point grading: SGPA is the credit-weighted average of grade points.
Pass or fail per subject (pass mark 40), class rank, and a per-subject comparison with the class average.

Semesters and CGPA

Switch between semesters and exam years from the sidebar. Each semester has its own subject list.
Semester history and a credit-weighted CGPA across complete semesters.

Import and export

Bulk CSV import with a downloadable template and a preview. Nothing is saved until you confirm, and a failure part-way saves nothing at all.
CSV export of results. Spreadsheet formulas in names are neutralised.
PDF marksheets: one student, or every student in one file. The PDF writer is written in plain PHP and needs no library.

Analytics and AI

Class analytics: pass rate, grade distribution, subject averages, SGPA spread, division comparison, and a subject correlation heatmap.
Machine learning in pure PHP:
K-means clustering groups students by their whole marks profile.
K-nearest neighbours predicts marks for subjects not entered yet.
Outlier detection flags unusual marks, which helps catch typing mistakes.
Linear regression powers a "what-if" predictor.
A greedy planner finds the cheapest marks to gain for the biggest SGPA lift.
Optional Claude assistant: written feedback for each student and a chat about the class data. Student names and roll numbers are never sent. It needs an API key; everything else works without one.

Accounts and security

Teacher login. Passwords are hashed, and 5 wrong attempts lock the account for 5 minutes.
Admins add or remove teachers and manage subjects. The first admin must change the default password.
CSRF protection on all forms, prepared SQL statements, escaped output, and changes to accounts take effect immediately, even on open sessions.

Admin tools

System check page that tests PHP, files, database and PDF generation on your own server.
Dark mode, search, filters and sortable tables.
Quick start (XAMPP on Windows)

Requirements: PHP 7.4 or newer (tested on 8.3) with mysqli, mbstring, json and session, plus MySQL 5.7+ or MariaDB 10.3+. XAMPP includes all of these.

Get the code
git clone https://github.com/tabassumzari/Student-Grade-Tracker.git C:\xampp\htdocs\student_grade_tracker
Create your config file. The real config.php is not stored in Git because it holds secrets. Copy the example:
cd C:\xampp\htdocs\student_grade_tracker
copy includes\config.example.php includes\config.php

Open includes/config.php and check DB_USER and DB_PASS. The XAMPP defaults (root and an empty password) already work.

Start Apache and MySQL in the XAMPP Control Panel.
Import the database. Open http://localhost/phpmyadmin, click Import, choose database.sql and click Import. This creates the sppu_grade_tracker database with sample students, subjects and an admin account.
Open the app at http://localhost/student_grade_tracker/ and sign in:
Username	Password
admin	admin123

You will be asked to choose a new password straight away.

Warning: importing database.sql again resets students and marks to the sample data. To add the login system to an older database without touching your data, run upgrade_auth.sql instead.

Optional: turn on the Claude features

Set your key in includes/config.php, or set it as an environment variable, which is safer:

setx ANTHROPIC_API_KEY "your-key-here"

Never commit a real key. If you get an SSL certificate error, download cacert.pem and set curl.cainfo in php.ini.

How to use it
Add students (or import them from CSV).
Enter marks for the current semester. The SGPA ring updates as you type.
Open a student's marksheet for grades, rank, CGPA and a PDF download.
Use Analytics for class-wide charts and AI insights for groups, predictions and study plans.
Use the sidebar switcher to move between semesters and years.
CSV import format

Download the template from the Import CSV page. The first row is a header:

roll_no,name,division,email,CS501,CS502,CS503,CS504,CS505,CS506
22CE101,Asha Kulkarni,A,asha@example.com,78,82,69,74,88,91
roll_no is required and matches existing students. name is required for new students.
Subject columns use the subject codes of the semester you are viewing. Blank mark cells leave existing marks unchanged.
Comma, semicolon and tab separators work, and so do Excel's CSV files. Limits: 1 MB and 2000 rows.
SPPU grading scale
Marks	Grade	Points
90–100	O	10
80–89	A+	9
70–79	A	8
60–69	B+	7
50–59	B	6
40–49	C	5
Below 40	F	0

SGPA = Σ(grade point × credits) ÷ Σ credits

Project structure
index.php  login.php  logout.php  change_password.php
add_student.php  edit_student.php  delete_student.php
add_result.php  view_student.php  analytics.php
import.php  export_csv.php  marksheet_pdf.php
ai_insights.php  ai_api.php
manage_subjects.php  manage_users.php  set_term.php  diagnose.php
database.sql  upgrade_auth.sql  upgrade_terms.sql

includes/   config.php (not in Git)  config.example.php  header.php  footer.php
            ml.php  pdf.php  ai_client.php  student_form.php  student_validate.php
assets/     css/style.css   js/app.js  js/marks.js  js/ai.js
tests/      automated test scripts

Database tables: students, subjects (with a semester column), results (unique per student, subject, year and semester), and users.

Testing

The tests/ folder holds the scripts used to check the project: functional, authentication, import and PDF features, failure paths, a database upgrade test, browser-level UI checks, and a cross-check of the ML code against NumPy and scikit-learn. They need PHP, MariaDB or MySQL and curl on a Linux-style shell. The UI test needs npm i jsdom, and the ML cross-check needs Python with numpy and scikit-learn. Run the scripts one at a time, because they share one database.

Troubleshooting
Problem	Fix
"Can't reach the database"	Start MySQL in XAMPP. Check DB_USER and DB_PASS in includes/config.php.
White page or an error about config.php	You skipped step 2. Copy config.example.php to config.php.
Locked out after wrong passwords	Wait 5 minutes.
Forgot the only admin password	In phpMyAdmin run DELETE FROM users;, then import upgrade_auth.sql to get admin / admin123 back.
PDF download is blank or fails	Sign in as admin and open System check in the sidebar. It shows what is wrong.
A name shows ? in the PDF	The PDF can only print Latin letters. Add an English spelling of the name.
Known limitations
PDF marksheets cannot print Devanagari or other non-Latin scripts. The web pages, print view and CSV are not affected.
The PDF is system-generated and is not an official university document.
With a small class, the ML groups and predictions are only a rough guide. They improve as you add more students.
Author

Built by Tabassum Zari
Source: https://github.com/tabassumzari/Student-Grade-Tracker