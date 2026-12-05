<?php
/**
 * BSCS curriculum data access using prepared PDO statements.
 * IL: Sunod-sunod nga agos: basaon ang curriculum -> ibalik ang course rows ->
 * gamiton sang audit kag advising; ginacache ang resulta sa sulod sang request.
 * EN: Read curriculum records -> return course rows -> serve audit/advising;
 * cache repeated reads for the current request.
 *
 * SYSTEM FLOW:
 * index.php and RulesEngine use this model to load active subjects, curriculum
 * year/semester lists, course details, and prerequisite-related course data.
 * Per-request caches avoid repeated reads of the same curriculum records.
 */
declare(strict_types=1);
defined('APP_ROOT') or die('Direct access not permitted.');

class Course
{
    /*
     * FUNCTION / DATABASE MAP
     * getAll: SELECT active courses -> curriculum cache.
     * getByYearSem: SELECT/filter courses by year and semester -> year/semester cache.
     * getById: SELECT or cache lookup for one course.
     * Save/deactivate operations are dispatched from index.php and update courses/prerequisites.
     *
     * Flow: admin/course view button -> save_course action -> courses/prerequisites
     * -> Course cache invalidation or per-request reload -> curriculum/audit view.
     */
    private static ?array $allCache = null;
    private static array $yearSemCache = [];

    /**
     * getAll()
     *
     * Returns every active BSCS course.
     * IL: Kuhaon ang tanan nga aktibo nga kurso kag i-cache; i-log ukon ipasa ang DB error.
     * EN: Load and cache active courses, logging failures or rethrowing when requested.
     * @return array
     */
    public static function getAll(bool $throwOnFailure = false): array
    {
        if (self::$allCache !== null) {
            return self::$allCache;
        }

        try {
            self::$allCache = dbQuery(
                'SELECT course_id, course_code, title, lec, lab, units,
                        year_level, semester, prereq_text, is_active
                   FROM courses WHERE is_active = 1
                  ORDER BY year_level ASC, semester ASC, course_code ASC'
            );
        } catch (RuntimeException $e) {
            appLog('error', 'Course::getAll failed: ' . $e->getMessage());
            if ($throwOnFailure) {
                throw $e;
            }
            self::$allCache = [];
        }

        return self::$allCache;
    } // end of getAll()

    /**
     * getByYearSem()
     *
     * Returns active BSCS courses for one year level and semester.
     * IL: I-filter ang kurso suno sa year/semester kag gamiton ang cache kon ara na.
     * EN: Return courses for a year/semester, reusing cached curriculum data when possible.
     *
     * @param int         $year
     * @param int         $sem
     * @return array
     */
    public static function getByYearSem(int $year, int $sem): array
    {
        $cacheKey = "{$year}-{$sem}";

        if (isset(self::$yearSemCache[$cacheKey])) {
            return self::$yearSemCache[$cacheKey];
        }

        // Reuse the full curriculum list if we already loaded it — avoids
        // a second round-trip to the database.
        if (self::$allCache !== null) {
            self::$yearSemCache[$cacheKey] = array_values(array_filter(
                self::$allCache,
                fn($c) => (int)$c['year_level'] === $year && (int)$c['semester'] === $sem
            ));
            return self::$yearSemCache[$cacheKey];
        }

        try {
            self::$yearSemCache[$cacheKey] = dbQuery(
                'SELECT course_id, course_code, title, lec, lab, units,
                        year_level, semester, prereq_text
                   FROM courses
                  WHERE year_level = ? AND semester = ? AND is_active = 1
                  ORDER BY course_code ASC',
                [$year, $sem]
            );
        } catch (RuntimeException $e) {
            appLog('error', "Course::getByYearSem({$year},{$sem}) failed: " . $e->getMessage());
            self::$yearSemCache[$cacheKey] = [];
        }

        return self::$yearSemCache[$cacheKey];
    } // end of getByYearSem()

    /**
     * getById()
     *
     * Looks up a single BSCS course by ID.
     * IL: Pangitaon anay sa cache, dayon sa database kon wala pa sa memory.
     * EN: Find one active course in cache first, then query the database if needed.
     *
     * @param int $courseId
     * @return array|null
     */
    public static function getById(int $courseId): ?array
    {
        if ($courseId <= 0) return null;

        if (self::$allCache !== null) {
            foreach (self::$allCache as $c) {
                if ((int)$c['course_id'] === $courseId) return $c;
            }
        }

        try {
            $rows = dbQuery(
                'SELECT course_id, course_code, title, lec, lab, units,
                        year_level, semester, prereq_text
                   FROM courses WHERE course_id = ? AND is_active = 1 LIMIT 1',
                [$courseId]
            );
            return $rows[0] ?? null;
        } catch (RuntimeException $e) {
            appLog('error', "Course::getById({$courseId}) failed: " . $e->getMessage());
            return null;
        }
    } // end of getById()
}
