<?php
/*
 * SYSTEM FLOW: Teacher-to-adviser intervention model
 * - Finds course assignments and prior teacher grades for a student.
 * - Creates and lists teacher advising requests.
 * - Allows advisers or assigned staff to respond and update request status.
 *
 * This is separate from AdvisingRecord: it tracks a workflow request, while
 * AdvisingRecord stores the completed advising-session history.
 */
declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

class TeacherAdvising
{
    /*
     * FUNCTION / DATABASE MAP
     * assignmentOptionsForCourses: JOIN teacher_assignments/teachers/teacher_grades.
     * createRequest/reassignRequest: INSERT/UPDATE teacher_advising_requests.
     * respond: UPDATE request status and teacher response fields.
     * getForStudent/getForTeacher: SELECT requests for the selected side of the workflow.
     * refreshUnavailableAssignments: remove/deactivate stale assignment references.
     *
     * Flow: audit/teacher view button -> index.php or teacher_portal POST
     * -> this model -> teacher_advising_requests -> audit refresh.
     */
    public const INTERVENTION_TYPES = [
        'Teacher Advising',
        'Subject Retake Recommendation',
        'Academic Improvement Plan',
        'Grade Consultation',
        'Performance Monitoring',
    ];

    public static function assignmentOptionsForCourses(
        int $studentId,
        string $section,
        array $courses
    ): array {
        if ($studentId <= 0 || !$courses) {
            return [];
        }

        $courseById = [];
        foreach ($courses as $course) {
            $courseId = (int)($course['course_id'] ?? 0);
            if ($courseId > 0) {
                $courseById[$courseId] = $course;
            }
        }
        if (!$courseById) {
            return [];
        }

        $courseIds = array_keys($courseById);
        $placeholders = implode(',', array_fill(0, count($courseIds), '?'));
        $assignmentRows = dbQuery(
            "SELECT ta.assignment_id, ta.teacher_id, ta.course_id, ta.year_level,
                    ta.section, ta.semester, ta.academic_year, ta.is_active AS assignment_active,
                    ta.created_at, t.employee_id, t.first_name, t.last_name,
                    t.is_active AS teacher_active
               FROM teacher_assignments ta
               JOIN teachers t ON t.teacher_id=ta.teacher_id
              WHERE ta.course_id IN ({$placeholders})
              ORDER BY ta.academic_year DESC, ta.created_at DESC, t.last_name, t.first_name",
            $courseIds
        );

        $gradeAssignmentRows = dbQuery(
            "SELECT tg.course_id, ta.assignment_id, ta.teacher_id, ta.is_active AS assignment_active,
                    tg.updated_at, tg.teacher_grade_id, t.employee_id, t.first_name, t.last_name,
                    t.is_active AS teacher_active
               FROM teacher_grades tg
               JOIN teacher_assignments ta ON ta.assignment_id=tg.assignment_id
                                            AND ta.teacher_id=tg.teacher_id AND ta.course_id=tg.course_id
               JOIN teachers t ON t.teacher_id=tg.teacher_id
              WHERE tg.student_id=? AND tg.course_id IN ({$placeholders})
              ORDER BY tg.updated_at DESC, tg.teacher_grade_id DESC",
            array_merge([$studentId], $courseIds)
        );
        $studentAssignments = [];
        foreach ($gradeAssignmentRows as $row) {
            $courseId = (int)$row['course_id'];
            if (!isset($studentAssignments[$courseId])) {
                $studentAssignments[$courseId] = $row;
            }
        }

        $assignmentsByCourse = [];
        foreach ($assignmentRows as $row) {
            $assignmentsByCourse[(int)$row['course_id']][] = $row;
        }

        $result = [];
        foreach ($courseById as $courseId => $course) {
            $courseYear = (int)($course['year_level'] ?? 0);
            $courseSemester = (int)($course['semester'] ?? 0);
            $rows = $assignmentsByCourse[$courseId] ?? [];
            $eligibleByTeacher = [];

            foreach ($rows as $row) {
                if ((int)$row['assignment_active'] !== 1 || (int)$row['teacher_active'] !== 1) {
                    continue;
                }
                $teacherId = (int)$row['teacher_id'];
                if (!isset($eligibleByTeacher[$teacherId])) {
                    $eligibleByTeacher[$teacherId] = self::assignmentOption($row);
                }
            }
            $eligible = array_values($eligibleByTeacher);

            $exactRows = array_values(array_filter(
                $rows,
                static fn(array $row): bool =>
                    (int)$row['year_level'] === $courseYear
                    && (string)$row['section'] === $section
                    && (int)$row['semester'] === $courseSemester
                    && (string)$row['academic_year'] === APP_ACADEMIC_YEAR
            ));

            $primary = $studentAssignments[$courseId] ?? null;
            if ($primary === null) {
                $activeExact = array_values(array_filter(
                    $exactRows,
                    static fn(array $row): bool =>
                        (int)$row['assignment_active'] === 1
                        && (int)$row['teacher_active'] === 1
                ));
                if (count($activeExact) === 1) {
                    $primary = $activeExact[0];
                } elseif (!$activeExact && count($exactRows) === 1) {
                    $primary = $exactRows[0];
                }
            }

            $teacherName = $primary
                ? trim((string)$primary['last_name'] . ', ' . (string)$primary['first_name'])
                : '';
            $isAvailable = $primary !== null
                && (int)$primary['assignment_active'] === 1
                && (int)$primary['teacher_active'] === 1;
            $assignmentStatus = $isAvailable
                ? 'Pending'
                : ($primary !== null ? 'Needs Reassignment' : 'Unassigned');

            $result[$courseId] = [
                'eligible_teachers' => $eligible,
                'assigned_teacher_id' => $primary !== null ? (int)$primary['teacher_id'] : 0,
                'assigned_assignment_id' => $primary !== null ? (int)$primary['assignment_id'] : 0,
                'assigned_teacher_name' => $teacherName,
                'assignment_status' => $assignmentStatus,
            ];
        }

        return $result;
    } // end of assignmentOptionsForCourses()

    private static function assignmentOption(array $row): array
    {
        return [
            'teacher_id' => (int)$row['teacher_id'],
            'assignment_id' => (int)$row['assignment_id'],
            'name' => trim((string)$row['last_name'] . ', ' . (string)$row['first_name']),
            'employee_id' => (string)$row['employee_id'],
        ];
    } // end of assignmentOption()

    public static function createRequest(array $data): int
    {
        $studentId = (int)($data['student_id'] ?? 0);
        $courseId = (int)($data['course_id'] ?? 0);
        $programHeadId = (int)($data['program_head_id'] ?? 0);
        $interventionType = (string)($data['intervention_type'] ?? '');
        $reason = trim((string)($data['reason'] ?? ''));
        $riskLevel = (string)($data['risk_level'] ?? '');
        $gwa = $data['gwa_snapshot'] ?? null;
        $gradeSnapshot = trim((string)($data['grade_snapshot'] ?? ''));
        $selectedTeacherId = (int)($data['teacher_id'] ?? 0);

        if ($studentId <= 0 || $courseId <= 0 || $programHeadId <= 0
            || !in_array($interventionType, self::INTERVENTION_TYPES, true)
            || !in_array($riskLevel, ['HIGH', 'MEDIUM', 'LOW'], true)
            || $reason === '' || mb_strlen($reason) > 2000
            || mb_strlen($gradeSnapshot) > 30
            || ($gwa !== null && ((float)$gwa < 1.0 || (float)$gwa > 5.0))) {
            throw new InvalidArgumentException('Invalid teacher advising request details.');
        }

        $student = dbQuery(
            'SELECT student_id, full_name, section FROM students WHERE student_id=? LIMIT 1',
            [$studentId]
        )[0] ?? null;
        $course = dbQuery(
            'SELECT course_id, course_code, title, year_level, semester
               FROM courses WHERE course_id=? LIMIT 1',
            [$courseId]
        )[0] ?? null;
        if (!$student || !$course) {
            throw new RuntimeException('Student or subject was not found.');
        }

        $optionsByCourse = self::assignmentOptionsForCourses($studentId, (string)$student['section'], [$course]);
        $options = $optionsByCourse[$courseId] ?? [
            'eligible_teachers' => [],
            'assigned_teacher_id' => 0,
            'assigned_assignment_id' => 0,
            'assigned_teacher_name' => '',
            'assignment_status' => 'Unassigned',
        ];

        $teacherId = (int)$options['assigned_teacher_id'];
        $assignmentId = (int)$options['assigned_assignment_id'];
        $status = (string)$options['assignment_status'];
        $assignedTeacherName = (string)$options['assigned_teacher_name'];

        if ($selectedTeacherId > 0) {
            $selectedOption = null;
            foreach ($options['eligible_teachers'] as $eligibleTeacher) {
                if ((int)$eligibleTeacher['teacher_id'] === $selectedTeacherId) {
                    $selectedOption = $eligibleTeacher;
                    break;
                }
            }
            if ($selectedOption === null) {
                throw new InvalidArgumentException('Select an active teacher assigned to this subject.');
            }
            $teacherId = (int)$selectedOption['teacher_id'];
            $assignmentId = (int)$selectedOption['assignment_id'];
            $assignedTeacherName = (string)$selectedOption['name'];
            $status = 'Pending';
        } elseif ($teacherId === 0 && $status === 'Pending') {
            $status = 'Unassigned';
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($teacherId > 0 && $status === 'Pending') {
                $activeAssignment = dbQuery(
                    'SELECT ta.assignment_id
                       FROM teacher_assignments ta
                       JOIN teachers t ON t.teacher_id=ta.teacher_id
                      WHERE ta.assignment_id=? AND ta.course_id=? AND ta.teacher_id=?
                        AND ta.is_active=1 AND t.is_active=1
                      FOR UPDATE',
                    [$assignmentId, $courseId, $teacherId]
                )[0] ?? null;
                if (!$activeAssignment) {
                    if ($selectedTeacherId > 0) {
                        throw new InvalidArgumentException('The selected teacher assignment is no longer active.');
                    }
                    $status = 'Needs Reassignment';
                }
            }
            $requestId = dbInsert(
                'INSERT INTO teacher_advising_requests
                    (student_id, course_id, teacher_id, assignment_id, intervention_type, reason,
                     grade_snapshot, gwa_snapshot, risk_snapshot, status, requested_by_program_head_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $studentId,
                    $courseId,
                    $teacherId ?: null,
                    $assignmentId ?: null,
                    $interventionType,
                    $reason,
                    $gradeSnapshot !== '' ? $gradeSnapshot : null,
                    $gwa,
                    $riskLevel,
                    $status,
                    $programHeadId,
                ]
            );
            self::recordHistory(
                $requestId,
                'program_head',
                $programHeadId,
                (string)($_SESSION['username'] ?? 'Program Head'),
                'Created',
                null,
                $status,
                null,
                null,
                $teacherId ?: null,
                $assignedTeacherName !== '' ? $assignedTeacherName : null,
                null,
                $reason,
                null,
                false
            );
            $pdo->commit();
            return $requestId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of createRequest()

    public static function reassignRequest(
        int $requestId,
        int $studentId,
        int $teacherId,
        int $programHeadId,
        string $reason
    ): void {
        $reason = trim($reason);
        if ($requestId <= 0 || $studentId <= 0 || $teacherId <= 0 || $programHeadId <= 0
            || $reason === '' || mb_strlen($reason) > 1000) {
            throw new InvalidArgumentException('A valid teacher and reassignment reason are required.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $request = dbQuery(
                'SELECT r.request_id, r.student_id, r.course_id, r.teacher_id, r.status,
                        s.section, c.year_level, c.semester, old_teacher.first_name AS old_first_name,
                        old_teacher.last_name AS old_last_name
                   FROM teacher_advising_requests r
                   JOIN students s ON s.student_id=r.student_id
                   JOIN courses c ON c.course_id=r.course_id
                   LEFT JOIN teachers old_teacher ON old_teacher.teacher_id=r.teacher_id
                   WHERE r.request_id=? AND r.student_id=? FOR UPDATE',
                [$requestId, $studentId]
            )[0] ?? null;
            if (!$request) {
                throw new RuntimeException('Advising request was not found.');
            }
            if ((string)$request['status'] === 'Completed') {
                throw new InvalidArgumentException('Completed requests cannot be reassigned.');
            }

            $course = [
                'course_id' => (int)$request['course_id'],
                'year_level' => (int)$request['year_level'],
                'semester' => (int)$request['semester'],
            ];
            $optionsByCourse = self::assignmentOptionsForCourses(
                (int)$request['student_id'],
                (string)$request['section'],
                [$course]
            );
            $eligibleTeacher = null;
            foreach ($optionsByCourse[(int)$request['course_id']]['eligible_teachers'] ?? [] as $candidate) {
                if ((int)$candidate['teacher_id'] === $teacherId) {
                    $eligibleTeacher = $candidate;
                    break;
                }
            }
            if ($eligibleTeacher === null || (int)$request['teacher_id'] === $teacherId) {
                throw new InvalidArgumentException('Choose a different active teacher assigned to this subject.');
            }
            $activeAssignment = dbQuery(
                'SELECT ta.assignment_id
                   FROM teacher_assignments ta
                   JOIN teachers t ON t.teacher_id=ta.teacher_id
                  WHERE ta.assignment_id=? AND ta.course_id=? AND ta.teacher_id=?
                    AND ta.is_active=1 AND t.is_active=1
                  FOR UPDATE',
                [(int)$eligibleTeacher['assignment_id'], (int)$request['course_id'], $teacherId]
            )[0] ?? null;
            if (!$activeAssignment) {
                throw new InvalidArgumentException('The selected teacher assignment is no longer active.');
            }

            $previousTeacherName = trim(
                (string)($request['old_last_name'] ?? '') . ', ' . (string)($request['old_first_name'] ?? '')
            );
            if ($previousTeacherName === ',') {
                $previousTeacherName = '';
            }
            dbExecute(
                'UPDATE teacher_advising_requests
                    SET teacher_id=?, assignment_id=?, status=?, reassignment_reason=?,
                        teacher_notes=NULL, recommendation=NULL, retake_recommended=0,
                        progress_note=NULL, response_at=NULL, completed_at=NULL, updated_at=NOW()
                  WHERE request_id=?',
                [$teacherId, (int)$eligibleTeacher['assignment_id'], 'Pending', $reason, $requestId]
            );
            self::recordHistory(
                $requestId,
                'program_head',
                $programHeadId,
                (string)($_SESSION['username'] ?? 'Program Head'),
                'Reassigned',
                (string)$request['status'],
                'Pending',
                $request['teacher_id'] !== null ? (int)$request['teacher_id'] : null,
                $previousTeacherName !== '' ? $previousTeacherName : null,
                $teacherId,
                (string)$eligibleTeacher['name'],
                $reason,
                null,
                null,
                false
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of reassignRequest()

    public static function respond(
        int $requestId,
        int $teacherId,
        string $newStatus,
        string $notes,
        string $recommendation,
        bool $recommendRetake
    ): void {
        $notes = trim($notes);
        $recommendation = trim($recommendation);
        if ($requestId <= 0 || $teacherId <= 0
            || !in_array($newStatus, ['Accepted', 'In Progress', 'Completed', 'Rejected'], true)
            || $notes === '' || mb_strlen($notes) > 5000
            || mb_strlen($recommendation) > 5000
            || ($recommendRetake && $recommendation === '')) {
            throw new InvalidArgumentException('Enter advising notes and valid response details.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $request = dbQuery(
                'SELECT r.request_id, r.teacher_id, r.status, t.first_name, t.last_name
                   FROM teacher_advising_requests r
                   JOIN teachers t ON t.teacher_id=r.teacher_id
                   JOIN teacher_assignments ta ON ta.assignment_id=r.assignment_id
                                                AND ta.teacher_id=r.teacher_id AND ta.is_active=1
                  WHERE r.request_id=? AND r.teacher_id=? AND t.is_active=1
                  FOR UPDATE',
                [$requestId, $teacherId]
            )[0] ?? null;
            if (!$request) {
                throw new RuntimeException('This advising request is not assigned to your active teacher account.');
            }

            $currentStatus = (string)$request['status'];
            $allowedTransitions = [
                'Pending' => ['Accepted', 'Rejected'],
                'Accepted' => ['In Progress', 'Completed'],
                'In Progress' => ['In Progress', 'Completed'],
            ];
            if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
                throw new InvalidArgumentException('This request can no longer be updated to that status.');
            }

            dbExecute(
                'UPDATE teacher_advising_requests
                    SET status=?, teacher_notes=?, recommendation=?, retake_recommended=?,
                        progress_note=?, response_at=COALESCE(response_at, NOW()),
                        completed_at=?, updated_at=NOW()
                  WHERE request_id=? AND teacher_id=?',
                [
                    $newStatus,
                    $notes,
                    $recommendation !== '' ? $recommendation : null,
                    $recommendRetake ? 1 : 0,
                    in_array($newStatus, ['In Progress', 'Completed'], true) ? $notes : null,
                    $newStatus === 'Completed' ? date('Y-m-d H:i:s') : null,
                    $requestId,
                    $teacherId,
                ]
            );
            self::recordHistory(
                $requestId,
                'teacher',
                $teacherId,
                trim((string)$request['last_name'] . ', ' . (string)$request['first_name']),
                'Teacher Response',
                $currentStatus,
                $newStatus,
                $teacherId,
                trim((string)$request['last_name'] . ', ' . (string)$request['first_name']),
                $teacherId,
                trim((string)$request['last_name'] . ', ' . (string)$request['first_name']),
                null,
                $notes,
                $recommendation !== '' ? $recommendation : null,
                $recommendRetake
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of respond()

    private static function recordHistory(
        int $requestId,
        string $actorRole,
        int $actorId,
        string $actorName,
        string $eventType,
        ?string $previousStatus,
        ?string $newStatus,
        ?int $previousTeacherId,
        ?string $previousTeacherName,
        ?int $newTeacherId,
        ?string $newTeacherName,
        ?string $reassignmentReason,
        ?string $notes,
        ?string $recommendation,
        bool $recommendRetake
    ): void {
        dbExecute(
            'INSERT INTO teacher_advising_request_history
                (request_id, actor_role, actor_id, actor_name, event_type, previous_status, new_status,
                 previous_teacher_id, previous_teacher_name, new_teacher_id, new_teacher_name,
                 reassignment_reason, notes, recommendation, recommends_retake)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $requestId, $actorRole, $actorId, $actorName, $eventType, $previousStatus, $newStatus,
                $previousTeacherId, $previousTeacherName, $newTeacherId, $newTeacherName,
                $reassignmentReason, $notes, $recommendation, $recommendRetake ? 1 : 0,
            ]
        );
    } // end of recordHistory()

    public static function getForStudent(int $studentId): array
    {
        $requests = dbQuery(
            'SELECT r.*, c.course_code, c.title AS course_title,
                    CASE
                        WHEN g.raw_grade IS NOT NULL THEN CAST(g.raw_grade AS CHAR)
                        WHEN g.grade_text IS NOT NULL THEN g.grade_text
                        ELSE \'Not recorded\'
                    END AS current_grade,
                    t.teacher_id AS assigned_teacher_id,
                    CONCAT(t.last_name, \', \', t.first_name) AS assigned_teacher_name,
                    CASE
                        WHEN r.status NOT IN (\'Completed\', \'Rejected\')
                         AND r.status<>\'Unassigned\'
                         AND (r.teacher_id IS NULL OR t.teacher_id IS NULL OR t.is_active<>1
                              OR ta.assignment_id IS NULL OR ta.is_active<>1)
                        THEN \'Needs Reassignment\'
                        ELSE r.status
                    END AS display_status
               FROM teacher_advising_requests r
               JOIN courses c ON c.course_id=r.course_id
               LEFT JOIN grades g ON g.student_id=r.student_id AND g.course_id=r.course_id
               LEFT JOIN teachers t ON t.teacher_id=r.teacher_id
               LEFT JOIN teacher_assignments ta ON ta.assignment_id=r.assignment_id
              WHERE r.student_id=?
              ORDER BY r.requested_at DESC, r.request_id DESC',
            [$studentId]
        );
        if (!$requests) {
            return [];
        }

        $historyByRequest = self::getHistoryForRequests(array_column($requests, 'request_id'));
        foreach ($requests as &$request) {
            $request['history'] = $historyByRequest[(int)$request['request_id']] ?? [];
        }
        unset($request);
        return $requests;
    } // end of getForStudent()

    public static function refreshUnavailableAssignments(int $studentId): void
    {
        if ($studentId <= 0) {
            return;
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $unavailable = dbQuery(
                'SELECT r.request_id, r.status, r.teacher_id, r.assignment_id,
                        t.first_name, t.last_name, t.is_active AS teacher_active,
                        ta.is_active AS assignment_active
                   FROM teacher_advising_requests r
                   LEFT JOIN teachers t ON t.teacher_id=r.teacher_id
                   LEFT JOIN teacher_assignments ta ON ta.assignment_id=r.assignment_id
                  WHERE r.student_id=?
                    AND r.status NOT IN (\'Completed\', \'Rejected\', \'Unassigned\', \'Needs Reassignment\')
                    AND (r.teacher_id IS NULL OR t.teacher_id IS NULL OR t.is_active<>1
                         OR ta.assignment_id IS NULL OR ta.is_active<>1)
                  FOR UPDATE',
                [$studentId]
            );
            foreach ($unavailable as $request) {
                $teacherName = trim((string)($request['last_name'] ?? '') . ', ' . (string)($request['first_name'] ?? ''));
                $reason = (int)($request['teacher_active'] ?? 0) !== 1
                    ? 'Assigned teacher account is inactive or unavailable.'
                    : 'Assigned subject-teacher assignment is inactive or unavailable.';
                dbExecute(
                    'UPDATE teacher_advising_requests SET status=?, updated_at=NOW() WHERE request_id=?',
                    ['Needs Reassignment', (int)$request['request_id']]
                );
                self::recordHistory(
                    (int)$request['request_id'],
                    'system',
                    0,
                    'System',
                    'Assignment Unavailable',
                    (string)$request['status'],
                    'Needs Reassignment',
                    $request['teacher_id'] !== null ? (int)$request['teacher_id'] : null,
                    $teacherName !== ',' ? $teacherName : null,
                    $request['teacher_id'] !== null ? (int)$request['teacher_id'] : null,
                    $teacherName !== ',' ? $teacherName : null,
                    $reason,
                    null,
                    null,
                    false
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } // end of refreshUnavailableAssignments()

    public static function getForTeacher(int $teacherId): array
    {
        $requests = dbQuery(
            'SELECT r.*, s.student_no, s.full_name, s.year_level, c.course_code, c.title AS course_title,
                    CASE
                        WHEN g.raw_grade IS NOT NULL THEN CAST(g.raw_grade AS CHAR)
                        WHEN g.grade_text IS NOT NULL THEN g.grade_text
                        ELSE \'Not recorded\'
                    END AS current_grade,
                    CONCAT(t.last_name, \', \', t.first_name) AS assigned_teacher_name
               FROM teacher_advising_requests r
               JOIN students s ON s.student_id=r.student_id
               JOIN courses c ON c.course_id=r.course_id
               LEFT JOIN grades g ON g.student_id=r.student_id AND g.course_id=r.course_id
               JOIN teachers t ON t.teacher_id=r.teacher_id
               JOIN teacher_assignments ta ON ta.assignment_id=r.assignment_id
                                            AND ta.teacher_id=r.teacher_id AND ta.is_active=1
              WHERE r.teacher_id=? AND t.is_active=1
                AND r.status NOT IN (\'Unassigned\', \'Needs Reassignment\')
              ORDER BY FIELD(r.status, \'Pending\', \'Accepted\', \'In Progress\', \'Needs Reassignment\'),
                       r.requested_at DESC',
            [$teacherId]
        );
        if (!$requests) {
            return [];
        }

        $historyByRequest = self::getHistoryForRequests(array_column($requests, 'request_id'));
        foreach ($requests as &$request) {
            $request['history'] = $historyByRequest[(int)$request['request_id']] ?? [];
        }
        unset($request);
        return $requests;
    } // end of getForTeacher()

    private static function getHistoryForRequests(array $requestIds): array
    {
        $requestIds = array_values(array_filter(array_map('intval', $requestIds), static fn(int $id): bool => $id > 0));
        if (!$requestIds) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        $rows = dbQuery(
            "SELECT history_id, request_id, actor_role, actor_name, event_type,
                    previous_status, new_status, previous_teacher_name, new_teacher_name,
                    reassignment_reason, notes, recommendation, recommends_retake, created_at
               FROM teacher_advising_request_history
              WHERE request_id IN ({$placeholders})
              ORDER BY created_at, history_id",
            $requestIds
        );
        $history = [];
        foreach ($rows as $row) {
            $history[(int)$row['request_id']][] = $row;
        }
        return $history;
    } // end of getHistoryForRequests()
}
