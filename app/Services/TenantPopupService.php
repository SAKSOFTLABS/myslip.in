<?php
namespace App\Services;

use App\Core\Database;

/**
 * Tenant Announcement & Feature Popup Engine
 *
 * Manages Super Admin popup creation, audience targeting (All / Selected / GST / Non-GST),
 * schedule windows (From - To), display frequency (One Time / Every Refresh),
 * page targeting (All Pages / Selected Pages), delay seconds, and interaction analytics.
 */
class TenantPopupService
{
    private Database $db;
    private static bool $tablesEnsured = false;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureTables();
    }

    /**
     * Auto-create popup tables if migration hasn't been executed manually yet.
     */
    public function ensureTables(): void
    {
        if (self::$tablesEnsured) {
            return;
        }
        self::$tablesEnsured = true;

        $this->db->execute("
            CREATE TABLE IF NOT EXISTS `tenant_popups` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(150) NOT NULL,
                `show_brand_logo` TINYINT(1) NOT NULL DEFAULT 1,
                `badge_text` VARCHAR(100) NULL DEFAULT 'New Feature Available',
                `badge_icon` VARCHAR(60) NULL DEFAULT 'bi-megaphone',
                `title_prefix` VARCHAR(160) NOT NULL DEFAULT 'Try the New',
                `title_highlight` VARCHAR(160) NULL DEFAULT '',
                `description` TEXT NULL,
                `image_type` ENUM('preset', 'upload', 'url', 'none') NOT NULL DEFAULT 'preset',
                `image_preset` VARCHAR(50) NOT NULL DEFAULT 'laptop_receipt',
                `image_path` VARCHAR(255) NULL,
                `primary_btn_text` VARCHAR(80) NULL DEFAULT 'Explore Now',
                `primary_btn_url` VARCHAR(255) NULL DEFAULT '',
                `primary_btn_new_tab` TINYINT(1) NOT NULL DEFAULT 0,
                `secondary_btn_text` VARCHAR(80) NULL DEFAULT 'Maybe Later',
                `target_type` ENUM('all', 'selected', 'gst', 'non_gst') NOT NULL DEFAULT 'all',
                `start_date` DATE NULL,
                `end_date` DATE NULL,
                `display_frequency` ENUM('one_time', 'every_refresh') NOT NULL DEFAULT 'one_time',
                `page_scope` ENUM('all_pages', 'selected_pages') NOT NULL DEFAULT 'all_pages',
                `selected_pages` TEXT NULL,
                `delay_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 2,
                `priority` SMALLINT NOT NULL DEFAULT 10,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_tp_active_dates` (`is_active`, `start_date`, `end_date`),
                INDEX `idx_tp_target_type` (`target_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->db->execute("
            CREATE TABLE IF NOT EXISTS `tenant_popup_targets` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `popup_id` INT UNSIGNED NOT NULL,
                `company_id` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_popup_company` (`popup_id`, `company_id`),
                INDEX `idx_tpt_company` (`company_id`),
                CONSTRAINT `fk_tpt_popup` FOREIGN KEY (`popup_id`) REFERENCES `tenant_popups` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_tpt_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->db->execute("
            CREATE TABLE IF NOT EXISTS `tenant_popup_interactions` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `popup_id` INT UNSIGNED NOT NULL,
                `company_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `dismissed` TINYINT(1) NOT NULL DEFAULT 0,
                `clicked` TINYINT(1) NOT NULL DEFAULT 0,
                `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_tpi_popup_comp_user` (`popup_id`, `company_id`, `user_id`),
                INDEX `idx_tpi_popup` (`popup_id`),
                CONSTRAINT `fk_tpi_popup` FOREIGN KEY (`popup_id`) REFERENCES `tenant_popups` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public static function getAvailablePageOptions(): array
    {
        return [
            '/dashboard' => 'Dashboard',
            '/sales' => 'Sales Invoices List',
            '/sales/create' => 'Create Sale / POS',
            '/purchases' => 'Purchase Bills List',
            '/purchases/create' => 'Create Purchase Bill',
            '/returns/sales*' => 'Sales Returns',
            '/returns/purchases*' => 'Purchase Returns',
            '/vouchers/receipts*' => 'Receipts',
            '/vouchers/payments*' => 'Payments',
            '/vouchers/journals*' => 'Journal Entries',
            '/items*' => 'Items & Inventory',
            '/customers*' => 'Customers',
            '/vendors*' => 'Vendors',
            '/accounts*' => 'Chart of Accounts',
            '/reports' => 'Reports Overview',
            '/reports/accounts*' => 'Accounts Reports (Cash/Bank/P&L/BS)',
            '/reports/sales*' => 'Sales Reports',
            '/reports/purchases*' => 'Purchase Reports',
            '/reports/stock*' => 'Stock Reports',
            '/reports/gst*' => 'GST Reports',
            '/settings*' => 'Settings & Configuration',
        ];
    }

    public static function getBuiltInPresets(): array
    {
        return [
            'laptop_receipt' => 'Laptop & MYSLIP Receipt (Default)',
            'announcement' => 'Feature Launch Megaphone',
            'gst_shield' => 'GST & Tax Compliance Shield',
            'rocket_upgrade' => 'Growth & Upgrade Rocket',
        ];
    }

    public static function getBadgeIcons(): array
    {
        return [
            'bi-megaphone' => 'Megaphone (Announcement)',
            'bi-stars' => 'Sparkles (New Feature)',
            'bi-lightning-charge' => 'Lightning (Fast Update)',
            'bi-gift' => 'Gift (Offer / Promo)',
            'bi-bell' => 'Bell (Reminder)',
            'bi-shield-check' => 'Shield (GST / Security)',
            'bi-rocket-takeoff' => 'Rocket (Launch)',
            'bi-info-circle' => 'Info (Notice)',
            '' => 'No Icon',
        ];
    }

    public function getAllCompanies(): array
    {
        return $this->db->fetchAll(
            "SELECT id, company_name, gst_enabled, state, status
             FROM `companies`
             ORDER BY `company_name` ASC"
        );
    }

    public function getAllPopupsWithStats(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM `tenant_popup_targets` t WHERE t.popup_id = p.id) as target_company_count,
                    (SELECT COALESCE(SUM(i.view_count), 0) FROM `tenant_popup_interactions` i WHERE i.popup_id = p.id) as total_views,
                    (SELECT COUNT(*) FROM `tenant_popup_interactions` i WHERE i.popup_id = p.id AND i.clicked = 1) as total_clicks,
                    (SELECT COUNT(*) FROM `tenant_popup_interactions` i WHERE i.popup_id = p.id AND i.dismissed = 1) as total_dismissals
             FROM `tenant_popups` p
             ORDER BY p.is_active DESC, p.priority DESC, p.id DESC"
        );

        foreach ($rows as &$row) {
            $row['selected_pages_list'] = $this->decodePages($row['selected_pages'] ?? null);
        }
        unset($row);

        return $rows;
    }

    public function getPopupById(int $id): ?array
    {
        $row = $this->db->fetchOne(
            "SELECT * FROM `tenant_popups` WHERE `id` = :id LIMIT 1",
            ['id' => $id]
        );
        if (!$row) {
            return null;
        }

        $targets = $this->db->fetchAll(
            "SELECT company_id FROM `tenant_popup_targets` WHERE `popup_id` = :pid",
            ['pid' => $id]
        );
        $row['target_company_ids'] = array_map(static fn(array $r): int => (int)$r['company_id'], $targets);
        $row['selected_pages_list'] = $this->decodePages($row['selected_pages'] ?? null);

        return $row;
    }

    public function savePopup(?int $id, array $data, array $targetCompanyIds, ?int $adminUserId = null): int
    {
        return $this->db->transaction(function (Database $db) use ($id, $data, $targetCompanyIds, $adminUserId): int {
            $pagesJson = !empty($data['selected_pages_list'])
                ? json_encode(array_values(array_unique($data['selected_pages_list'])), JSON_UNESCAPED_SLASHES)
                : null;

            $params = [
                'name' => $data['name'],
                'show_brand_logo' => !empty($data['show_brand_logo']) ? 1 : 0,
                'badge_text' => $data['badge_text'] !== '' ? $data['badge_text'] : null,
                'badge_icon' => $data['badge_icon'] !== '' ? $data['badge_icon'] : null,
                'title_prefix' => $data['title_prefix'],
                'title_highlight' => $data['title_highlight'] !== '' ? $data['title_highlight'] : null,
                'description' => $data['description'] !== '' ? $data['description'] : null,
                'image_type' => $data['image_type'],
                'image_preset' => $data['image_preset'],
                'image_path' => $data['image_path'] !== '' ? $data['image_path'] : null,
                'primary_btn_text' => $data['primary_btn_text'] !== '' ? $data['primary_btn_text'] : null,
                'primary_btn_url' => $data['primary_btn_url'] !== '' ? $data['primary_btn_url'] : null,
                'primary_btn_new_tab' => !empty($data['primary_btn_new_tab']) ? 1 : 0,
                'secondary_btn_text' => $data['secondary_btn_text'] !== '' ? $data['secondary_btn_text'] : null,
                'target_type' => $data['target_type'],
                'start_date' => $data['start_date'] ?: null,
                'end_date' => $data['end_date'] ?: null,
                'display_frequency' => $data['display_frequency'],
                'page_scope' => $data['page_scope'],
                'selected_pages' => $pagesJson,
                'delay_seconds' => max(0, min(300, (int)$data['delay_seconds'])),
                'priority' => (int)($data['priority'] ?? 10),
                'is_active' => !empty($data['is_active']) ? 1 : 0,
            ];

            if ($id && $id > 0) {
                $params['id'] = $id;
                $db->execute(
                    "UPDATE `tenant_popups` SET
                        `name` = :name,
                        `show_brand_logo` = :show_brand_logo,
                        `badge_text` = :badge_text,
                        `badge_icon` = :badge_icon,
                        `title_prefix` = :title_prefix,
                        `title_highlight` = :title_highlight,
                        `description` = :description,
                        `image_type` = :image_type,
                        `image_preset` = :image_preset,
                        `image_path` = :image_path,
                        `primary_btn_text` = :primary_btn_text,
                        `primary_btn_url` = :primary_btn_url,
                        `primary_btn_new_tab` = :primary_btn_new_tab,
                        `secondary_btn_text` = :secondary_btn_text,
                        `target_type` = :target_type,
                        `start_date` = :start_date,
                        `end_date` = :end_date,
                        `display_frequency` = :display_frequency,
                        `page_scope` = :page_scope,
                        `selected_pages` = :selected_pages,
                        `delay_seconds` = :delay_seconds,
                        `priority` = :priority,
                        `is_active` = :is_active
                     WHERE `id` = :id",
                    $params
                );
                $popupId = $id;
            } else {
                $params['created_by'] = $adminUserId;
                $db->execute(
                    "INSERT INTO `tenant_popups`
                        (`name`, `show_brand_logo`, `badge_text`, `badge_icon`, `title_prefix`, `title_highlight`,
                         `description`, `image_type`, `image_preset`, `image_path`, `primary_btn_text`, `primary_btn_url`,
                         `primary_btn_new_tab`, `secondary_btn_text`, `target_type`, `start_date`, `end_date`,
                         `display_frequency`, `page_scope`, `selected_pages`, `delay_seconds`, `priority`, `is_active`, `created_by`)
                     VALUES
                        (:name, :show_brand_logo, :badge_text, :badge_icon, :title_prefix, :title_highlight,
                         :description, :image_type, :image_preset, :image_path, :primary_btn_text, :primary_btn_url,
                         :primary_btn_new_tab, :secondary_btn_text, :target_type, :start_date, :end_date,
                         :display_frequency, :page_scope, :selected_pages, :delay_seconds, :priority, :is_active, :created_by)",
                    $params
                );
                $popupId = $db->lastInsertId();
            }

            // Sync selected company targets
            $db->execute("DELETE FROM `tenant_popup_targets` WHERE `popup_id` = :pid", ['pid' => $popupId]);
            if ($data['target_type'] === 'selected' && !empty($targetCompanyIds)) {
                $cleanIds = array_values(array_unique(array_filter(array_map('intval', $targetCompanyIds), static fn(int $cid): bool => $cid > 0)));
                $stmt = $db->getConnection()->prepare(
                    "INSERT IGNORE INTO `tenant_popup_targets` (`popup_id`, `company_id`) VALUES (:pid, :cid)"
                );
                foreach ($cleanIds as $cid) {
                    $stmt->execute(['pid' => $popupId, 'cid' => $cid]);
                }
            }

            return $popupId;
        });
    }

    public function toggleStatus(int $id): ?bool
    {
        $row = $this->db->fetchOne("SELECT is_active FROM `tenant_popups` WHERE `id` = :id LIMIT 1", ['id' => $id]);
        if (!$row) {
            return null;
        }
        $newState = ((int)$row['is_active'] === 1) ? 0 : 1;
        $this->db->execute("UPDATE `tenant_popups` SET `is_active` = :st WHERE `id` = :id", ['st' => $newState, 'id' => $id]);
        return $newState === 1;
    }

    public function resetInteractions(int $id): void
    {
        $this->db->execute("DELETE FROM `tenant_popup_interactions` WHERE `popup_id` = :id", ['id' => $id]);
    }

    public function deletePopup(int $id): bool
    {
        $row = $this->db->fetchOne("SELECT image_type, image_path FROM `tenant_popups` WHERE `id` = :id LIMIT 1", ['id' => $id]);
        if (!$row) {
            return false;
        }
        $this->db->execute("DELETE FROM `tenant_popups` WHERE `id` = :id", ['id' => $id]);

        if ($row['image_type'] === 'upload' && !empty($row['image_path'])) {
            $rel = ltrim(str_replace('\\', '/', $row['image_path']), '/');
            if (str_starts_with($rel, 'uploads/popups/')) {
                $full = dirname(__DIR__, 2) . '/public/' . $rel;
                if (is_file($full)) {
                    @unlink($full);
                }
            }
        }
        return true;
    }

    /**
     * Evaluate and return the highest-priority eligible popup for the current tenant & page.
     */
    public function getEligiblePopupForTenant(int $companyId, int $userId, bool $gstEnabled, string $currentPath): ?array
    {
        $today = date('Y-m-d');
        $normPath = '/' . ltrim(parse_url($currentPath, PHP_URL_PATH) ?: '/', '/');
        $normPath = preg_replace('#^.*/public(?=/|$)#', '', $normPath) ?: '/';
        if ($normPath !== '/') {
            $normPath = rtrim($normPath, '/');
        }

        // Fetch all currently active popups within schedule window
        $candidates = $this->db->fetchAll(
            "SELECT p.*,
                    t.id as is_targeted_company,
                    i.view_count as user_view_count,
                    i.dismissed as user_dismissed,
                    i.clicked as user_clicked
             FROM `tenant_popups` p
             LEFT JOIN `tenant_popup_targets` t
                ON t.popup_id = p.id AND t.company_id = :comp_id_t
             LEFT JOIN `tenant_popup_interactions` i
                ON i.popup_id = p.id AND i.company_id = :comp_id_i AND i.user_id = :user_id_i
             WHERE p.is_active = 1
               AND (p.start_date IS NULL OR p.start_date <= :today1)
               AND (p.end_date IS NULL OR p.end_date >= :today2)
             ORDER BY p.priority DESC, p.id DESC",
            [
                'comp_id_t' => $companyId,
                'comp_id_i' => $companyId,
                'user_id_i' => $userId,
                'today1' => $today,
                'today2' => $today,
            ]
        );

        foreach ($candidates as $p) {
            // 1. Check Audience Targeting
            $targetType = (string)$p['target_type'];
            if ($targetType === 'gst' && !$gstEnabled) {
                continue;
            }
            if ($targetType === 'non_gst' && $gstEnabled) {
                continue;
            }
            if ($targetType === 'selected' && empty($p['is_targeted_company'])) {
                continue;
            }

            // 2. Check Frequency (One Time vs Every Refresh)
            if ($p['display_frequency'] === 'one_time') {
                $seen = (int)($p['user_view_count'] ?? 0) > 0;
                $dismissed = (int)($p['user_dismissed'] ?? 0) === 1;
                $clicked = (int)($p['user_clicked'] ?? 0) === 1;
                if ($seen || $dismissed || $clicked) {
                    continue;
                }
            }

            // 3. Check Page Scope
            if ($p['page_scope'] === 'selected_pages') {
                $allowedPages = $this->decodePages($p['selected_pages'] ?? null);
                if (!$this->pathMatchesAny($normPath, $allowedPages)) {
                    continue;
                }
            }

            // Eligible match found! Format clean payload for client renderer
            $resolvedImg = '';
            if ($p['image_type'] === 'upload' && !empty($p['image_path'])) {
                $resolvedImg = url('/' . ltrim(str_replace('\\', '/', $p['image_path']), '/'));
            } elseif ($p['image_type'] === 'url' && !empty($p['image_path'])) {
                $resolvedImg = (string)$p['image_path'];
            }

            $ctaUrl = trim((string)($p['primary_btn_url'] ?? ''));
            if ($ctaUrl !== '' && str_starts_with($ctaUrl, '/')) {
                $ctaUrl = url($ctaUrl);
            }

            return [
                'id' => (int)$p['id'],
                'show_brand_logo' => (int)$p['show_brand_logo'] === 1,
                'badge_text' => (string)($p['badge_text'] ?? ''),
                'badge_icon' => (string)($p['badge_icon'] ?? ''),
                'title_prefix' => (string)($p['title_prefix'] ?? ''),
                'title_highlight' => (string)($p['title_highlight'] ?? ''),
                'description' => (string)($p['description'] ?? ''),
                'image_type' => (string)$p['image_type'],
                'image_preset' => (string)($p['image_preset'] ?? 'laptop_receipt'),
                'image_url' => $resolvedImg,
                'primary_btn_text' => (string)($p['primary_btn_text'] ?? ''),
                'primary_btn_url' => $ctaUrl,
                'primary_btn_new_tab' => (int)$p['primary_btn_new_tab'] === 1,
                'secondary_btn_text' => (string)($p['secondary_btn_text'] ?? ''),
                'display_frequency' => (string)$p['display_frequency'],
                'delay_seconds' => (int)$p['delay_seconds'],
            ];
        }

        return null;
    }

    public function recordInteraction(int $popupId, int $companyId, int $userId, string $action): void
    {
        if ($popupId <= 0 || $companyId <= 0 || $userId <= 0) {
            return;
        }
        $isSeen = $action === 'seen' ? 1 : 0;
        $isDismissed = $action === 'dismissed' ? 1 : 0;
        $isClicked = $action === 'clicked' ? 1 : 0;

        $this->db->execute(
            "INSERT INTO `tenant_popup_interactions`
                (`popup_id`, `company_id`, `user_id`, `view_count`, `dismissed`, `clicked`, `last_seen_at`)
             VALUES
                (:pid, :cid, :uid, :vc, :dis, :clk, NOW())
             ON DUPLICATE KEY UPDATE
                `view_count` = `view_count` + :vc2,
                `dismissed` = GREATEST(`dismissed`, :dis2),
                `clicked` = GREATEST(`clicked`, :clk2),
                `last_seen_at` = NOW()",
            [
                'pid' => $popupId,
                'cid' => $companyId,
                'uid' => $userId,
                'vc' => $isSeen,
                'dis' => $isDismissed,
                'clk' => $isClicked,
                'vc2' => $isSeen,
                'dis2' => $isDismissed,
                'clk2' => $isClicked,
            ]
        );
    }

    private function decodePages(?string $json): array
    {
        if (!$json) {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_filter(array_map('trim', $decoded), static fn(string $p): bool => $p !== ''));
    }

    public function pathMatchesAny(string $currentPath, array $patterns): bool
    {
        if (empty($patterns)) {
            return false;
        }
        foreach ($patterns as $pattern) {
            $pat = '/' . ltrim(trim($pattern), '/');
            if ($pat !== '/') {
                $pat = rtrim($pat, '/');
            }
            if (str_ends_with($pat, '*')) {
                $prefix = rtrim(substr($pat, 0, -1), '/');
                if ($prefix === '' || $currentPath === $prefix || str_starts_with($currentPath, $prefix . '/')) {
                    return true;
                }
            } elseif ($currentPath === $pat) {
                return true;
            }
        }
        return false;
    }
}
