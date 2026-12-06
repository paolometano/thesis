# Security Guide

## Current protections documented in the application

### 1. CSRF protection

Forms include a session-bound CSRF token. POST actions in `index.php` call `verifyCsrfToken()`.

AJAX POST actions use `verifyCsrfTokenJson()`.

### 2. Session protection

`config/security.php` enables:

- strict session mode
- cookie-only sessions
- HttpOnly cookies
- SameSite Strict cookies
- idle session timeout
- periodic session ID rotation
- session ID regeneration after login

### 3. Password protection

Passwords are stored using PHP's password hashing API. Never store plain-text passwords.

### 4. SQL injection protection

Database access uses PDO prepared statements. Continue using bound parameters for all user-supplied values.

### 5. XSS protection

Escape user-controlled values before rendering them into HTML. Use the application's sanitization helper where appropriate.

### 6. Access control

Enforce authorization on the server before reading or changing another student's data. Hiding a button is not access control.

### 7. Route protection

Use an explicit page or action allowlist. Reject unauthorized actions on the server.

### 8. Error handling

In production, log technical errors privately. Do not display raw exception details, SQL statements, credentials, or file paths to users.

## Public repository checklist

This project is public. Before each push, check the changed files for:

- Database usernames and passwords.
- Default administrator credentials or reusable password hashes.
- API keys, OAuth secrets, Firebase service-account files, and private keys.
- Real student names, IDs, grades, sections, and contact details.
- Database backups containing production or identifiable data.
- Logs, session files, exports, and generated reports.

The current application configuration contains a fixed administrator password hash. Treat it as exposed because the source is public. Change the administrator password in the running application and replace the stored hash with a newly generated hash before using this system with real accounts. Do not remove the hash without replacing it, or the configured administrator may lose access.

A password hash is not a substitute for keeping credentials private. A weak password can be guessed offline if its hash is public.

## Safe Git practices

1. Keep local secrets in environment variables or a private configuration file that is excluded from Git.
2. Commit only example configuration files with placeholder values.
3. Keep real student data and database backups out of this repository.
4. Use fictional or anonymized records for testing and screenshots.
5. Review `git diff` before every commit.
6. If a secret was committed, rotate it. Deleting it in a later commit does not remove it from Git history.
7. Use prepared statements for database values.
8. Validate important values on the server.
9. Require CSRF validation for state-changing requests.
10. Test normal flows and manually crafted unauthorized requests.
