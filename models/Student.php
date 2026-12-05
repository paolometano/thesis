<?php
/**
 * models/Student.php
 * -------------------
 * Student model — CRUD operations via PDO / MySQL (XAMPP-compatible).
 * BSCS Academic Advising System v6.0
 *
 * PURPOSE: Encapsulates all student data access and mutation using
 *          native MySQL prepared statements via PDO. Replaces the
 *          Supabase REST API calls from v5.0.
 *
 * SECURITY: All queries use PDO prepared statements (no SQL injection possible).
 * CACHING:  Per-request static cache to avoid redundant DB hits.
 */

declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

class Student
{
    /*
     * FUNCTION / DATABASE MAP
     * getAll, getById, getBySectionAndYear, getSectionSummary:
     *   SELECT from students -> per-request cache -> list/section/dashboard data.
     * existsByNo, hasPotentialDuplicate:
     *   SELECT existence checks before create/update business actions.
     * create:
     *   validation + duplicate checks -> INSERT students -> invalidate cache.
     * update:
     *   validate year/name/section -> UPDATE students -> invalidate cache.
     * delete:
     *   DELETE grades first, then DELETE students -> invalidate cache.
     *
     * Call chain: view form -> index.php -> Student method -> dbQuery/dbExecute/dbInsert
     * -> MySQL students/grades table -> flash response -> redirect and view reload.
     */
    /** Per-request in-memory cache for getAll() */
    private static ?array $allCache = null;

    // ─────────────────────────────────────────────────────────────────────────
    // READ OPERATIONS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * getAll()
     * Fetches BSCS students ordered by full_name ascending.
     * Cached per-request to minimize DB round-trips.
     *
     * @param bool $refresh  Force cache invalidation and re-fetch
     * @return array<int, array>
     */
    public static function getAll(bool $refresh = false): array
    {
        if (self::$allCache !== null && !$refresh) {
            return self::$allCache;
        }

        try {
            self::$allCache = dbQuery(
                'SELECT student_id, student_no, full_name, year_level, section,
                        is_transferee, created_at, updated_at
                   FROM students
                  ORDER BY full_name ASC'
            );
        } catch (RuntimeException $e) {
            appLog('error', 'Student::getAll failed: ' . $e->getMessage());
            self::$allCache = [];
        }

        return self::$allCache;
    } // end of getAll()

    /**
     * getAll()
     * Fetches all students in the BSCS-only installation.
     *
     * @param bool $refresh  Force cache invalidation and re-fetch
     * @return array<int, array>
     */
    /**
     * invalidateCache()
     * Clears the per-request cache after any write operation.
     */
    public static function invalidateCache(): void
    {
        self::$allCache = null;
    } // end of invalidateCache()

    /**
     * getById()
     * Fetches a single student by their database primary key.
     *
     * @param int $id  student_id
     * @return array|null  Student row or null if not found
     */
    public static function getById(int $id, bool $throwOnFailure = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        // Check in-memory cache before hitting the database
        if (self::$allCache !== null) {
            foreach (self::$allCache as $s) {
                if ((int)$s['student_id'] === $id) {
                    return $s;
                }
            }
        }

        try {
            $rows = dbQuery(
                'SELECT student_id, student_no, full_name, year_level, section, is_transferee
                   FROM students
                  WHERE student_id = ?
                  LIMIT 1',
                [$id]
            );
            return $rows[0] ?? null;
        } catch (RuntimeException $e) {
            appLog('error', "Student::getById({$id}) failed: " . $e->getMessage());
            if ($throwOnFailure) {
                throw $e;
            }
            return null;
        }
    } // end of getById()

    /**
     * existsByNo()
     * Checks if a student number already exists (for duplicate prevention).
     *
     * @param string $studentNo
     * @param int    $excludeId  Optional: skip this ID (for edit validation)
     * @return bool
     */
    public static function existsByNo(string $studentNo, int $excludeId = 0): bool
    {
        try {
            $sql    = 'SELECT 1 FROM students WHERE student_no = ? LIMIT 1';
            $params = [$studentNo];

            if ($excludeId > 0) {
                $sql    = 'SELECT 1 FROM students WHERE student_no = ? AND student_id != ? LIMIT 1';
                $params = [$studentNo, $excludeId];
            }

            $rows = dbQuery($sql, $params);
            return !empty($rows);
        } catch (RuntimeException $e) {
            appLog('error', 'Student::existsByNo failed: ' . $e->getMessage());
            throw new RuntimeException('Could not verify whether the student number is already in use.');
        }
    } // end of existsByNo()

    /**
     * Checks for a likely duplicate based on the same name, year, and section.
     */
    public static function hasPotentialDuplicate(
        string $fullName,
        int $yearLevel,
        string $section
    ): bool {
        try {
            return !empty(dbQuery(
                'SELECT 1
                   FROM students
                  WHERE LOWER(TRIM(full_name)) = LOWER(TRIM(?))
                    AND year_level = ? AND section = ?
                  LIMIT 1',
                [trim($fullName), $yearLevel, trim($section)]
            ));
        } catch (RuntimeException $e) {
            appLog('error', 'Student::hasPotentialDuplicate failed: ' . $e->getMessage());
            throw new RuntimeException('Could not check for a possible duplicate student record.');
        }
    } // end of hasPotentialDuplicate()

    /**
     * getBySectionAndYear()
     * Returns students filtered by year level and section.
     * Uses the in-memory cache when available.
     *
     * @param int         $yearLevel  1–4
     * @param string      $section
     * @return array<int, array>
     */
    public static function getBySectionAndYear(int $yearLevel, string $section): array
    {
        // Use cache if populated to avoid extra query
        if (self::$allCache !== null) {
            return array_values(array_filter(
                self::$allCache,
                fn($s) => (int)$s['year_level'] === $yearLevel
                       && $s['section'] === $section
            ));
        }

        try {
            return dbQuery(
                'SELECT student_id, student_no, full_name, year_level, section
                   FROM students
                  WHERE year_level = ? AND section = ?
                  ORDER BY full_name ASC',
                [$yearLevel, $section]
            );
        } catch (RuntimeException $e) {
            appLog('error', 'Student::getBySectionAndYear failed: ' . $e->getMessage());
            return [];
        }
    } // end of getBySectionAndYear()

    /**
     * getSectionSummary()
     * Returns BSCS student counts grouped by year and section.
     * Used by the dashboard to build section cards.
     *
     * @return array<int, array<string, int>>  [year_level => [section => count]]
     */
    public static function getSectionSummary(): array
    {
        $all  = self::getAll();
        $data = [];

        foreach ($all as $s) {
            $year    = (int)$s['year_level'];
            $section = $s['section'] ?: 'Unassigned';
            $data[$year][$section] = ($data[$year][$section] ?? 0) + 1;
        }

        ksort($data);
        foreach ($data as &$sections) {
            ksort($sections);
        }

        return $data;
    } // end of getSectionSummary()

    // ─────────────────────────────────────────────────────────────────────────
    // WRITE OPERATIONS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * create()
     * Inserts a new student. Validates format and checks for duplicates.
     *
     * @param string $studentNo  Flexible format (2025-C-001, AJ-C081404, etc.)
     * @param string $fullName
     * @param int    $yearLevel  1–4
     * @param string $section
     * @param int    $isTransferee
     * @return int   New student_id
     * @throws RuntimeException on validation or DB error
     */
    public static function create(
        string $studentNo,
        string $fullName,
        int    $yearLevel,
        string $section,
        int    $isTransferee = 0,
        bool   $allowPotentialDuplicate = false
    ): int {
        // Validate student number format (letters, digits, hyphens; 3–40 chars)
        if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{2,39}$/i', $studentNo)) {
            throw new RuntimeException("Invalid student number format: '{$studentNo}'.");
        }
        if ($yearLevel < 1 || $yearLevel > 4) {
            throw new RuntimeException("Year level must be 1–4, got: {$yearLevel}.");
        }
        if (mb_strlen(trim($fullName)) === 0) {
            throw new RuntimeException('Full name cannot be empty.');
        }
        if (mb_strlen(trim($fullName)) > 120) {
            throw new RuntimeException('Full name must be 120 characters or fewer.');
        }
        if (mb_strlen($section) > 30 || preg_match('/[\r\n<>]/', $section)) {
            throw new RuntimeException('Invalid section.');
        }
        if (!in_array($isTransferee, [0, 1], true)) {
            throw new RuntimeException('Invalid transferee flag.');
        }

        // Duplicate check before inserting
        if (self::existsByNo($studentNo)) {
            throw new RuntimeException("Student number '{$studentNo}' already exists.");
        }
        if (!$allowPotentialDuplicate && self::hasPotentialDuplicate($fullName, $yearLevel, $section)) {
            throw new RuntimeException(
                'A student with the same name, year, and section already exists. '
                . 'Check the existing record. If this is a different student, confirm the warning and submit again.'
            );
        }

        try {
            $newId = dbInsert(
                'INSERT INTO students (student_no, full_name, year_level, section, is_transferee)
                 VALUES (?, ?, ?, ?, ?)',
                [$studentNo, trim($fullName), $yearLevel, trim($section), $isTransferee ? 1 : 0]
            );
        } catch (RuntimeException $e) {
            // Surface duplicate key as a friendly message
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                throw new RuntimeException("Student number '{$studentNo}' already exists.");
            }
            throw new RuntimeException('Failed to create student: ' . $e->getMessage());
        }

        if ($newId <= 0) {
            throw new RuntimeException('Failed to create student — no ID returned.');
        }

        self::invalidateCache();
        return $newId;
    } // end of create()

    /**
     * update()
     * Updates student info (full_name, year_level, section).
     * The student number is immutable after creation.
     *
     * @param int    $id
     * @param string $fullName
     * @param int    $yearLevel
     * @param string $section
     * @throws RuntimeException
     */
    public static function update(
        int    $id,
        string $fullName,
        int    $yearLevel,
        string $section
    ): void {
        if ($id <= 0) {
            throw new RuntimeException('Invalid student ID.');
        }
        if ($yearLevel < 1 || $yearLevel > 4) {
            throw new RuntimeException("Year level must be 1–4, got: {$yearLevel}.");
        }
        if (mb_strlen(trim($fullName)) === 0 || mb_strlen(trim($fullName)) > 120) {
            throw new RuntimeException('Full name is required and must be 120 characters or fewer.');
        }
        if (mb_strlen($section) > 30 || preg_match('/[\r\n<>]/', $section)) {
            throw new RuntimeException('Invalid section.');
        }

        try {
            dbExecute(
                'UPDATE students
                    SET full_name = ?, year_level = ?, section = ?
                  WHERE student_id = ?',
                [$fullName, $yearLevel, $section, $id]
            );
        } catch (RuntimeException $e) {
            throw new RuntimeException('Failed to update student: ' . $e->getMessage());
        }

        self::invalidateCache();
    } // end of update()

    /**
     * delete()
     * Deletes a student and all their grade records.
     * ON DELETE CASCADE handles grades at the DB level;
     * we also delete explicitly as a safety net.
     *
     * @param int $id
     * @throws RuntimeException
     */
    public static function delete(int $id): void
    {
        if ($id <= 0) {
            return;
        }

        try {
            // Grades cascade-deleted via FK; this is an explicit safety net
            dbExecute('DELETE FROM grades   WHERE student_id = ?', [$id]);
            dbExecute('DELETE FROM students WHERE student_id = ?', [$id]);
        } catch (RuntimeException $e) {
            appLog('error', "Student::delete({$id}) failed: " . $e->getMessage());
            throw $e;
        }

        self::invalidateCache();
    } // end of delete()
}
