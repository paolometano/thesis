<?php
// PRESENTATION: Application error or route fallback.
// Displays a safe, non-sensitive message instead of a framework traceback.
/**
 * views/error.php
 * ----------------
 * Generic error page — 404 and other HTTP errors.
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$page_title = 'Page Not Found';

ob_start(); ?>

<div class="text-center py-5">
  <div style="font-size:5rem;" aria-hidden="true">⚠️</div>
  <h2 class="mt-3">Page Not Found</h2>
  <p class="text-muted">The page you're looking for doesn't exist or has been moved.</p>
  <a href="index.php" class="btn btn-primary mt-3">
    <i class="bi bi-house" aria-hidden="true"></i> Return to Dashboard
  </a>
</div>

<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
