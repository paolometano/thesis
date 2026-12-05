<?php
// PRESENTATION: Super Admin console.
// Displays account, curriculum, audit, and administrative actions; index.php
// performs authorization and data mutations before rendering this view.
// BUTTON FLOW:
// - Create/update/reset/delete Program Head -> program_heads and admin audit tables.
// - Approve/reject reset -> password_reset_requests + temporary password fields.
// - Save course -> courses/prerequisites update.
// - Delete audit entries -> selected admin audit records.
defined('APP_ROOT') or die('Direct access not permitted.');
$page_title = 'System Administration';
$page_subtitle = 'Accounts, BSCS curriculum, and monitored administrative activity';
$adminStats = array_merge([
  'program_heads' => 0,
  'active_heads' => 0,
  'courses' => 0,
  'students' => 0,
], isset($adminStats) && is_array($adminStats) ? $adminStats : []);
$selectedPrerequisites = [];
$adminStudents = isset($adminStudents) && is_array($adminStudents) ? $adminStudents : [];
$adminProgramHeads = isset($adminProgramHeads) && is_array($adminProgramHeads) ? $adminProgramHeads : [];
$adminResetRequests = isset($adminResetRequests) && is_array($adminResetRequests) ? $adminResetRequests : [];
$adminAuditRows = isset($adminAuditRows) && is_array($adminAuditRows) ? $adminAuditRows : [];
$adminCourses = isset($adminCourses) && is_array($adminCourses) ? $adminCourses : [];
$adminEditCourse = isset($adminEditCourse) && is_array($adminEditCourse) ? $adminEditCourse : null;
if (!empty($adminEditCourse)) foreach (($adminPrerequisites ?? []) as $prerequisite) if ((int)$prerequisite['course_id'] === (int)$adminEditCourse['course_id']) $selectedPrerequisites[] = (int)$prerequisite['required_course_id'];
$studentsByYearSection = [];
foreach ($adminStudents as $adminStudent) {
    $year = (int)$adminStudent['year_level'];
    $section = trim((string)$adminStudent['section']) !== '' ? (string)$adminStudent['section'] : 'Unassigned';
    $studentsByYearSection[$year][$section][] = $adminStudent;
}
ksort($studentsByYearSection);
foreach ($studentsByYearSection as &$sections) {
    uksort($sections, 'strnatcasecmp');
}
unset($sections);
ob_start();
?>
<div class="container-fluid py-4">
  <style>
    .admin-password-wrap { position: relative; }
    .admin-password-wrap .form-control { padding-right: 2.75rem; }
    .admin-password-toggle {
      position: absolute;
      right: .75rem;
      top: 50%;
      transform: translateY(-50%);
      width: 28px;
      height: 28px;
      border: 0;
      background: transparent;
      color: #94a3b8;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      transition: color .2s ease;
    }
    .admin-password-toggle:hover,
    .admin-password-toggle:focus-visible { color: #1d4ed8; outline: none; }
  </style>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><h2 class="h4 fw-bold mb-1">System Administration</h2><p class="text-muted mb-0">Administrative controls and management of BSCS student records.</p></div><span class="badge text-bg-dark px-3 py-2"><i class="bi bi-shield-lock me-1"></i>Super Admin</span></div>
  <?php if (!empty($oneTimeTemporaryPassword)): ?>
  <div class="alert alert-warning border-warning" id="oneTimePasswordPanel" role="alert">
    <div class="d-flex justify-content-between gap-3 align-items-start">
      <div class="flex-grow-1">
        <strong>Temporary password - shown once</strong>
        <div class="text-muted small mb-2">Copy and provide it through a secure channel. It expires in 15 minutes and will not be shown again.</div>
        <div class="input-group" style="max-width:560px">
          <input id="oneTimeTemporaryPassword" class="form-control font-monospace" type="text" readonly value="<?= sanitize($oneTimeTemporaryPassword) ?>" aria-label="Temporary password">
          <button class="btn btn-dark" type="button" id="copyTemporaryPassword"><i class="bi bi-clipboard me-1"></i>Copy</button>
        </div>
      </div>
      <button type="button" class="btn-close" id="dismissTemporaryPassword" aria-label="Dismiss"></button>
    </div>
  </div>
  <script>
  (function () {
    const input = document.getElementById('oneTimeTemporaryPassword');
    const copyButton = document.getElementById('copyTemporaryPassword');
    const dismissButton = document.getElementById('dismissTemporaryPassword');
    const panel = document.getElementById('oneTimePasswordPanel');
    if (copyButton && input) {
      copyButton.addEventListener('click', async function () {
        try {
          await navigator.clipboard.writeText(input.value);
          copyButton.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied';
        } catch (_) {
          input.select();
          document.execCommand('copy');
          copyButton.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied';
        }
      });
    }
    if (dismissButton && panel) {
      dismissButton.addEventListener('click', function () { panel.remove(); });
    }
  }());
  </script>
  <?php endif; ?>
  <div class="row g-3 mb-4"><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Program Head Accounts</div><div class="display-6 fw-bold"><?= number_format($adminStats['program_heads']) ?></div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Active Program Heads</div><div class="display-6 fw-bold"><?= number_format($adminStats['active_heads']) ?></div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">BSCS Curriculum Courses</div><div class="display-6 fw-bold"><?= number_format($adminStats['courses']) ?></div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Student Records</div><div class="display-6 fw-bold"><?= number_format($adminStats['students']) ?></div></div></div></div></div>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><h3 class="h5 mb-0">Student Database Overview</h3><div class="small text-muted">Student records remain available to authorized academic workflows; grade details are reviewed in the academic audit.</div></div>
    </div>
    <div class="card-body border-bottom">
      <div class="mb-3">
        <label class="form-label fw-semibold" for="adminStudentSearch">Search by student name or ID</label>
        <input type="search" class="form-control" id="adminStudentSearch" placeholder="Type a name to search..." autocomplete="off">
      </div>
      <div class="small text-muted mt-3" id="adminStudentResultCount" aria-live="polite"></div>
    </div>
    <div class="card-body">
      <?php if (!$adminStudents): ?>
        <div class="text-center text-muted py-3">No student records found.</div>
      <?php else: ?>
        <div id="adminStudentGroups">
          <?php foreach ($studentsByYearSection as $year => $sections): ?>
          <?php $yearStudentCount = array_sum(array_map('count', $sections)); ?>
          <details class="admin-student-year-group mb-3" data-year-group="<?= (int)$year ?>">
            <summary class="d-flex justify-content-between align-items-center gap-2 p-3 bg-light rounded">
              <span class="fw-bold">Year <?= (int)$year ?></span>
              <span class="badge text-bg-secondary"><?= $yearStudentCount ?> student<?= $yearStudentCount !== 1 ? 's' : '' ?></span>
            </summary>
            <div class="pt-2 ps-2">
              <?php foreach ($sections as $section => $sectionStudents): ?>
              <details class="admin-student-section-group mb-2"
                       data-year="<?= (int)$year ?>"
                       data-section="<?= sanitize($section) ?>">
                <summary class="d-flex justify-content-between align-items-center gap-2 p-2 border rounded">
                  <span class="fw-semibold">Section <?= sanitize($section) ?></span>
                  <span class="badge text-bg-light"><?= count($sectionStudents) ?> student<?= count($sectionStudents) !== 1 ? 's' : '' ?></span>
                </summary>
                <div class="table-responsive border border-top-0 rounded-bottom">
                  <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                      <tr><th>Student</th><th>Student ID</th><th>Year / Section</th><th>Record Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                      <?php foreach ($sectionStudents as $adminStudent): ?>
                      <tr class="admin-student-row"
                          data-year="<?= (int)$year ?>"
                          data-section="<?= sanitize($section) ?>"
                          data-search="<?= sanitize($adminStudent['full_name'] . ' ' . $adminStudent['student_no']) ?>">
                        <td class="fw-semibold"><?= sanitize($adminStudent['full_name']) ?></td>
                        <td><code><?= sanitize($adminStudent['student_no']) ?></code></td>
                        <td>Year <?= (int)$adminStudent['year_level'] ?> · <?= sanitize($adminStudent['section']) ?></td>
                        <td><span class="badge text-bg-<?= (int)$adminStudent['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= (int)$adminStudent['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                        <td>
                          <div class="d-flex flex-wrap gap-1">
                          <form method="post" class="delete-admin-student-form mb-0"
                                data-student-name="<?= sanitize($adminStudent['full_name']) ?>">
                            <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
                            <input type="hidden" name="action" value="admin_delete_student">
                            <input type="hidden" name="student_id" value="<?= (int)$adminStudent['student_id'] ?>">
                            <button class="btn btn-sm btn-outline-danger text-nowrap" type="submit">
                              <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
                            </button>
                          </form>
                          </div>
                        </td>
                      </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </details>
              <?php endforeach; ?>
            </div>
          </details>
          <?php endforeach; ?>
        </div>
        <div id="adminStudentNoMatches" class="text-center text-muted py-4" hidden>No students match these filters.</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white"><h3 class="h5 mb-0">Account Management</h3></div><div class="card-body">
    <form method="post" class="row g-3 mb-4"><input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>"><input type="hidden" name="action" value="create_program_head"><div class="col-md-3"><label class="form-label">Program Head ID</label><input required name="program_head_id" class="form-control" maxlength="40" placeholder="e.g. PH-2026-001"></div><div class="col-md-3"><label class="form-label">Username / institutional ID</label><input required name="username" class="form-control" maxlength="80"></div><div class="col-md-2"><label class="form-label">First name</label><input required name="first_name" class="form-control"></div><div class="col-md-2"><label class="form-label">Last name</label><input required name="last_name" class="form-control"></div><div class="col-md-2"><label class="form-label">M.I.</label><input name="middle_initial" class="form-control" maxlength="5"></div><div class="col-md-4"><label class="form-label">Initial password <small class="text-muted">(optional: generated securely)</small></label><div class="admin-password-wrap"><input id="programHeadInitialPassword" name="initial_password" type="password" class="form-control" minlength="12"><button class="admin-password-toggle" id="programHeadPasswordToggle" type="button" aria-label="Show password" aria-controls="programHeadInitialPassword"><i class="bi bi-eye" aria-hidden="true"></i></button></div></div><div class="col-md-4 d-flex align-items-end gap-3"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" checked> <span class="form-check-label">Active account</span></label><button class="btn btn-primary" type="submit"><i class="bi bi-person-plus me-1"></i>Create Program Head</button></div></form>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr><th>Program Head</th><th>Account ID</th><th>Status</th><th>Last Login</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($adminProgramHeads as $head):
            $headName = trim($head['first_name'] . ' ' . $head['last_name']);
          ?>
          <tr>
            <td><strong><?= sanitize($head['last_name'] . ', ' . $head['first_name']) ?></strong><div class="small text-muted"><?= sanitize($head['username']) ?></div></td>
            <td><code><?= sanitize($head['program_head_id']) ?></code></td>
            <td><span class="badge text-bg-<?= $head['is_active'] ? 'success' : 'secondary' ?>"><?= $head['is_active'] ? 'Active' : 'Inactive' ?></span><?php if ($head['password_change_required']): ?> <span class="badge text-bg-warning">Password change required</span><?php endif; ?></td>
            <td class="small"><?= $head['last_login_at'] ? sanitize($head['last_login_at']) : 'Never' ?></td>
            <td class="text-end">
              <div class="d-flex flex-nowrap justify-content-end gap-1">
                <form method="post" class="mb-0 flex-shrink-0">
                  <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
                  <input type="hidden" name="action" value="reset_program_head_password">
                  <input type="hidden" name="head_id" value="<?= (int)$head['id'] ?>">
                  <button class="btn btn-sm btn-outline-warning text-nowrap" type="submit"><i class="bi bi-key me-1"></i>Reset password</button>
                </form>
                <form method="post" class="delete-program-head-form mb-0 flex-shrink-0"
                      data-account-name="<?= sanitize($headName) ?>"
                      data-account-id="<?= sanitize($head['program_head_id']) ?>">
                  <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
                  <input type="hidden" name="action" value="delete_program_head">
                  <input type="hidden" name="head_id" value="<?= (int)$head['id'] ?>">
                  <button class="btn btn-sm btn-danger text-nowrap" type="submit"
                          aria-label="Delete account for <?= sanitize($headName) ?>">
                    <i class="bi bi-trash me-1"></i>Delete
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <tr class="table-light">
            <td colspan="5">
              <form method="post" class="row g-2 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
                <input type="hidden" name="action" value="update_program_head">
                <input type="hidden" name="head_id" value="<?= (int)$head['id'] ?>">
                <div class="col-md-2"><input required class="form-control form-control-sm" name="program_head_id" value="<?= sanitize($head['program_head_id']) ?>"></div>
                <div class="col-md-2"><input required class="form-control form-control-sm" name="username" value="<?= sanitize($head['username']) ?>"></div>
                <div class="col-md-2"><input required class="form-control form-control-sm" name="first_name" value="<?= sanitize($head['first_name']) ?>"></div>
                <div class="col-md-2"><input required class="form-control form-control-sm" name="last_name" value="<?= sanitize($head['last_name']) ?>"></div>
                <div class="col-md-1"><input class="form-control form-control-sm" name="middle_initial" value="<?= sanitize($head['middle_initial']) ?>"></div>
                <div class="col-md-2"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" <?= $head['is_active'] ? 'checked' : '' ?>> Active</label></div>
                <div class="col-md-1"><button class="btn btn-sm btn-outline-primary" type="submit">Save</button></div>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (!$adminProgramHeads): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">No Program Head accounts found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div></div>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white">
      <h3 class="h5 mb-0">Password Reset Requests</h3>
    </div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0" aria-label="Password reset requests">
        <thead class="table-light">
          <tr>
            <th scope="col">Request ID</th>
            <th scope="col">Requested Identifier</th>
            <th scope="col">Program Head</th>
            <th scope="col">Requested</th>
            <th scope="col">Explanation</th>
            <th scope="col">Status</th>
            <th scope="col">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($adminResetRequests as $request): ?>
          <?php
            $resetStatus = strtoupper(trim((string)($request['status'] ?? '')));
            $resetStatusClass = $resetStatus === 'APPROVED' ? 'success' : ($resetStatus === 'REJECTED' ? 'danger' : 'warning');
          ?>
          <tr>
            <td><code><?= (int)($request['request_id'] ?? 0) ?></code></td>
            <td><code><?= sanitize($request['requested_identifier'] ?? '') ?></code></td>
            <td><?= sanitize(trim(($request['first_name'] ?? '') . ' ' . ($request['last_name'] ?? '')) ?: 'Unavailable') ?></td>
            <td class="text-nowrap"><?= sanitize($request['requested_at'] ?? '') ?></td>
            <td><?= sanitize(trim($request['explanation'] ?? '') ?: 'No explanation provided.') ?></td>
            <td><span class="badge text-bg-<?= $resetStatusClass ?>"><?= sanitize($resetStatus ?: 'UNKNOWN') ?></span></td>
            <td>
              <?php if ($resetStatus === 'PENDING'): ?>
              <form method="post" class="d-flex gap-1">
                <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
                <input type="hidden" name="action" value="review_password_reset">
                <input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>">
                <button type="submit" name="decision" value="APPROVED" class="btn btn-sm btn-success">Approve</button>
                <button type="submit" name="decision" value="REJECTED" class="btn btn-sm btn-outline-danger">Reject</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (!$adminResetRequests): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No password reset requests.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white"><h3 class="h5 mb-0">Curriculum Management</h3></div><div class="card-body"><p class="small text-muted">Courses are deactivated instead of deleted to preserve historical grade records.</p><form method="post" class="row g-2 mb-4"><input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>"><input type="hidden" name="action" value="save_course"><input type="hidden" name="course_id" value="<?= (int)($adminEditCourse['course_id'] ?? 0) ?>"><div class="col-md-2"><input required name="course_code" class="form-control" placeholder="Course code" value="<?= sanitize($adminEditCourse['course_code'] ?? '') ?>"></div><div class="col-md-3"><input required name="title" class="form-control" placeholder="Course title" value="<?= sanitize($adminEditCourse['title'] ?? '') ?>"></div><div class="col-md-1"><input required name="lec" type="number" min="0" class="form-control" value="<?= (int)($adminEditCourse['lec'] ?? 3) ?>"></div><div class="col-md-1"><input required name="lab" type="number" min="0" class="form-control" value="<?= (int)($adminEditCourse['lab'] ?? 0) ?>"></div><div class="col-md-1"><input required name="units" type="number" min="1" class="form-control" value="<?= (int)($adminEditCourse['units'] ?? 3) ?>"></div><div class="col-md-1"><input required name="year_level" type="number" min="1" max="4" class="form-control" value="<?= (int)($adminEditCourse['year_level'] ?? 1) ?>"></div><div class="col-md-1"><input required name="semester" type="number" min="1" max="3" class="form-control" value="<?= (int)($adminEditCourse['semester'] ?? 1) ?>"></div><div class="col-md-1"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" <?= !isset($adminEditCourse) || $adminEditCourse['is_active'] ? 'checked' : '' ?>> Active</label></div><div class="col-md-1"><button class="btn btn-primary w-100"><?= $adminEditCourse ? 'Save' : 'Add' ?></button></div><div class="col-12"><label class="form-label small">Prerequisites</label><select class="form-select" name="required_course_ids[]" multiple size="4"><?php foreach ($adminCourses as $course): if ($adminEditCourse && (int)$course['course_id'] === (int)$adminEditCourse['course_id']) continue; ?><option value="<?= (int)$course['course_id'] ?>" <?= in_array((int)$course['course_id'], $selectedPrerequisites, true) ? 'selected' : '' ?>><?= sanitize($course['course_code'] . ' — ' . $course['title']) ?></option><?php endforeach; ?></select></div></form><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Code</th><th>Course</th><th>Term</th><th>Units</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($adminCourses as $course): ?><tr><td><code><?= sanitize($course['course_code']) ?></code></td><td><?= sanitize($course['title']) ?></td><td><?= (int)$course['year_level'] ?> / <?= (int)$course['semester'] ?></td><td><?= (int)$course['units'] ?></td><td><?= $course['is_active'] ? 'Active' : 'Inactive' ?></td><td><a class="btn btn-sm btn-outline-primary" href="index.php?page=admin&amp;edit_course=<?= (int)$course['course_id'] ?>">Edit</a></td></tr><?php endforeach; ?></tbody></table></div></div></div>
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h3 class="h5 mb-0">System Monitoring and Audit</h3>
    </div>
    <form method="POST" class="delete-selected-audit-form">
      <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
      <input type="hidden" name="action" value="delete_selected_admin_audit">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="small text-muted">Select the audit entries you want to delete.</div>
          <button type="submit" class="btn btn-sm btn-outline-danger delete-selected-audit-button" disabled>
            <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete Selected
          </button>
        </div>
        <div class="table-responsive"><table class="table table-sm"><thead><tr><th><input type="checkbox" class="form-check-input select-all-audit" aria-label="Select all audit entries"></th><th>Time</th><th>Actor</th><th>Action</th><th>Target</th><th>IP</th></tr></thead><tbody><?php foreach ($adminAuditRows as $row): ?><tr><td><input type="checkbox" class="form-check-input audit-entry-checkbox" name="audit_ids[]" value="<?= (int)$row['audit_id'] ?>" aria-label="Select audit entry <?= (int)$row['audit_id'] ?>"></td><td><?= sanitize($row['occurred_at']) ?></td><td><?= sanitize($row['actor_name']) ?></td><td><?= sanitize($row['action']) ?></td><td><?= sanitize($row['target_type'] . ' #' . ($row['target_id'] ?? '')) ?></td><td><?= sanitize($row['ip_address']) ?></td></tr><?php endforeach; ?><?php if (!$adminAuditRows): ?><tr><td colspan="6" class="text-muted">No administrative audit entries yet.</td></tr><?php endif; ?></tbody></table></div>
      </div>
    </form>
  </div>
</div>
<script>
const initialPasswordInput = document.getElementById('programHeadInitialPassword');
const initialPasswordToggle = document.getElementById('programHeadPasswordToggle');
if (initialPasswordInput && initialPasswordToggle) {
  initialPasswordToggle.addEventListener('click', function () {
    const showPassword = initialPasswordInput.type === 'password';
    initialPasswordInput.type = showPassword ? 'text' : 'password';
    initialPasswordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
    initialPasswordToggle.innerHTML = showPassword
      ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
      : '<i class="bi bi-eye" aria-hidden="true"></i>';
  });
}

const studentRows = Array.from(document.querySelectorAll('.admin-student-row'));
const studentSearch = document.getElementById('adminStudentSearch');
const resultCount = document.getElementById('adminStudentResultCount');
const noStudentMatches = document.getElementById('adminStudentNoMatches');

document.querySelectorAll('.delete-admin-student-form').forEach(function (form) {
  form.addEventListener('submit', function (event) {
    const studentName = form.dataset.studentName || 'this student';
    const confirmed = window.confirm(
      'Permanently delete ' + studentName +
      '? This also deletes the student\'s grades and related records. This action cannot be undone.'
    );
    if (!confirmed) event.preventDefault();
  });
});

function filterAdminStudents() {
  const query = studentSearch.value.trim().toLocaleLowerCase();
  let visibleCount = 0;
  studentRows.forEach(function (row) {
    const matches = row.dataset.search.toLocaleLowerCase().includes(query);
    row.hidden = !matches;
    if (matches) visibleCount++;
  });

  const expandMatches = query !== '';
  document.querySelectorAll('.admin-student-section-group').forEach(function (group) {
    const hasVisibleStudent = Array.from(group.querySelectorAll('.admin-student-row'))
      .some(function (row) { return !row.hidden; });
    group.hidden = !hasVisibleStudent;
    group.open = !group.hidden && expandMatches;
  });

  document.querySelectorAll('.admin-student-year-group').forEach(function (group) {
    const hasVisibleSection = Array.from(group.querySelectorAll('.admin-student-section-group'))
      .some(function (section) { return !section.hidden; });
    group.hidden = !hasVisibleSection;
    group.open = !group.hidden && expandMatches;
  });

  noStudentMatches.hidden = visibleCount > 0;
  resultCount.textContent = 'Showing ' + visibleCount + ' of ' + studentRows.length + ' student(s).';
}

if (studentSearch && resultCount && noStudentMatches) {
  studentSearch.addEventListener('input', filterAdminStudents);
  filterAdminStudents();
}

document.querySelectorAll('.delete-program-head-form').forEach(function (form) {
  form.addEventListener('submit', function (event) {
    const accountName = form.dataset.accountName;
    const accountId = form.dataset.accountId;
    const confirmed = window.confirm(
      'Permanently delete Program Head account "' + accountName +
      '" (' + accountId + ')? This action cannot be undone.'
    );
    if (!confirmed) event.preventDefault();
  });
});
document.querySelectorAll('.delete-selected-audit-form').forEach(function (form) {
  const checkboxes = Array.from(form.querySelectorAll('.audit-entry-checkbox'));
  const selectAll = form.querySelector('.select-all-audit');
  const deleteButton = form.querySelector('.delete-selected-audit-button');

  function updateAuditSelection() {
    const selectedCount = checkboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    deleteButton.disabled = selectedCount === 0;
    selectAll.checked = checkboxes.length > 0 && selectedCount === checkboxes.length;
    selectAll.indeterminate = selectedCount > 0 && selectedCount < checkboxes.length;
  }

  checkboxes.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateAuditSelection);
  });
  selectAll.addEventListener('change', function () {
    checkboxes.forEach(function (checkbox) { checkbox.checked = selectAll.checked; });
    updateAuditSelection();
  });

  form.addEventListener('submit', function (event) {
    const count = checkboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    if (count === 0) {
      event.preventDefault();
      return;
    }
    const confirmed = window.confirm(
      'Permanently delete the ' + count + ' selected administrative audit entr' +
      (count === 1 ? 'y' : 'ies') + '? This cannot be undone.'
    );
    if (!confirmed) event.preventDefault();
  });
});
</script>
<?php $content = ob_get_clean(); include APP_ROOT . '/views/layout.php'; ?>
