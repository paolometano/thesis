<?php
/**
 * config/app.php
 * ───────────────────────────────────────────────────────────────────
 * BSCS Academic Advising System v10.1 — Silay Institute
 * Central Configuration, Database Helper, and Utility Functions
 *
 * FUNCTION FLOW / AGOS SANG MGA FUNCTION
 * EN: Define app/database/rule settings -> convert and validate grades -> open
 * PDO connection -> run prepared queries/writes -> audit admin changes -> render
 * database errors safely and write application logs.
 * IL: I-set ang app/database/rules -> i-convert kag i-validate ang grades ->
 * magkuha sang PDO connection -> mag-query ukon magsulat sa database ->
 * mag-audit sang admin changes -> magpakita sang ligtas nga DB errors kag logs.
 * FUNCTION MAP / MAPA SANG MGA FUNCTION
 * rawToGpe/isPassed: convert a raw grade and decide pass/fail.
 * db/dbQuery/dbExecute/dbInsert: connect once, read rows, write rows, return insert ID.
 * cleanProgramHeadId/createProgramHead: validate account ID and create a hashed account.
 * recordAdminAudit: persist administrative activity; renderDbError/appLog: report failures.
 * Ilonggo: i-convert ang grado; magbasa/magsulat paagi sa PDO; maghimo sang account nga
 * hashed ang password; irekord ang admin action; kag ipakita/i-log ang mga error.
 *
 * ── XAMPP SETUP ──────────────────────────────────────────────────
 *  1. Place folder inside:  C:/xampp/htdocs/bscs_advising/
 *  2. Import database.sql via phpMyAdmin
 *  3. Open browser:  http://localhost/bscs_advising/
 *  4. Configure a unique administrator password before using the system.
 *
 * ── PHILIPPINE GRADING SCALE (Silay Institute) ───────────────────
 *  Raw grade (100-point) → Grade Point Equivalent (GPE)
 *  100 = 1.0 (Highest)  …  75 = 3.5 (Minimum Passing)
 *  74 and below = 5.0 (FAILED)
 *
 * ── CURRENT RULES ────────────────────────────────────────────────
 *  - Database setup guidance uses the configured DB_NAME.
 *  - Risk GWA thresholds are evaluated at one-decimal precision.
 *  - Semester unit-load caps are configured centrally below.
 */

declare(strict_types=1);

// Safety check: this file must be loaded via APP_ROOT, not opened directly in browser
if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

// ── Timezone ──────────────────────────────────────────────────────────────────
define('APP_TIMEZONE', 'Asia/Manila');
date_default_timezone_set(APP_TIMEZONE);

// ── Database Connection Settings ──────────────────────────────────────────────
// Change these values if your XAMPP MySQL uses different credentials
define('DB_HOST',    'localhost');
define('DB_PORT',    3306);
define('DB_NAME',    'advising');    // Must match the database imported from database.sql
define('DB_USER',    'root');           // Default XAMPP MySQL username
define('DB_PASS',    '');               // Default XAMPP MySQL password (blank by default)
define('DB_CHARSET', 'utf8mb4');        // Supports Filipino characters and special symbols

// ── Application Info ──────────────────────────────────────────────────────────
define('APP_NAME',          'BSCS Adviser');
define('APP_SCHOOL',        'Silay Institute, Inc.');
define('APP_VERSION',       '10.1');
define('APP_ENV',           'production');   // Set to 'development' for detailed error messages during testing
define('APP_ACADEMIC_YEAR', '2025-2026');
define('APP_SEMESTER',      '1st Semester');
define('REPORTS_DIR',       APP_ROOT . DIRECTORY_SEPARATOR . 'reports' . DIRECTORY_SEPARATOR);
define('LOGS_DIR',          APP_ROOT . DIRECTORY_SEPARATOR . 'logs'    . DIRECTORY_SEPARATOR);

// ── Philippine Grading Scale (Silay Institute Official Scale) ─────────────────
//
// This is a lookup table: raw score → Grade Point Equivalent (GPE)
// Example: a raw score of 85 gives a GPE of 2.5
//
// Grades below 75 are NOT in this table — they automatically become 5.0 (FAILED).
define('GPE_TABLE', [
    100 => 1.0,  99 => 1.1,  98 => 1.2,  97 => 1.3,  96 => 1.4,
     95 => 1.5,  94 => 1.6,  93 => 1.7,  92 => 1.8,  91 => 1.9,
     90 => 2.0,  89 => 2.1,  88 => 2.2,  87 => 2.3,  86 => 2.4,
     85 => 2.5,  84 => 2.6,  83 => 2.7,  82 => 2.8,  81 => 2.9,
     80 => 3.0,  79 => 3.1,  78 => 3.2,  77 => 3.3,  76 => 3.4,
     75 => 3.5,
]);

// The lowest raw grade that still counts as PASSING (75 out of 100)
define('MIN_PASSING_RAW', 75);

// ── Risk Classification Thresholds (Academic Standing boundaries) ─────────────
//
// GWA is rounded to one decimal before risk classification. HIGH requires BOTH thresholds.
define('HIGH_RISK_GWA_THRESHOLD',    3.5);
define('MEDIUM_RISK_GWA_THRESHOLD',  3.1);

// HIGH risk requires this many failed subjects AND the HIGH GWA threshold.
define('HIGH_RISK_FAILED_THRESHOLD', 3);

// ── Maximum Semester Unit Load Caps ───────────────────────────────────────────
define('MAX_REGULAR_UNIT_LOAD',    24);
define('MAX_GRADUATING_UNIT_LOAD', 27);
define('MAX_AT_RISK_UNIT_LOAD',    18);

// ── Choke-point Subjects ──────────────────────────────────────────────────────
//
// These are critical "bottleneck" subjects in the curriculum.
// Failing them may delay progress through downstream prerequisite sequences.
// They are flagged with ⚡ in the audit view to draw attention.
define('CHOKE_POINTS', [
    'CSC 03', 'CSC 04', 'CSP 03', 'CSP 04',
    'CSP 09', 'CSP 10', 'CSP 14', 'CSP 15',
    'CSP 07',
]);

// ── Session Settings ──────────────────────────────────────────────────────────
define('SESSION_LIFETIME', 1800);           // Auto-logout after 30 minutes of inactivity
define('SESSION_NAME',     'bscs_sid');     // Name of the session cookie

// ── Admin Login Credentials ───────────────────────────────────────────────────
//
// The administrator password is stored as a bcrypt hash, not plain text.
// The repository is public. Treat this hash as exposed and replace it with a
// newly generated hash for a unique password before using real accounts.
// Generate one with: password_hash('your-unique-password', PASSWORD_DEFAULT)
define('ADMIN_USER', 'admin');
define('ADMIN_HASH', '$2y$12$uGCO8SHRjS/uAM7/JFCGbO4rX9XKUWOtoSwnEDGNH6OxChWLkeG7q');

// ── Subject/Grade Status Labels ───────────────────────────────────────────────
// Possible statuses a course can have in the audit results
define('STATUS_PASSED',   'PASSED');    // Student passed
define('STATUS_FAILED',   'FAILED');    // Student failed
define('STATUS_ELIGIBLE', 'ELIGIBLE'); // No grade recorded; unmet prerequisites are reported separately
define('STATUS_INC',      'INC');       // Incomplete grade
define('STATUS_DROPPED',  'DROPPED');   // Student dropped the subject
define('STATUS_PENDING',  'PENDING');   // No grade entered yet

// Delay after failed login (prevents automated brute-force attacks)
define('LOGIN_FAIL_DELAY', 1);   // 1 second delay

// =============================================================================
// UTILITY: rawToGpe()
// Converts a raw 100-point grade to a Grade Point Equivalent (GPE).
// =============================================================================

/**
 * rawToGpe()
 *
 * Looks up the GPE for a given raw grade.
 * Any grade below 75 (not in the table) returns 5.0 (FAILED).
 *
 * Examples:
 *   rawToGpe(85)  → 2.5
 *   rawToGpe(100) → 1.0
 *   rawToGpe(74)  → 5.0  (FAILED)
 *
 * @param int $raw  Raw grade from 1–100
 * @return float    GPE from 1.0–5.0
 */
function rawToGpe(int $raw): float
{
    $table = GPE_TABLE;

    if (isset($table[$raw])) {
        return $table[$raw];
    }

    // Below 75 = FAILED
    return 5.0;
} // end of rawToGpe()

/**
 * isPassed()
 *
 * Returns true if the raw grade is 75 or above (passing).
 *
 * @param int $raw  Raw grade from 1–100
 * @return bool
 */
function isPassed(int $raw): bool
{
    return $raw >= MIN_PASSING_RAW;
} // end of isPassed()

// =============================================================================
// DATABASE LAYER — PDO Singleton Functions
// =============================================================================
//
// These helper functions wrap PDO so you don't need to write
// boilerplate code every time you query the database.

/**
 * db()
 *
 * Returns the shared PDO database connection.
 * Creates the connection on first call; reuses it on subsequent calls.
 * (This is called the "singleton" design pattern.)
 *
 * @return PDO
 * @throws RuntimeException if the database cannot be reached
 */
function db(): PDO
{
    /*
     * DATABASE CALL CHAIN:
     * db() creates the PDO singleton used by dbQuery(), dbExecute(), and dbInsert().
     * Models call these helpers with SQL plus parameter arrays.
     * PDO converts placeholders safely and fetches associative rows.
     * Connection failures become RuntimeException and are logged at the caller.
     */
    static $pdo = null;  // Stays alive for the entire page request

    if ($pdo !== null) {
        return $pdo;  // Already connected — return existing connection
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST, 
        DB_PORT, 
        DB_NAME, 
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // SQL errors → PHP exceptions
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,          // Results as named arrays
            PDO::ATTR_EMULATE_PREPARES   => false,                      // True prepared statements (safer)
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]);
    } catch (PDOException $e) {
        appLog('error', 'DB connection failed: ' . $e->getMessage());
        // The error message uses the configured database name from DB_NAME.
        throw new RuntimeException(
            'Cannot connect to MySQL. Please check: ' .
            '(1) XAMPP MySQL is running, ' .
            '(2) database "' . DB_NAME . '" was imported from database.sql, ' .
            '(3) DB credentials in config/app.php are correct.'
        );
    }

    return $pdo;
} // end of db()

/**
 * dbQuery()
 *
 * Runs a SELECT query and returns all matching rows.
 * Use ? placeholders — values are passed separately to prevent SQL injection.
 *
 * Example:
 *   $students = dbQuery('SELECT * FROM students WHERE year_level = ?', [2]);
 *
 * @param string $sql     SQL SELECT statement with ? placeholders
 * @param array  $params  Values to fill in the ? placeholders
 * @return array          All matching rows as associative arrays
 */
function dbQuery(string $sql, array $params = []): array
{
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        appLog('error', 'dbQuery failed: ' . $e->getMessage(), ['sql' => substr($sql, 0, 200)]);
        throw new RuntimeException('Database query error: ' . $e->getMessage());
    }
} // end of dbQuery()

/**
 * dbExecute()
 *
 * Runs INSERT, UPDATE, or DELETE.
 * Returns how many rows were changed.
 *
 * @param string $sql     SQL statement with ? placeholders
 * @param array  $params  Values for the placeholders
 * @return int            Number of affected rows
 */
function dbExecute(string $sql, array $params = []): int
{
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    } catch (PDOException $e) {
        appLog('error', 'dbExecute failed: ' . $e->getMessage(), ['sql' => substr($sql, 0, 200)]);
        throw new RuntimeException('Database execute error: ' . $e->getMessage());
    }
} // end of dbExecute()

/**
 * dbInsert()
 *
 * Runs INSERT and returns the new row's auto-increment ID.
 *
 * @param string $sql     INSERT SQL with ? placeholders
 * @param array  $params  Values for the placeholders
 * @return int            The ID of the new row
 */
function dbInsert(string $sql, array $params = []): int
{
    dbExecute($sql, $params);
    return (int) db()->lastInsertId();
} // end of dbInsert()

/**
 * registerProgramHead()
 *
 * Creates a new Program Head login account in the database.
 * Passwords are hashed before storage (never saved as plain text).
 *
 * @throws Exception on invalid input
 */
function cleanProgramHeadId(string $value): string
{
    $value = strtoupper(trim($value));
    return preg_match('/^[A-Z0-9][A-Z0-9-]{2,39}$/', $value) ? $value : '';
} // end of cleanProgramHeadId()

function createProgramHead(array $data): int
{
    $programHeadId = cleanProgramHeadId((string)($data['program_head_id'] ?? ''));
    $username = cleanStr((string)($data['username'] ?? ''), 80);
    $firstName = cleanStr((string)($data['first_name'] ?? ''), 60);
    $lastName = cleanStr((string)($data['last_name'] ?? ''), 60);
    $middleInitial = cleanStr((string)($data['middle_initial'] ?? ''), 5);
    $password = (string)($data['password'] ?? '');
    if ($programHeadId === '' || $username === '' || $firstName === '' || $lastName === '') {
        throw new InvalidArgumentException('Program Head ID, username, first name, and last name are required.');
    }
    if (strlen($password) < 12) {
        throw new InvalidArgumentException('Initial passwords must be at least 12 characters.');
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($hash === false) throw new RuntimeException('Unable to securely create the password.');
    return dbInsert(
        'INSERT INTO program_heads
         (program_head_id, username, last_name, first_name, middle_initial, password_hash, is_active, password_change_required)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$programHeadId, $username, $lastName, $firstName, $middleInitial, $hash,
         !empty($data['is_active']) ? 1 : 0, !empty($data['password_change_required']) ? 1 : 0]
    );
} // end of createProgramHead()

function recordAdminAudit(string $action, string $targetType, ?int $targetId = null, array $details = []): void
{
    dbExecute(
        'INSERT INTO administrative_audit_logs (actor_role, actor_name, action, target_type, target_id, details, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [currentRole(), (string)($_SESSION['username'] ?? 'system'), $action, $targetType, $targetId,
         $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
         filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null]
    );
} // end of recordAdminAudit()

/**
 * renderDbError()
 *
 * Returns a full HTML error page for database connection failures.
 * Displayed to the user instead of a PHP crash screen.
 *
 * @param string $msg  Error message to display
 * @return string      HTML string
 */
function renderDbError(string $msg): string
{
    $safe = htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $dbNameSafe = htmlspecialchars(DB_NAME, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Database Error — BSCS Adviser</title>
  <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:"Segoe UI",sans-serif;background:#0f172a;color:#f8fafc;
         display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
    .box{background:#1e293b;border:1px solid #ef4444;border-radius:12px;
         padding:40px 36px;max-width:640px;width:100%;text-align:center}
    h2{color:#ef4444;font-size:20px;margin-bottom:14px}
    p{color:#94a3b8;font-size:14px;line-height:1.7;margin-bottom:10px}
    ol{text-align:left;color:#94a3b8;font-size:13px;margin:16px 0;padding-left:22px;line-height:2.2}
    code{background:#0f172a;border:1px solid #334155;padding:12px 16px;border-radius:8px;
         display:block;text-align:left;font-size:12px;color:#94a3b8;margin-top:10px;word-break:break-all}
  </style>
</head>
<body>
  <div class="box">
    <h2>&#9888; MySQL Connection Failed</h2>
    <p>The application cannot reach the database. Follow these steps to fix it:</p>
    <ol>
      <li>Open <strong>XAMPP Control Panel</strong></li>
      <li>Click <strong>Start</strong> next to <strong>Apache</strong> and <strong>MySQL</strong></li>
      <li>Open <strong>phpMyAdmin</strong> → Import tab → Select <code>database.sql</code> → Click Go</li>
      <li>Make sure the database name is <strong>{$dbNameSafe}</strong></li>
      <li>Verify DB credentials in <code>config/app.php</code> are correct</li>
    </ol>
    <code>{$safe}</code>
  </div>
</body>
</html>
HTML;
} // end of renderDbError()

/**
 * appLog()
 *
 * Writes a timestamped log entry to the /logs/ folder.
 * Creates a new file each day: logs/app_2025-01-15.log
 *
 * @param string $level  'info', 'warning', 'error', or 'exception'
 * @param string $msg    The message to log
 * @param array  $ctx    Optional extra context (e.g. student ID, SQL snippet)
 */
function appLog(string $level, string $msg, array $ctx = []): void
{
    try {
        if (!is_dir(LOGS_DIR) && !@mkdir(LOGS_DIR, 0755, true)) return;
        if (!is_writable(LOGS_DIR)) return;

        $logFile  = LOGS_DIR . 'app_' . date('Y-m-d') . '.log';
        $ts       = date('Y-m-d H:i:s');
        $ip       = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'CLI';
        $cleanMsg = str_replace(["\n", "\r"], ' ', $msg);
        $ctxStr   = !empty($ctx) ? ' | ' . json_encode($ctx, JSON_UNESCAPED_UNICODE) : '';
        $lvl      = strtoupper($level);

        @file_put_contents(
            $logFile,
            "[{$ts}][{$lvl}][{$ip}] {$cleanMsg}{$ctxStr}\n",
            FILE_APPEND | LOCK_EX
        );
    } catch (Throwable) {
        // Never let logging failures crash the application
    }
} // end of appLog()
