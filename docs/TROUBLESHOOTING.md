# Troubleshooting Guide

## Login page does not process the form

Check that the form action is:

```text
home.php
```

Then confirm Apache is running.

## Database connection error

For local XAMPP, check:

1. XAMPP MySQL is running.
2. Database `rulebased_advising` exists.
3. The local values in `config/app.php` match the XAMPP environment.
4. `database.sql` was imported.

For AeonFree, configure these server-side environment variables in the hosting
control panel instead of replacing the local defaults:

- `ACADEMIC_DB_HOST`: `sql311.hstn.me`.
- `ACADEMIC_DB_PORT`: `3306`.
- `ACADEMIC_DB_NAME`: `mseet_43477968_acadadvising`.
- `ACADEMIC_DB_USER`: `mseet_43477968`.
- `ACADEMIC_DB_PASS`: the database password. Keep it private and out of source control.

Connection errors and SQL query errors have different production messages. The
underlying database error and SQL snippet are recorded in `logs/app_YYYY-MM-DD.log`.
For student audits, failures loading the student, curriculum, grades, transfer
credits, prerequisites, or GWA are now surfaced instead of rendering an empty audit.

## Login says invalid credentials

Check:

- Last name spelling.
- Password.
- Whether the Program Head account exists in `program_heads`.

## Student record cannot be opened

Check:

- `$_SESSION['role']`.
- `studentExists()`.
- The query used by the affected view.

This installation serves BSCS records only. Confirm that the student ID exists
and that the current user is authenticated.

## Prerequisite result looks wrong

Check:

1. The course exists in `courses`.
2. The prerequisite relationship exists in `prerequisites`.
3. The student's grade exists in `grades`.
4. The grade is marked passed when appropriate.
5. Transfer credits are recorded correctly.

## Section opens with the wrong URL

`redirect()` already URL-encodes values. Do not call `rawurlencode()` before passing the value to `redirect()`.

Correct:

```php
redirect([
    'page' => 'manage_section',
    'year' => $yr,
    'section' => $sec
]);
```
