[README.md](https://github.com/user-attachments/files/36260447/README.md)
# PawGuard 🐾

PawGuard is a pet vaccination record system. Pet owners can save their pets' vaccine records, see which ones are due, and get reminders by email.

## Features
- Register with email verification
- Log in with a one-time code (OTP) sent by email
- CAPTCHA, account lockout and IP block for repeated wrong passwords
- Add and delete vaccine records
- Status of each record: Overdue, Due soon, Up to date or No due date
- Email reminders for vaccines that are due
- Forgot password (security questions + OTP) and change password
- Auto log-out after 10 minutes without a click or tap
- Admin page for monitoring log-in activity

## Built with
PHP, MySQL/MariaDB (XAMPP), HTML, CSS, JavaScript and PHPMailer

## How to run
1. Copy the project to `C:\xampp\htdocs\pawguard`.
2. Start **Apache** and **MySQL** in XAMPP. The GD extension must be enabled.
3. In phpMyAdmin, create a database named `pawguard` and import `database/pawguard.sql`.
4. If the `pets` table has no `reminder_sent_on` column, run:
   ```sql
   ALTER TABLE pets ADD reminder_sent_on DATE NULL;
   ```
5. Copy `includes/config.sample.php` to `includes/config.php`, then put your own Gmail address and App Password.
6. Open `http://localhost/pawguard/`.

To use the admin page, register an account and set its `role` to `admin` in the `users` table.

**Note:** Do not upload `includes/config.php` to GitHub.

## Developer
Jian Rainier C. Dablo
