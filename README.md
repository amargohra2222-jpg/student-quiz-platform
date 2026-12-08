# Student Quiz Platform

A PHP 8 and MySQL web application that creates multiple-choice exams from a single uploaded image, then lets students take and submit them.

## Project Files

- `index.php` provides administrator and student sign-in.
- `admin.php` creates and manages exams and student usernames.
- `exams.php` lets signed-in students select an exam.
- `take_exam.php` displays, grades, and saves an exam attempt.
- `database.sql` creates the database tables.
- `config/db.php` contains local database and OCR settings.

## Local Setup

1. Copy this folder to `C:\xampp\htdocs\student-quiz-platform`.
2. In phpMyAdmin, import `database.sql`.
3. Check the MySQL credentials in `config/db.php`.
4. Optionally add an OCR.space API key to `OCR_API_KEY` in `config/db.php`.
5. Start Apache and MySQL in XAMPP.
6. Open `http://localhost/student-quiz-platform/`.

The default administrator password is `12345`. Change `ADMIN_PASSWORD` in `config/db.php` before using the application outside of local testing. Add student usernames from the Admin dashboard before students sign in.

When `OCR_API_KEY` is left empty, the application uses deterministic sample OCR content, so the image upload workflow can be tested immediately.
