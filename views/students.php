<?php
// PRESENTATION: Student-management table.
// Receives the student list from index.php and provides add/edit/delete forms.
// BUTTON FLOW:
// - Add button/form action=add_student -> index.php add_student -> Student::create -> students table.
// - View Section action=view_section -> index.php POST -> manage_section page -> Student::getBySectionAndYear.
// ILONGGO NGA AGOS: Ihanda ang CSRF token kag old form values -> tipunon ang student
// counts kada year/section -> ipakita ang add-student form -> ipakita ang section cards.
// ENGLISH: Prepare the form token and previous input, count students by year/section,
// render the enrollment form, then render cards for opening each section.
/**
 * views/students.php
 * -------------------
 * BSCS Academic Advising System v7.0 — Student Management View
 *
 * PURPOSE: Displays all enrolled students grouped by year and section.
 *          Provides inline add-student form and section navigation cards.
 *
 * CHANGES v7.0:
 *  - FIX: Removed inline <style> block — .section-card styles consolidated
 *    in assets/css/style.css to avoid specificity conflicts and duplication.
 *  - FIX: Version header updated from v4.0 to v7.0.
 *  - No functional changes — security and logic were already correct.
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$page_title = 'Student Management';
$csrfToken  = generateCsrfToken();
$studentForm = $_SESSION['student_form'] ?? [];
unset($_SESSION['student_form']);

$page_subtitle = 'BSCS student records';

// IL: Ihanda ang listahan kag tipunon ang mga estudyante kada year kag section.
// EN: Normalize the student list and count records for each year/section card.
$students = $students ?? [];
$organizedData = [];
if ($students) {
    foreach ($students as $s) {
        $year = (int)$s['year_level'];
        $sec  = $s['section'] ?: 'General';
        if (!isset($organizedData[$year][$sec])) {
            $organizedData[$year][$sec] = 0;
        }
        $organizedData[$year][$sec]++;
    }
    ksort($organizedData);
}

ob_start(); ?>

<div class="container-fluid py-3">

    <!-- IL: Ginapadala sini nga form ang bag-o nga student data sa add_student action. -->
    <!-- EN: Submit a new student profile to the controller's add_student action. -->
    <!-- Add Student Form -->
    <div class="card border-0 shadow-sm mb-4 bg-light">
        <div class="card-body p-3">
            <form method="POST" action="index.php?page=students" class="row g-2 align-items-end">
                <input type="hidden" name="action"     value="add_student">
                <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
                <div class="col-xl-3 col-md-4">
                    <label class="form-label small fw-bold text-muted text-uppercase">Student Number</label>
                    <input name="student_no" class="form-control border-0 shadow-sm"
                           placeholder="e.g. 2025-C-001 or AJ-C081404" maxlength="40"
                           value="<?= sanitize($studentForm['student_no'] ?? '') ?>" required
                           title="Student number (e.g. 2025-C-28121123019, AJ-C081404)">
                </div>
                <div class="col-xl-3 col-md-4">
                    <label class="form-label small fw-bold text-muted text-uppercase">Full Name</label>
                    <input name="full_name" class="form-control border-0 shadow-sm"
                           placeholder="Last Name, First Name MI." maxlength="120"
                           value="<?= sanitize($studentForm['full_name'] ?? '') ?>" required>
                </div>
                <div class="col-xl-2 col-md-2">
                    <label class="form-label small fw-bold text-muted text-uppercase">Year</label>
                    <select name="year_level" class="form-select border-0 shadow-sm">
                        <?php for ($i = 1; $i <= 4; $i++): ?>
                          <option value="<?= $i ?>" <?= (int)($studentForm['year_level'] ?? 1) === $i ? 'selected' : '' ?>>Year <?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-xl-2 col-md-2">
                    <label class="form-label small fw-bold text-muted text-uppercase">Section</label>
                    <input name="section" class="form-control border-0 shadow-sm"
                           placeholder="e.g. 1-A" maxlength="30"
                           value="<?= sanitize($studentForm['section'] ?? '') ?>">
                </div>
                <div class="col-xl-2 col-md-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">Student Type</label>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="is_transferee" value="1" id="chkTransfer"
                               <?= (int)($studentForm['is_transferee'] ?? 0) === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="chkTransfer">
                            Transfer Student
                        </label>
                    </div>
                </div>
                <div class="col-xl-2 col-12">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm fw-bold">
                        <i class="bi bi-plus-lg me-1"></i>Enroll
                    </button>
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="confirm_possible_duplicate"
                               value="1" id="confirmPossibleDuplicate">
                        <label class="form-check-label small text-muted" for="confirmPossibleDuplicate">
                            I checked the records and this is a different student, even if a matching name, year, and section is found.
                        </label>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- IL: Ang cards nagapakita sang section sizes kag nagabukas sang napili nga section. -->
    <!-- EN: Each card submits its year and section to open the corresponding student list. -->
    <!-- Section Cards -->
 <?php if (!empty($organizedData)): ?>
    <?php foreach ($organizedData as $year => $sections): ?>

        <?php
        // Sort sections alphabetically/naturally
        ksort($sections, SORT_NATURAL | SORT_FLAG_CASE);
        ?>

        <div class="mb-5">
            <div class="d-flex align-items-center mb-3">
                <h4 class="fw-bold text-secondary mb-0">YEAR <?= $year ?></h4>
                <div class="flex-grow-1 ms-3"><hr class="opacity-10"></div>
            </div>

            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xl-4 g-4">
                <?php foreach ($sections as $sectionName => $count): ?>
                <div class="col">

                    <form action="index.php" method="POST">
                        <input type="hidden" name="csrf_token"  value="<?= sanitize($csrfToken) ?>">
                        <input type="hidden" name="action"      value="view_section">
                        <input type="hidden" name="year_level"  value="<?= $year ?>">
                        <input type="hidden" name="section"     value="<?= sanitize($sectionName) ?>">

                        <button type="submit"
                                class="card h-100 border-0 shadow-sm section-card w-100 bg-white">

                            <div class="card-body py-4 text-center">
                                <div class="display-6 text-primary mb-2">
                                    <i class="bi bi-people-fill"></i>
                                </div>

                                <h5 class="mb-0 fw-bold text-dark">
                                    Section <?= sanitize($sectionName) ?>
                                </h5>

                                <span class="badge rounded-pill bg-light text-primary border mt-2">
                                    <?= $count ?> Student<?= $count !== 1 ? 's' : '' ?>
                                </span>
                            </div>

                        </button>
                    </form>

                </div>
                <?php endforeach; ?>
            </div>
        </div>

    <?php endforeach; ?>
<?php endif; ?>
</div>

<?php
/* NOTE v7.0: .section-card styles are in assets/css/style.css — no inline overrides needed. */
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
?>
