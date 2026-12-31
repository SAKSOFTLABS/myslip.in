<?php
namespace App\Services;

use App\Core\Database;
use InvalidArgumentException;

/**
 * MYSLIP.IN — Configurable Bill Adjustments / Additional Charges Engine
 *
 * Shared across Cloud SaaS, Offline Standalone, and Offline LAN editions.
 * Handles:
 *  - Adjustment Master CRUD & idempotent default seeding per company
 *  - Authoritative two-way Percentage <-> Amount calculation (zero-base safe)
 *  - Multi-GST-rate proportional taxable reduction / addition (reusing GstEngine)
 *  - Balanced double-entry ledger line generation (keeping trade discounts distinct from cash discounts)
 *  - Purchase inventory capitalization delta computation (preserving StockEngine)
 *  - Immutable historical voucher adjustment snapshots for accurate view / edit / print
 */
class BillAdjustmentService
{
    public const NATURE_ADDITION  = 'addition';
    public const NATURE_DEDUCTION = 'deduction';

    public const CALC_PERCENT = 'percent';
    public const CALC_AMOUNT  = 'amount';

    public const BASE_ITEM_SUBTOTAL = 'item_subtotal';
    public const BASE_TAXABLE_SUBTOTAL = 'taxable_subtotal';
    public const BASE_VOUCHER_TOTAL_BEFORE_ADJ = 'voucher_total_before_adjustments';

    public const GST_REDUCE_TAXABLE = 'reduce_taxable_proportional';
    public const GST_TAXABLE_PRO_RATA = 'taxable_pro_rata';
    public const GST_NON_TAXABLE = 'non_taxable';
    public const GST_EXEMPT = 'exempt';
    public const GST_POST_SUPPLY_NO_GST = 'post_supply_no_gst';

    public const APPLICABLE_SALES = 'sales';
    public const APPLICABLE_PURCHASE = 'purchase';
    public const APPLICABLE_BOTH = 'both';

    public const CALC_BASES = [
        self::BASE_ITEM_SUBTOTAL            => 'Item Subtotal (After Item Discount)',
        self::BASE_TAXABLE_SUBTOTAL         => 'Taxable Subtotal',
        self::BASE_VOUCHER_TOTAL_BEFORE_ADJ => 'Voucher Total Before Adjustments',
    ];

    public const GST_TREATMENTS = [
        self::GST_REDUCE_TAXABLE   => 'Eligible Trade Discount (Reduce GST Taxable Proportionally)',
        self::GST_TAXABLE_PRO_RATA => 'Taxable Addition (Allocate GST Pro-Rata Across Item Rates)',
        self::GST_NON_TAXABLE      => 'Non-Taxable / Out of GST Scope',
        self::GST_EXEMPT           => 'Exempt (0% GST)',
        self::GST_POST_SUPPLY_NO_GST => 'Post-Supply / Commercial Deduction (No GST Reduction)',
    ];

    public const APPLICABLE_VOUCHERS = [
        self::APPLICABLE_BOTH     => 'Both Sales & Purchase',
        self::APPLICABLE_SALES    => 'Sales Only',
        self::APPLICABLE_PURCHASE => 'Purchase Only',
    ];

    private static bool $schemaChecked = false;
    private static array $seededCompanies = [];

    /**
     * Idempotently ensure tables, optional summary columns, and RBAC permissions exist.
     * Safe outside transactions; never throws fatal errors on read-only checks.
     */
    public static function ensureSchemaAndPermissions(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }

            GlobalSettingsService::ensureTable();

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `bill_adjustment_masters` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `name` VARCHAR(120) NOT NULL,
                    `code` VARCHAR(40) NULL DEFAULT NULL,
                    `nature` ENUM('addition', 'deduction') NOT NULL DEFAULT 'addition',
                    `default_calc_method` ENUM('percent', 'amount') NOT NULL DEFAULT 'amount',
                    `default_percent` DECIMAL(9,4) NOT NULL DEFAULT 0.0000,
                    `calc_base` ENUM('item_subtotal', 'taxable_subtotal', 'voucher_total_before_adjustments') NOT NULL DEFAULT 'taxable_subtotal',
                    `account_id` INT UNSIGNED NULL DEFAULT NULL,
                    `gst_treatment` ENUM('reduce_taxable_proportional', 'taxable_pro_rata', 'non_taxable', 'exempt', 'post_supply_no_gst') NOT NULL DEFAULT 'non_taxable',
                    `capitalize_to_inventory` TINYINT(1) NOT NULL DEFAULT 0,
                    `applicable_voucher` ENUM('sales', 'purchase', 'both') NOT NULL DEFAULT 'both',
                    `sort_order` INT NOT NULL DEFAULT 0,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `is_system` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_by` INT UNSIGNED NULL DEFAULT NULL,
                    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY `idx_bam_company_active` (`company_id`, `is_active`, `applicable_voucher`),
                    UNIQUE KEY `uk_bam_company_name` (`company_id`, `name`),
                    CONSTRAINT `fk_bam_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `voucher_bill_adjustments` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `financial_year_id` INT UNSIGNED NULL DEFAULT NULL,
                    `voucher_type` ENUM('sale', 'purchase') NOT NULL,
                    `voucher_id` INT UNSIGNED NOT NULL,
                    `adjustment_master_id` INT UNSIGNED NULL DEFAULT NULL,
                    `adjustment_name` VARCHAR(120) NOT NULL,
                    `nature` ENUM('addition', 'deduction') NOT NULL,
                    `calc_base` ENUM('item_subtotal', 'taxable_subtotal', 'voucher_total_before_adjustments') NOT NULL DEFAULT 'taxable_subtotal',
                    `input_mode` ENUM('percent', 'amount') NOT NULL DEFAULT 'amount',
                    `percentage` DECIMAL(9,4) NOT NULL DEFAULT 0.0000,
                    `base_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                    `signed_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                    `gst_treatment` ENUM('reduce_taxable_proportional', 'taxable_pro_rata', 'non_taxable', 'exempt', 'post_supply_no_gst') NOT NULL DEFAULT 'non_taxable',
                    `tax_impact_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                    `account_id` INT UNSIGNED NULL DEFAULT NULL,
                    `capitalize_to_inventory` TINYINT(1) NOT NULL DEFAULT 0,
                    `sort_order` INT NOT NULL DEFAULT 0,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY `idx_vba_comp_voucher` (`company_id`, `voucher_type`, `voucher_id`),
                    KEY `idx_vba_comp_fy` (`company_id`, `financial_year_id`),
                    KEY `idx_vba_master` (`adjustment_master_id`),
                    CONSTRAINT `fk_vba_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            // Seed RBAC permissions cleanly
            if (!empty($db->fetchAll("SHOW TABLES LIKE 'permissions'"))) {
                $permDefs = [
                    ['adjustments.view',               'adjustments', 'Bill Adjustments', 'view',   'View Adjustment Master',           'View configurable bill adjustment particulars',                                        0, 870],
                    ['adjustments.create',             'adjustments', 'Bill Adjustments', 'create', 'Create Adjustment Master',         'Create new bill adjustment particulars',                                               0, 871],
                    ['adjustments.edit',               'adjustments', 'Bill Adjustments', 'edit',   'Edit Adjustment Master',           'Edit bill adjustment particulars, ledger mappings, and GST treatments',                0, 872],
                    ['adjustments.manage',             'adjustments', 'Bill Adjustments', 'manage', 'Manage Adjustment Master',         'Activate, deactivate, or delete bill adjustment particulars',                          0, 873],
                    ['sales.use_bill_adjustments',     'sales',       'Sales Invoices',   'adjust', 'Use Bill Adjustments in Sales',    'Add, edit, and remove bill-level adjustments/charges on Sales invoices',               0, 215],
                    ['purchases.use_bill_adjustments', 'purchases',   'Purchase Bills',   'adjust', 'Use Bill Adjustments in Purchase', 'Add, edit, and remove bill-level adjustments/charges on Purchase bills',               0, 315],
                ];
                $beforeCnt = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM `permissions` WHERE `perm_key` IN ('adjustments.view','adjustments.create','adjustments.edit','adjustments.manage','sales.use_bill_adjustments','purchases.use_bill_adjustments')"
                );
                foreach ($permDefs as $p) {
                    $db->execute(
                        "INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                         VALUES (:pkey, :mod, :mlbl, :act, :dname, :descr, :sens, :ord)",
                        ['pkey' => $p[0], 'mod' => $p[1], 'mlbl' => $p[2], 'act' => $p[3], 'dname' => $p[4], 'descr' => $p[5], 'sens' => $p[6], 'ord' => $p[7]]
                    );
                }
                $db->execute(
                    "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                     SELECT r.id, p.id FROM `roles` r
                     JOIN `permissions` p ON p.perm_key IN (
                         'adjustments.view', 'adjustments.create', 'adjustments.edit', 'adjustments.manage',
                         'sales.use_bill_adjustments', 'purchases.use_bill_adjustments'
                     )
                     WHERE r.slug = 'company_admin' OR r.is_protected = 1"
                );
                $afterCnt = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM `permissions` WHERE `perm_key` IN ('adjustments.view','adjustments.create','adjustments.edit','adjustments.manage','sales.use_bill_adjustments','purchases.use_bill_adjustments')"
                );
                if ($afterCnt > $beforeCnt) {
                    $db->execute("UPDATE `company_users` SET `permission_version` = COALESCE(`permission_version`, 1) + 1");
                    PermissionService::clearCache();
                } elseif (
                    !empty($_SESSION['_rbac_cache']['context']['is_company_admin']) &&
                    empty($_SESSION['_rbac_cache']['context']['permissions']['adjustments.view'])
                ) {
                    PermissionService::clearCache();
                }
            }

            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('BillAdjustmentService::ensureSchemaAndPermissions warning: ' . $e->getMessage());
        }
    }

    /**
     * Seed default adjustment particulars for a company (idempotent; runs only if company has 0 masters).
     */
    public static function ensureDefaultsForCompany(int $companyId): void
    {
        if ($companyId <= 0 || isset(self::$seededCompanies[$companyId])) {
            return;
        }
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        try {
            $cnt = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `bill_adjustment_masters` WHERE `company_id` = :cid",
                ['cid' => $companyId]
            );
            if ($cnt > 0) {
                self::$seededCompanies[$companyId] = true;
                return;
            }

            // Ensure standard ledger accounts exist without creating duplicate parallel accounts
            $freightExpId  = AccountingEngine::getOrCreateAccount($companyId, 'Freight & Forwarding Charges', 'expenses', 17);
            $packingExpId  = AccountingEngine::getOrCreateAccount($companyId, 'Packing & Handling Charges', 'expenses', 17);
            $otherChgIncId = AccountingEngine::getOrCreateAccount($companyId, 'Other Charges & Recovery', 'income', 14);
            $otherDedExpId = AccountingEngine::getOrCreateAccount($companyId, 'Other Bill Deductions', 'expenses', 18);

            $defaults = [
                [
                    'name' => 'Bill Discount',
                    'code' => 'BILL_DISC',
                    'nature' => self::NATURE_DEDUCTION,
                    'default_calc_method' => self::CALC_PERCENT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => null, // Eligible trade discount directly reduces net Sales / Purchase value!
                    'gst_treatment' => self::GST_REDUCE_TAXABLE,
                    'capitalize_to_inventory' => 1,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 10,
                ],
                [
                    'name' => 'Additional Discount',
                    'code' => 'ADD_DISC',
                    'nature' => self::NATURE_DEDUCTION,
                    'default_calc_method' => self::CALC_PERCENT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => null,
                    'gst_treatment' => self::GST_REDUCE_TAXABLE,
                    'capitalize_to_inventory' => 1,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 20,
                ],
                [
                    'name' => 'Freight',
                    'code' => 'FREIGHT',
                    'nature' => self::NATURE_ADDITION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => $freightExpId,
                    'gst_treatment' => self::GST_TAXABLE_PRO_RATA,
                    'capitalize_to_inventory' => 1,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 30,
                ],
                [
                    'name' => 'Packing Charge',
                    'code' => 'PACKING',
                    'nature' => self::NATURE_ADDITION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => $packingExpId,
                    'gst_treatment' => self::GST_TAXABLE_PRO_RATA,
                    'capitalize_to_inventory' => 0,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 40,
                ],
                [
                    'name' => 'Postage',
                    'code' => 'POSTAGE',
                    'nature' => self::NATURE_ADDITION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => $otherChgIncId,
                    'gst_treatment' => self::GST_NON_TAXABLE,
                    'capitalize_to_inventory' => 0,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 50,
                ],
                [
                    'name' => 'Loading Charge',
                    'code' => 'LOADING',
                    'nature' => self::NATURE_ADDITION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => $freightExpId,
                    'gst_treatment' => self::GST_TAXABLE_PRO_RATA,
                    'capitalize_to_inventory' => 1,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 60,
                ],
                [
                    'name' => 'Unloading Charge',
                    'code' => 'UNLOADING',
                    'nature' => self::NATURE_ADDITION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_TAXABLE_SUBTOTAL,
                    'account_id' => $freightExpId,
                    'gst_treatment' => self::GST_NON_TAXABLE,
                    'capitalize_to_inventory' => 0,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 70,
                ],
                [
                    'name' => 'Other Charges',
                    'code' => 'OTHER_CHG',
                    'nature' => self::NATURE_ADDITION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_VOUCHER_TOTAL_BEFORE_ADJ,
                    'account_id' => $otherChgIncId,
                    'gst_treatment' => self::GST_NON_TAXABLE,
                    'capitalize_to_inventory' => 0,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 80,
                ],
                [
                    'name' => 'Other Deductions',
                    'code' => 'OTHER_DED',
                    'nature' => self::NATURE_DEDUCTION,
                    'default_calc_method' => self::CALC_AMOUNT,
                    'default_percent' => 0.0,
                    'calc_base' => self::BASE_VOUCHER_TOTAL_BEFORE_ADJ,
                    'account_id' => $otherDedExpId,
                    'gst_treatment' => self::GST_POST_SUPPLY_NO_GST,
                    'capitalize_to_inventory' => 0,
                    'applicable_voucher' => self::APPLICABLE_BOTH,
                    'sort_order' => 90,
                ],
            ];

            $stmt = $db->getConnection()->prepare(
                "INSERT IGNORE INTO `bill_adjustment_masters`
                 (`company_id`, `name`, `code`, `nature`, `default_calc_method`, `default_percent`, `calc_base`, `account_id`, `gst_treatment`, `capitalize_to_inventory`, `applicable_voucher`, `sort_order`, `is_active`, `is_system`)
                 VALUES
                 (:cid, :name, :code, :nature, :dcm, :dpct, :cbase, :acc_id, :gst, :cap, :av, :ord, 1, 1)"
            );
            foreach ($defaults as $d) {
                $stmt->execute([
                    'cid'    => $companyId,
                    'name'   => $d['name'],
                    'code'   => $d['code'],
                    'nature' => $d['nature'],
                    'dcm'    => $d['default_calc_method'],
                    'dpct'   => $d['default_percent'],
                    'cbase'  => $d['calc_base'],
                    'acc_id' => $d['account_id'],
                    'gst'    => $d['gst_treatment'],
                    'cap'    => $d['capitalize_to_inventory'],
                    'av'     => $d['applicable_voucher'],
                    'ord'    => $d['sort_order'],
                ]);
            }

            self::$seededCompanies[$companyId] = true;
        } catch (\Throwable $e) {
            error_log('BillAdjustmentService::ensureDefaultsForCompany warning: ' . $e->getMessage());
        }
    }

    /**
     * Fetch Adjustment Master records for a company.
     */
    public static function getMasters(int $companyId, ?string $voucherType = null, bool $activeOnly = false): array
    {
        if ($companyId <= 0) {
            return [];
        }
        self::ensureDefaultsForCompany($companyId);
        $db = Database::getInstance();

        $sql = "SELECT m.*, a.account_name, ag.name AS group_name
                FROM `bill_adjustment_masters` m
                LEFT JOIN `accounts` a ON a.id = m.account_id AND a.company_id = m.company_id AND a.is_deleted = 0
                LEFT JOIN `account_groups` ag ON ag.id = a.group_id
                WHERE m.company_id = :cid";
        $params = ['cid' => $companyId];

        if ($activeOnly) {
            $sql .= " AND m.is_active = 1";
        }
        if ($voucherType === 'sale' || $voucherType === 'sales') {
            $sql .= " AND m.applicable_voucher IN ('sales', 'both')";
        } elseif ($voucherType === 'purchase') {
            $sql .= " AND m.applicable_voucher IN ('purchase', 'both')";
        }

        $sql .= " ORDER BY m.sort_order ASC, m.name ASC";
        return $db->fetchAll($sql, $params);
    }

    public static function findMaster(int $companyId, int $masterId): ?array
    {
        if ($companyId <= 0 || $masterId <= 0) {
            return null;
        }
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT * FROM `bill_adjustment_masters` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => $masterId, 'cid' => $companyId]
        );
        return $row ?: null;
    }

    /**
     * Fetch active ledger accounts for mapping dropdown in Adjustment Master.
     */
    public static function getSelectableAccounts(int $companyId): array
    {
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT a.id, a.account_name, ag.name AS group_name, ag.category
             FROM `accounts` a
             LEFT JOIN `account_groups` ag ON ag.id = a.group_id
             WHERE a.company_id = :cid AND a.is_deleted = 0 AND a.status = 'active'
             ORDER BY ag.category ASC, ag.name ASC, a.account_name ASC",
            ['cid' => $companyId]
        );
    }

    /**
     * Create or update an Adjustment Master record with strict server-side validation.
     */
    public static function saveMaster(int $companyId, int $userId, array $input, ?int $masterId = null): int
    {
        self::ensureSchemaAndPermissions();
        if ($companyId <= 0) {
            throw new InvalidArgumentException('Active company is required.');
        }

        $name = trim((string)($input['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Adjustment name is required.');
        }
        if (mb_strlen($name) > 120) {
            $name = mb_substr($name, 0, 120);
        }

        $code = strtoupper(trim((string)($input['code'] ?? '')));
        if ($code !== '') {
            $code = preg_replace('/[^A-Z0-9_\-]/', '', $code) ?? '';
            $code = mb_substr($code, 0, 40);
        }

        $nature = strtolower(trim((string)($input['nature'] ?? self::NATURE_ADDITION)));
        if (!in_array($nature, [self::NATURE_ADDITION, self::NATURE_DEDUCTION], true)) {
            throw new InvalidArgumentException('Nature must be either Addition or Deduction.');
        }

        $defaultMethod = strtolower(trim((string)($input['default_calc_method'] ?? self::CALC_AMOUNT)));
        if (!in_array($defaultMethod, [self::CALC_PERCENT, self::CALC_AMOUNT], true)) {
            $defaultMethod = self::CALC_AMOUNT;
        }

        $defaultPct = round(max(0.0, min(100.0, (float)($input['default_percent'] ?? 0))), 4);
        $calcBase = strtolower(trim((string)($input['calc_base'] ?? self::BASE_TAXABLE_SUBTOTAL)));
        if (!array_key_exists($calcBase, self::CALC_BASES)) {
            $calcBase = self::BASE_TAXABLE_SUBTOTAL;
        }

        $gstTreatment = strtolower(trim((string)($input['gst_treatment'] ?? self::GST_NON_TAXABLE)));
        if (!array_key_exists($gstTreatment, self::GST_TREATMENTS)) {
            $gstTreatment = self::GST_NON_TAXABLE;
        }
        // Prevent mismatched GST treatment classification
        if ($nature === self::NATURE_ADDITION && $gstTreatment === self::GST_REDUCE_TAXABLE) {
            $gstTreatment = self::GST_TAXABLE_PRO_RATA;
        }
        if ($nature === self::NATURE_DEDUCTION && $gstTreatment === self::GST_TAXABLE_PRO_RATA) {
            $gstTreatment = self::GST_REDUCE_TAXABLE;
        }

        $applicable = strtolower(trim((string)($input['applicable_voucher'] ?? self::APPLICABLE_BOTH)));
        if (!array_key_exists($applicable, self::APPLICABLE_VOUCHERS)) {
            $applicable = self::APPLICABLE_BOTH;
        }

        $db = Database::getInstance();
        $accountId = !empty($input['account_id']) ? (int)$input['account_id'] : null;
        if ($accountId !== null && $accountId > 0) {
            $acc = $db->fetchOne(
                "SELECT id FROM `accounts` WHERE `id` = :id AND `company_id` = :cid AND `is_deleted` = 0 LIMIT 1",
                ['id' => $accountId, 'cid' => $companyId]
            );
            if (!$acc) {
                throw new InvalidArgumentException('Selected ledger account does not belong to this company.');
            }
        } else {
            $accountId = null;
        }

        $capInv = !empty($input['capitalize_to_inventory']) ? 1 : 0;
        $sortOrder = (int)($input['sort_order'] ?? 0);
        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : 1;

        // Enforce unique name per company
        $dupParams = ['cid' => $companyId, 'name' => $name];
        $dupSql = "SELECT id FROM `bill_adjustment_masters` WHERE `company_id` = :cid AND `name` = :name";
        if ($masterId !== null && $masterId > 0) {
            $dupSql .= " AND `id` != :id";
            $dupParams['id'] = $masterId;
        }
        if ($db->fetchOne($dupSql, $dupParams)) {
            throw new InvalidArgumentException("An adjustment particular named \"{$name}\" already exists.");
        }

        if ($masterId !== null && $masterId > 0) {
            $existing = self::findMaster($companyId, $masterId);
            if (!$existing) {
                throw new InvalidArgumentException('Adjustment Master record not found.');
            }
            $db->execute(
                "UPDATE `bill_adjustment_masters`
                 SET `name` = :name, `code` = :code, `nature` = :nature, `default_calc_method` = :dcm,
                     `default_percent` = :dpct, `calc_base` = :cbase, `account_id` = :acc_id,
                     `gst_treatment` = :gst, `capitalize_to_inventory` = :cap, `applicable_voucher` = :av,
                     `sort_order` = :ord, `is_active` = :act, `updated_by` = :uid, `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :cid",
                [
                    'name' => $name, 'code' => $code !== '' ? $code : null, 'nature' => $nature,
                    'dcm' => $defaultMethod, 'dpct' => $defaultPct, 'cbase' => $calcBase,
                    'acc_id' => $accountId, 'gst' => $gstTreatment, 'cap' => $capInv,
                    'av' => $applicable, 'ord' => $sortOrder, 'act' => $isActive,
                    'uid' => $userId ?: null, 'id' => $masterId, 'cid' => $companyId,
                ]
            );
            return $masterId;
        }

        $db->execute(
            "INSERT INTO `bill_adjustment_masters`
             (`company_id`, `name`, `code`, `nature`, `default_calc_method`, `default_percent`, `calc_base`, `account_id`, `gst_treatment`, `capitalize_to_inventory`, `applicable_voucher`, `sort_order`, `is_active`, `is_system`, `created_by`, `updated_by`)
             VALUES
             (:cid, :name, :code, :nature, :dcm, :dpct, :cbase, :acc_id, :gst, :cap, :av, :ord, :act, 0, :uid, :uid2)",
            [
                'cid' => $companyId, 'name' => $name, 'code' => $code !== '' ? $code : null, 'nature' => $nature,
                'dcm' => $defaultMethod, 'dpct' => $defaultPct, 'cbase' => $calcBase,
                'acc_id' => $accountId, 'gst' => $gstTreatment, 'cap' => $capInv,
                'av' => $applicable, 'ord' => $sortOrder, 'act' => $isActive,
                'uid' => $userId ?: null, 'uid2' => $userId ?: null,
            ]
        );
        return (int)$db->lastInsertId();
    }

    public static function toggleMaster(int $companyId, int $masterId, int $userId = 0): bool
    {
        $row = self::findMaster($companyId, $masterId);
        if (!$row) {
            throw new InvalidArgumentException('Adjustment Master record not found.');
        }
        $next = !empty($row['is_active']) ? 0 : 1;
        $db = Database::getInstance();
        $db->execute(
            "UPDATE `bill_adjustment_masters` SET `is_active` = :act, `updated_by` = :uid, `updated_at` = NOW()
             WHERE `id` = :id AND `company_id` = :cid",
            ['act' => $next, 'uid' => $userId ?: null, 'id' => $masterId, 'cid' => $companyId]
        );
        return (bool)$next;
    }

    public static function deleteMaster(int $companyId, int $masterId): void
    {
        $row = self::findMaster($companyId, $masterId);
        if (!$row) {
            throw new InvalidArgumentException('Adjustment Master record not found.');
        }
        $db = Database::getInstance();
        $usedCnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `voucher_bill_adjustments` WHERE `company_id` = :cid AND `adjustment_master_id` = :mid",
            ['cid' => $companyId, 'mid' => $masterId]
        );
        if ($usedCnt > 0) {
            throw new InvalidArgumentException("Cannot delete \"{$row['name']}\" because it is used in {$usedCnt} historical voucher(s). Deactivate it instead.");
        }
        $db->execute(
            "DELETE FROM `bill_adjustment_masters` WHERE `id` = :id AND `company_id` = :cid",
            ['id' => $masterId, 'cid' => $companyId]
        );
    }

    /**
     * Authoritative Server-Side Calculation for Voucher Bill Adjustments.
     *
     * Handles:
     *  - Two-way Percentage <-> Amount calculation (zero-base safe, no NaN/Infinity)
     *  - Multi-GST-rate proportional allocation for eligible discounts & taxable additions
     *  - Composition Scheme & Non-GST suppression (never adds/reduces output GST)
     *  - Historical snapshot preservation when editing an existing voucher
     *
     * Returns structured totals & processed adjustment rows ready for DB save, Accounting & Stock posting.
     */
    public static function computeVoucherAdjustments(
        int $companyId,
        string $voucherType, // 'sale' | 'purchase'
        array $processedItems,
        array $rawAdjustments,
        bool $isInterstate,
        bool $gstEnabled,
        bool $isComposition = false,
        array $existingSnapshotsById = []
    ): array {
        $effectiveGst = $gstEnabled && !$isComposition;

        // 1. Compute base totals & GST-rate buckets from processed line items
        $itemSubtotal = 0.0; // net after item discount (pre-tax when exclusive; net amount when inclusive)
        $itemTaxableSubtotal = 0.0;
        $itemCgstTotal = 0.0;
        $itemSgstTotal = 0.0;
        $itemIgstTotal = 0.0;
        $rateBuckets = []; // gst_rate_key => ['rate' => float, 'taxable' => float]

        foreach ($processedItems as $pi) {
            $lineGross = (float)($pi['gross_amount'] ?? ((float)($pi['quantity'] ?? 0) * (float)($pi['rate'] ?? 0)));
            $lineDisc  = (float)($pi['discount_amount'] ?? 0);
            $lineTaxable = (float)($pi['taxable_amount'] ?? 0);
            $lineGstRate = $effectiveGst ? round((float)($pi['gst_rate'] ?? 0), 2) : 0.0;

            $itemSubtotal += max(0.0, round($lineGross - $lineDisc, 2));
            $itemTaxableSubtotal += $lineTaxable;
            $itemCgstTotal += (float)($pi['cgst_amount'] ?? 0);
            $itemSgstTotal += (float)($pi['sgst_amount'] ?? 0);
            $itemIgstTotal += (float)($pi['igst_amount'] ?? 0);

            $rk = sprintf('%.2f', $lineGstRate);
            if (!isset($rateBuckets[$rk])) {
                $rateBuckets[$rk] = ['rate' => $lineGstRate, 'taxable' => 0.0];
            }
            $rateBuckets[$rk]['taxable'] += $lineTaxable;
        }

        $itemSubtotal = round($itemSubtotal, 2);
        $itemTaxableSubtotal = round($itemTaxableSubtotal, 2);
        $itemTaxTotal = round($itemCgstTotal + $itemSgstTotal + $itemIgstTotal, 2);
        $voucherTotalBeforeAdj = round($itemTaxableSubtotal + $itemTaxTotal, 2);

        $bases = [
            self::BASE_ITEM_SUBTOTAL            => $itemSubtotal,
            self::BASE_TAXABLE_SUBTOTAL         => $itemTaxableSubtotal,
            self::BASE_VOUCHER_TOTAL_BEFORE_ADJ => $voucherTotalBeforeAdj,
        ];

        $emptyResult = [
            'adjustments'             => [],
            'item_taxable_subtotal'   => $itemTaxableSubtotal,
            'net_taxable_total'       => $itemTaxableSubtotal,
            'taxable_adj_net'         => 0.00,
            'non_taxable_adj_net'     => 0.00,
            'addition_total'          => 0.00,
            'deduction_total'         => 0.00,
            'net_adjustment_total'    => 0.00,
            'trade_discount_total'    => 0.00,
            'cgst_total'              => round($itemCgstTotal, 2),
            'sgst_total'              => round($itemSgstTotal, 2),
            'igst_total'              => round($itemIgstTotal, 2),
            'total_tax'               => $itemTaxTotal,
            'adj_tax_delta'           => 0.00,
            'pre_round_total'         => $voucherTotalBeforeAdj,
            'grand_total'             => round($voucherTotalBeforeAdj),
            'round_off'               => round(round($voucherTotalBeforeAdj) - $voucherTotalBeforeAdj, 2),
            'inventory_cap_net'       => 0.00,
            'bases'                   => $bases,
        ];

        if (empty($rawAdjustments)) {
            return $emptyResult;
        }

        // Load active & inactive masters for this company (for lookup)
        self::ensureDefaultsForCompany($companyId);
        $db = Database::getInstance();
        $masterRows = $db->fetchAll(
            "SELECT * FROM `bill_adjustment_masters` WHERE `company_id` = :cid",
            ['cid' => $companyId]
        );
        $mastersById = [];
        foreach ($masterRows as $mr) {
            $mastersById[(int)$mr['id']] = $mr;
        }

        // Build clean adjustment rows
        $processedAdj = [];
        $additionTotal = 0.0;
        $deductionTotal = 0.0;
        $taxableAdjNet = 0.0;
        $nonTaxableAdjNet = 0.0;
        $tradeDiscountTotal = 0.0;
        $inventoryCapNet = 0.0;
        $sortIdx = 1;

        foreach ($rawAdjustments as $raw) {
            if (!is_array($raw)) continue;

            $snapId = !empty($raw['existing_id']) ? (int)$raw['existing_id'] : 0;
            $masterId = !empty($raw['adjustment_master_id']) ? (int)$raw['adjustment_master_id'] : 0;
            $snapshot = ($snapId > 0 && isset($existingSnapshotsById[$snapId])) ? $existingSnapshotsById[$snapId] : null;
            $master = $masterId > 0 ? ($mastersById[$masterId] ?? null) : null;

            // Preserve historical snapshot config when editing a saved row so master edits don't corrupt old bills
            if ($snapshot !== null) {
                $name         = (string)$snapshot['adjustment_name'];
                $nature       = (string)$snapshot['nature'];
                $calcBase     = (string)$snapshot['calc_base'];
                $gstTreatment = (string)$snapshot['gst_treatment'];
                $accountId    = !empty($snapshot['account_id']) ? (int)$snapshot['account_id'] : null;
                $capInv       = !empty($snapshot['capitalize_to_inventory']) ? 1 : 0;
                $masterId     = !empty($snapshot['adjustment_master_id']) ? (int)$snapshot['adjustment_master_id'] : ($masterId ?: null);
            } elseif ($master !== null) {
                $name         = (string)$master['name'];
                $nature       = (string)$master['nature'];
                $calcBase     = (string)$master['calc_base'];
                $gstTreatment = (string)$master['gst_treatment'];
                $accountId    = !empty($master['account_id']) ? (int)$master['account_id'] : null;
                $capInv       = !empty($master['capitalize_to_inventory']) ? 1 : 0;
            } else {
                // Unknown or deleted master without snapshot — skip safely
                continue;
            }

            $baseAmount = (float)($bases[$calcBase] ?? $itemTaxableSubtotal);
            $inputMode = strtolower(trim((string)($raw['input_mode'] ?? self::CALC_AMOUNT)));
            if (!in_array($inputMode, [self::CALC_PERCENT, self::CALC_AMOUNT], true)) {
                $inputMode = self::CALC_AMOUNT;
            }

            $rawPct = is_numeric($raw['percentage'] ?? null) ? (float)$raw['percentage'] : 0.0;
            $rawAmt = is_numeric($raw['amount'] ?? null) ? (float)$raw['amount'] : 0.0;
            $rawPct = max(0.0, is_finite($rawPct) ? $rawPct : 0.0);
            $rawAmt = max(0.0, is_finite($rawAmt) ? $rawAmt : 0.0);

            if ($inputMode === self::CALC_PERCENT) {
                $pct = round(min(100.0, $rawPct), 4);
                $amt = $baseAmount > 0 ? round(($baseAmount * $pct) / 100.0, 2) : 0.00;
            } else {
                $amt = round($rawAmt, 2);
                if ($nature === self::NATURE_DEDUCTION && $baseAmount > 0 && $amt > $baseAmount && $gstTreatment === self::GST_REDUCE_TAXABLE) {
                    $amt = $baseAmount;
                }
                $pct = $baseAmount > 0 ? round(($amt / $baseAmount) * 100.0, 4) : 0.0000;
            }

            if ($amt <= 0.0001) {
                continue;
            }

            $signed = ($nature === self::NATURE_DEDUCTION) ? -$amt : $amt;

            if ($nature === self::NATURE_ADDITION) {
                $additionTotal += $amt;
            } else {
                $deductionTotal += $amt;
            }

            $isTaxAffecting = $effectiveGst && (
                ($nature === self::NATURE_DEDUCTION && $gstTreatment === self::GST_REDUCE_TAXABLE) ||
                ($nature === self::NATURE_ADDITION && $gstTreatment === self::GST_TAXABLE_PRO_RATA)
            );

            if ($isTaxAffecting) {
                $taxableAdjNet += $signed;
            } else {
                $nonTaxableAdjNet += $signed;
            }

            if ($nature === self::NATURE_DEDUCTION && $gstTreatment === self::GST_REDUCE_TAXABLE) {
                $tradeDiscountTotal += $amt;
            }

            if ($voucherType === 'purchase' && $capInv === 1) {
                $inventoryCapNet += $signed;
            }

            $processedAdj[] = [
                'adjustment_master_id'    => $masterId ?: null,
                'adjustment_name'         => $name,
                'nature'                  => $nature,
                'calc_base'               => $calcBase,
                'input_mode'              => $inputMode,
                'percentage'              => $pct,
                'base_amount'             => $baseAmount,
                'amount'                  => $amt,
                'signed_amount'           => $signed,
                'gst_treatment'           => $gstTreatment,
                'tax_impact_amount'       => 0.00, // populated below
                'account_id'              => $accountId,
                'capitalize_to_inventory' => $capInv,
                'sort_order'              => $sortIdx++,
            ];
        }

        if (empty($processedAdj)) {
            return $emptyResult;
        }

        // Prevent net taxable base from going negative
        $adjTaxableDelta = round($taxableAdjNet, 2);
        if ($itemTaxableSubtotal + $adjTaxableDelta < 0) {
            $adjTaxableDelta = -$itemTaxableSubtotal;
        }

        // 2. Proportional multi-GST-rate recalculation (NEVER uses one flat rate!)
        $cgstTotal = round($itemCgstTotal, 2);
        $sgstTotal = round($itemSgstTotal, 2);
        $igstTotal = round($itemIgstTotal, 2);
        $totalTax = $itemTaxTotal;
        $adjTaxDeltaTotal = 0.00;

        if ($effectiveGst && abs($adjTaxableDelta) > 0.0001 && $itemTaxableSubtotal > 0) {
            $newCgst = 0.0;
            $newSgst = 0.0;
            $newIgst = 0.0;
            $allocatedDelta = 0.0;
            $bucketKeys = array_keys($rateBuckets);
            $lastIdx = count($bucketKeys) - 1;

            foreach ($bucketKeys as $bIdx => $rk) {
                $b = $rateBuckets[$rk];
                if ($bIdx === $lastIdx) {
                    $shareDelta = round($adjTaxableDelta - $allocatedDelta, 2);
                } else {
                    $ratio = $b['taxable'] / $itemTaxableSubtotal;
                    $shareDelta = round($adjTaxableDelta * $ratio, 2);
                    $allocatedDelta += $shareDelta;
                }
                $newBucketTaxable = max(0.0, round($b['taxable'] + $shareDelta, 2));
                $taxCalc = GstEngine::calculateTax($newBucketTaxable, (float)$b['rate'], $isInterstate, true);
                $newCgst += (float)$taxCalc['cgst_amount'];
                $newSgst += (float)$taxCalc['sgst_amount'];
                $newIgst += (float)$taxCalc['igst_amount'];
            }

            $cgstTotal = round($newCgst, 2);
            $sgstTotal = round($newSgst, 2);
            $igstTotal = round($newIgst, 2);
            $totalTax = round($cgstTotal + $sgstTotal + $igstTotal, 2);
            $adjTaxDeltaTotal = round($totalTax - $itemTaxTotal, 2);

            // Attribute tax_impact_amount proportionally across tax-affecting adjustment rows
            $absTaxableSum = array_sum(array_map(
                static fn($a) => ($effectiveGst && (
                    ($a['nature'] === self::NATURE_DEDUCTION && $a['gst_treatment'] === self::GST_REDUCE_TAXABLE) ||
                    ($a['nature'] === self::NATURE_ADDITION && $a['gst_treatment'] === self::GST_TAXABLE_PRO_RATA)
                )) ? (float)$a['amount'] : 0.0,
                $processedAdj
            ));
            if ($absTaxableSum > 0) {
                $weightedRate = $itemTaxableSubtotal > 0 ? ($itemTaxTotal / $itemTaxableSubtotal) : 0.0;
                foreach ($processedAdj as &$a) {
                    $isTA = ($a['nature'] === self::NATURE_DEDUCTION && $a['gst_treatment'] === self::GST_REDUCE_TAXABLE)
                         || ($a['nature'] === self::NATURE_ADDITION && $a['gst_treatment'] === self::GST_TAXABLE_PRO_RATA);
                    if ($isTA) {
                        $a['tax_impact_amount'] = round($a['signed_amount'] * $weightedRate, 2);
                    }
                }
                unset($a);
            }
        }

        $netTaxableTotal = round($itemTaxableSubtotal + $adjTaxableDelta, 2);
        $preRound = round($netTaxableTotal + $totalTax + $nonTaxableAdjNet, 2);
        if ($preRound < 0) {
            $preRound = 0.00;
        }
        $grandTotal = round($preRound);
        $roundOff = round($grandTotal - $preRound, 2);

        return [
            'adjustments'             => $processedAdj,
            'item_taxable_subtotal'   => $itemTaxableSubtotal,
            'net_taxable_total'       => $netTaxableTotal,
            'taxable_adj_net'         => $adjTaxableDelta,
            'non_taxable_adj_net'     => round($nonTaxableAdjNet, 2),
            'addition_total'          => round($additionTotal, 2),
            'deduction_total'         => round($deductionTotal, 2),
            'net_adjustment_total'    => round($additionTotal - $deductionTotal, 2),
            'trade_discount_total'    => round($tradeDiscountTotal, 2),
            'cgst_total'              => $cgstTotal,
            'sgst_total'              => $sgstTotal,
            'igst_total'              => $igstTotal,
            'total_tax'               => $totalTax,
            'adj_tax_delta'           => $adjTaxDeltaTotal,
            'pre_round_total'         => $preRound,
            'grand_total'             => $grandTotal,
            'round_off'               => $roundOff,
            'inventory_cap_net'       => round($inventoryCapNet, 2),
            'bases'                   => $bases,
        ];
    }

    /**
     * Build balanced accounting ledger lines for Sales / Purchase revenue/expense + bill adjustments.
     *
     * Rules:
     *  - Eligible trade discounts (`reduce_taxable_proportional`) reduce net Sales / Purchase value directly!
     *    (Never posted separately to Discount Allowed / Discount Received.)
     *  - Additions & non-trade deductions post to their configured ledger account (with safe fallback).
     */
    public static function buildRevenueAndAdjustmentLedgerLines(
        int $companyId,
        string $voucherType, // 'sale' | 'purchase'
        string $voucherNumber,
        array $adjResult,
        int $primaryVoucherAccountId // Sales Account or Purchase Account
    ): array {
        $lines = [];
        $itemTaxable = (float)($adjResult['item_taxable_subtotal'] ?? 0);
        $tradeDisc   = (float)($adjResult['trade_discount_total'] ?? 0);
        $netPrimary  = round(max(0.0, $itemTaxable - $tradeDisc), 2);

        if ($voucherType === 'sale') {
            if ($netPrimary > 0) {
                $nar = $tradeDisc > 0
                    ? "Net Sales Value after Bill Trade Discount ({$voucherNumber})"
                    : "Sales Value for {$voucherNumber}";
                $lines[] = ['account_id' => $primaryVoucherAccountId, 'debit' => 0.00, 'credit' => $netPrimary, 'narration' => $nar];
            }

            foreach ($adjResult['adjustments'] ?? [] as $adj) {
                if ($adj['nature'] === self::NATURE_DEDUCTION && $adj['gst_treatment'] === self::GST_REDUCE_TAXABLE) {
                    continue; // Already netted from Sales Account!
                }
                $amt = round((float)$adj['amount'], 2);
                if ($amt <= 0) continue;

                $accId = !empty($adj['account_id']) ? (int)$adj['account_id'] : 0;
                if ($accId <= 0) {
                    $accId = ($adj['nature'] === self::NATURE_ADDITION)
                        ? AccountingEngine::getOrCreateAccount($companyId, 'Other Charges & Recovery', 'income', 14)
                        : AccountingEngine::getOrCreateAccount($companyId, 'Other Bill Deductions', 'expenses', 18);
                }

                if ($adj['nature'] === self::NATURE_ADDITION) {
                    $lines[] = ['account_id' => $accId, 'debit' => 0.00, 'credit' => $amt, 'narration' => "{$adj['adjustment_name']} on {$voucherNumber}"];
                } else {
                    $lines[] = ['account_id' => $accId, 'debit' => $amt, 'credit' => 0.00, 'narration' => "{$adj['adjustment_name']} on {$voucherNumber}"];
                }
            }
        } else {
            // Purchase voucher
            if ($netPrimary > 0) {
                $nar = $tradeDisc > 0
                    ? "Net Purchase Value after Bill Trade Discount ({$voucherNumber})"
                    : "Purchase Value {$voucherNumber}";
                $lines[] = ['account_id' => $primaryVoucherAccountId, 'debit' => $netPrimary, 'credit' => 0.00, 'narration' => $nar];
            }

            foreach ($adjResult['adjustments'] ?? [] as $adj) {
                if ($adj['nature'] === self::NATURE_DEDUCTION && $adj['gst_treatment'] === self::GST_REDUCE_TAXABLE) {
                    continue; // Already netted from Purchase Account!
                }
                $amt = round((float)$adj['amount'], 2);
                if ($amt <= 0) continue;

                $accId = !empty($adj['account_id']) ? (int)$adj['account_id'] : 0;
                if ($accId <= 0) {
                    $accId = ($adj['nature'] === self::NATURE_ADDITION)
                        ? AccountingEngine::getOrCreateAccount($companyId, 'Freight & Forwarding Charges', 'expenses', 17)
                        : AccountingEngine::getOrCreateAccount($companyId, 'Discount Received', 'income', 15);
                }

                if ($adj['nature'] === self::NATURE_ADDITION) {
                    $lines[] = ['account_id' => $accId, 'debit' => $amt, 'credit' => 0.00, 'narration' => "{$adj['adjustment_name']} on {$voucherNumber}"];
                } else {
                    $lines[] = ['account_id' => $accId, 'debit' => 0.00, 'credit' => $amt, 'narration' => "{$adj['adjustment_name']} on {$voucherNumber}"];
                }
            }
        }

        return $lines;
    }

    /**
     * Persist voucher bill adjustment snapshot rows inside an active DB transaction.
     */
    public static function saveVoucherAdjustments(
        Database $db,
        int $companyId,
        int $fyId,
        string $voucherType,
        int $voucherId,
        array $processedAdjustments
    ): void {
        $db->execute(
            "DELETE FROM `voucher_bill_adjustments` WHERE `company_id` = :cid AND `voucher_type` = :vt AND `voucher_id` = :vid",
            ['cid' => $companyId, 'vt' => $voucherType, 'vid' => $voucherId]
        );
        if (empty($processedAdjustments)) {
            return;
        }

        $stmt = $db->getConnection()->prepare(
            "INSERT INTO `voucher_bill_adjustments`
             (`company_id`, `financial_year_id`, `voucher_type`, `voucher_id`, `adjustment_master_id`,
              `adjustment_name`, `nature`, `calc_base`, `input_mode`, `percentage`, `base_amount`,
              `amount`, `signed_amount`, `gst_treatment`, `tax_impact_amount`, `account_id`,
              `capitalize_to_inventory`, `sort_order`)
             VALUES
             (:cid, :fy, :vt, :vid, :mid, :name, :nature, :cbase, :imode, :pct, :base,
              :amt, :samt, :gst, :timpact, :acc_id, :cap, :ord)"
        );

        foreach ($processedAdjustments as $idx => $a) {
            $stmt->execute([
                'cid'     => $companyId,
                'fy'      => $fyId > 0 ? $fyId : null,
                'vt'      => $voucherType,
                'vid'     => $voucherId,
                'mid'     => !empty($a['adjustment_master_id']) ? (int)$a['adjustment_master_id'] : null,
                'name'    => (string)$a['adjustment_name'],
                'nature'  => (string)$a['nature'],
                'cbase'   => (string)$a['calc_base'],
                'imode'   => (string)$a['input_mode'],
                'pct'     => round((float)$a['percentage'], 4),
                'base'    => round((float)$a['base_amount'], 2),
                'amt'     => round((float)$a['amount'], 2),
                'samt'    => round((float)$a['signed_amount'], 2),
                'gst'     => (string)$a['gst_treatment'],
                'timpact' => round((float)$a['tax_impact_amount'], 2),
                'acc_id'  => !empty($a['account_id']) ? (int)$a['account_id'] : null,
                'cap'     => !empty($a['capitalize_to_inventory']) ? 1 : 0,
                'ord'     => (int)($a['sort_order'] ?? ($idx + 1)),
            ]);
        }
    }

    public static function getVoucherAdjustments(int $companyId, string $voucherType, int $voucherId): array
    {
        if ($companyId <= 0 || $voucherId <= 0) {
            return [];
        }
        self::ensureSchemaAndPermissions();
        try {
            $db = Database::getInstance();
            return $db->fetchAll(
                "SELECT * FROM `voucher_bill_adjustments`
                 WHERE `company_id` = :cid AND `voucher_type` = :vt AND `voucher_id` = :vid
                 ORDER BY `sort_order` ASC, `id` ASC",
                ['cid' => $companyId, 'vt' => $voucherType, 'vid' => $voucherId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function deleteVoucherAdjustments(Database $db, int $companyId, string $voucherType, int $voucherId): void
    {
        try {
            $db->execute(
                "DELETE FROM `voucher_bill_adjustments` WHERE `company_id` = :cid AND `voucher_type` = :vt AND `voucher_id` = :vid",
                ['cid' => $companyId, 'vt' => $voucherType, 'vid' => $voucherId]
            );
        } catch (\Throwable $e) {
            // Gracefully ignore if table doesn't exist yet on legacy DB
        }
    }

    /**
     * Allocate purchase inventory capitalization delta proportionally across purchase items.
     */
    public static function computeItemCapitalizedAdjustment(float $itemBaseCost, float $totalItemsBaseCost, float $inventoryCapNet): float
    {
        if (abs($inventoryCapNet) <= 0.0001 || $totalItemsBaseCost <= 0.0001 || $itemBaseCost <= 0.0) {
            return 0.00;
        }
        return round($inventoryCapNet * ($itemBaseCost / $totalItemsBaseCost), 2);
    }
}
