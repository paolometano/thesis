  <?php
  // PRESENTATION: One-student course audit.
  // Receives course statuses and unmet prerequisites from RulesEngine.
  // BUTTON FLOW:
  // - Request teacher advising -> create_teacher_advising_request -> teacher_advising_requests INSERT.
  // - Reassign -> reassign_teacher_advising_request -> teacher/adviser assignment UPDATE.
  // - Save advising updates -> record_advising/update_advising_status -> advising_records write.
  // ILONGGO NGA AGOS: 1) I-validate ang student kag controller data. 2) Ihanda ang
  // grade/transfer/advising maps. 3) Ipakita ang risk, teacher referrals, kag intervention
  // history. 4) Ilista ang audit status kag prerequisite chains para sa kada term.
  // ENGLISH: Validate the student and supplied data, prepare grade/advising maps, render
  // risk and follow-up panels, then display each course's status and prerequisite chain.
  /**
   * views/audit.php
   * ----------------
   * Choke-Point Audit — Full curriculum status per student.
   * BSCS Academic Advising System v10.0
   *
   * v10.0 Changes:
   *  - The Remarks column shows prerequisite codes that have not yet been passed.
   *  - ADDED: CREDITED badge for transfer credit subjects.
   *  - ADDED: Transfer Credits panel showing all credited subjects.
   */

  defined('APP_ROOT') or die('Direct access not permitted.');

  $student = $student ?? null;
  if (!is_array($student) || !isset($student['student_id'])) {
      throw new RuntimeException('A valid student record is required to render the audit.');
  }
  $page_title = 'Choke-Point Audit — ' . ($student['full_name'] ?? '');
  $gwa        = isset($gwa) && is_numeric($gwa) ? (float)$gwa : null;
  $gwaDisp    = $gwa !== null ? number_format($gwa, 1) : '—';
  $yearLabels = [1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year'];
  $semLabels  = [1 => 'First Semester', 2 => 'Second Semester'];
  $summary = $summary ?? null;
  $summary = is_array($summary) ? $summary : [
      'passed_units' => 0,
      'failed_units' => 0,
      'gwa' => null,
  ];
  $recommendations = $recommendations ?? [];
  $recommendations = is_array($recommendations) ? $recommendations : [];
  $advisingHistory = $advisingHistory ?? [];
  $advisingHistory = is_array($advisingHistory) ? $advisingHistory : [];
  $teacherAdvisingRequests = $teacherAdvisingRequests ?? [];
  $teacherAdvisingRequests = is_array($teacherAdvisingRequests) ? $teacherAdvisingRequests : [];
  $teacherAdvisingAssignmentOptions = $teacherAdvisingAssignmentOptions ?? [];
  $teacherAdvisingAssignmentOptions = is_array($teacherAdvisingAssignmentOptions)
      ? $teacherAdvisingAssignmentOptions : [];
  $grouped = $grouped ?? [];
  $grouped = is_array($grouped) ? $grouped : [];
  $canRequestTeacherAdvising = !empty($canRequestTeacherAdvising);
  $teacherAdvisingByCourse = [];
  foreach ($teacherAdvisingRequests as $teacherRequest) {
      $teacherAdvisingByCourse[(int)$teacherRequest['course_id']][] = $teacherRequest;
  }
  $defaultTeacherAdvisingCourseId = 0;
  foreach ($grouped as $courseSemesters) {
      foreach ($courseSemesters as $semesterCourses) {
          foreach ($semesterCourses as $course) {
              if (($course['status'] ?? '') === STATUS_FAILED) {
                  $defaultTeacherAdvisingCourseId = (int)$course['course_id'];
                  break 3;
              }
              if ($defaultTeacherAdvisingCourseId === 0) {
                  $defaultTeacherAdvisingCourseId = (int)$course['course_id'];
              }
          }
      }
  }
  $risk = $risk ?? 'LOW';
  $risk = is_string($risk) ? strtoupper($risk) : 'LOW';
  if (!in_array($risk, ['LOW', 'MEDIUM', 'HIGH'], true)) {
      $risk = 'LOW';
  }
  $standing = $standing ?? 'Good Standing';
  $standing = is_string($standing) ? $standing : 'Good Standing';
  $status = $status ?? 'LOW RISK';
  $status = is_string($status) ? $status : 'LOW RISK';
  $explain = $explain ?? 'No risk explanation is available.';
  $explain = is_string($explain) ? $explain : 'No risk explanation is available.';
  $failedCount = max(0, (int)($failedCount ?? 0));

  // IL: Kuhaon ang grades upod ang approved transfer credits para sa course display.
  // EN: Load the student's grades, including approved transfer credits, for the audit.
  $rawGrades  = Grade::getForStudent((int)$student['student_id']);

  // IL: Kuhaon ang credit details para sa transfer-credit summary panel.
  // EN: Load transfer-credit details used by the information panel.
  $transferCredits = [];
  $approvedTransferCount = 0;
  try {
      $transferCredits = dbQuery(
          'SELECT tc.*, c.course_code, c.title AS equiv_title
            FROM transfer_credits tc
            JOIN courses c ON c.course_id = tc.equivalent_course_id
            WHERE tc.student_id = ?
            ORDER BY tc.date_approved DESC',
          [(int)$student['student_id']]
      );
  } catch (RuntimeException $e) {
      // Table may not exist on older installs — fail gracefully
  }

  $hideSidebar  = true;
  ob_start(); ?>

  <!-- IL: Ipakita ang kinatibuk-ang standing, GWA, kag risk explanation sang estudyante. -->
  <!-- EN: Summarize the student's standing, GWA, risk tier, and risk explanation. -->
  <!-- ── Risk / Summary Info Bar ──────────────────────────────────────────── -->
  <div class="info-bar mb-4" role="region" aria-label="Student audit summary">
    <div class="info-item">
      <div class="info-label">Student</div>
      <div class="info-value fw-bold"><?= sanitize($student['full_name']) ?></div>
    </div>
    <div class="info-item">
      <div class="info-label">Student No.</div>
      <div class="info-value"><code><?= sanitize($student['student_no']) ?></code></div>
    </div>
    <div class="info-item">
      <div class="info-label">Section</div>
      <div class="info-value"><?= sanitize($student['section'] ?: '—') ?></div>
    </div>
    <?php if (!empty($student['is_transferee'])): ?>
    <div class="info-item">
      <div class="info-label">Type</div>
      <div class="info-value"><span class="badge bg-info text-dark">Transfer Student</span></div>
    </div>
    <?php endif; ?>
    <div class="info-item">
      <div class="info-label">GWA (GPE)</div>
      <div class="info-value fw-bold <?= $gwa && $gwa > 3.0 ? 'text-danger' : 'text-primary' ?>">
        <?= $gwaDisp ?>
      </div>
    </div>
    <div class="info-item">
      <div class="info-label">Standing</div>
      <div class="info-value small"><?= sanitize($standing) ?></div>
    </div>
    <div class="info-item">
      <div class="info-label">Units Earned</div>
      <div class="info-value text-success fw-bold"><?= (int)$summary['passed_units'] ?></div>
    </div>
    <div class="info-item">
      <div class="info-label"><i class="bi bi-x-circle-fill text-danger" aria-hidden="true"></i> Failed</div>
      <div class="info-value text-danger fw-bold"><?= $failedCount ?></div>
    </div>
    <!-- Risk Badge -->
    <div class="info-item ms-auto">
      <div class="risk-badge risk-<?= strtolower($risk) ?>" role="status" aria-label="Risk level: <?= $risk ?>">
        <?= $risk === 'HIGH' ? '🔴' : ($risk === 'MEDIUM' ? '🟡' : '🟢') ?>
        <?= $risk ?> RISK
      </div>
      <?php if ($status === 'Needs Back Subject / Summer Class'): ?>
      <span class="badge bg-warning text-dark mt-2" role="status"><?= sanitize($status) ?></span>
      <?php elseif ($status === 'At Risk'): ?>
      <span class="badge bg-danger mt-2" role="status"><?= sanitize($status) ?></span>
      <?php endif; ?>
    </div>
  </div>

  <!-- ── Rule-based risk explanation ──────────────────────────────────────── -->
  <div class="alert alert-<?= $risk === 'HIGH' ? 'danger' : ($risk === 'MEDIUM' ? 'warning' : 'success') ?> mb-4"
      role="alert">
    <strong>Rule-Based Risk Explanation:</strong> <?= sanitize($explain) ?>
  </div>


  <!-- IL: Diri ginahimo kag ginadumala ang teacher referrals kag retake follow-up. -->
  <!-- EN: This panel creates and manages course-specific teacher referrals and follow-up. -->
  <section class="card border-0 shadow-sm mb-4" aria-labelledby="teacherAdvisingHeading">
    <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
      <h2 class="h5 mb-0" id="teacherAdvisingHeading">Teacher Advising &amp; Retake Referrals</h2>
      <?php if ($teacherAdvisingRequests): ?>
      <span class="badge text-bg-primary"><?= count($teacherAdvisingRequests) ?> request<?= count($teacherAdvisingRequests) !== 1 ? 's' : '' ?></span>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <?php if ($canRequestTeacherAdvising): ?>
      <form method="post" action="index.php" class="row g-3 align-items-end mb-4">
        <input type="hidden" name="action" value="create_teacher_advising_request">
        <input type="hidden" name="student_id" value="<?= (int)$student['student_id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
        <div class="col-lg-5">
          <label class="form-label" for="teacherAdvisingCourse">Affected subject</label>
          <select class="form-select" id="teacherAdvisingCourse" name="course_id" required>
            <?php foreach ($grouped as $courseSemesters): foreach ($courseSemesters as $semesterCourses): foreach ($semesterCourses as $course): ?>
            <option value="<?= (int)$course['course_id'] ?>" <?= (int)$course['course_id'] === $defaultTeacherAdvisingCourseId ? 'selected' : '' ?>>
              <?= sanitize($course['course_code'] . ' — ' . $course['title'] . ' · ' . $course['status'] . ' · Grade ' . ($course['grade_display'] ?? '—')) ?>
            </option>
            <?php endforeach; endforeach; endforeach; ?>
          </select>
        </div>
        <div class="col-lg-4">
          <label class="form-label" for="teacherAdvisingType">Intervention type</label>
          <select class="form-select" id="teacherAdvisingType" name="intervention_type" required>
            <?php foreach (TeacherAdvising::INTERVENTION_TYPES as $interventionType): ?>
            <option value="<?= sanitize($interventionType) ?>"><?= sanitize($interventionType) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-lg-3">
          <label class="form-label" for="teacherAdvisingTeacher">Teacher</label>
          <select class="form-select" id="teacherAdvisingTeacher" name="teacher_id">
            <option value="0">Use identified teacher, or leave unassigned</option>
          </select>
        </div>
        <div class="col-12">
          <div class="form-text mb-2" id="teacherAdvisingAssignmentNotice" role="status"></div>
          <label class="form-label" for="teacherAdvisingReason">Reason or instructions</label>
          <textarea class="form-control" id="teacherAdvisingReason" name="reason" rows="3" maxlength="2000" required></textarea>
        </div>
        <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
          <small class="text-muted">Available because this student has HIGH risk, a failed subject, or a GWA above the warning threshold. Requests do not change grades or risk classifications.</small>
          <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Request Teacher Advising</button>
        </div>
      </form>
      <script>
      (() => {
        const subjects = <?= json_encode(
            $teacherAdvisingAssignmentOptions,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        ) ?>;
        const subjectSelect = document.getElementById('teacherAdvisingCourse');
        const teacherSelect = document.getElementById('teacherAdvisingTeacher');
        const notice = document.getElementById('teacherAdvisingAssignmentNotice');
        const refreshAssignmentChoices = () => {
          const option = subjects[subjectSelect.value] || {};
          const teachers = option.eligible_teachers || [];
          teacherSelect.replaceChildren(new Option('Use identified teacher, or leave unassigned', '0'));
          teachers.forEach(teacher => {
            teacherSelect.add(new Option(`${teacher.name} (${teacher.employee_id})`, String(teacher.teacher_id)));
          });
          if (option.assignment_status === 'Pending') {
            notice.textContent = `Automatically assigned to ${option.assigned_teacher_name}. Choose another eligible teacher to override.`;
            notice.className = 'form-text mb-2 text-success';
          } else if (option.assignment_status === 'Needs Reassignment') {
            notice.textContent = `The identified teacher (${option.assigned_teacher_name}) is inactive or unavailable. Choose an active eligible teacher, or save this request for reassignment.`;
            notice.className = 'form-text mb-2 text-warning';
          } else if (teachers.length) {
            notice.textContent = 'No single active teacher is assigned specifically to this student. Choose an eligible teacher, or save the request as Unassigned.';
            notice.className = 'form-text mb-2 text-warning';
          } else {
            notice.textContent = 'No active teacher is assigned to this subject. The request will be saved as Unassigned and can be assigned later.';
            notice.className = 'form-text mb-2 text-danger';
          }
        };
        subjectSelect.addEventListener('change', refreshAssignmentChoices);
        refreshAssignmentChoices();
      })();
      </script>
      <?php else: ?>
      <div class="alert alert-secondary mb-0" role="status">
        Teacher referrals are available for students with HIGH academic risk, failed subjects, or a GWA above <?= number_format(HIGH_RISK_GWA_THRESHOLD, 1) ?>. Referral eligibility is separate from risk classification. Existing requests and their statuses remain visible below.
      </div>
      <?php endif; ?>

      <?php if ($teacherAdvisingRequests): ?>
      <div class="list-group list-group-flush border rounded">
        <?php foreach ($teacherAdvisingRequests as $teacherRequest):
          $requestStatus = (string)($teacherRequest['display_status'] ?? $teacherRequest['status']);
          $requestStatusClass = match ($requestStatus) {
            'Pending', 'Accepted' => 'text-bg-primary',
            'In Progress' => 'text-bg-warning',
            'Completed' => 'text-bg-success',
            'Rejected' => 'text-bg-secondary',
            'Needs Reassignment' => 'text-bg-danger',
            default => 'text-bg-warning',
          };
          $requestOptions = $teacherAdvisingAssignmentOptions[(int)$teacherRequest['course_id']]['eligible_teachers'] ?? [];
        ?>
        <article class="list-group-item py-3">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
              <strong><?= sanitize((string)$teacherRequest['course_code']) ?> — <?= sanitize((string)$teacherRequest['course_title']) ?></strong>
              <div class="small text-muted"><?= sanitize((string)$teacherRequest['intervention_type']) ?> · Requested <?= sanitize((string)$teacherRequest['requested_at']) ?></div>
            </div>
            <span class="badge <?= $requestStatusClass ?>"><?= sanitize($requestStatus) ?></span>
          </div>
          <div class="small mt-2">
            Assigned teacher: <strong><?= sanitize((string)($teacherRequest['assigned_teacher_name'] ?? 'Unassigned')) ?></strong>
            · Current grade: <?= sanitize((string)($teacherRequest['current_grade'] ?? 'Not recorded')) ?>
            · Grade at referral: <?= sanitize((string)($teacherRequest['grade_snapshot'] ?? '—')) ?>
            · Current GWA: <?= $gwa !== null ? number_format($gwa, 1) : '—' ?>
            · Current risk: <strong><?= sanitize($risk) ?></strong>
            · Risk at referral: <?= sanitize((string)$teacherRequest['risk_snapshot']) ?>
          </div>
          <p class="small mt-2 mb-1"><strong>Reason / instructions</strong><br><?= nl2br(sanitize((string)$teacherRequest['reason'])) ?></p>
          <?php if (!empty($teacherRequest['teacher_notes'])): ?>
          <p class="small mb-1"><strong>Teacher response / progress</strong><br><?= nl2br(sanitize((string)$teacherRequest['teacher_notes'])) ?></p>
          <?php endif; ?>
          <?php if (!empty($teacherRequest['recommendation'])): ?>
          <p class="small mb-1"><strong>Recommendation<?= (int)$teacherRequest['retake_recommended'] === 1 ? ' · Retake recommended' : '' ?></strong><br><?= nl2br(sanitize((string)$teacherRequest['recommendation'])) ?></p>
          <?php endif; ?>
          <?php if (!empty($teacherRequest['completed_at'])): ?>
          <div class="small text-success">Completed <?= sanitize((string)$teacherRequest['completed_at']) ?></div>
          <?php endif; ?>

          <?php if ($requestStatus !== 'Completed' && $requestOptions): ?>
          <?php
            $reassignChoices = array_values(array_filter(
                $requestOptions,
                static fn(array $option): bool => (int)$option['teacher_id'] !== (int)($teacherRequest['teacher_id'] ?? 0)
            ));
          ?>
          <?php if ($reassignChoices): ?>
          <details class="mt-2">
            <summary class="small text-primary">Reassign request</summary>
            <form method="post" action="index.php" class="row g-2 mt-1 align-items-end">
              <input type="hidden" name="action" value="reassign_teacher_advising_request">
              <input type="hidden" name="student_id" value="<?= (int)$student['student_id'] ?>">
              <input type="hidden" name="request_id" value="<?= (int)$teacherRequest['request_id'] ?>">
              <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
              <div class="col-md-4">
                <label class="form-label small" for="reassignTeacher-<?= (int)$teacherRequest['request_id'] ?>">Eligible teacher</label>
                <select class="form-select form-select-sm" id="reassignTeacher-<?= (int)$teacherRequest['request_id'] ?>" name="teacher_id" required>
                  <option value="">Select teacher</option>
                  <?php foreach ($reassignChoices as $option): ?>
                  <option value="<?= (int)$option['teacher_id'] ?>"><?= sanitize($option['name'] . ' (' . $option['employee_id'] . ')') ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label small" for="reassignReason-<?= (int)$teacherRequest['request_id'] ?>">Reason for reassignment</label>
                <input class="form-control form-control-sm" id="reassignReason-<?= (int)$teacherRequest['request_id'] ?>" name="reassignment_reason" maxlength="1000" required>
              </div>
              <div class="col-md-2"><button class="btn btn-sm btn-outline-primary" type="submit">Reassign</button></div>
            </form>
          </details>
          <?php endif; ?>
          <?php elseif ($requestStatus !== 'Completed' && in_array($requestStatus, ['Unassigned', 'Needs Reassignment'], true)): ?>
          <div class="small text-danger mt-2">No active teacher assignment is currently available for this subject. Assign a teacher to the subject before reassignment.</div>
          <?php endif; ?>

          <?php if (!empty($teacherRequest['history'])): ?>
          <details class="mt-2">
            <summary class="small text-muted">Request and teacher response history (<?= count($teacherRequest['history']) ?>)</summary>
            <ol class="small text-muted mt-2 mb-0">
              <?php foreach ($teacherRequest['history'] as $history): ?>
              <li>
                <?= sanitize((string)$history['created_at']) ?> · <?= sanitize((string)$history['actor_name']) ?>
                · <?= sanitize((string)$history['event_type']) ?>
                <?php if (!empty($history['previous_status']) || !empty($history['new_status'])): ?>
                · <?= sanitize((string)($history['previous_status'] ?? 'New')) ?> → <?= sanitize((string)($history['new_status'] ?? '—')) ?>
                <?php endif; ?>
                <?php if (!empty($history['previous_teacher_name']) || !empty($history['new_teacher_name'])): ?>
                · <?= sanitize((string)($history['previous_teacher_name'] ?: 'Unassigned')) ?> → <?= sanitize((string)($history['new_teacher_name'] ?: 'Unassigned')) ?>
                <?php endif; ?>
                <?php if (!empty($history['reassignment_reason'])): ?>
                · Reassignment reason: <?= sanitize((string)$history['reassignment_reason']) ?>
                <?php endif; ?>
                <?php if (!empty($history['notes'])): ?>
                <div><?= nl2br(sanitize((string)$history['notes'])) ?></div>
                <?php endif; ?>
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
      <div class="text-muted small">No teacher advising or retake referrals have been created for this student.</div>
      <?php endif; ?>
    </div>
  </section>

  <!-- IL: Ang form nagarekord sang bag-o nga intervention; ang list nagapakita sang history. -->
  <!-- EN: Record a new intervention here and review/update prior advising records below. -->
  <section class="card border-0 shadow-sm mb-4" aria-labelledby="advisingHistoryHeading">
    <div class="card-header bg-white"><h2 class="h5 mb-0" id="advisingHistoryHeading">Advising History</h2></div>
    <div class="card-body border-bottom bg-light">
      <h3 class="h6 fw-bold mb-3">Record New Advising Intervention</h3>
      <form method="POST" action="index.php" class="row g-3">
        <input type="hidden" name="action" value="record_advising">
        <input type="hidden" name="student_id" value="<?= (int)$student['student_id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">

        <div class="col-md-6">
          <label class="form-label small fw-semibold" for="newActionTaken">Agreed Action / Intervention Plan</label>
          <input type="text" class="form-control form-control-sm" id="newActionTaken" name="action_taken"
                 placeholder="e.g., Enrol in CSC 03 retake; limit load to 18 units" maxlength="2000" required>
        </div>

        <div class="col-md-3">
          <label class="form-label small fw-semibold" for="newAdvisingStatus">Intervention Status</label>
          <select class="form-select form-select-sm" id="newAdvisingStatus" name="status" required>
            <option value="OPEN">In Progress (OPEN)</option>
            <option value="FOLLOW_UP" selected>Follow-Up Needed</option>
            <option value="COMPLETED">Completed</option>
          </select>
        </div>

        <div class="col-md-3">
          <label class="form-label small fw-semibold" for="newFollowUpDate">Follow-Up Date</label>
          <input type="date" class="form-control form-control-sm" id="newFollowUpDate" name="follow_up_date"
                 min="<?= date('Y-m-d') ?>">
        </div>

        <div class="col-12">
          <label class="form-label small fw-semibold" for="newAdviserNotes">Discussion &amp; Intervention Notes</label>
          <textarea class="form-control form-control-sm" id="newAdviserNotes" name="adviser_notes" rows="2"
                    placeholder="Document student concerns, INC/DRP completion deadlines, or prerequisite blockers..."
                    maxlength="5000" required></textarea>
        </div>

        <div class="col-12 text-end">
          <button type="submit" class="btn btn-sm btn-primary">
            <i class="bi bi-journal-check me-1" aria-hidden="true"></i> Save Advising Intervention
          </button>
        </div>
      </form>
    </div>
    <?php if (!empty($advisingHistory)): ?>
    <div class="list-group list-group-flush">
      <?php foreach ($advisingHistory as $record): ?>
      <?php
        $statusLabels = ['OPEN' => 'In progress', 'FOLLOW_UP' => 'Follow-up needed', 'COMPLETED' => 'Completed'];
        $statusClasses = ['OPEN' => 'text-bg-secondary', 'FOLLOW_UP' => 'text-bg-warning', 'COMPLETED' => 'text-bg-success'];
        $recordStatus = (string)($record['status'] ?? 'OPEN');
        $followUpState = '';
        if (!empty($record['follow_up_date']) && $recordStatus !== 'COMPLETED') {
            if ($record['follow_up_date'] < date('Y-m-d')) $followUpState = 'Late';
            elseif ($record['follow_up_date'] === date('Y-m-d')) $followUpState = 'Due today';
            else $followUpState = 'Scheduled';
        }
      ?>
      <article class="list-group-item">
        <div class="d-flex flex-wrap justify-content-between gap-2">
          <strong><?= sanitize((string)$record['advising_date']) ?> — <?= sanitize((string)$record['adviser_name']) ?></strong>
          <span class="badge <?= $statusClasses[$recordStatus] ?? 'text-bg-secondary' ?>">
            <?= sanitize($statusLabels[$recordStatus] ?? $recordStatus) ?>
          </span>
        </div>
        <div class="small text-muted mt-1">
          Risk <?= sanitize((string)$record['risk_level']) ?> ·
          GWA <?= $record['gwa_snapshot'] !== null ? number_format((float)$record['gwa_snapshot'], 1) : '—' ?> ·
          Failed subjects <?= (int)$record['failed_count_snapshot'] ?>
          <?php if (!empty($record['follow_up_date'])): ?>
            · Follow-up <?= sanitize((string)$record['follow_up_date']) ?>
            <?php if ($followUpState !== ''): ?>
            <span class="badge <?= $followUpState === 'Late' ? 'text-bg-danger' : ($followUpState === 'Due today' ? 'text-bg-warning' : 'text-bg-light') ?>">
              <?= sanitize($followUpState) ?>
            </span>
            <?php endif; ?>
          <?php else: ?>
            · No follow-up date set
          <?php endif; ?>
        </div>
        <p class="small mt-2 mb-1"><strong>Suggested next steps at that time</strong><br><?= nl2br(sanitize((string)$record['recommendation_summary'])) ?></p>
        <p class="small mb-1"><strong>Agreed next step</strong><br><?= nl2br(sanitize((string)$record['action_taken'])) ?></p>
        <p class="small mb-0"><strong>Discussion notes</strong><br><?= nl2br(sanitize((string)$record['adviser_notes'])) ?></p>
        <form method="POST" action="index.php" class="row g-2 mt-2 align-items-end">
          <input type="hidden" name="action" value="update_advising_status">
          <input type="hidden" name="student_id" value="<?= (int)$student['student_id'] ?>">
          <input type="hidden" name="advising_id" value="<?= (int)$record['advising_id'] ?>">
          <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
          <div class="col-sm-4">
            <label class="form-label small" for="advisingStatus-<?= (int)$record['advising_id'] ?>">Session status</label>
            <select class="form-select form-select-sm" id="advisingStatus-<?= (int)$record['advising_id'] ?>" name="status" required>
              <?php foreach (['OPEN', 'FOLLOW_UP', 'COMPLETED'] as $statusOption): ?>
              <option value="<?= $statusOption ?>" <?= $recordStatus === $statusOption ? 'selected' : '' ?>>
                <?= sanitize($statusLabels[$statusOption]) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-4">
            <label class="form-label small" for="followUp-<?= (int)$record['advising_id'] ?>">Follow-up date</label>
            <input class="form-control form-control-sm" type="date" id="followUp-<?= (int)$record['advising_id'] ?>" name="follow_up_date" value="<?= sanitize((string)($record['follow_up_date'] ?? '')) ?>">
          </div>
          <div class="col-sm-4">
            <button type="submit" class="btn btn-sm btn-outline-primary">Save updates</button>
          </div>
        </form>
      </article>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="card-body text-muted">No advising sessions have been recorded for this student.</div>
    <?php endif; ?>
  </section>

  <!-- IL: Ipakita kon ano nga transfer credits ang pending ukon approved. -->
  <!-- EN: Display transfer-credit decisions and their equivalent curriculum courses. -->
  <!-- ── Transfer Credits Panel ───────────────────────────────────────────── -->
  <?php if (!empty($transferCredits)): ?>
  <?php
    $approvedTransferCount = count(array_filter(
        $transferCredits,
        static fn(array $credit): bool => ($credit['status'] ?? '') === 'APPROVED'
    ));
  ?>
  <div class="card border-0 shadow-sm mb-4 border-start border-4 border-info">
    <div class="card-header bg-info bg-opacity-10 py-2 d-flex align-items-center gap-2">
      <i class="bi bi-patch-check-fill text-info" aria-hidden="true"></i>
      <strong class="text-info">Transfer Credits</strong>
      <span class="badge bg-info ms-auto"><?= $approvedTransferCount ?> approved credit<?= $approvedTransferCount !== 1 ? 's' : '' ?></span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>External Subject (from previous school)</th>
              <th>Equivalent Here</th>
              <th class="text-center">Status</th>
              <th>Approved By</th>
              <th>Date</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($transferCredits as $tc): ?>
            <tr>
              <td class="text-muted fst-italic"><?= sanitize($tc['external_subject']) ?></td>
              <td>
                <strong class="text-primary"><?= sanitize($tc['course_code']) ?></strong>
                <div class="small text-muted"><?= sanitize($tc['equiv_title']) ?></div>
              </td>
              <td class="text-center">
                <?php if ($tc['status'] === 'APPROVED'): ?>
                  <span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>CREDITED</span>
                <?php elseif ($tc['status'] === 'PENDING'): ?>
                  <span class="badge bg-warning text-dark">PENDING</span>
                <?php else: ?>
                  <span class="badge bg-danger"><?= sanitize($tc['status']) ?></span>
                <?php endif; ?>
              </td>
              <td class="small"><?= sanitize($tc['credited_by'] ?? '—') ?></td>
              <td class="small text-muted">
                <?= sanitize(!empty($tc['date_approved']) ? date('M d, Y', strtotime((string)$tc['date_approved'])) : '—') ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Action Buttons ────────────────────────────────────────────────────── -->
  <div class="mb-4 d-flex gap-2 flex-wrap">
  <a href="index.php?page=export&id=<?= (int)$student['student_id'] ?>"
    class="btn btn-danger"
    target="_blank"
    title="Open HTML audit report">
    <i class="bi bi-file-earmark-text-fill" aria-hidden="true"></i>
    Open HTML Report
  </a>
  <!-- <a href="index.php?page=advising&id=<?= (int)$student['student_id'] ?>"
      class="btn btn-outline-secondary">
      <i class="bi bi-journal-text" aria-hidden="true"></i> Edit Grades
    </a> -->
    <!-- <a href="index.php?page=transfer&id=<?= (int)$student['student_id'] ?>"
      class="btn btn-outline-info">
      <i class="bi bi-patch-plus" aria-hidden="true"></i> Transfer Credits
    </a>  -->
    <a href="index.php?page=students" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Students
    </a>
  </div>

  <!-- ── Status Legend ─────────────────────────────────────────────────────── -->
  <div class="d-flex flex-wrap gap-2 mb-3 align-items-center" role="note" aria-label="Status legend">
    <span class="text-muted small">Legend:</span>
    <span class="badge-status status-passed">✓ PASSED</span>
    <span class="badge-status status-eligible">→ ELIGIBLE</span>
    <span class="badge-status status-eligible" style="opacity:0.7">→ ELIGIBLE <small class="text-warning">(prereqs needed)</small></span>
    <span class="badge-status status-failed">✗ FAILED</span>
    <!-- <span class="badge-status status-inc">⚠ INC</span>
   // <span class="badge-status status-dropped">↩ DROPPED</span>
   //---< <span class="badge bg-info text-dark">★ CREDITED</span> -->
    <span class="text-muted small ms-2">⚡ = Choke-point subject</span>
  </div>

  <!-- IL: Igrupo ang courses kada year/semester kag ipakita ang grade/prerequisite status. -->
  <!-- EN: Group courses by year/semester and render their grades and prerequisite statuses. -->
  <!-- ── Audit Grid: Year / Semester ───────────────────────────────────────── -->
  <?php foreach ($grouped as $yr => $sems): ?>
    <?php foreach ($sems as $sm => $coursesInSem): ?>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header audit-section-header">
        <strong><?= $yearLabels[$yr] ?? "Year {$yr}" ?></strong>
        — <?= $semLabels[$sm] ?? "Semester {$sm}" ?>
        <span class="badge bg-secondary ms-2"><?= count($coursesInSem) ?> courses</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0 audit-table">
            <thead class="table-light">
              <tr>
                <th>Course Code</th><th>Course Title</th>
                <th class="text-center">Year</th><th class="text-center">Semester</th>
                <th class="text-center">Units</th><th class="text-center">Grade</th>
                <th class="text-center">GPE</th><th>Status</th><th>Prerequisites</th><th>Remarks</th><th>Teacher advising</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($coursesInSem as $course):
                $st      = $course['status'];
                $cid     = (int)$course['course_id'];
                $gradeRow = $rawGrades[$cid] ?? null;
                $rawG    = $gradeRow ? $gradeRow['raw_grade'] : null;
                $gpe     = $gradeRow ? $gradeRow['gpe']       : null;
                $gText   = $gradeRow ? $gradeRow['grade_text'] : null;
                $isCredited = ($gText === 'CREDITED');

                // Grade display
                $gradeDisp = $rawG !== null ? (string)$rawG : ($gText ?? '—');
                // GPE display
                $gpeDisp   = $gpe !== null ? number_format((float)$gpe, 1) : ($gText ?? '—');

                // Remarks: include prerequisite requirements that remain unmet.
                if ($gText === 'INC')          $remarksDisp = 'INC';
                elseif ($gText === 'DRP')      $remarksDisp = 'DRP';
                elseif ($gText === 'CREDITED') $remarksDisp = 'CREDITED';
                elseif ($rawG !== null)        $remarksDisp = ($rawG >= MIN_PASSING_RAW) ? 'PASSED' : 'FAILED';
                elseif ($st === STATUS_ELIGIBLE && !empty($course['unmet_prerequisites']))
                                              $remarksDisp = 'ELIGIBLE_WITH_UNMET_PREREQUISITES';
                elseif ($st === STATUS_ELIGIBLE) $remarksDisp = 'ELIGIBLE';
                else                           $remarksDisp = '—';

                // Row highlight: credit rows get subtle tint
                $rowClass = $isCredited ? 'table-info' : '';
              ?>
              <tr class="audit-row status-row-<?= strtolower($st) ?> <?= $rowClass ?>">
                <td>
                  <?php if ($course['is_choke']): ?>
                    <span class="choke-badge" title="Choke-point subject" aria-label="Choke-point">⚡</span>
                  <?php endif; ?>
                  <?php if ($isCredited): ?>
                    <span title="Transfer credit" style="font-size:0.85em">★</span>
                  <?php endif; ?>
                  <span class="fw-bold text-primary"><?= sanitize($course['course_code']) ?></span>
                </td>
                <td><?= sanitize($course['title']) ?></td>
                <td class="text-center"><?= (int)$course['year_level'] ?></td>
                <td class="text-center"><?= (int)$course['semester'] ?></td>
                <td class="text-center"><?= (int)$course['units'] ?></td>
                <td class="text-center fw-bold">
                  <?= $isCredited ? '<span class="text-info">—</span>' : sanitize($gradeDisp) ?>
                </td>
                <td class="text-center fw-semibold text-secondary">
                  <?= $isCredited ? '<span class="text-info">—</span>' : sanitize($gpeDisp) ?>
                </td>
                <td><?= sanitize($isCredited ? 'CREDITED' : $st) ?></td>
                <td><?= sanitize(implode(', ', $course['prerequisites'] ?? []) ?: '—') ?></td>
                <td class="text-center">
                  <?php if ($remarksDisp === 'PASSED'): ?>
                    <span class="badge-status status-passed">✓ PASSED</span>

                  <?php elseif ($remarksDisp === 'CREDITED'): ?>
                    <!-- Transfer credit: shown as CREDITED badge + original subject name -->
                    <span class="badge bg-info text-dark">★ CREDITED</span>

                  <?php elseif ($remarksDisp === 'FAILED'): ?>
                    <span class="badge-status status-failed">✗ FAILED</span>

                  <?php elseif ($remarksDisp === 'INC'): ?>
                    <span class="badge-status status-inc">⚠ INC</span>

                  <?php elseif ($remarksDisp === 'DRP'): ?>
                    <span class="badge-status status-dropped">↩ DRP</span>

                  <?php elseif ($remarksDisp === 'ELIGIBLE_WITH_UNMET_PREREQUISITES'): ?>
                    <div>
                      <span class="badge-status status-eligible">→ ELIGIBLE</span>
                      <div class="mt-1 small text-warning fw-semibold" title="Prerequisites not yet passed">
                        Needs: <?= sanitize(implode(', ', $course['unmet_prerequisites'])) ?>
                      </div>
                    </div>

                  <?php elseif ($remarksDisp === 'ELIGIBLE'): ?>
                    <span class="badge-status status-eligible">→ ELIGIBLE</span>

                  <?php else: ?>
                    <span class="badge-status status-pending">— Pending</span>
                  <?php endif; ?>
                </td>
                <td class="small">
                  <?php if (!empty($teacherAdvisingByCourse[$cid])): ?>
                    <a href="#teacherAdvisingHeading" class="text-decoration-none">
                      <?= count($teacherAdvisingByCourse[$cid]) ?> request<?= count($teacherAdvisingByCourse[$cid]) !== 1 ? 's' : '' ?>
                    </a>
                    <?php foreach ($teacherAdvisingByCourse[$cid] as $courseRequest): ?>
                    <div class="mt-1">
                      <?php
                        $courseRequestStatus = (string)($courseRequest['display_status'] ?? $courseRequest['status']);
                        $courseRequestClass = match ($courseRequestStatus) {
                          'Completed' => 'text-bg-success',
                          'Pending', 'Accepted' => 'text-bg-primary',
                          'In Progress' => 'text-bg-warning',
                          'Rejected' => 'text-bg-secondary',
                          'Needs Reassignment', 'Unassigned' => 'text-bg-danger',
                          default => 'text-bg-secondary',
                        };
                      ?>
                      <span class="badge <?= $courseRequestClass ?>"><?= sanitize($courseRequestStatus) ?></span>
                    </div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <?php
              $semUnits = array_sum(array_column($coursesInSem, 'units'));
            ?>
            <tfoot class="table-light">
              <tr>
                <td colspan="4" class="text-end text-muted small fw-semibold py-2">Semester Total:</td>
                <td class="text-center fw-bold"><?= $semUnits ?></td>
                <td colspan="6"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <!-- ── GWA Summary Row ─────────────────────────────────────────────────── -->
  <div class="card border-0 shadow-sm mt-2 mb-4">
    <div class="card-body py-3">
      <div class="d-flex flex-wrap gap-4 align-items-center justify-content-center">
        <div class="text-center">
          <div class="fw-bold fs-4 <?= $gwa && $gwa > 3.0 ? 'text-danger' : 'text-primary' ?>">
            <?= $gwaDisp ?>
          </div>
          <div class="text-muted small">GWA (GPE)</div>
        </div>
        <div class="text-center">
          <div class="fw-bold fs-4 text-success"><?= (int)$summary['passed_units'] ?></div>
          <div class="text-muted small">Units Earned</div>
        </div>
        <?php if (!empty($transferCredits)): ?>
        <div class="text-center">
          <div class="fw-bold fs-4 text-info"><?= $approvedTransferCount ?></div>
          <div class="text-muted small">Approved Credits</div>
        </div>
        <?php endif; ?>
        <div class="text-center">
          <div class="fw-bold fs-5"><?= sanitize($standing) ?></div>
          <div class="text-muted small">Academic Standing</div>
        </div>
      </div>
    </div>
  </div>

  <!-- ── Grading Scale Reference ────────────────────────────────────────── -->
  <div class="grade-scale-banner mb-4" role="note">
    <i class="bi bi-info-circle-fill me-1"></i>
    <strong>Official Grading Scale:</strong>
    100=1.0 · 99=1.1 · 98=1.2 · 97=1.3 · 96=1.4 · 95=1.5 · 94=1.6 · 93=1.7 ·
    92=1.8 · 91=1.9 · 90=2.0 · 89=2.1 · 88=2.2 · 87=2.3 · 86=2.4 · 85=2.5 ·
    84=2.6 · 83=2.7 · 82=2.8 · 81=2.9 · 80=3.0 · 79=3.1 · 78=3.2 · 77=3.3 ·
    76=3.4 · 75=3.5 · <strong class="text-danger">74 &amp; below = 5.0 (FAILED)</strong>
  </div>

  <?php
  $content = ob_get_clean();
  include APP_ROOT . '/views/layout.php';
