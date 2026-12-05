<?php
// PRESENTATION: Transfer-credit management.
// Shows external subjects and equivalency courses, and submits create/update
// decisions to the corresponding index.php POST actions.
// BUTTON FLOW:
// - Add: action=add_transfer_credit -> transfer_credits INSERT.
// - Edit subject/status/delete: corresponding action -> UPDATE or DELETE transfer_credits.
// - Approved credit: Grade::getForStudent merges it into the student course grade map.
/**
 * views/transfer.php
 * -------------------
 * Transfer Credits Management — BSCS Academic Advising System v10.0
 *
 * PURPOSE:
 *   Allows Program Heads to record, approve, and reject transfer credits
 *   for students who previously attended another institution.
 *
 * HOW IT WORKS:
 *   1. Admin enters the external subject name (what the student took before).
 *   2. Admin maps it to an equivalent course in the BSCS curriculum.
 *   3. Upon APPROVAL, that course is treated as PASSED in the audit system,
 *      satisfying any prerequisites that course would normally provide.
 *
 * DATABASE: transfer_credits table (see database.sql for schema)
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$student     = $student ?? [];
$page_title  = 'Transfer Credits — ' . ($student['full_name'] ?? '');
$csrfToken   = generateCsrfToken();
$courses     = Course::getAll();  // All curriculum courses for the equivalency dropdown
$sid         = (int)($student['student_id'] ?? 0);

// ── Load existing transfer credits ─────────────────────────────────────────
$credits = [];
try {
    $credits = dbQuery(
        'SELECT tc.*, c.course_code, c.title AS equiv_title, c.units AS equiv_units
           FROM transfer_credits tc
           JOIN courses c ON c.course_id = tc.equivalent_course_id
          WHERE tc.student_id = ?
          ORDER BY tc.created_at DESC',
        [$sid]
    );
} catch (RuntimeException $e) {
    $errorMsg = 'Could not load transfer credits. Please ensure the database is up to date.';
}

// Group courses by year/sem for better UX in the dropdown
$coursesByYearSem = [];
foreach ($courses as $c) {
    $coursesByYearSem[$c['year_level']][$c['semester']][] = $c;
}

ob_start();
?>

<!-- ── Page Header ────────────────────────────────────────────────────────── -->
<div class="d-flex align-items-center gap-3 mb-4">
  <div>
    <h4 class="mb-0 fw-bold">
      <i class="bi bi-patch-check-fill text-info me-2"></i>
      Transfer Credits
    </h4>
    <div class="text-muted small">
      <?= sanitize($student['full_name'] ?? '') ?> ·
      <code><?= sanitize($student['student_no'] ?? '') ?></code> ·
      Year <?= (int)($student['year_level'] ?? 0) ?> — <?= sanitize(($student['section'] ?? '') ?: 'No Section') ?>
    </div>
  </div>
  <div class="ms-auto d-flex gap-2">
    <a href="index.php?page=audit&id=<?= $sid ?>" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-clipboard2-data me-1"></i> View Audit
    </a>
    <a href="index.php?page=export&id=<?= $sid ?>" class="btn btn-outline-danger btn-sm" target="_blank">
      <i class="bi bi-file-earmark-text me-1"></i> Export Report
    </a>
    <a href="index.php?page=students" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i> Students
    </a>
  </div>
</div>

<?php if (!empty($errorMsg)): ?>
<div class="alert alert-danger"><?= sanitize($errorMsg) ?></div>
<?php endif; ?>

<!-- ── How Transfer Credits Work ─────────────────────────────────────────── -->
<div class="alert alert-info d-flex gap-3 mb-4" role="note">
  <i class="bi bi-info-circle-fill fs-5 mt-1 flex-shrink-0"></i>
  <div>
    <strong>How transfer credits work:</strong>
    When a credit is <strong>APPROVED</strong>, the equivalent course is automatically
    treated as <strong>PASSED</strong> in the student's audit — satisfying prerequisites
    and counting toward units earned. Credited courses are marked with a ★ badge and
    do <em>not</em> affect the student's GWA.
  </div>
</div>

<!-- ── Add New Transfer Credit Form ─────────────────────────────────────── -->
<div class="card border-0 shadow-sm mb-4">
  <div class="card-header fw-semibold">
    <i class="bi bi-plus-circle me-2 text-info"></i>
    Add Transfer Credit
  </div>
  <div class="card-body">
    <form method="POST" action="index.php?page=transfer&id=<?= $sid ?>">
      <input type="hidden" name="action"     value="add_transfer_credit">
      <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
      <input type="hidden" name="student_id" value="<?= $sid ?>">

      <div class="row g-3">
        <!-- External subject name (free text) -->
        <div class="col-md-4">
          <label class="form-label fw-semibold small text-muted text-uppercase">
            External Subject Name <span class="text-danger">*</span>
          </label>
          <input type="text" name="external_subject" class="form-control"
                 placeholder="e.g. Programming 1, IT101, CS Fundamentals"
                 maxlength="150" required>
          <div class="form-text">What the course was called at the previous school.</div>
        </div>

        <!-- Equivalent course in BSCS curriculum -->
        <div class="col-md-4">
          <label class="form-label fw-semibold small text-muted text-uppercase">
            Equivalent BSCS Course <span class="text-danger">*</span>
          </label>
          <select name="equivalent_course_id" class="form-select" required>
            <option value="">— Select equivalent course —</option>
            <?php foreach ($coursesByYearSem as $yr => $sems): ?>
              <?php foreach ($sems as $sm => $clist): ?>
                <optgroup label="Year <?= $yr ?> — Semester <?= $sm ?>">
                  <?php foreach ($clist as $c): ?>
                    <option value="<?= (int)$c['course_id'] ?>">
                      <?= sanitize($c['course_code']) ?> — <?= sanitize($c['title']) ?>
                      (<?= (int)$c['units'] ?> units)
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Which BSCS course does this credit replace?</div>
        </div>

        <!-- Credited by (approver name) -->
        <div class="col-md-3">
          <label class="form-label fw-semibold small text-muted text-uppercase">
            Credited By
          </label>
          <input type="text" name="credited_by" class="form-control"
                 placeholder="e.g. Program Head, Registrar"
                 maxlength="100">
        </div>

        <!-- Notes / remarks -->
        <div class="col-12">
          <label class="form-label fw-semibold small text-muted text-uppercase">Notes</label>
          <textarea name="notes" class="form-control" rows="2"
                    placeholder="Optional: TOR reference, accreditation note, grade received at previous school..."
                    maxlength="500"></textarea>
        </div>

        <div class="col-12 d-flex gap-2">
          <button type="submit" name="status_submit" value="PENDING"
                  class="btn btn-outline-warning">
            <i class="bi bi-hourglass me-1"></i> Save as Pending
          </button>
          <button type="submit" name="status_submit" value="APPROVED"
                  class="btn btn-success">
            <i class="bi bi-patch-check-fill me-1"></i> Approve & Credit Now
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ── Existing Transfer Credits Table ───────────────────────────────────── -->
<div class="card border-0 shadow-sm">
  <div class="card-header fw-semibold d-flex align-items-center">
    <i class="bi bi-list-check me-2 text-info"></i>
    Transfer Credit Records
    <span class="badge bg-secondary ms-2"><?= count($credits) ?></span>
  </div>
  <div class="card-body p-0">
    <?php if (empty($credits)): ?>
      <div class="text-center text-muted py-5">
        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
        No transfer credits recorded for this student yet.
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>External Subject (from previous school)</th>
            <th>Equivalent in BSCS</th>
            <th class="text-center">Units</th>
            <th class="text-center">Status</th>
            <th>Credited By</th>
            <th>Date Approved</th>
            <th>Notes</th>
            <th class="text-center">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($credits as $tc): ?>
          <tr>
            <td>
              <form method="POST" action="index.php?page=transfer&id=<?= $sid ?>"
                    class="d-flex gap-2 align-items-center">
                <input type="hidden" name="action" value="update_transfer_subject">
                <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
                <input type="hidden" name="student_id" value="<?= $sid ?>">
                <input type="hidden" name="transfer_id" value="<?= (int)$tc['transfer_id'] ?>">
                <label class="visually-hidden" for="externalSubject<?= (int)$tc['transfer_id'] ?>">
                  External subject title for <?= sanitize($tc['course_code']) ?> — <?= sanitize($tc['equiv_title']) ?>
                </label>
                <input type="text" name="external_subject"
                       id="externalSubject<?= (int)$tc['transfer_id'] ?>"
                       class="form-control form-control-sm"
                       value="<?= sanitize($tc['external_subject']) ?>"
                       maxlength="150" required>
                <button type="submit" class="btn btn-outline-primary btn-sm"
                        title="Save subject title for <?= sanitize($tc['course_code']) ?>">
                  <i class="bi bi-save" aria-hidden="true"></i>
                  <span class="visually-hidden">Save subject title</span>
                </button>
              </form>
            </td>
            <td>
              <strong class="text-primary"><?= sanitize($tc['course_code']) ?></strong>
              <div class="small text-muted"><?= sanitize($tc['equiv_title']) ?></div>
            </td>
            <td class="text-center"><?= (int)$tc['equiv_units'] ?></td>
            <td class="text-center">
              <?php if ($tc['status'] === 'APPROVED'): ?>
                <span class="badge bg-success">
                  <i class="bi bi-check-circle-fill me-1"></i>APPROVED
                </span>
              <?php elseif ($tc['status'] === 'PENDING'): ?>
                <span class="badge bg-warning text-dark">
                  <i class="bi bi-hourglass me-1"></i>PENDING
                </span>
              <?php elseif ($tc['status'] === 'REJECTED'): ?>
                <span class="badge bg-danger">
                  <i class="bi bi-x-circle-fill me-1"></i>REJECTED
                </span>
              <?php endif; ?>
            </td>
            <td class="small"><?= sanitize($tc['credited_by'] ?? '—') ?></td>
            <td class="small text-muted">
              <?= $tc['date_approved'] ? sanitize(date('M d, Y', strtotime($tc['date_approved']))) : '—' ?>
            </td>
            <td class="small text-muted" style="max-width:200px">
              <?= sanitize($tc['notes'] ?? '—') ?>
            </td>
            <td class="text-center">
              <div class="d-flex gap-1 justify-content-center">
                <?php if ($tc['status'] === 'PENDING'): ?>
                  <!-- Approve button -->
                  <form method="POST" action="index.php?page=transfer&id=<?= $sid ?>">
                    <input type="hidden" name="action"           value="update_transfer_status">
                    <input type="hidden" name="csrf_token"       value="<?= sanitize($csrfToken) ?>">
                    <input type="hidden" name="transfer_id"      value="<?= (int)$tc['transfer_id'] ?>">
                    <input type="hidden" name="new_status"       value="APPROVED">
                    <button type="submit" class="btn btn-success btn-sm" title="Approve this credit">
                      <i class="bi bi-check-lg"></i>
                    </button>
                  </form>
                  <!-- Reject button -->
                  <form method="POST" action="index.php?page=transfer&id=<?= $sid ?>">
                    <input type="hidden" name="action"           value="update_transfer_status">
                    <input type="hidden" name="csrf_token"       value="<?= sanitize($csrfToken) ?>">
                    <input type="hidden" name="transfer_id"      value="<?= (int)$tc['transfer_id'] ?>">
                    <input type="hidden" name="new_status"       value="REJECTED">
                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Reject this credit">
                      <i class="bi bi-x-lg"></i>
                    </button>
                  </form>
                <?php endif; ?>

                <form method="POST" action="index.php?page=transfer&id=<?= $sid ?>"
                      onsubmit="return confirm('Delete this transfer credit record?');">
                  <input type="hidden" name="action"      value="delete_transfer_credit">
                  <input type="hidden" name="csrf_token"  value="<?= sanitize($csrfToken) ?>">
                  <input type="hidden" name="transfer_id" value="<?= (int)$tc['transfer_id'] ?>">
                  <button type="submit" class="btn btn-outline-secondary btn-sm" title="Delete record">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
