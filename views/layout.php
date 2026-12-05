<?php
// PRESENTATION: Shared page shell.
// Renders navigation, flash messages, role controls, and page-specific content
// around the view selected by index.php.
// BUTTON FLOW:
// - Logout form action=logout -> destroy session and redirect to login/validation.
/**
 * views/layout.php
 * -----------------
 * Master layout template — BSCS Academic Advising System v8.0
 *
 * PURPOSE: Renders the full HTML shell with a fixed LEFT SIDEBAR navigation,
 *          flash messages, sticky page header, main content, and footer.
 *          All views inject content via the $content variable.
 *
 * LAYOUT:
 *   - Fixed left sidebar (260px) for navigation
 *   - #page-wrapper offset to the right of the sidebar
 *   - Sidebar collapses to overlay on mobile (hamburger toggle)
 */

defined('APP_ROOT') or die('Direct access not permitted.'); // views cannot be opened directly by URL; they must be included by index.php

$currentPage  = $page ?? 'dashboard';
$flashMsgs    = getFlashMessages();
$csrfToken    = generateCsrfToken();

// Some views (e.g. the student list inside a section) render their own
// full-width, distraction-free layout and hide the left sidebar entirely.
// Set $hideSidebar = true in the view before including this layout.
$hideSidebar  = $hideSidebar ?? false;

// Whitelisted Bootstrap alert types
$alertTypeMap = [
    'success' => 'success',
    'danger'  => 'danger',
    'warning' => 'warning',
    'info'    => 'info',
];

// Navigation items definition
$navItems = isSuperAdmin()
    ? [
        ['page' => 'admin', 'label' => 'Administration', 'icon' => 'bi-shield-lock'],
        ['page' => 'curriculum', 'label' => 'Curriculum View', 'icon' => 'bi-book'],
    ]
    : [
        ['page' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-house-door'],
        ['page' => 'students', 'label' => 'Students', 'icon' => 'bi-people'],
        ['page' => 'batch_student_enrollment', 'label' => 'Batch Enrollment', 'icon' => 'bi-cloud-upload'],
        ['page' => 'reports', 'label' => 'Reports', 'icon' => 'bi-bar-chart-line'],
        ['page' => 'curriculum', 'label' => 'Curriculum', 'icon' => 'bi-book'],
        ['page' => 'teacher_grades', 'label' => 'Teacher Grades', 'icon' => 'bi-journal-check'],
        ['page' => 'teacher_management', 'label' => 'Teacher Accounts', 'icon' => 'bi-person-badge'],
    ];

// Administration is intentionally visible only to the super admin.
// The route still performs requireSuperAdmin(), so hiding the link is
// only a UI convenience and is not a security boundary.

// Flash message icon map
$flashIconMap = [
    'success' => 'bi-check-circle-fill',
    'danger'  => 'bi-x-circle-fill',
    'warning' => 'bi-exclamation-triangle-fill',
    'info'    => 'bi-info-circle-fill',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="BSCS Academic Advising — Program Head Decision Support System">
  <title><?= sanitize($page_title ?? 'Dashboard') ?> — BSCS Advisor</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;1,9..40,400&display=swap" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <?php if ($currentPage === 'teacher_grades'): ?>
  <link href="assets/css/teacher-portal.css" rel="stylesheet">
  <?php endif; ?>
</head>
<body class="<?= $hideSidebar ? 'no-sidebar' : '' ?>">

<a href="#mainContent" class="skip-link">Skip to main content</a>

<?php if (!$hideSidebar): ?>
<!-- ═══════════════════════════════════════════════════════════════════════
     MOBILE SIDEBAR OVERLAY (backdrop that closes sidebar on tap)
═══════════════════════════════════════════════════════════════════════════ -->
<div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

<!-- ═══════════════════════════════════════════════════════════════════════
     MOBILE HAMBURGER TOGGLE BUTTON
═══════════════════════════════════════════════════════════════════════════ -->
<button class="sidebar-toggle" id="sidebarToggle" aria-label="Open navigation" aria-expanded="false" aria-controls="mainSidebar">
  <i class="bi bi-list" aria-hidden="true"></i>
</button>

<!-- ═══════════════════════════════════════════════════════════════════════
     LEFT SIDEBAR NAVIGATION
═══════════════════════════════════════════════════════════════════════════ -->
<nav class="sidebar" id="mainSidebar" role="navigation" aria-label="Main Navigation">

  <!-- Brand -->
  <div class="sidebar-header">
    <a href="index.php?page=dashboard" class="sidebar-brand" aria-label="BSCS Advisor — Home">
      <div class="brand-logo" aria-hidden="true">🎓</div>
      <div class="brand-text">
        <span class="brand-title">BSCS Advisor</span>
        <span class="brand-sub">Program Head Portal</span>
      </div>
    </a>
  </div>

  <!-- Nav links -->
  <div class="sidebar-content">
    <ul class="sidebar-links" role="menubar">
      <?php foreach ($navItems as $item): ?>
      <li role="none">
        <a href="index.php?page=<?= sanitize($item['page']) ?>"
           class="sidebar-link <?= $currentPage === $item['page'] ? 'active' : '' ?>"
           role="menuitem"
           <?= $currentPage === $item['page'] ? 'aria-current="page"' : '' ?>>
          <i class="bi <?= sanitize($item['icon']) ?>" aria-hidden="true"></i>
          <span><?= sanitize($item['label']) ?></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <!-- User info + Logout -->
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="user-avatar" aria-hidden="true">
        <?= strtoupper(substr(sanitize($_SESSION['username'] ?? 'A'), 0, 1)) ?>
      </div>
      <div class="user-info">
        <div class="user-name"><?= sanitize($_SESSION['username'] ?? 'Admin') ?></div>
        <div class="user-role">
          <?= isSuperAdmin() ? 'Super Admin' : 'BSCS Adviser' ?>
        </div>
      </div>
    </div>

    <form method="POST" action="index.php" style="margin:0;">
      <input type="hidden" name="action"     value="logout">
      <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
      <button type="submit" class="sidebar-logout" title="Sign Out">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
        <span>Sign Out</span>
      </button>
    </form>
  </div>

</nav>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════════════
     PAGE WRAPPER  (content area — offset right of the sidebar)
═══════════════════════════════════════════════════════════════════════════ -->
<div id="page-wrapper">

  <!-- Sticky Page Header -->
  <div class="page-header-bar">
    <div class="page-header-inner">
      <div class="page-title-area">
        <h1 class="page-h1"><?= sanitize($page_title ?? 'Dashboard') ?></h1>
        <?php if (isset($page_subtitle)): ?>
        <p class="page-subtitle"><?= sanitize($page_subtitle) ?></p>
        <?php endif; ?>
      </div>
      <div class="page-header-meta">
        <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>
        <?= sanitize(date('M j, Y')) ?>
        <span class="d-none d-md-inline ms-2 text-muted">
          <?= sanitize(APP_ACADEMIC_YEAR) ?> · <?= sanitize(APP_SEMESTER) ?>
        </span>
      </div>
    </div>
  </div>

  <!-- Flash Messages -->
  <?php if (!empty($flashMsgs)): ?>
  <div class="flash-zone" role="alert" aria-live="polite">
    <?php foreach ($flashMsgs as $fm):
      $safeType = $alertTypeMap[$fm['type']] ?? 'info';
      $icon     = $flashIconMap[$safeType]   ?? 'bi-info-circle-fill';
    ?>
    <div class="alert alert-<?= $safeType ?> alert-dismissible fade show flash-msg" role="alert">
      <i class="bi <?= $icon ?> me-2" aria-hidden="true"></i>
      <?= sanitize($fm['msg']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss"></button>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Main Content -->
  <main class="main-body" id="mainContent" role="main" tabindex="-1">
    <?php // THIS is where the selected view appears: index.php -> views/<page>.php -> $content -> printed here. ?>
    <?= $content ?? '' ?>
  </main>

  <!-- Footer -->
  <footer class="app-footer">
    <span>BSCS Academic Advising System</span>
    <span class="footer-sep">·</span>
    <span>v<?= sanitize(APP_VERSION) ?></span>
    <span class="footer-sep">·</span>
    <span>AY <?= sanitize(APP_ACADEMIC_YEAR) ?></span>
    <span class="footer-sep">·</span>
    <span>Program Head Portal</span>
  </footer>

</div><!-- /#page-wrapper -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/main.js"></script>

<!-- Sidebar mobile toggle script -->
<script>
(function () {
  'use strict';

  var toggle  = document.getElementById('sidebarToggle');
  var overlay = document.getElementById('sidebarOverlay');
  var body    = document.body;

  // Guard: on sidebar-free pages (e.g. the student list) these elements
  // are never rendered, so there is nothing to wire up.
  if (!toggle || !overlay) { return; }

  /** Open the sidebar on mobile */
  function openSidebar() {
    body.classList.add('sidebar-open');
    overlay.classList.add('active');
    toggle.setAttribute('aria-expanded', 'true');
    toggle.querySelector('i').className = 'bi bi-x-lg';
  }

  /** Close the sidebar on mobile */
  function closeSidebar() {
    body.classList.remove('sidebar-open');
    overlay.classList.remove('active');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.querySelector('i').className = 'bi bi-list';
  }

  /** Toggle on hamburger click */
  toggle.addEventListener('click', function () {
    if (body.classList.contains('sidebar-open')) {
      closeSidebar();
    } else {
      openSidebar();
    }
  });

  /** Close when overlay is tapped */
  overlay.addEventListener('click', closeSidebar);

  /** Close when Escape key is pressed */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && body.classList.contains('sidebar-open')) {
      closeSidebar();
    }
  });
}()); // end of sidebar IIFE (open/close/Escape handlers)
</script>

</body><!-- /body: page = sidebar + header + $content (the view) + footer -->
</html>
