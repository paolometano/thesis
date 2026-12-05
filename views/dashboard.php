<?php
// PRESENTATION: Dashboard overview.
// Receives computed section counts and current grade status from index.php.
// Displays summary cards and provides links into filtered student sections.
// BUTTON FLOW:
// - Section card/high-risk modal -> AJAX get_section_risks or hidden action=view_section.
// - view_section -> index.php -> filtered student query -> manage_section view.
// ILONGGO NGA AGOS: I-filter ang grade indicators -> tipunon ang statistics kag risk
// counts -> ipakita ang quick actions kag section cards -> kuhaon paagi sa AJAX ang high-risk
// students antes magpadayon sa section page.
// ENGLISH: Filter special-grade records, show dashboard totals and sections, fetch section
// risk results through AJAX, then let the adviser proceed to the selected section.
/**
 * views/dashboard.php
 * ---------------------
 * Main dashboard — summary cards, grade follow-up, and sections grouped by year.
 * BSCS Academic Advising System v5.0
 *
 * PURPOSE: Provides at-a-glance statistics, clickable student-status summaries,
 *          and section cards that load HIGH RISK notifications before navigating.
 *
 * CHANGES FROM v4.0:
 *  - Section cards now trigger an AJAX risk check on click before navigating.
 *    A modal shows HIGH RISK students found in the section with an option
 *    to proceed or cancel.
 *  - Stats row improved with animated counters and better layout.
 *  - Uses $sectionSummary from Student::getSectionSummary() for efficiency.
 */

defined('APP_ROOT') or die('Direct access not permitted.');

/**
 * @var array $students
 * @var array $courses
 * @var array{HIGH: int, MEDIUM: int, LOW: int} $dashboardRiskCounts
 * @var int $dashboardStudentsWithFailures
 * @var int $dashboardTransferees
 * @var array<int, array<string, mixed>> $dashboardPriorityStudents
 * @var array<int, array<string, mixed>> $mostFailedCourses
 * @var array<int, array<string, mixed>> $prerequisiteBottlenecks
 * @var string $dashboardGradeStatusFilter
 * @var string $dashboardStudentTypeFilter 
 * @var array{INC: int, DROP: int} $dashboardSpecialGradeCounts
 * @var array<int, array<string, mixed>> $dashboardSpecialGradeStudents
 * @var array<int, array<string, mixed>> $dashboardTransfereeStudents
 * @var array $sectionSummary  $sectionSummary = Student::getSectionSummary($students);
 */
$dashboardGradeStatusFilter = $dashboardGradeStatusFilter ?? 'all';
if (!in_array($dashboardGradeStatusFilter, ['all', 'inc', 'drop'], true)) {
    $dashboardGradeStatusFilter = 'all';
}
$visibleSpecialGradeRows = array_filter(
    $dashboardSpecialGradeStudents ?? [],
    static function (array $student) use ($dashboardGradeStatusFilter): bool {
        return $dashboardGradeStatusFilter === 'all'
            || count(array_filter(
                $student['subjects'] ?? [],
                static fn(array $subject): bool => strtolower($subject['display_status']) === $dashboardGradeStatusFilter
            )) > 0;
    }
);

$page_title    = 'Dashboard';
$page_subtitle = 'BSCS academic advising overview';

// IL: Tipunon ang ihap sang estudyante, kurso, kag choke-point subjects para sa cards.
// EN: Calculate the counts used by the dashboard summary cards.
$totalStudents = count($students);
$totalCourses  = count($courses);
$chokeCount    = count(CHOKE_POINTS);

ob_start(); ?>

<!-- IL: Ipakita ang pangkabilugan nga enrolment, course, kag risk statistics. -->
<!-- EN: Render the high-level enrollment, course, and risk metrics. -->
<!-- ── Stats Row ──────────────────────────────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-2">
    <div class="stat-card">
      <div class="stat-icon text-primary"><i class="bi bi-people-fill" aria-hidden="true"></i></div>
      <div class="stat-value"><?= $totalStudents ?></div>
      <div class="stat-label">Enrolled Students</div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="stat-card">
      <div class="stat-icon text-success"><i class="bi bi-book-fill" aria-hidden="true"></i></div>
      <div class="stat-value"><?= $totalCourses ?></div>
      <div class="stat-label">Total Courses</div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="stat-card">
      <div class="stat-icon text-danger"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i></div>
      <div class="stat-value"><?= (int)$dashboardRiskCounts['HIGH'] ?></div>
      <div class="stat-label">HIGH Risk</div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="stat-card">
      <div class="stat-icon text-warning"><i class="bi bi-eye-fill" aria-hidden="true"></i></div>
      <div class="stat-value"><?= (int)$dashboardRiskCounts['MEDIUM'] ?></div>
      <div class="stat-label">MEDIUM Risk</div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="stat-card">
      <div class="stat-icon text-success"><i class="bi bi-shield-check" aria-hidden="true"></i></div>
      <div class="stat-value"><?= (int)$dashboardRiskCounts['LOW'] ?></div>
      <div class="stat-label">LOW Risk</div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="stat-card">
      <div class="stat-icon text-danger"><i class="bi bi-journal-x" aria-hidden="true"></i></div>
      <div class="stat-value"><?= (int)$dashboardStudentsWithFailures ?></div>
      <div class="stat-label">With Failed Subjects</div>
    </div>
  </div>

</div>
<p class="text-muted small mb-4">
  Risk counts include all enrolled students and use the existing rule-based engine.
  High: Year 4 with at least 1 failed subject, or Years 1-3 with at least 3 failed subjects or GWA at least 3.60;
  Medium: at least 1 failed subject OR GWA at least
  <?= number_format(MEDIUM_RISK_GWA_THRESHOLD, 1) ?>; otherwise Low. GWA is the grade-point average (lower is better).
</p>



<!-- IL: Mga shortcut ini sa student management, reports, kag curriculum. -->
<!-- EN: Provide direct links to common management, reporting, and curriculum tasks. -->
<!-- ── Quick Actions Bar ──────────────────────────────────────────────────── -->
<div class="col-12 mb-4">
  <div class="card border-0 shadow-sm">
    <div class="card-body p-3">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="d-flex gap-2 flex-wrap">
          <a href="index.php?page=students" class="btn btn-sm btn-primary">
            <i class="bi bi-person-plus me-1"></i>Manage Students
          </a>
          <a href="index.php?page=reports" class="btn btn-sm btn-outline-danger">
            <i class="bi bi-bar-chart-line me-1"></i>Risk Reports
          </a>
          <a href="index.php?page=curriculum" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-book me-1"></i>Curriculum
          </a>
        </div>
        <div class="text-muted small d-none d-md-block">
          <i class="bi bi-clock-history me-1"></i>
          <span id="realtime-clock"><?= date('h:i:s A') ?></span>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-bold">
        Students to Review First
        <span class="text-muted fw-normal small">(High risk, ordered by failed subjects then GWA)</span>
      </div>
      <?php if ($dashboardPriorityStudents): ?>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light"><tr><th>Student</th><th>Year / Section</th><th>GWA</th><th>Failed</th><th>Reason</th><th></th></tr></thead>
          <tbody>
          <?php foreach (array_slice($dashboardPriorityStudents, 0, 10) as $priority): ?>
            <tr>
              <td><code><?= sanitize($priority['student_no']) ?></code><div><?= sanitize($priority['full_name']) ?></div></td>
              <td><?= (int)$priority['year_level'] ?> / <?= sanitize($priority['section'] ?: '—') ?></td>
              <td><?= $priority['gwa'] !== null ? number_format((float)$priority['gwa'], 1) : '—' ?></td>
              <td><?= (int)$priority['failed'] ?></td>
              <td class="small"><?= sanitizeHtml($priority['risk_reason']) ?></td>
              <td><a class="btn btn-sm btn-outline-danger" href="index.php?page=audit&id=<?= (int)$priority['student_id'] ?>">View Audit</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
      <div class="card-body text-muted">No students currently meet the HIGH-risk rules.</div>
      <?php endif; ?>
      <?php if (count($dashboardPriorityStudents) > 10): ?>
      <div class="card-footer bg-white small text-muted">
        Showing 10 of <?= count($dashboardPriorityStudents) ?> High-risk students.
        <a href="index.php?page=reports">Open Reports to view and filter the full list.</a>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-bold">Most Frequently Failed BSCS Subjects</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($mostFailedCourses as $course): ?>
        <li class="list-group-item d-flex justify-content-between gap-3">
          <span><strong><?= sanitize($course['course_code']) ?></strong> — <?= sanitize($course['title']) ?></span>
          <span class="badge bg-danger align-self-start"><?= (int)$course['failed_students'] ?></span>
        </li>
        <?php endforeach; ?>
        <?php if (!$mostFailedCourses): ?><li class="list-group-item text-muted">No failed grade records.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white fw-bold">BSCS Prerequisite Bottlenecks</div>
  <div class="card-body">
    <?php if ($prerequisiteBottlenecks): ?>
      <?php foreach ($prerequisiteBottlenecks as $bottleneck): ?>
      <span class="badge bg-warning-subtle text-dark border me-2 mb-2">
        <?= sanitize($bottleneck['course_code']) ?> → <?= (int)$bottleneck['dependent_courses'] ?> dependent course(s)
      </span>
      <?php endforeach; ?>
      <p class="text-muted small mb-0">Counts reflect prerequisite relationships in the curriculum, not student outcomes.</p>
    <?php else: ?>
      <p class="text-muted mb-0">No prerequisite relationships are recorded.</p>
    <?php endif; ?>
  </div>
</div>

<!-- IL: Igrupo ang mga section kada year kag himuon ang card para sa pagpili sang section. -->
<!-- EN: Group sections by year and render the cards used to open a section. -->
<!-- ── Section Cards by Year Level ──────────────────────────────────────── -->
<?php if (!empty($sectionSummary)): ?>
  <?php foreach ($sectionSummary as $year => $sections): ?>
  <div class="year-group mb-5">
    <div class="d-flex align-items-center mb-3">
      <h5 class="fw-bold text-secondary mb-0 text-uppercase letter-spacing-1">
        <span class="year-badge">Year <?= $year ?></span>
      </h5>
      <hr class="flex-grow-1 ms-3 opacity-25">
    </div>

    <div class="row g-3">
      <?php foreach ($sections as $sectionName => $count): ?>
      <div class="col-xl-3 col-md-4 col-sm-6">
        <!-- Section card triggers risk check before navigating -->
        <button type="button"
                class="section-card-btn w-100"
                data-year="<?= $year ?>"
                data-section="<?= sanitize($sectionName) ?>"
                data-count="<?= $count ?>"
                aria-label="Open Year <?= $year ?> Section <?= sanitize($sectionName) ?>">
          <div class="section-card">
            <div class="section-card-icon">
              <i class="bi bi-collection-fill" aria-hidden="true"></i>
            </div>
            <div class="section-card-body">
              <h6 class="section-card-title">Section <?= sanitize($sectionName) ?></h6>
              <span class="section-card-count"><?= $count ?> student<?= $count !== 1 ? 's' : '' ?></span>
            </div>
            <div class="section-card-arrow">
              <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </div>
          </div>
        </button>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
<?php else: ?>
  <div class="empty-state text-center py-5 bg-white rounded shadow-sm">
    <i class="bi bi-inbox display-4 text-muted" aria-hidden="true"></i>
    <p class="text-muted mt-3 mb-2">No student records found.</p>
    <a href="index.php?page=students" class="btn btn-primary btn-sm">
      <i class="bi bi-person-plus me-1"></i>Enroll First Student
    </a>
  </div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════════════════════
     HIGH RISK NOTIFICATION MODAL
     Shown before navigating into a section when HIGH RISK students exist.
════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="riskModal" tabindex="-1" aria-labelledby="riskModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">

      <!-- Modal Header — dynamically colored by JS -->
      <div class="modal-header" id="riskModalHeader">
        <h5 class="modal-title d-flex align-items-center gap-2" id="riskModalLabel">
          <span id="riskModalIcon"></span>
          <span id="riskModalTitle">Section Overview</span>
        </h5>
        <button type="button" class="btn-close" id="riskModalCloseBtn" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <!-- Modal Body -->
      <div class="modal-body p-4">

        <!-- Loading state -->
        <div id="riskLoadingState" class="text-center py-4">
          <div class="spinner-border text-primary mb-3" role="status">
            <span class="visually-hidden">Checking risk levels…</span>
          </div>
          <p class="text-muted small">Analyzing section risk levels…</p>
        </div>

        <!-- Results state (hidden until loaded) -->
        <div id="riskResultsState" class="d-none">

          <!-- Summary strip -->
          <div id="riskSummaryStrip" class="alert mb-4"></div>

          <!-- HIGH RISK student list (shown only when there are HIGH RISK students) -->
          <div id="highRiskListWrap" class="d-none">
            <h6 class="fw-bold text-danger mb-3">
              <i class="bi bi-exclamation-triangle-fill me-1"></i>
              High Risk Students — Immediate Advising Required
            </h6>
            <div id="highRiskList" class="risk-student-list"></div>
          </div>

          <!-- All-clear message (no HIGH RISK) -->
          <div id="allClearMsg" class="d-none text-center py-3">
            <div class="text-success fs-1 mb-2">
              <i class="bi bi-shield-check-fill" aria-hidden="true"></i>
            </div>
            <p class="text-success fw-semibold mb-1">No High Risk Students Found</p>
            <p class="text-muted small">All students in this section are at LOW or MEDIUM risk.</p>
          </div>
        </div>

        <!-- Error state -->
        <div id="riskErrorState" class="d-none text-center py-4">
          <i class="bi bi-wifi-off text-muted fs-1 mb-2" aria-hidden="true"></i>
          <p class="text-muted">Could not load risk data. Check your connection.</p>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
        <button type="button" class="btn btn-primary" id="proceedToSectionBtn" disabled>
          <i class="bi bi-arrow-right me-1"></i>Open Section
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Hidden POST form for navigating to manage_section (CSRF-safe) -->
<form id="sectionNavForm" method="POST" action="index.php" style="display:none">
  <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken ?? generateCsrfToken()) ?>">
  <input type="hidden" name="action"     value="view_section">
  <input type="hidden" name="year_level" id="navFormYear"    value="">
  <input type="hidden" name="section"    id="navFormSection" value="">
</form>

<script>
/**
 * Dashboard section card click handler.
 * 1. Shows the Risk Modal
 * 2. Fetches HIGH RISK students via AJAX
 * 3. Displays results — blocks navigation if HIGH RISK students exist (advisory only)
 * 4. Allows the Program Head to proceed after reviewing
 */
// IL: Ihanda ang mga event handler para sa section-risk modal kag section navigation.
// EN: Wire section cards to the risk check, result display, and final navigation step.
(function () {
  'use strict';

  let pendingYear    = null;
  let pendingSection = null;

  // Attach click handlers to all section card buttons
  document.querySelectorAll('.section-card-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      pendingYear    = btn.dataset.year;
      pendingSection = btn.dataset.section;
      openRiskModal(pendingYear, pendingSection);
    });
  });

  /**
   * openRiskModal()
   * Opens the HIGH RISK notification modal and triggers AJAX risk check.
   */
  function openRiskModal(year, section) {
    // IL: Ipakita ang loading state kag pangayoon sa controller ang risk data sang section.
    // EN: Show loading feedback and request the selected section's risk data from the server.
    const modal = new bootstrap.Modal(document.getElementById('riskModal'));

    // Reset modal to loading state
    document.getElementById('riskModalTitle').textContent   = 'Year ' + year + ' · Section ' + section;
    document.getElementById('riskModalIcon').innerHTML      = '<span class="spinner-border spinner-border-sm text-primary"></span>';
    document.getElementById('riskLoadingState').classList.remove('d-none');
    document.getElementById('riskResultsState').classList.add('d-none');
    document.getElementById('riskErrorState').classList.add('d-none');
    document.getElementById('proceedToSectionBtn').disabled = true;

    modal.show();

    // Fetch HIGH RISK data for the section
    fetch('index.php?page=get_section_risks&year=' + encodeURIComponent(year)
        + '&section=' + encodeURIComponent(section))
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(function (data) {
        renderRiskResults(data, year, section);
      })
      .catch(function (err) {
        console.error('Risk check failed:', err);
        document.getElementById('riskLoadingState').classList.add('d-none');
        document.getElementById('riskErrorState').classList.remove('d-none');
        document.getElementById('riskModalIcon').innerHTML = '<i class="bi bi-wifi-off text-muted"></i>';
        // Still allow proceeding on error
        document.getElementById('proceedToSectionBtn').disabled = false;
      });
  }

  /**
   * renderRiskResults()
   * Populates the modal with HIGH RISK student data.
   */
  function renderRiskResults(data, year, section) {
    // IL: I-update ang modal base sa high-risk list ukon error nga nabaton.
    // EN: Populate the modal with the response summary, student list, or error state.
    document.getElementById('riskLoadingState').classList.add('d-none');
    document.getElementById('riskResultsState').classList.remove('d-none');

    const highRiskStudents = data.high_risk || [];
    const highCount        = highRiskStudents.length;
    const totalStudents    = data.total || 0;

    const header      = document.getElementById('riskModalHeader');
    const summaryStrip = document.getElementById('riskSummaryStrip');
    const icon         = document.getElementById('riskModalIcon');
    const proceedBtn   = document.getElementById('proceedToSectionBtn');

    if (highCount > 0) {
      // HIGH RISK found
      header.className     = 'modal-header bg-danger text-white';
      document.getElementById('riskModalCloseBtn').classList.add('btn-close-white');
      icon.innerHTML       = '<i class="bi bi-exclamation-triangle-fill"></i>';

      summaryStrip.className   = 'alert alert-danger mb-4 d-flex align-items-center gap-2';
      summaryStrip.innerHTML   =
        '<i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>' +
        '<div><strong>' + highCount + ' of ' + totalStudents + ' students are HIGH RISK</strong> in this section. ' +
        'Immediate advising is recommended before the enrollment period.</div>';

      // Build the HIGH RISK student list
      const listEl = document.getElementById('highRiskList');
      listEl.innerHTML = highRiskStudents.map(function (item) {
        const s      = item.student;
        const gwa    = item.gwa !== null ? parseFloat(item.gwa).toFixed(4) : '—';
        const name   = escHtml(s.full_name   || '');
        const no     = escHtml(s.student_no  || '');
        const yr     = s.year_level || '?';
        const sec    = escHtml(s.section || '');
        const failed = item.failed || 0;
        return (
          '<div class="risk-student-card">' +
            '<div class="risk-student-info">' +
              '<div class="risk-student-name">' + name + '</div>' +
              '<div class="risk-student-meta">' +
                '<code class="risk-student-no">' + no + '</code>' +
                '<span class="risk-badge-inline">Year ' + yr + ' · ' + sec + '</span>' +
              '</div>' +
            '</div>' +
            '<div class="risk-student-stats">' +
              '<span class="risk-stat risk-gwa" title="GWA">GWA ' + gwa + '</span>' +
              (failed > 0 ? '<span class="risk-stat risk-failed">' + failed + ' Failed</span>' : '') +
            '</div>' +
            '<a href="index.php?page=audit&id=' + (parseInt(s.student_id) || 0) + '" ' +
               'class="btn btn-sm btn-outline-danger risk-audit-btn" ' +
               'onclick="event.stopPropagation()" target="_blank">' +
              '<i class="bi bi-search me-1"></i>Audit' +
            '</a>' +
          '</div>'
        );
      }).join('');

      document.getElementById('highRiskListWrap').classList.remove('d-none');
      document.getElementById('allClearMsg').classList.add('d-none');
      proceedBtn.innerHTML  = '<i class="bi bi-arrow-right me-1"></i>Proceed Anyway';
      proceedBtn.className  = 'btn btn-danger';
    } else {
      // All clear
      header.className    = 'modal-header bg-success text-white';
      document.getElementById('riskModalCloseBtn').classList.add('btn-close-white');
      icon.innerHTML      = '<i class="bi bi-shield-check-fill"></i>';

      summaryStrip.className  = 'alert alert-success mb-4 d-flex align-items-center gap-2';
      summaryStrip.innerHTML  =
        '<i class="bi bi-shield-check-fill fs-5 flex-shrink-0"></i>' +
        '<div><strong>' + totalStudents + ' students in this section.</strong> No high risk students detected.</div>';

      document.getElementById('highRiskListWrap').classList.add('d-none');
      document.getElementById('allClearMsg').classList.remove('d-none');
      proceedBtn.innerHTML  = '<i class="bi bi-arrow-right me-1"></i>Open Section';
      proceedBtn.className  = 'btn btn-success';
    }

    proceedBtn.disabled = false;
  }

  // Proceed button — submits the POST form to navigate to manage_section
  document.getElementById('proceedToSectionBtn').addEventListener('click', function () {
    if (!pendingYear || !pendingSection) return;
    document.getElementById('navFormYear').value    = pendingYear;
    document.getElementById('navFormSection').value = pendingSection;
    document.getElementById('sectionNavForm').submit();
  });

  /**
   * escHtml()
   * Client-side HTML escaping to prevent XSS in dynamically-built HTML.
   */
  function escHtml(str) {
    // IL: I-escape ang text antes ibutang sa HTML agod indi ini ma-interpret bilang markup.
    // EN: Escape dynamic text before inserting it into HTML.
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(String(str)));
    return d.innerHTML;
  }
})();
</script>

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
?>
