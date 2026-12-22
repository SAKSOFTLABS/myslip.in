<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Models\AuditLog;

/**
 * Core Financial Year Management Service (Indian FY: April 1 – March 31)
 * Shared across MYSLIP Cloud SaaS, Offline Standalone, and Offline LAN Editions.
 *
 * Strictly independent of SaaS subscriptions and Offline hardware licenses.
 */
class FinancialYearService
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PROVISIONAL_OPEN = 'provisional_open';
    public const STATUS_CLOSING_IN_PROGRESS = 'closing_in_progress';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_REOPENED = 'reopened';

    public const OPENING_INITIAL = 'initial';
    public const OPENING_PROVISIONAL = 'provisional';
    public const OPENING_RECON_REQUIRED = 'reconciliation_required';
    public const OPENING_FINALIZED = 'finalized';

    /**
     * Resolve Indian Financial Year (April 1 – March 31) for any YYYY-MM-DD date.
     */
    public static function resolveIndianFyForDate(?string $ymd = null): array
    {
        $ts = $ymd ? strtotime($ymd) : time();
        if ($ts === false) {
            $ts = time();
        }
        $year = (int)date('Y', $ts);
        $month = (int)date('n', $ts);
        $startYear = ($month >= 4) ? $year : ($year - 1);
        $endYear = $startYear + 1;

        return [
            'start_year' => $startYear,
            'end_year' => $endYear,
            'fy_name' => "{$startYear}-{$endYear}",
            'start_date' => "{$startYear}-04-01",
            'end_date' => "{$endYear}-03-31",
        ];
    }

    /**
     * Fetch all financial years for a company ordered newest first.
     */
    public static function getCompanyFinancialYears(int $companyId): array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        if ($companyId <= 0) {
            return [];
        }
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT fy.*,
                    prev.fy_name AS previous_fy_name,
                    prev.status AS previous_fy_status,
                    acc.account_name AS profit_transfer_account_name,
                    u_cl.full_name AS closed_by_name,
                    u_ro.full_name AS reopened_by_name
             FROM `financial_years` fy
             LEFT JOIN `financial_years` prev ON fy.previous_fy_id = prev.id
             LEFT JOIN `accounts` acc ON fy.profit_transfer_account_id = acc.id
             LEFT JOIN `users` u_cl ON fy.closed_by = u_cl.id
             LEFT JOIN `users` u_ro ON fy.reopened_by = u_ro.id
             WHERE fy.company_id = :cid
             ORDER BY fy.start_date DESC, fy.id DESC",
            ['cid' => $companyId]
        );
    }

    /**
     * Fetch financial years this user is authorized to view/switch to.
     */
    public static function getAllowedFinancialYears(int $companyId, ?int $userId = null, ?bool $isSuperAdmin = null): array
    {
        $all = self::getCompanyFinancialYears($companyId);
        $userId = $userId ?? Session::getUserId();
        $isSuperAdmin = $isSuperAdmin ?? Session::isSuperAdmin();

        if ($isSuperAdmin || !$userId) {
            return $all;
        }

        $restrictions = PermissionService::getRestrictions($userId, $companyId);
        $allowedIds = $restrictions['allowed_financial_year_ids'] ?? [];
        if (empty($allowedIds)) {
            return $all;
        }

        return array_values(array_filter(
            $all,
            static fn(array $fy): bool => in_array((int)$fy['id'], $allowedIds, true)
        ));
    }

    /**
     * Fetch a single financial year scoped strictly to `$companyId`.
     */
    public static function getById(int $companyId, int $fyId): ?array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        if ($companyId <= 0 || $fyId <= 0) {
            return null;
        }
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT * FROM `financial_years` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => $fyId, 'cid' => $companyId]
        );
        return $row ?: null;
    }

    /**
     * Resolve the currently active FY in session (refreshing from DB).
     */
    public static function getActiveSessionFy(int $companyId): ?array
    {
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        if ($fyId > 0) {
            $fy = self::getById($companyId, $fyId);
            if ($fy) {
                return $fy;
            }
        }
        $db = Database::getInstance();
        $fy = $db->fetchOne(
            "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `is_current` DESC, `start_date` DESC LIMIT 1",
            ['cid' => $companyId]
        );
        return $fy ?: null;
    }

    /**
     * Determine whether an FY is locked (read-only).
     */
    public static function isLocked(?array $fy): bool
    {
        if (!$fy) {
            return false;
        }
        $status = (string)($fy['status'] ?? '');
        if ($status === self::STATUS_CLOSED || $status === self::STATUS_CLOSING_IN_PROGRESS) {
            return true;
        }
        return !empty($fy['is_closed']) && $status !== self::STATUS_REOPENED;
    }

    /**
     * Strict server-side write guard:
     *  - Blocks creating/editing/cancelling/deleting transactions in a closed/closing FY.
     *  - Optionally validates that `$voucherDate` falls inside `[fy.start_date, fy.end_date]`.
     *
     * @throws \RuntimeException
     */
    public static function assertWritable(int $companyId, int $fyId, ?string $voucherDate = null, string $actionLabel = 'save this transaction'): array
    {
        $fy = self::getById($companyId, $fyId);
        if (!$fy) {
            throw new \RuntimeException('Selected Financial Year could not be found.');
        }

        $status = (string)($fy['status'] ?? self::STATUS_ACTIVE);
        if ($status === self::STATUS_CLOSING_IN_PROGRESS) {
            throw new \RuntimeException("Financial Year {$fy['fy_name']} is currently being closed. Please wait a moment and try again.");
        }
        if (self::isLocked($fy)) {
            throw new \RuntimeException("Financial Year {$fy['fy_name']} is CLOSED (Read-Only). You cannot {$actionLabel}. Switch to an open Financial Year or ask an authorized administrator to reopen {$fy['fy_name']}.");
        }

        if ($voucherDate !== null && trim($voucherDate) !== '') {
            $normalized = preg_match('/^\d{4}-\d{2}-\d{2}$/', $voucherDate) ? $voucherDate : (function_exists('parseDateToDb') ? parseDateToDb($voucherDate) : $voucherDate);
            if ($normalized && ($normalized < $fy['start_date'] || $normalized > $fy['end_date'])) {
                $startDisp = function_exists('formatDate') ? formatDate($fy['start_date']) : $fy['start_date'];
                $endDisp = function_exists('formatDate') ? formatDate($fy['end_date']) : $fy['end_date'];
                $vDisp = function_exists('formatDate') ? formatDate($normalized) : $normalized;
                throw new \RuntimeException(
                    "Transaction date ({$vDisp}) falls outside the selected Financial Year {$fy['fy_name']} ({$startDisp} to {$endDisp}). Please change the date or switch to the matching Financial Year."
                );
            }
        }

        return $fy;
    }

    /**
     * Switch the logged-in user's session Financial Year (per-user session; does NOT disrupt other LAN users).
     */
    public static function switchActiveFinancialYear(int $companyId, int $fyId, ?int $userId = null, ?bool $isSuperAdmin = null): array
    {
        $fy = self::getById($companyId, $fyId);
        if (!$fy) {
            throw new \RuntimeException('Selected Financial Year does not exist for this company.');
        }

        $userId = $userId ?? Session::getUserId();
        $isSuperAdmin = $isSuperAdmin ?? Session::isSuperAdmin();

        if (!$isSuperAdmin && $userId && !PermissionService::canAccessFinancialYear($fyId, $userId, $companyId)) {
            throw new \RuntimeException("You do not have permission to access Financial Year {$fy['fy_name']}.");
        }

        Session::setFinancialYear($fy);
        AuditLog::log('Switched Financial Year', 'FinancialYear', $fyId, [
            'fy_name' => $fy['fy_name'],
            'status' => $fy['status'] ?? 'active',
        ]);

        return $fy;
    }

    /**
     * Create a new Indian Financial Year (April 1 – March 31) with concurrency-safe locking,
     * numbering series initialization, and optional provisional opening snapshot generation.
     */
    public static function createFinancialYear(
        int $companyId,
        int $startYear,
        ?int $userId = null,
        bool $setCurrent = false,
        bool $generateProvisionalOpening = true,
        string $triggerReason = 'Manual creation'
    ): array {
        FinancialYearMigrationService::ensureSchemaAndPermissions();

        if ($startYear < 2000 || $startYear > 2099) {
            throw new \InvalidArgumentException('Financial Year start year must be between 2000 and 2099.');
        }

        $endYear = $startYear + 1;
        $fyName = "{$startYear}-{$endYear}";
        $startDate = "{$startYear}-04-01";
        $endDate = "{$endYear}-03-31";
        $db = Database::getInstance();

        $runTx = function (Database $db) use ($companyId, $fyName, $startDate, $endDate, $userId, $setCurrent, $generateProvisionalOpening, $triggerReason): array {
            // Lock all FY rows for this company to prevent concurrent duplicate creation (Cloud / LAN)
            $existingFys = $db->fetchAll(
                "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `start_date` ASC FOR UPDATE",
                ['cid' => $companyId]
            );

            foreach ($existingFys as $ex) {
                if ($ex['start_date'] === $startDate && $ex['end_date'] === $endDate) {
                    return ['fy' => $ex, 'created' => false];
                }
                // Overlap guard
                if (!($endDate < $ex['start_date'] || $startDate > $ex['end_date'])) {
                    throw new \RuntimeException("Financial Year {$fyName} overlaps with existing FY {$ex['fy_name']} ({$ex['start_date']} to {$ex['end_date']}).");
                }
            }

            // Locate immediately preceding FY (if any)
            $prevFy = null;
            $expectedPrevEnd = date('Y-m-d', strtotime($startDate . ' -1 day'));
            foreach ($existingFys as $ex) {
                if ($ex['end_date'] === $expectedPrevEnd) {
                    $prevFy = $ex;
                    break;
                }
            }
            if (!$prevFy && !empty($existingFys)) {
                // Closest earlier FY
                foreach (array_reverse($existingFys) as $ex) {
                    if ($ex['end_date'] < $startDate) {
                        $prevFy = $ex;
                        break;
                    }
                }
            }

            $hasPrev = ($prevFy !== null);
            $prevIsClosed = $hasPrev && self::isLocked($prevFy);

            $status = $hasPrev
                ? ($prevIsClosed ? self::STATUS_ACTIVE : self::STATUS_PROVISIONAL_OPEN)
                : self::STATUS_ACTIVE;

            $openingStatus = $hasPrev
                ? ($prevIsClosed ? self::OPENING_FINALIZED : self::OPENING_PROVISIONAL)
                : self::OPENING_INITIAL;

            if ($setCurrent) {
                $db->execute("UPDATE `financial_years` SET `is_current` = 0 WHERE `company_id` = :cid", ['cid' => $companyId]);
            }

            $db->execute(
                "INSERT INTO `financial_years`
                 (`company_id`, `previous_fy_id`, `fy_name`, `start_date`, `end_date`, `is_current`, `is_closed`, `status`, `opening_status`, `active_opening_version`)
                 VALUES
                 (:cid, :prev_id, :fy_name, :st, :en, :is_cur, 0, :status, :op_status, 0)",
                [
                    'cid' => $companyId,
                    'prev_id' => $prevFy ? (int)$prevFy['id'] : null,
                    'fy_name' => $fyName,
                    'st' => $startDate,
                    'en' => $endDate,
                    'is_cur' => $setCurrent || empty($existingFys) ? 1 : 0,
                    'status' => $status,
                    'op_status' => $openingStatus,
                ]
            );
            $newFyId = (int)$db->lastInsertId();

            // Re-link any later FY whose previous_fy_id should point to this FY (historical insertion case)
            $expectedNextStart = date('Y-m-d', strtotime($endDate . ' +1 day'));
            $db->execute(
                "UPDATE `financial_years`
                 SET `previous_fy_id` = :new_id
                 WHERE `company_id` = :cid AND `start_date` = :next_st AND (`previous_fy_id` IS NULL OR `previous_fy_id` != :new_id2)",
                ['new_id' => $newFyId, 'cid' => $companyId, 'next_st' => $expectedNextStart, 'new_id2' => $newFyId]
            );

            // Provision fresh Numbering Series starting at 1 (honoring existing Global Settings prefix rules)
            self::initializeNumberingSeriesForFy($db, $companyId, $newFyId);

            $newFy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `id` = :id LIMIT 1", ['id' => $newFyId]);

            // Generate initial/provisional opening snapshot if a preceding FY exists and FyOpeningSnapshotService is available
            if ($hasPrev && $generateProvisionalOpening && class_exists(FyOpeningSnapshotService::class)) {
                $snapType = $prevIsClosed ? 'final' : 'provisional';
                FyOpeningSnapshotService::generateSnapshot(
                    $companyId,
                    $newFyId,
                    (int)$prevFy['id'],
                    $snapType,
                    $userId,
                    $triggerReason
                );
                $newFy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `id` = :id LIMIT 1", ['id' => $newFyId]);
            }

            self::logAuditEvent(
                $companyId,
                $newFyId,
                $hasPrev && !$prevIsClosed ? 'FY_CREATED_PROVISIONAL' : 'FY_CREATED',
                $userId,
                $triggerReason,
                null,
                [
                    'fy_name' => $fyName,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'previous_fy_id' => $prevFy ? (int)$prevFy['id'] : null,
                    'status' => $newFy['status'] ?? $status,
                    'opening_status' => $newFy['opening_status'] ?? $openingStatus,
                ]
            );

            return ['fy' => $newFy, 'created' => true];
        };

        return $db->getConnection()->inTransaction() ? $runTx($db) : $db->transaction($runTx);
    }

    /**
     * Check whether a Financial Year is eligible for safe deletion.
     * Prevents deleting closed years, the company's sole FY, years with transactions,
     * or years linked as `previous_fy_id` by a newer Financial Year.
     */
    public static function getDeletionCheck(int $companyId, int $fyId): array
    {
        $db = Database::getInstance();
        $fy = self::getById($companyId, $fyId);
        if (!$fy) {
            return ['can_delete' => false, 'reason' => 'Financial Year not found.'];
        }

        $totalFys = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `financial_years` WHERE `company_id` = :cid",
            ['cid' => $companyId]
        );
        if ($totalFys <= 1) {
            return ['can_delete' => false, 'reason' => 'Cannot delete the only Financial Year of this company.'];
        }

        if (self::isLocked($fy)) {
            return ['can_delete' => false, 'reason' => "FY {$fy['fy_name']} is CLOSED. Closed financial years cannot be deleted."];
        }

        // Prevent breaking the FY chain if a newer FY carries forward from this FY
        $childFy = $db->fetchOne(
            "SELECT `fy_name` FROM `financial_years` WHERE `company_id` = :cid AND `previous_fy_id` = :fid LIMIT 1",
            ['cid' => $companyId, 'fid' => $fyId]
        );
        if ($childFy) {
            return ['can_delete' => false, 'reason' => "Cannot delete FY {$fy['fy_name']} while FY {$childFy['fy_name']} carries forward from it. Delete FY {$childFy['fy_name']} first."];
        }

        // Check all transaction & ledger tables for any records belonging to this FY
        $txTables = [
            'sales' => 'Sales Invoices',
            'purchases' => 'Purchase Bills',
            'sales_returns' => 'Sales Returns',
            'purchase_returns' => 'Purchase Returns',
            'receipts' => 'Receipts',
            'payments' => 'Payments',
            'journals' => 'Journals',
            'opening_stock_entries' => 'Opening Stock Entries',
            'ledger_entries' => 'Ledger Entries',
            'stock_movements' => 'Stock Movements',
            'pre_orders' => 'Pre-Orders',
            'gst_composition_payments' => 'GST Composition Payments',
        ];

        $found = [];
        foreach ($txTables as $tbl => $label) {
            try {
                $cnt = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM `{$tbl}` WHERE `company_id` = :cid AND `financial_year_id` = :fid",
                    ['cid' => $companyId, 'fid' => $fyId]
                );
                if ($cnt > 0) {
                    $found[] = "{$cnt} {$label}";
                }
            } catch (\Throwable $e) {
                // Optional module table may not exist
            }
        }

        if (!empty($found)) {
            return [
                'can_delete' => false,
                'reason' => "Cannot delete FY {$fy['fy_name']} because it has recorded transactions: " . implode(', ', array_slice($found, 0, 4)) . (count($found) > 4 ? ' …' : '') . '.',
            ];
        }

        return ['can_delete' => true, 'reason' => ''];
    }

    /**
     * Permanently delete an empty, unlocked leaf Financial Year inside an atomic transaction.
     * Automatically cleans up numbering_series & opening snapshots and switches active FY if needed.
     */
    public static function deleteFinancialYear(int $companyId, int $fyId, ?int $userId = null): array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $check = self::getDeletionCheck($companyId, $fyId);
        if (empty($check['can_delete'])) {
            throw new \RuntimeException((string)$check['reason']);
        }

        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($companyId, $fyId, $userId): array {
            $fy = $db->fetchOne(
                "SELECT * FROM `financial_years` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $fyId, 'cid' => $companyId]
            );
            if (!$fy) {
                throw new \RuntimeException('Financial Year not found.');
            }

            // Re-validate inside lock
            $recheck = self::getDeletionCheck($companyId, $fyId);
            if (empty($recheck['can_delete'])) {
                throw new \RuntimeException((string)$recheck['reason']);
            }

            $fyName = (string)$fy['fy_name'];
            $wasCurrent = !empty($fy['is_current']);

            // Clean up dependent FY configuration / snapshot records safely
            $db->execute(
                "DELETE FROM `numbering_series` WHERE `company_id` = :cid AND `financial_year_id` = :fid",
                ['cid' => $companyId, 'fid' => $fyId]
            );
            $db->execute(
                "DELETE FROM `fy_reconciliation_adjustments` WHERE `company_id` = :cid AND (`target_fy_id` = :fid1 OR `source_fy_id` = :fid2)",
                ['cid' => $companyId, 'fid1' => $fyId, 'fid2' => $fyId]
            );
            $db->execute(
                "DELETE FROM `fy_opening_snapshots` WHERE `company_id` = :cid AND `financial_year_id` = :fid",
                ['cid' => $companyId, 'fid' => $fyId]
            );
            try {
                $db->execute(
                    "UPDATE `company_gst_config` SET `financial_year_id` = NULL WHERE `company_id` = :cid AND `financial_year_id` = :fid",
                    ['cid' => $companyId, 'fid' => $fyId]
                );
            } catch (\Throwable $e) {}

            // Delete the Financial Year row
            $db->execute(
                "DELETE FROM `financial_years` WHERE `id` = :id AND `company_id` = :cid",
                ['id' => $fyId, 'cid' => $companyId]
            );

            // Pick fallback FY (latest remaining) and promote to is_current if needed
            $fallbackFy = $db->fetchOne(
                "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `is_current` DESC, `start_date` DESC, `id` DESC LIMIT 1",
                ['cid' => $companyId]
            );
            if ($wasCurrent && $fallbackFy) {
                $db->execute(
                    "UPDATE `financial_years` SET `is_current` = 1 WHERE `id` = :id AND `company_id` = :cid",
                    ['id' => (int)$fallbackFy['id'], 'cid' => $companyId]
                );
                $fallbackFy['is_current'] = 1;
            }

            // Record immutable audit event on fallback FY (plus global AuditLog)
            if ($fallbackFy) {
                self::logAuditEvent(
                    $companyId,
                    (int)$fallbackFy['id'],
                    'FY_DELETED',
                    $userId,
                    "Deleted empty Financial Year {$fyName} ({$fy['start_date']} to {$fy['end_date']})",
                    ['deleted_fy_id' => $fyId, 'deleted_fy_name' => $fyName],
                    ['fallback_fy_id' => (int)$fallbackFy['id'], 'fallback_fy_name' => $fallbackFy['fy_name']]
                );
            }

            return [
                'deleted_fy_name' => $fyName,
                'fallback_fy' => $fallbackFy ?: null,
            ];
        });
    }

    /**
     * Initialize fresh sequential numbering series (starting at 1) for a new FY.
     */
    public static function initializeNumberingSeriesForFy(Database $db, int $companyId, int $fyId): void
    {
        $voucherTypes = ['sale', 'purchase', 'sales_return', 'purchase_return', 'receipt', 'payment', 'journal'];
        foreach ($voucherTypes as $vtype) {
            $db->execute(
                "INSERT IGNORE INTO `numbering_series` (`company_id`, `financial_year_id`, `voucher_type`, `prefix`, `next_number`, `zero_pad`)
                 VALUES (:cid, :fy_id, :vtype, '', 1, 3)",
                ['cid' => $companyId, 'fy_id' => $fyId, 'vtype' => $vtype]
            );
        }
    }

    /**
     * Automatic April 1 Provisional Rollover (works 100% identically in Cloud, Offline Standalone, and Offline LAN).
     * Includes a Windows CMOS Clock-Skew Safety Guard to prevent bogus FY creation if system clock jumps > 1 year.
     */
    public static function autoRolloverIfDue(int $companyId, ?int $userId = null, ?string $todayOverride = null): ?array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        if ($companyId <= 0) {
            return null;
        }

        $today = $todayOverride ?: date('Y-m-d');
        $todayFyInfo = self::resolveIndianFyForDate($today);
        $db = Database::getInstance();

        // Fast check: does an FY already exist covering today's date?
        $existingTodayFy = $db->fetchOne(
            "SELECT * FROM `financial_years` WHERE `company_id` = :cid AND :today BETWEEN `start_date` AND `end_date` LIMIT 1",
            ['cid' => $companyId, 'today' => $today]
        );
        if ($existingTodayFy) {
            return null;
        }

        // Check company's latest existing FY
        $latestFy = $db->fetchOne(
            "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `end_date` DESC, `id` DESC LIMIT 1",
            ['cid' => $companyId]
        );

        if (!$latestFy) {
            // Company somehow has zero FY rows — seed current Indian FY safely
            $res = self::createFinancialYear($companyId, $todayFyInfo['start_year'], $userId, true, false, 'Auto-initialized missing Financial Year');
            return $res['fy'];
        }

        // Only auto-roll forward (never auto-create backwards if clock was reset to past)
        if ($today <= $latestFy['end_date']) {
            return null;
        }

        // Windows CMOS Clock-Skew Safety Guard:
        // Only auto-rollover cleanly into the immediately next FY (e.g., 2026-27 -> 2027-28).
        // If system clock jumped > 1 year ahead (e.g., year 2099), refuse silent auto-rollover!
        $latestEndYear = (int)substr((string)$latestFy['end_date'], 0, 4);
        if ($todayFyInfo['start_year'] > $latestEndYear + 1) {
            error_log("FinancialYearService clock-skew guard blocked auto-rollover for company {$companyId}: today={$today}, latest_fy_end={$latestFy['end_date']}");
            return null;
        }

        // Create sequentially next Indian FY (provisional_open) and switch current flag
        $res = self::createFinancialYear(
            $companyId,
            $todayFyInfo['start_year'],
            $userId,
            true,
            true,
            "Automatic April 1 provisional rollover ({$latestFy['fy_name']} -> {$todayFyInfo['fy_name']})"
        );

        return !empty($res['created']) ? $res['fy'] : null;
    }

    /**
     * Called whenever ANY transaction in `$sourceFyId` is created, edited, cancelled, or deleted.
     * If a successor FY exists (`previous_fy_id = $sourceFyId`), flags it as `reconciliation_required`.
     */
    public static function markSuccessorReconciliationRequired(
        int $companyId,
        int $sourceFyId,
        string $sourceVoucherType = '',
        int $sourceVoucherId = 0
    ): void {
        if ($companyId <= 0 || $sourceFyId <= 0) {
            return;
        }
        try {
            $db = Database::getInstance();
            $successor = $db->fetchOne(
                "SELECT `id`, `fy_name`, `opening_status` FROM `financial_years`
                 WHERE `company_id` = :cid AND `previous_fy_id` = :prev_id LIMIT 1",
                ['cid' => $companyId, 'prev_id' => $sourceFyId]
            );
            if ($successor && ($successor['opening_status'] ?? '') !== self::OPENING_RECON_REQUIRED) {
                $db->execute(
                    "UPDATE `financial_years` SET `opening_status` = :st WHERE `id` = :id AND `company_id` = :cid",
                    ['st' => self::OPENING_RECON_REQUIRED, 'id' => (int)$successor['id'], 'cid' => $companyId]
                );
            }
        } catch (\Throwable $e) {
            error_log('FinancialYearService::markSuccessorReconciliationRequired warning: ' . $e->getMessage());
        }
    }

    /**
     * Get or create the system Retained Earnings / Profit & Loss A/c (under Capital / Group 11)
     * for transferring Net Profit / Loss during year-end closing.
     */
    public static function getOrCreateRetainedEarningsAccountId(int $companyId): int
    {
        return AccountingEngine::getOrCreateAccount(
            $companyId,
            'Retained Earnings (Profit & Loss A/c)',
            'capital',
            11
        );
    }

    /**
     * List eligible Capital / Equity accounts for P&L transfer selection in the Closing Wizard.
     */
    public static function getEquityTransferAccounts(int $companyId): array
    {
        self::getOrCreateRetainedEarningsAccountId($companyId);
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT a.id, a.account_name, ag.name AS group_name
             FROM `accounts` a
             JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE a.company_id = :cid AND a.is_deleted = 0 AND ag.category = 'capital'
             ORDER BY CASE WHEN a.account_name LIKE 'Retained Earnings%' THEN 0 ELSE 1 END, a.account_name ASC",
            ['cid' => $companyId]
        );
    }

    /**
     * Append an immutable, SHA-256 checksummed audit event for Financial Year lifecycle actions.
     */
    public static function logAuditEvent(
        int $companyId,
        int $fyId,
        string $eventType,
        ?int $actorUserId = null,
        ?string $reason = null,
        ?array $beforeState = null,
        ?array $afterState = null
    ): void {
        try {
            $db = Database::getInstance();
            $actorUserId = $actorUserId ?? Session::getUserId();
            $beforeJson = $beforeState !== null ? json_encode($beforeState, JSON_UNESCAPED_UNICODE) : null;
            $afterJson = $afterState !== null ? json_encode($afterState, JSON_UNESCAPED_UNICODE) : null;
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $now = date('Y-m-d H:i:s');
            $checksum = hash('sha256', implode('|', [
                $companyId,
                $fyId,
                $eventType,
                (string)$actorUserId,
                (string)$reason,
                (string)$beforeJson,
                (string)$afterJson,
                $now,
            ]));

            $db->execute(
                "INSERT INTO `fy_audit_events`
                 (`company_id`, `financial_year_id`, `event_type`, `actor_user_id`, `reason`, `before_state_json`, `after_state_json`, `checksum_sha256`, `ip_address`, `created_at`)
                 VALUES
                 (:cid, :fy_id, :etype, :uid, :reason, :bjson, :ajson, :csum, :ip, :cat)",
                [
                    'cid' => $companyId,
                    'fy_id' => $fyId,
                    'etype' => $eventType,
                    'uid' => $actorUserId,
                    'reason' => $reason,
                    'bjson' => $beforeJson,
                    'ajson' => $afterJson,
                    'csum' => $checksum,
                    'ip' => $ip,
                    'cat' => $now,
                ]
            );

            AuditLog::log("FY: {$eventType}", 'FinancialYear', $fyId, [
                'reason' => $reason,
                'after' => $afterState,
            ]);
        } catch (\Throwable $e) {
            error_log('FinancialYearService::logAuditEvent warning: ' . $e->getMessage());
        }
    }

    /**
     * Fetch immutable audit log events for a company (optionally filtered to a single FY).
     */
    public static function getAuditEvents(int $companyId, ?int $fyId = null, int $limit = 100): array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $sql = "SELECT e.*, fy.fy_name, u.full_name AS actor_name
                FROM `fy_audit_events` e
                LEFT JOIN `financial_years` fy ON e.financial_year_id = fy.id
                LEFT JOIN `users` u ON e.actor_user_id = u.id
                WHERE e.company_id = :cid";
        $params = ['cid' => $companyId];
        if ($fyId && $fyId > 0) {
            $sql .= " AND e.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }
        $sql .= " ORDER BY e.created_at DESC, e.id DESC LIMIT " . max(1, min(500, $limit));
        return $db->fetchAll($sql, $params);
    }
}
