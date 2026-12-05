# Code Flow Explained: From Button Click to Database to HTML

System: BSCS Academic Advising (Silay Institute). Stack: **XAMPP = Apache + PHP 8 + MySQL**, with HTML/CSS/Bootstrap 5 and vanilla JavaScript on the browser side.

## 1. Tech stack, layer by layer

| Layer | Technology | Where in the project | Job |
|---|---|---|---|
| Browser UI | HTML, CSS, Bootstrap 5, Bootstrap Icons | `views/*.php`, `assets/css/` | What the user sees and clicks |
| Browser logic | Vanilla JavaScript | `assets/js/main.js`, inline `<script>` in `home.php` | Show/hide password, live search, grade validation, mobile menu |
| Web server | Apache (XAMPP) | n/a | Receives the request and runs PHP |
| Controller | PHP | `home.php` (login), `index.php` (router) | Checks login, reads the button action, calls models, chooses a view |
| Business rules | PHP classes | `models/RulesEngine.php` and the other models | Risk, GWA, prerequisites, advising rules |
| Data access | PHP PDO (prepared statements) | `config/app.php`: `dbQuery`, `dbExecute`, `dbInsert` | Talks to MySQL safely |
| Security | PHP sessions, CSRF tokens, `password_hash` | `config/security.php` | Login session, token checks, escaping output |
| Database | MySQL (`rulebased_advising`) | `database.sql`, `migrations/` | Stores students, grades, accounts, audits |

## 2. The login story (`home.php`)

1. The user types the Program Head ID and password and clicks **Sign In**.
2. The `<form method="POST" action="home.php">` sends both fields and a hidden `csrf_token` to the server.
3. `home.php` runs top to bottom:
   - `initSession()` and `sendSecurityHeaders()` start the session and set the headers.
   - The IP lockout check (5 failures leads to a 5-minute lock) runs.
   - `handleLoginAttempt()` checks the CSRF token with `hash_equals`, cleans the input with `cleanStr`, then calls `tryAuthenticate()`.
   - `tryAuthenticate()` compares the Super Admin against `ADMIN_USER` / `ADMIN_HASH`. For a Program Head it runs `SELECT ... FROM program_heads WHERE program_head_id = ?`, then `password_verify()`.
   - On success, `UPDATE program_heads` sets `last_login_at`, and `INSERT INTO login_activity` writes a SUCCESS row.
4. On success, `loginUser()` wipes the old session, calls `session_regenerate_id(true)` (prevents session fixation) and stores `authenticated`, `role` and the IDs. Then `redirectTo(...)` runs.
5. On failure, a FAILURE row goes to `login_activity`, the attempt counter goes up, and the form shows "Invalid credentials. N attempt(s) left."

## 3. Why `home.php` redirects to `index.php`, and why `index.php` includes `views/`

**`home.php` only logs people in.** It never shows student data. After success it redirects, instead of printing the dashboard itself, for four reasons:

1. **Post/Redirect/Get.** The login page was reached by POST. If it printed the dashboard directly, pressing refresh would re-submit the password form. A redirect turns the next request into a harmless GET.
2. **One guarded entry point.** Every logged-in page goes through `index.php`, which calls `requireAuth()` first. The guard is written once, not in 15 pages.
3. **Clean URLs.** `index.php?page=students` tells the router which page is wanted.
4. **Role routing.** The Super Admin goes to `?page=admin`. A Program Head with a temporary password goes to `change_password.php`. Everyone else goes to `?page=dashboard`.

**`index.php` is the front controller (router):**

```
$page = cleanStr($_GET['page'])        // 1. read the page name
in_array($page, $validPages)           // 2. whitelist, unknown pages fall back to dashboard
switch ($page) { case 'students': ... } // 3. load data from models, then include the view
```

**`views/` holds presentation only (the HTML).** A view takes the variables index.php prepared (like `$students`), builds the HTML into a buffer (`ob_start()` ... `$content = ob_get_clean()`), then includes `views/layout.php`. The layout prints the sidebar, header and footer, and places `$content` in the middle. The benefits:

- The SQL and the HTML are not mixed, so each is easier to read and fix.
- The sidebar and header are written once in `layout.php` and shared by every page.
- A view cannot be opened by URL. Each view starts with `defined('APP_ROOT') or die(...)`.

## 4. Button click to database to screen: example, "Add Student"

| Step | What happens | File |
|---|---|---|
| 1 | The user fills in the Add Student form and clicks **Save**. The form has `method=POST`, hidden `action=add_student` and a `csrf_token`. | `views/students.php` |
| 2 | The browser sends the POST to `index.php`. | browser |
| 3 | `requireAuth()` confirms the session. `verifyCsrfToken()` confirms the token. `requireProgramHead()` confirms the role. | `config/security.php` |
| 4 | `switch ($action)` picks `case 'add_student'`. The inputs are cleaned (`cleanStr`, `cleanInt`, `cleanStudentNo`). | `index.php` |
| 5 | `Student::create()` checks for duplicates, then runs `INSERT INTO students (...) VALUES (?, ?, ...)` through `dbInsert()` and PDO. | `models/Student.php`, `config/app.php` |
| 6 | MySQL stores the row. | MySQL |
| 7 | `flash('success', ...)` stores a message, then `redirect(['page'=>'students'])` runs. | `config/security.php` |
| 8 | The browser makes a new GET for `index.php?page=students`. | browser |
| 9 | `case 'students'` runs `Student::getAll()` (`SELECT ... FROM students`) and includes `views/students.php`. | `index.php`, model |
| 10 | The view builds the HTML into `$content`. `layout.php` wraps it and prints the final page. Output is escaped with `sanitize()`, which prevents XSS. | `views/` |
| 11 | The browser renders the HTML. `main.js` adds live search, auto-dismissing messages and delete confirmations. | `assets/js/main.js` |

**Short version:** click -> form POST -> `index.php` (guard, CSRF, action) -> model -> PDO prepared statement -> MySQL -> flash + redirect -> `index.php` GET -> model SELECT -> view -> `layout.php` -> HTML in the browser.

## 5. Security features to mention in a defense

- Prepared statements for all SQL (no SQL injection).
- `password_hash` / `password_verify` (bcrypt), with passwords never stored in plain text.
- CSRF token on every POST.
- `sanitize()` escapes every value printed into HTML (XSS).
- `session_regenerate_id(true)` after login, plus a 30-minute idle timeout.
- Login lockout per IP, a delay on failure, and a `login_activity` audit table.
- Role checks on the server: `requireProgramHead()` and `requireSuperAdmin()`. Hiding a menu link is not security.
- Page whitelist (`$validPages`).

## 6. Where to read next

- `home.php`: login form, lockout, authentication.
- `config/security.php`: session, CSRF, role guards, flash, redirects.
- `config/app.php`: constants, PDO helpers (`dbQuery`, `dbExecute`, `dbInsert`).
- `index.php`: router with POST actions and GET pages.
- `models/`: SQL and rules (`Student`, `Grade`, `RulesEngine`, ...).
- `views/layout.php` and `views/*.php`: HTML.
