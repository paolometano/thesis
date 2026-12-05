<?php
// PRESENTATION: BSCS curriculum browser.
// Receives grouped curriculum courses and prerequisite text for display.
/**
 * views/curriculum.php
 * ----------------------
 * Curriculum Browser — Silay Institute BSCS Amended Curriculum
 * Shows full 4-year course plan with Lec/Lab/Units columns.
 * BSCS Academic Advising System v8.0
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$programLabel = 'Bachelor of Science in Computer Science';
$page_title = 'BSCS Curriculum';
$yearLabels = [1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year'];
$semLabels  = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Summer'];

ob_start(); ?>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
  <div>
    <h5 class="mb-1 fw-bold"><?= sanitize($programLabel) ?></h5>
    <p class="text-muted mb-0 small">Silay Institute, Inc. — Amended Curriculum</p>
  </div>
  <span class="badge bg-primary fs-6">Total: <?= $totalUnits ?> Units</span>
</div>

<?php if (empty($courses)): ?>
  <div class="alert alert-info d-flex align-items-center gap-2 mb-0">
    <i class="bi bi-info-circle" aria-hidden="true"></i>
    <span>No curriculum has been set up for <?= sanitize($programLabel) ?> yet.</span>
  </div>
<?php endif; ?>

<?php foreach ($grouped as $yr => $sems): ?>
  <?php foreach ($sems as $sm => $coursesInSem): ?>
  <?php
    $semUnits = array_sum(array_column($coursesInSem, 'units'));
    $semLabel = $semLabels[$sm] ?? "Semester {$sm}";
    $yrLabel  = $yearLabels[$yr] ?? "Year {$yr}";
  ?>
  <div class="card border-0 shadow-sm mb-3">
    <div class="card-header curriculum-section-header d-flex justify-content-between align-items-center">
      <span>
        <strong><?= $yrLabel ?></strong>
        <span class="mx-2 text-muted">—</span>
        <?= $semLabel ?>
      </span>
      <span class="badge bg-white text-primary border border-primary">
        <?= count($coursesInSem) ?> courses · <?= $semUnits ?> units
      </span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th style="width:110px">Course Code</th>
              <th>Descriptive Title</th>
              <th class="text-center" style="width:50px">Lec</th>
              <th class="text-center" style="width:50px">Lab</th>
              <th class="text-center" style="width:55px">Units</th>
              <th style="width:160px">Pre-Requisite</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($coursesInSem as $course): ?>
            <tr>
              <td>
                <?php if (in_array($course['course_code'], CHOKE_POINTS, true)): ?>
                  <span class="choke-badge" title="Choke-point subject">⚡</span>
                <?php endif; ?>
                <span class="fw-bold text-primary"><?= sanitize($course['course_code']) ?></span>
              </td>
              <td class="fw-semibold"><?= sanitize($course['title']) ?></td>
              <td class="text-center text-muted"><?= (int)($course['lec'] ?? 3) ?></td>
              <td class="text-center text-muted"><?= (int)($course['lab'] ?? 0) ?></td>
              <td class="text-center fw-bold"><?= (int)$course['units'] ?></td>
              <td class="text-muted small"><?= sanitize($course['prereq_text'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-light">
            <tr>
              <td colspan="4" class="text-end text-muted small fw-semibold py-2">Total Units:</td>
              <td class="text-center fw-bold"><?= $semUnits ?></td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
<?php endforeach; ?>

<!-- Curriculum Summary Table -->
<div class="card border-0 shadow-sm mt-3">
  <div class="card-header fw-bold">Curriculum Summary</div>
  <div class="card-body p-0">
    <table class="table table-sm mb-0">
      <thead class="table-light">
        <tr>
          <th>Year</th>
          <th class="text-center">1st Sem</th>
          <th class="text-center">2nd Sem</th>
          <th class="text-center">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $grandTotal = 0;
        for ($yr = 1; $yr <= 4; $yr++):
          $s1 = array_sum(array_column($grouped[$yr][1] ?? [], 'units'));
          $s2 = array_sum(array_column($grouped[$yr][2] ?? [], 'units'));
          $yt = $s1 + $s2;
          $grandTotal += $yt;
        ?>
        <tr>
          <td><?= $yearLabels[$yr] ?></td>
          <td class="text-center"><?= $s1 ?: '—' ?></td>
          <td class="text-center"><?= $s2 ?: '—' ?></td>
          <td class="text-center fw-bold"><?= $yt ?: '—' ?></td>
        </tr>
        <?php endfor; ?>
      </tbody>
      <tfoot class="table-dark">
        <tr>
          <td class="fw-bold">TOTAL</td>
          <td colspan="2"></td>
          <td class="text-center fw-bold"><?= $grandTotal ?></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<p class="text-muted small mt-3">
  <span class="choke-badge">⚡</span> = Choke-point subject (prerequisite for advanced courses).
  Grading scale: 100=1.0 to 75=3.5. Below 75 = 5.0 (FAILED). Passing grade = 75.
</p>

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
