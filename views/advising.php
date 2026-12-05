<?php
// PRESENTATION: Academic-advising workspace.
// Combines the selected student's audit, risk result, recommendation list,
// prior records, and advising form before submission back to index.php.
// BUTTON FLOW:
// - Save advising record -> record_advising -> RulesEngine snapshot -> advising_records INSERT.
// ILONGGO: 1) Kuhaon ang summary kag kalkulahon ang risk. 2) Ipakita ang student
// details kag tabs para sa year/semester. 3) Ilista ang grades kag status kada course.
// 4) I-total ang units kag ipakita ang unit-cap warning kon nalab-ot ang limit.
// ENGLISH: Prepare summary/risk, render student details and term tabs, display each
// course grade/status, then show the term unit total and any cap warning.
/**
 * views/advising.php
 * -------------------
 * Read-only advising record — Silay Institute 100-point grading system
 * BSCS Academic Advising System v8.0
 *
 * DISPLAY FORMAT: Grade | GPE | Units | Remarks (matching official grade report)
 * Tabs: Year 1-4, Sem 1-2
 */

defined('APP_ROOT') or die('Direct access not permitted.');
$hideSidebar  = true;
$page_title = 'Academic Advising — ' . ($student['full_name'] ?? '');
$gwa        = $summary['gwa'] ?? null;
$gwaDisp    = $gwa !== null ? number_format($gwa, 1) : '—';
$failedCount = (int)($summary['failed'] ?? 0);
$semesterFailedCount = (int)($summary['term_failed'] ?? 0);
$risk       = RulesEngine::classifyRisk($gwa, $failedCount, $year);
$standing   = RulesEngine::getAssessmentStanding(
    $gwa,
    $year,
    $failedCount,
    (bool)($summary['has_low_mark'] ?? false)
);
$status     = RulesEngine::assessmentStatus(
    $year,
    $failedCount,
    $risk,
    (bool)($summary['has_low_mark'] ?? false)
);

ob_start(); ?>

<!-- IL: Una ipakita ang student identity, standing, GWA, units, kag failed count. -->
<!-- EN: The summary bar gives advisers the student's identity and current metrics. -->
<!-- ── Student Summary Bar ─────────────────────────────────────────────── -->
<div class="mb-4 d-flex justify-content-end">
  <a href="index.php?page=students" class="btn btn-outline-secondary">
    <i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Students
  </a>
</div>

<div class="info-bar mb-4" role="region" aria-label="Student information">
  <div class="info-item">
    <div class="info-label">Student</div>
    <div class="info-value fw-bold"><?= sanitize($student['full_name']) ?></div>
  </div>
  <div class="info-item">
    <div class="info-label">Student No.</div>
    <div class="info-value"><code><?= sanitize($student['student_no']) ?></code></div>
  </div>
  <div class="info-item">
    <div class="info-label">Year / Section</div>
    <div class="info-value">
      Year <?= (int)$student['year_level'] ?>
      <?php if ($student['section']): ?>
        &nbsp;·&nbsp; <?= sanitize($student['section']) ?>
      <?php endif; ?>
    </div>
  </div>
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
    <div class="info-label">Failed This Semester</div>
    <div class="info-value <?= $semesterFailedCount > 0 ? 'text-danger' : 'text-success' ?> fw-bold"><?= $semesterFailedCount ?></div>
  </div>
  <div class="info-item ms-auto">
    <div class="d-flex gap-2 flex-wrap justify-content-end">
      <?php if (!empty($student['is_transferee'])): ?>
      <a href="index.php?page=transfer&id=<?= (int)$student['student_id'] ?>"
         class="btn btn-outline-info btn-sm">
        <i class="bi bi-pencil-square" aria-hidden="true"></i> Edit Transfer Subjects
      </a>
      <?php endif; ?>
      <a href="index.php?page=audit&id=<?= (int)$student['student_id'] ?>"
         class="btn btn-warning btn-sm">
        <i class="bi bi-search" aria-hidden="true"></i> Run Audit / Export Report
      </a>
    </div>
  </div>
</div>

<!-- IL: Ipakita ang risk message suno sa standing kag risk nga ginbalik sang controller. -->
<!-- EN: Select the most specific academic-risk message before rendering term courses. -->
<?php if ($status === 'Needs Back Subject / Summer Class'): ?>
<div class="alert alert-warning mb-4" role="alert">
  <strong><?= sanitize($risk) ?> RISK — Back Subject / Summer Class Review.</strong>
  <?= $failedCount ?> failed subject<?= $failedCount === 1 ? '' : 's' ?> recorded for this semester.
</div>
<?php elseif ($risk === 'HIGH'): ?>
<div class="alert alert-danger mb-4" role="alert">
  <strong>HIGH RISK.</strong>
  <?php if ((int)$year === 4): ?>
  At least 1 failed subject in Year 4 or a GWA of at least
  <?= number_format(HIGH_RISK_GWA_THRESHOLD, 2) ?> triggered the HIGH risk classification.
  <?php else: ?>
  At least <?= HIGH_RISK_FAILED_THRESHOLD ?> failed subjects or a GWA of at least
  <?= number_format(HIGH_RISK_GWA_THRESHOLD, 2) ?> triggered the HIGH risk classification.
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- IL: Ang tabs nagapili sang curriculum year kag semester nga ipakita sa ubos. -->
<!-- EN: These tabs select the year/semester whose curriculum rows are displayed. -->
<!-- ── Year / Semester Tab Navigation ─────────────────────────────────── -->
<div class="card border-0 shadow-sm">
  <div class="card-header bg-white border-0 pt-3 pb-0">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-0">
      <nav aria-label="Year and Semester navigation">
        <ul class="nav nav-tabs flex-wrap" role="tablist">
          <?php for ($y = 1; $y <= 4; $y++): ?>
            <?php for ($s = 1; $s <= 2; $s++): ?>
            <li class="nav-item" role="none">
              <a class="nav-link <?= ($year == $y && $sem == $s) ? 'active' : '' ?>"
                 href="index.php?page=advising&id=<?= (int)$student['student_id'] ?>&year=<?= $y ?>&sem=<?= $s ?>"
                 role="tab"
                 <?= ($year == $y && $sem == $s) ? 'aria-selected="true"' : 'aria-selected="false"' ?>>
                Y<?= $y ?>S<?= $s ?>
              </a>
            </li>
            <?php endfor; ?>
          <?php endfor; ?>
        </ul>
      </nav>
    </div>
  </div>

  <div class="card-body p-4">
    <div class="d-flex align-items-center mb-3 gap-2">
      <h6 class="section-label mb-0">
        <?= $year == 1 ? '1st' : ($year == 2 ? '2nd' : ($year == 3 ? '3rd' : '4th')) ?> Year —
        <?= $sem == 1 ? 'First' : 'Second' ?> Semester
      </h6>
      <?php if ($courses): ?>
      <span class="badge bg-secondary"><?= count($courses) ?> courses</span>
      <?php endif; ?>
    </div>

    <!-- Grade scale reference banner -->
    <div class="grade-scale-banner mb-3" role="note" aria-label="Grading scale reference">
      <i class="bi bi-info-circle-fill me-1"></i>
      <strong>Grading Scale (Silay Institute):</strong>
      100=1.0 &nbsp;·&nbsp; 99=1.1 &nbsp;·&nbsp; 98=1.2 &nbsp;·&nbsp; 95=1.5 &nbsp;·&nbsp;
      91=1.9 &nbsp;·&nbsp; 90=2.0 &nbsp;·&nbsp; 85=2.5 &nbsp;·&nbsp; 80=3.0 &nbsp;·&nbsp;
      75=3.5 &nbsp;·&nbsp; <span class="text-danger fw-bold">74 &amp; below = 5.0 (FAILED)</span>
      &nbsp;·&nbsp; <strong>INC</strong> = Incomplete &nbsp;·&nbsp; <strong>DRP</strong> = Dropped
    </div>

    <?php if ($courses): ?>
    <div class="alert alert-info py-2" role="note">
      Grades are read-only here. Assigned teachers submit grades through the Teacher Portal; use the audit for advising recommendations.
    </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle grade-table">
          <thead class="table-dark">
            <tr>
              <th style="width:110px">Code</th>
              <th>Subject Title</th>
              <th style="width:60px" class="text-center">Units</th>
              <th style="width:130px" class="text-center">Grade<div class="text-muted" style="font-size:10px;font-weight:400">(Teacher-submitted)</div></th>
              <th style="width:70px" class="text-center">GPE</th>
              <th style="width:110px" class="text-center">Remarks</th>
            </tr>
          </thead>
          <tbody>
            <?php
            // IL: Para sa kada kurso, i-compute ang row color, grade text, GPE, kag remarks.
            // EN: For each course, derive its row styling, display grade, GPE, and remarks.
            $totalUnits = 0;
            foreach ($courses as $course):
              $cid    = (int)$course['course_id'];
              $g      = $grades[$cid] ?? null;
              $rawG   = isset($g['raw_grade']) ? (int)$g['raw_grade'] : null;
              $gpe    = isset($g['gpe'])       ? (float)$g['gpe']    : null;
              $gt     = $g['grade_text'] ?? null;
              $passed = $g && (bool)(int)($g['is_passed'] ?? 0);
              $totalUnits += (int)$course['units'];

              // Row highlight
              $rowClass = '';
              if ($gt === 'INC' || $gt === 'DRP') {
                  $rowClass = 'table-warning-subtle';
              } elseif ($rawG !== null && $rawG < MIN_PASSING_RAW) {
                  $rowClass = 'table-danger-subtle';
              } elseif ($passed) {
                  $rowClass = 'table-success-subtle';
              }

              // Grade value shown in the read-only row.
              $displayed = $gt ?? ($rawG !== null ? (string)$rawG : '');

              // GPE display
              $gpeDisplay = $gt ?? ($gpe !== null ? number_format($gpe, 1) : '—');

              // Remarks
              if ($gt === 'INC')  $remarks = 'INC';
              elseif ($gt === 'DRP') $remarks = 'DRP';
              elseif ($rawG !== null) $remarks = $passed ? 'PASSED' : 'FAILED';
              else $remarks = '—';
            ?>
            <tr class="<?= $rowClass ?>" data-course-id="<?= $cid ?>">
              <td>
                <?php if (in_array($course['course_code'], CHOKE_POINTS, true)): ?>
                  <span class="choke-badge" title="Critical prerequisite subject" aria-label="Choke-point">⚡</span>
                <?php endif; ?>
                <span class="badge bg-primary-subtle text-primary-emphasis fw-semibold">
                  <?= sanitize($course['course_code']) ?>
                </span>
              </td>
              <td class="fw-semibold"><?= sanitize($course['title']) ?></td>
              <td class="text-center"><?= (int)$course['units'] ?></td>
              <td class="text-center">
                <span class="fw-semibold <?= ($rawG !== null && $rawG < MIN_PASSING_RAW) ? 'text-danger' : ($passed ? 'text-success' : '') ?>">
                  <?= sanitize($displayed !== '' ? $displayed : '—') ?>
                </span>
              </td>
              <td class="text-center fw-bold gpe-display" id="gpe_<?= $cid ?>">
                <?= sanitize($gpeDisplay) ?>
              </td>
              <td class="text-center">
                <?php if ($gt === 'INC'): ?>
                  <span class="badge-status status-inc">⚠ INC</span>
                <?php elseif ($gt === 'DRP'): ?>
                  <span class="badge-status status-dropped">↩ DRP</span>
                <?php elseif ($passed): ?>
                  <span class="badge-status status-passed">✓ PASSED</span>
                <?php elseif ($rawG !== null): ?>
                  <span class="badge-status status-failed">✗ FAILED</span>
                <?php else: ?>
                  <span class="badge-status status-pending">— Pending</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <?php $termUnitCheck = RulesEngine::evaluateUnitLoad($courses, $risk, (int)$year); ?>
            <tr class="<?= $termUnitCheck['is_overloaded'] ? 'table-danger' : 'table-light' ?>">
              <td colspan="2" class="text-end fw-semibold text-muted small py-2">
                Total Units (Cap: <?= $termUnitCheck['max_allowed'] ?>):
              </td>
              <td class="text-center fw-bold <?= $termUnitCheck['is_overloaded'] ? 'text-danger' : '' ?>">
                <?= $totalUnits ?>
              </td>
              <td colspan="3" class="small <?= $termUnitCheck['is_overloaded'] ? 'text-danger fw-bold' : 'text-muted' ?>">
                <?= sanitize($termUnitCheck['message']) ?>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>

      <!-- Actions -->
      <div class="d-flex gap-2 mt-3 flex-wrap align-items-center">
        <a href="index.php?page=audit&id=<?= (int)$student['student_id'] ?>"
           class="btn btn-outline-warning ms-auto">
          <i class="bi bi-clipboard2-check" aria-hidden="true"></i> View Academic Advising Audit
        </a>
      </div>
    <?php else: ?>
    <div class="empty-state">
      <div class="empty-icon"><i class="bi bi-journal" aria-hidden="true"></i></div>
      <p class="empty-text">No courses defined for Year <?= $year ?>, Semester <?= $sem ?>.</p>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
