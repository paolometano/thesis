# Security Guide

## Current protections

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

Passwords are never stored as plain text. Bcrypt hashes are used through PHP's password API.

### 4. SQL injection protection

Database access uses PDO prepared statements.

### 5. XSS protection

User-controlled values should be passed through `sanitize()` when rendered into HTML.

### 6. Access control

`studentExists()` rejects requests for unknown students. Administrator-only routes use server-side role checks. This installation contains BSCS records only.

### 7. Route protection

`index.php` uses a page whitelist. Unknown page names fall back to the dashboard.

### 8. Error handling

Production errors are logged instead of displaying raw exception details.

## Security rules for future changes

1. Never trust a value only because it came from a form.
2. Validate important values on the server.
3. Use prepared statements for database values.
4. Escape user data when outputting HTML.
5. Require CSRF validation for state-changing POST requests.
6. Check authorization before reading or changing another student's data.
7. Never log passwords or password hashes.
8. Do not place database credentials in client-side JavaScript.
9. Do not add a fake security control to the interface unless it is implemented server-side.
10. Test both the normal user flow and a manually crafted request.
