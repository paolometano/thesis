<?php
/*
 * SYSTEM FLOW: Teacher portal entry point
 * 1. Bootstrap the app and verify that the signed-in account is a teacher.
 * 2. Dispatch attendance, activity, grading-period, and advising POST actions.
 * 3. Load the teacher's active assignments and selected student roster.
 * 4. Save drafts or approved submissions through TeacherAssessment.
 * 5. Render the portal UI using the data loaded below.
 *
 * BUTTON / DATABASE MAP:
 * - Create/update/delete activity -> teacher_quizzes -> activity roster refresh.
 * - Create meeting/save attendance -> teacher_attendance_sessions + teacher_attendance
 *   -> saved status and class roster refresh.
 * - Save/submit activity or grading-period scores -> teacher_scores and teacher_grades
 *   -> submitted rows may update the centralized grades/audit after approval.
 * - Respond to advising request -> teacher_advising_requests
 *   -> status/notes/recommendation update for the adviser.
 */
declare(strict_types=1);

define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/security.php';
require_once APP_ROOT . '/models/Course.php';
require_once APP_ROOT . '/models/Grade.php';
require_once APP_ROOT . '/models/RulesEngine.php';
require_once APP_ROOT . '/models/TeacherAssessment.php';
require_once APP_ROOT . '/models/TeacherAdvising.php';

initSession();
sendSecurityHeaders();
setGlobalErrorHandlers();
requireAuth();
requireTeacher();

$teacherId = (int)$_SESSION['teacher_db_id'];
$message = null;
$error = null;
$focusActivityId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
    $action = cleanStr((string)($_POST['action'] ?? ''), 40);

    if ($action === 'logout') {
        logoutUser();
        redirectTo('teacher_login.php');
        exit;
    }

    $assignmentId = cleanInt($_POST['assignment_id'] ?? 0);
    $period = cleanStr((string)($_POST['grading_period'] ?? ''), 20);

    try {
        if ($action === 'create_activity') {
            $focusActivityId = TeacherAssessment::createActivity(
                $assignmentId,
                $teacherId,
                $period,
                cleanStr((string)($_POST['quiz_title'] ?? ''), 120),
                $_POST['max_points'] ?? null,
                cleanStr((string)($_POST['activity_date'] ?? ''), 10),
                cleanStr((string)($_POST['activity_type'] ?? 'QUIZ'), 30)
            );
            $message = 'Activity scheduled.';
        } elseif ($action === 'respond_advising_request') {
            $recommendRetake = isset($_POST['recommend_retake']) && $_POST['recommend_retake'] === '1';
            $teacherNotesInput = $_POST['teacher_notes'] ?? '';
            $recommendationInput = $_POST['recommendation'] ?? '';
            TeacherAdvising::respond(
                cleanInt($_POST['request_id'] ?? 0),
                $teacherId,
                cleanStr((string)($_POST['request_status'] ?? ''), 30),
                is_string($teacherNotesInput) ? cleanStr($teacherNotesInput, 5001) : '',
                is_string($recommendationInput) ? cleanStr($recommendationInput, 5001) : '',
                $recommendRetake
            );
            $message = 'Advising request updated.';
        } elseif ($action === 'create_meeting') {
            $focusActivityId = cleanInt($_POST['activity_id'] ?? 0);
            TeacherAssessment::createAttendanceSession(
                $assignmentId,
                $teacherId,
                $period,
                cleanStr((string)($_POST['activity_date'] ?? ''), 10),
                cleanStr((string)($_POST['meeting_label'] ?? ''), 80)
            );
            $message = 'Attendance meeting added.';
        } elseif ($action === 'save_meeting_attendance') {
            $focusActivityId = cleanInt($_POST['activity_id'] ?? 0);
            $assignment = TeacherAssessment::assignment($assignmentId, $teacherId);
            if (!$assignment) {
                throw new RuntimeException('This assignment is not available to you.');
            }
            $sessionId = cleanInt($_POST['attendance_session_id'] ?? 0);
            $statuses = [];
            foreach (TeacherAssessment::roster($assignment) as $student) {
                $studentId = (int)$student['student_id'];
                $key = 'attendance_' . $sessionId . '_' . $studentId;
                $statuses[$studentId] = isset($_POST[$key])
                    ? cleanStr((string)$_POST[$key], 1)
                    : '';
            }
            TeacherAssessment::saveAttendance(
                $sessionId,
                $assignmentId,
                $teacherId,
                $period,
                $statuses
            );
            $message = 'Attendance saved as a draft.';
        } elseif ($action === 'update_activity') {
            $focusActivityId = cleanInt($_POST['activity_id'] ?? 0);
            TeacherAssessment::updateActivity(
                $focusActivityId,
                $assignmentId,
                $teacherId,
                $period,
                cleanStr((string)($_POST['quiz_title'] ?? ''), 120),
                $_POST['max_points'] ?? null,
                cleanStr((string)($_POST['activity_date'] ?? ''), 10),
                cleanStr((string)($_POST['activity_type'] ?? ''), 30)
            );
            $message = 'Activity updated.';
        } elseif ($action === 'delete_activity') {
            $focusActivityId = cleanInt($_POST['activity_id'] ?? 0);
            TeacherAssessment::deleteActivity($focusActivityId, $assignmentId, $teacherId, $period);
            $message = 'Activity deleted.';
        } elseif (in_array($action, ['save_period', 'submit_period'], true)) {
            $scores = $_POST['scores'] ?? [];
            $attendanceMarks = $_POST['attendance'] ?? [];
            if (array_key_exists('scores_json', $_POST)) {
                if (!is_string($_POST['scores_json'])) {
                    throw new InvalidArgumentException('The grade sheet contains invalid score or attendance data.');
                }
                try {
                    $scores = json_decode($_POST['scores_json'], true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new InvalidArgumentException('The grade sheet contains invalid score or attendance data.');
                }
            }
            if (array_key_exists('attendance_json', $_POST)) {
                if (!is_string($_POST['attendance_json'])) {
                    throw new InvalidArgumentException('The grade sheet contains invalid score or attendance data.');
                }
                try {
                    $attendanceMarks = json_decode($_POST['attendance_json'], true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new InvalidArgumentException('The grade sheet contains invalid score or attendance data.');
                }
            }
            if (!is_array($scores) || !is_array($attendanceMarks)) {
                throw new InvalidArgumentException('The grade sheet contains invalid score or attendance data.');
            }
            TeacherAssessment::savePeriodScoreSheet(
                $assignmentId,
                $teacherId,
                $period,
                $action === 'submit_period' ? 'submit' : 'draft',
                $scores,
                $attendanceMarks
            );
            $message = $action === 'submit_period'
                ? 'Grading period submitted, automatically approved, and added to the academic audit.'
                : 'All grading-period scores and attendance saved as drafts.';
        } elseif (in_array($action, ['save_activity', 'submit_activity'], true)) {
            $assignment = TeacherAssessment::assignment($assignmentId, $teacherId);
            if (!$assignment) {
                throw new RuntimeException('This assignment is not available to you.');
            }
            $activityId = cleanInt($_POST['activity_id'] ?? 0);
            $activityDate = cleanStr((string)($_POST['activity_date'] ?? ''), 10);
            $students = TeacherAssessment::roster($assignment);
            $data = TeacherAssessment::assessmentData(
                $assignmentId,
                $period,
                $students,
                $activityDate,
                $activityId
            );
            if (!$data['quizzes']) {
                throw new RuntimeException('No activity is selected.');
            }
            db()->beginTransaction();
            foreach ($students as $student) {
                $studentId = (int)$student['student_id'];
                $attendanceMarks = [];
                foreach ($data['sessions'] as $session) {
                    $sessionId = (int)$session['attendance_session_id'];
                    $key = 'attendance_' . $sessionId . '_' . $studentId;
                    $attendanceMarks[$sessionId] = isset($_POST[$key])
                        ? cleanStr((string)$_POST[$key], 1)
                        : '';
                }
                $activityScoreInput = $_POST['quiz_' . $activityId . '_' . $studentId] ?? null;
                TeacherAssessment::saveScoreSheet(
                    $assignmentId,
                    $teacherId,
                    $studentId,
                    $period,
                    $action === 'submit_activity' ? 'submit' : 'draft',
                    $attendanceMarks,
                    $activityScoreInput,
                    $activityId,
                    $activityDate
                );
            }
            db()->commit();
            $message = $action === 'submit_activity'
                ? 'Activity attendance and scores submitted, automatically approved, and added to the academic audit.'
                : 'Activity attendance and scores saved as drafts.';
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        appLog('error', 'Teacher portal assessment action failed', [
            'teacher_id' => $teacherId,
            'assignment_id' => $assignmentId,
            'action' => $action,
            'error' => $e->getMessage(),
        ]);
        $error = $e instanceof InvalidArgumentException || $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Could not complete the requested action.';
    }
}

$assignments = dbQuery(
    'SELECT a.assignment_id, a.course_id, a.year_level, a.section, a.semester,
            a.academic_year, c.course_code, c.title, c.units
       FROM teacher_assignments a
       JOIN courses c ON c.course_id=a.course_id
      WHERE a.teacher_id=? AND a.is_active=1
      ORDER BY a.academic_year DESC, a.semester, c.course_code, a.section',
    [$teacherId]
);
$teacherAdvisingRequests = TeacherAdvising::getForTeacher($teacherId);
$assignedStudentCount = (int)(dbQuery(
    'SELECT COUNT(DISTINCT s.student_id) AS total
       FROM teacher_assignments a
       JOIN students s
         ON s.year_level=a.year_level
        AND s.section=a.section
        AND s.is_active=1
      WHERE a.teacher_id=? AND a.is_active=1',
    [$teacherId]
)[0]['total'] ?? 0);
$assignmentCourseIds = array_unique(array_map(
    static fn(array $assignment): int => (int)$assignment['course_id'],
    $assignments
));
$pendingAdvisingRequestCount = count(array_filter(
    $teacherAdvisingRequests,
    static fn(array $request): bool => $request['status'] === 'Pending'
));
$submittedGradeSheetCount = (int)(dbQuery(
    "SELECT COUNT(*) AS total
       FROM (
            SELECT a.assignment_id, gp.grading_period
              FROM teacher_assignments a
              CROSS JOIN (
                    SELECT 'Prelim' AS grading_period
                    UNION ALL SELECT 'Midterm'
                    UNION ALL SELECT 'Finals'
              ) gp
              JOIN students s
                ON s.year_level=a.year_level
               AND s.section=a.section
               AND s.is_active=1
              LEFT JOIN teacher_grades tg
                ON tg.assignment_id=a.assignment_id
               AND tg.teacher_id=a.teacher_id
               AND tg.student_id=s.student_id
               AND tg.grading_period=gp.grading_period
             WHERE a.teacher_id=? AND a.is_active=1
             GROUP BY a.assignment_id, gp.grading_period
            HAVING COUNT(DISTINCT s.student_id)>0
               AND COUNT(DISTINCT CASE
                    WHEN tg.status IN ('SUBMITTED', 'APPROVED') THEN s.student_id
               END)=COUNT(DISTINCT s.student_id)
       ) completed_sheets",
    [$teacherId]
)[0]['total'] ?? 0);
$teacherRetakeActions = array_values(array_filter(
    $teacherAdvisingRequests,
    static fn(array $request): bool =>
        $request['intervention_type'] === 'Subject Retake Recommendation'
        && !in_array($request['status'], ['Completed', 'Rejected'], true)
));
$currentAcademicContext = [];
foreach ($teacherAdvisingRequests as $request) {
    $studentId = (int)$request['student_id'];
    if (isset($currentAcademicContext[$studentId])) {
        continue;
    }
    $studentAudit = RulesEngine::auditStudent($studentId);
    $studentFailedCount = count(array_filter(
        $studentAudit,
        static fn(array $course): bool => $course['status'] === STATUS_FAILED
    ));
    $studentSummary = Grade::getSummary($studentId, true);
    $currentAcademicContext[$studentId] = [
        'risk' => RulesEngine::classifyRisk(
            $studentSummary['gwa'],
            $studentFailedCount,
            (int)$request['year_level']
        ),
        'gwa' => $studentSummary['gwa'],
    ];
}
foreach ($teacherAdvisingRequests as &$request) {
    $request['current_risk_level'] = $currentAcademicContext[(int)$request['student_id']]['risk'];
    $request['current_gwa'] = $currentAcademicContext[(int)$request['student_id']]['gwa'];
}
unset($request);

$selectedAssignmentId = cleanInt($_POST['assignment_id'] ?? ($_GET['assignment_id'] ?? 0));
$assignmentWasSelected = isset($_POST['assignment_id']) || isset($_GET['assignment_id']);
$assignment = null;
foreach ($assignments as $candidate) {
    if ((int)$candidate['assignment_id'] === $selectedAssignmentId) {
        $assignment = $candidate;
        break;
    }
}
if (!$assignment && !$assignmentWasSelected && $assignments) {
    $assignment = $assignments[0];
    $selectedAssignmentId = (int)$assignment['assignment_id'];
}

$period = cleanStr((string)($_POST['grading_period'] ?? ($_GET['grading_period'] ?? 'Midterm')), 20);
if (!TeacherAssessment::isValidPeriod($period)) {
    $period = 'Midterm';
}

$zone = new DateTimeZone('Asia/Manila');
$todayManila = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
$activityDate = cleanStr((string)($_POST['activity_date'] ?? ($_GET['activity_date'] ?? $todayManila)), 10);
$activityDateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $activityDate, $zone);
if (!$activityDateValue || $activityDateValue->format('Y-m-d') !== $activityDate) {
    $activityDate = $todayManila;
}
$activityId = $focusActivityId > 0
    ? $focusActivityId
    : cleanInt($_POST['activity_id'] ?? ($_GET['activity_id'] ?? 0));
$students = [];
$rosterError = null;
if ($assignment) {
    try {
        $students = TeacherAssessment::roster($assignment);
    } catch (Throwable $e) {
        appLog('error', 'Teacher roster load failed', [
            'teacher_id' => $teacherId,
            'assignment_id' => $selectedAssignmentId,
            'error' => $e->getMessage(),
        ]);
        $rosterError = 'Could not load the student roster. Please refresh or contact the administrator.';
    }
}
$activitiesForDate = $assignment
    ? TeacherAssessment::activitiesOnDate($selectedAssignmentId, $period, $activityDate)
    : [];
if ($activityId > 0) {
    $activityFound = false;
    foreach ($activitiesForDate as $scheduledActivity) {
        if ((int)$scheduledActivity['quiz_id'] === $activityId) {
            $activityFound = true;
            break;
        }
    }
    if (!$activityFound) {
        $activityId = 0;
    }
}
if ($activityId === 0 && count($activitiesForDate) === 1) {
    $activityId = (int)$activitiesForDate[0]['quiz_id'];
}
$periodAssessment = $assignment
    ? TeacherAssessment::periodAssessmentData($selectedAssignmentId, $period, $students)
    : ['sessions' => [], 'attendance' => [], 'quizzes' => [], 'quiz_scores' => [], 'totals' => []];

$activityHistory = $assignment ? dbQuery(
    'SELECT quiz_id, quiz_title, max_points, scheduled_date, activity_type
       FROM teacher_quizzes
      WHERE assignment_id=? AND grading_period=?
      ORDER BY scheduled_date DESC, quiz_id DESC',
    [$selectedAssignmentId, $period]
) : [];

$savedByStudent = [];
$periodSummaries = [];
if ($assignment) {
    $rows = dbQuery(
        'SELECT student_id, activity_score, exam_score, calculated_score, raw_grade, gpe,
                is_complete, status, correction_request, submitted_at, updated_at
           FROM teacher_grades
          WHERE assignment_id=? AND grading_period=?',
        [$selectedAssignmentId, $period]
    );
    foreach ($rows as $row) {
        $savedByStudent[(int)$row['student_id']] = $row;
    }
    foreach ($students as $student) {
        $studentId = (int)$student['student_id'];
        $periodSummaries[$studentId] = TeacherAssessment::periodGradeSummary(
            $selectedAssignmentId,
            $period,
            $studentId
        );
    }
}
$hasCorrectionRequest = false;
foreach ($savedByStudent as $savedGrade) {
    if ($savedGrade['status'] === 'CORRECTION_REQUESTED') {
        $hasCorrectionRequest = true;
    }
}
$hasEditableGrade = false;
foreach ($students as $student) {
    $savedStatus = $savedByStudent[(int)$student['student_id']]['status'] ?? null;
    if (!in_array($savedStatus, ['SUBMITTED', 'APPROVED'], true)) {
        $hasEditableGrade = true;
        break;
    }
}
$gradeSheetLocked = !$hasEditableGrade && !$hasCorrectionRequest;
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Teacher Portal - BSCS Adviser</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap" rel="stylesheet">
  <link href="assets/css/teacher-portal.css" rel="stylesheet">
</head>
<body class="teacher-shell">
<header class="teacher-topbar">
  <nav class="container-fluid d-flex align-items-center justify-content-between py-2">
    <a class="teacher-brand" href="teacher_portal.php"><span class="teacher-brand-mark"><i class="bi bi-mortarboard-fill"></i></span><span>BSCS Adviser<small>Teacher Portal</small></span></a>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>"><input type="hidden" name="action" value="logout"><button class="btn btn-sm btn-outline-light" type="submit">Sign out</button></form>
  </nav>
</header>
<main class="teacher-page" id="teacher-main">
  <div class="teacher-page-heading"><div><h1>Teacher dashboard</h1><p>Manage your assigned classes, advising requests, and grade submissions from one place.</p></div></div>
  <section class="teacher-overview" aria-label="Teaching overview">
    <article class="teacher-stat-card">
      <span class="teacher-stat-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
      <div class="teacher-stat-label">Assigned students</div>
      <div class="teacher-stat-value"><?= number_format($assignedStudentCount) ?></div>
      <div class="teacher-stat-note">Across your active sections</div>
    </article>
    <article class="teacher-stat-card">
      <span class="teacher-stat-icon"><i class="bi bi-journal-bookmark-fill" aria-hidden="true"></i></span>
      <div class="teacher-stat-label">Active subjects</div>
      <div class="teacher-stat-value"><?= number_format(count($assignmentCourseIds)) ?></div>
      <div class="teacher-stat-note">Available subject assignments</div>
    </article>
    <article class="teacher-stat-card">
      <span class="teacher-stat-icon teacher-stat-icon-warning"><i class="bi bi-chat-square-text-fill" aria-hidden="true"></i></span>
      <div class="teacher-stat-label">Pending advising requests</div>
      <div class="teacher-stat-value"><?= number_format($pendingAdvisingRequestCount) ?></div>
      <div class="teacher-stat-note">Waiting for your response</div>
    </article>
    <article class="teacher-stat-card">
      <span class="teacher-stat-icon teacher-stat-icon-success"><i class="bi bi-file-earmark-check-fill" aria-hidden="true"></i></span>
      <div class="teacher-stat-label">Submitted grade sheets</div>
      <div class="teacher-stat-value"><?= number_format($submittedGradeSheetCount) ?></div>
      <div class="teacher-stat-note">Complete sheets across all periods</div>
    </article>
  </section>
  <?php if ($message): ?><div class="alert alert-success"><?= sanitize($message) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= sanitize($error) ?></div><?php endif; ?>
  <?php if (!$assignment && $assignmentWasSelected): ?><div class="alert alert-danger">That assignment is not available to your teacher account.</div><?php elseif (!$assignments): ?><div class="alert alert-info">No active subject and section assignments are available.</div><?php endif; ?>

  <section class="teacher-panel mb-4" aria-labelledby="teacherAdvisingRequestsHeading">
    <div class="teacher-grade-meta">
      <div>
        <h2 id="teacherAdvisingRequestsHeading">Advising Requests</h2>
        <p>Requests assigned to your active subject-teacher assignments.</p>
      </div>
      <div class="teacher-request-tools">
        <label class="visually-hidden" for="advisingStatusFilter">Filter advising requests by status</label>
        <select class="form-select form-select-sm teacher-request-filter" id="advisingStatusFilter">
          <option value="all">All statuses (<?= count($teacherAdvisingRequests) ?>)</option>
          <?php foreach (['Pending', 'Accepted', 'In Progress', 'Completed', 'Rejected'] as $filterStatus):
            $matchingRequestCount = count(array_filter(
                $teacherAdvisingRequests,
                static fn(array $request): bool => $request['status'] === $filterStatus
            ));
          ?>
          <option value="<?= sanitize(strtolower($filterStatus)) ?>"><?= sanitize($filterStatus) ?> (<?= $matchingRequestCount ?>)</option>
          <?php endforeach; ?>
        </select>
        <span class="teacher-term-chip"><?= count($teacherAdvisingRequests) ?> request<?= count($teacherAdvisingRequests) !== 1 ? 's' : '' ?></span>
      </div>
    </div>
    <?php if ($teacherRetakeActions): ?>
    <div class="alert alert-warning mx-3 mt-3 mb-0" role="alert">
      <strong><i class="bi bi-exclamation-circle-fill me-1" aria-hidden="true"></i>Action required:</strong>
      A Subject Retake Recommendation was sent to you. Review the student and subject, then respond or update the intervention.
      <ul class="mb-0 mt-2">
        <?php foreach ($teacherRetakeActions as $retakeRequest): ?>
        <li>
          <a href="#advising-request-<?= (int)$retakeRequest['request_id'] ?>">
            <?= sanitize($retakeRequest['full_name']) ?> · <?= sanitize($retakeRequest['course_code']) ?>
            (<?= sanitize($retakeRequest['status']) ?>)
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
    <?php if ($teacherAdvisingRequests): ?>
    <div class="p-3 d-flex flex-column gap-3">
      <?php foreach ($teacherAdvisingRequests as $request):
        $requestStatus = (string)$request['status'];
        $statusChoices = match ($requestStatus) {
          'Pending' => ['Accepted', 'Rejected'],
          'Accepted' => ['In Progress', 'Completed'],
          'In Progress' => ['In Progress', 'Completed'],
          default => [],
        };
        $statusClass = match ($requestStatus) {
          'Pending', 'Accepted' => 'text-bg-primary',
          'In Progress' => 'text-bg-warning',
          'Completed' => 'text-bg-success',
          'Rejected' => 'text-bg-secondary',
          default => 'text-bg-secondary',
        };
      ?>
      <article class="teacher-request-card p-3 <?= $requestStatus === 'Pending' ? 'is-pending' : '' ?> <?= $request['intervention_type'] === 'Subject Retake Recommendation' && !in_array($requestStatus, ['Completed', 'Rejected'], true) ? 'is-priority' : '' ?>" id="advising-request-<?= (int)$request['request_id'] ?>" data-request-status="<?= sanitize(strtolower($requestStatus)) ?>">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
          <div>
            <h3 class="teacher-request-student"><?= sanitize($request['full_name']) ?></h3>
            <div class="teacher-request-student-id"><?= sanitize($request['student_no']) ?></div>
            <div class="teacher-request-course"><?= sanitize($request['course_code'] . ' — ' . $request['course_title']) ?></div>
          </div>
          <div class="teacher-request-badges">
            <span class="badge <?= $statusClass ?>"><?= sanitize($requestStatus) ?></span>
            <?php if ($request['intervention_type'] === 'Subject Retake Recommendation'
                && !in_array($requestStatus, ['Completed', 'Rejected'], true)): ?>
            <span class="badge text-bg-warning">Action required</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="teacher-request-facts">
          <div><span>Current grade</span><strong><?= sanitize((string)($request['current_grade'] ?? 'Not recorded')) ?></strong></div>
          <div><span>Grade at referral</span><strong><?= sanitize((string)($request['grade_snapshot'] ?? '—')) ?></strong></div>
          <div><span>Current GWA</span><strong><?= $request['current_gwa'] !== null ? number_format((float)$request['current_gwa'], 1) : '—' ?></strong></div>
          <div><span>Academic risk</span><strong class="teacher-risk-value"><?= sanitize((string)$request['current_risk_level']) ?></strong></div>
          <div><span>Risk at referral</span><strong><?= sanitize((string)$request['risk_snapshot']) ?></strong></div>
          <div><span>Referred</span><strong><?= sanitize((string)$request['requested_at']) ?></strong></div>
        </div>
        <div class="teacher-request-intervention">
          <div class="teacher-request-section-label">Intervention · <?= sanitize($request['intervention_type']) ?></div>
          <p><strong>Reason / instructions</strong><br><?= nl2br(sanitize((string)$request['reason'])) ?></p>
        </div>
        <?php if (!empty($request['teacher_notes'])): ?>
        <div class="teacher-request-response"><strong>Latest advising notes / progress</strong><br><?= nl2br(sanitize((string)$request['teacher_notes'])) ?></div>
        <?php endif; ?>
        <?php if (!empty($request['recommendation'])): ?>
        <div class="teacher-request-response"><strong><?= (int)$request['retake_recommended'] === 1 ? 'Subject retake recommended' : 'Recommendation' ?></strong><br><?= nl2br(sanitize((string)$request['recommendation'])) ?></div>
        <?php endif; ?>
        <?php if (!empty($request['completed_at'])): ?>
        <div class="small text-success">Completed <?= sanitize((string)$request['completed_at']) ?></div>
        <?php endif; ?>

        <?php if ($statusChoices): ?>
        <details class="teacher-response-collapse">
          <summary><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Respond to request</summary>
        <form method="post" class="row g-2 mt-2">
          <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
          <input type="hidden" name="action" value="respond_advising_request">
          <input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>">
          <div class="col-md-3">
            <label class="form-label small" for="requestStatus-<?= (int)$request['request_id'] ?>">Update status</label>
            <select class="form-select form-select-sm" id="requestStatus-<?= (int)$request['request_id'] ?>" name="request_status" required>
              <?php foreach ($statusChoices as $choice): ?>
              <option value="<?= sanitize($choice) ?>"><?= sanitize($choice) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-9">
            <label class="form-label small" for="teacherNotes-<?= (int)$request['request_id'] ?>">Advising notes / intervention progress</label>
            <textarea class="form-control form-control-sm" id="teacherNotes-<?= (int)$request['request_id'] ?>" name="teacher_notes" maxlength="5000" rows="2" required></textarea>
          </div>
          <div class="col-md-9">
            <label class="form-label small" for="teacherRecommendation-<?= (int)$request['request_id'] ?>">Recommendation</label>
            <textarea class="form-control form-control-sm" id="teacherRecommendation-<?= (int)$request['request_id'] ?>" name="recommendation" maxlength="5000" rows="2"></textarea>
          </div>
          <div class="col-md-3 d-flex flex-column justify-content-end gap-2">
            <label class="form-check">
              <input class="form-check-input" type="checkbox" name="recommend_retake" value="1">
              <span class="form-check-label small">Recommend subject retake</span>
            </label>
            <button class="btn btn-sm btn-primary" type="submit">Save response</button>
          </div>
        </form>
        </details>
        <?php endif; ?>

        <?php if (!empty($request['history'])): ?>
        <details class="mt-2">
          <summary class="small text-muted">Response and assignment history (<?= count($request['history']) ?>)</summary>
          <ol class="small text-muted mt-2 mb-0">
            <?php foreach ($request['history'] as $history): ?>
            <li>
              <?= sanitize((string)$history['created_at']) ?> · <?= sanitize((string)$history['actor_name']) ?>
              · <?= sanitize((string)$history['event_type']) ?>
              <?php if (!empty($history['previous_status']) || !empty($history['new_status'])): ?>
              · <?= sanitize((string)($history['previous_status'] ?? 'New')) ?> → <?= sanitize((string)($history['new_status'] ?? '—')) ?>
              <?php endif; ?>
              <?php if (!empty($history['reassignment_reason'])): ?>
              · Reassignment reason: <?= sanitize((string)$history['reassignment_reason']) ?>
              <?php endif; ?>
              <?php if (!empty($history['notes'])): ?><div><?= nl2br(sanitize((string)$history['notes'])) ?></div><?php endif; ?>
              <?php if (!empty($history['recommendation'])): ?>
              <div>Recommendation<?= (int)$history['recommends_retake'] === 1 ? ' (retake)' : '' ?>: <?= nl2br(sanitize((string)$history['recommendation'])) ?></div>
              <?php endif; ?>
            </li>
            <?php endforeach; ?>
          </ol>
        </details>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="teacher-empty">No advising requests are currently assigned to you.</div>
    <?php endif; ?>
  </section>

  <form method="get" class="teacher-panel teacher-filter-panel">
    <div class="teacher-panel-body row g-3 align-items-end">
      <div class="col-lg-8"><label class="teacher-form-label" for="assignment_id">Assigned subject and section</label><select class="form-select teacher-control" id="assignment_id" name="assignment_id" onchange="this.form.submit()">
        <?php foreach ($assignments as $item): ?><option value="<?= (int)$item['assignment_id'] ?>" <?= (int)$item['assignment_id'] === $selectedAssignmentId ? 'selected' : '' ?>><?= sanitize($item['course_code'] . ' - ' . $item['title'] . ' | Year ' . $item['year_level'] . ' - ' . $item['section']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="col-lg-4"><label class="teacher-form-label" for="grading_period">Grading period</label><select class="form-select teacher-control" id="grading_period" name="grading_period" onchange="this.form.submit()"><?php foreach (['Prelim','Midterm','Finals'] as $option): ?><option <?= $period === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></div>
    </div>
  </form>

  <?php if ($assignment): ?>
  <section class="teacher-panel">
    <div class="teacher-grade-meta">
      <div>
        <h2><?= sanitize($assignment['course_code'] . ' · ' . $assignment['title']) ?></h2>
        <p>Year <?= (int)$assignment['year_level'] ?> · Section <?= sanitize($assignment['section']) ?> · <?= sanitize($period) ?></p>
      </div>
      <span class="teacher-term-chip"><?= $rosterError ? 'Roster unavailable' : count($students) . ' students' ?></span>
    </div>

    <div class="d-flex flex-wrap gap-2 p-3 border-bottom align-items-end">
      <form method="post" class="d-flex gap-2 align-items-end flex-wrap">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
        <input type="hidden" name="action" value="create_activity">
        <input type="hidden" name="assignment_id" value="<?= $selectedAssignmentId ?>">
        <input type="hidden" name="grading_period" value="<?= sanitize($period) ?>">
        <div><label class="teacher-form-label">Date</label><input class="form-control form-control-sm" type="date" name="activity_date" value="<?= sanitize($activityDate) ?>" required></div>
        <select class="form-select form-select-sm" name="activity_type" aria-label="Assessment type"><option value="ACTIVITY">Performance Task</option><option value="QUIZ">Quiz</option><option value="EXAMINATION">Examination</option></select>
        <input class="form-control form-control-sm" name="quiz_title" maxlength="120" placeholder="Assessment title" required>
        <input class="form-control form-control-sm" type="number" name="max_points" min="0.01" max="999999.99" step="0.01" placeholder="Max points" required>
        <button class="btn btn-sm btn-primary teacher-action-button" type="submit"><i class="bi bi-plus-lg me-1"></i>Add Assessment</button>
      </form>
      <?php if ($activityDate === $todayManila): ?>
        <form method="post" class="d-flex gap-2 align-items-end flex-wrap">
          <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
          <input type="hidden" name="action" value="create_meeting">
          <input type="hidden" name="assignment_id" value="<?= $selectedAssignmentId ?>">
          <input type="hidden" name="grading_period" value="<?= sanitize($period) ?>">
          <input type="hidden" name="activity_id" value="<?= $activityId ?>">
          <input type="hidden" name="activity_date" value="<?= sanitize($activityDate) ?>">
          <div><label class="teacher-form-label">Attendance date</label><input class="form-control form-control-sm" type="date" value="<?= sanitize($activityDate) ?>" disabled></div>
          <input class="form-control form-control-sm" name="meeting_label" maxlength="80" placeholder="Meeting label" required>
          <button class="btn btn-sm btn-outline-primary teacher-action-button" type="submit"><i class="bi bi-calendar-plus me-1"></i>Add Attendance Meeting</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($rosterError): ?>
      <div class="alert alert-danger m-3" role="alert"><?= sanitize($rosterError) ?></div>
    <?php elseif (!$students): ?>
      <div class="teacher-empty"><strong>No active students belong to this assignment's Year <?= (int)$assignment['year_level'] ?>, Section <?= sanitize($assignment['section']) ?>.</strong></div>
    <?php elseif ($students): ?>
      <p class="teacher-assessment-note">Enter every assessment and attendance record for <strong><?= sanitize($period) ?></strong> in this sheet. Weighted scores and the initial grade update as you type; blank or partial components remain marked incomplete.</p>
      <div class="teacher-grade-tabs" role="group" aria-label="Grade sheet sections">
        <button class="btn btn-sm btn-primary" type="button" data-grade-tab="all" aria-pressed="true">All sections</button>
        <button class="btn btn-sm btn-outline-primary" type="button" data-grade-tab="performance" aria-pressed="false">Performance Tasks (30%)</button>
        <button class="btn btn-sm btn-outline-primary" type="button" data-grade-tab="quiz" aria-pressed="false">Quizzes (30%)</button>
        <button class="btn btn-sm btn-outline-primary" type="button" data-grade-tab="exam" aria-pressed="false">Examinations (40%)</button>
        <button class="btn btn-sm btn-outline-primary" type="button" data-grade-tab="attendance" aria-pressed="false">Attendance</button>
        <button class="btn btn-sm btn-outline-primary" type="button" data-grade-tab="summary" aria-pressed="false">Grade Summary</button>
      </div>
      <form method="post" id="periodGradeSheet">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
        <input type="hidden" name="assignment_id" value="<?= $selectedAssignmentId ?>">
        <input type="hidden" name="grading_period" value="<?= sanitize($period) ?>">
        <div class="teacher-table-wrap teacher-spreadsheet-wrap" tabindex="0" role="region" aria-label="Grading period score and attendance spreadsheet">
          <table class="table teacher-spreadsheet">
            <thead>
              <tr>
                <th rowspan="2">Student</th>
                <th data-grade-section="performance" colspan="<?= max(1, count(array_filter($periodAssessment['quizzes'], static fn(array $item): bool => $item['activity_type'] === 'ACTIVITY'))) ?>">Performance Tasks · 30%</th>
                <th data-grade-section="quiz" colspan="<?= max(1, count(array_filter($periodAssessment['quizzes'], static fn(array $item): bool => $item['activity_type'] === 'QUIZ'))) ?>">Quizzes · 30%</th>
                <th data-grade-section="exam" colspan="<?= max(1, count(array_filter($periodAssessment['quizzes'], static fn(array $item): bool => $item['activity_type'] === 'EXAMINATION'))) ?>">Examinations · 40%</th>
                <th data-grade-section="attendance" colspan="<?= max(1, count($periodAssessment['sessions'])) ?>">Attendance</th>
                <th data-grade-section="summary" colspan="6">Grade Summary</th>
              </tr>
              <tr>
                <?php foreach (['ACTIVITY' => 'performance', 'QUIZ' => 'quiz', 'EXAMINATION' => 'exam'] as $activityType => $sectionKey):
                  $sectionActivities = array_filter(
                      $periodAssessment['quizzes'],
                      static fn(array $item): bool => $item['activity_type'] === $activityType
                  );
                ?>
                  <?php if ($sectionActivities): foreach ($sectionActivities as $item):
                    $itemDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$item['scheduled_date']);
                  ?>
                    <th data-grade-section="<?= $sectionKey ?>"><?= sanitize($item['quiz_title']) ?><span class="teacher-sheet-subhead"><?= sanitize($itemDate ? $itemDate->format('m/d') : (string)$item['scheduled_date']) ?> · / <?= sanitize(number_format((float)$item['max_points'], 2)) ?></span></th>
                  <?php endforeach; else: ?>
                    <th data-grade-section="<?= $sectionKey ?>">No assessments</th>
                  <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($periodAssessment['sessions']): foreach ($periodAssessment['sessions'] as $session): ?>
                  <th data-grade-section="attendance"><?= sanitize($session['session_label']) ?><span class="teacher-sheet-subhead"><?= sanitize((string)$session['meeting_date']) ?></span></th>
                <?php endforeach; else: ?>
                  <th data-grade-section="attendance">No meetings</th>
                <?php endif; ?>
                <th data-grade-section="summary">Attendance %</th>
                <th data-grade-section="summary">Performance PS / WS</th>
                <th data-grade-section="summary">Quiz PS / WS</th>
                <th data-grade-section="summary">Exam PS / WS</th>
                <th data-grade-section="summary">Initial Grade</th>
                <th data-grade-section="summary">Completion</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($students as $student):
              $studentId = (int)$student['student_id'];
              $saved = $savedByStudent[$studentId] ?? null;
              $summary = $periodSummaries[$studentId] ?? [];
              $lockedStudentGrade = $saved && in_array($saved['status'], ['SUBMITTED', 'APPROVED'], true);
              $summaryJson = json_encode($summary, JSON_THROW_ON_ERROR);
            ?>
              <tr data-student-row="<?= $studentId ?>"
                  data-grade-status="<?= sanitize(strtolower((string)($saved['status'] ?? 'draft'))) ?>"
                  data-grade-summary="<?= sanitize($summaryJson) ?>">
                <th scope="row"><div class="student-name"><?= sanitize($student['full_name']) ?></div><div class="student-number"><?= sanitize($student['student_no']) ?></div></th>
                <?php foreach (['ACTIVITY' => 'performance', 'QUIZ' => 'quiz', 'EXAMINATION' => 'exam'] as $activityType => $sectionKey):
                  $sectionActivities = array_filter(
                      $periodAssessment['quizzes'],
                      static fn(array $item): bool => $item['activity_type'] === $activityType
                  );
                ?>
                  <?php if ($sectionActivities): foreach ($sectionActivities as $item):
                    $quizId = (int)$item['quiz_id'];
                    $score = $periodAssessment['quiz_scores'][$quizId][$studentId] ?? '';
                  ?>
                    <td data-grade-section="<?= $sectionKey ?>"><input class="form-control form-control-sm spreadsheet-input assessment-score" type="number" min="0" max="<?= sanitize((string)$item['max_points']) ?>" step="0.01" name="scores[<?= $quizId ?>][<?= $studentId ?>]" value="<?= sanitize((string)$score) ?>" data-component="<?= $sectionKey ?>" data-assessment-id="<?= $quizId ?>" data-student-id="<?= $studentId ?>" aria-label="<?= sanitize($item['quiz_title']) ?> score for <?= sanitize($student['full_name']) ?>" <?= $lockedStudentGrade ? 'disabled' : '' ?>></td>
                  <?php endforeach; else: ?>
                    <td data-grade-section="<?= $sectionKey ?>" class="text-muted small">No assessments</td>
                  <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($periodAssessment['sessions']): foreach ($periodAssessment['sessions'] as $session):
                  $sessionId = (int)$session['attendance_session_id'];
                  $status = $periodAssessment['attendance'][$sessionId][$studentId] ?? '';
                  $code = match ($status) {
                    'PRESENT' => 'P',
                    'ABSENT' => 'A',
                    'LATE' => 'L',
                    'EXCUSED' => 'E',
                    default => '',
                  };
                ?>
                  <td data-grade-section="attendance"><select class="form-select form-select-sm spreadsheet-input attendance-mark" name="attendance[<?= $sessionId ?>][<?= $studentId ?>]" data-session-id="<?= $sessionId ?>" data-student-id="<?= $studentId ?>" aria-label="<?= sanitize($session['session_label']) ?> attendance for <?= sanitize($student['full_name']) ?>" <?= $lockedStudentGrade ? 'disabled' : '' ?>>
                    <option value="">—</option><option value="P" <?= $code === 'P' ? 'selected' : '' ?>>P - Present</option><option value="A" <?= $code === 'A' ? 'selected' : '' ?>>A - Absent</option><option value="L" <?= $code === 'L' ? 'selected' : '' ?>>L - Late</option><option value="E" <?= $code === 'E' ? 'selected' : '' ?>>E - Excused</option>
                  </select></td>
                <?php endforeach; else: ?>
                  <td data-grade-section="attendance" class="text-muted small">No meetings</td>
                <?php endif; ?>
                <td data-grade-section="summary" class="summary-attendance"><?= $summary['attendance_ps'] !== null ? number_format($summary['attendance_ps'], 1) . '%' . ($summary['attendance_complete'] ? '' : ' (in progress)') : 'Incomplete' ?></td>
                <td data-grade-section="summary" class="summary-performance"><?= $summary['performance_ps'] !== null ? number_format($summary['performance_ps'], 2) . '% / ' . number_format($summary['performance_ws'], 2) . ($summary['components']['performance']['complete'] && $summary['attendance_complete'] ? '' : ' (in progress)') : 'Incomplete' ?></td>
                <td data-grade-section="summary" class="summary-quiz"><?= $summary['quiz_ps'] !== null ? number_format($summary['quiz_ps'], 2) . '% / ' . number_format($summary['quiz_ws'], 2) . ($summary['components']['quiz']['complete'] ? '' : ' (in progress)') : 'Incomplete' ?></td>
                <td data-grade-section="summary" class="summary-exam"><?= $summary['exam_ps'] !== null ? number_format($summary['exam_ps'], 2) . '% / ' . number_format($summary['exam_ws'], 2) . ($summary['components']['exam']['complete'] ? '' : ' (in progress)') : 'Incomplete' ?></td>
                <td data-grade-section="summary" class="summary-initial"><?= $summary['initial_grade'] !== null ? number_format($summary['initial_grade'], 2) : 'Incomplete' ?></td>
                <td data-grade-section="summary"><span class="badge teacher-grade-status summary-completion <?= $lockedStudentGrade ? 'is-locked' : '' ?> <?= $saved ? 'is-' . strtolower(str_replace('_', '-', (string)$saved['status'])) : 'is-draft' ?>"><?= $summary['complete'] ? 'Complete' : 'Incomplete' ?> · <?= $saved ? sanitize(str_replace('_', ' ', (string)$saved['status'])) : 'Draft' ?><?= $lockedStudentGrade ? ' · Locked' : '' ?></span><?php if (!empty($saved['correction_request'])): ?><div class="small text-danger mt-1"><?= sanitize($saved['correction_request']) ?></div><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="d-flex justify-content-end gap-2 p-3">
          <button class="btn btn-outline-secondary teacher-action-button" type="button" id="markAllPresent" <?= !$periodAssessment['sessions'] ? 'disabled' : '' ?>>Mark All Present</button>
          <button class="btn btn-outline-primary teacher-action-button" type="submit" name="action" value="save_period" data-period-action="save_period" <?= $gradeSheetLocked ? 'disabled' : '' ?>>Save Draft</button>
          <button class="btn btn-primary teacher-action-button" type="submit" name="action" value="submit_period" data-period-action="submit_period" <?= $gradeSheetLocked ? 'disabled' : '' ?>>Submit Grading Period</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($activityHistory): ?>
      <div class="p-3 border-top"><h3 class="h6 mb-2">Activity Management</h3><div class="d-flex flex-column gap-2">
        <?php foreach ($activityHistory as $history):
          $historyDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$history['scheduled_date']);
          $historyDate = $historyDateObj ? $historyDateObj->format('m/d/Y') : (string)$history['scheduled_date'];
        ?>
          <div class="d-flex flex-wrap align-items-center gap-2 border rounded p-2">
            <a class="btn btn-sm btn-outline-secondary teacher-action-button" href="teacher_portal.php?assignment_id=<?= $selectedAssignmentId ?>&amp;grading_period=<?= urlencode($period) ?>&amp;activity_date=<?= urlencode((string)$history['scheduled_date']) ?>&amp;activity_id=<?= (int)$history['quiz_id'] ?>">
              <?= sanitize($history['quiz_title']) ?> · <?= sanitize($historyDate) ?> · <?= sanitize($history['activity_type']) ?>
            </a>
            <details>
              <summary class="btn btn-sm btn-outline-primary">Edit definition</summary>
              <form method="post" class="d-flex gap-2 align-items-end flex-wrap mt-2">
                <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
                <input type="hidden" name="action" value="update_activity">
                <input type="hidden" name="assignment_id" value="<?= $selectedAssignmentId ?>">
                <input type="hidden" name="grading_period" value="<?= sanitize($period) ?>">
                <input type="hidden" name="activity_id" value="<?= (int)$history['quiz_id'] ?>">
                <div><label class="form-label small mb-1">Date</label><input class="form-control form-control-sm" type="date" name="activity_date" value="<?= sanitize((string)$history['scheduled_date']) ?>" required></div>
                <div><label class="form-label small mb-1">Type</label><select class="form-select form-select-sm" name="activity_type" required>
                  <option value="ACTIVITY" <?= $history['activity_type'] === 'ACTIVITY' ? 'selected' : '' ?>>Performance Activity</option>
                  <option value="QUIZ" <?= $history['activity_type'] === 'QUIZ' ? 'selected' : '' ?>>Quiz</option>
                  <option value="EXAMINATION" <?= $history['activity_type'] === 'EXAMINATION' ? 'selected' : '' ?>>Examination</option>
                </select></div>
                <div><label class="form-label small mb-1">Title</label><input class="form-control form-control-sm" name="quiz_title" maxlength="120" value="<?= sanitize($history['quiz_title']) ?>" required></div>
                <div><label class="form-label small mb-1">Maximum points</label><input class="form-control form-control-sm" type="number" name="max_points" min="0.01" max="999999.99" step="0.01" value="<?= sanitize((string)$history['max_points']) ?>" required></div>
                <button class="btn btn-sm btn-primary" type="submit">Save changes</button>
              </form>
            </details>
            <form method="post" class="mb-0" onsubmit="return confirm('Delete this activity? Existing scores or attendance prevent deletion.');">
              <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
              <input type="hidden" name="action" value="delete_activity">
              <input type="hidden" name="assignment_id" value="<?= $selectedAssignmentId ?>">
              <input type="hidden" name="grading_period" value="<?= sanitize($period) ?>">
              <input type="hidden" name="activity_id" value="<?= (int)$history['quiz_id'] ?>">
              <input type="hidden" name="activity_date" value="<?= sanitize((string)$history['scheduled_date']) ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</main>
<script>
const advisingStatusFilter = document.getElementById('advisingStatusFilter');
advisingStatusFilter?.addEventListener('change', () => {
  const selectedStatus = advisingStatusFilter.value;
  document.querySelectorAll('.teacher-request-card').forEach(card => {
    card.hidden = selectedStatus !== 'all' && card.dataset.requestStatus !== selectedStatus;
  });
});
  document.querySelectorAll('[data-grade-tab]').forEach(button => button.addEventListener('click', () => {
    const section = button.dataset.gradeTab;
    document.querySelectorAll('[data-grade-tab]').forEach(tab => {
      const active = tab === button;
      tab.setAttribute('aria-pressed', String(active));
      tab.classList.toggle('btn-primary', active);
      tab.classList.toggle('btn-outline-primary', !active);
    });
    document.querySelectorAll('#periodGradeSheet [data-grade-section]').forEach(cell => {
      cell.hidden = section !== 'all' && cell.dataset.gradeSection !== section;
    });
  }));
document.getElementById('markAllPresent')?.addEventListener('click', () => {
  document.querySelectorAll('.attendance-mark').forEach(select => {
      if (select.disabled) return;
    select.value = 'P';
    select.dispatchEvent(new Event('change', { bubbles: true }));
  });
});
const roundGrade = value => Math.round((value + Number.EPSILON) * 100) / 100;
const attendancePoints = code => code === 'P' || code === 'E' ? 1 : (code === 'L' ? 0.5 : (code === 'A' ? 0 : null));
const renderSummary = row => {
  const summary = JSON.parse(row.dataset.gradeSummary);
    Object.entries(summary.components).forEach(([key, component]) => {
      const inputs = [...row.querySelectorAll(`.assessment-score[data-component="${key}"]`)];
      component.count = inputs.length;
      component.scored = 0;
      component.earned = 0;
      component.possible = 0;
      component.scored_possible = 0;
      inputs.forEach(input => {
        const maxPoints = Number(input.max);
        component.possible += maxPoints;
        if (input.value !== '' && input.validity.valid) {
          component.scored++;
          component.earned += Number(input.value);
          component.scored_possible += maxPoints;
        }
      });
      component.ps = component.scored > 0 && component.scored_possible > 0
        ? roundGrade(component.earned / component.scored_possible * 100)
        : null;
      component.complete = component.count > 0 && component.scored === component.count && component.possible > 0;
  });
    const attendanceMarks = [...row.querySelectorAll('.attendance-mark')].map(mark => mark.value);
    const recordedMarks = attendanceMarks.filter(code => attendancePoints(code) !== null);
    summary.attendance_sessions = attendanceMarks.length;
    summary.attendance_recorded = recordedMarks.length;
    summary.attendance_points = recordedMarks.reduce((total, code) => total + attendancePoints(code), 0);
    summary.attendance_ps = summary.attendance_recorded > 0
      ? roundGrade(summary.attendance_points / summary.attendance_recorded * 100)
    : null;
  summary.attendance_complete = summary.attendance_sessions > 0 &&
    summary.attendance_recorded === summary.attendance_sessions;
    const performance = summary.components.performance;
    const quiz = summary.components.quiz;
    const exam = summary.components.exam;
    summary.performance_ps = performance.ps !== null && summary.attendance_ps !== null
      ? roundGrade((performance.ps + summary.attendance_ps) / 2)
    : null;
  summary.performance_ws = summary.performance_ps === null ? null : roundGrade(summary.performance_ps * 0.30);
  summary.quiz_ps = quiz.ps;
  summary.quiz_ws = quiz.ps === null ? null : roundGrade(quiz.ps * 0.30);
  summary.exam_ps = exam.ps;
  summary.exam_ws = exam.ps === null ? null : roundGrade(exam.ps * 0.40);
  summary.complete = performance.complete && quiz.complete && exam.complete && summary.attendance_complete;
  summary.initial_grade = summary.complete
    ? roundGrade(summary.performance_ws + summary.quiz_ws + summary.exam_ws)
    : null;
  const text = (ps, ws) => ps === null ? 'Incomplete' : `${ps.toFixed(2)}% / ${ws.toFixed(2)}`;
  const performanceText = text(summary.performance_ps, summary.performance_ws);
  row.querySelector('.summary-attendance').textContent =
    summary.attendance_ps === null
      ? 'Incomplete'
      : `${summary.attendance_ps.toFixed(1)}%${summary.attendance_complete ? '' : ' (in progress)'}`;
  row.querySelector('.summary-performance').textContent =
    performanceText === 'Incomplete' || (performance.complete && summary.attendance_complete)
      ? performanceText
      : performanceText + ' (in progress)';
  row.querySelector('.summary-quiz').textContent =
    text(summary.quiz_ps, summary.quiz_ws) + (summary.quiz_ps !== null && !quiz.complete ? ' (in progress)' : '');
  row.querySelector('.summary-exam').textContent =
    text(summary.exam_ps, summary.exam_ws) + (summary.exam_ps !== null && !exam.complete ? ' (in progress)' : '');
  row.querySelector('.summary-initial').textContent =
    summary.initial_grade === null ? 'Incomplete' : summary.initial_grade.toFixed(2);
  const status = row.querySelector('.summary-completion');
  status.textContent = `${summary.complete ? 'Complete' : 'Incomplete'} · ${status.dataset.gradeStatusLabel}`;
  status.classList.toggle('is-complete', summary.complete);
  status.classList.toggle('is-incomplete', !summary.complete);
  row.dataset.gradeSummary = JSON.stringify(summary);
};
document.querySelectorAll('[data-student-row]').forEach(row => {
  const status = row.dataset.gradeStatus.replace(/_/g, ' ').toUpperCase();
  row.querySelector('.summary-completion').dataset.gradeStatusLabel = status === 'DRAFT' ? 'Draft' : status;
  renderSummary(row);
});
document.getElementById('periodGradeSheet')?.addEventListener('input', event => {
  if (!event.target.matches('.assessment-score')) return;
  renderSummary(event.target.closest('[data-student-row]'));
});
document.getElementById('periodGradeSheet')?.addEventListener('change', event => {
  if (event.target.matches('.attendance-mark')) {
    renderSummary(event.target.closest('[data-student-row]'));
  }
});
document.getElementById('periodGradeSheet')?.addEventListener('submit', event => {
  const submitButton = event.submitter;
  if (submitButton?.dataset.periodAction === 'submit_period') {
    const invalid = [...event.currentTarget.querySelectorAll('.attendance-mark:not(:disabled), .assessment-score:not(:disabled)')].some(field =>
      field.value === '' || (field.classList.contains('assessment-score') && !field.validity.valid)
    );
    if (invalid) {
      event.preventDefault();
      alert('Complete every assessment score and attendance record before submitting this grading period.');
      return;
    }
    if (!window.confirm('Submit this grading period? Completed grades will be automatically approved and shown to the Program Head.')) event.preventDefault();
  }
  if (event.defaultPrevented) return;

  const form = event.currentTarget;
  const scores = {};
  const attendance = {};
  form.querySelectorAll('.assessment-score:not(:disabled)').forEach(input => {
    const activityId = input.dataset.assessmentId;
    scores[activityId] = scores[activityId] || {};
    scores[activityId][input.dataset.studentId] = input.value;
  });
  form.querySelectorAll('.attendance-mark:not(:disabled)').forEach(select => {
    const sessionId = select.dataset.sessionId;
    attendance[sessionId] = attendance[sessionId] || {};
    attendance[sessionId][select.dataset.studentId] = select.value;
  });
  const scoresInput = document.createElement('input');
  scoresInput.type = 'hidden';
  scoresInput.name = 'scores_json';
  scoresInput.value = JSON.stringify(scores);
  const attendanceInput = document.createElement('input');
  attendanceInput.type = 'hidden';
  attendanceInput.name = 'attendance_json';
  attendanceInput.value = JSON.stringify(attendance);
  form.append(scoresInput, attendanceInput);
  form.querySelectorAll('.assessment-score, .attendance-mark').forEach(input => {
    input.disabled = true;
  });
});
</script>
</body>
</html>
