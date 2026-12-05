<?php
// PRESENTATION: Printable export layout.
// Receives a finalized student audit and renders it as a downloadable/printable report.
/**
 * views/export.php
 * ----------------
 * HTML Student Academic Audit Report
 */

defined('APP_ROOT') or die('Direct access not permitted.');

$yearLabels = [
    1 => '1st Year',
    2 => '2nd Year',
    3 => '3rd Year',
    4 => '4th Year'
];

$semLabels = [
    1 => 'First Semester',
    2 => 'Second Semester'
];

$gwaDisp = $gwa !== null ? number_format($gwa, 1) : '—';

$rawGrades = Grade::getForStudent((int)$student['student_id']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>
  Academic Audit Report -
  <?= sanitize($student['full_name'] ?? '') ?>
</title>

<style>
* {
  box-sizing: border-box;
}

body {
  margin: 0;
  padding: 30px;
  background: #f5f6f8;
  color: #212529;
  font-family: Arial, Helvetica, sans-serif;
  font-size: 13px;
  line-height: 1.4;
}

.report {
  max-width: 1200px;
  margin: 0 auto;
  background: #fff;
  padding: 35px;
  box-shadow: 0 2px 10px rgba(0,0,0,.08);
}

/* Header */

.report-header {
  border-bottom: 3px solid #0d6efd;
  padding-bottom: 18px;
  margin-bottom: 20px;
}

.report-title {
  font-size: 24px;
  font-weight: 700;
  margin: 0 0 5px;
}

.report-subtitle {
  color: #6c757d;
  font-size: 13px;
}

/* Student information */

.student-info {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 20px;
}

.info-box {
  border: 1px solid #dee2e6;
  border-radius: 6px;
  padding: 12px;
  background: #fafafa;
}

.info-label {
  font-size: 10px;
  text-transform: uppercase;
  color: #6c757d;
  font-weight: 700;
  margin-bottom: 4px;
}

.info-value {
  font-size: 14px;
  font-weight: 600;
}

/* Risk */

.risk-box {
  border-radius: 6px;
  padding: 12px 15px;
  margin-bottom: 20px;
  font-weight: 600;
}

.risk-high {
  background: #f8d7da;
  color: #842029;
  border: 1px solid #f1aeb5;
}

.risk-medium {
  background: #fff3cd;
  color: #664d03;
  border: 1px solid #ffecb5;
}

.risk-low {
  background: #d1e7dd;
  color: #0f5132;
  border: 1px solid #a3cfbb;
}

/* Advisor */

.advisor {
  border-left: 4px solid #0d6efd;
  background: #f8f9fa;
  padding: 12px 15px;
  margin-bottom: 20px;
}

/* Sections */

.section {
  margin-bottom: 22px;
  page-break-inside: avoid;
  overflow-x: auto;
}

.section-header {
  background: #f1f3f5;
  border: 1px solid #dee2e6;
  padding: 10px 12px;
  font-size: 15px;
  font-weight: 700;
}

/* Tables */

table {
  width: 100%;
  border-collapse: collapse;
}

th {
  background: #212529;
  color: #fff;
  font-size: 11px;
  text-transform: uppercase;
  padding: 8px;
  text-align: left;
}

td {
  border: 1px solid #dee2e6;
  padding: 7px 8px;
  vertical-align: middle;
}

.text-center {
  text-align: center;
}

.text-right {
  text-align: right;
}

.course-code {
  font-weight: 700;
  color: #0d6efd;
}

.passed {
  color: #198754;
  font-weight: 700;
}

.failed {
  color: #dc3545;
  font-weight: 700;
}

.eligible {
  color: #0d6efd;
  font-weight: 700;
}

.inc {
  color: #fd7e14;
  font-weight: 700;
}

.dropped {
  color: #6c757d;
  font-weight: 700;
}

.credited {
  color: #0dcaf0;
  font-weight: 700;
}

.needs {
  display: block;
  color: #997404;
  font-size: 11px;
  margin-top: 3px;
}

/* Summary */

.summary {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-top: 25px;
}

.summary-box {
  border: 1px solid #dee2e6;
  border-radius: 6px;
  padding: 15px;
  text-align: center;
}

.summary-value {
  font-size: 22px;
  font-weight: 700;
}

.summary-label {
  color: #6c757d;
  font-size: 11px;
}

/* Grading scale */

.grading-scale {
  margin-top: 20px;
  padding: 12px;
  background: #f8f9fa;
  border: 1px solid #dee2e6;
  font-size: 11px;
}

/* Print */

.print-buttons {
  max-width: 1200px;
  margin: 0 auto 15px;
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.print-buttons button {
  border: 0;
  padding: 9px 15px;
  border-radius: 5px;
  cursor: pointer;
  background: #0d6efd;
  color: white;
}

.print-buttons a {
  text-decoration: none;
  padding: 9px 15px;
  border-radius: 5px;
  background: #6c757d;
  color: white;
}

@media print {

  body {
    background: white;
    padding: 0;
  }

  .report {
    max-width: none;
    box-shadow: none;
    padding: 0;
  }

  .print-buttons {
    display: none;
  }

  .section {
    page-break-inside: avoid;
  }

  table {
    page-break-inside: auto;
  }

  tr {
    page-break-inside: avoid;
    page-break-after: auto;
  }

  @page {
    size: A4 landscape;
    margin: 12mm;
  }
}

@media (max-width: 768px) {

  body {
    padding: 10px;
  }

  .report {
    padding: 15px;
  }

  .student-info,
  .summary {
    grid-template-columns: repeat(2, 1fr);
  }

  .section table {
    min-width: 900px;
  }

  .print-buttons {
    justify-content: stretch;
  }

  .print-buttons button,
  .print-buttons a {
    flex: 1 1 auto;
    text-align: center;
  }
}
</style>
</head>

<body>

<div class="print-buttons">
  <button onclick="window.print()">
    Print / Save as PDF
  </button>

  <a href="javascript:window.close()">
    Close
  </a>
</div>

<div class="report">

  <!-- Header -->

  <div class="report-header">
    <h1 class="report-title">
      BSCS Academic Advising System
    </h1>

    <div class="report-subtitle">
      Choke-Point Academic Audit Report
    </div>
  </div>

  <!-- Student Information -->

  <div class="student-info">

    <div class="info-box">
      <div class="info-label">Student</div>
      <div class="info-value">
        <?= sanitize($student['full_name']) ?>
      </div>
    </div>

    <div class="info-box">
      <div class="info-label">Student Number</div>
      <div class="info-value">
        <?= sanitize($student['student_no']) ?>
      </div>
    </div>

    <div class="info-box">
      <div class="info-label">Section</div>
      <div class="info-value">
        <?= sanitize($student['section'] ?: '—') ?>
      </div>
    </div>

    <div class="info-box">
      <div class="info-label">GWA / GPE</div>
      <div class="info-value">
        <?= $gwaDisp ?>
      </div>
    </div>

  </div>

  <!-- Risk -->

  <div class="risk-box risk-<?= strtolower($risk) ?>">
    Risk Level:
    <?= sanitize($risk) ?> RISK
    <?php if (($status ?? '') === 'Needs Back Subject / Summer Class'): ?>
    <br>Academic Status: <?= sanitize($status) ?>
    <?php elseif (($status ?? '') === 'At Risk'): ?>
    <br>Academic Status: <?= sanitize($status) ?>
    <?php endif; ?>
  </div>

  <!-- Rule-based advising recommendations -->

  <div class="advisor">
    <strong>Advising Recommendations:</strong>
    <?= sanitizeHtml($explain) ?>
  </div>

  <?php if (!empty($reportTransferCredits)): ?>
  <div class="section">
    <div class="section-header">Transfer Credit Subjects</div>
    <table>
      <thead>
        <tr>
          <th>External Subject Title</th>
          <th>Equivalent BSCS Course</th>
          <th style="width:100px;" class="text-center">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($reportTransferCredits as $credit): ?>
        <tr>
          <td><?= sanitize($credit['external_subject']) ?></td>
          <td>
            <span class="course-code"><?= sanitize($credit['course_code']) ?></span>
            — <?= sanitize($credit['equiv_title']) ?>
          </td>
          <td class="text-center"><?= sanitize($credit['status']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- Curriculum -->

  <?php foreach ($grouped as $yr => $sems): ?>

    <?php foreach ($sems as $sm => $coursesInSem): ?>

      <div class="section">

        <div class="section-header">
          <?= $yearLabels[$yr] ?? "Year {$yr}" ?>
          -
          <?= $semLabels[$sm] ?? "Semester {$sm}" ?>

          <span style="float:right;font-weight:normal;">
            <?= count($coursesInSem) ?> courses
          </span>
        </div>

        <table>

          <thead>
            <tr>
              <th style="width:110px;">Code</th>
              <th>Subject Title</th>
              <th style="width:60px;" class="text-center">Units</th>
              <th style="width:70px;" class="text-center">Grade</th>
              <th style="width:65px;" class="text-center">GPE</th>
              <th style="width:170px;">Remarks</th>
            </tr>
          </thead>

          <tbody>

          <?php foreach ($coursesInSem as $course): ?>

            <?php

            $st = $course['status'];
            $cid = (int)$course['course_id'];

            $gradeRow = $rawGrades[$cid] ?? null;

            $rawG = $gradeRow
                ? $gradeRow['raw_grade']
                : null;

            $gpe = $gradeRow
                ? $gradeRow['gpe']
                : null;

            $gText = $gradeRow
                ? $gradeRow['grade_text']
                : null;

            $isCredited = ($gText === 'CREDITED');

            $gradeDisp = $rawG !== null
                ? (string)$rawG
                : ($gText ?? '—');

            $gpeDisp = $gpe !== null
                ? number_format((float)$gpe, 1)
                : ($gText ?? '—');

            if ($gText === 'INC') {
                $remarks = 'INC';
                $remarkClass = 'inc';

            } elseif ($gText === 'DRP') {
                $remarks = 'DRP';
                $remarkClass = 'dropped';

            } elseif ($gText === 'CREDITED') {
                $remarks = 'CREDITED';
                $remarkClass = 'credited';

            } elseif ($rawG !== null) {

                if ($rawG >= MIN_PASSING_RAW) {
                    $remarks = 'PASSED';
                    $remarkClass = 'passed';
                } else {
                    $remarks = 'FAILED';
                    $remarkClass = 'failed';
                }

            } elseif (
                $st === STATUS_ELIGIBLE &&
                !empty($course['unmet_prerequisites'])
            ) {

                $remarks = 'ELIGIBLE';
                $remarkClass = 'eligible';

            } elseif ($st === STATUS_ELIGIBLE) {

                $remarks = 'ELIGIBLE';
                $remarkClass = 'eligible';

            } else {

                $remarks = 'Pending';
                $remarkClass = '';
            }

            ?>

            <tr>

              <td>
                <?php if ($course['is_choke']): ?>
                  ⚡
                <?php endif; ?>

                <span class="course-code">
                  <?= sanitize($course['course_code']) ?>
                </span>
              </td>

              <td>
                <?= sanitize($course['title']) ?>
              </td>

              <td class="text-center">
                <?= (int)$course['units'] ?>
              </td>

              <td class="text-center">

                <?php if ($isCredited): ?>

                  —

                <?php else: ?>

                  <?= sanitize($gradeDisp) ?>

                <?php endif; ?>

              </td>

              <td class="text-center">

                <?php if ($isCredited): ?>

                  —

                <?php else: ?>

                  <?= sanitize($gpeDisp) ?>

                <?php endif; ?>

              </td>

              <td>

                <span class="<?= $remarkClass ?>">
                  <?= $remarks ?>
                </span>

                <?php if (
                    $remarks === 'ELIGIBLE' &&
                    !empty($course['unmet_prerequisites'])
                ): ?>

                  <span class="needs">
                    Needs:
                    <?= sanitize(
                      implode(', ', $course['unmet_prerequisites'])
                    ) ?>
                  </span>

                <?php endif; ?>

              </td>

            </tr>

          <?php endforeach; ?>

          </tbody>

          <tfoot>

            <?php
              $semUnits =
                array_sum(
                  array_column(
                    $coursesInSem,
                    'units'
                  )
                );
            ?>

            <tr>
              <td colspan="2" class="text-right">
                <strong>Semester Total:</strong>
              </td>

              <td class="text-center">
                <strong><?= $semUnits ?></strong>
              </td>

              <td colspan="3"></td>
            </tr>

          </tfoot>

        </table>

      </div>

    <?php endforeach; ?>

  <?php endforeach; ?>

  <!-- Summary -->

  <div class="summary">

    <div class="summary-box">
      <div class="summary-value">
        <?= $gwaDisp ?>
      </div>
      <div class="summary-label">
        GWA (GPE)
      </div>
    </div>

    <div class="summary-box">
      <div class="summary-value">
        <?= (int)$summary['passed_units'] ?>
      </div>
      <div class="summary-label">
        Units Earned
      </div>
    </div>

    <div class="summary-box">
      <div class="summary-value">
        <?= (int)$failedCount ?>
      </div>
      <div class="summary-label">
        Failed Subjects
      </div>
    </div>

    <div class="summary-box">
      <div class="summary-value">
        <?= sanitize($standing) ?>
      </div>
      <div class="summary-label">
        Academic Standing
      </div>
    </div>

  </div>

  <!-- Grading Scale -->

  <div class="grading-scale">

    <strong>Official Grading Scale:</strong>

    100=1.0 ·
    99=1.1 ·
    98=1.2 ·
    97=1.3 ·
    96=1.4 ·
    95=1.5 ·
    94=1.6 ·
    93=1.7 ·
    92=1.8 ·
    91=1.9 ·
    90=2.0 ·
    89=2.1 ·
    88=2.2 ·
    87=2.3 ·
    86=2.4 ·
    85=2.5 ·
    84=2.6 ·
    83=2.7 ·
    82=2.8 ·
    81=2.9 ·
    80=3.0 ·
    79=3.1 ·
    78=3.2 ·
    77=3.3 ·
    76=3.4 ·
    75=3.5 ·
    <strong>74 and below = 5.0 (FAILED)</strong>

  </div>

</div>

</body>
</html>