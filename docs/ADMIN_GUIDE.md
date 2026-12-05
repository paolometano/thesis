# Super Admin Guide

## Purpose

The Super Admin is the system administrator account. It can view system-wide BSCS information.

The current build uses a read-only Administration page. It does not delete Program Head accounts.

## How the security works

Authentication:
- `home.php` checks the username and password.
- The Admin account is identified using `ADMIN_USER` and `ADMIN_HASH`.
- Successful login calls `loginUser()`.

Authorization:
- `loginUser()` stores `role = super_admin` in the PHP session for the Admin account.
- `isSuperAdmin()` checks that session role.
- `requireSuperAdmin()` protects the `?page=admin` route.
- The sidebar hides the Administration link from Program Heads.

Important:
Hiding a menu item is not security. The server-side `requireSuperAdmin()` check is the actual protection.

## What the Admin page shows

### 1. Program Head accounts

The page reads the `program_heads` table and shows:
- Full name
- Username
- Registration date

### 2. System activity

The application already has `appLog()` in `config/app.php`.

Logs are stored as:

`logs/app_YYYY-MM-DD.log`

The Admin page reads the newest seven daily log files and displays up to 100 records.

The activity log can show:
- Successful logins
- Failed login attempts
- Logouts
- Student creation
- Student updates
- Student deletion
- Grade saving
- Transfer-credit actions
- Errors and warnings

## Login audit flow

Successful Program Head login:

`Login form`
→ `tryAuthenticate()`
→ `loginUser()`
→ `appLog('info', 'Login: ...')`
→ `dashboard`

Failed login:

`Login form`
→ `tryAuthenticate()`
→ `appLog('warning', 'Failed login: ...')`
→ failed-attempt counter
→ error message

This makes failed attempts visible to the Super Admin.

## Why logs are useful

A system log creates an audit trail. It helps answer:
- Who logged in?
- When did the login happen?
- Which account performed the action?
- What IP address made the request?
- What important action happened?
- Did repeated failed login attempts occur?

## Student Database Overview

The Administration page shows staff-facing student record details (student number,
year, section, and active roster status). It has no student login, password reset,
or grade-release controls. Authorized staff continue to access grades and academic
records through the existing student, audit, advising, and grade-review workflows.
Student accounts are not required for those workflows.

When removing the former Student Portal from an existing installation, back up
the database and run `migrations/20261124_teacher_excused_attendance.sql` followed
by `migrations/20261125_remove_student_portal.sql` after the prior schema migrations.
The first preserves the `E` attendance status on existing installations. The latter
archives the removed portal credentials and release
history, then drops only portal-specific columns and `grade_release_audit`.
Academic student, enrollment, grade, curriculum, advising, and transfer-credit
records are not dropped. Keep the archive tables protected and remove them only
when the backup retention policy permits.

The Program Head account table stores the last successful login time. The
Administration activity log also shows recent administrative actions.

The Super Admin can select individual rows (or select all rows on the page) in
**System Monitoring and Audit** and delete those entries after confirmation.
Deletion is recorded in the separate application log.

## Thesis / defense explanation

A simple explanation:

"The system separates authentication from authorization. After successful authentication, the user's role is stored in the session. The Administration route performs a server-side role check and allows only the Super Admin to access it. System activities are recorded through the application logging function, allowing the administrator to review login attempts and important system actions."

## Files involved

- `home.php`
- `config/security.php`
- `config/app.php`
- `index.php`
- `views/layout.php`
- `views/admin.php`
- `logs/`
