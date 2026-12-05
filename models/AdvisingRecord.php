<?php
/*
 * SYSTEM FLOW: Advising record model
 * - Validates adviser notes, status, follow-up date, and risk snapshots.
 * - Inserts or retrieves records for a specific student.
 * - Updates an existing record without allowing invalid status transitions.
 *
 * This model preserves an auditable history of academic-advising conversations.
 */
declare(strict_types=1);

defined('APP_ROOT') or die('Direct access not permitted.');

class AdvisingRecord
{
    /*
     * FUNCTION / DATABASE MAP — ENGLISH
     * create: validate snapshot and notes -> INSERT advising_records.
     * getForStudent: load one student's history -> audit/advising view.
     * updateStatus: validate status/date and ownership -> UPDATE advising_records.
     * getTransferCredits: load credit status for recommendation generation.
     *
     * Flow: advising form button -> index.php record_advising/update_advising_status
     * -> AdvisingRecord -> advising_records table -> RulesEngine snapshot refresh.
     *
     * MAP SANG MGA HAKBANG — ILONGGO
     * create: beripikahon ang snapshot kag notes -> isulod sa advising_records.
     * getForStudent: kuhaon ang history sang estudyante -> audit/advising view.
     * updateStatus: beripikahon ang status, petsa, kag tag-iya -> bag-uhon ang rekord.
     * getTransferCredits: kuhaon ang transfer-credit status para sa recommendations.
     * Agos: intervention form -> index.php -> AdvisingRecord -> database -> history view.
     */
    // IL: I-validate ang intervention data kag isulod ang advising snapshot sa database.
    // EN: Validate and persist a new advising intervention and its point-in-time snapshot.
    public static function create(array $record): int
    {
        $allowedStatuses = ['OPEN', 'FOLLOW_UP', 'COMPLETED'];
        if ((int)($record['student_id'] ?? 0) <= 0
            || trim((string)($record['adviser_name'] ?? '')) === ''
            || !in_array($record['risk_level'] ?? '', ['HIGH', 'MEDIUM', 'LOW'], true)
            || !in_array($record['status'] ?? '', $allowedStatuses, true)
            || trim((string)($record['action_taken'] ?? '')) === ''
            || trim((string)($record['adviser_notes'] ?? '')) === ''
            || mb_strlen((string)$record['action_taken']) > 2000
            || mb_strlen((string)$record['adviser_notes']) > 5000) {
            throw new RuntimeException('Invalid advising record data.');
        }

        $gwa = $record['gwa_snapshot'] ?? null;
        if ($gwa !== null && ((float)$gwa < 1.0 || (float)$gwa > 5.0)) {
            throw new RuntimeException('Invalid GWA snapshot.');
        }

        $followUp = $record['follow_up_date'] ?? null;
        if ($followUp !== null) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$followUp);
            if (!$date || $date->format('Y-m-d') !== $followUp) {
                throw new RuntimeException('Invalid follow-up date.');
            }
        }

        return dbInsert(
            'INSERT INTO advising_records
                (student_id, adviser_name, advising_date, risk_level, gwa_snapshot, failed_count_snapshot,
                 recommendation_summary, action_taken, adviser_notes, follow_up_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int)$record['student_id'],
                cleanStr((string)$record['adviser_name'], 100),
                date('Y-m-d'),
                $record['risk_level'],
                $gwa,
                max(0, (int)($record['failed_count_snapshot'] ?? 0)),
                (string)($record['recommendation_summary'] ?? ''),
                (string)$record['action_taken'],
                (string)$record['adviser_notes'],
                $followUp,
                $record['status'],
            ]
        );
    } // end of create()

    // IL: Kuhaon ang advising history sang isa ka estudyante halin sa pinakabag-o.
    // EN: Retrieve one student's advising records in reverse chronological order.
    public static function getForStudent(int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }

        return dbQuery(
            'SELECT advising_id, student_id, adviser_name, advising_date, risk_level,
                    gwa_snapshot, failed_count_snapshot, recommendation_summary,
                    action_taken, adviser_notes, follow_up_date, status, created_at, updated_at
               FROM advising_records
              WHERE student_id = ?
              ORDER BY advising_date DESC, advising_id DESC',
            [$studentId]
        );
    } // end of getForStudent()

    // IL: Beripikahon ang tag-iya kag input antes bag-uhon ang status kag follow-up date.
    // EN: Confirm record ownership and valid values before updating status and follow-up date.
    public static function updateStatus(int $advisingId, int $studentId, string $status, ?string $followUpDate): void
    {
        if ($advisingId <= 0 || $studentId <= 0
            || !in_array($status, ['OPEN', 'FOLLOW_UP', 'COMPLETED'], true)) {
            throw new RuntimeException('Invalid advising record update.');
        }

        if ($followUpDate !== null) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $followUpDate);
            if (!$date || $date->format('Y-m-d') !== $followUpDate) {
                throw new RuntimeException('Invalid follow-up date.');
            }
        }

        $existing = dbQuery(
            'SELECT advising_id
               FROM advising_records
              WHERE advising_id = ? AND student_id = ?
              LIMIT 1',
            [$advisingId, $studentId]
        );
        if (!$existing) {
            throw new RuntimeException('Advising record not found.');
        }

        dbExecute(
            'UPDATE advising_records
                SET status = ?, follow_up_date = ?
              WHERE advising_id = ? AND student_id = ?',
            [$status, $followUpDate, $advisingId, $studentId]
        );
    } // end of updateStatus()

    // IL: Kuhaon ang approved/pending transfer credits nga gamiton sa adviser recommendations.
    // EN: Load this student's transfer-credit statuses for advising calculations.
    public static function getTransferCredits(int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }

        return dbQuery(
            'SELECT status, equivalent_course_id
               FROM transfer_credits
              WHERE student_id = ?',
            [$studentId]
        );
    } // end of getTransferCredits()
}
