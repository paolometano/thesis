<?php
/*
 * SYSTEM FLOW / AGOS SANG SISTEMA: Teacher grading and attendance model.
 * EN: Verify assignment ownership -> load roster and assessment records -> validate
 * attendance/activity input -> save within transactions -> compute scores -> publish
 * approved grades to the central academic grade and audit records.
 * IL: Beripikahon ang assignment -> kuhaon ang roster kag assessment data ->
 * usisaon ang attendance/scores -> isave sa transaction -> kwentahon ang grade ->
 * ipasa ang approved grade sa sentral nga academic records.
 *
 * The transaction boundaries in this model keep a student's score and
 * attendance updates consistent with the selected assessment period.
 */
declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

final class TeacherAssessment
{
    /*
     * FUNCTION / DATABASE MAP — ENGLISH
     * isValidPeriod/assignment/roster: validate periods, ownership, and class members.
     * activitiesOnDate/createActivity/updateActivity/deleteActivity: manage activities.
     * createAttendanceSession/saveAttendance: manage attendance sessions and marks.
     * saveQuizScores/assessmentData/periodAssessmentData: store and assemble scores.
     * savePeriodScoreSheet/saveScoreSheet: validate draft or submission, then persist.
     * periodGrades/periodGradeSummary: aggregate scores for Program Head views.
     * saveSubmittedGrade/lockAssignment/gradeStatus/nullableScore/assertPeriod:
     * shared grade-write, ownership, status, value, and period checks.
     *
     * Flow: teacher portal button/form -> teacher_portal.php POST
     * -> TeacherAssessment method -> transaction/grade table writes
     * -> centralized audit refresh -> teacher or Program Head view.
     *
     * MAP SANG MGA HAKBANG — ILONGGO
     * isValidPeriod/assignment/roster: usisaon ang term, tag-iya, kag mga estudyante.
     * Activity methods: himuon, bag-uhon, kuhaon, ukon panason ang classroom tasks.
     * Attendance methods: irekord ang class meeting kag attendance sang kada estudyante.
     * Assessment methods: kuhaon kag tipunon ang scores kag attendance para sa period.
     * Score-sheet methods: i-validate ang draft/submission kag isulat ang husto nga records.
     * Period summary methods: tipunon ang resulta para sa Program Head report.
     * Helper methods: protektahan ang assignment, status, score, kag grading period.
     * Agos: teacher form -> controller -> ini nga model -> database transaction -> audit.
     */
    private const PERIODS = ['Prelim', 'Midterm', 'Finals'];

    public static function isValidPeriod(string $period): bool
    {
        return in_array($period, self::PERIODS, true);
    } // end of isValidPeriod()

    public static function assignment(int $assignmentId, int $teacherId): ?array
    {
        return dbQuery(
            'SELECT a.assignment_id, a.course_id, a.year_level, a.section,
                    a.semester, a.academic_year
               FROM teacher_assignments a
              WHERE a.assignment_id=? AND a.teacher_id=? AND a.is_active=1
              LIMIT 1',
            [$assignmentId, $teacherId]
        )[0] ?? null;
    } // end of assignment()

    public static function roster(array $assignment): array
    {
        if (empty($assignment['year_level']) || !isset($assignment['section'])) {
            throw new InvalidArgumentException('A valid assigned year and section are required to load students.');
        }
        return dbQuery(
            'SELECT DISTINCT student_id, student_no, full_name
               FROM students
              WHERE year_level=? AND section=? AND is_active=1
              ORDER BY full_name, student_no, student_id',
            [(int)$assignment['year_level'], (string)$assignment['section']]
        );
    } // end of roster()

    public static function activitiesOnDate(int $assignmentId, string $period, string $activityDate): array
    {
        self::assertPeriod($period);
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $activityDate,
            new DateTimeZone('Asia/Manila')
        );
        if (!$date || $date->format('Y-m-d') !== $activityDate) {
            throw new InvalidArgumentException('Choose a valid activity date.');
        }
        return dbQuery(
            'SELECT quiz_id, quiz_title, max_points, scheduled_date, activity_type
               FROM teacher_quizzes
              WHERE assignment_id=? AND grading_period=? AND scheduled_date=?
              ORDER BY quiz_id',
            [$assignmentId, $period, $activityDate]
        );
    } // end of activitiesOnDate()

    public static function createAttendanceSession(
        int $assignmentId,
        int $teacherId,
        string $period,
        string $meetingDate,
        string $label
    ): void {
        self::assertPeriod($period);
        $zone = new DateTimeZone('Asia/Manila');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $meetingDate, $zone);
        if (!$date || $date->format('Y-m-d') !== $meetingDate) {
            throw new InvalidArgumentException('Choose a valid attendance date.');
        }
        if ($meetingDate !== (new DateTimeImmutable('now', $zone))->format('Y-m-d')) {
            throw new InvalidArgumentException('Attendance meetings can only be created for today.');
        }
        if (trim($label) === '' || strlen($label) > 80) {
            throw new InvalidArgumentException('Enter a class meeting label of 1 to 80 characters.');
        }
        $pdo = db();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            self::lockAssignment($assignmentId, $teacherId);
            $duplicate = dbQuery(
                'SELECT attendance_session_id
                   FROM teacher_attendance_sessions
                  WHERE assignment_id=? AND grading_period=? AND meeting_date=? AND session_label=?
                  LIMIT 1',
                [$assignmentId, $period, $meetingDate, trim($label)]
            )[0] ?? null;
            if ($duplicate) {
                throw new RuntimeException('A class meeting with this date and label already exists.');
            }
            dbExecute(
                'INSERT INTO teacher_attendance_sessions
                   (assignment_id, grading_period, meeting_date, session_label, created_by_teacher_id)
                 VALUES (?, ?, ?, ?, ?)',
                [$assignmentId, $period, $meetingDate, trim($label), $teacherId]
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of createAttendanceSession()

    public static function saveAttendance(
        int $sessionId,
        int $assignmentId,
        int $teacherId,
        string $period,
        array $statuses
    ): void {
        self::assertPeriod($period);
        $pdo = db();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $assignment = self::lockAssignment($assignmentId, $teacherId);
            $session = dbQuery(
                'SELECT attendance_session_id
                   FROM teacher_attendance_sessions
                  WHERE attendance_session_id=? AND assignment_id=? AND grading_period=?
                  LIMIT 1 FOR UPDATE',
                [$sessionId, $assignmentId, $period]
            )[0] ?? null;
            if (!$session) {
                throw new RuntimeException('This attendance meeting is not part of your assignment.');
            }

            $roster = self::roster($assignment);
            $allowed = [];
            foreach ($roster as $student) {
                $allowed[(int)$student['student_id']] = true;
            }
            foreach ($statuses as $studentKey => $status) {
                if (!ctype_digit((string)$studentKey) || !isset($allowed[(int)$studentKey]) ||
                    !in_array($status, ['', 'P', 'A', 'L', 'E'], true)) {
                    throw new InvalidArgumentException('Attendance contains an invalid student or status.');
                }
            }

            foreach ($roster as $student) {
                $studentId = (int)$student['student_id'];
                $grade = self::gradeStatus($assignmentId, $studentId, $period);
                $mark = $statuses[$studentId] ?? $statuses[(string)$studentId] ?? null;
                if ($mark === null) {
                    throw new InvalidArgumentException('Choose an attendance status for every student.');
                }
                if (in_array($grade, ['SUBMITTED', 'APPROVED'], true)) {
                    if ($mark !== '') {
                        throw new RuntimeException('Attendance for a submitted grade is locked until a correction is requested.');
                    }
                    continue;
                }
                if ($mark === '') {
                    dbExecute(
                        'DELETE FROM teacher_attendance_records
                          WHERE attendance_session_id=? AND student_id=?',
                        [$sessionId, $studentId]
                    );
                    continue;
                }
                dbExecute(
                    'INSERT INTO teacher_attendance_records
                       (attendance_session_id, student_id, attendance_status, updated_by_teacher_id)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       attendance_status=VALUES(attendance_status),
                       updated_by_teacher_id=VALUES(updated_by_teacher_id)',
                    [$sessionId, $studentId, match ($mark) {
                        'P' => 'PRESENT',
                        'L' => 'LATE',
                        'E' => 'EXCUSED',
                        default => 'ABSENT',
                    }, $teacherId]
                );
            }
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of saveAttendance()

    public static function createActivity(
        int $assignmentId,
        int $teacherId,
        string $period,
        string $title,
        mixed $maxPoints,
        string $scheduledDate = '',
        string $activityType = 'QUIZ'
    ): int {
        self::assertPeriod($period);
        $title = trim($title);
        if ($title === '' || strlen($title) > 120) {
            throw new InvalidArgumentException('Enter an activity title of 1 to 120 characters.');
        }
        if (!is_numeric($maxPoints) || !is_finite((float)$maxPoints) || (float)$maxPoints <= 0 ||
            (float)$maxPoints > 999999.99) {
            throw new InvalidArgumentException('Maximum points must be greater than 0 and at most 999999.99.');
        }
        if (!in_array($activityType, ['QUIZ', 'EXAMINATION', 'ACTIVITY'], true)) {
            throw new InvalidArgumentException('Select a valid activity type.');
        }
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $scheduledDate,
            new DateTimeZone('Asia/Manila')
        );
        if (!$date || $date->format('Y-m-d') !== $scheduledDate) {
            throw new InvalidArgumentException('Choose a valid activity date.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            self::lockAssignment($assignmentId, $teacherId);
            $duplicate = dbQuery(
                'SELECT quiz_id
                   FROM teacher_quizzes
                  WHERE assignment_id=? AND grading_period=? AND quiz_title=?
                  LIMIT 1',
                [$assignmentId, $period, $title]
            )[0] ?? null;
            if ($duplicate) {
                throw new RuntimeException('An activity with this name already exists in this grading period.');
            }
            dbExecute(
                'INSERT INTO teacher_quizzes
                   (assignment_id, grading_period, quiz_title, max_points, scheduled_date,
                    activity_type, created_by_teacher_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$assignmentId, $period, $title, round((float)$maxPoints, 2),
                 $scheduledDate, $activityType, $teacherId]
            );
            $activityId = (int)db()->lastInsertId();
            dbExecute(
                'INSERT IGNORE INTO teacher_attendance_sessions
                   (assignment_id, grading_period, meeting_date, session_label,
                    activity_id, created_by_teacher_id)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$assignmentId, $period, $scheduledDate, 'Activity ' . $activityId . ' Attendance',
                 $activityId, $teacherId]
            );
            $pdo->commit();
            return $activityId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of createActivity()

    public static function updateActivity(
        int $activityId,
        int $assignmentId,
        int $teacherId,
        string $period,
        string $title,
        mixed $maxPoints,
        string $scheduledDate,
        string $activityType
    ): void {
        self::assertPeriod($period);
        $title = trim($title);
        if ($activityId <= 0 || $title === '' || strlen($title) > 120) {
            throw new InvalidArgumentException('Enter a valid activity title.');
        }
        if (!is_numeric($maxPoints) || !is_finite((float)$maxPoints) || (float)$maxPoints <= 0 ||
            (float)$maxPoints > 999999.99) {
            throw new InvalidArgumentException('Maximum points must be greater than 0 and at most 999999.99.');
        }
        if (!in_array($activityType, ['QUIZ', 'EXAMINATION', 'ACTIVITY'], true)) {
            throw new InvalidArgumentException('Select a valid activity type.');
        }
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $scheduledDate,
            new DateTimeZone('Asia/Manila')
        );
        if (!$date || $date->format('Y-m-d') !== $scheduledDate) {
            throw new InvalidArgumentException('Choose a valid activity date.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            self::lockAssignment($assignmentId, $teacherId);
            $activity = dbQuery(
                'SELECT quiz_id, activity_type
                   FROM teacher_quizzes
                  WHERE quiz_id=? AND assignment_id=? AND grading_period=?
                  LIMIT 1 FOR UPDATE',
                [$activityId, $assignmentId, $period]
            )[0] ?? null;
            if (!$activity) {
                throw new RuntimeException('This activity is not available in your assignment.');
            }
            $duplicate = dbQuery(
                'SELECT quiz_id
                   FROM teacher_quizzes
                  WHERE assignment_id=? AND grading_period=? AND quiz_title=? AND quiz_id<>?
                  LIMIT 1',
                [$assignmentId, $period, $title, $activityId]
            )[0] ?? null;
            if ($duplicate) {
                throw new RuntimeException('An activity with this name already exists in this grading period.');
            }
            $scoreData = dbQuery(
                'SELECT COUNT(*) AS total, MAX(points_earned) AS max_score
                   FROM teacher_quiz_scores
                  WHERE quiz_id=?',
                [$activityId]
            )[0];
            if ((int)$scoreData['total'] > 0 && $activity['activity_type'] !== $activityType) {
                throw new RuntimeException('The activity type cannot change after scores have been recorded.');
            }
            if ($scoreData['max_score'] !== null && (float)$maxPoints < (float)$scoreData['max_score']) {
                throw new RuntimeException('Maximum points cannot be lower than an already recorded score.');
            }

            dbExecute(
                'UPDATE teacher_quizzes
                    SET quiz_title=?, max_points=?, scheduled_date=?, activity_type=?
                  WHERE quiz_id=? AND assignment_id=? AND grading_period=?',
                [$title, round((float)$maxPoints, 2), $scheduledDate, $activityType,
                 $activityId, $assignmentId, $period]
            );
            dbExecute(
                'UPDATE teacher_attendance_sessions
                    SET meeting_date=?
                  WHERE assignment_id=? AND grading_period=? AND activity_id=?',
                [$scheduledDate, $assignmentId, $period, $activityId]
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of updateActivity()

    public static function deleteActivity(
        int $activityId,
        int $assignmentId,
        int $teacherId,
        string $period
    ): void {
        self::assertPeriod($period);
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Select a valid activity to delete.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            self::lockAssignment($assignmentId, $teacherId);
            $activity = dbQuery(
                'SELECT quiz_id
                   FROM teacher_quizzes
                  WHERE quiz_id=? AND assignment_id=? AND grading_period=?
                  LIMIT 1 FOR UPDATE',
                [$activityId, $assignmentId, $period]
            )[0] ?? null;
            if (!$activity) {
                throw new RuntimeException('This activity is not available in your assignment.');
            }
            $recordCounts = dbQuery(
                'SELECT
                    (SELECT COUNT(*) FROM teacher_quiz_scores WHERE quiz_id=?) AS score_count,
                    (SELECT COUNT(*)
                       FROM teacher_attendance_records r
                       JOIN teacher_attendance_sessions s
                         ON s.attendance_session_id=r.attendance_session_id
                      WHERE s.activity_id=?) AS attendance_count',
                [$activityId, $activityId]
            )[0];
            if ((int)$recordCounts['score_count'] > 0 || (int)$recordCounts['attendance_count'] > 0) {
                throw new RuntimeException('This activity has recorded scores or attendance and cannot be deleted.');
            }
            dbExecute(
                'DELETE FROM teacher_attendance_sessions
                  WHERE assignment_id=? AND grading_period=? AND activity_id=?',
                [$assignmentId, $period, $activityId]
            );
            dbExecute(
                'DELETE FROM teacher_quizzes
                  WHERE quiz_id=? AND assignment_id=? AND grading_period=?',
                [$activityId, $assignmentId, $period]
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of deleteActivity()

    public static function saveQuizScores(
        int $quizId,
        int $assignmentId,
        int $teacherId,
        string $period,
        array $scores
    ): void {
        self::assertPeriod($period);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            self::lockAssignment($assignmentId, $teacherId);
            $quiz = dbQuery(
                'SELECT quiz_id, max_points
                   FROM teacher_quizzes
                  WHERE quiz_id=? AND assignment_id=? AND grading_period=?
                  LIMIT 1 FOR UPDATE',
                [$quizId, $assignmentId, $period]
            )[0] ?? null;
            if (!$quiz) {
                throw new RuntimeException('This quiz is not part of your assignment.');
            }

            $roster = self::roster(self::assignment($assignmentId, $teacherId));
            $allowed = [];
            foreach ($roster as $student) {
                $allowed[(int)$student['student_id']] = true;
            }
            foreach ($scores as $studentKey => $value) {
                if (!ctype_digit((string)$studentKey) || !isset($allowed[(int)$studentKey])) {
                    throw new InvalidArgumentException('Quiz scores contain a student outside your section.');
                }
                if ($value !== '' && (!is_numeric($value) || !is_finite((float)$value) ||
                    (float)$value < 0 || (float)$value > (float)$quiz['max_points'])) {
                    throw new InvalidArgumentException('Quiz scores must be between 0 and the quiz maximum.');
                }
            }

            foreach ($roster as $student) {
                $studentId = (int)$student['student_id'];
                $hasPostedScore = array_key_exists((string)$studentId, $scores) ||
                    array_key_exists($studentId, $scores);
                if (!$hasPostedScore) {
                    continue;
                }
                $grade = self::gradeStatus($assignmentId, $studentId, $period);
                if (in_array($grade, ['SUBMITTED', 'APPROVED'], true)) {
                    throw new RuntimeException('Quiz scores for a submitted grade are locked until a correction is requested.');
                }
                $value = $scores[$studentId] ?? $scores[(string)$studentId] ?? '';
                if ($value === '') {
                    dbExecute(
                        'DELETE FROM teacher_quiz_scores WHERE quiz_id=? AND student_id=?',
                        [$quizId, $studentId]
                    );
                    continue;
                }
                dbExecute(
                    'INSERT INTO teacher_quiz_scores
                       (quiz_id, student_id, points_earned, updated_by_teacher_id)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       points_earned=VALUES(points_earned),
                       updated_by_teacher_id=VALUES(updated_by_teacher_id)',
                    [$quizId, $studentId, round((float)$value, 2), $teacherId]
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of saveQuizScores()

    public static function assessmentData(
        int $assignmentId,
        string $period,
        array $students,
        string $activityDate = '',
        int $activityId = 0,
        bool $allPeriod = false
    ): array {
        if (!$allPeriod && $activityDate === '') {
            $zone = new DateTimeZone('Asia/Manila');
            $activityDate = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
        }
        $sessions = $allPeriod
            ? dbQuery(
                'SELECT attendance_session_id, meeting_date, session_label
                   FROM teacher_attendance_sessions
                  WHERE assignment_id=? AND grading_period=?
                  ORDER BY meeting_date, attendance_session_id',
                [$assignmentId, $period]
            )
            : dbQuery(
                'SELECT attendance_session_id, meeting_date, session_label
                   FROM teacher_attendance_sessions
                  WHERE assignment_id=? AND grading_period=? AND meeting_date=?
                    AND (?=0 OR activity_id=? OR activity_id IS NULL)
                  ORDER BY meeting_date, attendance_session_id',
                [$assignmentId, $period, $activityDate, $activityId, $activityId]
            );
        $attendance = [];
        if ($sessions) {
            $sessionIds = array_map(fn($row) => (int)$row['attendance_session_id'], $sessions);
            $placeholders = implode(',', array_fill(0, count($sessionIds), '?'));
            $records = dbQuery(
                'SELECT attendance_session_id, student_id, attendance_status
                   FROM teacher_attendance_records
                  WHERE attendance_session_id IN (' . $placeholders . ')',
                $sessionIds
            );
            foreach ($records as $record) {
                $attendance[(int)$record['attendance_session_id']][(int)$record['student_id']] =
                    $record['attendance_status'];
            }
        }

        if ($allPeriod) {
            $quizzes = dbQuery(
                'SELECT quiz_id, quiz_title, max_points, scheduled_date, activity_type
                   FROM teacher_quizzes
                  WHERE assignment_id=? AND grading_period=?
                  ORDER BY scheduled_date, quiz_id',
                [$assignmentId, $period]
            );
        } elseif ($activityId > 0) {
            $quizzes = dbQuery(
                'SELECT quiz_id, quiz_title, max_points, scheduled_date, activity_type
                   FROM teacher_quizzes
                  WHERE assignment_id=? AND grading_period=? AND quiz_id=? AND scheduled_date=?
                  LIMIT 1',
                [$assignmentId, $period, $activityId, $activityDate]
            );
        } else {
            $quizzes = self::activitiesOnDate($assignmentId, $period, $activityDate);
        }
        $quizScores = [];
        if ($quizzes) {
            $quizIds = array_map(fn($row) => (int)$row['quiz_id'], $quizzes);
            $placeholders = implode(',', array_fill(0, count($quizIds), '?'));
            $records = dbQuery(
                'SELECT quiz_id, student_id, points_earned
                   FROM teacher_quiz_scores
                  WHERE quiz_id IN (' . $placeholders . ')',
                $quizIds
            );
            foreach ($records as $record) {
                $quizScores[(int)$record['quiz_id']][(int)$record['student_id']] =
                    (float)$record['points_earned'];
            }
        }

        $totals = [];
        foreach ($students as $student) {
            $studentId = (int)$student['student_id'];
            $attendancePoints = 0.0;
            $attendanceMarked = 0;
            foreach ($sessions as $session) {
                $status = $attendance[(int)$session['attendance_session_id']][$studentId] ?? null;
                if ($status === null) {
                    continue;
                }
                $attendanceMarked++;
                $attendancePoints += match ($status) {
                    'PRESENT' => 1.0,
                    'EXCUSED' => 1.0,
                    'LATE' => 0.5,
                    default => 0.0,
                };
            }
            $sessionCount = count($sessions);

            $earned = 0.0;
            $possible = 0.0;
            $quizCount = count($quizzes);
            $quizScored = 0;
            foreach ($quizzes as $quiz) {
                $possible += (float)$quiz['max_points'];
                $quizId = (int)$quiz['quiz_id'];
                if (isset($quizScores[$quizId]) && array_key_exists($studentId, $quizScores[$quizId])) {
                    $earned += $quizScores[$quizId][$studentId];
                    $quizScored++;
                }
            }
            $quizComplete = $quizCount > 0 && $quizScored === $quizCount;

            $totals[$studentId] = [
                'attendance_score' => $attendanceMarked > 0
                    ? round(($attendancePoints / $attendanceMarked) * 100, 2)
                    : null,
                'attendance_marked' => $attendanceMarked,
                'attendance_total' => $sessionCount,
                'attendance_complete' => $sessionCount > 0 && $attendanceMarked === $sessionCount,
                'quiz_score' => $quizComplete && $possible > 0
                    ? round(($earned / $possible) * 100, 2)
                    : null,
                'quiz_earned' => round($earned, 2),
                'quiz_possible' => round($possible, 2),
                'quiz_scored' => $quizScored,
                'quiz_total' => $quizCount,
                'quiz_complete' => $quizComplete,
            ];
        }

        return [
            'sessions' => $sessions,
            'attendance' => $attendance,
            'quizzes' => $quizzes,
            'quiz_scores' => $quizScores,
            'totals' => $totals,
        ];
    } // end of assessmentData()

    public static function periodAssessmentData(
        int $assignmentId,
        string $period,
        array $students
    ): array {
        self::assertPeriod($period);
        return self::assessmentData($assignmentId, $period, $students, '', 0, true);
    } // end of periodAssessmentData()

    public static function savePeriodScoreSheet(
        int $assignmentId,
        int $teacherId,
        string $period,
        string $action,
        array $scores,
        array $attendanceMarks
    ): void {
        self::assertPeriod($period);
        if (!in_array($action, ['draft', 'submit'], true)) {
            throw new InvalidArgumentException('Choose whether to save a draft or submit the grading period.');
        }

        $pdo = db();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $assignment = self::lockAssignment($assignmentId, $teacherId);
            $roster = self::roster($assignment);
            $allowedStudents = [];
            foreach ($roster as $student) {
                $allowedStudents[(int)$student['student_id']] = true;
            }

            $activities = dbQuery(
                'SELECT quiz_id, max_points
                   FROM teacher_quizzes
                  WHERE assignment_id=? AND grading_period=?',
                [$assignmentId, $period]
            );
            $activityMaxPoints = [];
            foreach ($activities as $activity) {
                $activityMaxPoints[(int)$activity['quiz_id']] = (float)$activity['max_points'];
            }

            $sessionRows = dbQuery(
                'SELECT attendance_session_id
                   FROM teacher_attendance_sessions
                  WHERE assignment_id=? AND grading_period=?',
                [$assignmentId, $period]
            );
            $allowedSessions = [];
            foreach ($sessionRows as $session) {
                $allowedSessions[(int)$session['attendance_session_id']] = true;
            }

            $gradeRows = dbQuery(
                'SELECT student_id, teacher_id, status
                   FROM teacher_grades
                  WHERE assignment_id=? AND grading_period=?
                  FOR UPDATE',
                [$assignmentId, $period]
            );
            $gradeStatuses = [];
            foreach ($gradeRows as $grade) {
                $studentId = (int)$grade['student_id'];
                if (!isset($allowedStudents[$studentId])) {
                    continue;
                }
                if ((int)$grade['teacher_id'] !== $teacherId) {
                    throw new RuntimeException('A saved grade does not belong to your current assignment.');
                }
                $gradeStatuses[$studentId] = (string)$grade['status'];
            }

            foreach ($scores as $activityKey => $studentScores) {
                if (!ctype_digit((string)$activityKey) ||
                    !array_key_exists((int)$activityKey, $activityMaxPoints) ||
                    !is_array($studentScores)) {
                    throw new InvalidArgumentException('Scores contain an activity outside your grading period.');
                }
                $activityId = (int)$activityKey;
                foreach ($studentScores as $studentKey => $value) {
                    if (!ctype_digit((string)$studentKey) || !isset($allowedStudents[(int)$studentKey])) {
                        throw new InvalidArgumentException('Scores contain a student outside your section.');
                    }
                    $studentId = (int)$studentKey;
                    if (in_array($gradeStatuses[$studentId] ?? '', ['SUBMITTED', 'APPROVED'], true)) {
                        throw new RuntimeException('A submitted or approved grade is locked until an authorized correction is requested.');
                    }
                    $score = self::nullableScore($value);
                    if ($score === false || ($score !== null && $score > $activityMaxPoints[$activityId])) {
                        throw new InvalidArgumentException(
                            'Activity scores must be between 0 and the maximum points for that activity.'
                        );
                    }
                    if ($score === null) {
                        dbExecute(
                            'DELETE FROM teacher_quiz_scores WHERE quiz_id=? AND student_id=?',
                            [$activityId, $studentId]
                        );
                    } else {
                        dbExecute(
                            'INSERT INTO teacher_quiz_scores
                               (quiz_id, student_id, points_earned, updated_by_teacher_id)
                             VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE
                               points_earned=VALUES(points_earned),
                               updated_by_teacher_id=VALUES(updated_by_teacher_id)',
                            [$activityId, $studentId, round($score, 2), $teacherId]
                        );
                    }
                }
            }

            foreach ($attendanceMarks as $sessionKey => $studentMarks) {
                if (!ctype_digit((string)$sessionKey) ||
                    !isset($allowedSessions[(int)$sessionKey]) ||
                    !is_array($studentMarks)) {
                    throw new InvalidArgumentException('Attendance contains a meeting outside your grading period.');
                }
                $sessionId = (int)$sessionKey;
                foreach ($studentMarks as $studentKey => $mark) {
                    if (!ctype_digit((string)$studentKey) || !isset($allowedStudents[(int)$studentKey]) ||
                        !in_array($mark, ['', 'P', 'A', 'L', 'E'], true)) {
                        throw new InvalidArgumentException('Attendance contains an invalid student or status.');
                    }
                    $studentId = (int)$studentKey;
                    if (in_array($gradeStatuses[$studentId] ?? '', ['SUBMITTED', 'APPROVED'], true)) {
                        throw new RuntimeException('A submitted or approved grade is locked until an authorized correction is requested.');
                    }
                    if ($mark === '') {
                        dbExecute(
                            'DELETE FROM teacher_attendance_records
                              WHERE attendance_session_id=? AND student_id=?',
                            [$sessionId, $studentId]
                        );
                        continue;
                    }
                    dbExecute(
                        'INSERT INTO teacher_attendance_records
                           (attendance_session_id, student_id, attendance_status, updated_by_teacher_id)
                         VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                           attendance_status=VALUES(attendance_status),
                           updated_by_teacher_id=VALUES(updated_by_teacher_id)',
                        [$sessionId, $studentId, match ($mark) {
                            'P' => 'PRESENT',
                            'L' => 'LATE',
                            'E' => 'EXCUSED',
                            default => 'ABSENT',
                        }, $teacherId]
                    );
                }
            }

            if ($action === 'submit') {
                foreach ($roster as $student) {
                    $studentId = (int)$student['student_id'];
                    if (in_array($gradeStatuses[$studentId] ?? '', ['SUBMITTED', 'APPROVED'], true)) {
                        continue;
                    }
                    $summary = self::periodGradeSummary($assignmentId, $period, $studentId);
                    if (!$summary['complete']) {
                        throw new InvalidArgumentException(
                            'Cannot submit yet. Complete every performance task, quiz, examination, and attendance record for each student.'
                        );
                    }
                    self::saveSubmittedGrade($assignment, $teacherId, $studentId, $period, $summary);
                }
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of savePeriodScoreSheet()

    public static function saveScoreSheet(
        int $assignmentId,
        int $teacherId,
        int $studentId,
        string $period,
        string $action,
        array $attendanceMarks,
        mixed $scoreValue,
        int $activityId,
        string $activityDate
    ): void {
        self::assertPeriod($period);
        if (!in_array($action, ['draft', 'submit'], true)) {
            throw new InvalidArgumentException('Choose whether to save a draft or submit the activity.');
        }
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Select a scheduled activity.');
        }
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $activityDate,
            new DateTimeZone('Asia/Manila')
        );
        if (!$date || $date->format('Y-m-d') !== $activityDate) {
            throw new InvalidArgumentException('Choose a valid activity date.');
        }

        $score = self::nullableScore($scoreValue);
        if ($score === false) {
            throw new InvalidArgumentException('Activity score must be a valid non-negative number.');
        }

        $pdo = db();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $assignment = self::lockAssignment($assignmentId, $teacherId);
            $student = dbQuery(
                'SELECT student_id
                   FROM students
                  WHERE student_id=? AND year_level=? AND section=? AND is_active=1
                  LIMIT 1',
                [$studentId, (int)$assignment['year_level'], (string)$assignment['section']]
            )[0] ?? null;
            if (!$student) {
                throw new RuntimeException('You are not assigned to this student and subject section.');
            }

            $existing = dbQuery(
                'SELECT teacher_id, status FROM teacher_grades
                  WHERE student_id=? AND assignment_id=? AND grading_period=?
                  LIMIT 1 FOR UPDATE',
                [$studentId, $assignmentId, $period]
            )[0] ?? null;
            if ($existing && (int)$existing['teacher_id'] !== $teacherId) {
                throw new RuntimeException('This grade belongs to a different teacher.');
            }
            if (in_array($existing['status'] ?? '', ['SUBMITTED', 'APPROVED'], true)) {
                $hasPostedChanges = $score !== null;
                foreach ($attendanceMarks as $mark) {
                    if ($mark !== '') {
                        $hasPostedChanges = true;
                        break;
                    }
                }
                if ($hasPostedChanges) {
                    throw new RuntimeException('This grade is submitted or approved. Editing requires an authorized correction request.');
                }
                if ($ownsTransaction) {
                    $pdo->commit();
                }
                return;
            }

            $activity = dbQuery(
                'SELECT quiz_id, max_points, activity_type, scheduled_date
                   FROM teacher_quizzes
                  WHERE quiz_id=? AND assignment_id=? AND grading_period=? AND scheduled_date=?
                  LIMIT 1 FOR UPDATE',
                [$activityId, $assignmentId, $period, $activityDate]
            )[0] ?? null;
            if (!$activity) {
                throw new RuntimeException('This activity is not scheduled for your assignment and selected date.');
            }
            if ($score !== null && $score > (float)$activity['max_points']) {
                throw new InvalidArgumentException('Activity score cannot exceed the maximum points.');
            }

            $sessions = dbQuery(
                'SELECT attendance_session_id
                   FROM teacher_attendance_sessions
                  WHERE assignment_id=? AND grading_period=? AND meeting_date=?
                    AND (activity_id=? OR activity_id IS NULL)
                  ORDER BY attendance_session_id
                  FOR UPDATE',
                [$assignmentId, $period, $activityDate, $activityId]
            );
            if (!$sessions) {
                throw new RuntimeException('No attendance session is associated with this activity. Please contact the Program Head.');
            }
            $allowedSessions = [];
            foreach ($sessions as $session) {
                $allowedSessions[(int)$session['attendance_session_id']] = true;
            }

            foreach ($attendanceMarks as $sessionKey => $value) {
                if (!ctype_digit((string)$sessionKey) || !isset($allowedSessions[(int)$sessionKey]) ||
                    !in_array($value, ['', 'P', 'A', 'L', 'E'], true)) {
                    throw new InvalidArgumentException('Attendance must use P, A, L, or E for an assigned class meeting.');
                }
            }

            foreach ($sessions as $session) {
                $sessionId = (int)$session['attendance_session_id'];
                if (!array_key_exists($sessionId, $attendanceMarks) &&
                    !array_key_exists((string)$sessionId, $attendanceMarks)) {
                    continue;
                }
                $value = $attendanceMarks[$sessionId] ?? $attendanceMarks[(string)$sessionId];
                if ($value === '') {
                    dbExecute(
                        'DELETE FROM teacher_attendance_records
                          WHERE attendance_session_id=? AND student_id=?',
                        [$sessionId, $studentId]
                    );
                    continue;
                }
                dbExecute(
                    'INSERT INTO teacher_attendance_records
                       (attendance_session_id, student_id, attendance_status, updated_by_teacher_id)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       attendance_status=VALUES(attendance_status),
                       updated_by_teacher_id=VALUES(updated_by_teacher_id)',
                    [$sessionId, $studentId, match ((string)$value) {
                        'P' => 'PRESENT',
                        'L' => 'LATE',
                        'E' => 'EXCUSED',
                        default => 'ABSENT',
                    }, $teacherId]
                );
            }
            if ($score !== null) {
                dbExecute(
                    'INSERT INTO teacher_quiz_scores
                       (quiz_id, student_id, points_earned, updated_by_teacher_id)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       points_earned=VALUES(points_earned),
                       updated_by_teacher_id=VALUES(updated_by_teacher_id)',
                    [$activityId, $studentId, round($score, 2), $teacherId]
                );
            } else {
                dbExecute(
                    'DELETE FROM teacher_quiz_scores WHERE quiz_id=? AND student_id=?',
                    [$activityId, $studentId]
                );
            }

            if ($action === 'draft') {
                if ($ownsTransaction) {
                    $pdo->commit();
                }
                return;
            }

            $summary = self::periodGradeSummary($assignmentId, $period, $studentId);
            if (!$summary['complete']) {
                throw new InvalidArgumentException(
                    'Cannot submit yet. Save scores for all performance activities, quizzes, examinations, and attendance meetings in this period.'
                );
            }
            self::saveSubmittedGrade($assignment, $teacherId, $studentId, $period, $summary);
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of saveScoreSheet()

    public static function periodGrades(int $assignmentId): array
    {
        $rows = dbQuery(
            'SELECT student_id, grading_period, calculated_score, raw_grade, gpe, status
               FROM teacher_grades
              WHERE assignment_id=? AND grading_period IN (\'Prelim\', \'Midterm\', \'Finals\')',
            [$assignmentId]
        );
        $grades = [];
        foreach ($rows as $row) {
            $grades[(int)$row['student_id']][$row['grading_period']] = $row;
        }
        return $grades;
    } // end of periodGrades()

    public static function periodGradeSummary(int $assignmentId, string $period, int $studentId): array
    {
        self::assertPeriod($period);
        $activities = dbQuery(
            'SELECT q.quiz_id, q.activity_type, q.max_points,
                     qs.quiz_score_id, qs.points_earned
               FROM teacher_quizzes q
               LEFT JOIN teacher_quiz_scores qs
                  ON qs.quiz_id=q.quiz_id AND qs.student_id=?
              WHERE q.assignment_id=? AND q.grading_period=?
              ORDER BY q.scheduled_date, q.quiz_id',
            [$studentId, $assignmentId, $period]
        );
        $components = [
            'performance' => ['count' => 0, 'scored' => 0, 'earned' => 0.0, 'possible' => 0.0, 'scored_possible' => 0.0],
            'quiz' => ['count' => 0, 'scored' => 0, 'earned' => 0.0, 'possible' => 0.0, 'scored_possible' => 0.0],
            'exam' => ['count' => 0, 'scored' => 0, 'earned' => 0.0, 'possible' => 0.0, 'scored_possible' => 0.0],
        ];
        foreach ($activities as $activity) {
            $componentKey = match ($activity['activity_type']) {
                 'ACTIVITY' => 'performance',
                 'EXAMINATION' => 'exam',
                 default => 'quiz',
            };
            $components[$componentKey]['count']++;
            $components[$componentKey]['possible'] += (float)$activity['max_points'];
            if ($activity['quiz_score_id'] !== null) {
                 $components[$componentKey]['scored']++;
                 $components[$componentKey]['earned'] += (float)$activity['points_earned'];
                 $components[$componentKey]['scored_possible'] += (float)$activity['max_points'];
            }
        }

        $attendance = dbQuery(
            'SELECT COUNT(s.attendance_session_id) AS total_sessions,
                     COUNT(r.attendance_record_id) AS recorded_sessions,
                     COALESCE(SUM(CASE r.attendance_status
                       WHEN \'PRESENT\' THEN 1.0 WHEN \'EXCUSED\' THEN 1.0
                       WHEN \'LATE\' THEN 0.5 ELSE 0.0 END), 0) AS points
               FROM teacher_attendance_sessions s
               LEFT JOIN teacher_attendance_records r
                  ON r.attendance_session_id=s.attendance_session_id AND r.student_id=?
              WHERE s.assignment_id=? AND s.grading_period=?',
            [$studentId, $assignmentId, $period]
        )[0];
        $recorded = (int)$attendance['recorded_sessions'];
        $sessionCount = (int)$attendance['total_sessions'];
        $attendancePs = $recorded > 0
            ? round(((float)$attendance['points'] / $recorded) * 100, 2)
            : null;
        $attendanceComplete = $sessionCount > 0 && $recorded === $sessionCount;

        foreach ($components as &$component) {
            $component['ps'] = $component['scored'] > 0 && $component['scored_possible'] > 0
                 ? round(($component['earned'] / $component['scored_possible']) * 100, 2)
                 : null;
            $component['complete'] = $component['count'] > 0 &&
                 $component['scored'] === $component['count'] &&
                 $component['possible'] > 0;
        }
        unset($component);

        $complete = $components['performance']['complete'] &&
            $components['quiz']['complete'] &&
            $components['exam']['complete'] &&
            $attendanceComplete;
        $performancePs = $components['performance']['ps'] !== null && $attendancePs !== null
            ? round(($components['performance']['ps'] + (float)$attendancePs) / 2, 2)
            : null;
        $quizPs = $components['quiz']['ps'];
        $examPs = $components['exam']['ps'];
        $performanceWs = $performancePs !== null ? round($performancePs * 0.30, 2) : null;
        $quizWs = $quizPs !== null ? round($quizPs * 0.30, 2) : null;
        $examWs = $examPs !== null ? round($examPs * 0.40, 2) : null;

        return [
            'components' => $components,
            'attendance_ps' => $attendancePs,
            'attendance_points' => (float)$attendance['points'],
            'attendance_recorded' => $recorded,
            'attendance_sessions' => $sessionCount,
            'attendance_complete' => $attendanceComplete,
            'performance_ps' => $performancePs,
            'performance_ws' => $performanceWs,
            'quiz_ps' => $quizPs,
            'quiz_ws' => $quizWs,
            'exam_ps' => $examPs,
            'exam_ws' => $examWs,
            'initial_grade' => $complete
                 ? round((float)$performanceWs + (float)$quizWs + (float)$examWs, 2)
                 : null,
            'complete' => $complete,
        ];
    } // end of periodGradeSummary()

    private static function saveSubmittedGrade(
        array $assignment,
        int $teacherId,
        int $studentId,
        string $period,
        array $summary
    ): void {
        $calculated = $summary['initial_grade'];
        $raw = (int)round($calculated);
        $gpe = rawToGpe($raw);
        $assignmentId = (int)$assignment['assignment_id'];

        dbExecute(
            'INSERT INTO teacher_grades
               (teacher_id, student_id, course_id, assignment_id, year_level, section,
                semester, academic_year, grading_period, quiz_score, attendance_score,
                activity_score, exam_score, quiz_weight, attendance_weight, activity_weight, exam_weight,
                calculated_score, raw_grade, gpe, is_complete, status, submitted_at,
                submitted_by_teacher_id, created_by_teacher_id, updated_by_teacher_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 30, 0, 30, 40, ?, ?, ?, 1, \'APPROVED\',
                     NOW(), ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               quiz_score=VALUES(quiz_score),
               attendance_score=VALUES(attendance_score),
               activity_score=VALUES(activity_score),
               exam_score=VALUES(exam_score),
               quiz_weight=30,
               attendance_weight=0,
               activity_weight=30,
               exam_weight=40,
               calculated_score=VALUES(calculated_score),
               raw_grade=VALUES(raw_grade),
               gpe=VALUES(gpe),
               is_complete=1,
               status=\'APPROVED\',
               submitted_at=NOW(),
               submitted_by_teacher_id=VALUES(submitted_by_teacher_id),
               reviewed_by_program_head_id=NULL,
               reviewed_at=NULL,
               review_reason=NULL,
               correction_requested_by=NULL,
               correction_request=NULL,
               correction_requested_at=NULL,
               updated_by_teacher_id=VALUES(updated_by_teacher_id)',
            [
                $teacherId, $studentId, (int)$assignment['course_id'], $assignmentId,
                (int)$assignment['year_level'], (string)$assignment['section'],
                (int)$assignment['semester'], (string)$assignment['academic_year'], $period,
                $summary['quiz_ps'], $summary['attendance_ps'],
                $summary['performance_ps'], $summary['exam_ps'],
                $calculated, $raw, $gpe,
                $teacherId, $teacherId, $teacherId,
            ]
        );
        Grade::save($studentId, (int)$assignment['course_id'], $raw, null);
    } // end of saveSubmittedGrade()

    private static function lockAssignment(int $assignmentId, int $teacherId): array
    {
        $assignment = dbQuery(
            'SELECT assignment_id, course_id, year_level, section, semester, academic_year
               FROM teacher_assignments
              WHERE assignment_id=? AND teacher_id=? AND is_active=1
              LIMIT 1 FOR UPDATE',
            [$assignmentId, $teacherId]
        )[0] ?? null;
        if (!$assignment) {
            throw new RuntimeException('You are not assigned to this subject and section.');
        }
        return $assignment;
    } // end of lockAssignment()

    private static function gradeStatus(int $assignmentId, int $studentId, string $period): ?string
    {
        $row = dbQuery(
            'SELECT status FROM teacher_grades
              WHERE assignment_id=? AND student_id=? AND grading_period=?
              LIMIT 1 FOR UPDATE',
            [$assignmentId, $studentId, $period]
        )[0] ?? null;
        return $row['status'] ?? null;
    } // end of gradeStatus()

    private static function nullableScore(mixed $value): float|false|null
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return false;
        }
        $score = (float)$value;
        return $score >= 0 ? $score : false;
    } // end of nullableScore()

    private static function assertPeriod(string $period): void
    {
        if (!self::isValidPeriod($period)) {
            throw new InvalidArgumentException('Select a valid grading period.');
        }
    } // end of assertPeriod()
}
