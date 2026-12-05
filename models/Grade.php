<?php
/**
 * models/Grade.php
 * -----------------
 * Grade Model — Philippine 100-point grading system (Silay Institute)
 * BSCS Academic Advising System v10.0
 *
 * v10.0 Changes:
 *  - getForStudent() now MERGES transfer credits from transfer_credits table.
 *    Credited subjects appear as grade_text='CREDITED', is_passed=1.
 *    This ensures RulesEngine prerequisites recognize credited equivalencies.
 *  - save() updated to support 'CREDITED' as a valid grade_text (admin use).
 *
 * GRADING SCALE (official Silay Institute document):
 *  100=1.0, 99=1.1, ..., 75=3.5, 74 and below = 5.0 (FAILED)
 */

declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

class Grade
{
    /*
     * FUNCTION / DATABASE MAP — ENGLISH
     * getForStudent:
     *   SELECT regular grades -> merge approved transfer_credits by equivalent course
     *   -> course_id keyed map used by RulesEngine.
     * save:
     *   validate raw grade or INC/DRP -> convert raw grade to GPE -> UPSERT grades.
     * getSummary/getTermSummary:
     *   aggregate raw grades, GPE, units, and approved transfer units.
     * getForStudentsBatch:
     *   load grades for all section student IDs in bulk for audit efficiency.
     * validate/formatGrade/formatRemarks:
     *   convert database or form values into safe display values; no database writes.
     *
     * MAP SANG MGA HAKBANG — ILONGGO
     * getForStudent: kuhaon ang grades -> idugang ang approved transfer credits -> i-index kada kurso.
     * save: beripikahon ang numeric/INC/DRP input -> kwentahon ang GPE/pass status -> i-upsert.
     * getSummary/getTermSummary: i-total ang GWA, units, kag failed subjects sa sakop nga term.
     * getForStudentsBatch: kuhaon ang grades sang madamo nga estudyante sa isa ka batch.
     * validate/formatGrade/formatRemarks: limpyohan kag ipakita ang grade para sa form/view.
     */
    /**
     * getForStudent()
     *
     * Returns all grades for a student, indexed by course_id.
     * v10.0: Merges approved transfer credits from transfer_credits table.
     * Transfer credits appear with grade_text='CREDITED' and is_passed=1,
     * giving them full prerequisite-passing power without affecting GWA.
     * IL: Una kuhaon ang regular grades, sunod idugang ang approved credits nga wala pa regular grade.
     * EN: Read regular grades first, then merge approved credits only where no regular grade exists.
     *
     * @param int $studentId
     * @return array<int, array>  course_id => grade row
     */
    public static function getForStudent(int $studentId, bool $throwOnFailure = false): array
    {
        if ($studentId <= 0) return [];

        // ── 1. Load regular grades ──────────────────────────────────────────
        try {
            $rows = dbQuery(
                'SELECT grade_id, student_id, course_id, raw_grade, gpe, grade_text, is_passed
                   FROM grades
                  WHERE student_id = ?',
                [$studentId]
            );
        } catch (RuntimeException $e) {
            appLog('error', "Grade::getForStudent({$studentId}) failed: " . $e->getMessage());
            if ($throwOnFailure) {
                throw $e;
            }
            return [];
        }

        // Index by course_id for O(1) lookup
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['course_id']] = $row;
        }

        // ── 2. Merge approved transfer credits ──────────────────────────────
        // Transfer credits count as PASSED for prerequisite checks but do NOT
        // contribute to GWA computation (no gpe value).
        try {
            $credits = dbQuery(
                'SELECT tc.equivalent_course_id AS course_id,
                        tc.external_subject      AS grade_text_label,
                        tc.student_id
                   FROM transfer_credits tc
                  WHERE tc.student_id = ? AND tc.status = ?',
                [$studentId, 'APPROVED']
            );

            foreach ($credits as $cr) {
                $cid = (int)$cr['course_id'];

                // Only inject if no real grade already exists for this course
                if (!isset($map[$cid])) {
                    $map[$cid] = [
                        'grade_id'   => null,
                        'student_id' => $studentId,
                        'course_id'  => $cid,
                        'raw_grade'  => null,   // No raw grade for transferred credits
                        'gpe'        => null,   // Excluded from GWA by design
                        'grade_text' => 'CREDITED',
                        'is_passed'  => 1,      // Counts as passed for prerequisites
                    ];
                }
            }
        } catch (RuntimeException $e) {
            // transfer_credits table may not exist in old installs — degrade gracefully
            appLog('warning', "Grade::getForStudent({$studentId}) transfer credits failed: " . $e->getMessage());
            if ($throwOnFailure) {
                throw $e;
            }
        }

        return $map;
    } // end of getForStudent()

    /**
     * save()
     *
     * Upserts a grade record.
     * Accepts a raw grade (0–100) or special codes INC/DRP. Teacher-calculated
     * grades can be zero; manual grade-entry forms retain their own validation.
     * v10.0: CREDITED is reserved for transfer credits via transfer_credits table.
     * IL: Siguruhon ang student/course kag grade format, kwentahon ang resulta, kag isave.
     * EN: Validate identifiers and grade format, compute normalized values, then upsert the record.
     *
     * @param int      $studentId
     * @param int      $courseId
     * @param int|null $rawGrade   0–100 (null for INC/DRP)
     * @param string|null $gradeText  'INC' | 'DRP' | null
     * @throws RuntimeException on validation or DB failure
     */
    public static function save(
        int     $studentId,
        int     $courseId,
        ?int    $rawGrade,
        ?string $gradeText
    ): void {
        if ($studentId <= 0 || $courseId <= 0) {
            throw new RuntimeException('A valid student and course are required to save a grade.');
        }
        if ($rawGrade !== null && ($rawGrade < 0 || $rawGrade > 100)) {
            throw new RuntimeException("Invalid grade: {$rawGrade}. Must be 0–100.");
        }
        if ($gradeText !== null && !in_array($gradeText, ['INC', 'DRP'], true)) {
            throw new RuntimeException("Invalid grade text: '{$gradeText}'. Must be INC or DRP.");
        }
        if (($rawGrade === null) === ($gradeText === null)) {
            throw new RuntimeException('Enter one whole-number grade from 1–100, INC, or DRP.');
        }

        $existingRows = dbQuery(
            'SELECT raw_grade, grade_text
               FROM grades
              WHERE student_id = ? AND course_id = ?
              LIMIT 1',
            [$studentId, $courseId]
        );
        $previous = $existingRows[0] ?? null;

        // Compute GPE and pass/fail
        $gpe      = null;
        $isPassed = 0;

        if ($gradeText === null && $rawGrade !== null) {
            $gpe      = rawToGpe($rawGrade);
            $isPassed = isPassed($rawGrade) ? 1 : 0;
        }

        try {
            dbExecute(
                'INSERT INTO grades
                    (student_id, course_id, raw_grade, gpe, grade_text, is_passed)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                     raw_grade  = VALUES(raw_grade),
                     gpe        = VALUES(gpe),
                     grade_text = VALUES(grade_text),
                     is_passed  = VALUES(is_passed)',
                [$studentId, $courseId, $rawGrade, $gpe, $gradeText, $isPassed]
            );
        } catch (RuntimeException $e) {
            throw new RuntimeException("Failed to save grade for course {$courseId}: " . $e->getMessage());
        }

        $previousRaw = $previous !== null && $previous['raw_grade'] !== null
            ? (int)$previous['raw_grade']
            : null;
        $previousText = $previous['grade_text'] ?? null;
        if ($previous === null || $previousRaw !== $rawGrade || $previousText !== $gradeText) {
            appLog('info', $previous === null ? 'Grade recorded' : 'Grade changed', [
                'actor' => $_SESSION['username'] ?? 'system',
                'student_id' => $studentId,
                'course_id' => $courseId,
                'previous_raw_grade' => $previousRaw,
                'previous_grade_text' => $previousText,
                'new_raw_grade' => $rawGrade,
                'new_grade_text' => $gradeText,
            ]);
        }
    } // end of save()

    /**
     * getSummary()
     *
     * Computes GWA (based on GPE) and unit totals for a student.
     * NOTE: Transfer credits (grade_text=CREDITED) are excluded from GWA
     * since they have no GPE value. They are counted in passed_units only.
     * IL: Kwentahon ang weighted GWA kag units; ang approved credits idugang sa passed units lamang.
     * EN: Calculate weighted GWA and units; approved credits contribute to passed units only.
     *
     * @param int $studentId
     * @return array{gwa: float|null, passed_units: int, failed_units: int, graded: int}
     */
    public static function getSummary(int $studentId, bool $throwOnFailure = false): array
    {
        $empty = ['gwa' => null, 'passed_units' => 0, 'failed_units' => 0, 'graded' => 0];
        if ($studentId <= 0) return $empty;

        try {
            // Only numeric grades contribute to GWA (excludes INC, DRP, CREDITED)
            $rows = dbQuery(
                'SELECT g.raw_grade, g.gpe, g.is_passed, c.units
                   FROM grades g
                   JOIN courses c ON c.course_id = g.course_id
                  WHERE g.student_id = ?
                    AND g.raw_grade IS NOT NULL',
                [$studentId]
            );
        } catch (RuntimeException $e) {
            appLog('error', "Grade::getSummary({$studentId}) failed: " . $e->getMessage());
            if ($throwOnFailure) {
                throw $e;
            }
            return $empty;
        }

        // Also add units from transfer credits (counted as passed but not GWA)
        try {
            $creditedRows = dbQuery(
                'SELECT c.units
                   FROM transfer_credits tc
                   JOIN courses c ON c.course_id = tc.equivalent_course_id
                  WHERE tc.student_id = ? AND tc.status = ?
                    AND NOT EXISTS (
                        SELECT 1
                          FROM grades existing_grade
                         WHERE existing_grade.student_id = tc.student_id
                           AND existing_grade.course_id = tc.equivalent_course_id
                    )',
                [$studentId, 'APPROVED']
            );
        } catch (RuntimeException $e) {
            if ($throwOnFailure) {
                throw $e;
            }
            $creditedRows = [];
        }

        if (empty($rows) && empty($creditedRows)) return $empty;

        $totalUnits  = 0;
        $passedUnits = 0;
        $weightedSum = 0.0;

        foreach ($rows as $r) {
            $units        = (int)$r['units'];
            $gpe          = (float)$r['gpe'];
            $passed       = (bool)(int)$r['is_passed'];

            $totalUnits  += $units;
            $weightedSum += $gpe * $units;
            if ($passed) {
                $passedUnits += $units;
            }
        }

        // Add credited units to passed_units count
        foreach ($creditedRows as $cr) {
            $passedUnits += (int)$cr['units'];
        }

        $gwa = $totalUnits > 0 ? round($weightedSum / $totalUnits, 1) : null;

        return [
            'gwa'          => $gwa,
            'passed_units' => $passedUnits,
            'failed_units' => $totalUnits - ($passedUnits - array_sum(array_column($creditedRows, 'units'))),
            'graded'       => count($rows),
        ];
    } // end of getSummary()

    /**
     * Computes GWA and grade totals for one curriculum year and semester.
     * IL: Pili-on ang kurso sa napili nga term kag kwentahon ang term-specific totals.
     * EN: Select this term's courses and calculate its grade and unit summary.
     *
     * @return array{gwa: float|null, passed_units: int, failed_units: int, failed: int, term_failed: int, graded: int, has_low_mark: bool}
     */
    public static function getTermSummary(int $studentId, int $year, int $semester): array
    {
        $summary = [
            'gwa' => null,
            'passed_units' => 0,
            'failed_units' => 0,
            'failed' => 0,
            'term_failed' => 0,
            'graded' => 0,
            'has_low_mark' => false,
        ];
        if ($studentId <= 0 || $year < 1 || $year > 4 || $semester < 1 || $semester > 3) {
            return $summary;
        }

        $courses = Course::getByYearSem($year, $semester);
        $grades = self::getForStudent($studentId);
        $weightedSum = 0.0;
        $gradedUnits = 0;

        foreach ($courses as $course) {
            $courseId = (int)$course['course_id'];
            $grade = $grades[$courseId] ?? null;
            if ($grade === null) {
                continue;
            }

            $units = (int)$course['units'];
            $rawGrade = $grade['raw_grade'] !== null ? (int)$grade['raw_grade'] : null;
            $isCredited = ($grade['grade_text'] ?? '') === 'CREDITED';

            if ($isCredited) {
                $summary['passed_units'] += $units;
                continue;
            }
            if ($rawGrade === null) {
                continue;
            }

            $summary['graded']++;
            if ($grade['gpe'] !== null) {
                $weightedSum += (float)$grade['gpe'] * $units;
                $gradedUnits += $units;
            }
            if ((int)$grade['is_passed'] === 1) {
                $summary['passed_units'] += $units;
            } else {
                $summary['failed']++;
                $summary['failed_units'] += $units;
                $summary['term_failed']++;
            }
            if ($rawGrade < MIN_PASSING_RAW) {
                $summary['has_low_mark'] = true;
            }
        }

        $summary['gwa'] = $gradedUnits > 0
            ? round($weightedSum / $gradedUnits, 1)
            : null;

        return $summary;
    } // end of getTermSummary()

    /**
     * getForStudentsBatch()
     *
     * Fetches all grades for multiple students in one query.
     * v10.0: Also merges transfer credits for the batch.
     * IL: Kuhaon ang grades para sa madamo nga student IDs sa isa ka query, dayon i-group.
     * EN: Fetch multiple students' grades in one batch and group the rows by student/course.
     *
     * @param int[] $studentIds
     * @return array<int, array<int, array>>  student_id => [course_id => grade row]
     */
    public static function getForStudentsBatch(array $studentIds): array
    {
        if (empty($studentIds)) return [];

        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));

        try {
            $rows = dbQuery(
                "SELECT grade_id, student_id, course_id, raw_grade, gpe, grade_text, is_passed
                   FROM grades
                  WHERE student_id IN ({$placeholders})",
                $studentIds
            );
        } catch (RuntimeException $e) {
            appLog('error', 'Grade::getForStudentsBatch failed: ' . $e->getMessage());
            return [];
        }

        $grouped = [];
        foreach ($rows as $row) {
            $sid = (int)$row['student_id'];
            $cid = (int)$row['course_id'];
            $grouped[$sid][$cid] = $row;
        }

        // Merge transfer credits for the batch
        try {
            $credits = dbQuery(
                "SELECT tc.student_id, tc.equivalent_course_id AS course_id
                   FROM transfer_credits tc
                  WHERE tc.student_id IN ({$placeholders}) AND tc.status = 'APPROVED'",
                $studentIds
            );

            foreach ($credits as $cr) {
                $sid = (int)$cr['student_id'];
                $cid = (int)$cr['course_id'];

                if (!isset($grouped[$sid][$cid])) {
                    $grouped[$sid][$cid] = [
                        'grade_id'   => null,
                        'student_id' => $sid,
                        'course_id'  => $cid,
                        'raw_grade'  => null,
                        'gpe'        => null,
                        'grade_text' => 'CREDITED',
                        'is_passed'  => 1,
                    ];
                }
            }
        } catch (RuntimeException $e) {
            appLog('warning', 'Grade::getForStudentsBatch transfer credits failed: ' . $e->getMessage());
        }

        return $grouped;
    } // end of getForStudentsBatch()

    /**
     * validate()
     *
     * Validates a raw grade input from a form field.
     * Valid inputs: '' | '-' (skip), 'INC', 'DRP', or a whole number from 1–100.
     * IL: I-classify ang form input bilang skip, INC/DRP, numeric grade, ukon validation error.
     * EN: Classify form input as skipped, special mark, valid numeric grade, or an error.
     *
     * @param  string $raw   Raw string from form input
     * @return array{raw: int|null, text: string|null, error: string|null, skip: bool}
     */
    public static function validate(string $raw): array
    {
        $cleaned = mb_strtoupper(trim($raw), 'UTF-8');

        if ($cleaned === '' || $cleaned === '-' || $cleaned === '—' || $cleaned === '–') {
            return ['raw' => null, 'text' => null, 'error' => null, 'skip' => true];
        }

        if ($cleaned === 'INC' || $cleaned === 'DRP') {
            return ['raw' => null, 'text' => $cleaned, 'error' => null, 'skip' => false];
        }

        if (preg_match('/^\d+$/D', $cleaned)) {
            $val = (int)$cleaned;
            if ($val < 1 || $val > 100) {
                return ['raw' => null, 'text' => null, 'skip' => false,
                        'error' => 'Grade must be 1–100 (e.g. 85, 91, 98)'];
            }
            return ['raw' => $val, 'text' => null, 'error' => null, 'skip' => false];
        }

        return [
            'raw' => null, 'text' => null, 'skip' => false,
            'error' => 'Enter a whole number from 1–100, INC, or DRP. Decimal grades are not accepted.',
        ];
    } // end of validate()

    /**
     * formatGrade()
     * Returns the display string for a grade row.
     * IL: Ibalik ang grade text kon ara, kundi ang numeric grade ukon dash.
     * EN: Return the special grade label, numeric grade, or an empty-grade marker.
     */
    public static function formatGrade(?int $raw, ?string $text): string
    {
        if (in_array($text, ['INC', 'DRP', 'CREDITED'], true)) return $text;
        if ($raw !== null) return (string) $raw;
        return '—';
    } // end of formatGrade()

    /**
     * formatRemarks()
     * Returns PASSED / FAILED / INC / DRP / CREDITED based on grade data.
     * IL: I-convert ang stored grade fields sa remark nga makita sa report.
     * EN: Convert stored grade fields into the report's status remark.
     */
    public static function formatRemarks(?int $raw, ?string $text): string
    {
        if ($text === 'INC')      return 'INC';
        if ($text === 'DRP')      return 'DRP';
        if ($text === 'CREDITED') return 'CREDITED';
        if ($raw === null)        return '—';
        return $raw >= MIN_PASSING_RAW ? 'PASSED' : 'FAILED';
    } // end of formatRemarks()
}
