<?php
// PRESENTATION: Teacher-account and assignment administration.
// Submits teacher creation and assignment changes back to index.php actions.
// BUTTON FLOW:
// - Create Teacher -> teachers INSERT.
// - Assign -> teacher_assignments INSERT.
// - Deactivate -> teacher_assignments is_active=0 UPDATE.
defined('APP_ROOT') or die('Direct access not permitted.');
$page_title = 'Teacher Accounts';
$page_subtitle = 'Create accounts and assign subjects and sections';
$managementTeachers = is_array($managementTeachers ?? null) ? $managementTeachers : [];
$managementCourses = is_array($managementCourses ?? null) ? $managementCourses : [];
$managementAssignments = is_array($managementAssignments ?? null) ? $managementAssignments : [];
?>
<div class="container-fluid py-4">
  <div class="row g-4">
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><h2 class="h5 mb-0">Create Teacher Account</h2></div>
        <div class="card-body">
          <form method="post" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
            <input type="hidden" name="action" value="create_teacher">
            <div class="col-md-6"><label class="form-label">Employee ID</label><input class="form-control" name="employee_id" required maxlength="40"></div>
            <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="username" required maxlength="80"></div>
            <div class="col-md-6"><label class="form-label">First name</label><input class="form-control" name="first_name" required maxlength="60"></div>
            <div class="col-md-6"><label class="form-label">Last name</label><input class="form-control" name="last_name" required maxlength="60"></div>
            <div class="col-md-3"><label class="form-label">M.I.</label><input class="form-control" name="middle_initial" maxlength="5"></div>
            <div class="col-md-9"><label class="form-label">Initial password</label><input class="form-control" name="initial_password" type="password" minlength="8" required></div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Create Teacher</button></div>
          </form>
        </div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white"><h2 class="h5 mb-0">Assign Subject and Section</h2></div>
        <div class="card-body">
          <form method="post" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>">
            <input type="hidden" name="action" value="create_teacher_assignment">
            <div class="col-md-6">
              <label class="form-label">Teacher</label>
              <select class="form-select" name="teacher_id" required>
                <option value="">Select teacher</option>
                <?php foreach ($managementTeachers as $teacher): ?>
                  <option value="<?= (int)$teacher['teacher_id'] ?>"><?= sanitize(trim($teacher['last_name'] . ', ' . $teacher['first_name']) . ' (' . $teacher['employee_id'] . ')') ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Subject</label>
              <select class="form-select" name="course_id" required>
                <option value="">Select subject</option>
                <?php foreach ($managementCourses as $course): ?>
                  <option value="<?= (int)$course['course_id'] ?>"><?= sanitize($course['course_code'] . ' - ' . $course['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2"><label class="form-label">Year</label><select class="form-select" name="year_level" required><?php for ($year=1;$year<=4;$year++): ?><option value="<?= $year ?>"><?= $year ?></option><?php endfor; ?></select></div>
            <div class="col-md-2"><label class="form-label">Section</label><input class="form-control" name="section" maxlength="30" required></div>
            <div class="col-md-3"><label class="form-label">Semester</label><select class="form-select" name="semester" required><option value="1">First</option><option value="2">Second</option><option value="3">Summer</option></select></div>
            <div class="col-md-3"><label class="form-label">Academic Year</label><input class="form-control" name="academic_year" value="<?= sanitize(APP_ACADEMIC_YEAR) ?>" required></div>
            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100" type="submit">Assign</button></div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white"><h2 class="h5 mb-0">Teacher Accounts</h2></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Teacher</th><th>Employee ID</th><th>Username</th><th>Status</th><th>Last Login</th></tr></thead><tbody>
      <?php foreach ($managementTeachers as $teacher): ?>
        <tr><td><strong><?= sanitize(trim($teacher['last_name'] . ', ' . $teacher['first_name'])) ?></strong></td><td><code><?= sanitize($teacher['employee_id']) ?></code></td><td><?= sanitize($teacher['username']) ?></td><td><span class="badge text-bg-<?= (int)$teacher['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= (int)$teacher['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td><td><?= $teacher['last_login_at'] ? sanitize($teacher['last_login_at']) : 'Never' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$managementTeachers): ?><tr><td colspan="5" class="text-center text-muted py-3">No teacher accounts.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">Assignments</h2></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Teacher</th><th>Subject</th><th>Year / Section</th><th>Term</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($managementAssignments as $assignment): ?>
        <tr>
          <td><?= sanitize(trim($assignment['last_name'] . ', ' . $assignment['first_name'])) ?></td>
          <td><strong><?= sanitize($assignment['course_code']) ?></strong><div class="small text-muted"><?= sanitize($assignment['title']) ?></div></td>
          <td>Year <?= (int)$assignment['year_level'] ?> - <?= sanitize($assignment['section']) ?></td>
          <td><?= sanitize($assignment['academic_year']) ?> / Semester <?= (int)$assignment['semester'] ?></td>
          <td><span class="badge text-bg-<?= (int)$assignment['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= (int)$assignment['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
          <td><?php if ((int)$assignment['is_active'] === 1): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= sanitize(generateCsrfToken()) ?>"><input type="hidden" name="action" value="deactivate_teacher_assignment"><input type="hidden" name="assignment_id" value="<?= (int)$assignment['assignment_id'] ?>"><button class="btn btn-sm btn-outline-secondary" type="submit">Deactivate</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$managementAssignments): ?><tr><td colspan="6" class="text-center text-muted py-3">No assignments.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
</div>
