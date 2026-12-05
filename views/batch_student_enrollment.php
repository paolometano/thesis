<?php
// PRESENTATION: Batch student-import workflow.
// Shows the CSV template, preview validation, import confirmation, and errors.
// BUTTON FLOW:
// - Upload Preview -> batch_student_upload -> validate/upload temp CSV -> session preview.
// - Confirm Import -> batch_student_confirm -> importPreview -> students/import_batches/errors.
defined('APP_ROOT') or die('Direct access not permitted.');

$page_title = 'Batch Student Enrollment';
$page_subtitle = 'Upload and import entire BSCS class lists';
$csrfToken = generateCsrfToken();
$preview = $importPreview ?? null;
$confirmToken = (string)($importConfirmToken ?? '');
$result = $importResult ?? null;
$history = $importHistory ?? [];

ob_start();
?>
<div class="container-fluid py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
      <h2 class="h4 fw-bold mb-1">Batch Student Enrollment</h2>
      <p class="text-muted mb-0">Validate a class list before adding valid records.</p>
    </div>
    <a class="btn btn-outline-primary" href="index.php?page=batch_student_enrollment&amp;download=template">
      <i class="bi bi-download me-1"></i>Download CSV Template
    </a>
  </div>

  <?php if (is_array($result)): ?>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white"><h3 class="h5 mb-0">Enrollment Import Report</h3></div>
    <div class="card-body">
      <div class="row g-3 mb-3">
        <?php foreach (
          [
            'Total Records Processed' => (int)$result['total'],
            'Successfully Imported' => (int)$result['success'],
            'Rejected Records' => (int)$result['rejected'],
            'Duplicate Records' => (int)$result['duplicate'],
            'Failed Records' => (int)$result['failed'],
          ] as $label => $value
        ): ?>
        <div class="col-md">
          <div class="border rounded p-3 text-center h-100">
            <div class="text-muted small"><?= sanitize($label) ?></div>
            <div class="fs-4 fw-bold"><?= number_format($value) ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($result['batch_id'])): ?>
      <a class="btn btn-outline-danger" href="index.php?page=batch_student_enrollment&amp;download=batch-errors&amp;batch_id=<?= (int)$result['batch_id'] ?>">
        <i class="bi bi-download me-1"></i>Download Error Report
      </a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white"><h3 class="h5 mb-0">Upload Class List</h3></div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
        <input type="hidden" name="action" value="batch_student_upload">
        <div class="col-md-8">
          <label class="form-label">CSV file</label>
          <input class="form-control" type="file" name="csv_file" accept=".csv,text/csv" required>
          <div class="form-text">Maximum 5 MB. Use the downloaded template and save as CSV.</div>
        </div>
        <div class="col-md-4">
          <button class="btn btn-primary w-100" type="submit">
            <i class="bi bi-upload me-1"></i>Upload and Preview
          </button>
        </div>
      </form>
    </div>
  </div>

  <?php if (is_array($preview)): ?>
  <?php $totals = $preview['totals']; ?>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h3 class="h5 mb-0">Import Preview</h3>
      <a class="btn btn-sm btn-outline-danger" href="index.php?page=batch_student_enrollment&amp;download=preview-errors">
        <i class="bi bi-download me-1"></i>Download Error Report
      </a>
    </div>
    <div class="card-body">
      <div class="row g-3 mb-4">
        <?php foreach (
          [
            'Total Rows' => (int)$totals['total'],
            'Valid Rows' => (int)$totals['valid'],
            'Invalid Rows' => (int)$totals['invalid'],
            'Duplicate Rows' => (int)$totals['duplicate'],
            'Existing Student Records' => (int)$totals['existing'],
          ] as $label => $value
        ): ?>
        <div class="col-md">
          <div class="border rounded p-3 text-center h-100">
            <div class="text-muted small"><?= sanitize($label) ?></div>
            <div class="fs-5 fw-bold"><?= number_format($value) ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead class="table-light">
            <tr>
              <th>Row</th><th>Student ID</th><th>Student Name</th><th>Year</th><th>Section</th>
              <th>Academic Year</th><th>Semester</th><th>Validation Status</th><th>Error Details</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($preview['rows'] as $row): ?>
            <?php
              $badge = match ($row['status']) {
                'VALID' => 'success',
                'DUPLICATE', 'EXISTING' => 'warning',
                default => 'danger',
              };
            ?>
            <tr>
              <td><?= (int)$row['row_number'] ?></td>
              <td><code><?= sanitize($row['student_no']) ?></code></td>
              <td><?= sanitize($row['full_name']) ?></td>
              <td><?= (int)$row['year_level'] ?></td>
              <td><?= sanitize($row['section']) ?></td>
              <td><?= sanitize($row['academic_year']) ?></td>
              <td><?= (int)$row['semester'] ?></td>
              <td><span class="badge text-bg-<?= $badge ?>"><?= sanitize($row['status']) ?></span></td>
              <td class="small text-danger"><?= sanitize($row['errors'] ? implode(' ', $row['errors']) : 'No errors') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <form method="post" id="confirmImportForm">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
        <input type="hidden" name="action" value="batch_student_confirm">
        <input type="hidden" name="confirm_token" value="<?= sanitize($confirmToken) ?>">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#confirmImportModal"
          <?= (int)$totals['valid'] === 0 ? 'disabled' : '' ?>>
          <i class="bi bi-check2-circle me-1"></i>Confirm Import
        </button>
      </form>
    </div>
  </div>

  <div class="modal fade" id="confirmImportModal" tabindex="-1" aria-labelledby="confirmImportModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header"><h2 class="modal-title fs-5" id="confirmImportModalLabel">Confirm Batch Import</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          Exactly <strong><?= number_format((int)$totals['valid']) ?></strong> valid student record(s) will be imported.
          Existing and invalid records will not be overwritten or imported.
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-success" onclick="document.getElementById('confirmImportForm').submit()">Confirm and Import</button>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h3 class="h5 mb-0">Import History</h3></div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Batch ID</th><th>Filename</th><th>Date and Time</th><th>Total</th><th>Successful</th><th>Rejected</th><th>Duplicates</th><th>Status</th><th>Report</th></tr></thead>
        <tbody>
        <?php foreach ($history as $batch): ?>
          <tr>
            <td><code>#<?= (int)$batch['import_batch_id'] ?></code></td>
            <td><?= sanitize($batch['original_filename']) ?></td>
            <td><?= sanitize($batch['created_at']) ?></td>
            <td><?= (int)$batch['total_rows'] ?></td>
            <td><?= (int)$batch['success_rows'] ?></td>
            <td><?= (int)$batch['rejected_rows'] ?></td>
            <td><?= (int)$batch['duplicate_rows'] ?></td>
            <td><?= sanitize($batch['status']) ?></td>
            <td><a class="btn btn-sm btn-outline-danger" href="index.php?page=batch_student_enrollment&amp;download=batch-errors&amp;batch_id=<?= (int)$batch['import_batch_id'] ?>">Error CSV</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$history): ?>
          <tr><td colspan="9" class="text-muted text-center py-4">No batch imports have been recorded.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();
include APP_ROOT . '/views/layout.php';
