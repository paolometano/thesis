<?php
// PRESENTATION: Section-management and section-risk view.
// Receives a year/section, student list, and risk assessments, then provides
// student, advising, grading, and section-navigation actions.
// BUTTON FLOW:
// - Edit opens the modal, then action=edit_student -> Student::update -> students table.
// - Delete opens the confirmation modal, then action=delete_student -> Student::delete.
// - Student/advising links call audit/advising GET routes and load RulesEngine data.
/**
 * views/manage_section.php
 * -------------------------
 * Section management view — lists all students in a year/section.
 * Includes edit/delete modals and HIGH RISK notification panel.
 * BSCS Academic Advising System v5.0
 *
 * PURPOSE: The Program Head's primary view for managing a specific section.
 *          HIGH RISK students are highlighted at the top of the page.
 *
 * CHANGES FROM v4.0:
 *  - HIGH RISK alert panel added at the top (server-side, pre-loaded)
 *  - HIGH RISK students are visually flagged in the student table
 *  - XSS: all PHP output uses sanitize()
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$targetYear    = (int)($targetYear    ?? 0);
$targetSection = (string)($targetSection ?? '');

if (!$targetYear || !$targetSection) {
    flash('danger', 'Invalid section selection.');
    redirect(['page' => 'dashboard']);
}

$page_title   = "Year {$targetYear} · Section {$targetSection}";
$page_subtitle = 'BSCS academic advising';
$csrfToken    = generateCsrfToken();
$sectionStudents = $sectionStudents ?? [];
$assessmentByStudent = $assessmentByStudent ?? [];

// This is a focused, full-width working view — hide the left sidebar so the
// student list has maximum room and nothing pulls attention away from it.
$hideSidebar  = true;

// Build a set of HIGH RISK student IDs for quick lookup in the table
$highRiskIds  = [];
$highRiskMap  = [];
if (!empty($highRiskStudents)) {
    foreach ($highRiskStudents as $hr) {
        $sid = (int)$hr['student']['student_id'];
        $highRiskIds[$sid] = true;
        $highRiskMap[$sid] = $hr;
    }
}

ob_start(); ?>

<div class="container-fluid py-4">

  <!-- ── Breadcrumb + Heading ──────────────────────────────────────────── -->
  <div class="row align-items-center mb-4">
    <div class="col-md-6">
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-1 small">
          <li class="breadcrumb-item">
            <a href="index.php?page=dashboard" class="text-decoration-none">Dashboard</a>
          </li>
          <li class="breadcrumb-item active">
            Year <?= $targetYear ?> · Section <?= sanitize($targetSection) ?>
          </li>
        </ol>
      </nav>
      <h2 class="fw-bold mb-0">
        <i class="bi bi-people-fill text-primary me-2"></i>
        Section <?= sanitize($targetSection) ?>
      </h2>
      <p class="text-muted mb-0 small">
        Year <?= $targetYear ?> &nbsp;·&nbsp;
        <span id="studentCount"><?= count($sectionStudents) ?></span> student(s)
        <?php if (!empty($highRiskStudents)): ?>
        &nbsp;·&nbsp;
        <span class="text-danger fw-semibold">
          <i class="bi bi-exclamation-triangle-fill me-1"></i>
          <?= count($highRiskStudents) ?> HIGH RISK
        </span>
        <?php endif; ?>
      </p>
    </div>
    <div class="col-md-6 mt-3 mt-md-0">
      <div class="d-flex gap-2">
        <div class="input-group shadow-sm">
          <span class="input-group-text bg-white border-end-0">
            <i class="bi bi-search text-muted"></i>
          </span>
          <input type="text" id="sectionSearch" class="form-control border-start-0"
                 placeholder="Search name or student number…"
                 aria-label="Search students">
        </div>
        <a href="index.php?page=dashboard" class="btn btn-outline-secondary flex-shrink-0">
          <i class="bi bi-arrow-left me-1"></i>Back
        </a>
      </div>
    </div>
  </div>

  <!-- ══════════════════════════════════════════════════════════════════
       HIGH RISK ALERT PANEL — Shown when HIGH RISK students exist
  ══════════════════════════════════════════════════════════════════ -->
  <?php if (!empty($highRiskStudents)): ?>
  <div class="alert alert-danger border-danger shadow-sm mb-4 p-0 overflow-hidden" role="alert">
    <div class="d-flex align-items-center px-4 py-3 bg-danger text-white">
      <i class="bi bi-exclamation-triangle-fill fs-4 me-3 flex-shrink-0" aria-hidden="true"></i>
      <div class="flex-grow-1">
        <strong class="d-block">Immediate Advising Required</strong>
        <span class="small opacity-75">
          <?= count($highRiskStudents) ?> student<?= count($highRiskStudents) > 1 ? 's' : '' ?>
          in this section <?= count($highRiskStudents) > 1 ? 'have' : 'has' ?> been classified as HIGH RISK.
        </span>
      </div>
      <button class="btn btn-sm btn-outline-light flex-shrink-0"
              type="button"
              data-bs-toggle="collapse"
              data-bs-target="#highRiskPanel"
              aria-expanded="true"
              aria-controls="highRiskPanel">
        <i class="bi bi-chevron-up" id="highRiskChevron"></i>
      </button>
    </div>
    <div class="collapse show" id="highRiskPanel">
      <div class="p-3 bg-white">
        <div class="row g-2">
          <?php foreach ($highRiskStudents as $hrItem): ?>
          <?php
            $hrStudent = $hrItem['student'];
            $hrSid     = (int)$hrStudent['student_id'];
            $hrGwa     = $hrItem['gwa'] !== null ? number_format($hrItem['gwa'], 2) : '—';
          ?>
          <div class="col-md-6 col-xl-4">
            <div class="high-risk-card">
              <div class="high-risk-card-header">
                <span class="badge bg-danger me-2">HIGH RISK</span>
                <span class="fw-semibold"><?= sanitize($hrStudent['full_name']) ?></span>
              </div>
              <div class="high-risk-card-body">
                <code class="me-2"><?= sanitize($hrStudent['student_no']) ?></code>
                <span class="badge bg-light text-dark border small">GWA: <?= $hrGwa ?></span>
                <?php if ($hrItem['failed'] > 0): ?>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle small ms-1">
                  <?= $hrItem['failed'] ?> Failed
                </span>
                <?php endif; ?>
              </div>
              <div class="high-risk-card-footer">
                <p class="text-muted small mb-2 fst-italic"><?= sanitize($hrItem['explain']) ?></p>
                <div class="d-flex gap-1">
                  <a href="index.php?page=audit&id=<?= $hrSid ?>"
                     class="btn btn-sm btn-danger">
                    <i class="bi bi-search me-1"></i>Full Audit
                  </a>
                 <!-- <a href="index.php?page=advising&id=<?= $hrSid ?>"
                     class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-journal-text me-1"></i>Grades
                  </a> -->
                </div>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Student Table ─────────────────────────────────────────────────── -->
  <div class="card border-0 shadow-sm overflow-hidden">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0" id="studentTable">
        <thead class="bg-light">
          <tr>
            <th class="ps-4 py-3 small fw-bold text-uppercase text-muted">Student No.</th>
            <th class="py-3 small fw-bold text-uppercase text-muted">Full Name</th>
            <th class="py-3 small fw-bold text-uppercase text-center d-none d-md-table-cell text-muted">Status</th>
            <th class="pe-4 py-3 small fw-bold text-uppercase text-end text-muted">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!empty($sectionStudents)): ?>
          <?php foreach ($sectionStudents as $s):
            $sid        = (int)$s['student_id'];
            $safeName   = sanitize($s['full_name']);
            $safeNo     = sanitize($s['student_no']);
            $isHighRisk = isset($highRiskIds[$sid]);
            $assessment = $assessmentByStudent[$sid] ?? null;
            $needsBackSubject = ($assessment['status'] ?? '') === 'Needs Back Subject / Summer Class';
            $isAtRisk = ($assessment['status'] ?? '') === 'At Risk';
            $rowClass   = $isHighRisk ? 'table-danger-subtle high-risk-row' : '';
          ?>
          <tr class="student-row row-clickable <?= $rowClass ?>"
              data-name="<?= strtolower($safeName) ?>"
              data-no="<?= strtolower($safeNo) ?>"
              data-audit-url="index.php?page=audit&id=<?= $sid ?>"
              tabindex="0"
              role="link"
              aria-label="Open academic advising audit for <?= $safeName ?>"
              title="Click to open the academic advising audit for <?= $safeName ?>">
            <td class="ps-4">
              <code class="fw-semibold text-primary"><?= $safeNo ?></code>
            </td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <?php if ($isHighRisk): ?>
                <span class="risk-dot risk-dot-high" title="HIGH RISK student" aria-label="High risk"></span>
                <?php endif; ?>
                <div>
                  <div class="fw-bold"><?= $safeName ?></div>
                  <?php if ($isHighRisk && isset($highRiskMap[$sid])): ?>
                  <div class="text-danger" style="font-size:.72rem">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <?= sanitize($highRiskMap[$sid]['explain']) ?>
                  </div>
                  <?php endif; ?>
                  <?php if ($isAtRisk): ?>
                  <div class="text-danger" style="font-size:.72rem">
                    A grade of 74 or below was recorded in the current assessment.
                  </div>
                  <?php elseif (!$isHighRisk): ?>
                  <div class="text-muted" style="font-size:.72rem">
                    Year <?= $targetYear ?> · Section <?= sanitize($targetSection) ?>
                  </div>
                  <?php endif; ?>
                </div>
              </div>
            </td>
            <td class="text-center d-none d-md-table-cell">
              <?php if ($needsBackSubject): ?>
              <span class="badge bg-warning text-dark">Needs Back Subject / Summer Class</span>
              <?php if ($isHighRisk): ?><span class="badge bg-danger ms-1">HIGH RISK</span><?php endif; ?>
              <?php elseif ($isAtRisk): ?>
              <span class="badge bg-danger">At Risk</span>
              <?php if ($isHighRisk): ?><span class="badge bg-danger ms-1">HIGH RISK</span><?php endif; ?>
              <?php elseif ($isHighRisk): ?>
              <span class="badge bg-danger">🔴 HIGH RISK</span>
              <?php else: ?>
              <span class="badge bg-success-subtle text-success border border-success-subtle">Enrolled</span>
              <?php endif; ?>
            </td>
            <td class="pe-4 text-end" data-row-action-cell>
              <div class="btn-group action-btn-group shadow-sm">
                <!-- Audit -->
                <a href="index.php?page=audit&id=<?= $sid ?>"
                   class="btn btn-sm btn-white border action-btn"
                   title="Academic Advising Audit"
                   aria-label="Audit <?= $safeName ?>">
                  <i class="bi bi-search <?= $isHighRisk ? 'text-danger' : 'text-warning' ?>"></i>
                </a>
                <!-- Transfer Credits -->
                <a href="index.php?page=transfer&id=<?= $sid ?>"
                   class="btn btn-sm btn-white border action-btn"
                   title="Transfer Credits"
                   aria-label="Transfer credits for <?= $safeName ?>">
                  <i class="bi bi-patch-plus text-info"></i>
                </a>
                <!-- Edit -->
                <button class="btn btn-sm btn-white border action-btn"
                        title="Edit Student"
                        onclick="openEditModal(<?= $sid ?>, '<?= $safeName ?>', <?= $targetYear ?>, '<?= sanitize($targetSection) ?>')"
                        aria-label="Edit <?= $safeName ?>">
                  <i class="bi bi-pencil text-secondary"></i>
                </button>
                <!-- Delete -->
                <button class="btn btn-sm btn-white border action-btn"
                        title="Delete Student"
                        onclick="openDeleteModal(<?= $sid ?>, '<?= $safeName ?>')"
                        aria-label="Delete <?= $safeName ?>">
                  <i class="bi bi-trash text-danger"></i>
                </button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="4" class="text-center py-5 text-muted">
              <i class="bi bi-inbox fs-1 d-block mb-2"></i>
              No students in this section.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ── Edit Student Modal ──────────────────────────────────────────────── -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="index.php">
      <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
      <input type="hidden" name="action"     value="edit_student">
      <input type="hidden" name="student_id" id="editStudentId">
      <div class="modal-content border-0 shadow">
        <div class="modal-header">
          <h5 class="modal-title" id="editModalLabel">
            <i class="bi bi-pencil me-2 text-primary"></i>Edit Student
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold" for="editFullName">Full Name</label>
            <input type="text" name="full_name" id="editFullName" class="form-control"
                   maxlength="120" required>
          </div>
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label fw-semibold" for="editYearLevel">Year Level</label>
              <select name="year_level" id="editYearLevel" class="form-select">
                <?php for ($i = 1; $i <= 4; $i++): ?>
                <option value="<?= $i ?>">Year <?= $i ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold" for="editSection">Section</label>
              <input type="text" name="section" id="editSection" class="form-control" maxlength="30">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i>Save Changes
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ── Delete Confirmation Modal ──────────────────────────────────────── -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <form method="POST" action="index.php">
      <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
      <input type="hidden" name="action"     value="delete_student">
      <input type="hidden" name="student_id" id="deleteStudentId">
      <div class="modal-content border-0 shadow">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title" id="deleteModalLabel">
            <i class="bi bi-trash me-2"></i>Delete Student
          </h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p>Delete <strong id="deleteStudentName"></strong>?<br>
          <span class="text-danger small">All grades will also be permanently removed. This cannot be undone.</span></p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger btn-sm">
            <i class="bi bi-trash me-1"></i>Delete
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
'use strict';

/* ── Search Filter ─────────────────────────────────────────────────────────── */
(function () {
  const searchInput = document.getElementById('sectionSearch');
  const rows        = document.querySelectorAll('#studentTable .student-row');
  const counter     = document.getElementById('studentCount');
  if (!searchInput) return;

  searchInput.addEventListener('input', function () {
    const q = searchInput.value.toLowerCase().trim();
    let visible = 0;
    rows.forEach(function (row) {
      const name  = row.dataset.name || '';
      const no    = row.dataset.no   || '';
      const match = !q || name.includes(q) || no.includes(q);
      row.style.display = match ? '' : 'none';
      if (match) visible++;
    });
    if (counter) counter.textContent = visible;
  });

  searchInput.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      searchInput.value = '';
      searchInput.dispatchEvent(new Event('input'));
    }
  });
})();

/* ── Row Click → Academic Advising Audit ────────────────────────────────────
   Clicking a student row opens the student's academic advising audit. */
(function () {
  const table = document.getElementById('studentTable');
  if (!table) return;

  function openStudentAudit(row) {
    const url = row.getAttribute('data-audit-url');
    if (url) window.location.href = url;
  }

  table.addEventListener('click', function (e) {
    const row = e.target.closest('.student-row');
    if (!row) return;
    // Ignore clicks that originated inside the Actions cell; those controls
    // handle themselves and must not also trigger the row-level navigation.
    if (e.target.closest('[data-row-action-cell]')) return;
    openStudentAudit(row);
  });

  table.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    const row = e.target.closest('.student-row');
    if (!row) return;
    if (e.target.closest('[data-row-action-cell]')) return;
    e.preventDefault();
    openStudentAudit(row);
  });
})();

/* ── HIGH RISK Panel Toggle Chevron ────────────────────────────────────────── */
(function () {
  const panel = document.getElementById('highRiskPanel');
  const chevron = document.getElementById('highRiskChevron');
  if (!panel || !chevron) return;

  panel.addEventListener('hide.bs.collapse', function () {
    chevron.className = 'bi bi-chevron-down';
  });
  panel.addEventListener('show.bs.collapse', function () {
    chevron.className = 'bi bi-chevron-up';
  });
})();

/* ── Edit Modal ────────────────────────────────────────────────────────────── */
function openEditModal(id, name, yearLevel, section) {
  document.getElementById('editStudentId').value = id;
  document.getElementById('editFullName').value  = name;
  document.getElementById('editSection').value   = section;
  const yearSelect = document.getElementById('editYearLevel');
  for (let i = 0; i < yearSelect.options.length; i++) {
    yearSelect.options[i].selected = (parseInt(yearSelect.options[i].value) === parseInt(yearLevel));
  }
  new bootstrap.Modal(document.getElementById('editModal')).show();
}

/* ── Delete Modal ──────────────────────────────────────────────────────────── */
function openDeleteModal(id, name) {
  document.getElementById('deleteStudentId').value           = id;
  document.getElementById('deleteStudentName').textContent   = name;
  new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

</script>

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
?>
