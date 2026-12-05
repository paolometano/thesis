# BSCS Academic Advising System - Study Guide

## 1. System purpose

The system supports academic advising by storing student records, grades, curriculum data, prerequisites, transfer credits, and course recommendations.

The main decision flow is:

Student record -> academic records -> prerequisite checking -> risk classification -> recommendation -> adviser review

## 2. Main folders

- `config/`: application settings, database connection, security helpers.
- `models/`: database models and decision logic.
- `views/`: pages displayed inside the application layout.
- `assets/`: CSS, JavaScript, and images.
- `logs/`: application events and errors.
- `docs/`: study and maintenance guides.

## 3. Main PHP files

### `home.php`

Program Head/Admin login page and authentication entry point. Teachers use the separate `teacher_login.php` sign-in. Students do not have portal accounts or student-facing login routes.

Student records, grades, enrollment, curriculum, advising, and transfer-credit information remain available through authenticated staff workflows. The student table's `is_active` flag remains because staff roster and assignment workflows use it.

### `register_prog_head.php`

Creates Program Head accounts.

Study points:
- Input is cleaned before use.
- The account is created for the BSCS advising role.
- Password must be at least 8 characters.
- Password confirmation must match.
- Duplicate last name is rejected.
- Password is stored as a bcrypt hash.

### `index.php`

Front controller for authenticated pages.

Study points:
- Every protected request passes `requireAuth()`.
- GET pages are restricted by a whitelist.
- POST actions require CSRF validation.
- Student-record actions verify that the target record exists and are limited to authorized staff roles.
- AJAX endpoints return JSON and require authentication.

### `models/RulesEngine.php`

Contains the academic decision rules.

Study points:
- A passed prerequisite is checked before marking prerequisite requirements as satisfied.
- Transfer-credit records can count as passed.
- Course status is calculated from grades and curriculum data.
- Risk classification is based on the configured academic rules.
- The rule engine can explain why a student receives a risk classification.

### `models/TeacherAdvising.php`

Stores teacher intervention requests separately from grades and the existing Program Head advising sessions.
The model uses active `teacher_assignments` to identify eligible teachers, retains unassigned and needs-reassignment requests,
checks teacher ownership before a response, and records assignment changes and responses in request history.
Applying a teacher advising request never updates grades, GWA, or academic risk.

For existing databases, apply `migrations/20261127_teacher_advising_requests.sql` after the teacher portal and Program Head tables are present.
The Program Head creates and tracks referrals from a student's audit; teachers respond to requests assigned to their active accounts from `teacher_portal.php`.

## 4. Authentication flow

1. User opens `home.php`.
2. The server starts a protected session.
3. User submits username and password.
4. CSRF token is checked.
5. Input is validated.
6. Credentials are checked against the administrator account or `program_heads`.
7. `loginUser()` clears the old session state and regenerates the session ID.
8. The user's role is stored in the new authenticated session.
9. User is redirected to the dashboard.

## 5. Why session regeneration matters

The session ID changes when authentication succeeds. This reduces the risk of session fixation.

The important function is:

```php
session_regenerate_id(true);
```

## 6. Why passwords are hashed

The database does not need the original password. It stores a password hash.

Registration uses:

```php
password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
```

Login uses:

```php
password_verify($password, $storedHash);
```

## 7. Why prepared statements are used

Database values are passed separately from SQL statements.

Example:

```php
$dbRows = dbQuery(
    'SELECT * FROM students WHERE student_id = ?',
    [$studentId]
);
```

The `?` placeholder and parameter array help prevent SQL injection.

## 8. BSCS-only data scope

The installation contains BSCS student and curriculum records only.

Example:

```php
if (!studentExists($student)) {
    // Reject access
}
```

The existence check rejects unknown student IDs; administrator-only routes have
separate server-side role checks.

## 9. Rule-based advising

The rule engine is explainable because each result can be traced to stored academic conditions.

Risk classification uses the failed/INC/DRP counts, the year level, and the configured GWA thresholds (any one condition in a rule is sufficient):

- HIGH: Year 4 with at least 1 failed, INC, or dropped subject; any year with at least 3 failed subjects or at least 3 combined failed/INC/dropped subjects; or any year with a one-decimal GWA of at least 3.6.
- MEDIUM (when HIGH does not apply): at least 1 failed, INC, or dropped subject, or a one-decimal GWA of at least 3.1.
- LOW: neither the MEDIUM nor HIGH condition is met.

For example, a Year 4 student with one failed subject is HIGH regardless of GWA. For Years 1–3, 1–2 failed subjects are MEDIUM unless another HIGH condition applies; 3 or more failed subjects are HIGH. Year 4 back-subject/summer-class advice remains the prioritized academic-standing label.

An ungraded course remains ELIGIBLE as a record status; missing prerequisites
are shown separately as advising information and do not alter that status.

The system should show the reason when possible so the Program Head can review the decision.

## 10. Development checklist

Before a thesis demonstration:

- Start Apache and MySQL in XAMPP.
- Confirm database `rulebased_advising` exists.
- Confirm `config/app.php` matches the local MySQL credentials.
- Confirm the assets load correctly.
- For an existing multi-program installation, back up the database, review the
  preview queries, then manually run `upgrade_bscs_only.sql`. It permanently
  deletes non-BSCS rows and is never run automatically.
- Test administrator login.
- Test BSCS adviser registration and login.
- Test failed login.
- Test session timeout.
- Test authorized staff student-record creation and editing.
- Test grade entry.
- Test prerequisite evaluation.
- Test HIGH, MEDIUM, and LOW classification at the documented failed-subject and GWA boundaries.
- Test transfer credits.
- Test report/export pages.
- Check `logs/` after testing.

## 11. Thesis defense questions to study

### Why use a rule-based decision support approach?

Because academic conditions can be represented as explicit rules. This makes the result consistent, traceable, and easier for an adviser to review.

### Why use prerequisites?

Prerequisite checking prevents the advising process from treating a course as ready when required earlier courses have not been passed.

### Why use a separate RulesEngine class?

It separates academic decision logic from page presentation and database form handling. This makes the rules easier to test and maintain.

### Why use MySQL?

MySQL provides structured storage for students, courses, grades, prerequisites, and related academic records. In this project it also works well with the XAMPP development environment.

### Why use CSRF protection?

It helps stop another website from making unwanted form submissions through an authenticated browser session.

### How is access authorization handled?

Student actions verify the target record, while administrator routes additionally
require the `super_admin` role on the server. Hiding navigation links is not an
authorization check.
