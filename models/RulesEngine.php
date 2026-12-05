<?php
/**
 * models/RulesEngine.php
 * -----------------------
 * Business logic engine for the BSCS Academic Advising System v10.1
 *
 * Panel Revision Updates:
 *  1. Closed Risk Classification Gap (borderline GWA, INC/DRP triggers, Year 4 checks).
 *  2. Added automated INC / DRP warning triggers (choke-point escalation).
 *  3. Added recursive multi-level prerequisite chaining (direct + transitive upstream chain).
 *  4. Added semester maximum unit load cap enforcement & overload detection.
 */

declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

if (!defined('MAX_REGULAR_UNIT_LOAD')) { 
    define('MAX_REGULAR_UNIT_LOAD', 24);
}
if (!defined('MAX_GRADUATING_UNIT_LOAD')) {
    define('MAX_GRADUATING_UNIT_LOAD', 27);
}
if (!defined('MAX_AT_RISK_UNIT_LOAD')) {
    define('MAX_AT_RISK_UNIT_LOAD', 18);
}

class RulesEngine
{
    /*
     * STEP-BY-STEP FUNCTION MAP / MAPA SANG MGA HAKBANG
     * EN: fmtGrade formats marks -> fetchPrereqMap loads links -> getMultiLevelPrereqs
     * walks upstream links -> getMissingPrereqs combines unmet links -> auditStudent/
     * auditSection load records -> evaluateCourses derives course statuses and chains.
     * getSectionAssessments counts deficiencies and GWA -> classifyRisk sets the tier ->
     * assessmentStatus/getAssessmentStanding/getStanding label the result ->
     * riskExplanation describes it -> evaluateUnitLoad checks term units ->
     * advisingRecommendations prioritizes suggested adviser actions.
     * getHighRiskInSection/sortRiskAssessments filter and order urgent cases.
     * IL: I-format ang grado -> kuhaon ang prerequisite links -> tukibon ang chain ->
     * tipunon ang kulang nga prereqs -> i-audit ang records -> ihatag ang status sang course.
     * Sunod tipunon ang GWA/deficiencies -> klasipikaron ang risk -> butangan label kag rason ->
     * usisaon ang unit cap -> himuon ang adviser recommendations -> unahon ang urgent nga kaso.
     */
    public static function fmtGrade(?int $rawGrade, ?string $gradeText): string
    {
        if (in_array($gradeText, ['INC', 'DRP', 'CREDITED'], true)) {
            return $gradeText;
        }
        if ($rawGrade !== null) {
            return (string) $rawGrade;
        }
        return '—';
    } // end of fmtGrade()

    private static function fetchPrereqMap(): array
    {
        $rows = dbQuery(
            'SELECT p.course_id, p.required_course_id, c.course_code, c.title, c.year_level, c.semester
               FROM prerequisites p
               JOIN courses c ON c.course_id = p.required_course_id
              ORDER BY p.course_id ASC, c.year_level ASC, c.semester ASC'
        );

        $map = [];
        foreach ($rows as $row) {
            $cid = (int) $row['course_id'];
            $map[$cid][] = [
                'required_course_id' => (int) $row['required_course_id'],
                'course_code'        => $row['course_code'],
                'title'              => $row['title'],
                'year_level'         => (int) $row['year_level'],
                'semester'           => (int) $row['semester'],
            ];
        }

        return $map;
    } // end of fetchPrereqMap()

    /**
     * Resolves direct AND multi-level transitive prerequisite chains via BFS.
     * Detects broken chains where an earlier ancestor prerequisite is missing/failed/INC/DRP.
     *
     * @return array{direct: string[], transitive_chain: string[], broken_chains: string[]}
     */
    public static function getMultiLevelPrereqs(int $courseId, array $gradeMap, array $prereqMap): array
    {
        $directMissing = [];
        $transitiveMissing = [];
        $brokenChains = [];
        $visited = [$courseId => true];
        $queue = [];

        foreach ($prereqMap[$courseId] ?? [] as $directReq) {
            $reqId = (int) $directReq['required_course_id'];
            $reqCode = $directReq['course_code'];
            $grade = $gradeMap[$reqId] ?? null;
            $passed = $grade !== null && (
                (bool)(int)($grade['is_passed'] ?? 0) ||
                ($grade['grade_text'] ?? '') === 'CREDITED'
            );

            if (!$passed) {
                $directMissing[] = $reqCode;
            }
            $visited[$reqId] = true;
            $queue[] = ['id' => $reqId, 'code' => $reqCode, 'depth' => 1, 'path' => [$reqCode]];
        }

        while (!empty($queue)) {
            $current = array_shift($queue);
            $currId = $current['id'];

            foreach ($prereqMap[$currId] ?? [] as $parentReq) {
                $parentId = (int) $parentReq['required_course_id'];
                $parentCode = $parentReq['course_code'];
                $newPath = array_merge($current['path'], [$parentCode]);

                $parentGrade = $gradeMap[$parentId] ?? null;
                $parentPassed = $parentGrade !== null && (
                    (bool)(int)($parentGrade['is_passed'] ?? 0) ||
                    ($parentGrade['grade_text'] ?? '') === 'CREDITED'
                );

                if (!$parentPassed) {
                    if (!in_array($parentCode, $directMissing, true) && !in_array($parentCode, $transitiveMissing, true)) {
                        $transitiveMissing[] = $parentCode;
                    }
                    $brokenChains[] = implode(' → ', array_reverse($newPath));
                }

                if (!isset($visited[$parentId])) {
                    $visited[$parentId] = true;
                    $queue[] = [
                        'id'    => $parentId,
                        'code'  => $parentCode,
                        'depth' => $current['depth'] + 1,
                        'path'  => $newPath,
                    ];
                }
            }
        }

        return [
            'direct'           => $directMissing,
            'transitive_chain' => $transitiveMissing,
            'broken_chains'    => array_values(array_unique($brokenChains)),
        ];
    } // end of getMultiLevelPrereqs()

    private static function getMissingPrereqs(int $courseId, array $gradeMap, array $prereqMap): array
    {
        $chain = self::getMultiLevelPrereqs($courseId, $gradeMap, $prereqMap);
        return array_values(array_unique(array_merge($chain['direct'], $chain['transitive_chain'])));
    } // end of getMissingPrereqs()

    public static function auditStudent(int $studentId): array
    {
        if ($studentId <= 0) return [];

        try {
            $courses   = Course::getAll(true);
            $gradeMap  = Grade::getForStudent($studentId, true);
            $prereqMap = self::fetchPrereqMap();
        } catch (RuntimeException $e) {
            appLog('error', "RulesEngine::auditStudent({$studentId}): " . $e->getMessage());
            throw $e;
        }

        return self::evaluateCourses($courses, $gradeMap, $prereqMap);
    } // end of auditStudent()

    private static function evaluateCourses(array $courses, array $gradeMap, array $prereqMap): array
    {
        $chokeSet = array_flip(CHOKE_POINTS);
        $results  = [];

        foreach ($courses as $c) {
            $cid = (int) $c['course_id'];
            $g   = $gradeMap[$cid] ?? null;
            $chainInfo = self::getMultiLevelPrereqs($cid, $gradeMap, $prereqMap);
            $unmetPrerequisites = [];

            if ($g !== null) {
                $rawG   = isset($g['raw_grade']) && $g['raw_grade'] !== null ? (int)$g['raw_grade'] : null;
                $gt     = $g['grade_text'] !== null ? strtoupper(trim((string)$g['grade_text'])) : null;
                $passed = (bool)(int)($g['is_passed'] ?? 0);

                if ($gt === 'INC')                        $status = STATUS_INC;
                elseif ($gt === 'DRP' || $gt === 'DROP')  $status = STATUS_DROPPED;
                elseif ($gt === 'CREDITED')               $status = STATUS_PASSED;
                elseif ($passed)                          $status = STATUS_PASSED;
                elseif ($rawG !== null)                   $status = STATUS_FAILED;
                else                                      $status = STATUS_PENDING;
            } else {
                $status = STATUS_ELIGIBLE;
                $unmetPrerequisites = array_values(array_unique(
                    array_merge($chainInfo['direct'], $chainInfo['transitive_chain'])
                ));
            }

            $rawG  = isset($g['raw_grade']) && $g['raw_grade'] !== null ? (int)$g['raw_grade'] : null;
            $gText = $g['grade_text'] ?? null;
            $isCredited = ($gText === 'CREDITED');

            $results[] = [
                'course_id'              => $cid,
                'course_code'            => $c['course_code'],
                'title'                  => $c['title'],
                'units'                  => (int) $c['units'],
                'year_level'             => (int) $c['year_level'],
                'semester'               => (int) $c['semester'],
                'status'                 => $status,
                'raw_grade'              => $rawG,
                'grade_display'          => self::fmtGrade($rawG, $gText),
                'prerequisites'          => array_column($prereqMap[$cid] ?? [], 'course_code'),
                'direct_unmet_prereqs'   => $chainInfo['direct'],
                'transitive_prereqs'     => $chainInfo['transitive_chain'],
                'broken_prereq_chains'   => $chainInfo['broken_chains'],
                'unmet_prerequisites'    => $unmetPrerequisites,
                'is_choke'               => isset($chokeSet[$c['course_code']]),
                'is_credited'            => $isCredited,
            ];
        }

        return $results;
    } // end of evaluateCourses()

    public static function auditSection(array $students): array
    {
        if (empty($students)) return [];

        try {
            $courses   = Course::getAll();
            $prereqMap = self::fetchPrereqMap();
            $sids      = array_map(fn($s) => (int) $s['student_id'], $students);
            $gradesByStudent = Grade::getForStudentsBatch($sids);
        } catch (RuntimeException $e) {
            appLog('error', 'RulesEngine::auditSection: ' . $e->getMessage());
            return [];
        }

        $results = [];
        foreach ($students as $s) {
            $sid           = (int) $s['student_id'];
            $results[$sid] = self::evaluateCourses(
                $courses,
                $gradesByStudent[$sid] ?? [],
                $prereqMap
            );
        }

        return $results;
    } // end of auditSection()

    public static function getSectionAssessments(array $students): array
    {
        if (empty($students)) return [];

        $auditResults = self::auditSection($students);
        if (empty($auditResults)) return [];

        $studentMap = [];
        foreach ($students as $s) {
            $studentMap[(int) $s['student_id']] = $s;
        }

        $sids = array_keys($auditResults);
        $ph   = implode(',', array_fill(0, count($sids), '?'));

        $summaryData = [];
        try {
            $rows = dbQuery(
                "SELECT g.student_id,
                        ROUND(SUM(g.gpe * c.units) / SUM(c.units), 1) AS gwa,
                        SUM(CASE WHEN g.is_passed = 1 THEN c.units ELSE 0 END) AS passed_units
                   FROM grades g
                   JOIN courses c ON c.course_id = g.course_id
                  WHERE g.student_id IN ({$ph}) AND g.gpe IS NOT NULL
                  GROUP BY g.student_id",
                $sids
            );
            foreach ($rows as $r) {
                $summaryData[(int) $r['student_id']] = [
                    'gwa'          => $r['gwa'] !== null ? (float)$r['gwa'] : null,
                    'passed_units' => (int) $r['passed_units'],
                ];
            }
        } catch (RuntimeException $e) {
            appLog('error', 'getSectionAssessments: batch GWA failed: ' . $e->getMessage());
        }

        $assessments = [];
        foreach ($auditResults as $sid => $courseResults) {
            $failed = 0;
            $incCount = 0;
            $dropCount = 0;
            $hasLowMark = false;

            foreach ($courseResults as $c) {
                if ($c['status'] === STATUS_FAILED)  $failed++;
                if ($c['status'] === STATUS_INC)     $incCount++;
                if ($c['status'] === STATUS_DROPPED) $dropCount++;
                if ($c['raw_grade'] !== null && (int)$c['raw_grade'] <= 74) {
                    $hasLowMark = true;
                }
            }

            $gwa       = $summaryData[$sid]['gwa'] ?? null;
            $yearLevel = (int)$studentMap[$sid]['year_level'];
            $risk      = self::classifyRisk($gwa, $failed, $yearLevel, $incCount, $dropCount);
            $assessments[] = [
                'student'      => $studentMap[$sid],
                'risk'         => $risk,
                'status'       => self::assessmentStatus($yearLevel, $failed, $risk, $hasLowMark, $incCount, $dropCount),
                'explain'      => self::riskExplanation($risk, $gwa, $failed, $yearLevel, $hasLowMark, $incCount, $dropCount),
                'gwa'          => $gwa,
                'failed'       => $failed,
                'inc_count'    => $incCount,
                'drop_count'   => $dropCount,
                'has_low_mark' => $hasLowMark,
            ];
        }

        return $assessments;
    } // end of getSectionAssessments()

    public static function getHighRiskInSection(array $students): array
    {
        return self::sortRiskAssessments(array_values(array_filter(
            self::getSectionAssessments($students),
            static fn(array $assessment): bool => $assessment['risk'] === 'HIGH'
        )));
    } // end of getHighRiskInSection()

    public static function assessmentStatus(
        int $yearLevel,
        int $failed,
        string $risk,
        bool $hasLowMark = false,
        int $incCount = 0,
        int $dropCount = 0
    ): string {
        if ($yearLevel === 4 && ($failed >= 1 || $incCount >= 1 || $dropCount >= 1)) {
            return 'Needs Back Subject / Summer Class';
        }
        if (($incCount + $dropCount) >= 1 && $risk !== 'HIGH') {
            return 'INC / Drop Alert';
        }
        if (($yearLevel === 1 || $yearLevel === 2) && $hasLowMark) {
            return $risk === 'HIGH' ? 'High Risk' : 'At Risk';
        }
        return $risk . ' RISK';
    } // end of assessmentStatus()

    public static function getAssessmentStanding(
        ?float $gwa,
        int $yearLevel,
        int $failed,
        bool $hasLowMark,
        int $incCount = 0,
        int $dropCount = 0
    ): string {
        if ($yearLevel === 4 && ($failed >= 1 || $incCount >= 1 || $dropCount >= 1)) {
            return 'Needs Back Subject / Summer Class';
        }
        if (self::classifyRisk($gwa, $failed, $yearLevel, $incCount, $dropCount) === 'HIGH') {
            return 'High Risk';
        }
        if (($incCount + $dropCount) >= 1) {
            return 'Academic Warning (INC/DRP)';
        }
        if (($yearLevel === 1 || $yearLevel === 2) && $hasLowMark) {
            return 'At Risk';
        }

        return self::getStanding($gwa);
    } // end of getAssessmentStanding()

    private static function sortRiskAssessments(array $highRisk): array
    {
        usort($highRisk, function ($a, $b) {
            if ($a['gwa'] === null && $b['gwa'] === null) return 0;
            if ($a['gwa'] === null) return 1;
            if ($b['gwa'] === null) return -1;
            return $b['gwa'] <=> $a['gwa'];
        });
        return $highRisk;
    } // end of sortRiskAssessments()

    // =========================================================================
    // PANEL FIX #1 & #2: Gap-Free Risk Classification + INC/Drop Trigger
    // =========================================================================

    /**
     * classifyRisk()
     *
     * Gap-free deterministic rule hierarchy:
     *  - HIGH RISK:
     *      * Year 4 with >= 1 failed, INC, or dropped subject (graduation blocker)
     *      * Any year with >= HIGH_RISK_FAILED_THRESHOLD (3) failed subjects
     *      * Combined unresolved deficiencies (failed + INC + DRP) >= 3
     *      * GWA >= HIGH_RISK_GWA_THRESHOLD (3.6 after one-decimal rounding)
     *  - MEDIUM RISK:
     *      * 1–2 failed subjects (Years 1–3)
     *      * Any INC or DRP mark (>= 1) not already HIGH
     *      * GWA >= MEDIUM_RISK_GWA_THRESHOLD (3.1 after one-decimal rounding)
     *  - LOW RISK:
     *      * 0 failed, 0 INC, 0 DRP, and GWA <= 3.0 (or no grades recorded yet)
     */
    public static function classifyRisk(
        ?float $gwa,
        int $failed,
        int $yearLevel = 0,
        int $incCount = 0,
        int $dropCount = 0
    ): string {
        $failed    = max(0, $failed);
        $incCount  = max(0, $incCount);
        $dropCount = max(0, $dropCount);
        $totalDeficiencies = $failed + $incCount + $dropCount;

        $normGwa = $gwa !== null ? round($gwa, 1) : null;

        // 1. HIGH RISK triggers
        if (($yearLevel === 4 && $totalDeficiencies >= 1)
            || $failed >= HIGH_RISK_FAILED_THRESHOLD
            || $totalDeficiencies >= HIGH_RISK_FAILED_THRESHOLD
            || ($normGwa !== null && $normGwa >= HIGH_RISK_GWA_THRESHOLD)) {
            return 'HIGH';
        }

        // 2. MEDIUM RISK triggers at the Academic Warning boundary.
        if ($failed >= 1
            || $incCount >= 1
            || $dropCount >= 1
            || ($normGwa !== null && $normGwa >= MEDIUM_RISK_GWA_THRESHOLD)) {
            return 'MEDIUM';
        }

        // 3. LOW RISK (GWA <= 3.0 with zero deficiencies, or no grades yet)
        return 'LOW';
    } // end of classifyRisk()

    public static function getStanding(?float $gwa): string
    {
        if ($gwa === null)  return 'No Grades Yet';
        $normGwa = round($gwa, 1);
        if ($normGwa <= 1.30)  return 'Summa Cum Laude';
        if ($normGwa <= 1.50)  return 'Magna Cum Laude';
        if ($normGwa <= 1.70)  return 'Cum Laude';
        if ($normGwa <= 3.00)  return 'Good Standing';
        if ($normGwa <= 3.50)  return 'Academic Warning';

        return 'At Risk';
    } // end of getStanding()

    public static function riskExplanation(
        string $risk,
        ?float $gwa,
        int $failed,
        int $yearLevel = 0,
        bool $hasLowMark = false,
        int $incCount = 0,
        int $dropCount = 0
    ): string {
        $totalDeficiencies = $failed + $incCount + $dropCount;

        if ($risk === 'HIGH') {
            $reasons = [];
            if ($yearLevel === 4 && $totalDeficiencies >= 1) {
                $reasons[] = 'at least 1 unresolved deficiency (failed/INC/dropped) in Year 4';
            } elseif ($failed >= HIGH_RISK_FAILED_THRESHOLD) {
                $reasons[] = 'at least ' . HIGH_RISK_FAILED_THRESHOLD . ' failed subjects';
            } elseif ($totalDeficiencies >= HIGH_RISK_FAILED_THRESHOLD) {
                $reasons[] = $totalDeficiencies . ' combined failed/INC/dropped subjects';
            }
            if ($gwa !== null && round($gwa, 1) >= HIGH_RISK_GWA_THRESHOLD) {
                $reasons[] = 'a GWA of ' . number_format($gwa, 1) . ' (threshold >= ' . number_format(HIGH_RISK_GWA_THRESHOLD, 1) . ')';
            }
            return 'Immediate advising is required because the student has '
                . implode(' and ', $reasons) . '.';
        }

        if ($risk === 'MEDIUM') {
            $reasons = [];
            if ($failed >= 1) {
                $reasons[] = $failed . ' failed subject' . ($failed === 1 ? '' : 's');
            }
            if ($incCount >= 1) {
                $reasons[] = $incCount . ' Incomplete (INC) mark' . ($incCount === 1 ? '' : 's');
            }
            if ($dropCount >= 1) {
                $reasons[] = $dropCount . ' Dropped (DRP) subject' . ($dropCount === 1 ? '' : 's');
            }
            if ($gwa !== null && round($gwa, 1) >= MEDIUM_RISK_GWA_THRESHOLD) {
                $reasons[] = 'a borderline/warning GWA of ' . number_format($gwa, 1);
            }
            return 'Active monitoring and intervention are recommended because the student has '
                . implode(', ', $reasons) . '.';
        }

        return 'The student has 0 failures, 0 INC/DRP marks, and a GWA within Good Standing (<= 3.0).';
    } // end of riskExplanation()

    // =========================================================================
    // PANEL FIX #4: Maximum Semester Unit Load Cap Enforcement
    // =========================================================================

    /**
     * Evaluates semester unit load against institutional maximum caps.
     *
     * @param array  $coursesInTerm Courses scheduled or recommended in the term
     * @param string $risk          Current student risk level ('LOW'|'MEDIUM'|'HIGH')
     * @param int    $yearLevel     Student year level (1–4)
     * @return array{total_units: int, max_allowed: int, is_overloaded: bool, excess_units: int, message: string}
     */
    public static function evaluateUnitLoad(array $coursesInTerm, string $risk = 'LOW', int $yearLevel = 1): array
    {
        $totalUnits = 0;
        foreach ($coursesInTerm as $course) {
            $totalUnits += (int)($course['units'] ?? 0);
        }

        if ($risk === 'HIGH') {
            $maxAllowed = MAX_AT_RISK_UNIT_LOAD; // 18 units cap for HIGH-risk students
        } elseif ($yearLevel === 4) {
            $maxAllowed = MAX_GRADUATING_UNIT_LOAD; // 27 units cap for graduating Year 4 students
        } else {
            $maxAllowed = MAX_REGULAR_UNIT_LOAD; // 24 units standard cap
        }

        $isOverloaded = $totalUnits > $maxAllowed;
        $excessUnits  = max(0, $totalUnits - $maxAllowed);

        $message = $isOverloaded
            ? "UNIT LOAD EXCEEDED: {$totalUnits} units exceeds the {$maxAllowed}-unit maximum cap for {$risk}-risk Year {$yearLevel} students by {$excessUnits} unit(s). Drop or defer lower-priority electives."
            : "Unit load compliant: {$totalUnits} / {$maxAllowed} maximum allowed units.";

        return [
            'total_units'   => $totalUnits,
            'max_allowed'   => $maxAllowed,
            'is_overloaded' => $isOverloaded,
            'excess_units'  => $excessUnits,
            'message'       => $message,
        ];
    } // end of evaluateUnitLoad()

    // =========================================================================
    // PUBLIC: advisingRecommendations() (Includes INC/DRP, Multi-Level Chains, Unit Caps)
    // =========================================================================

    public static function advisingRecommendations(
        array $student,
        array $audit,
        string $risk,
        string $riskReason,
        array $transferCredits = []
    ): array {
        $recommendations = [];

        if ($risk === 'HIGH') {
            $recommendations[] = ['priority' => 'Immediate', 'reason' => $riskReason];
        } elseif ($risk === 'MEDIUM') {
            $recommendations[] = ['priority' => 'Monitor', 'reason' => $riskReason];
        }

        $failedChoke = [];
        $failedOther = [];
        $incChoke    = [];
        $incOther    = [];
        $drpCourses  = [];
        $unmetChains = [];
        $prerequisitesCompleted = [];
        $passedCount = 0;
        $currentYear = (int)($student['year_level'] ?? 0);
        $currentSemester = defined('APP_SEMESTER') && str_contains(APP_SEMESTER, '2nd') ? 2 : 1;
        $currentTermCourses = [];

        foreach ($audit as $course) {
            if ($course['status'] === STATUS_PASSED) {
                $passedCount++;
            }
            if ((int)$course['year_level'] === $currentYear
                && (int)$course['semester'] === $currentSemester) {
                $currentTermCourses[] = $course;
            }

            if ($course['status'] === STATUS_FAILED) {
                if (!empty($course['is_choke'])) {
                    $failedChoke[] = $course['course_code'];
                } else {
                    $failedOther[] = $course['course_code'];
                }
            } elseif ($course['status'] === STATUS_INC) {
                if (!empty($course['is_choke'])) {
                    $incChoke[] = $course['course_code'];
                } else {
                    $incOther[] = $course['course_code'];
                }
            } elseif ($course['status'] === STATUS_DROPPED) {
                $drpCourses[] = $course['course_code'];
            }

            if (!empty($course['broken_prereq_chains'])) {
                $unmetChains[] = $course['course_code'] . ' blocked by chain: [' . implode('; ', $course['broken_prereq_chains']) . ']';
            } elseif (!empty($course['unmet_prerequisites'])) {
                $unmetChains[] = $course['course_code'] . ' needs ' . implode(', ', $course['unmet_prerequisites']);
            } elseif (!empty($course['prerequisites']) && $course['status'] === STATUS_ELIGIBLE) {
                $prerequisitesCompleted[] = $course['course_code'];
            }
        }

        // Unit Load Cap Enforcement check
        $unitLoadCheck = self::evaluateUnitLoad($currentTermCourses, $risk, $currentYear);
        if ($unitLoadCheck['is_overloaded']) {
            $recommendations[] = [
                'priority' => 'Unit Cap Alert',
                'reason'   => $unitLoadCheck['message'],
            ];
        }

        // INC & Drop Warning Triggers
        if ($incChoke) {
            $recommendations[] = [
                'priority' => 'INC Warning (Critical)',
                'reason'   => 'Choke-point subject(s) marked INC: ' . implode(', ', $incChoke) . '. Must be completed within 1 academic year before reverting to 5.0 (FAILED) and blocking downstream courses.',
            ];
        }
        if ($incOther) {
            $recommendations[] = [
                'priority' => 'INC Warning',
                'reason'   => 'Incomplete (INC) grade recorded in: ' . implode(', ', $incOther) . '. Schedule completion requirements with the subject teacher immediately.',
            ];
        }
        if ($drpCourses) {
            $recommendations[] = [
                'priority' => 'Drop Warning',
                'reason'   => 'Dropped (DRP) subject(s) detected: ' . implode(', ', $drpCourses) . '. Verify curriculum delay impact and re-enroll when offered.',
            ];
        }

        $recommendations[] = [
            'priority' => 'Progress snapshot',
            'reason'   => "{$passedCount} course(s) passed; " . count($currentTermCourses) . " course(s) ({$unitLoadCheck['total_units']}/{$unitLoadCheck['max_allowed']} units) in Year {$currentYear}, " . ($currentSemester === 1 ? 'First' : 'Second') . ' Semester.',
        ];

        if ($failedChoke) {
            $recommendations[] = [
                'priority' => 'High',
                'reason'   => 'Prioritize retaking failed choke-point course(s): ' . implode(', ', $failedChoke) . '.',
            ];
        }
        if ($failedOther) {
            $recommendations[] = [
                'priority' => 'Retake',
                'reason'   => 'Review retake options for failed course(s): ' . implode(', ', $failedOther) . '.',
            ];
        }
        if ($unmetChains) {
            $recommendations[] = [
                'priority' => 'Prerequisite Chain',
                'reason'   => 'Multi-level prerequisite dependencies unmet: ' . implode(' | ', $unmetChains) . '.',
            ];
        }
        if ($prerequisitesCompleted) {
            $recommendations[] = [
                'priority' => 'Progress',
                'reason'   => 'All direct and multi-level prerequisites satisfied for: ' . implode(', ', $prerequisitesCompleted) . '.',
            ];
        }

        $pendingCredits = array_values(array_filter(
            $transferCredits,
            static fn(array $credit): bool => ($credit['status'] ?? '') === 'PENDING'
        ));
        if ($pendingCredits) {
            $recommendations[] = [
                'priority' => 'Transfer credit',
                'reason'   => count($pendingCredits) . ' transfer-credit request(s) are pending review; do not treat them as completed prerequisites until approved.',
            ];
        }

        return $recommendations;
    } // end of advisingRecommendations()
}