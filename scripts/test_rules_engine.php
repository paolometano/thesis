<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/models/Course.php';
require_once APP_ROOT . '/models/Grade.php';
require_once APP_ROOT . '/models/Student.php';
require_once APP_ROOT . '/models/RulesEngine.php';

header('Content-Type: text/plain; charset=UTF-8');

$testCases = [
    [
        'id' => 'TC-01',
        'scenario' => 'Good Standing (Low Risk)',
        'gwa' => 1.85, 'failed' => 0, 'year' => 3, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'LOW',
    ],
    [
        'id' => 'TC-02',
        'scenario' => 'Academic Warning GWA boundary (3.1)',
        'gwa' => 3.1, 'failed' => 0, 'year' => 2, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-02A',
        'scenario' => 'Good Standing upper boundary (3.0)',
        'gwa' => 3.0, 'failed' => 0, 'year' => 2, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'LOW',
    ],
    [
        'id' => 'TC-02B',
        'scenario' => 'One-decimal rounding at 3.05',
        'gwa' => 3.05, 'failed' => 0, 'year' => 2, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-03',
        'scenario' => 'Single Choke-Point INC Trigger',
        'gwa' => 2.40, 'failed' => 0, 'year' => 2, 'inc' => 1, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-04',
        'scenario' => 'Single Subject Drop (DRP) Trigger',
        'gwa' => 2.60, 'failed' => 0, 'year' => 1, 'inc' => 0, 'drp' => 1,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-05',
        'scenario' => 'Combined deficiencies do not count as three failures',
        'gwa' => 2.90, 'failed' => 1, 'year' => 2, 'inc' => 1, 'drp' => 1,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-06',
        'scenario' => 'Year 4 with 1 failed subject remains medium risk with a separate advisory',
        'gwa' => 2.30, 'failed' => 1, 'year' => 4, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-07',
        'scenario' => 'High GWA alone cannot trigger HIGH risk',
        'gwa' => 3.60, 'failed' => 0, 'year' => 3, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-07A',
        'scenario' => 'GWA 3.55 alone cannot trigger HIGH risk',
        'gwa' => 3.55, 'failed' => 0, 'year' => 3, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-07B',
        'scenario' => 'HIGH requires 3 failures AND GWA 3.5',
        'gwa' => 3.5, 'failed' => 3, 'year' => 3, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'HIGH',
    ],
    [
        'id' => 'TC-07C',
        'scenario' => '3 failures but GWA below 3.5 is not HIGH',
        'gwa' => 3.4, 'failed' => 3, 'year' => 3, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
    [
        'id' => 'TC-07D',
        'scenario' => '2 failures and high GWA is not HIGH',
        'gwa' => 3.8, 'failed' => 2, 'year' => 3, 'inc' => 0, 'drp' => 0,
        'expected_risk' => 'MEDIUM',
    ],
];

echo "=== BSCS RULES ENGINE VERIFICATION RESULTS ===\n\n";
$passedAll = true;

foreach ($testCases as $tc) {
    $actual = RulesEngine::classifyRisk($tc['gwa'], $tc['failed'], $tc['year'], $tc['inc'], $tc['drp']);
    $ok = $actual === $tc['expected_risk'];
    if (!$ok) $passedAll = false;
    printf(
        "[%s] %-50s | Expected: %-6s | Actual: %-6s | %s\n",
        $tc['id'],
        $tc['scenario'],
        $tc['expected_risk'],
        $actual,
        $ok ? 'PASS' : 'FAIL'
    );
}

$incStatus = RulesEngine::assessmentStatus(2, 0, 'MEDIUM', false, 1, 0);
$incExplanation = RulesEngine::riskExplanation('MEDIUM', 2.40, 0, 2, false, 1, 0);
$incAlertPassed = $incStatus === 'INC / Drop Alert' && strpos($incExplanation, 'Incomplete (INC)') !== false;
$dropStatus = RulesEngine::assessmentStatus(1, 0, 'MEDIUM', false, 0, 1);
$dropExplanation = RulesEngine::riskExplanation('MEDIUM', 2.60, 0, 1, false, 0, 1);
$dropAlertPassed = $dropStatus === 'INC / Drop Alert' && strpos($dropExplanation, 'Dropped (DRP)') !== false;
$passedAll = $passedAll && $incAlertPassed && $dropAlertPassed;
echo "\n[TC-03A] INC warning status and explanation: " . ($incAlertPassed ? 'PASS' : 'FAIL') . "\n";
echo "[TC-04A] DRP warning status and explanation: " . ($dropAlertPassed ? 'PASS' : 'FAIL') . "\n";

$year4Status = RulesEngine::assessmentStatus(4, 1, 'MEDIUM', false, 0, 0);
$year4StatusPassed = $year4Status === 'Needs Back Subject / Summer Class';
$year4IncStatus = RulesEngine::assessmentStatus(4, 0, 'MEDIUM', false, 1, 0);
$year4IncStatusPassed = $year4IncStatus === 'INC / Drop Alert';
$year4Standing = RulesEngine::getAssessmentStanding(2.30, 4, 1, false, 0, 0);
$year4IncStanding = RulesEngine::getAssessmentStanding(2.30, 4, 0, false, 1, 0);
$year4StandingPassed = $year4Standing === 'Needs Back Subject / Summer Class'
    && $year4IncStanding === 'Academic Warning (INC/DRP)';
$highExplanation = RulesEngine::riskExplanation('HIGH', 3.50, 3, 3, false, 0, 0);
$highExplanationPassed = strpos($highExplanation, 'at least 3 failed subjects') !== false
    && strpos($highExplanation, 'and a GWA of 3.5') !== false;
$combinedExplanation = RulesEngine::riskExplanation('MEDIUM', 2.90, 1, 2, false, 1, 1);
$combinedExplanationPassed = strpos($combinedExplanation, '1 failed subject') !== false
    && strpos($combinedExplanation, 'Incomplete (INC)') !== false
    && strpos($combinedExplanation, 'Dropped (DRP)') !== false;
$passedAll = $passedAll && $year4StatusPassed && $year4IncStatusPassed && $year4StandingPassed && $highExplanationPassed && $combinedExplanationPassed;
echo "[TC-05A] Separate failed/INC/DRP explanation: " . ($combinedExplanationPassed ? 'PASS' : 'FAIL') . "\n";
echo "[TC-06A] Year 4 back-subject status: " . ($year4StatusPassed ? 'PASS' : 'FAIL') . "\n";
echo "[TC-06B] Year 4 INC-only warning stays separate: " . ($year4IncStatusPassed ? 'PASS' : 'FAIL') . "\n";
echo "[TC-06C] Year 4 standing keeps failed/INC distinction: " . ($year4StandingPassed ? 'PASS' : 'FAIL') . "\n";
echo "[TC-07E] HIGH explanation includes both required conditions: " . ($highExplanationPassed ? 'PASS' : 'FAIL') . "\n";

$standingBoundariesPassed = RulesEngine::getStanding(3.0) === 'Good Standing'
    && RulesEngine::getStanding(3.1) === 'Academic Warning'
    && RulesEngine::getStanding(3.6) === 'At Risk';
$passedAll = $passedAll && $standingBoundariesPassed;
echo "[TC-02C] Academic standing GWA boundaries: " . ($standingBoundariesPassed ? 'PASS' : 'FAIL') . "\n";

$prereqMap = [
    15 => [['required_course_id' => 14, 'course_code' => 'CSP 14']],
    14 => [['required_course_id' => 10, 'course_code' => 'CSP 10']],
    10 => [['required_course_id' => 9, 'course_code' => 'CSP 09']],
    9 => [['required_course_id' => 4, 'course_code' => 'CSC 04']],
    4 => [['required_course_id' => 3, 'course_code' => 'CSC 03']],
    3 => [['required_course_id' => 2, 'course_code' => 'CSC 02']],
];
$prereqResult = RulesEngine::getMultiLevelPrereqs(15, [], $prereqMap);
$prereqChain = array_merge($prereqResult['direct'], $prereqResult['transitive_chain']);
$prereqChainPassed = array_reverse($prereqChain) === [
    'CSC 02', 'CSC 03', 'CSC 04', 'CSP 09', 'CSP 10', 'CSP 14',
];
$passedAll = $passedAll && $prereqChainPassed;
echo "[TC-08] Multi-level prerequisite chain: " . ($prereqChainPassed ? 'PASS' : 'FAIL') . "\n";

$regularCap = RulesEngine::evaluateUnitLoad(array_fill(0, 9, ['units' => 3]), 'LOW', 2);
$riskCap = RulesEngine::evaluateUnitLoad(array_fill(0, 7, ['units' => 3]), 'HIGH', 3);
$regularCapPassed = $regularCap['is_overloaded']
    && $regularCap['max_allowed'] === 24
    && strpos($regularCap['message'], '3 unit(s)') !== false;
$riskCapPassed = $riskCap['is_overloaded']
    && $riskCap['max_allowed'] === 18
    && strpos($riskCap['message'], '3 unit(s)') !== false;
$passedAll = $passedAll && $regularCapPassed && $riskCapPassed;
echo "[TC-09] High-Risk Unit Cap (21 vs 18): " . ($riskCapPassed ? 'PASS (Blocked Overload)' : 'FAIL') . "\n";
echo "[TC-09A] Regular Unit Cap (27 vs 24): " . ($regularCapPassed ? 'PASS (Blocked Overload)' : 'FAIL') . "\n";
echo "[TC-10] Advising record persistence: NOT RUN (requires isolated MySQL integration test)\n";
echo "\nRULES ENGINE STATUS: " . ($passedAll ? "ALL AUTOMATED TESTS PASSED" : "CHECK FAILURES") . "\n";

if (!$passedAll) {
    exit(1);
}
