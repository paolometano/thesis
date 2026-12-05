<?php
// PRESENTATION: Teacher grade review/filter screen.
// BUTTON FLOW:
// - Apply filters -> GET parameters -> index.php teacher_grades query -> filtered grade rows.
// - Request correction -> teacher_grade_id action -> UPDATE teacher_grades status/request fields.
// PRESENTATION: Teacher-grade monitoring.
// Displays approved or submitted teacher grade information for Program Heads.
defined('APP_ROOT') or die('Direct access not permitted.');
$page_title = 'Teacher Grades';
$page_subtitle = 'Automatically approved teacher grade submissions';
$teacherGrades = is_array($teacherGrades ?? null) ? $teacherGrades : [];
$gradeFilters = is_array($gradeFilters ?? null) ? $gradeFilters : [];
?>
<div class="teacher-review-page">
  <div class="teacher-readonly-note mb-3" role="note">
    <i class="bi bi-shield-lock-fill mt-1" aria-hidden="true"></i>
    <div><strong>Teacher submissions are approved automatically.</strong> Approved grades are added to the academic audit and shown here. Program Heads can request a correction; only the assigned teacher can edit and resubmit. New initial grades use Performance 30%, Quiz 30%, and Exam 40%. Performance PS is the equal average of performance-activity PS and attendance PS; existing submissions retain their saved weights.</div>
  </div>

  <section class="teacher-panel teacher-filter-panel" aria-labelledby="grade-filters-heading">
    <div class="teacher-panel-head"><h2 id="grade-filters-heading">Filter grades</h2></div>
    <div class="teacher-panel-body">
      <form method="get" class="row g-3 align-items-end">
        <input type="hidden" name="page" value="teacher_grades">
        <div class="col-sm-6 col-xxl-2">
          <label class="teacher-form-label" for="gradeCourse">Subject</label>
          <select class="form-select teacher-control" id="gradeCourse" name="course_id">
            <option value="0">All subjects</option>
            <?php
            $courseOptions = [];
            foreach ($gradeFilters as $filter) {
                $courseOptions[(int)$filter['course_id']] = $filter['course_code'] . ' - ' . $filter['title'];
            }
            foreach ($courseOptions as $courseId => $courseName):
            ?>
              <option value="<?= (int)$courseId ?>" <?= (int)($gradeCourseId ?? 0) === (int)$courseId ? 'selected' : '' ?>><?= sanitize($courseName) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-xxl-2">
          <label class="teacher-form-label" for="gradeSection">Section</label>
          <select class="form-select teacher-control" id="gradeSection" name="section">
            <option value="">All sections</option>
            <?php
            $sectionOptions = array_values(array_unique(array_filter(array_map(
                fn($filter) => trim((string)$filter['section']),
                $gradeFilters
            ))));
            sort($sectionOptions, SORT_NATURAL);
            foreach ($sectionOptions as $section):
            ?>
              <option value="<?= sanitize($section) ?>" <?= (string)($gradeSection ?? '') === $section ? 'selected' : '' ?>><?= sanitize($section) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-xxl-2">
          <label class="teacher-form-label" for="gradeTeacher">Teacher</label>
          <select class="form-select teacher-control" id="gradeTeacher" name="teacher_id">
            <option value="0">All teachers</option>
            <?php
            $teacherOptions = [];
            foreach ($gradeFilters as $filter) {
                $teacherOptions[(int)$filter['teacher_id']] = trim($filter['last_name'] . ', ' . $filter['first_name']) . ' (' . $filter['employee_id'] . ')';
            }
            foreach ($teacherOptions as $teacherId => $teacherName):
            ?>
              <option value="<?= (int)$teacherId ?>" <?= (int)($gradeTeacherId ?? 0) === (int)$teacherId ? 'selected' : '' ?>><?= sanitize($teacherName) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-xxl-2">
          <label class="teacher-form-label" for="gradePeriod">Grading period</label>
          <select class="form-select teacher-control" id="gradePeriod" name="grading_period">
            <option value="">All periods</option>
            <?php foreach (['Prelim', 'Midterm', 'Finals'] as $period): ?>
              <option value="<?= sanitize($period) ?>" <?= (string)($gradePeriod ?? '') === $period ? 'selected' : '' ?>><?= $period === 'Finals' ? 'Endterm' : sanitize($period) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-xxl-2">
          <label class="teacher-form-label" for="gradeReviewStatus">Review status</label>
          <select class="form-select teacher-control" id="gradeReviewStatus" name="review_status">
            <option value="">All statuses</option>
            <option value="SUBMITTED" <?= ($gradeReviewStatus ?? '') === 'SUBMITTED' ? 'selected' : '' ?>>Submitted (legacy)</option>
            <option value="CORRECTION_REQUESTED" <?= ($gradeReviewStatus ?? '') === 'CORRECTION_REQUESTED' ? 'selected' : '' ?>>Correction requested</option>
            <option value="APPROVED" <?= ($gradeReviewStatus ?? '') === 'APPROVED' ? 'selected' : '' ?>>Approved</option>
            <option value="REJECTED" <?= ($gradeReviewStatus ?? '') === 'REJECTED' ? 'selected' : '' ?>>Rejected (legacy)</option>
          </select>
        </div>
        <div class="col-sm-6 col-xxl-2">
          <button class="btn btn-primary w-100" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply filters</button>
        </div>
      </form>
    </div>
  </section>

  <section class="teacher-panel" aria-labelledby="teacher-grades-heading">
    <div class="teacher-grade-meta">
      <div>
        <h2 id="teacher-grades-heading">Approved teacher grades</h2>
        <p>Completed submissions are automatically approved. Drafts remain private to the assigned teacher.</p>
      </div>
      <span class="teacher-term-chip"><i class="bi bi-journal-check" aria-hidden="true"></i><?= count($teacherGrades) ?> record<?= count($teacherGrades) === 1 ? '' : 's' ?></span>
    </div>
    <div class="teacher-table-wrap" tabindex="0" role="region" aria-label="Submitted teacher grades. Scroll horizontally to view all columns.">
      <table class="table table-hover teacher-grade-table teacher-review-table">
        <thead>
          <tr>
            <th scope="col">Subject</th><th scope="col">Section</th><th scope="col">Period</th><th scope="col">Submitted by</th><th scope="col">Student</th>
            <th scope="col">Performance 30% PS / WS</th><th scope="col">Quiz 30% PS / WS</th><th scope="col">Exam 40% PS / WS</th><th scope="col">Initial Grade</th><th scope="col">Final grade</th>
            <th scope="col">GPE / Status</th><th scope="col">Submitted at</th><th scope="col">Correction request</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$teacherGrades): ?>
          <tr><td colspan="13" class="teacher-empty">No teacher grades match these filters.</td></tr>
        <?php else: ?>
          <?php foreach ($teacherGrades as $grade): ?>
            <tr>
              <td><strong><?= sanitize($grade['course_code']) ?></strong><div class="small text-muted"><?= sanitize($grade['title']) ?> · <?= (int)$grade['units'] ?> units</div></td>
              <td>Year <?= (int)$grade['year_level'] ?> · <?= sanitize($grade['section']) ?></td>
              <td><?= $grade['grading_period'] === 'Finals' ? 'Endterm' : sanitize($grade['grading_period']) ?></td>
              <td>
                <?= sanitize(trim(($grade['submitted_by_first_name'] ?? $grade['first_name']) . ' ' . ($grade['submitted_by_last_name'] ?? $grade['last_name']))) ?>
                <div class="small text-muted"><?= sanitize($grade['submitted_by_employee_id'] ?? $grade['employee_id']) ?></div>
              </td>
              <td><a class="fw-semibold link-primary" href="index.php?page=audit&amp;id=<?= (int)$grade['student_id'] ?>" title="Open academic advising audit for <?= sanitize($grade['full_name']) ?>"><?= sanitize($grade['full_name']) ?></a><div class="small text-muted"><?= sanitize($grade['student_no']) ?></div></td>
              <?php
                $usesCurrentWeights = (int)$grade['quiz_weight'] === 30 &&
                    (int)$grade['attendance_weight'] === 0 &&
                    (int)$grade['activity_weight'] === 30 &&
                    (int)$grade['exam_weight'] === 40;
                $performancePs = $usesCurrentWeights ? ($grade['activity_score'] !== null ? (float)$grade['activity_score'] : null) : null;
                $performanceWs = $performancePs !== null ? round($performancePs * 0.30, 2) : null;
                $activityPs = $usesCurrentWeights && $performancePs !== null && $grade['attendance_score'] !== null
                    ? round(2 * $performancePs - (float)$grade['attendance_score'], 2)
                    : $grade['activity_score'];
                $quizWs = $grade['quiz_score'] !== null
                    ? round((float)$grade['quiz_score'] * ((float)$grade['quiz_weight'] / 100), 2)
                    : null;
                $examWs = $grade['exam_score'] !== null
                    ? round((float)$grade['exam_score'] * ((float)$grade['exam_weight'] / 100), 2)
                    : null;
              ?>
              <td>
                <?php if ($usesCurrentWeights): ?>
                  <?= $performancePs !== null ? number_format($performancePs, 2) . '% / ' . number_format($performanceWs, 2) : '—' ?>
                  <div class="small text-muted">Activities <?= $activityPs !== null ? number_format((float)$activityPs, 2) . '%' : '—' ?>; Attendance <?= $grade['attendance_score'] !== null ? number_format((float)$grade['attendance_score'], 2) . '%' : '—' ?></div>
                <?php else: ?>
                  <?= $grade['activity_score'] !== null ? number_format((float)$grade['activity_score'], 2) . '% / ' . number_format((float)$grade['activity_score'] * ((float)$grade['activity_weight'] / 100), 2) : '—' ?>
                  <div class="small text-muted">Legacy activities; Attendance <?= $grade['attendance_score'] !== null ? number_format((float)$grade['attendance_score'], 2) . '% (' . (int)$grade['attendance_weight'] . '% weight)' : '—' ?></div>
                <?php endif; ?>
              </td>
              <td><?= $grade['quiz_score'] !== null ? number_format((float)$grade['quiz_score'], 2) . '% / ' . number_format($quizWs, 2) : '—' ?></td>
              <td><?= ($grade['exam_score'] ?? null) !== null ? number_format((float)$grade['exam_score'], 2) . '% / ' . number_format($examWs, 2) : '—' ?></td>
              <td><?= sanitize(number_format((float)$grade['calculated_score'], 2)) ?><div class="small text-muted">Raw <?= (int)$grade['raw_grade'] ?></div></td>
              <?php $finalGrade = ($finalGradeMap ?? [])[(int)$grade['assignment_id'] . ':' . (int)$grade['student_id']] ?? null; ?>
              <td>
                <?php if ($finalGrade): ?>
                  <strong><?= number_format($finalGrade['score'], 2) ?></strong>
                  <div class="small text-muted">Raw <?= $finalGrade['raw'] ?> · GPE <?= number_format($finalGrade['gpe'], 1) ?></div>
                <?php else: ?>
                  <span class="text-muted">Pending (3 periods required)</span>
                <?php endif; ?>
              </td>
              <td>
                <strong><?= sanitize((string)$grade['gpe']) ?></strong>
                <div><span class="badge text-bg-<?= $grade['status'] === 'CORRECTION_REQUESTED' ? 'warning' : ($grade['status'] === 'REJECTED' ? 'danger' : 'success') ?>"><?= match ($grade['status']) {
                  'APPROVED' => 'Approved',
                  'CORRECTION_REQUESTED' => 'Correction requested',
                  'REJECTED' => 'Rejected (legacy)',
                  default => 'Submitted (legacy)',
                } ?></span></div>
              </td>
              <td><?= !empty($grade['submitted_at']) ? sanitize((string)$grade['submitted_at']) : '—' ?></td>
              <td>
                <?php if (!empty($grade['correction_request'])): ?>
                  <div class="alert alert-warning py-2 px-2 small mb-2"><?= sanitize($grade['correction_request']) ?></div>
                <?php endif; ?>
                <?php if (in_array($grade['status'], ['SUBMITTED', 'APPROVED'], true)): ?>
                <form method="post">
                  <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
                  <input type="hidden" name="action" value="request_teacher_grade_correction">
                  <input type="hidden" name="teacher_grade_id" value="<?= (int)$grade['teacher_grade_id'] ?>">
                  <label class="visually-hidden" for="correction-<?= (int)$grade['teacher_grade_id'] ?>">Correction request for <?= sanitize($grade['full_name']) ?></label>
                  <textarea class="form-control form-control-sm mb-2" id="correction-<?= (int)$grade['teacher_grade_id'] ?>" name="correction_request" maxlength="500" rows="2" placeholder="Describe the correction needed" required></textarea>
                  <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Request correction</button>
                </form>
                <?php elseif ($grade['status'] === 'CORRECTION_REQUESTED'): ?>
                  <span class="small text-muted">Waiting for the teacher to review and resubmit.</span>
                <?php else: ?>
                  <span class="small text-muted">No further review action is available.</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
