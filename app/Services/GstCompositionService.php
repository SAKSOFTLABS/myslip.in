<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Models\AuditLog;
use InvalidArgumentException;
use RuntimeException;

/**
 * MYSLIP.IN — Configurable GST Composition Scheme Rules, Eligibility, Tax Calculation,
 * Transaction Guard, Scheme Transition & Working Report Engine (Cloud & Offline Shared).
 *
 * Strictly isolates Regular GST from Composition GST and preserves 100% of historical invoices.
 */
class GstCompositionService
{
    public const REGIME_REGULAR = 'regular';
    public const REGIME_COMPOSITION = 'composition';
    public const REGIME_NON_GST = 'non_gst';

    public const CAT_TRADER = 'trader';
    public const CAT_MANUFACTURER = 'manufacturer';
    public const CAT_RESTAURANT = 'restaurant';
    public const CAT_SERVICE_10_2A = 'service_10_2a';

    public const DEFAULT_DECLARATION = 'Composition Taxable Person, not eligible to collect tax on supplies.';

    public const CATEGORY_LABELS = [
        self::CAT_TRADER => 'Trader (Goods) — Section 10(1)',
        self::CAT_MANUFACTURER => 'Manufacturer (Eligible Goods) — Section 10(1)',
        self::CAT_RESTAURANT => 'Restaurant / Food Service — Section 10(1)',
        self::CAT_SERVICE_10_2A => 'Eligible Service Provider — Section 10(2A)',
    ];

    public const SUPPLY_CLASSIFICATIONS = [
        'taxable_goods' => 'Taxable Goods',
        'exempt_goods' => 'Exempt / Nil-Rated Goods',
        'restaurant_service' => 'Restaurant / Food Service (Sec 10(1))',
        'ancillary_service' => 'Ancillary / Mixed Service (Sec 10(1) 10% / ₹5L Cap)',
        'service_10_2a' => 'Services (Sec 10(2A) — 6%)',
    ];

    private static bool $schemaChecked = false;
    private static array $configCache = [];

    /* =========================================================================
     * 1. IDEMPOTENT SCHEMA & STATUTORY RULE SEEDING (NEVER RUN INSIDE TX)
     * ========================================================================= */

    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }

            $sqlFile = dirname(__DIR__, 2) . '/database/migrations/2026_12_21_create_gst_composition_tables.sql';
            if (is_file($sqlFile)) {
                $sql = (string)preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($sqlFile));
                foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                    if ($stmt !== '') {
                        $db->execute($stmt);
                    }
                }
            }

            // Additive columns on `sales` & `purchases` (zero impact on existing Regular GST rows)
            self::ensureColumn($db, 'sales', 'gst_regime', "VARCHAR(20) NOT NULL DEFAULT 'regular' AFTER `sales_type`");
            self::ensureColumn($db, 'sales', 'supply_classification', "VARCHAR(30) NOT NULL DEFAULT 'taxable_goods' AFTER `gst_regime`");
            self::ensureColumn($db, 'sales', 'is_ecommerce_supply', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `supply_classification`");
            self::ensureColumn($db, 'sales', 'ecommerce_tcs_applicable', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_ecommerce_supply`");

            self::ensureColumn($db, 'purchases', 'gst_regime', "VARCHAR(20) NOT NULL DEFAULT 'regular' AFTER `is_interstate`");
            self::ensureColumn($db, 'purchases', 'itc_eligible', "TINYINT(1) NOT NULL DEFAULT 1 AFTER `gst_regime`");
            self::ensureColumn($db, 'purchases', 'is_reverse_charge', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `itc_eligible`");
            self::ensureColumn($db, 'purchases', 'rcm_tax_amount', "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `is_reverse_charge`");

            self::ensureLedgerVoucherTypes($db);
            self::seedDefaultRules($db);
            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('GstCompositionService::ensureSchema warning: ' . $e->getMessage());
        }
    }

    /**
     * Metadata-only instant ENUM extension on ledger_entries.voucher_type for CMP-08 & ITC-03 vouchers.
     */
    private static function ensureLedgerVoucherTypes(Database $db): void
    {
        $colType = (string)$db->fetchValue(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ledger_entries' AND COLUMN_NAME = 'voucher_type'"
        );
        if ($colType !== '' && str_starts_with(strtolower($colType), 'enum(') && (!str_contains($colType, 'composition_tax') || !str_contains($colType, 'itc03_reversal'))) {
            $db->execute(
                "ALTER TABLE `ledger_entries` MODIFY COLUMN `voucher_type` ENUM('opening','sale','purchase','sales_return','purchase_return','receipt','payment','journal','composition_tax','itc03_reversal') NOT NULL"
            );
        }
    }

    private static function ensureColumn(Database $db, string $table, string $column, string $definition): void
    {
        $exists = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c",
            ['t' => $table, 'c' => $column]
        );
        if ($exists === 0) {
            $db->execute("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    /**
     * Seed central effective-date-based statutory Indian GST Composition rules (editable in DB, never hardcoded across views).
     */
    private static function seedDefaultRules(Database $db): void
    {
        $count = (int)$db->fetchValue("SELECT COUNT(*) FROM `gst_composition_rules`");
        if ($count > 0) {
            return;
        }

        // Special Category States with ₹75 Lakh threshold under Section 10(1)
        $specialStates = json_encode([
            '12' => 'Arunachal Pradesh',
            '14' => 'Manipur',
            '17' => 'Meghalaya',
            '15' => 'Mizoram',
            '13' => 'Nagaland',
            '11' => 'Sikkim',
            '16' => 'Tripura',
            '05' => 'Uttarakhand',
        ], JSON_UNESCAPED_UNICODE);

        // Notified ineligible manufactured goods under Sec 10(2)(e) (Notification 14/2019-CT as amended)
        $ineligibleMfgGoods = json_encode([
            'Ice cream and other edible ice (HSN 2105 00 00)',
            'Pan masala (HSN 2106 90 20)',
            'Tobacco and manufactured tobacco substitutes (Chapter 24)',
            'Aerated waters (HSN 2202 1010)',
            'Fly ash bricks / blocks / building bricks / earthen or roofing tiles (Notified)',
        ], JSON_UNESCAPED_UNICODE);

        $rules = [
            [
                'rule_code' => 'COMP_TRADER_10_1',
                'category' => self::CAT_TRADER,
                'applicable_section' => '10(1)',
                'total_rate' => 1.00,
                'cgst_rate' => 0.50,
                'sgst_rate' => 0.50,
                'turnover_base' => 'taxable_supplies',
                'standard_threshold' => 15000000.00,
                'special_state_threshold' => 7500000.00,
                'special_states_json' => $specialStates,
                'mixed_service_pct_limit' => 10.00,
                'mixed_service_flat_limit' => 500000.00,
                'ineligible_goods_json' => null,
                'allow_ecommerce_goods_intrastate' => 1,
                'allow_ecommerce_services_tcs' => 0,
                'effective_from' => '2019-04-01',
                'notes' => 'CGST Rule 7: Traders pay 1% (0.5% CGST + 0.5% SGST) on turnover of taxable supplies of goods and permitted services in the State/UT.',
            ],
            [
                'rule_code' => 'COMP_MANUFACTURER_10_1',
                'category' => self::CAT_MANUFACTURER,
                'applicable_section' => '10(1)',
                'total_rate' => 1.00,
                'cgst_rate' => 0.50,
                'sgst_rate' => 0.50,
                'turnover_base' => 'state_turnover',
                'standard_threshold' => 15000000.00,
                'special_state_threshold' => 7500000.00,
                'special_states_json' => $specialStates,
                'mixed_service_pct_limit' => 10.00,
                'mixed_service_flat_limit' => 500000.00,
                'ineligible_goods_json' => $ineligibleMfgGoods,
                'allow_ecommerce_goods_intrastate' => 1,
                'allow_ecommerce_services_tcs' => 0,
                'effective_from' => '2019-04-01',
                'notes' => 'CGST Rule 7: Eligible Manufacturers pay 1% (0.5% CGST + 0.5% SGST) on total turnover in the State/UT. Notified goods manufacturers are excluded.',
            ],
            [
                'rule_code' => 'COMP_RESTAURANT_10_1',
                'category' => self::CAT_RESTAURANT,
                'applicable_section' => '10(1)',
                'total_rate' => 5.00,
                'cgst_rate' => 2.50,
                'sgst_rate' => 2.50,
                'turnover_base' => 'state_turnover',
                'standard_threshold' => 15000000.00,
                'special_state_threshold' => 7500000.00,
                'special_states_json' => $specialStates,
                'mixed_service_pct_limit' => 10.00,
                'mixed_service_flat_limit' => 500000.00,
                'ineligible_goods_json' => null,
                'allow_ecommerce_goods_intrastate' => 1,
                'allow_ecommerce_services_tcs' => 0,
                'effective_from' => '2019-04-01',
                'notes' => 'Schedule II Para 6(b) eligible restaurant/catering services (not serving alcohol for human consumption): 5% (2.5% CGST + 2.5% SGST) on turnover in State/UT.',
            ],
            [
                'rule_code' => 'COMP_SERVICE_10_2A',
                'category' => self::CAT_SERVICE_10_2A,
                'applicable_section' => '10(2A)',
                'total_rate' => 6.00,
                'cgst_rate' => 3.00,
                'sgst_rate' => 3.00,
                'turnover_base' => 'state_turnover',
                'standard_threshold' => 5000000.00,
                'special_state_threshold' => 5000000.00,
                'special_states_json' => null,
                'mixed_service_pct_limit' => 100.00,
                'mixed_service_flat_limit' => 5000000.00,
                'ineligible_goods_json' => $ineligibleMfgGoods,
                'allow_ecommerce_goods_intrastate' => 1,
                'allow_ecommerce_services_tcs' => 0,
                'effective_from' => '2019-04-01',
                'notes' => 'Section 10(2A): Eligible service providers / mixed suppliers with preceding FY PAN aggregate turnover up to ₹50 Lakh pay 6% (3% CGST + 3% SGST) on turnover in State/UT.',
            ],
        ];

        $stmt = $db->getConnection()->prepare(
            "INSERT IGNORE INTO `gst_composition_rules`
             (`rule_code`, `category`, `applicable_section`, `total_rate`, `cgst_rate`, `sgst_rate`, `turnover_base`,
              `standard_threshold`, `special_state_threshold`, `special_states_json`, `mixed_service_pct_limit`,
              `mixed_service_flat_limit`, `ineligible_goods_json`, `allow_ecommerce_goods_intrastate`,
              `allow_ecommerce_services_tcs`, `effective_from`, `is_active`, `notes`)
             VALUES
             (:rule_code, :category, :applicable_section, :total_rate, :cgst_rate, :sgst_rate, :turnover_base,
              :standard_threshold, :special_state_threshold, :special_states_json, :mixed_service_pct_limit,
              :mixed_service_flat_limit, :ineligible_goods_json, :allow_ecommerce_goods_intrastate,
              :allow_ecommerce_services_tcs, :effective_from, 1, :notes)"
        );
        foreach ($rules as $r) {
            $stmt->execute($r);
        }
    }

    /* =========================================================================
     * 2. CONFIGURABLE RULES LOOKUP & COMPANY CONFIGURATION
     * ========================================================================= */

    public static function getActiveRuleForCategory(string $category, ?string $asOfDate = null): ?array
    {
        self::ensureSchema();
        $db = Database::getInstance();
        $dt = $asOfDate ?: date('Y-m-d');

        $row = $db->fetchOne(
            "SELECT * FROM `gst_composition_rules`
             WHERE `category` = :cat AND `is_active` = 1
               AND `effective_from` <= :dt1
               AND (`effective_to` IS NULL OR `effective_to` >= :dt2)
             ORDER BY `effective_from` DESC LIMIT 1",
            ['cat' => $category, 'dt1' => $dt, 'dt2' => $dt]
        );
        if (!$row) {
            $row = $db->fetchOne(
                "SELECT * FROM `gst_composition_rules` WHERE `category` = :cat AND `is_active` = 1 ORDER BY `effective_from` DESC LIMIT 1",
                ['cat' => $category]
            );
        }
        if ($row) {
            $row['special_states'] = $row['special_states_json'] ? (json_decode((string)$row['special_states_json'], true) ?: []) : [];
            $row['ineligible_goods'] = $row['ineligible_goods_json'] ? (json_decode((string)$row['ineligible_goods_json'], true) ?: []) : [];
        }
        return $row ?: null;
    }

    public static function getAllActiveRules(?string $asOfDate = null): array
    {
        $out = [];
        foreach (array_keys(self::CATEGORY_LABELS) as $cat) {
            $r = self::getActiveRuleForCategory($cat, $asOfDate);
            if ($r) {
                $out[$cat] = $r;
            }
        }
        return $out;
    }

    /**
     * Get full Company GST Composition Configuration (returns Regular defaults if not configured).
     */
    public static function getCompanyConfig(?int $companyId = null, bool $fresh = false): array
    {
        self::ensureSchema();
        $cid = $companyId ?? (int)(Session::getCompanyId() ?? 0);
        if ($cid <= 0) {
            return self::defaultConfig(0);
        }
        if (!$fresh && isset(self::$configCache[$cid])) {
            return self::$configCache[$cid];
        }

        $db = Database::getInstance();
        $comp = $db->fetchOne("SELECT `id`, `company_name`, `gst_enabled`, `gstin`, `pan`, `state`, `state_code` FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $cid]);
        $row = $db->fetchOne("SELECT * FROM `company_gst_composition` WHERE `company_id` = :cid LIMIT 1", ['cid' => $cid]);

        $cfg = self::defaultConfig($cid);
        if ($comp) {
            $cfg['gst_enabled'] = !empty($comp['gst_enabled']);
            $cfg['company_name'] = (string)($comp['company_name'] ?? '');
            $cfg['gstin'] = (string)($comp['gstin'] ?? '');
            $cfg['pan'] = (string)($comp['pan'] ?? '');
            $cfg['state'] = (string)($comp['state'] ?? '');
            $cfg['state_code'] = (string)($comp['state_code'] ?? '');
        }
        if ($row) {
            $cfg = array_merge($cfg, $row);
            $cfg['gst_enabled'] = $comp ? !empty($comp['gst_enabled']) : true;
        }

        $cfg['is_composition'] = !empty($cfg['gst_enabled']) && (($cfg['registration_type'] ?? 'regular') === self::REGIME_COMPOSITION);
        $cfg['is_regular_gst'] = !empty($cfg['gst_enabled']) && (($cfg['registration_type'] ?? 'regular') === self::REGIME_REGULAR);

        $rule = !empty($cfg['composition_category']) ? self::getActiveRuleForCategory((string)$cfg['composition_category']) : null;
        $cfg['active_rule'] = $rule;
        $cfg['effective_rate'] = ($cfg['custom_rate_override'] !== null && (float)$cfg['custom_rate_override'] > 0)
            ? (float)$cfg['custom_rate_override']
            : (float)($rule['total_rate'] ?? 0.0);
        $cfg['cgst_rate'] = round($cfg['effective_rate'] / 2, 2);
        $cfg['sgst_rate'] = round($cfg['effective_rate'] - $cfg['cgst_rate'], 2);
        $cfg['applicable_section'] = $cfg['applicable_section'] ?: ($rule['applicable_section'] ?? '10(1)');
        $cfg['turnover_base'] = $rule['turnover_base'] ?? 'state_turnover';
        $cfg['declaration_text'] = trim((string)($cfg['declaration_text'] ?? '')) ?: self::DEFAULT_DECLARATION;

        self::$configCache[$cid] = $cfg;
        return $cfg;
    }

    private static function defaultConfig(int $companyId): array
    {
        return [
            'company_id' => $companyId,
            'gst_enabled' => false,
            'registration_type' => self::REGIME_REGULAR,
            'composition_category' => null,
            'applicable_section' => null,
            'custom_rate_override' => null,
            'allow_mixed_services' => 0,
            'effective_date' => null,
            'scheme_start_date' => null,
            'scheme_exit_date' => null,
            'financial_year_id' => null,
            'prev_fy_pan_turnover' => 0.00,
            'prev_fy_state_turnover' => 0.00,
            'curr_fy_other_gstin_turnover' => 0.00,
            'pan_turnover_verified' => 0,
            'manufactures_notified_goods' => 0,
            'notified_goods_notes' => null,
            'is_casual_or_nrtp' => 0,
            'is_isd_or_tds_tcs' => 0,
            'supplies_non_taxable_goods' => 0,
            'eligibility_status' => 'eligible',
            'eligibility_summary' => null,
            'declaration_text' => self::DEFAULT_DECLARATION,
            'is_composition' => false,
            'is_regular_gst' => false,
            'active_rule' => null,
            'effective_rate' => 0.0,
            'cgst_rate' => 0.0,
            'sgst_rate' => 0.0,
            'turnover_base' => 'state_turnover',
        ];
    }

    public static function clearCache(?int $companyId = null): void
    {
        if ($companyId === null) {
            self::$configCache = [];
        } else {
            unset(self::$configCache[$companyId]);
        }
    }

    /**
     * Authoritative regime resolution for a specific transaction date (protects historical invoices across transitions!).
     */
    public static function getEffectiveRegimeForDate(int $companyId, ?string $transactionDate = null): string
    {
        $cfg = self::getCompanyConfig($companyId);
        if (empty($cfg['gst_enabled'])) {
            return self::REGIME_NON_GST;
        }
        $dt = $transactionDate ?: date('Y-m-d');

        // Check transition log to honor historical effective dates strictly
        $db = Database::getInstance();
        $trans = $db->fetchOne(
            "SELECT `new_type` FROM `gst_composition_transitions`
             WHERE `company_id` = :cid AND `effective_date` <= :dt
             ORDER BY `effective_date` DESC, `id` DESC LIMIT 1",
            ['cid' => $companyId, 'dt' => $dt]
        );
        if ($trans && !empty($trans['new_type'])) {
            return (string)$trans['new_type'];
        }

        // If a future/past effective_date is set on company_gst_composition
        if ($cfg['is_composition']) {
            if (!empty($cfg['scheme_exit_date']) && $dt >= (string)$cfg['scheme_exit_date']) {
                return self::REGIME_REGULAR;
            }
            if (!empty($cfg['effective_date']) && $dt < (string)$cfg['effective_date']) {
                return self::REGIME_REGULAR;
            }
            return self::REGIME_COMPOSITION;
        }

        return self::REGIME_REGULAR;
    }

    public static function isCompositionCompany(?int $companyId = null, ?string $asOfDate = null): bool
    {
        $cid = $companyId ?? (int)(Session::getCompanyId() ?? 0);
        if ($cid <= 0) return false;
        return self::getEffectiveRegimeForDate($cid, $asOfDate) === self::REGIME_COMPOSITION;
    }

    /* =========================================================================
     * 3. ELIGIBILITY & TURNOVER THRESHOLD EVALUATION ENGINE
     * ========================================================================= */

    /**
     * Evaluate statutory Composition eligibility (thresholds, special states, PAN-level warning,
     * notified manufacturers, statutory exclusions, and Section 10(1) mixed-service 10% / ₹5L limit).
     */
    public static function evaluateEligibility(int $companyId, array $cfgInput, ?int $fyId = null): array
    {
        self::ensureSchema();
        $db = Database::getInstance();

        $cat = (string)($cfgInput['composition_category'] ?? '');
        if (!array_key_exists($cat, self::CATEGORY_LABELS)) {
            return [
                'status' => 'ineligible',
                'threshold' => 0.0,
                'is_special_state' => false,
                'curr_fy_company_turnover' => 0.0,
                'curr_fy_pan_turnover' => 0.0,
                'mixed_service_limit' => 0.0,
                'curr_fy_ancillary_services' => 0.0,
                'errors' => ['Please select a valid GST Composition Category (Trader, Manufacturer, Restaurant, or Section 10(2A) Service Provider).'],
                'warnings' => [],
            ];
        }

        $rule = self::getActiveRuleForCategory($cat, !empty($cfgInput['effective_date']) ? (string)$cfgInput['effective_date'] : null);
        if (!$rule) {
            throw new RuntimeException("No active GST Composition rule configured for category [{$cat}].");
        }

        $comp = $db->fetchOne("SELECT `state`, `state_code`, `pan` FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $companyId]);
        $stateCode = (string)($cfgInput['state_code'] ?? ($comp['state_code'] ?? ''));
        $specialStates = $rule['special_states'] ?? [];
        $isSpecialState = ($stateCode !== '' && array_key_exists($stateCode, $specialStates));
        $threshold = $isSpecialState ? (float)$rule['special_state_threshold'] : (float)$rule['standard_threshold'];

        // Compute current FY turnover for this company from active sales minus sales_returns
        $activeFyId = $fyId ?: (int)($cfgInput['financial_year_id'] ?? (Session::getFinancialYearId() ?? 0));
        $currTurnover = self::computeCompanyFyTurnover($companyId, $activeFyId);
        $otherGstinTurnover = max(0.0, (float)($cfgInput['curr_fy_other_gstin_turnover'] ?? 0));
        $currPanTurnover = round($currTurnover['total_state_turnover'] + $otherGstinTurnover, 2);
        $prevPanTurnover = max(0.0, (float)($cfgInput['prev_fy_pan_turnover'] ?? 0));
        $prevStateTurnover = max(0.0, (float)($cfgInput['prev_fy_state_turnover'] ?? 0));

        // Mixed service statutory limit for Section 10(1): max(₹5,00,000, 10% of preceding FY turnover in State)
        $mixedServiceLimit = 0.0;
        if ($rule['applicable_section'] === '10(1)') {
            $pctCap = round(($prevStateTurnover * (float)$rule['mixed_service_pct_limit']) / 100, 2);
            $mixedServiceLimit = max((float)$rule['mixed_service_flat_limit'], $pctCap);
        }

        $errors = [];
        $warnings = [];

        // 1. Statutory exclusions
        if (!empty($cfgInput['is_casual_or_nrtp'])) {
            $errors[] = 'Casual Taxable Persons and Non-Resident Taxable Persons are statutorily ineligible for Composition Scheme (Sec 10(2)).';
        }
        if (!empty($cfgInput['is_isd_or_tds_tcs'])) {
            $errors[] = 'Input Service Distributors (ISD) and TDS/TCS deductors/collectors cannot opt for Composition Scheme.';
        }
        if (!empty($cfgInput['supplies_non_taxable_goods'])) {
            $errors[] = 'Suppliers of non-taxable goods under GST (e.g. alcoholic liquor for human consumption, petroleum crude, petrol/diesel) are ineligible for Composition Scheme (Sec 10(2)(a)).';
        }
        if (!empty($cfgInput['manufactures_notified_goods'])) {
            $errors[] = 'Manufacturers of notified ineligible goods (Ice Cream, Pan Masala, Tobacco, Aerated Waters, notified Bricks/Tiles) are ineligible under Sec 10(2)(e).';
        }

        // 2. Threshold checks (Preceding FY PAN aggregate & Current FY PAN aggregate)
        if ($prevPanTurnover > $threshold) {
            $errors[] = sprintf(
                'Preceding FY PAN-level Aggregate Turnover (₹%s) exceeds the statutory limit of ₹%s for %s%s.',
                number_format($prevPanTurnover, 2),
                number_format($threshold, 2),
                $rule['applicable_section'],
                $isSpecialState ? ' (Special Category State)' : ''
            );
        }
        if ($currPanTurnover > $threshold) {
            $errors[] = sprintf(
                'Current FY PAN-level Aggregate Turnover (₹%s) has breached the statutory limit of ₹%s — mandatory exit to Regular GST is required.',
                number_format($currPanTurnover, 2),
                number_format($threshold, 2)
            );
        } elseif ($threshold > 0 && $currPanTurnover >= ($threshold * 0.85)) {
            $warnings[] = sprintf(
                'Current FY PAN Aggregate Turnover (₹%s) has crossed 85%% of your ₹%s statutory limit. Plan for Regular GST transition if limit is exceeded.',
                number_format($currPanTurnover, 2),
                number_format($threshold, 2)
            );
        }

        // 3. Mixed service limit check for Sec 10(1)
        if ($rule['applicable_section'] === '10(1)' && $currTurnover['ancillary_services'] > $mixedServiceLimit) {
            $errors[] = sprintf(
                'Ancillary non-restaurant services (₹%s) exceed the Section 10(1) statutory cap of ₹%s (higher of 10%% of preceding FY State turnover or ₹5,00,000).',
                number_format($currTurnover['ancillary_services'], 2),
                number_format($mixedServiceLimit, 2)
            );
        }

        // 4. PAN-level multi-GSTIN verification warning (never falsely claim full PAN verification!)
        if (empty($cfgInput['pan_turnover_verified'])) {
            $warnings[] = 'PAN-level aggregate turnover across ALL GSTINs under the same PAN has not been manually confirmed by an authorised user. MYSLIP can only compute this company record\'s turnover automatically.';
        }

        if ($cat === self::CAT_SERVICE_10_2A) {
            $warnings[] = 'Section 10(2A) applies only to eligible service/mixed suppliers with preceding FY PAN turnover ≤ ₹50 Lakh who do not supply services through TCS e-commerce operators or inter-State.';
        }

        $status = !empty($errors) ? 'ineligible' : (!empty($warnings) ? 'warning' : 'eligible');
        if (!empty($cfgInput['scheme_exit_date']) && (string)$cfgInput['scheme_exit_date'] <= date('Y-m-d')) {
            $status = 'exited';
        }

        return [
            'status' => $status,
            'section' => $rule['applicable_section'],
            'total_rate' => (float)$rule['total_rate'],
            'cgst_rate' => (float)$rule['cgst_rate'],
            'sgst_rate' => (float)$rule['sgst_rate'],
            'turnover_base' => (string)$rule['turnover_base'],
            'threshold' => $threshold,
            'is_special_state' => $isSpecialState,
            'prev_fy_pan_turnover' => $prevPanTurnover,
            'curr_fy_company_turnover' => $currTurnover['total_state_turnover'],
            'curr_fy_taxable_turnover' => $currTurnover['taxable_supplies'],
            'curr_fy_pan_turnover' => $currPanTurnover,
            'mixed_service_limit' => $mixedServiceLimit,
            'curr_fy_ancillary_services' => $currTurnover['ancillary_services'],
            'errors' => $errors,
            'warnings' => $warnings,
            'rule' => $rule,
        ];
    }

    /**
     * Save Company GST Composition Configuration (strictly company-scoped + AuditLog).
     */
    public static function saveCompanyConfig(int $companyId, int $userId, array $input): array
    {
        self::ensureSchema();
        $db = Database::getInstance();

        $regType = strtolower(trim((string)($input['registration_type'] ?? self::REGIME_REGULAR)));
        if (!in_array($regType, [self::REGIME_REGULAR, self::REGIME_COMPOSITION], true)) {
            $regType = self::REGIME_REGULAR;
        }

        $cat = trim((string)($input['composition_category'] ?? ''));
        if ($regType === self::REGIME_COMPOSITION && !array_key_exists($cat, self::CATEGORY_LABELS)) {
            throw new InvalidArgumentException('Please select a valid Composition Scheme Category.');
        }

        $rule = ($regType === self::REGIME_COMPOSITION) ? self::getActiveRuleForCategory($cat) : null;
        $effDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['effective_date'] ?? '')) : null) ?: null;
        $startDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['scheme_start_date'] ?? '')) : null) ?: $effDate;
        $exitDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['scheme_exit_date'] ?? '')) : null) ?: null;

        $customRate = isset($input['custom_rate_override']) && trim((string)$input['custom_rate_override']) !== ''
            ? round(max(0.0, min(28.0, (float)$input['custom_rate_override'])), 2)
            : null;
        $fyId = !empty($input['financial_year_id']) ? (int)$input['financial_year_id'] : (Session::getFinancialYearId() ?: null);
        $prevPan = round(max(0.0, (float)($input['prev_fy_pan_turnover'] ?? 0)), 2);
        $prevState = round(max(0.0, (float)($input['prev_fy_state_turnover'] ?? $prevPan)), 2);
        $otherGstin = round(max(0.0, (float)($input['curr_fy_other_gstin_turnover'] ?? 0)), 2);
        $panVerified = !empty($input['pan_turnover_verified']) ? 1 : 0;
        $allowMixed = !empty($input['allow_mixed_services']) ? 1 : 0;
        $mfgNotified = !empty($input['manufactures_notified_goods']) ? 1 : 0;
        $notifiedNotes = trim((string)($input['notified_goods_notes'] ?? '')) ?: null;
        $casualNrtp = !empty($input['is_casual_or_nrtp']) ? 1 : 0;
        $isdTds = !empty($input['is_isd_or_tds_tcs']) ? 1 : 0;
        $nonTaxable = !empty($input['supplies_non_taxable_goods']) ? 1 : 0;
        $decl = trim((string)($input['declaration_text'] ?? '')) ?: self::DEFAULT_DECLARATION;

        $evalStatus = 'eligible';
        $evalSummary = null;
        if ($regType === self::REGIME_COMPOSITION) {
            $eval = self::evaluateEligibility($companyId, [
                'composition_category' => $cat,
                'effective_date' => $effDate,
                'scheme_exit_date' => $exitDate,
                'financial_year_id' => $fyId,
                'prev_fy_pan_turnover' => $prevPan,
                'prev_fy_state_turnover' => $prevState,
                'curr_fy_other_gstin_turnover' => $otherGstin,
                'pan_turnover_verified' => $panVerified,
                'manufactures_notified_goods' => $mfgNotified,
                'is_casual_or_nrtp' => $casualNrtp,
                'is_isd_or_tds_tcs' => $isdTds,
                'supplies_non_taxable_goods' => $nonTaxable,
            ], $fyId);
            $evalStatus = $eval['status'];
            $evalSummary = json_encode(['errors' => $eval['errors'], 'warnings' => $eval['warnings']], JSON_UNESCAPED_UNICODE);
        }

        $db->execute(
            "INSERT INTO `company_gst_composition`
             (`company_id`, `registration_type`, `composition_category`, `applicable_section`, `custom_rate_override`,
              `allow_mixed_services`, `effective_date`, `scheme_start_date`, `scheme_exit_date`, `financial_year_id`,
              `prev_fy_pan_turnover`, `prev_fy_state_turnover`, `curr_fy_other_gstin_turnover`,
              `pan_turnover_verified`, `pan_turnover_verified_by`, `pan_turnover_verified_at`,
              `manufactures_notified_goods`, `notified_goods_notes`, `is_casual_or_nrtp`, `is_isd_or_tds_tcs`,
              `supplies_non_taxable_goods`, `eligibility_status`, `eligibility_summary`, `declaration_text`, `updated_by`, `created_at`, `updated_at`)
             VALUES
             (:cid, :rtype, :cat, :sec, :crate, :mixed, :eff, :sstart, :sexit, :fyid,
              :ppan, :pstate, :other, :pver, :pverby, :pverat,
              :mfgnot, :notnotes, :casual, :isd, :nontax, :estatus, :esum, :decl, :uby, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
              `registration_type` = VALUES(`registration_type`),
              `composition_category` = VALUES(`composition_category`),
              `applicable_section` = VALUES(`applicable_section`),
              `custom_rate_override` = VALUES(`custom_rate_override`),
              `allow_mixed_services` = VALUES(`allow_mixed_services`),
              `effective_date` = VALUES(`effective_date`),
              `scheme_start_date` = VALUES(`scheme_start_date`),
              `scheme_exit_date` = VALUES(`scheme_exit_date`),
              `financial_year_id` = VALUES(`financial_year_id`),
              `prev_fy_pan_turnover` = VALUES(`prev_fy_pan_turnover`),
              `prev_fy_state_turnover` = VALUES(`prev_fy_state_turnover`),
              `curr_fy_other_gstin_turnover` = VALUES(`curr_fy_other_gstin_turnover`),
              `pan_turnover_verified` = VALUES(`pan_turnover_verified`),
              `pan_turnover_verified_by` = VALUES(`pan_turnover_verified_by`),
              `pan_turnover_verified_at` = VALUES(`pan_turnover_verified_at`),
              `manufactures_notified_goods` = VALUES(`manufactures_notified_goods`),
              `notified_goods_notes` = VALUES(`notified_goods_notes`),
              `is_casual_or_nrtp` = VALUES(`is_casual_or_nrtp`),
              `is_isd_or_tds_tcs` = VALUES(`is_isd_or_tds_tcs`),
              `supplies_non_taxable_goods` = VALUES(`supplies_non_taxable_goods`),
              `eligibility_status` = VALUES(`eligibility_status`),
              `eligibility_summary` = VALUES(`eligibility_summary`),
              `declaration_text` = VALUES(`declaration_text`),
              `updated_by` = VALUES(`updated_by`),
              `updated_at` = NOW()",
            [
                'cid' => $companyId,
                'rtype' => $regType,
                'cat' => $regType === self::REGIME_COMPOSITION ? $cat : null,
                'sec' => $rule ? (string)$rule['applicable_section'] : null,
                'crate' => $customRate,
                'mixed' => $allowMixed,
                'eff' => $effDate,
                'sstart' => $startDate,
                'sexit' => $exitDate,
                'fyid' => $fyId,
                'ppan' => $prevPan,
                'pstate' => $prevState,
                'other' => $otherGstin,
                'pver' => $panVerified,
                'pverby' => $panVerified ? ($userId ?: null) : null,
                'pverat' => $panVerified ? date('Y-m-d H:i:s') : null,
                'mfgnot' => $mfgNotified,
                'notnotes' => $notifiedNotes,
                'casual' => $casualNrtp,
                'isd' => $isdTds,
                'nontax' => $nonTaxable,
                'estatus' => $evalStatus,
                'esum' => $evalSummary,
                'decl' => $decl,
                'uby' => $userId ?: null,
            ]
        );

        self::clearCache($companyId);
        if (Session::getCompanyId() === $companyId) {
            Session::set('gst_registration_type', $regType);
        }

        AuditLog::log('GST Registration / Composition Settings Updated', 'Settings', $companyId, [
            'registration_type' => $regType,
            'composition_category' => $cat ?: null,
            'eligibility_status' => $evalStatus,
        ]);

        return self::getCompanyConfig($companyId, true);
    }

    /* =========================================================================
     * 4. CATEGORY-AWARE SALES VALIDATION (INTERSTATE, E-COMMERCE, MIXED SUPPLY)
     * ========================================================================= */

    /**
     * Validate an outward Sale under Composition GST before saving.
     * Throws InvalidArgumentException with clear statutory explanation if prohibited.
     */
    public static function validateCompositionSale(int $companyId, array $saleContext): array
    {
        $invoiceDate = (string)($saleContext['invoice_date'] ?? date('Y-m-d'));
        $regime = self::getEffectiveRegimeForDate($companyId, $invoiceDate);
        if ($regime !== self::REGIME_COMPOSITION) {
            return ['is_composition' => false, 'regime' => $regime, 'warnings' => []];
        }

        $cfg = self::getCompanyConfig($companyId);
        $rule = $cfg['active_rule'] ?? self::getActiveRuleForCategory((string)($cfg['composition_category'] ?? self::CAT_TRADER), $invoiceDate);
        $cat = (string)($cfg['composition_category'] ?? self::CAT_TRADER);

        $isInterstate = !empty($saleContext['is_interstate']);
        $supplyClass = strtolower(trim((string)($saleContext['supply_classification'] ?? self::defaultSupplyClassForCategory($cat))));
        if (!array_key_exists($supplyClass, self::SUPPLY_CLASSIFICATIONS)) {
            $supplyClass = self::defaultSupplyClassForCategory($cat);
        }
        $isEcom = !empty($saleContext['is_ecommerce_supply']);
        $ecomTcs = !empty($saleContext['ecommerce_tcs_applicable']);
        $saleValue = max(0.0, (float)($saleContext['taxable_amount'] ?? 0));
        $fyId = (int)($saleContext['financial_year_id'] ?? (Session::getFinancialYearId() ?? 0));

        // 1. Statutory exclusions block
        if (!empty($cfg['is_casual_or_nrtp']) || !empty($cfg['is_isd_or_tds_tcs']) || !empty($cfg['manufactures_notified_goods']) || !empty($cfg['supplies_non_taxable_goods'])) {
            throw new InvalidArgumentException(
                'Composition Bill of Supply blocked: Company GST configuration flags a statutory Composition exclusion (notified goods / NRTP / Casual / ISD / non-taxable goods). Please switch to Regular GST under Settings → Company Set Up.'
            );
        }

        // 2. Interstate outward supply restriction (Section 10(2)(c) & 10(2A)(c))
        if ($isInterstate) {
            $custState = (string)($saleContext['place_of_supply'] ?? 'another State');
            $compState = (string)($cfg['state'] ?? 'your State');
            throw new InvalidArgumentException(
                "Inter-State outward supplies are prohibited under GST Composition Scheme (Section {$cfg['applicable_section']}). Your business is registered in {$compState}, while Place of Supply is {$custState}. Note: Inter-State inward Purchases remain permitted."
            );
        }

        // 3. E-commerce operator restrictions (distinct statutory rules for Goods vs Services!)
        $isServiceSupply = in_array($supplyClass, ['restaurant_service', 'ancillary_service', 'service_10_2a'], true);
        if ($isEcom) {
            if ($isServiceSupply && $ecomTcs) {
                throw new InvalidArgumentException(
                    'Supply of services through an E-Commerce Operator required to collect TCS (Section 52) is prohibited under GST Composition Scheme (Section 10(2)(d) / 10(2A)(d)).'
                );
            }
            if (!$isServiceSupply && empty($rule['allow_ecommerce_goods_intrastate'])) {
                throw new InvalidArgumentException('E-commerce supply of goods is disabled by active Composition rule configuration.');
            }
        }

        // 4. Category-specific service classification rules
        if ($supplyClass === 'service_10_2a' && $cat !== self::CAT_SERVICE_10_2A) {
            throw new InvalidArgumentException('Section 10(2A) service supplies require the company to be configured under "Eligible Service Provider — Section 10(2A)".');
        }

        $warnings = [];
        // 5. Mixed ancillary service cap for Section 10(1) Traders / Manufacturers / Restaurants
        if ($supplyClass === 'ancillary_service' && ($cfg['applicable_section'] ?? '10(1)') === '10(1)') {
            if (empty($cfg['allow_mixed_services'])) {
                throw new InvalidArgumentException('Ancillary / mixed service supplies are not enabled for this Section 10(1) Composition company. Enable "Allow Permitted Mixed Services" in Company Set Up.');
            }
            $eval = self::evaluateEligibility($companyId, $cfg, $fyId);
            $projected = round($eval['curr_fy_ancillary_services'] + $saleValue, 2);
            if ($projected > $eval['mixed_service_limit']) {
                throw new InvalidArgumentException(sprintf(
                    'Ancillary service supply (₹%s) would push FY ancillary services to ₹%s, breaching the Section 10(1) limit of ₹%s (10%% of preceding FY State turnover or ₹5,00,000, whichever is higher).',
                    number_format($saleValue, 2),
                    number_format($projected, 2),
                    number_format($eval['mixed_service_limit'], 2)
                ));
            }
        }

        // 6. Threshold breach advisory check
        $eval = self::evaluateEligibility($companyId, $cfg, $fyId);
        if (($eval['curr_fy_pan_turnover'] + $saleValue) > $eval['threshold'] && $eval['threshold'] > 0) {
            $warnings[] = sprintf(
                'Warning: This Bill of Supply pushes FY aggregate turnover (₹%s) over the statutory ₹%s Composition limit. Initiate Scheme Transition to Regular GST immediately.',
                number_format($eval['curr_fy_pan_turnover'] + $saleValue, 2),
                number_format($eval['threshold'], 2)
            );
        }

        return [
            'is_composition' => true,
            'regime' => self::REGIME_COMPOSITION,
            'supply_classification' => $supplyClass,
            'declaration' => $cfg['declaration_text'] ?: self::DEFAULT_DECLARATION,
            'warnings' => $warnings,
        ];
    }

    public static function defaultSupplyClassForCategory(string $category): string
    {
        return match ($category) {
            self::CAT_RESTAURANT => 'restaurant_service',
            self::CAT_SERVICE_10_2A => 'service_10_2a',
            default => 'taxable_goods',
        };
    }

    /* =========================================================================
     * 5. STATUTORY TURNOVER & COMPOSITION TAX LIABILITY CALCULATION ENGINE
     * ========================================================================= */

    public static function getQuarterDateRange(int $companyId, int $fyId, string $quarter): array
    {
        $db = Database::getInstance();
        $fy = $fyId > 0
            ? $db->fetchOne("SELECT * FROM `financial_years` WHERE `id` = :id AND `company_id` = :cid LIMIT 1", ['id' => $fyId, 'cid' => $companyId])
            : $db->fetchOne("SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `is_current` DESC, `id` DESC LIMIT 1", ['cid' => $companyId]);

        $fyStart = $fy ? (string)$fy['start_date'] : (date('n') >= 4 ? date('Y') . '-04-01' : (date('Y') - 1) . '-04-01');
        $fyEnd = $fy ? (string)$fy['end_date'] : (date('n') >= 4 ? (date('Y') + 1) . '-03-31' : date('Y') . '-03-31');
        $sy = (int)substr($fyStart, 0, 4);
        $ey = (int)substr($fyEnd, 0, 4);

        return match (strtoupper(trim($quarter))) {
            'Q1' => ['from' => "{$sy}-04-01", 'to' => "{$sy}-06-30", 'label' => "Q1 (Apr–Jun {$sy})"],
            'Q2' => ['from' => "{$sy}-07-01", 'to' => "{$sy}-09-30", 'label' => "Q2 (Jul–Sep {$sy})"],
            'Q3' => ['from' => "{$sy}-10-01", 'to' => "{$sy}-12-31", 'label' => "Q3 (Oct–Dec {$sy})"],
            'Q4' => ['from' => "{$ey}-01-01", 'to' => "{$ey}-03-31", 'label' => "Q4 (Jan–Mar {$ey})"],
            default => ['from' => $fyStart, 'to' => $fyEnd, 'label' => "Full FY ({$sy}-{$ey})"],
        };
    }

    /**
     * Compute company turnover breakdown for a Financial Year (Sales minus Sales Returns).
     */
    public static function computeCompanyFyTurnover(int $companyId, int $fyId): array
    {
        $range = self::getQuarterDateRange($companyId, $fyId, 'ANNUAL');
        return self::computePeriodTurnoverBreakdown($companyId, $range['from'], $range['to'], null);
    }

    /**
     * Compute exact category-wise turnover & Composition tax liability for any date window.
     * Deducts active Sales Returns (credit notes), excludes cancelled vouchers, and applies
     * the exact statutory turnover base (Traders = taxable supplies only; others = total State turnover).
     */
    public static function calculateCompositionLiability(int $companyId, string $fromDate, string $toDate, ?string $categoryOverride = null): array
    {
        self::ensureSchema();
        $cfg = self::getCompanyConfig($companyId);
        $cat = $categoryOverride ?: (string)($cfg['composition_category'] ?: self::CAT_TRADER);
        $rule = self::getActiveRuleForCategory($cat, $toDate) ?: self::getActiveRuleForCategory(self::CAT_TRADER);

        $totalRate = ($cfg['custom_rate_override'] !== null && (float)$cfg['custom_rate_override'] > 0 && $categoryOverride === null)
            ? (float)$cfg['custom_rate_override']
            : (float)($rule['total_rate'] ?? 1.00);
        $cgstRate = round($totalRate / 2, 2);
        $sgstRate = round($totalRate - $cgstRate, 2);
        $turnoverBase = (string)($rule['turnover_base'] ?? 'state_turnover');

        $bk = self::computePeriodTurnoverBreakdown($companyId, $fromDate, $toDate, self::REGIME_COMPOSITION);

        // Apply legally prescribed turnover base!
        // Traders (Sec 10(1) + Rule 7): ONLY taxable supplies of goods & permitted services (excludes exempt/nil-rated!)
        // Manufacturers / Restaurants / Sec 10(2A) Service Providers: Total turnover in State/UT (taxable + exempt)
        $liableTurnover = ($turnoverBase === 'taxable_supplies')
            ? $bk['taxable_supplies']
            : $bk['total_state_turnover'];
        $liableTurnover = max(0.0, round($liableTurnover, 2));

        $cgstLiability = round(($liableTurnover * $cgstRate) / 100, 2);
        $sgstLiability = round(($liableTurnover * $sgstRate) / 100, 2);
        $totalCompTax = round($cgstLiability + $sgstLiability, 2);

        // Reverse Charge inward supplies liability during the same period (paid 100% in cash, no ITC)
        $db = Database::getInstance();
        $rcmRow = $db->fetchOne(
            "SELECT COALESCE(SUM(`taxable_amount`), 0) AS rcm_taxable,
                    COALESCE(SUM(`cgst_amount`), 0) AS rcm_cgst,
                    COALESCE(SUM(`sgst_amount`), 0) AS rcm_sgst,
                    COALESCE(SUM(`igst_amount`), 0) AS rcm_igst,
                    COALESCE(SUM(CASE WHEN `rcm_tax_amount` > 0 THEN `rcm_tax_amount` ELSE `total_tax_amount` END), 0) AS rcm_total_tax
             FROM `purchases`
             WHERE `company_id` = :cid AND `status` = 'active'
               AND `is_reverse_charge` = 1
               AND `purchase_date` BETWEEN :sd AND :ed",
            ['cid' => $companyId, 'sd' => $fromDate, 'ed' => $toDate]
        ) ?: [];

        $rcmTax = round((float)($rcmRow['rcm_total_tax'] ?? 0), 2);
        $totalPayable = round($totalCompTax + $rcmTax, 2);

        return [
            'period_from' => $fromDate,
            'period_to' => $toDate,
            'category' => $cat,
            'category_label' => self::CATEGORY_LABELS[$cat] ?? $cat,
            'section' => (string)($rule['applicable_section'] ?? '10(1)'),
            'turnover_base' => $turnoverBase,
            'total_rate' => $totalRate,
            'cgst_rate' => $cgstRate,
            'sgst_rate' => $sgstRate,
            'gross_sales' => $bk['gross_sales'],
            'sales_returns' => $bk['sales_returns'],
            'taxable_goods' => $bk['taxable_goods'],
            'exempt_goods' => $bk['exempt_goods'],
            'restaurant_service' => $bk['restaurant_service'],
            'ancillary_services' => $bk['ancillary_services'],
            'service_10_2a' => $bk['service_10_2a'],
            'taxable_supplies' => $bk['taxable_supplies'],
            'total_state_turnover' => $bk['total_state_turnover'],
            'liable_turnover' => $liableTurnover,
            'cgst_liability' => $cgstLiability,
            'sgst_liability' => $sgstLiability,
            'composition_tax_total' => $totalCompTax,
            'rcm_taxable' => round((float)($rcmRow['rcm_taxable'] ?? 0), 2),
            'rcm_cgst' => round((float)($rcmRow['rcm_cgst'] ?? 0), 2),
            'rcm_sgst' => round((float)($rcmRow['rcm_sgst'] ?? 0), 2),
            'rcm_igst' => round((float)($rcmRow['rcm_igst'] ?? 0), 2),
            'rcm_tax_total' => $rcmTax,
            'total_tax_payable' => $totalPayable,
            'invoice_count' => $bk['invoice_count'],
        ];
    }

    public static function computePeriodTurnoverBreakdown(int $companyId, string $fromDate, string $toDate, ?string $regimeFilter = null): array
    {
        self::ensureSchema();
        $db = Database::getInstance();

        $sql = "SELECT `supply_classification`, COUNT(*) AS inv_cnt, COALESCE(SUM(`taxable_amount`), 0) AS net_val
                FROM `sales`
                WHERE `company_id` = :cid AND `status` = 'active' AND `invoice_date` BETWEEN :sd AND :ed";
        $params = ['cid' => $companyId, 'sd' => $fromDate, 'ed' => $toDate];
        if ($regimeFilter !== null) {
            $sql .= " AND (`gst_regime` = :reg OR `sales_type` = 'bill_of_supply')";
            $params['reg'] = $regimeFilter;
        }
        $sql .= " GROUP BY `supply_classification`";
        $saleRows = $db->fetchAll($sql, $params);

        $buckets = [
            'taxable_goods' => 0.0,
            'exempt_goods' => 0.0,
            'restaurant_service' => 0.0,
            'ancillary_service' => 0.0,
            'service_10_2a' => 0.0,
        ];
        $invCount = 0;
        $grossSales = 0.0;
        foreach ($saleRows as $sr) {
            $cls = (string)($sr['supply_classification'] ?: 'taxable_goods');
            $val = round((float)$sr['net_val'], 2);
            $invCount += (int)$sr['inv_cnt'];
            $grossSales += $val;
            if (array_key_exists($cls, $buckets)) {
                $buckets[$cls] += $val;
            } else {
                $buckets['taxable_goods'] += $val;
            }
        }

        // Deduct active Sales Returns / Credit Notes for the period (strictly scoped to composition invoices if filtered)
        $retSql = "SELECT COALESCE(s.supply_classification, 'taxable_goods') AS supply_classification,
                          COALESCE(SUM(sr.taxable_amount), 0) AS ret_val
                   FROM `sales_returns` sr
                   LEFT JOIN `sales` s ON s.id = sr.original_sale_id
                   WHERE sr.company_id = :cid AND sr.status = 'active' AND sr.return_date BETWEEN :sd AND :ed";
        $retParams = ['cid' => $companyId, 'sd' => $fromDate, 'ed' => $toDate];
        if ($regimeFilter !== null) {
            $retSql .= " AND (s.gst_regime = :reg OR s.sales_type = 'bill_of_supply' OR sr.original_sale_id IS NULL)";
            $retParams['reg'] = $regimeFilter;
        }
        $retSql .= " GROUP BY COALESCE(s.supply_classification, 'taxable_goods')";
        $retRows = $db->fetchAll($retSql, $retParams);

        $totalReturns = 0.0;
        foreach ($retRows as $rr) {
            $cls = (string)($rr['supply_classification'] ?: 'taxable_goods');
            $rv = round((float)$rr['ret_val'], 2);
            $totalReturns += $rv;
            if (array_key_exists($cls, $buckets)) {
                $buckets[$cls] = max(0.0, round($buckets[$cls] - $rv, 2));
            }
        }

        $taxableSupplies = round(
            $buckets['taxable_goods'] + $buckets['restaurant_service'] + $buckets['ancillary_service'] + $buckets['service_10_2a'],
            2
        );
        $totalStateTurnover = round($taxableSupplies + $buckets['exempt_goods'], 2);

        return [
            'invoice_count' => $invCount,
            'gross_sales' => round($grossSales, 2),
            'sales_returns' => round($totalReturns, 2),
            'taxable_goods' => round($buckets['taxable_goods'], 2),
            'exempt_goods' => round($buckets['exempt_goods'], 2),
            'restaurant_service' => round($buckets['restaurant_service'], 2),
            'ancillary_services' => round($buckets['ancillary_service'], 2),
            'service_10_2a' => round($buckets['service_10_2a'], 2),
            'taxable_supplies' => $taxableSupplies,
            'total_state_turnover' => $totalStateTurnover,
        ];
    }

    /* =========================================================================
     * 6. ACCOUNTING INTEGRATION — COMPOSITION TAX PAYMENT & SCHEME TRANSITION
     * ========================================================================= */

    /**
     * Record a CMP-08 / Annual Composition Tax (+ RCM) payment and post balanced double-entry accounting.
     */
    public static function recordCompositionPayment(int $companyId, int $fyId, int $userId, array $input): int
    {
        self::ensureSchema();
        $db = Database::getInstance();

        $quarter = strtoupper(trim((string)($input['quarter'] ?? 'Q1')));
        if (!in_array($quarter, ['Q1', 'Q2', 'Q3', 'Q4', 'ANNUAL'], true)) {
            $quarter = 'Q1';
        }
        $range = self::getQuarterDateRange($companyId, $fyId, $quarter);
        $payDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['payment_date'] ?? '')) : null) ?: date('Y-m-d');
        $mode = strtolower(trim((string)($input['payment_mode'] ?? 'bank')));
        $challanNo = trim((string)($input['challan_no'] ?? ''));
        $arnNo = trim((string)($input['arn_no'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));

        $cgstPaid = round(max(0.0, (float)($input['cgst_paid'] ?? 0)), 2);
        $sgstPaid = round(max(0.0, (float)($input['sgst_paid'] ?? 0)), 2);
        $rcmIgst = round(max(0.0, (float)($input['rcm_igst_paid'] ?? 0)), 2);
        $rcmCgst = round(max(0.0, (float)($input['rcm_cgst_paid'] ?? 0)), 2);
        $rcmSgst = round(max(0.0, (float)($input['rcm_sgst_paid'] ?? 0)), 2);
        $lateFee = round(max(0.0, (float)($input['interest_late_fee'] ?? 0)), 2);

        $compTaxTotal = round($cgstPaid + $sgstPaid, 2);
        $rcmTotal = round($rcmIgst + $rcmCgst + $rcmSgst, 2);
        $grandPaid = round($compTaxTotal + $rcmTotal + $lateFee, 2);
        if ($grandPaid <= 0) {
            throw new InvalidArgumentException('Total payment amount must be greater than zero.');
        }

        return $db->transaction(function (Database $db) use (
            $companyId, $fyId, $userId, $quarter, $range, $payDate, $mode, $challanNo, $arnNo, $notes,
            $cgstPaid, $sgstPaid, $rcmIgst, $rcmCgst, $rcmSgst, $lateFee, $compTaxTotal, $rcmTotal, $grandPaid
        ): int {
            $db->execute(
                "INSERT INTO `gst_composition_payments`
                 (`company_id`, `financial_year_id`, `quarter`, `period_from`, `period_to`, `payment_date`,
                  `challan_no`, `arn_no`, `payment_mode`, `cgst_paid`, `sgst_paid`,
                  `rcm_igst_paid`, `rcm_cgst_paid`, `rcm_sgst_paid`, `interest_late_fee`, `total_paid`,
                  `status`, `notes`, `created_by`, `created_at`)
                 VALUES
                 (:cid, :fy, :q, :pf, :pt, :pdt, :ch, :arn, :pm, :cg, :sg, :ri, :rc, :rs, :lf, :tot, 'active', :n, :uid, NOW())",
                [
                    'cid' => $companyId, 'fy' => $fyId, 'q' => $quarter, 'pf' => $range['from'], 'pt' => $range['to'],
                    'pdt' => $payDate, 'ch' => $challanNo ?: null, 'arn' => $arnNo ?: null, 'pm' => $mode,
                    'cg' => $cgstPaid, 'sg' => $sgstPaid, 'ri' => $rcmIgst, 'rc' => $rcmCgst, 'rs' => $rcmSgst,
                    'lf' => $lateFee, 'tot' => $grandPaid, 'n' => $notes ?: null, 'uid' => $userId ?: null,
                ]
            );
            $payId = (int)$db->lastInsertId();

            // Balanced Double-Entry Accounting (Debit Composition Tax Expense + RCM Liability + Interest / Credit Bank or Cash)
            $voucherNo = 'CMP08-' . $quarter . '-' . $payId;
            $lines = [];
            if ($compTaxTotal > 0) {
                $compExpAcc = AccountingEngine::getOrCreateAccount($companyId, 'GST Composition Tax Expense', 'expenses', 18);
                $lines[] = ['account_id' => $compExpAcc, 'debit' => $compTaxTotal, 'credit' => 0.00, 'narration' => "CMP-08 Composition Tax ({$quarter}) — CGST ₹{$cgstPaid}, SGST ₹{$sgstPaid}"];
            }
            if ($rcmTotal > 0) {
                $rcmLiabAcc = AccountingEngine::getOrCreateAccount($companyId, 'Reverse Charge GST Liability', 'liabilities', 8);
                $lines[] = ['account_id' => $rcmLiabAcc, 'debit' => $rcmTotal, 'credit' => 0.00, 'narration' => "CMP-08 Reverse Charge GST Paid ({$quarter})"];
            }
            if ($lateFee > 0) {
                $feeAcc = AccountingEngine::getOrCreateAccount($companyId, 'GST Interest & Late Fee', 'expenses', 18);
                $lines[] = ['account_id' => $feeAcc, 'debit' => $lateFee, 'credit' => 0.00, 'narration' => "CMP-08 Interest / Late Fee ({$quarter})"];
            }

            $payAccId = ($mode === 'cash')
                ? AccountingEngine::getPrimaryCashAccountId($companyId)
                : AccountingEngine::getPrimaryBankAccountId($companyId);
            $lines[] = ['account_id' => $payAccId, 'debit' => 0.00, 'credit' => $grandPaid, 'narration' => "CMP-08 Challan Payment {$challanNo} ({$quarter})"];

            AccountingEngine::postVoucher($companyId, $fyId, 'composition_tax', $payId, $voucherNo, $payDate, $lines);
            AuditLog::log('CMP-08 Composition Tax Payment Recorded', 'GST', $payId, ['quarter' => $quarter, 'total_paid' => $grandPaid, 'challan_no' => $challanNo]);

            return $payId;
        });
    }

    public static function cancelCompositionPayment(int $companyId, int $paymentId, int $userId): void
    {
        self::ensureSchema();
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($companyId, $paymentId, $userId) {
            $row = $db->fetchOne("SELECT * FROM `gst_composition_payments` WHERE `id` = :id AND `company_id` = :cid LIMIT 1", ['id' => $paymentId, 'cid' => $companyId]);
            if (!$row || $row['status'] !== 'active') {
                throw new InvalidArgumentException('Active Composition tax payment record not found.');
            }
            $db->execute("UPDATE `gst_composition_payments` SET `status` = 'cancelled' WHERE `id` = :id AND `company_id` = :cid", ['id' => $paymentId, 'cid' => $companyId]);
            AccountingEngine::cancelVoucher($companyId, 'composition_tax', $paymentId);
            AuditLog::log('CMP-08 Payment Reversed', 'GST', $paymentId, ['reversed_by' => $userId]);
        });
    }

    /**
     * Controlled Scheme Transition: Regular GST <-> Composition GST (with CMP-02 / CMP-03 / ITC-03 support).
     * NEVER rewrites or modifies historical invoices or past accounting entries!
     */
    public static function recordSchemeTransition(int $companyId, int $fyId, int $userId, array $input): array
    {
        self::ensureSchema();
        $db = Database::getInstance();

        $currentCfg = self::getCompanyConfig($companyId, true);
        $prevType = empty($currentCfg['gst_enabled']) ? self::REGIME_NON_GST : (string)$currentCfg['registration_type'];
        $prevCat = $currentCfg['composition_category'] ?? null;

        $newType = strtolower(trim((string)($input['new_type'] ?? '')));
        if (!in_array($newType, [self::REGIME_REGULAR, self::REGIME_COMPOSITION], true)) {
            throw new InvalidArgumentException('Target GST Registration Type must be Regular GST or Composition GST.');
        }
        $newCat = ($newType === self::REGIME_COMPOSITION) ? trim((string)($input['new_category'] ?? '')) : null;
        if ($newType === self::REGIME_COMPOSITION && !array_key_exists((string)$newCat, self::CATEGORY_LABELS)) {
            throw new InvalidArgumentException('Please choose a valid Composition Category for the new scheme.');
        }

        $effDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['effective_date'] ?? '')) : null) ?: '';
        if ($effDate === '') {
            throw new InvalidArgumentException('Effective Date is required for a GST Scheme Transition.');
        }

        $complianceForm = trim((string)($input['compliance_form'] ?? ($newType === self::REGIME_COMPOSITION ? 'CMP-02 / ITC-03' : 'CMP-04 / ITC-01')));
        $portalRef = trim((string)($input['portal_reference'] ?? ''));
        $stockVal = round(max(0.0, (float)($input['opening_stock_value'] ?? 0)), 2);
        $itcReversal = round(max(0.0, (float)($input['itc_reversal_amount'] ?? 0)), 2);
        $postItcVoucher = !empty($input['post_itc_reversal_voucher']) && $itcReversal > 0 && $prevType === self::REGIME_REGULAR && $newType === self::REGIME_COMPOSITION;
        $remarks = trim((string)($input['remarks'] ?? ''));

        $transId = $db->transaction(function (Database $db) use (
            $companyId, $fyId, $userId, $prevType, $newType, $prevCat, $newCat, $effDate,
            $complianceForm, $portalRef, $stockVal, $itcReversal, $postItcVoucher, $remarks, $currentCfg
        ): int {
            $db->execute(
                "INSERT INTO `gst_composition_transitions`
                 (`company_id`, `financial_year_id`, `previous_type`, `new_type`, `previous_category`, `new_category`,
                  `effective_date`, `compliance_form`, `portal_reference`, `opening_stock_value`, `itc_reversal_amount`,
                  `itc_reversal_posted`, `remarks`, `created_by`, `created_at`)
                 VALUES
                 (:cid, :fy, :pt, :nt, :pc, :nc, :eff, :cf, :pref, :sval, :itc, :posted, :rem, :uid, NOW())",
                [
                    'cid' => $companyId, 'fy' => $fyId ?: null, 'pt' => $prevType, 'nt' => $newType,
                    'pc' => $prevCat, 'nc' => $newCat, 'eff' => $effDate, 'cf' => $complianceForm,
                    'pref' => $portalRef ?: null, 'sval' => $stockVal, 'itc' => $itcReversal,
                    'posted' => $postItcVoucher ? 1 : 0, 'rem' => $remarks ?: null, 'uid' => $userId ?: null,
                ]
            );
            $tid = (int)$db->lastInsertId();

            // Optional ITC-03 reversal accounting voucher (Debit ITC Reversal Expense / Credit Electronic Credit Ledger ITC)
            if ($postItcVoucher && $fyId > 0) {
                $revExpAcc = AccountingEngine::getOrCreateAccount($companyId, 'GST ITC-03 Reversal Expense', 'expenses', 18);
                $itcPoolAcc = AccountingEngine::getOrCreateAccount($companyId, 'Input CGST', 'liabilities', 8);
                AccountingEngine::postVoucher($companyId, $fyId, 'itc03_reversal', $tid, "ITC03-{$tid}", $effDate, [
                    ['account_id' => $revExpAcc, 'debit' => $itcReversal, 'credit' => 0.00, 'narration' => "ITC-03 Stock ITC Reversal on transition to Composition ({$portalRef})"],
                    ['account_id' => $itcPoolAcc, 'debit' => 0.00, 'credit' => $itcReversal, 'narration' => "ITC-03 Credit Ledger Reversal ({$portalRef})"],
                ]);
            }

            // Ensure company has gst_enabled = 1
            $db->execute("UPDATE `companies` SET `gst_enabled` = 1 WHERE `id` = :cid", ['cid' => $companyId]);

            // Update company_gst_composition configuration (preserve historical dates!)
            $nextCfg = [
                'registration_type' => $newType,
                'composition_category' => $newCat,
                'effective_date' => $effDate,
                'scheme_start_date' => $newType === self::REGIME_COMPOSITION ? $effDate : ($currentCfg['scheme_start_date'] ?? null),
                'scheme_exit_date' => $newType === self::REGIME_REGULAR ? $effDate : null,
                'financial_year_id' => $fyId ?: null,
                'prev_fy_pan_turnover' => $currentCfg['prev_fy_pan_turnover'] ?? 0,
                'prev_fy_state_turnover' => $currentCfg['prev_fy_state_turnover'] ?? 0,
                'curr_fy_other_gstin_turnover' => $currentCfg['curr_fy_other_gstin_turnover'] ?? 0,
                'pan_turnover_verified' => $currentCfg['pan_turnover_verified'] ?? 0,
                'allow_mixed_services' => $currentCfg['allow_mixed_services'] ?? 0,
                'declaration_text' => $currentCfg['declaration_text'] ?? self::DEFAULT_DECLARATION,
            ];
            self::saveCompanyConfig($companyId, $userId, $nextCfg);

            AuditLog::log('GST Scheme Transition Recorded', 'GST', $tid, [
                'from' => $prevType, 'to' => $newType, 'effective_date' => $effDate, 'itc_reversal' => $itcReversal,
            ]);
            return $tid;
        });

        self::clearCache($companyId);
        if (Session::getCompanyId() === $companyId) {
            Session::set('gst_enabled', true);
            Session::set('gst_registration_type', $newType);
        }

        return ['id' => $transId, 'effective_date' => $effDate, 'new_type' => $newType];
    }

    /* =========================================================================
     * 7. ALL 10 COMPOSITION WORKING REPORTS (CMP-08, GSTR-4, TURNOVER, ITC, RCM)
     * ========================================================================= */

    public static function getReportData(int $companyId, int $fyId, string $reportType, array $filters = []): array
    {
        self::ensureSchema();
        $db = Database::getInstance();
        $cfg = self::getCompanyConfig($companyId, true);

        $quarter = strtoupper(trim((string)($filters['quarter'] ?? 'Q1')));
        $qRange = self::getQuarterDateRange($companyId, $fyId, $quarter);
        $fyRange = self::getQuarterDateRange($companyId, $fyId, 'ANNUAL');

        $startDate = !empty($filters['start_date']) ? (string)$filters['start_date'] : $fyRange['from'];
        $endDate = !empty($filters['end_date']) ? (string)$filters['end_date'] : $fyRange['to'];

        switch ($reportType) {
            case 'turnover_summary':
                return [
                    'summary' => self::calculateCompositionLiability($companyId, $startDate, $endDate),
                    'invoices' => $db->fetchAll(
                        "SELECT `id`, `invoice_number`, `invoice_date`, `customer_name`, `place_of_supply`, `supply_classification`,
                                `is_ecommerce_supply`, `taxable_amount`, `grand_total`, `sales_type`, `gst_regime`
                         FROM `sales`
                         WHERE `company_id` = :cid AND `status` = 'active'
                           AND (`gst_regime` = 'composition' OR `sales_type` = 'bill_of_supply')
                           AND `invoice_date` BETWEEN :sd AND :ed
                         ORDER BY `invoice_date` DESC, `id` DESC",
                        ['cid' => $companyId, 'sd' => $startDate, 'ed' => $endDate]
                    ),
                ];

            case 'category_turnover':
                $rows = $db->fetchAll(
                    "SELECT `supply_classification`,
                            COUNT(*) AS invoice_count,
                            COALESCE(SUM(`gross_amount`), 0) AS gross_amount,
                            COALESCE(SUM(`item_discount_amount` + `bill_discount_amount`), 0) AS discount_amount,
                            COALESCE(SUM(`taxable_amount`), 0) AS net_turnover,
                            COALESCE(SUM(`grand_total`), 0) AS grand_total
                     FROM `sales`
                     WHERE `company_id` = :cid AND `status` = 'active'
                       AND (`gst_regime` = 'composition' OR `sales_type` = 'bill_of_supply')
                       AND `invoice_date` BETWEEN :sd AND :ed
                     GROUP BY `supply_classification`
                     ORDER BY net_turnover DESC",
                    ['cid' => $companyId, 'sd' => $startDate, 'ed' => $endDate]
                );
                return ['rows' => $rows, 'summary' => self::calculateCompositionLiability($companyId, $startDate, $endDate)];

            case 'quarterly_liability':
                $quarters = [];
                foreach (['Q1', 'Q2', 'Q3', 'Q4'] as $q) {
                    $qr = self::getQuarterDateRange($companyId, $fyId, $q);
                    $calc = self::calculateCompositionLiability($companyId, $qr['from'], $qr['to']);
                    $paid = (float)$db->fetchValue(
                        "SELECT COALESCE(SUM(`total_paid`), 0) FROM `gst_composition_payments`
                         WHERE `company_id` = :cid AND `financial_year_id` = :fy AND `quarter` = :q AND `status` = 'active'",
                        ['cid' => $companyId, 'fy' => $fyId, 'q' => $q]
                    );
                    $calc['quarter'] = $q;
                    $calc['quarter_label'] = $qr['label'];
                    $calc['amount_paid'] = round($paid, 2);
                    $calc['balance_payable'] = round(max(0.0, $calc['total_tax_payable'] - $paid), 2);
                    $quarters[] = $calc;
                }
                return ['quarters' => $quarters];

            case 'cmp08':
                $calc = self::calculateCompositionLiability($companyId, $qRange['from'], $qRange['to']);
                $payments = $db->fetchAll(
                    "SELECT * FROM `gst_composition_payments`
                     WHERE `company_id` = :cid AND `financial_year_id` = :fy AND `quarter` = :q AND `status` = 'active'
                     ORDER BY `payment_date` DESC",
                    ['cid' => $companyId, 'fy' => $fyId, 'q' => $quarter]
                );
                return ['quarter' => $quarter, 'quarter_label' => $qRange['label'], 'calc' => $calc, 'payments' => $payments];

            case 'gstr4':
                $annual = self::calculateCompositionLiability($companyId, $fyRange['from'], $fyRange['to']);
                $quarters = [];
                foreach (['Q1', 'Q2', 'Q3', 'Q4'] as $q) {
                    $qr = self::getQuarterDateRange($companyId, $fyId, $q);
                    $c = self::calculateCompositionLiability($companyId, $qr['from'], $qr['to']);
                    $c['quarter'] = $q;
                    $c['quarter_label'] = $qr['label'];
                    $quarters[] = $c;
                }
                // Table 4A/4B Inward Supplies summary (Registered vs Unregistered & RCM)
                $inwardSummary = $db->fetchAll(
                    "SELECT CASE WHEN `vendor_gstin` IS NOT NULL AND `vendor_gstin` != '' THEN 'Registered Supplier (B2B)' ELSE 'Unregistered Supplier' END AS supplier_type,
                            `is_reverse_charge`,
                            COUNT(*) AS bill_count,
                            COALESCE(SUM(`taxable_amount`), 0) AS taxable_value,
                            COALESCE(SUM(`cgst_amount`), 0) AS cgst_amount,
                            COALESCE(SUM(`sgst_amount`), 0) AS sgst_amount,
                            COALESCE(SUM(`igst_amount`), 0) AS igst_amount,
                            COALESCE(SUM(`grand_total`), 0) AS grand_total
                     FROM `purchases`
                     WHERE `company_id` = :cid AND `status` = 'active' AND `purchase_date` BETWEEN :sd AND :ed
                     GROUP BY supplier_type, `is_reverse_charge`",
                    ['cid' => $companyId, 'sd' => $fyRange['from'], 'ed' => $fyRange['to']]
                );
                $totalPaidFy = (float)$db->fetchValue(
                    "SELECT COALESCE(SUM(`total_paid`), 0) FROM `gst_composition_payments` WHERE `company_id` = :cid AND `financial_year_id` = :fy AND `status` = 'active'",
                    ['cid' => $companyId, 'fy' => $fyId]
                );
                return ['annual' => $annual, 'quarters' => $quarters, 'inward_summary' => $inwardSummary, 'total_paid_fy' => round($totalPaidFy, 2)];

            case 'purchase_no_itc':
                $rows = $db->fetchAll(
                    "SELECT `id`, `purchase_number`, `supplier_invoice_number`, `purchase_date`, `vendor_name`, `vendor_gstin`,
                            `vendor_state`, `is_interstate`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`,
                            `total_tax_amount`, `grand_total`, `is_reverse_charge`, `itc_eligible`, `gst_regime`
                     FROM `purchases`
                     WHERE `company_id` = :cid AND `status` = 'active'
                       AND (`itc_eligible` = 0 OR `gst_regime` = 'composition')
                       AND `purchase_date` BETWEEN :sd AND :ed
                     ORDER BY `purchase_date` DESC, `id` DESC",
                    ['cid' => $companyId, 'sd' => $startDate, 'ed' => $endDate]
                );
                return ['rows' => $rows];

            case 'reverse_charge':
                $rows = $db->fetchAll(
                    "SELECT `id`, `purchase_number`, `supplier_invoice_number`, `purchase_date`, `vendor_name`, `vendor_gstin`,
                            `vendor_state`, `is_interstate`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`,
                            `total_tax_amount`, `rcm_tax_amount`, `grand_total`
                     FROM `purchases`
                     WHERE `company_id` = :cid AND `status` = 'active' AND `is_reverse_charge` = 1
                       AND `purchase_date` BETWEEN :sd AND :ed
                     ORDER BY `purchase_date` DESC, `id` DESC",
                    ['cid' => $companyId, 'sd' => $startDate, 'ed' => $endDate]
                );
                return ['rows' => $rows];

            case 'payment_history':
                $rows = $db->fetchAll(
                    "SELECT p.*, u.full_name AS created_by_name
                     FROM `gst_composition_payments` p
                     LEFT JOIN `users` u ON u.id = p.created_by
                     WHERE p.company_id = :cid AND p.financial_year_id = :fy
                     ORDER BY p.payment_date DESC, p.id DESC",
                    ['cid' => $companyId, 'fy' => $fyId]
                );
                return ['rows' => $rows];

            case 'eligibility_turnover':
                $eval = self::evaluateEligibility($companyId, $cfg, $fyId);
                return ['config' => $cfg, 'eval' => $eval];

            case 'transitions':
                $rows = $db->fetchAll(
                    "SELECT t.*, u.full_name AS created_by_name
                     FROM `gst_composition_transitions` t
                     LEFT JOIN `users` u ON u.id = t.created_by
                     WHERE t.company_id = :cid
                     ORDER BY t.effective_date DESC, t.id DESC",
                    ['cid' => $companyId]
                );
                return ['rows' => $rows, 'config' => $cfg];

            default:
                return ['summary' => self::calculateCompositionLiability($companyId, $startDate, $endDate)];
        }
    }
}
