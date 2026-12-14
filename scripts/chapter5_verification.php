<?php
/**
 * scripts/chapter5_verification.php
 * ---------------------------------
 * PURPOSE: Reproducible verification suite whose output is reported in Thesis Chapter V.
 *          Run from the project root with:  php scripts/chapter5_verification.php
 *
 * REQUIRES: the MySQL/MariaDB database imported from database.sql (+ migrations), because
 *           sections 3, 4, 5 and 6 read/write the real tables through PDO.
 *
 * SECTIONS
 *   1. GWA/GPE conversion  - every raw grade 1..100 against the Silay grading scale.
 *   2. Risk classification - exhaustive truth table compared with an independent oracle.
 *   3. Prerequisite chains - RulesEngine BFS vs. an independent DFS over the prerequisites table.
 *   4. End-to-end audit    - sample students: DB -> Grade::getSummary -> RulesEngine -> risk/standing.
 *   5. Persistence (TC-10) - AdvisingRecord create / read back / status update / clean-up.
 *   6. Security checks     - SQL-injection strings, XSS escaping, password hashing, CSRF compare.
 *   7. Performance         - timing of classifyRisk() and a full-curriculum audit per student.
 *
 * Exit code 0 = every check passed; 1 = at least one failure.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/security.php';
require_once APP_ROOT . '/models/Course.php';
require_once APP_ROOT . '/models/Grade.php';
require_once APP_ROOT . '/models/Student.php';
require_once APP_ROOT . '/models/RulesEngine.php';
require_once APP_ROOT . '/models/AdvisingRecord.php';

$totalChecks = 0;
$totalFailed = 0;

/** Records one check, prints a FAIL line (only failures are printed individually). */
function check(bool $ok, string $label): bool
{
    global $totalChecks, $totalFailed;
    $totalChecks++;
    if (!$ok) {
        $totalFailed++;
        echo "    FAIL: {$label}\n";
    }
    return $ok;
} // end of check()

/** Prints a section heading. */
function heading(string $text): void
{
    echo "\n=== {$text} ===\n";
} // end of heading()

/* ───────────── 1. GWA / GPE conversion ───────────── */
heading('1. GPE conversion (raw 1..100)');
$n = 0; $bad = 0;
for ($raw = 1; $raw <= 100; $raw++) {
    // Independent expectation: 100 -> 1.0 and one point lower adds 0.1 down to 75 -> 3.5; below 75 -> 5.0.
    $expected = $raw >= 75 ? round(1.0 + (100 - $raw) * 0.1, 1) : 5.0;
    $okGpe  = abs(rawToGpe($raw) - $expected) < 0.0001;
    $okPass = isPassed($raw) === ($raw >= 75);
    $n++;
    if (!check($okGpe && $okPass, "raw {$raw}")) $bad++;
}
echo "  Raw grades tested: {$n}; mismatches: {$bad}\n";

/* ───────────── 2. Risk classification truth table ───────────── */
heading('2. classifyRisk() exhaustive truth table');

/** Independent oracle based on the approved academic advising risk rules.
 * HIGH requires BOTH at least three failed subjects AND a rounded GWA >= 3.5.
 * INC/DRP and Year 4 back-subject advice are separate triggers, not HIGH criteria.
 */
function oracleRisk(?float $gwa, int $failed, int $year, int $inc, int $drp): string
{
    $g = $gwa === null ? null : round($gwa, 1);

    if ($failed >= 3 && $g !== null && $g >= 3.5) return 'HIGH';
    if ($failed >= 1 || $inc >= 1 || $drp >= 1) return 'MEDIUM';
    if ($g !== null && $g >= 3.1) return 'MEDIUM';
    return 'LOW';
} // end of oracleRisk()

$gwaValues = [null];
for ($g = 1.0; $g <= 5.0001; $g += 0.05) $gwaValues[] = round($g, 2);
$cases = 0; $mismatch = 0; $dist = ['LOW' => 0, 'MEDIUM' => 0, 'HIGH' => 0];
foreach ($gwaValues as $gwa) {
    for ($failed = 0; $failed <= 5; $failed++) {
        for ($inc = 0; $inc <= 2; $inc++) {
            for ($drp = 0; $drp <= 2; $drp++) {
                for ($year = 1; $year <= 4; $year++) {
                    $actual = RulesEngine::classifyRisk($gwa, $failed, $year, $inc, $drp);
                    $expect = oracleRisk($gwa, $failed, $year, $inc, $drp);
                    $cases++;
                    $dist[$actual]++;
                    if (!check($actual === $expect, "gwa=" . var_export($gwa, true) . " f={$failed} inc={$inc} drp={$drp} y={$year}")) $mismatch++;
                }
            }
        }
    }
}
echo "  Combinations tested: {$cases}; mismatches: {$mismatch}\n";
echo "  Output distribution: LOW={$dist['LOW']}, MEDIUM={$dist['MEDIUM']}, HIGH={$dist['HIGH']}\n";
$valid = true;
foreach ($gwaValues as $gwa) {
    $r = RulesEngine::classifyRisk($gwa, 0, 1, 0, 0);
    if (!in_array($r, ['LOW', 'MEDIUM', 'HIGH'], true)) $valid = false;
}
check($valid, 'every output is one of LOW/MEDIUM/HIGH (gap-free)');
echo "  Gap-free (no undefined result): " . ($valid ? 'yes' : 'NO') . "\n";

/* ───────────── 3. Prerequisite chains ───────────── */
heading('3. Prerequisite chain resolution vs. independent DFS');
$rows = dbQuery('SELECT p.course_id, p.required_course_id, c.course_code
                   FROM prerequisites p JOIN courses c ON c.course_id = p.required_course_id');
$map = [];
$codeOf = [];
foreach ($rows as $r) {
    $map[(int)$r['course_id']][] = ['required_course_id' => (int)$r['required_course_id'], 'course_code' => $r['course_code']];
    $codeOf[(int)$r['required_course_id']] = $r['course_code'];
}
/** Independent ancestor finder (iterative DFS over raw prerequisite rows). */
$ancestors = function (int $cid) use ($map): array {
    $seen = []; $stack = [$cid];
    while ($stack) {
        $c = array_pop($stack);
        foreach ($map[$c] ?? [] as $p) {
            if (!isset($seen[$p['required_course_id']])) {
                $seen[$p['required_course_id']] = true;
                $stack[] = $p['required_course_id'];
            }
        }
    }
    return array_keys($seen);
};
$courseIds = array_map(fn($r) => (int)$r['course_id'], dbQuery('SELECT course_id FROM courses'));
$withPrereq = 0; $chainBad = 0; $maxDepth = 0;
foreach ($courseIds as $cid) {
    $res = RulesEngine::getMultiLevelPrereqs($cid, [], $map);        // empty gradeMap = nothing passed
    $codes = array_unique(array_merge($res['direct'], $res['transitive_chain']));
    $exp = array_map(fn($id) => $codeOf[$id] ?? (string)$id, $ancestors($cid));
    sort($codes); sort($exp);
    if (!empty($map[$cid])) $withPrereq++;
    if (!check($codes === $exp, "course {$cid}")) $chainBad++;
    $maxDepth = max($maxDepth, count($exp));
}
echo "  Courses checked: " . count($courseIds) . "; with prerequisites: {$withPrereq}; mismatches: {$chainBad}\n";
echo "  Largest ancestor set for one course: {$maxDepth} subjects\n";
// Passed-prerequisite handling: when every ancestor is passed, nothing may be reported missing.
$deep = 0; $deepCid = 0;
foreach ($courseIds as $cid) { $a = count($ancestors($cid)); if ($a > $deep) { $deep = $a; $deepCid = $cid; } }
$allPassed = [];
foreach ($ancestors($deepCid) as $aid) $allPassed[$aid] = ['is_passed' => 1, 'grade_text' => null];
$res = RulesEngine::getMultiLevelPrereqs($deepCid, $allPassed, $map);
check($res['direct'] === [] && $res['transitive_chain'] === [], 'no missing prerequisites when all passed');
// Credited (transfer) prerequisite handling.
$credited = [];
foreach ($ancestors($deepCid) as $aid) $credited[$aid] = ['is_passed' => 0, 'grade_text' => 'CREDITED'];
$res = RulesEngine::getMultiLevelPrereqs($deepCid, $credited, $map);
check($res['direct'] === [] && $res['transitive_chain'] === [], 'CREDITED counts as satisfied');
// Failed prerequisite must be reported.
$failedMap = $allPassed;
$firstAnc = $ancestors($deepCid)[0];
$failedMap[$firstAnc] = ['is_passed' => 0, 'grade_text' => null];
$res = RulesEngine::getMultiLevelPrereqs($deepCid, $failedMap, $map);
check(count($res['direct']) + count($res['transitive_chain']) >= 1, 'failed prerequisite is reported');
echo "  Pass / credited / failed prerequisite handling (deepest course): checked\n";

/* ───────────── 4. End-to-end audit on sample students ───────────── */
heading('4. End-to-end audit of seeded sample students (real database)');
$expectedRisk = [
    'SAMPLE-HIGH-01' => 'HIGH', 'SAMPLE-HIGH-ONE-FAILED-01' => 'MEDIUM',
    'SAMPLE-MED-01' => 'MEDIUM', 'SAMPLE-MED-02' => 'MEDIUM',
    'SAMPLE-SUMMA-01' => 'LOW', 'SAMPLE-MAGNA-01' => 'LOW', 'SAMPLE-CUM-01' => 'LOW', 'SAMPLE-GOOD-01' => 'LOW',
];
$expectedStanding = [
    'SAMPLE-SUMMA-01' => 'Summa Cum Laude', 'SAMPLE-MAGNA-01' => 'Magna Cum Laude',
    'SAMPLE-CUM-01' => 'Cum Laude', 'SAMPLE-GOOD-01' => 'Good Standing',
];
printf("  %-27s %-4s %-5s %-6s %-7s %-16s %s\n", 'Student', 'Yr', 'GWA', 'Failed', 'Risk', 'Standing', 'Result');
$e2eBad = 0;
foreach ($expectedRisk as $no => $risk) {
    $s = dbQuery('SELECT student_id, year_level FROM students WHERE student_no = ?', [$no])[0] ?? null;
    if (!check($s !== null, "{$no} exists")) { $e2eBad++; continue; }
    $sid = (int)$s['student_id'];
    $summary = Grade::getSummary($sid, true);
    // Independent GWA from raw SQL (unit-weighted mean of GPE, one decimal).
    $ind = dbQuery('SELECT ROUND(SUM(g.gpe * c.units) / SUM(c.units), 1) AS gwa
                      FROM grades g JOIN courses c ON c.course_id = g.course_id
                     WHERE g.student_id = ? AND g.raw_grade IS NOT NULL', [$sid])[0]['gwa'] ?? null;
    $gwaOk = $ind !== null && abs((float)$summary['gwa'] - (float)$ind) < 0.0001;
    $audit = RulesEngine::auditStudent($sid);
    $failed = 0; $inc = 0; $drp = 0;
    foreach ($audit as $row) {
        if ($row['status'] === STATUS_FAILED) $failed++;
        if ($row['status'] === STATUS_INC) $inc++;
        if ($row['status'] === STATUS_DROPPED) $drp++;
    }
    $actual   = RulesEngine::classifyRisk($summary['gwa'], $failed, (int)$s['year_level'], $inc, $drp);
    $standing = RulesEngine::getStanding($summary['gwa']);
    $ok = $gwaOk && $actual === $risk && (!isset($expectedStanding[$no]) || $standing === $expectedStanding[$no]);
    if (!check($ok, $no)) $e2eBad++;
    printf("  %-27s %-4s %-5s %-6s %-7s %-16s %s\n", $no, $s['year_level'], $summary['gwa'], $failed, $actual, $standing, $ok ? 'PASS' : 'FAIL');
}
echo "  Sample students checked: " . count($expectedRisk) . "; failures: {$e2eBad}\n";

/* ───────────── 5. Persistence (TC-10) ───────────── */
heading('5. TC-10 Advising record persistence (real database)');
$sid = (int)dbQuery("SELECT student_id FROM students WHERE student_no = 'SAMPLE-HIGH-01'")[0]['student_id'];
$before = count(AdvisingRecord::getForStudent($sid));
$newId = AdvisingRecord::create([
    'student_id' => $sid, 'adviser_name' => 'Chapter V Test', 'risk_level' => 'HIGH',
    'gwa_snapshot' => 3.9, 'failed_count_snapshot' => 3,
    'recommendation_summary' => 'Automated verification record',
    'action_taken' => 'Verification run', 'adviser_notes' => 'Created by chapter5_verification.php',
    'follow_up_date' => null, 'status' => 'OPEN',
]);
check($newId > 0, 'create() returned a new id');
$after = AdvisingRecord::getForStudent($sid);
check(count($after) === $before + 1, 'record count increased by one');
$found = null; foreach ($after as $r) if ((int)$r['advising_id'] === $newId) $found = $r;
check($found !== null && $found['risk_level'] === 'HIGH' && (float)$found['gwa_snapshot'] === 3.9
      && (int)$found['failed_count_snapshot'] === 3 && $found['status'] === 'OPEN', 'snapshot values read back unchanged');
AdvisingRecord::updateStatus($newId, $sid, 'FOLLOW_UP', date('Y-m-d', strtotime('+7 days')));
$upd = dbQuery('SELECT status, follow_up_date FROM advising_records WHERE advising_id = ?', [$newId])[0] ?? null;
check($upd !== null && $upd['status'] === 'FOLLOW_UP' && $upd['follow_up_date'] !== null, 'status/follow-up update persisted');
$rejected = false;
try { AdvisingRecord::create(['student_id' => $sid, 'adviser_name' => '', 'risk_level' => 'HIGH', 'status' => 'OPEN', 'action_taken' => 'x', 'adviser_notes' => 'x']); }
catch (RuntimeException $e) { $rejected = true; }
check($rejected, 'invalid record (empty adviser) is rejected');
$rejected2 = false;
try { AdvisingRecord::create(['student_id' => $sid, 'adviser_name' => 'A', 'risk_level' => 'EXTREME', 'status' => 'OPEN', 'action_taken' => 'x', 'adviser_notes' => 'x']); }
catch (RuntimeException $e) { $rejected2 = true; }
check($rejected2, 'invalid risk level is rejected');
dbExecute('DELETE FROM advising_records WHERE advising_id = ?', [$newId]);   // clean up the test row
check(count(AdvisingRecord::getForStudent($sid)) === $before, 'test record cleaned up');
echo "  Create, read-back, update, validation (2 negative cases) and clean-up: done\n";

/* ───────────── 6. Security checks ───────────── */
heading('6. Security controls (library level)');
$studentsBefore = (int)dbQuery('SELECT COUNT(*) c FROM students')[0]['c'];
$payloads = ["' OR '1'='1", "x'; DROP TABLE students; --", "1 OR 1=1", "\" OR \"\"=\"", "admin'--"];
$sqliBad = 0;
foreach ($payloads as $p) {
    $r = dbQuery('SELECT id FROM program_heads WHERE program_head_id = ? LIMIT 1', [$p]);
    if (!check($r === [], "payload returned rows: {$p}")) $sqliBad++;
    $r2 = dbQuery('SELECT student_id FROM students WHERE student_no = ?', [$p]);
    if (!check($r2 === [], "payload matched student: {$p}")) $sqliBad++;
}
check((int)dbQuery('SELECT COUNT(*) c FROM students')[0]['c'] === $studentsBefore, 'students table intact after injection attempts');
echo "  SQL-injection payloads: " . count($payloads) . " x 2 queries; rows returned or tables altered: {$sqliBad}\n";
$xss = '<script>alert(1)</script><img src=x onerror=alert(1)>';
$esc = sanitize($xss);
check(strpos($esc, '<') === false && strpos($esc, '>') === false, 'sanitize() escapes angle brackets');
echo "  XSS string escaped (no raw < or >): " . ((strpos($esc, '<') === false && strpos($esc, '>') === false) ? 'yes' : 'NO') . "\n";
$hash = password_hash('CorrectHorse-1234', PASSWORD_DEFAULT);
check(password_verify('CorrectHorse-1234', $hash) && !password_verify('wrong', $hash), 'password_verify accepts right and rejects wrong');
check(strpos($hash, '$2y$') === 0, 'bcrypt hash format');
check(password_verify('anything', ADMIN_HASH) === false && strpos(ADMIN_HASH, '$2y$') === 0, 'Super Admin credential stored as bcrypt hash');
echo "  Password hashing (bcrypt, verify right/wrong): checked\n";
check(hash_equals('abc123', 'abc123') && !hash_equals('abc123', 'abc124'), 'hash_equals CSRF compare');
$stored = dbQuery('SELECT password_hash FROM program_heads LIMIT 5');
$plain = 0; foreach ($stored as $r) if (strpos($r['password_hash'], '$2y$') !== 0) $plain++;
check($plain === 0, 'no stored Program Head password is plain text');

/* ───────────── 7. Performance ───────────── */
heading('7. Performance (this workspace; not a production benchmark)');
$t = microtime(true);
$iters = 200000;
for ($i = 0; $i < $iters; $i++) RulesEngine::classifyRisk(2.5 + ($i % 20) / 10, $i % 5, 1 + $i % 4, $i % 2, $i % 2);
$classifyMs = (microtime(true) - $t) * 1000;
printf("  classifyRisk(): %d calls in %.1f ms (%.4f ms per call)\n", $iters, $classifyMs, $classifyMs / $iters);
$ids = array_map(fn($r) => (int)$r['student_id'], dbQuery('SELECT student_id FROM students'));
$times = [];
foreach ($ids as $sid) {
    $t = microtime(true);
    RulesEngine::auditStudent($sid);
    $times[] = (microtime(true) - $t) * 1000;
}
sort($times);
printf("  Full-curriculum audit (54 courses) for %d students: mean %.1f ms, median %.1f ms, max %.1f ms\n",
    count($times), array_sum($times) / count($times), $times[intdiv(count($times), 2)], max($times));

echo "\n----------------------------------------------------\n";
echo "TOTAL CHECKS: {$totalChecks}   FAILED: {$totalFailed}\n";
echo $totalFailed === 0 ? "RESULT: ALL CHECKS PASSED\n" : "RESULT: FAILURES PRESENT\n";
exit($totalFailed === 0 ? 0 : 1);
