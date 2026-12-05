<?php
/*
 * SYSTEM FLOW: Batch student CSV import
 * - Validate template headers and each row before database changes.
 * - Preview valid and invalid rows for review by the Program Head.
 * - Confirm the preview to create students and record an import batch.
 * - Persist row-level errors so they can be downloaded for correction.
 *
 * Rows are validated fully before confirmation; import methods should not
 * silently accept malformed student identifiers or curriculum references.
 */
declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

class StudentImport
{
    /*
     * FUNCTION / DATABASE MAP
     * preview: read/validate CSV, existing student IDs, and curriculum versions.
     * importPreview: transactionally INSERT import_batches, students, and row errors.
     * csvFormulaSafe: escape spreadsheet formula characters; display/download protection.
     *
     * Flow: batch upload button -> uploaded CSV -> preview session
     * -> Confirm button -> importPreview -> students/import_batches/import_batch_errors
     * -> success/error preview -> batch enrollment view refresh.
     */
    public const HEADERS = [
        'Student ID',
        'Last Name',
        'First Name',
        'Middle Name',
        'Year Level',
        'Section',
        'Academic Year',
        'Semester',
        'Curriculum Version',
    ];

    public static function preview(string $path): array
    {
        $handle = fopen($path, 'rb');
        if (!$handle) {
            throw new RuntimeException('The uploaded CSV could not be opened.');
        }

        $rows = [];
        $header = fgetcsv($handle);
        if (!is_array($header)) {
            fclose($handle);
            throw new RuntimeException('The CSV file is empty or invalid.');
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $normalizedHeader = array_map(
            static fn(string $value): string => strtolower(trim(preg_replace('/\s+/', ' ', $value))),
            $header
        );
        $requiredHeaders = [
            'student id',
            'last name',
            'first name',
            'middle name',
            'year level',
            'section',
            'academic year',
            'semester',
            'curriculum version',
        ];
        if ($normalizedHeader !== $requiredHeaders) {
            fclose($handle);
            throw new RuntimeException('CSV headers do not match the required template.');
        }

        $existingNos = [];
        foreach (dbQuery('SELECT student_no FROM students') as $existing) {
            $existingNos[strtoupper(trim((string)$existing['student_no']))] = true;
        }
        $curriculumVersions = [];
        foreach (dbQuery('SELECT curriculum_version_id, version_code, is_active FROM curriculum_versions') as $version) {
            $code = strtoupper(trim((string)$version['version_code']));
            $curriculumVersions[$code] = [
                'id' => (int)$version['curriculum_version_id'],
                'active' => (int)$version['is_active'] === 1,
            ];
        }

        $firstSeen = [];
        $rowNumber = 1;
        while (($data = fgetcsv($handle)) !== false) {
            $rowNumber++;
            if (count($data) === 1 && trim((string)$data[0]) === '') {
                continue;
            }
            $values = array_pad($data, 9, '');
            $studentNo = cleanStudentNo((string)$values[0]);
            $lastName = cleanStr((string)$values[1], 60);
            $firstName = cleanStr((string)$values[2], 60);
            $middleName = cleanStr((string)$values[3], 5);
            $yearLevel = cleanInt($values[4] ?? 0);
            $section = cleanStr((string)$values[5], 30);
            $academicYear = cleanStr((string)$values[6], 20);
            $semester = cleanInt($values[7] ?? 0);
            $curriculumCode = strtoupper(cleanStr((string)$values[8], 40));

            $errors = [];
            if ($studentNo === '') {
                $errors[] = 'Student ID is required and must use letters, digits, or hyphens.';
            }
            if ($lastName === '') {
                $errors[] = 'Last Name is required.';
            }
            if ($firstName === '') {
                $errors[] = 'First Name is required.';
            }
            if ($yearLevel < 1 || $yearLevel > 4) {
                $errors[] = 'Year Level must be 1, 2, 3, or 4.';
            }
            if ($section === '' || mb_strlen($section) > 30 || preg_match('/[\r\n<>]/', $section)) {
                $errors[] = 'Section is required and must be 30 characters or fewer.';
            }
            if (!preg_match('/^(\d{4})-(\d{4})$/', $academicYear, $yearMatch) ||
                (int)$yearMatch[2] !== (int)$yearMatch[1] + 1) {
                $errors[] = 'Academic Year must use the format YYYY-YYYY.';
            }
            if (!in_array($semester, [1, 2, 3], true)) {
                $errors[] = 'Semester must be 1, 2, or 3.';
            }

            $curriculumVersionId = null;
            if ($curriculumCode !== '') {
                if (!isset($curriculumVersions[$curriculumCode])) {
                    $errors[] = 'Curriculum Version does not exist.';
                } elseif (!$curriculumVersions[$curriculumCode]['active']) {
                    $errors[] = 'Curriculum Version is inactive.';
                } else {
                    $curriculumVersionId = $curriculumVersions[$curriculumCode]['id'];
                }
            }

            $isInFileDuplicate = false;
            if ($studentNo !== '') {
                if (isset($firstSeen[$studentNo])) {
                    $isInFileDuplicate = true;
                } else {
                    $firstSeen[$studentNo] = $rowNumber;
                }
            }
            $isExisting = $studentNo !== '' && isset($existingNos[$studentNo]);

            if ($isInFileDuplicate) {
                $errors[] = 'Student ID is duplicated in this uploaded file.';
            }
            if ($isExisting) {
                $errors[] = 'Student ID already exists in the database.';
            }

            $fullName = trim($lastName . ', ' . $firstName . ($middleName !== '' ? ' ' . $middleName : ''));
            if (mb_strlen($fullName) > 120) {
                $errors[] = 'Combined student name must be 120 characters or fewer.';
            }

            $category = 'VALID';
            if ($isInFileDuplicate) {
                $category = 'DUPLICATE';
            } elseif ($isExisting) {
                $category = 'EXISTING';
            } elseif ($errors !== []) {
                $category = 'INVALID';
            }

            $rows[] = [
                'row_number' => $rowNumber,
                'student_no' => $studentNo,
                'last_name' => $lastName,
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'full_name' => $fullName,
                'year_level' => $yearLevel,
                'section' => $section,
                'academic_year' => $academicYear,
                'semester' => $semester,
                'curriculum_code' => $curriculumCode,
                'curriculum_version_id' => $curriculumVersionId,
                'status' => $category,
                'errors' => $errors,
            ];
        }
        fclose($handle);

        // Mark every occurrence of a repeated Student ID as duplicate, not only
        // the rows after the first occurrence.
        foreach ($rows as &$row) {
            if ($row['student_no'] === '') {
                continue;
            }
            $occurrences = 0;
            foreach ($rows as $candidate) {
                if ($candidate['student_no'] === $row['student_no']) {
                    $occurrences++;
                }
            }
            if ($occurrences > 1) {
                if (!in_array('Student ID is duplicated in this uploaded file.', $row['errors'], true)) {
                    $row['errors'][] = 'Student ID is duplicated in this uploaded file.';
                }
                $row['status'] = 'DUPLICATE';
            }
        }
        unset($row);

        $valid = array_filter($rows, static fn(array $row): bool => $row['status'] === 'VALID');
        $duplicate = array_filter($rows, static fn(array $row): bool => $row['status'] === 'DUPLICATE');
        $existing = array_filter($rows, static fn(array $row): bool => $row['status'] === 'EXISTING');
        $invalid = array_filter($rows, static fn(array $row): bool => $row['status'] === 'INVALID');

        $duplicateRows = count($duplicate);
        foreach ($rows as $row) {
            if ($row['status'] !== 'DUPLICATE' && $row['student_no'] !== '' &&
                self::countOccurrences($rows, $row['student_no']) > 1) {
                $duplicateRows++;
            }
        }
        $duplicateRows = count(array_values(array_filter(
            $rows,
            static function (array $row) use ($rows): bool {
                if ($row['student_no'] === '') {
                    return false;
                }
                $count = 0;
                foreach ($rows as $candidate) {
                    if ($candidate['student_no'] === $row['student_no']) {
                        $count++;
                    }
                }
                return $count > 1;
            }
        )));

        return [
            'rows' => $rows,
            'totals' => [
                'total' => count($rows),
                'valid' => count($valid),
                'invalid' => count($invalid),
                'duplicate' => $duplicateRows,
                'existing' => count($existing),
            ],
        ];
    } // end of preview()

    private static function countOccurrences(array $rows, string $studentNo): int
    {
        $count = 0;
        foreach ($rows as $row) {
            if ($row['student_no'] === $studentNo) {
                $count++;
            }
        }
        return $count;
    } // end of countOccurrences()

    public static function importPreview(array $preview, string $uploadedBy, string $filename): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        $batchId = null;
        $success = 0;
        $failed = 0;
        $duplicate = 0;
        $errors = [];

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO import_batches
                 (import_type, uploaded_by, original_filename, total_rows, success_rows, rejected_rows, failed_rows, duplicate_rows, status)
                 VALUES (?, ?, ?, ?, 0, 0, 0, 0, ?)'
            );
            $stmt->execute([
                'STUDENT',
                $uploadedBy,
                basename($filename),
                count($preview['rows']),
                'PROCESSING',
            ]);
            $batchId = (int)$pdo->lastInsertId();

            $insert = $pdo->prepare(
                'INSERT INTO students
                 (student_no, full_name, year_level, section, academic_year, semester, curriculum_version_id, is_transferee)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0)'
            );
            $errorInsert = $pdo->prepare(
                'INSERT INTO import_batch_errors
                 (import_batch_id, row_number, student_no, full_name, error_category, error_details)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );

            foreach ($preview['rows'] as $row) {
                if ($row['status'] !== 'VALID') {
                    $category = match ($row['status']) {
                        'DUPLICATE' => 'DUPLICATE',
                        'EXISTING' => 'EXISTING',
                        default => 'INVALID',
                    };
                    $details = $row['errors'] !== []
                        ? implode(' ', $row['errors'])
                        : 'Record was rejected by preview validation.';
                    $errorInsert->execute([
                        $batchId,
                        $row['row_number'],
                        $row['student_no'] ?: null,
                        $row['full_name'] ?: null,
                        $category,
                        mb_substr($details, 0, 500),
                    ]);
                    $failed++;
                    if ($category === 'DUPLICATE') {
                        $duplicate++;
                    }
                    continue;
                }

                try {
                    $insert->execute([
                        $row['student_no'],
                        $row['full_name'],
                        $row['year_level'],
                        $row['section'],
                        $row['academic_year'],
                        $row['semester'],
                        $row['curriculum_version_id'],
                    ]);
                    $success++;
                } catch (PDOException $e) {
                    if ((int)$e->errorInfo[1] === 1062) {
                        $duplicate++;
                        $failed++;
                        $errorInsert->execute([
                            $batchId,
                            $row['row_number'],
                            $row['student_no'],
                            $row['full_name'],
                            'DUPLICATE',
                            'Student ID already exists in the database.',
                        ]);
                    } else {
                        throw $e;
                    }
                }
            }

            $rejected = $failed;
            $status = $failed === 0 ? 'COMPLETED' : ($success > 0 ? 'PARTIAL' : 'FAILED');
            $update = $pdo->prepare(
                'UPDATE import_batches
                 SET success_rows=?, rejected_rows=?, failed_rows=?, duplicate_rows=?, status=?
                 WHERE import_batch_id=?'
            );
            $update->execute([$success, $rejected, $failed, $duplicate, $status, $batchId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            appLog('error', 'Batch student import transaction rolled back', [
                'uploaded_by' => $uploadedBy,
                'filename' => basename($filename),
            ]);
            throw new RuntimeException('A critical database error occurred. No records were imported.');
        }

        Student::invalidateCache();
        return [
            'batch_id' => $batchId,
            'total' => count($preview['rows']),
            'success' => $success,
            'rejected' => $failed,
            'duplicate' => $duplicate,
            'failed' => $failed,
            'status' => $status,
        ];
    } // end of importPreview()

    public static function csvFormulaSafe(mixed $value): string
    {
        $text = (string)$value;
        if ($text !== '' && (
            str_starts_with($text, '=') ||
            str_starts_with($text, '+') ||
            str_starts_with($text, '-') ||
            str_starts_with($text, '@') ||
            str_starts_with($text, "\t") ||
            str_starts_with($text, "\r")
        )) {
            return "'" . $text;
        }
        return $text;
    } // end of csvFormulaSafe()
}
