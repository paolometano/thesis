<?php
// PRESENTATION: Academic report view.
// Receives aggregated report data from index.php and renders printable summaries.
// ILONGGO NGA AGOS: I-check ang report arrays -> tipunon ang risk counts kag filter
// options -> ipakita ang buod -> i-render ang report kada estudyante para sa print/view.
// ENGLISH: Validate report inputs, calculate risk/filter summaries, then render the
// overview and each student's printable academic report.
/**
 * views/reports.php
 * ------------------
 * BSCS Academic Advising System v7.0 — Academic Reports View
 *
 * PURPOSE: Displays risk classification summary and per-student academic
 *          report cards for all enrolled students.
 *
 * CHANGES v7.0:
 *  - FIX: Removed inline <script> block containing filterReports() and
 *    filterByRisk(). Both functions are now in assets/js/main.js.
 *  - FIX: Removed onkeyup="filterReports()" attribute — replaced with
 *    event listener in initReportsFilter() in main.js.
 *  - FIX: Removed inline <style> block — risk badge styles are already
 *    in assets/css/style.css (.risk-high, .risk-medium, .risk-low).
 *  - FIX: Stat cards now use data-risk-filter attribute instead of
 *    onclick="filterByRisk(...)" so main.js can attach listeners cleanly.
 *  - FIX: .clickable-stat styles already in style.css — inline removed.
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$page_title = 'Academic Reports';

// IL: Siguruhon nga arrays ang report data antes gamiton sang filters kag template.
// EN: Normalize optional controller data before filtering or rendering the report.
if (!isset($reportData) || !is_array($reportData)) {
  $reportData = [];
}
if (!isset($students) || !is_array($students)) {
  $students = [];
}

// IL: Iihap ang HIGH/MEDIUM/LOW risk kag academic standing para sa summary cards.
// EN: Count risk tiers and academic-standing labels for the report summary.
$highRiskArr = array_filter($reportData, fn($r) => ($r['risk'] ?? null) === 'HIGH');
$highRisk    = count($highRiskArr);
$medRisk     = count(array_filter($reportData, fn($r) => ($r['risk'] ?? null) === 'MEDIUM'));
$lowRisk     = count(array_filter($reportData, fn($r) => ($r['risk'] ?? null) === 'LOW'));
$atRiskCount = count(array_filter($reportData, fn($r) => ($r['status'] ?? null) === 'At Risk'));
$reportYears = [];
$reportSections = [];
foreach ($students as $studentRow) {
    $reportYears[(int)($studentRow['year_level'] ?? 0)] = true;
    $reportSections[(string)($studentRow['section'] ?? 'Unassigned')] = true;
}
ksort($reportYears);
uksort($reportSections, 'strnatcasecmp');

// IL: Ihanda ang output buffer agod ipasa ang nahuman nga report sa shared layout.
// EN: Buffer the report markup so the shared layout can render it consistently.
ob_start(); ?>

<div class="row align-items-end mb-4 g-3">
    <div class="col-lg-5">
        <p class="text-muted mb-0">Rule-based risk classification and prerequisite bottleneck summary for all enrolled students.</p>
    </div>
    <div class="col-lg-7">
        <div class="input-group shadow-sm">
            <span class="input-group-text bg-white border-end-0">
                <i class="bi bi-search text-muted"></i>
            </span>
            <input type="search" id="reportSearch" class="form-control border-start-0"
                   placeholder="Search by name or student number"
                   aria-label="Search students by name or student number">
        </div>
    </div>
    <div class="col-sm-4 col-lg-2">
        <label class="form-label small fw-semibold" for="reportYearFilter">Year</label>
        <select class="form-select" id="reportYearFilter">
            <option value="">All years</option>
            <?php foreach (array_keys($reportYears) as $yearOption): ?>
            <option value="<?= (int)$yearOption ?>">Year <?= (int)$yearOption ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-4 col-lg-3">
        <label class="form-label small fw-semibold" for="reportSectionFilter">Section</label>
        <select class="form-select" id="reportSectionFilter">
            <option value="">All sections</option>
            <?php foreach (array_keys($reportSections) as $sectionOption): ?>
            <option value="<?= sanitize(mb_strtolower($sectionOption, 'UTF-8')) ?>"><?= sanitize($sectionOption) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-4 col-lg-3">
        <label class="form-label small fw-semibold" for="reportRiskFilter">Risk level</label>
        <select class="form-select" id="reportRiskFilter">
            <option value="">All risk levels</option>
            <option value="HIGH">High risk</option>
            <option value="MEDIUM">Medium risk</option>
            <option value="LOW">Low risk</option>
        </select>
    </div>
</div>

<?php if ($highRisk > 0): ?>
<div class="alert alert-danger border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
    <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
    <div>
        <strong>Attention Required:</strong> There are <strong><?= $highRisk ?></strong> students identified as High Risk. 
        <button class="btn btn-sm btn-danger ms-2" data-risk-filter="HIGH">View Priority List</button>
    </div>
</div>
<?php endif; ?>

<!-- IL: Ipakita ang risk cards kag report rows kon may report data. -->
<!-- EN: Render summary cards and student report cards only when records are available. -->
<?php if ($reportData): ?>
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="stat-card text-center clickable-stat" data-risk-filter="HIGH" role="button" tabindex="0" aria-label="Filter by High Risk">
        <div class="stat-value text-danger"><?= $highRisk ?></div>
        <div class="stat-label">🔴 High Risk</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-card text-center clickable-stat" data-risk-filter="MEDIUM" role="button" tabindex="0" aria-label="Filter by Medium Risk">
        <div class="stat-value text-warning"><?= $medRisk ?></div>
        <div class="stat-label">🟡 Medium Risk</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-card text-center clickable-stat" data-risk-filter="LOW" role="button" tabindex="0" aria-label="Filter by Low Risk">
        <div class="stat-value text-success"><?= $lowRisk ?></div>
        <div class="stat-label">🟢 Low Risk</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-card text-center">
        <div class="stat-value text-danger"><?= $atRiskCount ?></div>
        <div class="stat-label">At Risk (grade 74 or below)</div>
      </div>
    </div>
  </div>

  <div id="reportContainer">
  <?php foreach ($reportData as $item):
    $s = $item['student']; ?>

  <div class="card border-0 mb-4 report-item" 
       data-name="<?= sanitize(mb_strtolower($s['full_name'], 'UTF-8')) ?>"
       data-id="<?= sanitize(mb_strtolower($s['student_no'], 'UTF-8')) ?>"
       data-year="<?= (int)$s['year_level'] ?>"
       data-section="<?= sanitize(mb_strtolower($s['section'] ?: 'Unassigned', 'UTF-8')) ?>"
       data-risk="<?= sanitize($item['risk']) ?>">
    <div class="card-header d-flex justify-content-between align-items-center report-card-header flex-wrap gap-2">
      <div>
        <span class="fw-bold fs-6"><?= sanitize($s['full_name']) ?></span>
        <code class="text-muted ms-2 small"><?= sanitize($s['student_no']) ?></code>
        <span class="badge bg-secondary ms-1">Year <?= (int)$s['year_level'] ?></span>
      </div>
      <div class="risk-badge risk-<?= strtolower($item['risk']) ?> fw-bold">
        <?= $item['risk'] === 'HIGH' ? '🔴' : ($item['risk'] === 'MEDIUM' ? '🟡' : '🟢') ?>
        <?= $item['risk'] ?> RISK
      </div>
      <?php if (($item['status'] ?? '') === 'Needs Back Subject / Summer Class'): ?>
      <span class="badge bg-warning text-dark" role="status">Needs Back Subject / Summer Class</span>
      <?php elseif (($item['status'] ?? '') === 'At Risk'): ?>
      <span class="badge bg-danger" role="status">At Risk</span>
      <?php endif; ?>
    </div>

    <div class="card-body p-4">
      <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
          <div class="mini-stat">
            <div class="mini-val text-primary"><?= $item['gwa'] !== null ? number_format($item['gwa'], 4) : '—' ?></div>
            <div class="mini-lbl">GWA</div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="mini-stat">
            <div class="mini-val text-success"><?= (int)$item['passed_units'] ?></div>
            <div class="mini-lbl">Units Earned</div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="mini-stat">
            <div class="mini-val text-info"><?= sanitize($item['standing']) ?></div>
            <div class="mini-lbl">Academic Standing</div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="mini-stat">
            <div class="mini-val text-danger"><?= (int)$item['failed'] ?></div>
            <div class="mini-lbl">Failed</div>
          </div>
        </div>
      </div>

      <p class="text-muted small mb-2 fst-italic">Rule explanation: <?= sanitizeHtml($item['explain']) ?></p>

      <div class="d-flex gap-2 flex-wrap mt-3">
        <a href="index.php?page=audit&id=<?= (int)$s['student_id'] ?>" class="btn btn-sm btn-warning">
          <i class="bi bi-search"></i> Full Audit
        </a>
        <a href="index.php?page=advising&id=<?= (int)$s['student_id'] ?>" class="btn btn-sm btn-outline-primary">
          <i class="bi bi-journal-text"></i> Entry
        </a>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  </div>
  <p id="reportNoResults" class="alert alert-info d-none" role="status">No students match these search and filter choices.</p>

<?php else: ?>
  <div class="empty-state py-5 text-center bg-white rounded shadow-sm">
    <i class="bi bi-people fs-1 text-muted"></i>
    <p class="text-muted mt-2">No students enrolled yet.</p>
  </div>
<?php endif; ?>

<!-- NOTE v7.0: filterReports() and filterByRisk() have been moved to assets/js/main.js
     initReportsFilter() attaches all event listeners automatically on DOMContentLoaded. -->

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';