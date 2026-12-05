<?php

    /*
     * SYSTEM FLOW: Main application entry point
     * 1. Bootstrap configuration, security, and models.
     * 2. Verify authentication and the user's role.
     * 3. Sanitize route parameters and dispatch POST actions or GET pages.
     * 4. Load data from models, apply RulesEngine checks, and render a view.
     *
     * This file is the central request dispatcher. Shared data-access and rule
     * logic belong in models; presentation belongs in the views/ directory.
     * ILONGGO: Una ihanda ang config kag seguridad; sunod usisaon ang session kag role;
     * limpyohan ang route/input; dayon i-dispatch ang POST actions ukon GET pages.
     * Ang controller nagakuha sang model data kag RulesEngine results antes mag-render
     * sang view. Ang mga database writes nagagamit sang prepared statements kag
     * nagabalik paagi sa flash message, redirect, JSON, ukon HTML response.
     */

    /*
     * BUTTON / DATABASE ACTION MAP
     * - Add/Edit/Delete Student:
     *   view form -> $_POST[action] -> Student::create/update/delete
     *   -> INSERT/UPDATE/DELETE students -> flash message -> redirect and reload view.
     * - Save Grades:
     *   manual entry is intentionally disabled; grades flow through teacher_portal.php
     *   -> TeacherAssessment -> teacher_grades/grades tables -> academic audit.
     * - Transfer Credit:
     *   transfer.php form -> add/update/status/delete -> transfer_credits table
     *   -> refresh transfer view -> approved credits are merged into Grade::getForStudent.
     * - Advising:
     *   audit/advising form -> RulesEngine audit + Grade summary -> advising_records insert
     *   -> status update on existing record -> audit view refresh.
     * - Teacher/Section/Account:
     *   management form -> teachers, teacher_assignments, program_heads, courses,
     *   prerequisites, password-reset, or admin_audit tables.
     *
     * Read flow:
     * - page query parameter -> $validPages -> GET switch -> SQL/model reads
     *   -> $content variable -> views/layout.php renders the selected view.
     *
     * Database flow:
     * - index.php/teacher_portal.php -> model or dbQuery/dbExecute/dbInsert
     *   -> PDO/MySQL prepared statements -> model/cache/result array
     *   -> flash/JSON/view response.
     */

    declare(strict_types=1);

    define('APP_ROOT', __DIR__);

    require_once APP_ROOT . '/config/app.php';
    require_once APP_ROOT . '/config/security.php';
    require_once APP_ROOT . '/models/Student.php';
    require_once APP_ROOT . '/models/Course.php';
    require_once APP_ROOT . '/models/Grade.php';
    require_once APP_ROOT . '/models/RulesEngine.php';
    require_once APP_ROOT . '/models/AdvisingRecord.php';
    require_once APP_ROOT . '/models/TeacherAdvising.php';
    require_once APP_ROOT . '/models/StudentImport.php';

    // ── Bootstrap ─────────────────────────────────────────────────────────────────
    // Set up the session, security headers, and global error handling before processing requests.
    // Inihahanda rito ang session, security headers, at error handling bago iproseso ang request.
    initSession();
    sendSecurityHeaders();
    setGlobalErrorHandlers();

    // ── Auth Guard ────────────────────────────────────────────────────────────────
    // Stop unauthenticated users from accessing the application.
    // Pinipigilan nito ang mga hindi naka-login na user na makapasok sa application.
    requireAuth();
    // WHY THIS FILE IS CALLED "index" / WHY home.php REDIRECTS HERE:
    // home.php only handles LOGIN. After a successful login it redirects to
    // index.php?page=dashboard (a fresh GET request). index.php is the FRONT CONTROLLER:
    //   1. requireAuth() above blocks anyone without a valid session (sent back to home.php).
    //   2. $page is read from the URL and checked against $validPages (whitelist).
    //   3. The matching 'case' loads data from models/ (MySQL via PDO prepared statements).
    //   4. The case includes ONE file from views/ - the view builds the HTML into $content
    //      and includes views/layout.php (sidebar + header + footer) to wrap it.
    // One entry point = one place for security checks, and views stay HTML-only.
    // ILONGGO: Ang home.php login lang; pagkatapos sang login, diri na ang tanan nga page.

    // A generated temporary password is made available to the Super Admin only for
    // the first rendered admin page. It is removed from the session immediately.
    $oneTimeTemporaryPassword = null;
    if (isSuperAdmin() && !empty($_SESSION['one_time_temporary_password'])) {
        $oneTimeTemporaryPassword = (string)$_SESSION['one_time_temporary_password'];
        unset($_SESSION['one_time_temporary_password']);
    }

    // ── Route Parameters ──────────────────────────────────────────────────────────
    // Read and sanitize the requested page, student ID, and HTTP method.
    // Kinukuha at nililinis nito ang hinihinging page, student ID, at HTTP method.
    $page      = cleanStr($_GET['page'] ?? 'dashboard', 50);
    $studentId = cleanInt($_GET['id']   ?? 0);
    $method    = $_SERVER['REQUEST_METHOD'];

    // Valid page whitelist
    // Allow only known routes; unknown page names safely fall back to the dashboard.
    // Mga kilalang route lang ang pinapayagan; ang hindi kilalang page ay ibinabalik sa dashboard.
    $validPages = [
        'dashboard', 'students', 'advising', 'audit', 'transfer',
        'curriculum', 'reports', 'export', 'manage_section',
        'get_section_risks', 'admin',
        'batch_student_enrollment', 'teacher_grades', 'teacher_management',
    ];
    if (!in_array($page, $validPages, true)) {
        $page = 'dashboard';
    }

    // Batch Student Enrollment: downloadable template and reports are served only
    // to authenticated Program Heads. Super Admins never receive these routes.
    if ($page === 'batch_student_enrollment' && ($download = cleanStr($_GET['download'] ?? '', 30)) !== '') {
        requireProgramHead();
        header('Content-Type: text/csv; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        if ($download === 'template') {
            header('Content-Disposition: attachment; filename="bscs_student_import_template.csv"');  // tell the browser to download a file instead of showing a page
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, StudentImport::HEADERS);
            fputcsv($out, ['2026-C-001', 'Dela Cruz', 'Juan', 'Q', 1, 'A', '2026-2027', 1, '']);
            fclose($out);
            exit;
        }
        if ($download === 'preview-errors') {
            $preview = $_SESSION['student_import_preview']['data'] ?? null;
            if (!is_array($preview)) {
                http_response_code(404);
                echo 'No preview error report is available.';
                exit;
            }
            header('Content-Disposition: attachment; filename="student_import_preview_errors.csv"');
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Row Number', 'Student ID', 'Student Name', 'Status', 'Error Details']);
            foreach ($preview['rows'] as $row) {
                if ($row['status'] !== 'VALID') {
                    fputcsv($out, [
                        $row['row_number'],
                        StudentImport::csvFormulaSafe($row['student_no']),
                        StudentImport::csvFormulaSafe($row['full_name']),
                        $row['status'],
                        implode(' ', $row['errors']),
                    ]);
                }
            }
            fclose($out);
            exit;
        }
        if ($download === 'batch-errors') {
            $batchId = cleanInt($_GET['batch_id'] ?? 0);
            if ($batchId <= 0) {
                http_response_code(404);
                echo 'Invalid import batch.';
                exit;
            }
            $batch = dbQuery(
                'SELECT import_batch_id FROM import_batches
                WHERE import_batch_id=? AND import_type=? AND uploaded_by=? LIMIT 1',
                [$batchId, 'STUDENT', (string)($_SESSION['program_head_id'] ?? '')]
            )[0] ?? null;
            if (!$batch) {
                http_response_code(404);
                echo 'Import report not found.';
                exit;
            }
            header('Content-Disposition: attachment; filename="student_import_batch_' . $batchId . '_errors.csv"');
            $errors = dbQuery(
                'SELECT row_number, student_no, full_name, error_category, error_details
                FROM import_batch_errors WHERE import_batch_id=? ORDER BY row_number',
                [$batchId]
            );
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Row Number', 'Student ID', 'Student Name', 'Status', 'Error Details']);
            foreach ($errors as $error) {
                fputcsv($out, [
                    $error['row_number'],
                    StudentImport::csvFormulaSafe($error['student_no']),
                    StudentImport::csvFormulaSafe($error['full_name']),
                    $error['error_category'],
                    $error['error_details'],
                ]);
            }
            fclose($out);
            exit;
        }
    }

    // ── AJAX: Section Risk Data ───────────────────────────────────────────────────
    // Load students in the requested section and return the high-risk summary as JSON.
    // Kinukuha ang mga estudyante sa seksyon at ibinabalik bilang JSON ang buod ng high-risk.
    if ($page === 'get_section_risks') {
        requireProgramHeadJson();
        header('Content-Type: application/json; charset=UTF-8');
        $yr  = cleanInt($_GET['year']    ?? 0);
        $sec = cleanStr($_GET['section'] ?? '', 30);
        if (!$yr || !$sec) {
            echo json_encode(['error' => 'Invalid parameters.', 'high_risk' => []]);
            exit;
        }
        try {
            $sectionStudents = Student::getBySectionAndYear($yr, $sec);
            $highRisk        = RulesEngine::getHighRiskInSection($sectionStudents);
            echo json_encode([
                'high_risk' => $highRisk,
                'count'     => count($highRisk),
                'total'     => count($sectionStudents),
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            appLog('error', 'AJAX get_section_risks: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Could not load risk data.', 'high_risk' => []]);
        }
        exit;
    }

    // ── POST Action Handler ───────────────────────────────────────────────────────
    // Handle form submissions only after verifying the request's CSRF token.
    // Pinoproseso lang ang form submission matapos mapatunayan ang CSRF token.
    if ($method === 'POST') {

        verifyCsrfToken();
        $action = cleanStr($_POST['action'] ?? '', 50);

        $studentActions = [
            'add_student', 'edit_student', 'delete_student', 'save_grades', 'view_section',
            'add_transfer_credit', 'update_transfer_subject', 'update_transfer_status',
            'delete_transfer_credit', 'record_advising', 'update_advising_status',
            'create_teacher_advising_request', 'reassign_teacher_advising_request',
            'batch_student_upload', 'batch_student_confirm',
        ];
        $adminActions = [
            'create_program_head', 'update_program_head', 'reset_program_head_password', 'delete_program_head',
            'save_course', 'review_password_reset', 'admin_delete_student',
        ];
        $teacherGradeActions = [
            'request_teacher_grade_correction',
            'create_teacher',
            'create_teacher_assignment',
            'deactivate_teacher_assignment',
        ];
        if (in_array($action, $studentActions, true)) requireProgramHead();
        if (in_array($action, $teacherGradeActions, true)) requireProgramHead();
        if (in_array($action, $adminActions, true)) requireSuperAdmin();

        /*
         * POST BUTTON DISPATCH:
         * Every hidden action=... field in a view identifies the branch below.
         * Each branch validates input, writes through a model/db helper, creates
         * an optional audit log, stores flash feedback, and redirects.
         * ILONGGO NGA MGA HAKBANG:
         * 1. Basahon ang action gikan sa form kag patun-an ang CSRF token.
         * 2. Usisaon kon Program Head ukon Super Admin ang nagahimo sang aksyon.
         * 3. I-validate kag limpyohan ang form fields antes tawgon ang model/database.
         * 4. Irekord ang resulta, ipakita ang mensahe, kag i-redirect sa updated nga view.
         *
         * Database ownership by action:
         * - create/edit/delete student: students (plus dependent grades/history)
         * - save grade: disabled here; teacher_portal owns teacher grade writes
         * - transfer actions: transfer_credits
         * - advising actions: advising_records / teacher_advising_requests
         * - account/curriculum actions: program_heads / courses / prerequisites
         * - teacher actions: teachers / teacher_assignments
         * - batch import: import_batches / import_batch_errors / students
         *
         * ILONGGO NGA ROUTE GUIDE:
         * create/deactivate teacher actions nagadumala sang accounts kag assignments;
         * batch_student_upload/confirm nagavalidate kag nagasave sang imports;
         * add/edit/delete_student nagabag-o sang student records; save_grades is guarded;
         * program-head/password/course actions nagadumala sang admin records;
         * transfer actions nagadumala sang credits; advising actions nagasave sang
         * interventions kag teacher requests; ang tagsa ka branch nagabalik sa page
         * paagi sa flash message kag redirect.
         */
        switch ($action) {

            case 'create_teacher':
                $employeeId = strtoupper(trim((string)($_POST['employee_id'] ?? '')));
                $username = cleanStr((string)($_POST['username'] ?? ''), 80);
                $firstName = cleanStr((string)($_POST['first_name'] ?? ''), 60);
                $lastName = cleanStr((string)($_POST['last_name'] ?? ''), 60);
                $middleInitial = cleanStr((string)($_POST['middle_initial'] ?? ''), 5);
                $password = (string)($_POST['initial_password'] ?? '');
                if ($employeeId === '' || $username === '' || $firstName === '' || $lastName === '' || strlen($password) < 8) {
                    flash('danger', 'Teacher ID, username, name, and an 8-character password are required.');
                } else {
                    try {
                        dbExecute(
                            'INSERT INTO teachers
                            (employee_id, username, first_name, last_name, middle_initial, password_hash, is_active)
                            VALUES (?, ?, ?, ?, ?, ?, 1)',
                            [$employeeId, $username, $firstName, $lastName, $middleInitial,
                            password_hash($password, PASSWORD_DEFAULT)]
                        );
                        flash('success', 'Teacher account created.');
                    } catch (Throwable $e) {
                        appLog('error', 'Could not create teacher account', ['error' => $e->getMessage()]);
                        flash('danger', 'Could not create teacher. Employee ID and username must be unique.');
                    }
                }
                redirect(['page' => 'teacher_management']);
                break;  // end of case 'create_teacher'

            case 'create_teacher_assignment':
                $teacherId = cleanInt($_POST['teacher_id'] ?? 0);
                $courseId = cleanInt($_POST['course_id'] ?? 0);
                $yearLevel = cleanInt($_POST['year_level'] ?? 0);
                $section = cleanStr((string)($_POST['section'] ?? ''), 30);
                $semester = cleanInt($_POST['semester'] ?? 0);
                $academicYear = cleanStr((string)($_POST['academic_year'] ?? ''), 20);
                if ($teacherId <= 0 || $courseId <= 0 || $yearLevel < 1 || $yearLevel > 4 ||
                    $section === '' || $semester < 1 || $semester > 3 || $academicYear === '') {
                    flash('danger', 'Complete all teacher assignment fields.');
                } else {
                    try {
                        dbExecute(
                            'INSERT INTO teacher_assignments
                            (teacher_id, course_id, year_level, section, semester, academic_year)
                            VALUES (?, ?, ?, ?, ?, ?)',
                            [$teacherId, $courseId, $yearLevel, $section, $semester, $academicYear]
                        );
                        flash('success', 'Teacher subject assignment saved.');
                    } catch (Throwable $e) {
                        flash('danger', 'Could not save assignment. It may already exist.');
                    }
                }
                redirect(['page' => 'teacher_management']);
                break;  // end of case 'create_teacher_assignment'

            case 'deactivate_teacher_assignment':
                $assignmentId = cleanInt($_POST['assignment_id'] ?? 0);
                if ($assignmentId > 0) {
                    dbExecute(
                        'UPDATE teacher_assignments SET is_active=0 WHERE assignment_id=?',
                        [$assignmentId]
                    );
                    flash('success', 'Teacher assignment deactivated.');
                }
                redirect(['page' => 'teacher_management']);
                break;  // end of case 'deactivate_teacher_assignment'

            case 'batch_student_upload':
                requireProgramHead();
                if (!isset($_FILES['csv_file']) || !is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
                    flash('danger', 'Select a valid uploaded CSV file.');
                    redirect(['page' => 'batch_student_enrollment']);
                    break;
                }
                $file = $_FILES['csv_file'];
                $maxBytes = 5 * 1024 * 1024;
                $name = basename((string)($file['name'] ?? ''));
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $allowedMime = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']) ?: '';
                if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
                    flash('danger', 'CSV file must be larger than zero bytes and no more than 5 MB.');
                } elseif ($extension !== 'csv' || !in_array($mime, $allowedMime, true)) {
                    flash('danger', 'Only .csv files with a valid CSV MIME type are accepted.');
                } else {
                    $tempPath = tempnam(sys_get_temp_dir(), 'bscs_upload_');
                    if ($tempPath === false || !move_uploaded_file($file['tmp_name'], $tempPath)) {
                        if ($tempPath !== false) {
                            @unlink($tempPath);
                        }
                        flash('danger', 'The CSV file could not be stored securely for preview.');
                    } else {
                        if (!empty($_SESSION['student_import_preview']['temp_path'])) {
                            @unlink((string)$_SESSION['student_import_preview']['temp_path']);
                        }
                        try {
                            $preview = StudentImport::preview($tempPath);
                            $_SESSION['student_import_preview'] = [
                                'temp_path' => $tempPath,
                                'original_name' => $name,
                                'data' => $preview,
                                'confirm_token' => bin2hex(random_bytes(32)),
                            ];
                            flash('success', 'CSV preview generated. Review the records before confirming.');
                        } catch (Throwable $e) {
                            @unlink($tempPath);
                            flash('danger', $e->getMessage());
                        }
                    }
                }
                redirect(['page' => 'batch_student_enrollment']);
                break;  // end of case 'batch_student_upload'

            case 'batch_student_confirm':
                requireProgramHead();
                $previewSession = $_SESSION['student_import_preview'] ?? null;
                $token = (string)($_POST['confirm_token'] ?? '');
                if (!is_array($previewSession) || empty($previewSession['confirm_token']) ||
                    !is_string($token) || !hash_equals((string)$previewSession['confirm_token'], $token)) {
                    flash('danger', 'The import preview is no longer available or the confirmation is invalid.');
                    redirect(['page' => 'batch_student_enrollment']);
                    break;
                }
                $preview = $previewSession['data'] ?? null;
                $tempPath = (string)($previewSession['temp_path'] ?? '');
                if (!is_array($preview)) {
                    flash('danger', 'The import preview is no longer available.');
                    redirect(['page' => 'batch_student_enrollment']);
                    break;
                }
                unset($_SESSION['student_import_preview']);
                if ($tempPath !== '') {
                    @unlink($tempPath);
                }
                $validCount = (int)$preview['totals']['valid'];
                if ($validCount <= 0) {
                    flash('danger', 'No valid student records are available to import.');
                    redirect(['page' => 'batch_student_enrollment']);
                    break;
                }
                try {
                    $result = StudentImport::importPreview(
                        $preview,
                        (string)($_SESSION['program_head_id'] ?? ($_SESSION['username'] ?? 'unknown')),
                        (string)($previewSession['original_name'] ?? 'student_import.csv')
                    );
                    $_SESSION['student_import_result'] = $result;
                    flash('success', 'Import completed. ' . $result['success'] . ' student record(s) imported.');
                } catch (Throwable $e) {
                    flash('danger', $e->getMessage());
                }
                redirect(['page' => 'batch_student_enrollment']);
                break;  // end of case 'batch_student_confirm'

            // ── Add Student ───────────────────────────────────────────────────────
            // Validate the new BSCS student's details before creating a record.
            // Sinusuri ang detalye ng bagong estudyante ng BSCS bago gumawa ng record.
            case 'add_student':
                $studentNoInput = $_POST['student_no'] ?? '';
                $fullNameInput  = $_POST['full_name'] ?? '';
                $sectionInput   = $_POST['section'] ?? '';
                $studentNo    = is_string($studentNoInput) ? cleanStudentNo($studentNoInput) : '';
                $fullName     = is_string($fullNameInput) ? cleanStr($fullNameInput, 120) : '';
                $yearLevel    = cleanInt($_POST['year_level']  ?? 1);
                $section      = is_string($sectionInput) ? cleanStr($sectionInput, 30) : '';
                $isTransferee = isset($_POST['is_transferee']) ? 1 : 0;
                $confirmPotentialDuplicate = ($_POST['confirm_possible_duplicate'] ?? '') === '1';

                if (!$studentNo) {
                    flash('danger', 'Student number is required (e.g. MP-C12190).');
                } elseif (!$fullName) {
                    flash('danger', 'Full name is required.');
                } elseif ($yearLevel < 1 || $yearLevel > 4) {
                    flash('danger', 'Year level must be 1–4.');
                } else {
                    try {
                        Student::create(
                            $studentNo,
                            $fullName,
                            $yearLevel,
                            $section,
                            $isTransferee,
                            $confirmPotentialDuplicate
                        );
                        $label = $isTransferee ? ' (Transfer Student)' : '';
                        flash('success', "Student '" . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . "'{$label} enrolled successfully.");
                        appLog('info', "Student created: {$studentNo}", ['name' => $fullName, 'transfer' => $isTransferee]);
                    } catch (RuntimeException $e) {
                        flash('danger', $e->getMessage());
                        if (str_starts_with($e->getMessage(), 'A student with the same name, year, and section')) {
                            $_SESSION['student_form'] = [
                                'student_no' => $studentNo,
                                'full_name' => $fullName,
                                'year_level' => $yearLevel,
                                'section' => $section,
                                'is_transferee' => $isTransferee,
                            ];
                        }
                    }
                }
                redirect(['page' => 'students']);
                break;  // end of case 'add_student'

            // ── Edit Student ──────────────────────────────────────────────────────
            // Check the student's scope and validate editable fields before saving changes.
            // Sinusuri ang saklaw ng estudyante at mga maaaring baguhin bago i-save ang update.
            case 'edit_student':
                $id        = cleanInt($_POST['student_id'] ?? 0);
                $fullName  = cleanStr($_POST['full_name']  ?? '', 120);
                $yearLevel = cleanInt($_POST['year_level'] ?? 1);
                $section   = cleanStr($_POST['section']    ?? '', 30);

                // Confirm the target student exists before accepting the update.
                if (!studentExists(Student::getById($id))) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => 'students']);
                    break;
                }

                if (!$fullName) {
                    flash('danger', 'Full name is required.');
                } elseif ($yearLevel < 1 || $yearLevel > 4) {
                    flash('danger', 'Year level must be 1–4.');
                } else {
                    try {
                        Student::update($id, $fullName, $yearLevel, $section);
                        flash('success', 'Student updated successfully.');
                        appLog('info', "Student updated: ID {$id}");
                    } catch (RuntimeException $e) {
                        flash('danger', 'Update failed: ' . $e->getMessage());
                    }
                }
                redirect(['page' => 'students']);
                break;  // end of case 'edit_student'

            // ── Delete Student ────────────────────────────────────────────────────
            // Confirm that the student exists before deletion.
            // Tinitiyak na umiiral ang estudyante bago burahin.
            case 'delete_student':
            case 'admin_delete_student':
                $returnToAdmin = $action === 'admin_delete_student';
                $id      = cleanInt($_POST['student_id'] ?? 0);
                $student = Student::getById($id);
                // Confirm the target student exists before accepting the deletion.
                if (!studentExists($student)) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => $returnToAdmin ? 'admin' : 'students']);
                    break;
                }
                if ($student) {
                    try {
                        Student::delete($id);
                        flash('warning', "Student '" . htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') . "' deleted.");
                        appLog('info', "Student deleted: {$student['student_no']}");
                    } catch (RuntimeException $e) {
                        flash('danger', 'Delete failed: ' . $e->getMessage());
                    }
                } else {
                    flash('danger', 'Student not found.');
                }
                redirect(['page' => $returnToAdmin ? 'admin' : 'students']);
                break;  // end of case 'admin_delete_student'

            // ── Save Grades ───────────────────────────────────────────────────────
            case 'save_grades':
                $sid  = cleanInt($_POST['student_id'] ?? 0);
                flash('danger', 'Manual grade entry is disabled. Grades must be submitted by the assigned teacher.');
                redirect(['page' => 'audit', 'id' => $sid]);
                break;  // end of case 'save_grades'

            // ── Logout ────────────────────────────────────────────────────────────
            // Record the logout, end the user's session, and return to the validation page.
            // Itinatala ang pag-logout, tinatapos ang session, at bumabalik sa validation page.
            case 'logout':
                appLog('info', "Logout: " . ($_SESSION['username'] ?? 'unknown'));
                logoutUser();
                redirectTo('home.php');
                break;  // end of case 'logout'

            case 'create_program_head':
                $generatedPassword = bin2hex(random_bytes(18));
                $initialPassword = (string)($_POST['initial_password'] ?? '');
                $isGenerated = $initialPassword === '';
                try {
                    $headId = createProgramHead([
                        'program_head_id' => $_POST['program_head_id'] ?? '',
                        'username' => $_POST['username'] ?? '',
                        'first_name' => $_POST['first_name'] ?? '',
                        'last_name' => $_POST['last_name'] ?? '',
                        'middle_initial' => $_POST['middle_initial'] ?? '',
                        'password' => $isGenerated ? $generatedPassword : $initialPassword,
                        'is_active' => isset($_POST['is_active']),
                        'password_change_required' => $isGenerated,
                    ]);
                    if ($isGenerated) {
                        dbExecute(
                            'UPDATE program_heads SET temporary_password_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?',
                            [$headId]
                        );
                        $_SESSION['one_time_temporary_password'] = $generatedPassword;
                    }
                    recordAdminAudit('PROGRAM_HEAD_CREATED', 'program_head', $headId);
                    appLog('info', 'Program Head account created', ['program_head_id' => $_POST['program_head_id'] ?? '']);
                    flash('success', $isGenerated
                        ? 'Program Head account created. A one-time temporary password is shown below.'
                        : 'Program Head account created.');
                } catch (Throwable $e) {
                    flash('danger', 'Could not create account. Program Head ID and username must be unique; passwords need 12 characters.');
                }
                redirect(['page' => 'admin']);
                break;  // end of case 'create_program_head'

            case 'update_program_head':
                $headId = cleanInt($_POST['head_id'] ?? 0);
                $programHeadId = cleanProgramHeadId((string)($_POST['program_head_id'] ?? ''));
                $username = cleanStr((string)($_POST['username'] ?? ''), 80);
                $firstName = cleanStr((string)($_POST['first_name'] ?? ''), 60);
                $lastName = cleanStr((string)($_POST['last_name'] ?? ''), 60);
                $middleInitial = cleanStr((string)($_POST['middle_initial'] ?? ''), 5);
                if (!$headId || !$programHeadId || !$username || !$firstName || !$lastName) {
                    flash('danger', 'All required account fields must be valid.');
                } else {
                    try {
                        dbExecute('UPDATE program_heads SET program_head_id = ?, username = ?, first_name = ?, last_name = ?, middle_initial = ?, is_active = ? WHERE id = ?',
                            [$programHeadId, $username, $firstName, $lastName, $middleInitial, isset($_POST['is_active']) ? 1 : 0, $headId]);
                        recordAdminAudit('PROGRAM_HEAD_UPDATED', 'program_head', $headId, ['program_head_id' => $programHeadId]);
                        flash('success', 'Program Head account updated.');
                    } catch (Throwable $e) {
                        flash('danger', 'Could not update account. Program Head ID and username must be unique.');
                    }
                }
                redirect(['page' => 'admin']);
                break;  // end of case 'update_program_head'

            case 'reset_program_head_password':
                $headId = cleanInt($_POST['head_id'] ?? 0);
                $newPassword = bin2hex(random_bytes(18));
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                if (!$headId || $hash === false) {
                    flash('danger', 'Could not reset the password.');
                } else {
                    dbExecute('UPDATE program_heads SET password_hash = ?, password_change_required = 1, temporary_password_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?', [$hash, $headId]);
                    recordAdminAudit('PROGRAM_HEAD_PASSWORD_RESET', 'program_head', $headId);
                    $_SESSION['one_time_temporary_password'] = $newPassword;
                    flash('success', 'Password reset approved. The temporary password is shown once below and expires in 15 minutes.');
                }
                redirect(['page' => 'admin']);
                break;  // end of case 'reset_program_head_password'

            case 'request_teacher_grade_correction':
                $gradeId = cleanInt($_POST['teacher_grade_id'] ?? 0);
                $request = cleanStr((string)($_POST['correction_request'] ?? ''), 500);
                if ($gradeId <= 0 || $request === '') {
                    flash('danger', 'Enter a correction request.');
                } else {
                    $changed = dbExecute(
                        'UPDATE teacher_grades
                            SET status=?, correction_requested_by=?, correction_request=?,
                                correction_requested_at=NOW(), updated_at=NOW()
                        WHERE teacher_grade_id=?
                        AND status IN (\'SUBMITTED\', \'APPROVED\', \'CORRECTION_REQUESTED\')',
                        ['CORRECTION_REQUESTED',
                        (int)($_SESSION['program_head_db_id'] ?? 0),
                        $request,
                        $gradeId]
                    );
                    if ($changed === 1) {
                        recordAdminAudit('TEACHER_GRADE_CORRECTION_REQUESTED', 'teacher_grade', $gradeId, [
                            'request' => $request,
                        ]);
                        flash('success', 'Correction request sent to the assigned teacher.');
                    } else {
                        flash('danger', 'Grade record was not found.');
                    }
                }
                redirect(['page' => 'teacher_grades']);
                break;  // end of case 'request_teacher_grade_correction'

            case 'delete_program_head':
                $headId = cleanInt($_POST['head_id'] ?? 0);
                if ($headId <= 0) {
                    flash('danger', 'Invalid Program Head account.');
                    redirect(['page' => 'admin']);
                    break;
                }

                try {
                    db()->beginTransaction();
                    $head = dbQuery(
                        'SELECT program_head_id, username, first_name, last_name
                        FROM program_heads
                        WHERE id = ?
                        LIMIT 1
                        FOR UPDATE',
                        [$headId]
                    )[0] ?? null;

                    if (!$head) {
                        db()->rollBack();
                        flash('danger', 'Program Head account not found; no account was deleted.');
                    } else {
                        $deleted = dbExecute('DELETE FROM program_heads WHERE id = ?', [$headId]);
                        if ($deleted !== 1) {
                            throw new RuntimeException('Program Head account was not deleted.');
                        }

                        recordAdminAudit('PROGRAM_HEAD_DELETED', 'program_head', $headId, [
                            'program_head_id' => $head['program_head_id'],
                            'username' => $head['username'],
                            'full_name' => trim($head['first_name'] . ' ' . $head['last_name']),
                        ]);
                        db()->commit();
                        appLog('info', 'Program Head account permanently deleted', [
                            'program_head_id' => $head['program_head_id'],
                            'username' => $head['username'],
                        ]);
                        flash('success', 'Program Head account permanently deleted.');
                    }
                } catch (Throwable $e) {
                    if (db()->inTransaction()) {
                        db()->rollBack();
                    }
                    appLog('error', 'Could not delete Program Head account', [
                        'head_id' => $headId,
                        'error' => $e->getMessage(),
                    ]);
                    flash('danger', 'Could not delete the Program Head account. No account changes were saved.');
                }
                redirect(['page' => 'admin']);
                break;  // end of case 'delete_program_head'

            case 'review_password_reset':
                $requestId = cleanInt($_POST['request_id'] ?? 0);
                $decision = cleanStr((string)($_POST['decision'] ?? ''), 10);
                $request = dbQuery("SELECT request_id, program_head_id FROM password_reset_requests WHERE request_id = ? AND status = 'PENDING' LIMIT 1", [$requestId])[0] ?? null;
                if (!$request || !in_array($decision, ['APPROVED', 'REJECTED'], true)) { flash('danger', 'Password reset request is no longer available.'); }
                elseif ($decision === 'REJECTED') { dbExecute("UPDATE password_reset_requests SET status='REJECTED', reviewed_at=NOW(), reviewed_by=? WHERE request_id=?", [$_SESSION['username'], $requestId]); recordAdminAudit('PASSWORD_RESET_REJECTED','password_reset_request',$requestId); flash('success','Password reset request rejected.'); }
                else { $temporary = bin2hex(random_bytes(18)); $hash=password_hash($temporary,PASSWORD_DEFAULT); dbExecute('UPDATE program_heads SET password_hash=?, password_change_required=1, temporary_password_expires_at=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?',[$hash,$request['program_head_id']]); dbExecute("UPDATE password_reset_requests SET status='APPROVED', reviewed_at=NOW(), reviewed_by=? WHERE request_id=?",[$_SESSION['username'],$requestId]); recordAdminAudit('PASSWORD_RESET_APPROVED','password_reset_request',$requestId); $_SESSION['one_time_temporary_password']=$temporary; flash('success','Approved. The temporary password is shown once below and expires in 15 minutes.'); }
                redirect(['page'=>'admin']);
                break;  // end of case 'review_password_reset'

            case 'save_course':
                $courseId = cleanInt($_POST['course_id'] ?? 0);
                $courseCode = cleanStr((string)($_POST['course_code'] ?? ''), 20);
                $title = cleanStr((string)($_POST['title'] ?? ''), 150);
                $year = cleanInt($_POST['year_level'] ?? 0);
                $semester = cleanInt($_POST['semester'] ?? 0);
                $lec = cleanInt($_POST['lec'] ?? 0); $lab = cleanInt($_POST['lab'] ?? 0); $units = cleanInt($_POST['units'] ?? 0);
                if (!$courseCode || !$title || $year < 1 || $year > 4 || $semester < 1 || $semester > 3 || $lec < 0 || $lab < 0 || $units < 1) {
                    flash('danger', 'Enter valid curriculum course details.');
                    redirect(['page' => 'admin']);
                }
                try {
                    if ($courseId) {
                        dbExecute('UPDATE courses SET course_code=?, title=?, lec=?, lab=?, units=?, year_level=?, semester=?, is_active=? WHERE course_id=?',
                            [$courseCode, $title, $lec, $lab, $units, $year, $semester, isset($_POST['is_active']) ? 1 : 0, $courseId]);
                    } else {
                        $courseId = dbInsert('INSERT INTO courses (course_code,title,lec,lab,units,year_level,semester,is_active) VALUES (?,?,?,?,?,?,?,?)',
                            [$courseCode, $title, $lec, $lab, $units, $year, $semester, isset($_POST['is_active']) ? 1 : 0]);
                    }
                    $requiredIds = array_unique(array_map('intval', (array)($_POST['required_course_ids'] ?? [])));
                    $requiredIds = array_values(array_filter($requiredIds, fn(int $id): bool => $id > 0 && $id !== $courseId));
                    db()->beginTransaction();
                    dbExecute('DELETE FROM prerequisites WHERE course_id = ?', [$courseId]);
                    foreach ($requiredIds as $requiredId) dbExecute('INSERT INTO prerequisites (course_id, required_course_id) VALUES (?, ?)', [$courseId, $requiredId]);
                    db()->commit();
                    recordAdminAudit('CURRICULUM_COURSE_SAVED', 'course', $courseId, ['course_code' => $courseCode]);
                    flash('success', 'Curriculum course and prerequisites saved. Existing grades were not changed.');
                } catch (Throwable $e) {
                    if (db()->inTransaction()) db()->rollBack();
                    flash('danger', 'Could not save course. Course codes must be unique and prerequisites must exist.');
                }
                redirect(['page' => 'admin']);
                break;  // end of case 'save_course'

            // ── View Section (from dashboard card) ────────────────────────────────
            // Validate the selected section before navigating to its management page.
            // Sinusuri ang napiling seksyon bago pumunta sa management page nito.
            case 'view_section':
                $yr  = cleanInt($_POST['year_level'] ?? 0);
                $sec = cleanStr($_POST['section'] ?? '', 30);
                if (!$yr || !$sec) {
                    flash('danger', 'Invalid section selection.');
                    redirect(['page' => 'dashboard']);
                    break;
                }
                // redirect() already URL-encodes parameter values. Do not encode $sec twice.
                redirect(['page' => 'manage_section', 'year' => $yr, 'section' => $sec]);
                break;  // end of case 'view_section'

            // ── Add Transfer Credit ────────────────────────────────────────────────
            // Records a credited subject from a transfer student's previous institution.
            // Itinatala ang subject na na-credit mula sa dating paaralan.
            case 'add_transfer_credit':
                $sid            = cleanInt($_POST['student_id'] ?? 0);
                $externalSubj   = cleanStr($_POST['external_subject'] ?? '', 150);
                $equivCourseId  = cleanInt($_POST['equivalent_course_id'] ?? 0);
                $creditedBy     = cleanStr($_POST['credited_by'] ?? '', 100);
                $notes          = cleanStr($_POST['notes'] ?? '', 500);
                $status         = in_array($_POST['status_submit'] ?? '', ['APPROVED', 'PENDING'], true)
                                ? $_POST['status_submit'] : 'PENDING';

                if (!$sid || !$externalSubj || !$equivCourseId) {
                    flash('danger', 'External subject and equivalent course are required.');
                    redirect(['page' => 'transfer', 'id' => $sid]);
                    break;
                }

                // Confirm the target student exists before adding a transfer credit.
                if (!studentExists(Student::getById($sid))) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => 'dashboard']);
                    break;
                }
                $dateApproved = $status === 'APPROVED' ? date('Y-m-d') : null;

                try {
                    dbExecute(
                        'INSERT INTO transfer_credits
                        (student_id, external_subject, equivalent_course_id, credited_by, notes, status, date_approved)
                        VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$sid, $externalSubj, $equivCourseId, $creditedBy ?: null, $notes ?: null, $status, $dateApproved]
                    );
                    flash('success', $status === 'APPROVED'
                        ? "Transfer credit approved and credited."
                        : "Transfer credit saved as PENDING.");
                    appLog('info', "Transfer credit added for student ID {$sid}", [
                        'external' => $externalSubj, 'status' => $status
                    ]);
                } catch (RuntimeException $e) {
                    flash('danger', 'Could not save transfer credit: ' . $e->getMessage());
                }
                redirect(['page' => 'transfer', 'id' => $sid]);
                break;  // end of case 'add_transfer_credit'

            // ── Update Transfer Credit Subject ────────────────────────────────────
            // Update only the selected transfer-credit record belonging to this transferee.
            case 'update_transfer_subject':
                $sid          = cleanInt($_POST['student_id'] ?? 0);
                $transferId   = cleanInt($_POST['transfer_id'] ?? 0);
                $subjectValue = $_POST['external_subject'] ?? '';
                $externalSubj = is_string($subjectValue) ? cleanStr($subjectValue, 150) : '';
                $student      = Student::getById($sid);

                if (!studentExists($student)) {
                    flash('danger', 'Student not found.');
                } elseif ((int)$student['is_transferee'] !== 1) {
                    flash('danger', 'Subject titles can only be edited for transferee students.');
                } elseif ($transferId <= 0) {
                    flash('danger', 'Invalid transfer-credit record.');
                } elseif ($externalSubj === '') {
                    flash('danger', 'Subject title is required.');
                } else {
                    try {
                        $updated = dbExecute(
                            'UPDATE transfer_credits
                                SET external_subject = ?
                            WHERE transfer_id = ? AND student_id = ?',
                            [$externalSubj, $transferId, $sid]
                        );

                        if ($updated === 0) {
                            $record = dbQuery(
                                'SELECT transfer_id
                                FROM transfer_credits
                                WHERE transfer_id = ? AND student_id = ?
                                LIMIT 1',
                                [$transferId, $sid]
                            );
                            if (!$record) {
                                flash('danger', 'Transfer-credit record not found for this student.');
                                redirect(['page' => 'transfer', 'id' => $sid]);
                                break;
                            }
                        }

                        flash('success', 'Transfer subject title updated successfully.');
                        appLog('info', "Transfer credit {$transferId} subject updated for student ID {$sid}");
                    } catch (RuntimeException $e) {
                        flash('danger', 'Could not update transfer subject title: ' . $e->getMessage());
                    }
                }
                redirect(['page' => 'transfer', 'id' => $sid]);
                break;  // end of case 'update_transfer_subject'

            // ── Update Transfer Credit Status ──────────────────────────────────────
            // Validate the requested status and update the credit for an existing student.
            // Sinusuri ang bagong status at ina-update ang credit ng umiiral na estudyante.
            case 'update_transfer_status':
                $sid        = cleanInt($_POST['student_id'] ?? $_GET['id'] ?? 0);
                $transferId = cleanInt($_POST['transfer_id'] ?? 0);
                $newStatus  = cleanStr($_POST['new_status'] ?? '', 20);

                if (!in_array($newStatus, ['APPROVED', 'PENDING', 'REJECTED'], true)) {
                    flash('danger', 'Invalid status.');
                    redirect(['page' => 'transfer', 'id' => $sid]);
                    break;
                }

                // Confirm the target student exists before changing transfer-credit status.
                if (!studentExists(Student::getById($sid))) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => 'dashboard']);
                    break;
                }

                $dateApproved = $newStatus === 'APPROVED' ? date('Y-m-d') : null;

                try {
                    dbExecute(
                        'UPDATE transfer_credits SET status = ?, date_approved = ? WHERE transfer_id = ?',
                        [$newStatus, $dateApproved, $transferId]
                    );
                    flash('success', "Transfer credit marked as {$newStatus}.");
                    appLog('info', "Transfer credit {$transferId} status updated to {$newStatus}");
                } catch (RuntimeException $e) {
                    flash('danger', 'Could not update transfer credit: ' . $e->getMessage());
                }
                redirect(['page' => 'transfer', 'id' => $sid]);
                break;  // end of case 'update_transfer_status'

            // ── Delete Transfer Credit ─────────────────────────────────────────────
            // Ensure the student exists before removing the transfer-credit record.
            // Tinitiyak na umiiral ang estudyante bago alisin ang transfer-credit record.
            case 'delete_transfer_credit':
                $sid        = cleanInt($_GET['id'] ?? 0);
                $transferId = cleanInt($_POST['transfer_id'] ?? 0);
                // Confirm the target student exists before deleting a transfer credit.
                if (!studentExists(Student::getById($sid))) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => 'dashboard']);
                    break;
                }
                try {
                    dbExecute('DELETE FROM transfer_credits WHERE transfer_id = ?', [$transferId]);
                    flash('warning', 'Transfer credit record deleted.');
                    appLog('info', "Transfer credit {$transferId} deleted");
                } catch (RuntimeException $e) {
                    flash('danger', 'Could not delete transfer credit: ' . $e->getMessage());
                }
                redirect(['page' => 'transfer', 'id' => $sid]);
                break;  // end of case 'delete_transfer_credit'

            case 'record_advising':
                $sid = cleanInt($_POST['student_id'] ?? 0);
                $notesInput = $_POST['adviser_notes'] ?? '';
                $actionInput = $_POST['action_taken'] ?? '';
                $followUpInput = $_POST['follow_up_date'] ?? '';
                $statusInput = $_POST['status'] ?? '';
                $notes = is_string($notesInput) ? cleanStr($notesInput, 5000) : '';
                $actionTaken = is_string($actionInput) ? cleanStr($actionInput, 2000) : '';
                $followUpDate = is_string($followUpInput) ? cleanStr($followUpInput, 10) : '';
                $status = is_string($statusInput) ? cleanStr($statusInput, 20) : '';

                if (!studentExists(Student::getById($sid))) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => 'students']);
                    break;
                }
                if ($notes === '' || $actionTaken === '') {
                    flash('danger', 'Discussion notes and the agreed next step are required.');
                    redirect(['page' => 'audit', 'id' => $sid]);
                    break;
                }
                if (!in_array($status, ['OPEN', 'FOLLOW_UP', 'COMPLETED'], true)) {
                    flash('danger', 'Invalid advising status.');
                    redirect(['page' => 'audit', 'id' => $sid]);
                    break;
                }
                if ($followUpDate !== '') {
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $followUpDate);
                    if (!$date || $date->format('Y-m-d') !== $followUpDate || $followUpDate < date('Y-m-d')) {
                        flash('danger', 'Follow-up date must be a valid date today or later.');
                        redirect(['page' => 'audit', 'id' => $sid]);
                        break;
                    }
                }

                try {
                    $recordStudent = Student::getById($sid, true);
                    $audit = RulesEngine::auditStudent($sid);
                    $summary = Grade::getSummary($sid, true);
                    $failedCount = count(array_filter(
                        $audit,
                        static fn(array $course): bool => $course['status'] === STATUS_FAILED
                    ));
                    $hasLowMark = count(array_filter(
                        $audit,
                        static fn(array $course): bool => $course['raw_grade'] !== null && (int)$course['raw_grade'] <= 74
                    )) > 0;
                    $recordYear = (int)($recordStudent['year_level'] ?? 0);
                    $recordRisk = RulesEngine::classifyRisk($summary['gwa'], $failedCount, $recordYear);
                    $recordReason = RulesEngine::riskExplanation($recordRisk, $summary['gwa'], $failedCount, $recordYear, $hasLowMark);
                    $credits = AdvisingRecord::getTransferCredits($sid);
                    $recommendations = RulesEngine::advisingRecommendations(
                        $recordStudent ?? [],
                        $audit,
                        $recordRisk,
                        $recordReason,
                        $credits
                    );
                    $recommendationSummary = implode("\n", array_map(
                        static fn(array $item): string => $item['priority'] . ': ' . $item['reason'],
                        $recommendations
                    ));
                    AdvisingRecord::create([
                        'student_id' => $sid,
                        'adviser_name' => (string)($_SESSION['username'] ?? 'Adviser'),
                        'risk_level' => $recordRisk,
                        'gwa_snapshot' => $summary['gwa'],
                        'failed_count_snapshot' => $failedCount,
                        'recommendation_summary' => $recommendationSummary,
                        'action_taken' => $actionTaken,
                        'adviser_notes' => $notes,
                        'follow_up_date' => $followUpDate !== '' ? $followUpDate : null,
                        'status' => $status,
                    ]);
                    appLog('info', "Advising record created for student ID {$sid}", [
                        'adviser' => $_SESSION['username'] ?? 'Adviser',
                        'risk' => $recordRisk,
                        'status' => $status,
                    ]);
                    flash('success', 'Advising session recorded.');
                } catch (RuntimeException $e) {
                    appLog('error', "Advising record creation failed for student ID {$sid}: " . $e->getMessage());
                    flash('danger', 'Could not save advising session.');
                }
                redirect(['page' => 'audit', 'id' => $sid]);
                break;  // end of case 'record_advising'

            case 'update_advising_status':
                $sid = cleanInt($_POST['student_id'] ?? 0);
                $advisingId = cleanInt($_POST['advising_id'] ?? 0);
                $statusInput = $_POST['status'] ?? '';
                $followUpInput = $_POST['follow_up_date'] ?? '';
                $status = is_string($statusInput) ? cleanStr($statusInput, 20) : '';
                $followUpDate = is_string($followUpInput) ? cleanStr($followUpInput, 10) : '';

                if (!studentExists(Student::getById($sid))) {
                    flash('danger', 'Student not found.');
                    redirect(['page' => 'students']);
                    break;
                }
                if (!in_array($status, ['OPEN', 'FOLLOW_UP', 'COMPLETED'], true)) {
                    flash('danger', 'Invalid advising status.');
                    redirect(['page' => 'audit', 'id' => $sid]);
                    break;

                }
                if ($followUpDate !== '') {
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $followUpDate);
                    if (!$date || $date->format('Y-m-d') !== $followUpDate) {
                        flash('danger', 'Follow-up date must be valid.');
                        redirect(['page' => 'audit', 'id' => $sid]);
                        break;
                    }
                }

                try {
                    AdvisingRecord::updateStatus(
                        $advisingId,
                        $sid,
                        $status,
                        $followUpDate !== '' ? $followUpDate : null
                    );
                    appLog('info', "Advising status updated for record {$advisingId}", [
                        'student_id' => $sid,
                        'status' => $status,
                        'follow_up_date' => $followUpDate ?: null,
                    ]);
                    flash('success', 'Advising follow-up updated.');
                } catch (RuntimeException $e) {
                    appLog('error', "Advising status update failed for record {$advisingId}: " . $e->getMessage());
                    flash('danger', 'Could not update advising follow-up.');
                }
                redirect(['page' => 'audit', 'id' => $sid]);
                break;  // end of case 'update_advising_status'

            case 'create_teacher_advising_request':
                $sid = cleanInt($_POST['student_id'] ?? 0);
                $courseId = cleanInt($_POST['course_id'] ?? 0);
                $teacherId = cleanInt($_POST['teacher_id'] ?? 0);
                $interventionType = cleanStr((string)($_POST['intervention_type'] ?? ''), 50);
                $reasonInput = $_POST['reason'] ?? '';
                $reason = is_string($reasonInput) ? cleanStr($reasonInput, 2001) : '';

                try {
                    $requestStudent = Student::getById($sid, true);
                    if (!studentExists($requestStudent)) {
                        throw new InvalidArgumentException('Student not found.');
                    }
                    $requestAudit = RulesEngine::auditStudent($sid);
                    $requestSummary = Grade::getSummary($sid, true);
                    $requestFailedCount = count(array_filter(
                        $requestAudit,
                        static fn(array $course): bool => $course['status'] === STATUS_FAILED
                    ));
                    $requestRisk = RulesEngine::classifyRisk(
                        $requestSummary['gwa'],
                        $requestFailedCount,
                        (int)$requestStudent['year_level']
                    );
                    $canRequestAdvising = $requestRisk === 'HIGH'
                        || $requestFailedCount > 0
                        || ($requestSummary['gwa'] !== null
                            && (float)$requestSummary['gwa'] > HIGH_RISK_GWA_THRESHOLD);
                    if (!$canRequestAdvising) {
                        throw new InvalidArgumentException(
                            'Teacher advising requests are available for students with HIGH risk, failed subjects, or a GWA above the warning threshold.'
                        );
                    }

                    $selectedCourse = null;
                    foreach ($requestAudit as $auditCourse) {
                        if ((int)$auditCourse['course_id'] === $courseId) {
                            $selectedCourse = $auditCourse;
                            break;
                        }
                    }
                    if ($selectedCourse === null) {
                        throw new InvalidArgumentException('Select a subject from this student audit.');
                    }
                    $gradeRow = Grade::getForStudent($sid, true)[$courseId] ?? null;
                    $gradeSnapshot = $gradeRow && $gradeRow['raw_grade'] !== null
                        ? (string)$gradeRow['raw_grade']
                        : (string)($gradeRow['grade_text'] ?? 'Not recorded');

                    $requestId = TeacherAdvising::createRequest([
                        'student_id' => $sid,
                        'course_id' => $courseId,
                        'teacher_id' => $teacherId,
                        'program_head_id' => (int)($_SESSION['program_head_db_id'] ?? 0),
                        'intervention_type' => $interventionType,
                        'reason' => $reason,
                        'grade_snapshot' => $gradeSnapshot,
                        'gwa_snapshot' => $requestSummary['gwa'],
                        'risk_level' => $requestRisk,
                    ]);
                    $createdRequest = dbQuery(
                        'SELECT r.status, t.first_name, t.last_name
                           FROM teacher_advising_requests r
                           LEFT JOIN teachers t ON t.teacher_id=r.teacher_id
                          WHERE r.request_id=? LIMIT 1',
                        [$requestId]
                    )[0] ?? null;
                    if ($createdRequest && $createdRequest['status'] === 'Unassigned') {
                        flash('warning', 'Request saved as Unassigned. Select an eligible subject teacher using Reassign, or assign a teacher to this subject first.');
                    } elseif ($createdRequest && $createdRequest['status'] === 'Needs Reassignment') {
                        flash('warning', 'Request saved. The previously assigned teacher is inactive or unavailable; reassign it to an eligible teacher.');
                    } else {
                        $teacherName = $createdRequest
                            ? trim((string)$createdRequest['last_name'] . ', ' . (string)$createdRequest['first_name'])
                            : '';
                        flash('success', $teacherName !== ''
                            ? 'Teacher advising request sent to ' . $teacherName . '.'
                            : 'Teacher advising request created.');
                    }
                    appLog('info', 'Teacher advising request created', [
                        'request_id' => $requestId,
                        'student_id' => $sid,
                        'course_id' => $courseId,
                        'program_head_id' => (int)($_SESSION['program_head_db_id'] ?? 0),
                    ]);
                } catch (Throwable $e) {
                    appLog('error', 'Could not create teacher advising request', [
                        'student_id' => $sid,
                        'course_id' => $courseId,
                        'error' => $e->getMessage(),
                    ]);
                    flash('danger', $e instanceof InvalidArgumentException
                        ? $e->getMessage()
                        : 'Could not create the teacher advising request.');
                }
                redirect(['page' => 'audit', 'id' => $sid]);
                break;  // end of case 'create_teacher_advising_request'

            case 'reassign_teacher_advising_request':
                $sid = cleanInt($_POST['student_id'] ?? 0);
                $requestId = cleanInt($_POST['request_id'] ?? 0);
                $teacherId = cleanInt($_POST['teacher_id'] ?? 0);
                $reasonInput = $_POST['reassignment_reason'] ?? '';
                $reason = is_string($reasonInput) ? cleanStr($reasonInput, 1001) : '';

                try {
                    TeacherAdvising::reassignRequest(
                        $requestId,
                        $sid,
                        $teacherId,
                        (int)($_SESSION['program_head_db_id'] ?? 0),
                        $reason
                    );
                    flash('success', 'Advising request reassigned. The new teacher will see it in the Teacher Portal.');
                    appLog('info', 'Teacher advising request reassigned', [
                        'request_id' => $requestId,
                        'student_id' => $sid,
                        'teacher_id' => $teacherId,
                        'program_head_id' => (int)($_SESSION['program_head_db_id'] ?? 0),
                    ]);
                } catch (Throwable $e) {
                    appLog('error', 'Could not reassign teacher advising request', [
                        'request_id' => $requestId,
                        'student_id' => $sid,
                        'teacher_id' => $teacherId,
                        'error' => $e->getMessage(),
                    ]);
                    flash('danger', $e instanceof InvalidArgumentException
                        ? $e->getMessage()
                        : 'Could not reassign the teacher advising request.');
                }
                redirect(['page' => 'audit', 'id' => $sid]);
                break;  // end of case 'reassign_teacher_advising_request'
        } // end switch ($action): every POST button (hidden action=... field) handled above
    } // end if ($method === 'POST'): form submissions; each branch ends with a redirect()

    // ── GET Route Handler ─────────────────────────────────────────────────────────
    // EN: Load the selected page's authorized data, calculate required summaries,
    // and pass the result to its view; unknown routes use the not-found page.
    // IL: Kuhaon ang datos nga tugot sa napili nga page, kalkulahon ang mga summary,
    // kag ipasa ini sa view; ang wala kilala nga ruta magapakita sang not-found page.
    // GET step map: validate role -> load required records -> calculate summaries/risk ->
    // include the requested view; export/download paths return a file instead of a view.
    // Dispatch read-only page requests to the matching data loader and view.
    // Ipinapasa ang mga page request sa katugmang data loader at view.
    switch ($page) {

        case 'teacher_management':
            requireProgramHead();
            $managementTeachers = dbQuery(
                'SELECT teacher_id, employee_id, username, first_name, last_name, middle_initial,
                        is_active, last_login_at
                FROM teachers ORDER BY last_name, first_name'
            );
            $managementCourses = dbQuery(
                'SELECT course_id, course_code, title, year_level, semester
                FROM courses WHERE is_active=1
                ORDER BY year_level, semester, course_code'
            );
            $managementAssignments = dbQuery(
                'SELECT ta.assignment_id, ta.year_level, ta.section, ta.semester, ta.academic_year,
                        ta.is_active, t.teacher_id, t.employee_id, t.first_name, t.last_name,
                        c.course_id, c.course_code, c.title
                FROM teacher_assignments ta
                JOIN teachers t ON t.teacher_id=ta.teacher_id
                JOIN courses c ON c.course_id=ta.course_id
                ORDER BY ta.is_active DESC, ta.academic_year DESC, ta.year_level, ta.section, c.course_code'
            );
            ob_start();
            include APP_ROOT . '/views/teacher_management.php';
            $content = ob_get_clean();
            include APP_ROOT . '/views/layout.php';
            break;  // end of case 'teacher_management'

        case 'teacher_grades':
            requireProgramHead();

            $gradeCourseId = cleanInt($_GET['course_id'] ?? 0);
            $gradeSection = cleanStr((string)($_GET['section'] ?? ''), 30);
            $gradePeriod = cleanStr((string)($_GET['grading_period'] ?? ''), 20);
            $gradeTeacherId = cleanInt($_GET['teacher_id'] ?? 0);
            $gradeReviewStatus = cleanStr((string)($_GET['review_status'] ?? ''), 30);

            $gradeFilters = dbQuery(
                'SELECT DISTINCT c.course_id, c.course_code, c.title, c.units, tg.section, tg.grading_period,
                        t.teacher_id, t.employee_id, t.first_name, t.last_name
                FROM teacher_grades tg
                JOIN courses c ON c.course_id=tg.course_id
                JOIN teachers t ON t.teacher_id=tg.teacher_id
                WHERE tg.status IN (\'SUBMITTED\', \'CORRECTION_REQUESTED\', \'APPROVED\', \'REJECTED\')
                ORDER BY c.course_code, tg.section, t.last_name, t.first_name, tg.grading_period'
            );

            $gradeWhere = ["tg.status IN ('SUBMITTED', 'CORRECTION_REQUESTED', 'APPROVED', 'REJECTED')"];
            $gradeParams = [];
            if ($gradeCourseId > 0) {
                $gradeWhere[] = 'tg.course_id=?';
                $gradeParams[] = $gradeCourseId;
            }
            if ($gradeSection !== '') {
                $gradeWhere[] = 'tg.section=?';
                $gradeParams[] = $gradeSection;
            }
            if ($gradeTeacherId > 0) {
                $gradeWhere[] = 'tg.teacher_id=?';
                $gradeParams[] = $gradeTeacherId;
            }
            if (in_array($gradePeriod, ['Prelim', 'Midterm', 'Finals'], true)) {
                $gradeWhere[] = 'tg.grading_period=?';
                $gradeParams[] = $gradePeriod;
            }
            if (in_array($gradeReviewStatus, ['SUBMITTED', 'CORRECTION_REQUESTED', 'APPROVED', 'REJECTED'], true)) {
                $gradeWhere[] = 'tg.status=?';
                $gradeParams[] = $gradeReviewStatus;
            } else {
                $gradeReviewStatus = '';
            }
            $gradeSql = 'SELECT tg.*, s.student_no, s.full_name,
                                c.course_code, c.title, c.units,
                            t.employee_id, t.first_name, t.last_name,
                            submitted_teacher.employee_id AS submitted_by_employee_id,
                            submitted_teacher.first_name AS submitted_by_first_name,
                            submitted_teacher.last_name AS submitted_by_last_name
                        FROM teacher_grades tg
                        JOIN students s ON s.student_id=tg.student_id
                        JOIN courses c ON c.course_id=tg.course_id
                        JOIN teachers t ON t.teacher_id=tg.teacher_id
                        LEFT JOIN teachers submitted_teacher ON submitted_teacher.teacher_id=tg.submitted_by_teacher_id';
            if ($gradeWhere) {
                $gradeSql .= ' WHERE ' . implode(' AND ', $gradeWhere);
            }
            $gradeSql .= ' ORDER BY c.course_code, tg.section, s.full_name, tg.grading_period';
            $teacherGrades = dbQuery($gradeSql, $gradeParams);
            $finalGradeRows = dbQuery(
                'SELECT assignment_id, student_id, ROUND(AVG(calculated_score), 2) AS final_score
                FROM teacher_grades
                WHERE grading_period IN (\'Prelim\', \'Midterm\', \'Finals\')
                    AND status IN (\'SUBMITTED\', \'CORRECTION_REQUESTED\', \'APPROVED\')
                    AND calculated_score IS NOT NULL
                GROUP BY assignment_id, student_id
                HAVING COUNT(DISTINCT grading_period)=3'
            );
            $finalGradeMap = [];
            foreach ($finalGradeRows as $finalGradeRow) {
                $finalScore = (float)$finalGradeRow['final_score'];
                $finalRaw = (int)round($finalScore);
                $finalGradeMap[(int)$finalGradeRow['assignment_id'] . ':' . (int)$finalGradeRow['student_id']] = [
                    'score' => $finalScore,
                    'raw' => $finalRaw,
                    'gpe' => rawToGpe($finalRaw),
                ];
            }

            ob_start();
            include APP_ROOT . '/views/teacher_grades.php';
            $content = ob_get_clean();
            include APP_ROOT . '/views/layout.php';
            break;  // end of case 'teacher_grades'

        // ── Super Admin Dashboard ─────────────────────────────────────────────────
        // Restrict this dashboard to super admins, then load summary, account, and activity data.
        // Para lang ito sa super admin; kinukuha rin dito ang buod, accounts, at activity logs.
        case 'admin':
            // SECURITY: This is an authorization check, not just a hidden menu.
            // Even if a Program Head manually types ?page=admin, access is denied.
            requireSuperAdmin();

            $adminStats = [
                'program_heads' => (int)(dbQuery('SELECT COUNT(*) AS total FROM program_heads')[0]['total'] ?? 0),
                'courses'       => (int)(dbQuery('SELECT COUNT(*) AS total FROM courses')[0]['total'] ?? 0),
                'active_heads'  => (int)(dbQuery('SELECT COUNT(*) AS total FROM program_heads WHERE is_active = 1')[0]['total'] ?? 0),
            ];
            $adminStats['students'] = (int)(dbQuery(
                'SELECT COUNT(*) AS total FROM students'
            )[0]['total'] ?? 0);
            $adminStudents = dbQuery(
                'SELECT student_id, student_no, full_name, year_level, section,
                        is_active
                FROM students
                ORDER BY year_level ASC, section ASC, full_name ASC'
            );

            $adminProgramHeads = dbQuery(
                'SELECT id, program_head_id, username, last_name, first_name, middle_initial,
                        is_active, password_change_required, last_login_at, last_login_ip, created_at
                FROM program_heads
                ORDER BY last_name ASC, first_name ASC'
            );
            $adminCourses = dbQuery(
                'SELECT course_id, course_code, title, lec, lab, units, year_level, semester, is_active
                FROM courses ORDER BY year_level, semester, course_code'
            );
            $adminPrerequisites = dbQuery('SELECT course_id, required_course_id FROM prerequisites');
            $editCourseId = cleanInt($_GET['edit_course'] ?? 0);
            $adminEditCourse = null;
            foreach ($adminCourses as $adminCourse) {
                if ((int)$adminCourse['course_id'] === $editCourseId) {
                    $adminEditCourse = $adminCourse;
                    break;
                }
            }
            $adminAuditRows = dbQuery(
                'SELECT actor_name, action, target_type, target_id, occurred_at, ip_address
                FROM administrative_audit_logs ORDER BY occurred_at DESC LIMIT 100'
            );
            $adminResetRequests = dbQuery("SELECT r.request_id, r.requested_identifier, r.explanation, r.status, r.requested_at, h.first_name, h.last_name FROM password_reset_requests r LEFT JOIN program_heads h ON h.id=r.program_head_id ORDER BY r.requested_at DESC LIMIT 100");

            // Activity records are read from the application's daily log files.
            // See config/app.php -> appLog() and docs/ADMIN_GUIDE.md.
            $adminLogs = [];
            $logFiles = glob(LOGS_DIR . 'app_*.log') ?: [];
            rsort($logFiles, SORT_STRING);
            $logFiles = array_slice($logFiles, 0, 7); // Keep the dashboard fast.

            foreach ($logFiles as $logFile) {
                $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                foreach (array_reverse($lines) as $line) {
                    if (preg_match('/^\\[([^\\]]+)\\]\\[([^\\]]+)\\]\\[([^\\]]+)\\]\\s(.*)$/', $line, $m)) {
                        $context = [];
                        $message = $m[4];
                        if (strpos($message, ' | ') !== false) {
                            [$message, $json] = explode(' | ', $message, 2);
                            $decoded = json_decode($json, true);
                            if (is_array($decoded)) $context = $decoded;
                        }
                        $adminLogs[] = [
                            'time' => $m[1],
                            'level' => $m[2],
                            'ip' => $m[3],
                            'message' => $message,
                            'context' => $context,
                        ];

                        if (count($adminLogs) >= 100) break 2;
                    }
                }
            }

            include APP_ROOT . '/views/admin.php';
            break;  // end of case 'admin'

        // ── Dashboard ─────────────────────────────────────────────────────────────
        // Load student, course, and section summaries for the dashboard.
        // Kinukuha ang mga buod ng estudyante, kurso, at seksyon para sa dashboard.
        case 'dashboard':
            requireProgramHead();
            $students       = Student::getAll();
            $courses        = Course::getAll();
            $sectionSummary = Student::getSectionSummary();
            $dashboardRows = dbQuery(
                'SELECT s.student_id, s.student_no, s.full_name, s.year_level, s.section, s.is_transferee,
                        ROUND(SUM(CASE WHEN g.raw_grade IS NOT NULL THEN g.gpe * c.units ELSE 0 END)
                            / NULLIF(SUM(CASE WHEN g.raw_grade IS NOT NULL THEN c.units ELSE 0 END), 0), 1) AS gwa,
                        SUM(CASE WHEN g.raw_grade IS NOT NULL AND g.is_passed = 0 THEN 1 ELSE 0 END) AS failed,
                        SUM(CASE WHEN g.raw_grade IS NOT NULL AND g.raw_grade <= 74 THEN 1 ELSE 0 END) AS low_marks,
                        SUM(CASE WHEN g.is_passed = 1 THEN 1 ELSE 0 END) AS passed_subjects
                FROM students s
                LEFT JOIN grades g ON g.student_id = s.student_id
                LEFT JOIN courses c ON c.course_id = g.course_id
                GROUP BY s.student_id, s.student_no, s.full_name, s.year_level, s.section, s.is_transferee
                ORDER BY s.full_name ASC'
            );
            $dashboardRiskCounts = ['HIGH' => 0, 'MEDIUM' => 0, 'LOW' => 0];
            $dashboardPriorityStudents = [];
            $dashboardStudentsWithFailures = 0;
            $dashboardTransferees = 0;
            foreach ($dashboardRows as $row) {
                $gwa = $row['gwa'] !== null ? (float)$row['gwa'] : null;
                $failed = (int)$row['failed'];
                $hasLowMark = (int)$row['low_marks'] > 0;
                $risk = RulesEngine::classifyRisk($gwa, $failed, (int)$row['year_level']);
                $dashboardRiskCounts[$risk]++;
                $dashboardStudentsWithFailures += $failed > 0 ? 1 : 0;
                $dashboardTransferees += (int)$row['is_transferee'] === 1 ? 1 : 0;
                if ($risk === 'HIGH') {
                    $row['risk'] = $risk;
                    $row['risk_reason'] = RulesEngine::riskExplanation($risk, $gwa, $failed, (int)$row['year_level'], $hasLowMark);
                    $dashboardPriorityStudents[] = $row;
                }
            }
            usort($dashboardPriorityStudents, static function (array $left, array $right): int {
                $failedOrder = (int)$right['failed'] <=> (int)$left['failed'];
                if ($failedOrder !== 0) {
                    return $failedOrder;
                }
                return (float)($right['gwa'] ?? 0) <=> (float)($left['gwa'] ?? 0);
            });
            $mostFailedCourses = dbQuery(
                'SELECT c.course_code, c.title, COUNT(*) AS failed_students
                FROM grades g
                JOIN courses c ON c.course_id = g.course_id
                WHERE g.raw_grade IS NOT NULL AND g.is_passed = 0
                GROUP BY c.course_id, c.course_code, c.title
                ORDER BY failed_students DESC, c.course_code ASC
                LIMIT 5'
            );
            $prerequisiteBottlenecks = dbQuery(
                'SELECT required.course_code, required.title, COUNT(*) AS dependent_courses
                FROM prerequisites p
                JOIN courses required ON required.course_id = p.required_course_id
                GROUP BY required.course_id, required.course_code, required.title
                ORDER BY dependent_courses DESC, required.course_code ASC
                LIMIT 5'
            );
            $dashboardGradeStatusFilter = strtolower(cleanStr($_GET['grade_status'] ?? 'all', 10));
            if (!in_array($dashboardGradeStatusFilter, ['all', 'inc', 'drop'], true)) {
                $dashboardGradeStatusFilter = 'all';
            }
            $dashboardSpecialGradeRows = dbQuery(
                'SELECT s.student_id, s.student_no, s.full_name, s.year_level, s.section,
                        c.course_code, c.title, g.grade_text
                FROM grades g
                JOIN students s ON s.student_id = g.student_id
                JOIN courses c ON c.course_id = g.course_id
                WHERE UPPER(TRIM(g.grade_text)) IN (?, ?, ?)
                ORDER BY s.year_level ASC, s.section ASC, s.full_name ASC, c.course_code ASC',
                ['INC', 'DRP', 'DROP']
            );
            $dashboardSpecialGradeCounts = ['INC' => 0, 'DROP' => 0];
            $dashboardSpecialGradeStudents = [];
            $studentsByGradeStatus = ['INC' => [], 'DROP' => []];
            foreach ($dashboardSpecialGradeRows as &$specialGradeRow) {
                $storedStatus = strtoupper(trim((string)$specialGradeRow['grade_text']));
                $specialGradeRow['display_status'] = in_array($storedStatus, ['DRP', 'DROP'], true)
                    ? 'DROP'
                    : 'INC';
                $sid = (int)$specialGradeRow['student_id'];
                if (!isset($dashboardSpecialGradeStudents[$sid])) {
                    $dashboardSpecialGradeStudents[$sid] = [
                        'student_id' => $sid,
                        'student_no' => $specialGradeRow['student_no'],
                        'full_name' => $specialGradeRow['full_name'],
                        'year_level' => $specialGradeRow['year_level'],
                        'section' => $specialGradeRow['section'],
                        'subjects' => [],
                    ];
                }
                $dashboardSpecialGradeStudents[$sid]['subjects'][] = [
                    'course_code' => $specialGradeRow['course_code'],
                    'title' => $specialGradeRow['title'],
                    'display_status' => $specialGradeRow['display_status'],
                ];
                $studentsByGradeStatus[$specialGradeRow['display_status']][$sid] = true;
            }
            unset($specialGradeRow);
            foreach ($studentsByGradeStatus as $status => $studentIds) {
                $dashboardSpecialGradeCounts[$status] = count($studentIds);
            }
            $dashboardSpecialGradeStudents = array_values($dashboardSpecialGradeStudents);
            $dashboardStudentTypeFilter = strtolower(cleanStr($_GET['student_type'] ?? 'all', 20));
            if (!in_array($dashboardStudentTypeFilter, ['all', 'transferee'], true)) {
                $dashboardStudentTypeFilter = 'all';
            }
            $dashboardTransfereeStudents = array_values(array_filter(
                $dashboardRows,
                static fn(array $row): bool => (int)$row['is_transferee'] === 1
            ));
            include APP_ROOT . '/views/dashboard.php';
            break;  // end of case 'dashboard'

        // ── Student List ──────────────────────────────────────────────────────────
        // Load the students visible to the current user.
        // Kinukuha lamang ang mga estudyanteng nakikita ng kasalukuyang user.
        case 'students':
            requireProgramHead();
            $students = Student::getAll();
            include APP_ROOT . '/views/students.php';
            break;  // end of case 'students'

        case 'batch_student_enrollment':
            requireProgramHead();
            $importPreview = $_SESSION['student_import_preview']['data'] ?? null;
            $importConfirmToken = $_SESSION['student_import_preview']['confirm_token'] ?? '';
            $importResult = $_SESSION['student_import_result'] ?? null;
            unset($_SESSION['student_import_result']);
            $importHistory = dbQuery(
                'SELECT import_batch_id, uploaded_by, original_filename, total_rows, success_rows,
                        rejected_rows, failed_rows, duplicate_rows, status, created_at
                FROM import_batches
                WHERE import_type=? AND uploaded_by=?
                ORDER BY created_at DESC, import_batch_id DESC
                LIMIT 100',
                ['STUDENT', (string)($_SESSION['program_head_id'] ?? ($_SESSION['username'] ?? ''))]
            );
            include APP_ROOT . '/views/batch_student_enrollment.php';
            break;  // end of case 'batch_student_enrollment'

        // ── Manage Section ────────────────────────────────────────────────────────
        // Validate the requested section, load its students, and calculate section risk information.
        // Sinusuri ang seksyon, kinukuha ang mga estudyante rito, at kinakalkula ang risk information.
        case 'manage_section':
            requireProgramHead();
            $targetYear    = cleanInt($_GET['year']    ?? 0);
            $targetSection = cleanStr($_GET['section'] ?? '', 30);
            $targetSection = rawurldecode($targetSection);

            if (!$targetYear || !$targetSection) {
                flash('danger', 'Invalid section selection.');
                redirect(['page' => 'dashboard']);
            }

            $students        = Student::getAll();
            $sectionStudents = Student::getBySectionAndYear($targetYear, $targetSection);

            try {
                $sectionAssessments = RulesEngine::getSectionAssessments($sectionStudents);
                $highRiskStudents = array_values(array_filter(
                    $sectionAssessments,
                    static fn(array $assessment): bool => $assessment['risk'] === 'HIGH'
                ));
                $assessmentByStudent = [];
                foreach ($sectionAssessments as $assessment) {
                    $assessmentByStudent[(int)$assessment['student']['student_id']] = $assessment;
                }
            } catch (Throwable $e) {
                appLog('warning', 'manage_section: could not load high risk data: ' . $e->getMessage());
                $highRiskStudents = [];
                $assessmentByStudent = [];
            }

            include APP_ROOT . '/views/manage_section.php';
            break;  // end of case 'manage_section'

        // ── Grade Entry Worksheet ─────────────────────────────────────────────────
        // Confirm access to the student, then load the selected term's courses and grade summary.
        // Tinitiyak ang access sa estudyante, saka kinukuha ang mga kurso at buod ng grades sa term.
        case 'advising':
            requireProgramHead();
            $student = Student::getById($studentId);
            if (!studentExists($student)) {
                flash('danger', 'Student not found.');
                redirect(['page' => 'students']);
            }
            $year    = max(1, min(4, cleanInt($_GET['year'] ?? 1)));
            $sem     = max(1, min(2, cleanInt($_GET['sem']  ?? 1)));
            $courses = Course::getByYearSem($year, $sem);
            $grades  = Grade::getForStudent($studentId);
            $summary = Grade::getTermSummary($studentId, $year, $sem);
            include APP_ROOT . '/views/advising.php';
            break;  // end of case 'advising'

        // ── Transfer Credits Management ─────────────────────────────────────────
        // Show transfer-credit records for the selected BSCS student.
        // Ipinapakita ang transfer credits ng napiling estudyante ng BSCS.
        case 'transfer':
            requireProgramHead();
            $student = Student::getById($studentId);
            if (!studentExists($student)) {
                flash('danger', 'Student not found.');
                redirect(['page' => 'students']);
            }
            include APP_ROOT . '/views/transfer.php';
            break;  // end of case 'transfer'

        // ── Choke-Point Audit ─────────────────────────────────────────────────────
        // Audit course progress and calculate academic risk.
        // Sinusuri ang progreso sa kurso at kinakalkula ang academic risk.
        case 'audit':
            requireProgramHead();
            $student = Student::getById($studentId, true);
            if (!studentExists($student)) {
                flash('danger', 'Student not found.');
                redirect(['page' => 'students']);
            }

            $auditResults = RulesEngine::auditStudent($studentId);
            $summary      = Grade::getSummary($studentId, true);
            $gwa          = $summary['gwa'];
            $failedCount  = 0;
            $incCount     = 0;
            $dropCount    = 0;
            $hasLowMark   = false;
            $grouped      = [];

            foreach ($auditResults as $c) {
                if ($c['status'] === STATUS_FAILED) $failedCount++;
                if ($c['status'] === STATUS_INC) $incCount++;
                if ($c['status'] === STATUS_DROPPED) $dropCount++;
                if ($c['raw_grade'] !== null && (int)$c['raw_grade'] <= 74) $hasLowMark = true;
                $grouped[$c['year_level']][$c['semester']][] = $c;
            }

            $yearLevel = (int)$student['year_level'];
            $risk     = RulesEngine::classifyRisk($gwa, $failedCount, $yearLevel, $incCount, $dropCount);
            $status   = RulesEngine::assessmentStatus($yearLevel, $failedCount, $risk, $hasLowMark, $incCount, $dropCount);
            $explain  = RulesEngine::riskExplanation($risk, $gwa, $failedCount, $yearLevel, $hasLowMark, $incCount, $dropCount);
            $standing = RulesEngine::getStanding($gwa);

            try {
                $transferCredits = AdvisingRecord::getTransferCredits($studentId);
            } catch (RuntimeException $e) {
                appLog('warning', "Could not load transfer credit summary for student {$studentId}: " . $e->getMessage());
                $transferCredits = [];
            }
            $recommendations = RulesEngine::advisingRecommendations($student, $auditResults, $risk, $explain, $transferCredits);
            try {
                $advisingHistory = AdvisingRecord::getForStudent($studentId);
            } catch (RuntimeException $e) {
                appLog('warning', "Could not load advising history for student {$studentId}: " . $e->getMessage());
                $advisingHistory = [];
            }
            TeacherAdvising::refreshUnavailableAssignments($studentId);
            $teacherAdvisingRequests = TeacherAdvising::getForStudent($studentId);
            $teacherAdvisingAssignmentOptions = TeacherAdvising::assignmentOptionsForCourses(
                $studentId,
                (string)$student['section'],
                $auditResults
            );
            $canRequestTeacherAdvising = $risk === 'HIGH'
                || $failedCount > 0
                || ($gwa !== null && $gwa > HIGH_RISK_GWA_THRESHOLD);
            include APP_ROOT . '/views/audit.php';
            break;  // end of case 'audit'

        // ── Export Academic Audit Report (HTML, printable) ────────────────────────
        // Renders views/export.php — a printable HTML report (use the browser's
        // Print / Save as PDF button on that page if a PDF copy is needed).
        // Binubuo ang printable audit report para sa napiling estudyante ng BSCS.
        case 'export':
            requireProgramHead();
            $student = Student::getById($studentId, true);
            if (!studentExists($student)) {
                flash('danger', 'Student not found.');
                redirect(['page' => 'students']);
            }

            $auditResults = RulesEngine::auditStudent($studentId);
            $summary      = Grade::getSummary($studentId, true);
            $gwa          = $summary['gwa'];
            $failedCount  = 0;
            $hasLowMark   = false;
            $grouped      = [];

            foreach ($auditResults as $c) {
                if ($c['status'] === STATUS_FAILED) $failedCount++;
                if ($c['raw_grade'] !== null && (int)$c['raw_grade'] <= 74) $hasLowMark = true;
                $grouped[$c['year_level']][$c['semester']][] = $c;
            }

            $yearLevel = (int)$student['year_level'];
            $risk     = RulesEngine::classifyRisk($gwa, $failedCount, $yearLevel);
            $status   = RulesEngine::assessmentStatus($yearLevel, $failedCount, $risk, $hasLowMark);
            $explain  = RulesEngine::riskExplanation($risk, $gwa, $failedCount, $yearLevel, $hasLowMark);
            $standing = RulesEngine::getStanding($gwa);

            $transferCredits = AdvisingRecord::getTransferCredits($studentId);
            $reportTransferCredits = [];
            if (!empty($student['is_transferee'])) {
                try {
                    $reportTransferCredits = dbQuery(
                        'SELECT tc.external_subject, tc.status, c.course_code, c.title AS equiv_title
                        FROM transfer_credits tc
                        JOIN courses c ON c.course_id = tc.equivalent_course_id
                        WHERE tc.student_id = ?
                        ORDER BY tc.date_approved DESC, tc.transfer_id DESC',
                        [$studentId]
                    );
                } catch (RuntimeException $e) {
                    appLog('warning', "Could not load transfer subjects for report for student ID {$studentId}: " . $e->getMessage());
                }
            }
            $recommendations = RulesEngine::advisingRecommendations($student, $auditResults, $risk, $explain, $transferCredits);
            $advisingHistory = AdvisingRecord::getForStudent($studentId);

            appLog('info', "Audit report exported for student: {$student['student_no']}");

            include APP_ROOT . '/views/export.php';
            break;  // end of case 'export'

        // ── Curriculum Browser ────────────────────────────────────────────────────
        // Group the BSCS courses by year and semester for the curriculum view.
        // Pinagsasama-sama ang mga kursong BSCS ayon sa taon at semestre.
        case 'curriculum':
            $courses    = Course::getAll();
            $grouped    = [];
            $totalUnits = 0;
            foreach ($courses as $c) {
                $grouped[$c['year_level']][$c['semester']][] = $c;
                $totalUnits += (int)$c['units'];
            }
            include APP_ROOT . '/views/curriculum.php';
            break;  // end of case 'curriculum'

        // ── Academic Reports ──────────────────────────────────────────────────────
        // Build per-student grade, standing, failure, and risk summaries for the reports page.
        // Gumagawa ng buod ng grades, standing, bagsak, at risk ng bawat estudyante para sa reports page.
        case 'reports':
            requireProgramHead();
            $students   = Student::getAll();
            $reportData = [];

            foreach ($students as $s) {
                $sid = (int)$s['student_id'];
                try {
                    $summary = Grade::getSummary($sid);
                    $auditR  = RulesEngine::auditStudent($sid);
                    $gwa     = $summary['gwa'];
                    $failed  = 0;
                    $hasLowMark = false;

                    foreach ($auditR as $c) {
                        if ($c['status'] === STATUS_FAILED) $failed++;
                        if ($c['raw_grade'] !== null && (int)$c['raw_grade'] <= 74) $hasLowMark = true;
                    }

                    $yearLevel    = (int)$s['year_level'];
                    $risk         = RulesEngine::classifyRisk($gwa, $failed, $yearLevel);
                    $reportData[] = [
                        'student'      => $s,
                        'gwa'          => $gwa,
                        'standing'     => RulesEngine::getStanding($gwa),
                        'passed_units' => $summary['passed_units'],
                        'failed'       => $failed,
                        'risk'         => $risk,
                        'status'       => RulesEngine::assessmentStatus($yearLevel, $failed, $risk, $hasLowMark),
                        'explain'      => RulesEngine::riskExplanation($risk, $gwa, $failed, $yearLevel, $hasLowMark),
                    ];
                } catch (RuntimeException $e) {
                    appLog('warning', "Reports: skipped student ID {$sid}: " . $e->getMessage());
                }
            }
            include APP_ROOT . '/views/reports.php';
            break;  // end of case 'reports'

        // ── 404 ───────────────────────────────────────────────────────────────────
        // Return a not-found response and render the application's error page for unknown routes.
        // Nagbabalik ito ng not-found response at ipinapakita ang error page para sa hindi kilalang route.
        default:
            http_response_code(404);
            include APP_ROOT . '/views/error.php';
            break;
    } // end switch ($page): GET page requests -> data loaded -> view included

    // ── END OF index.php ──────────────────────────────────────────────────────────
    // By now exactly one view was rendered through views/layout.php (or a file/JSON was sent).
    // Flow summary: browser click -> index.php (guard + route) -> model -> MySQL -> view -> HTML.
