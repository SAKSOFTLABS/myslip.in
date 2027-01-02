<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use InvalidArgumentException;
use RuntimeException;

/**
 * Barcode-wise Item Picture Capture & Storage Service
 *
 * Maps individual physical units purchased under the same Item Master to their
 * own unique barcode (`item_barcodes`) and individual photograph (`barcode_item_pictures`).
 *
 * Storage Abstraction:
 *  - Offline Standalone / LAN Server: Stores validated images in the company's configured
 *    local server directory (default: %ProgramData%\MYSLIP\barcode_pictures) and serves them
 *    only through authenticated, company-scoped endpoints (never exposing raw OS paths).
 *  - Cloud Edition: Actual image files remain strictly in the user's browser local storage
 *    (Origin Private File System / File System Access API folder / IndexedDB fallback).
 *    Only safe metadata & local `storage_ref` are stored in MySQL.
 */
class BarcodePictureService
{
    public const KEY_STORAGE_CONFIG = 'barcode_item_picture_storage_config';

    public const DRIVER_OFFLINE_LOCAL = 'offline_local';
    public const DRIVER_BROWSER_OPFS  = 'browser_opfs';
    public const DRIVER_BROWSER_FSA   = 'browser_fsa';
    public const DRIVER_BROWSER_IDB   = 'browser_idb';

    public const ALLOWED_MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public const DEFAULT_STORAGE_CONFIG = [
        'cloud_storage_mode'  => self::DRIVER_BROWSER_OPFS,
        'cloud_folder_label'  => '',
        'offline_storage_dir' => '',
        'max_file_size_mb'    => 8,
        'jpeg_quality'        => 85,
    ];

    private static bool $schemaChecked = false;

    /**
     * Check whether "Enable Item Picture Against Barcode" is active for a company.
     */
    public static function isEnabled(?int $companyId = null): bool
    {
        return GlobalSettingsService::isItemPictureAgainstBarcodeEnabled($companyId);
    }

    /**
     * Detect Offline Edition (Standalone / LAN Server / LAN Client) vs Cloud Edition.
     */
    public static function isOfflineEdition(): bool
    {
        return BarcodeLicenseService::isOfflineEdition();
    }

    /**
     * Idempotently ensure `barcode_item_pictures` table exists (never runs DDL inside a transaction).
     */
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
            GlobalSettingsService::ensureTable();
            BarcodeService::ensureSchemaAndPermissions();

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `barcode_item_pictures` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `purchase_id` INT UNSIGNED NOT NULL,
                    `purchase_item_id` INT UNSIGNED NOT NULL,
                    `item_id` INT UNSIGNED NOT NULL,
                    `item_barcode_id` INT UNSIGNED NULL DEFAULT NULL,
                    `barcode` VARCHAR(100) NOT NULL,
                    `unit_sequence` INT UNSIGNED NOT NULL DEFAULT 1,
                    `storage_driver` VARCHAR(30) NOT NULL DEFAULT 'offline_local',
                    `storage_ref` VARCHAR(255) NOT NULL,
                    `original_filename` VARCHAR(180) NULL DEFAULT NULL,
                    `mime_type` VARCHAR(60) NOT NULL DEFAULT 'image/jpeg',
                    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
                    `device_label` VARCHAR(120) NULL DEFAULT NULL,
                    `created_by` INT UNSIGNED NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uk_bip_comp_pi_barcode` (`company_id`, `purchase_item_id`, `barcode`),
                    KEY `idx_bip_comp_purchase` (`company_id`, `purchase_id`),
                    KEY `idx_bip_comp_item` (`company_id`, `item_id`),
                    KEY `idx_bip_barcode_id` (`item_barcode_id`),
                    KEY `idx_bip_comp_barcode_val` (`company_id`, `barcode`),
                    CONSTRAINT `fk_bip_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_bip_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_bip_purchase_item` FOREIGN KEY (`purchase_item_id`) REFERENCES `purchase_items` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_bip_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_bip_item_barcode` FOREIGN KEY (`item_barcode_id`) REFERENCES `item_barcodes` (`id`) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            self::$schemaChecked = true;
            self::ensureOpeningStockPictureColumns();
        } catch (\Throwable $e) {
            error_log('BarcodePictureService::ensureSchema warning: ' . $e->getMessage());
        }
    }

    private static ?bool $osColsChecked = null;

    /**
     * Idempotently extend `barcode_item_pictures` so Opening Stock entries share the exact same
     * table, storage driver, and authenticated image endpoints as Purchase entries.
     * Never runs DDL inside an active transaction.
     */
    public static function ensureOpeningStockPictureColumns(): void
    {
        if (self::$osColsChecked === true) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            if (empty($db->fetchAll("SHOW TABLES LIKE 'barcode_item_pictures'"))) {
                return;
            }
            $cols = $db->fetchAll("SHOW COLUMNS FROM `barcode_item_pictures`");
            $colMap = [];
            foreach ($cols as $c) {
                $colMap[$c['Field']] = $c;
            }
            if (isset($colMap['purchase_id']) && strtoupper((string)($colMap['purchase_id']['Null'] ?? 'NO')) === 'NO') {
                $db->execute("ALTER TABLE `barcode_item_pictures` MODIFY `purchase_id` INT UNSIGNED NULL DEFAULT NULL");
            }
            if (isset($colMap['purchase_item_id']) && strtoupper((string)($colMap['purchase_item_id']['Null'] ?? 'NO')) === 'NO') {
                $db->execute("ALTER TABLE `barcode_item_pictures` MODIFY `purchase_item_id` INT UNSIGNED NULL DEFAULT NULL");
            }
            if (!isset($colMap['opening_stock_entry_id'])) {
                $db->execute("ALTER TABLE `barcode_item_pictures` ADD COLUMN `opening_stock_entry_id` INT UNSIGNED NULL DEFAULT NULL AFTER `purchase_item_id`");
            }
            if (!isset($colMap['opening_stock_item_id'])) {
                $db->execute("ALTER TABLE `barcode_item_pictures` ADD COLUMN `opening_stock_item_id` INT UNSIGNED NULL DEFAULT NULL AFTER `opening_stock_entry_id`");
            }
            if (empty($db->fetchAll("SHOW INDEX FROM `barcode_item_pictures` WHERE Key_name = 'idx_bip_comp_os'"))) {
                $db->execute("ALTER TABLE `barcode_item_pictures` ADD KEY `idx_bip_comp_os` (`company_id`, `opening_stock_entry_id`, `opening_stock_item_id`)");
            }
            if (empty($db->fetchAll("SHOW INDEX FROM `barcode_item_pictures` WHERE Key_name = 'uk_bip_comp_osi_barcode'"))) {
                $db->execute("ALTER TABLE `barcode_item_pictures` ADD UNIQUE KEY `uk_bip_comp_osi_barcode` (`company_id`, `opening_stock_item_id`, `barcode`)");
            }
            self::$osColsChecked = true;
        } catch (\Throwable $e) {
            error_log('BarcodePictureService::ensureOpeningStockPictureColumns warning: ' . $e->getMessage());
        }
    }

    /**
     * Resolve default local directory for Offline Edition (outside Program Files when MYSLIP_DATA_DIR is set).
     */
    public static function getDefaultOfflineBaseDir(): string
    {
        $envDataDir = trim((string)(function_exists('env') ? env('MYSLIP_DATA_DIR', '') : ($_ENV['MYSLIP_DATA_DIR'] ?? getenv('MYSLIP_DATA_DIR') ?: '')));
        if ($envDataDir !== '') {
            return rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $envDataDir), DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR . 'barcode_pictures';
        }
        $programData = getenv('PROGRAMDATA') ?: (is_dir('C:\\ProgramData') ? 'C:\\ProgramData' : '');
        if ($programData !== '' && self::isOfflineEdition()) {
            return rtrim($programData, '\\/') . DIRECTORY_SEPARATOR . 'MYSLIP' . DIRECTORY_SEPARATOR . 'barcode_pictures';
        }
        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        return rtrim($base, '\\/') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'barcode_pictures';
    }

    /**
     * Load company-scoped Item Picture Storage Configuration.
     */
    public static function getStorageConfig(int $companyId): array
    {
        $cfg = self::DEFAULT_STORAGE_CONFIG;
        $cfg['is_offline'] = self::isOfflineEdition();
        $cfg['default_offline_dir'] = self::getDefaultOfflineBaseDir();

        if ($companyId <= 0) {
            $cfg['effective_offline_dir'] = $cfg['default_offline_dir'];
            return $cfg;
        }

        try {
            GlobalSettingsService::ensureTable();
            $db = Database::getInstance();
            $row = $db->fetchOne(
                "SELECT `setting_value` FROM `company_settings` WHERE `company_id` = :cid AND `setting_key` = :skey LIMIT 1",
                ['cid' => $companyId, 'skey' => self::KEY_STORAGE_CONFIG]
            );
            if ($row && !empty($row['setting_value'])) {
                $decoded = json_decode((string)$row['setting_value'], true);
                if (is_array($decoded)) {
                    $cMode = (string)($decoded['cloud_storage_mode'] ?? self::DRIVER_BROWSER_OPFS);
                    $cfg['cloud_storage_mode'] = in_array($cMode, [self::DRIVER_BROWSER_OPFS, self::DRIVER_BROWSER_FSA], true)
                        ? $cMode
                        : self::DRIVER_BROWSER_OPFS;
                    $cfg['cloud_folder_label'] = mb_substr(trim((string)($decoded['cloud_folder_label'] ?? '')), 0, 120);
                    $cfg['offline_storage_dir'] = trim((string)($decoded['offline_storage_dir'] ?? ''));
                    $maxMb = (int)($decoded['max_file_size_mb'] ?? 8);
                    $cfg['max_file_size_mb'] = max(1, min(15, $maxMb));
                    $q = (int)($decoded['jpeg_quality'] ?? 85);
                    $cfg['jpeg_quality'] = max(60, min(95, $q));
                }
            }
        } catch (\Throwable $e) {
            error_log('BarcodePictureService::getStorageConfig warning: ' . $e->getMessage());
        }

        $cfg['effective_offline_dir'] = $cfg['offline_storage_dir'] !== ''
            ? $cfg['offline_storage_dir']
            : $cfg['default_offline_dir'];

        return $cfg;
    }

    /**
     * Validate and persist Item Picture Storage Configuration for a company.
     */
    public static function saveStorageConfig(int $companyId, array $input, ?bool $enableToggle = null): array
    {
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required.');
        }

        $isOffline = self::isOfflineEdition();
        $cloudMode = strtolower(trim((string)($input['cloud_storage_mode'] ?? self::DRIVER_BROWSER_OPFS)));
        if (!in_array($cloudMode, [self::DRIVER_BROWSER_OPFS, self::DRIVER_BROWSER_FSA], true)) {
            $cloudMode = self::DRIVER_BROWSER_OPFS;
        }
        $cloudFolderLabel = mb_substr(trim((string)($input['cloud_folder_label'] ?? '')), 0, 120);

        $offlineDir = trim((string)($input['offline_storage_dir'] ?? ''));
        if ($offlineDir !== '') {
            if (str_contains($offlineDir, "\0") || str_contains($offlineDir, '..')) {
                throw new InvalidArgumentException('Storage directory path contains invalid traversal characters.');
            }
            $offlineDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $offlineDir), DIRECTORY_SEPARATOR);
            // Block sensitive OS root/system directories
            $lowerNorm = strtolower(str_replace('\\', '/', $offlineDir));
            foreach (['c:/windows', 'c:/program files', '/etc', '/usr', '/bin', '/sbin', '/var/www/html'] as $blocked) {
                if ($lowerNorm === $blocked || str_starts_with($lowerNorm, $blocked . '/')) {
                    throw new InvalidArgumentException('Selected directory is a protected system folder. Please choose a dedicated data folder (e.g. D:\\MYSLIP_Pictures).');
                }
            }
            if ($isOffline) {
                self::ensureWritableDirectory($offlineDir);
            }
        }

        $maxMb = max(1, min(15, (int)($input['max_file_size_mb'] ?? 8)));
        $quality = max(60, min(95, (int)($input['jpeg_quality'] ?? 85)));

        $stored = [
            'cloud_storage_mode'  => $cloudMode,
            'cloud_folder_label'  => $cloudFolderLabel,
            'offline_storage_dir' => $offlineDir,
            'max_file_size_mb'    => $maxMb,
            'jpeg_quality'        => $quality,
        ];

        GlobalSettingsService::ensureTable();
        $db = Database::getInstance();

        $persistFn = function (Database $db) use ($companyId, $stored, $enableToggle) {
            $db->execute(
                "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                 VALUES (:cid, :skey, :sval, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                [
                    'cid'  => $companyId,
                    'skey' => self::KEY_STORAGE_CONFIG,
                    'sval' => json_encode($stored, JSON_UNESCAPED_UNICODE),
                ]
            );
            if ($enableToggle !== null) {
                $db->execute(
                    "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                     VALUES (:cid, :skey, :sval, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                    [
                        'cid'  => $companyId,
                        'skey' => GlobalSettingsService::KEY_ENABLE_ITEM_PICTURE_AGAINST_BARCODE,
                        'sval' => $enableToggle ? '1' : '0',
                    ]
                );
            }
        };

        if ($db->getConnection()->inTransaction()) {
            $persistFn($db);
        } else {
            $db->transaction($persistFn);
        }

        GlobalSettingsService::clearCache($companyId);
        return self::getStorageConfig($companyId);
    }

    /**
     * Resolve and verify the writable Offline local storage directory for a company.
     */
    public static function resolveOfflineBaseDir(int $companyId): string
    {
        $cfg = self::getStorageConfig($companyId);
        $target = (string)($cfg['effective_offline_dir'] ?? self::getDefaultOfflineBaseDir());
        self::ensureWritableDirectory($target);
        return $target;
    }

    /**
     * Create (if needed) and verify real write permissions on a local directory.
     */
    public static function ensureWritableDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException("Unable to create picture storage directory: {$dir}. Please check folder permissions.");
            }
        }
        $probe = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . '.myslip_write_test_' . bin2hex(random_bytes(4));
        if (@file_put_contents($probe, 'ok') === false) {
            throw new RuntimeException("Storage directory is not writable: {$dir}. Please grant write permission or choose another folder.");
        }
        @unlink($probe);
    }

    /**
     * Strictly validate an uploaded image file (size, real MIME via finfo, getimagesize, extension whitelist).
     */
    public static function validateUploadedImage(array $file, int $maxSizeMb = 8): array
    {
        $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            $errMsg = match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image exceeds the maximum allowed upload size.',
                UPLOAD_ERR_PARTIAL => 'Image upload was interrupted. Please try again.',
                UPLOAD_ERR_NO_FILE => 'No image file was uploaded.',
                default => 'Failed to receive uploaded image file.',
            };
            throw new InvalidArgumentException($errMsg);
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new InvalidArgumentException('Uploaded image temporary file is missing.');
        }

        $size = (int)($file['size'] ?? @filesize($tmpPath));
        $maxBytes = max(1, min(15, $maxSizeMb)) * 1024 * 1024;
        if ($size <= 0) {
            throw new InvalidArgumentException('Uploaded image file is empty.');
        }
        if ($size > $maxBytes) {
            throw new InvalidArgumentException("Image file exceeds maximum allowed size of {$maxSizeMb} MB.");
        }

        $origName = basename((string)($file['name'] ?? 'photo.jpg'));
        $origName = preg_replace('/[^\w.\- ()]/u', '_', $origName) ?: 'photo.jpg';
        $origName = mb_substr($origName, 0, 160);

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)finfo_file($finfo, $tmpPath);
                finfo_close($finfo);
            }
        }
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false || empty($imgInfo['mime'])) {
            throw new InvalidArgumentException('File is not a valid image. Only JPG, JPEG, PNG, and WebP images are supported.');
        }
        if ($mime === '') {
            $mime = (string)$imgInfo['mime'];
        }
        if (!isset(self::ALLOWED_MIME_EXT[$mime]) || !isset(self::ALLOWED_MIME_EXT[(string)$imgInfo['mime']])) {
            throw new InvalidArgumentException('Unsupported image format. Allowed formats: JPG, JPEG, PNG, WebP.');
        }

        $ext = self::ALLOWED_MIME_EXT[$mime];
        return [
            'tmp_path'          => $tmpPath,
            'mime_type'         => $mime,
            'extension'         => $ext,
            'file_size'         => $size,
            'original_filename' => $origName,
            'width'             => (int)($imgInfo[0] ?? 0),
            'height'            => (int)($imgInfo[1] ?? 0),
        ];
    }

    /**
     * Stage a captured/uploaded image on the Offline server before the Purchase Bill is saved.
     * Prevents orphaned DB rows if the user cancels the Purchase Entry form.
     */
    public static function stageOfflineUpload(int $companyId, int $userId, array $file, string $barcode = ''): array
    {
        if (!self::isOfflineEdition()) {
            throw new RuntimeException('Server-side local disk staging is only used in MYSLIP Offline Edition. Cloud Edition stores images strictly in local browser storage.');
        }
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required.');
        }

        $cfg = self::getStorageConfig($companyId);
        $meta = self::validateUploadedImage($file, (int)$cfg['max_file_size_mb']);
        $baseDir = self::resolveOfflineBaseDir($companyId);

        $stageDir = $baseDir . DIRECTORY_SEPARATOR . '_staged' . DIRECTORY_SEPARATOR . 'company_' . $companyId;
        self::ensureWritableDirectory($stageDir);

        // Opportunistic sweep of abandoned staged uploads older than 24 hours
        self::sweepExpiredStagedFiles($stageDir, 86400);

        $token = bin2hex(random_bytes(16));
        $ext = $meta['extension'];
        $stageFile = $stageDir . DIRECTORY_SEPARATOR . $token . '.' . $ext;

        if (is_uploaded_file($meta['tmp_path'])) {
            if (!@move_uploaded_file($meta['tmp_path'], $stageFile)) {
                throw new RuntimeException('Failed to save staged image to local storage.');
            }
        } elseif (!@copy($meta['tmp_path'], $stageFile)) {
            throw new RuntimeException('Failed to store staged image in local storage.');
        }

        return [
            'stage_token'       => $token . '.' . $ext,
            'storage_driver'    => self::DRIVER_OFFLINE_LOCAL,
            'mime_type'         => $meta['mime_type'],
            'file_size'         => $meta['file_size'],
            'original_filename' => $meta['original_filename'],
            'barcode'           => trim($barcode),
            'uploaded_by'       => $userId,
        ];
    }

    /**
     * Validate an opaque stage token (`32hex.ext`) and resolve its safe absolute path.
     */
    public static function resolveStagedFile(int $companyId, string $stageToken): ?array
    {
        $token = trim($stageToken);
        if ($companyId <= 0 || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $token, $m)) {
            return null;
        }
        try {
            $baseDir = self::resolveOfflineBaseDir($companyId);
        } catch (\Throwable $e) {
            return null;
        }
        $stageDir = $baseDir . DIRECTORY_SEPARATOR . '_staged' . DIRECTORY_SEPARATOR . 'company_' . $companyId;
        $fullPath = $stageDir . DIRECTORY_SEPARATOR . $token;
        $realDir = @realpath($stageDir);
        $realFile = @realpath($fullPath);
        if ($realDir === false || $realFile === false || !str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR) || !is_file($realFile)) {
            return null;
        }
        $extToMime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        return [
            'path'      => $realFile,
            'extension' => $m[1],
            'mime_type' => $extToMime[$m[1]] ?? 'image/jpeg',
            'file_size' => (int)@filesize($realFile),
        ];
    }

    /**
     * Delete a staged temporary image when the user retakes or removes a photo before saving.
     */
    public static function discardStagedUpload(int $companyId, string $stageToken): bool
    {
        $resolved = self::resolveStagedFile($companyId, $stageToken);
        if (!$resolved) {
            return false;
        }
        return @unlink($resolved['path']);
    }

    private static function sweepExpiredStagedFiles(string $stageDir, int $maxAgeSec = 86400): void
    {
        try {
            $now = time();
            foreach (@glob($stageDir . DIRECTORY_SEPARATOR . '*.*') ?: [] as $f) {
                if (is_file($f) && ($now - (int)@filemtime($f)) > $maxAgeSec) {
                    @unlink($f);
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }
    }

    /**
     * Persist individual barcode-to-picture links for one Purchase Item line inside a DB transaction.
     *
     * @param Database $db
     * @param int      $companyId
     * @param int      $purchaseId
     * @param int      $purchaseItemId
     * @param int      $itemId
     * @param array    $unitBarcodes   Array of ['unit_seq' => int, 'barcode' => string, 'item_barcode_id' => ?int]
     * @param array    $unitPictures   Indexed by unit_seq (1-based) or barcode => picture payload
     * @param int|null $userId
     * @param array    $existingById   Map of existing picture_id => row (preserved on edit)
     * @return int[]   IDs of preserved/created `barcode_item_pictures` rows
     */
    public static function persistPurchaseItemPictures(
        Database $db,
        int $companyId,
        int $purchaseId,
        int $purchaseItemId,
        int $itemId,
        array $unitBarcodes,
        array $unitPictures,
        ?int $userId = null,
        array $existingById = []
    ): array {
        if ($companyId <= 0 || $purchaseId <= 0 || $purchaseItemId <= 0 || empty($unitBarcodes) || empty($unitPictures)) {
            return [];
        }

        $isOffline = self::isOfflineEdition();
        $savedIds = [];
        $offlineBaseDir = null;

        foreach ($unitBarcodes as $unit) {
            $seq = max(1, (int)($unit['unit_seq'] ?? 1));
            $barcode = trim((string)($unit['barcode'] ?? ''));
            $itemBarcodeId = !empty($unit['item_barcode_id']) ? (int)$unit['item_barcode_id'] : null;
            if ($barcode === '') {
                continue;
            }

            // Look up picture payload strictly for THIS unit (by unit_seq or exact barcode)
            $pic = $unitPictures[$seq] ?? $unitPictures[$barcode] ?? null;
            if (!is_array($pic)) {
                continue;
            }

            $existingPicId = (int)($pic['picture_id'] ?? 0);
            $stageToken = trim((string)($pic['stage_token'] ?? ''));
            $clientStorageDriver = trim((string)($pic['storage_driver'] ?? ''));
            $clientStorageRef = trim((string)($pic['storage_ref'] ?? ''));
            $origName = mb_substr(preg_replace('/[^\w.\- ()]/u', '_', (string)($pic['original_filename'] ?? 'photo.jpg')) ?: 'photo.jpg', 0, 180);
            $mime = (string)($pic['mime_type'] ?? 'image/jpeg');
            if (!isset(self::ALLOWED_MIME_EXT[$mime])) {
                $mime = 'image/jpeg';
            }
            $fileSize = max(0, (int)($pic['file_size'] ?? 0));
            $deviceLabel = mb_substr(trim((string)($pic['device_label'] ?? '')), 0, 120);

            $finalDriver = '';
            $finalRef = '';

            // Case 1: Editing an existing Purchase Bill where this unit kept its existing photo
            if ($existingPicId > 0 && isset($existingById[$existingPicId]) && $stageToken === '' && $clientStorageRef === '') {
                $oldRow = $existingById[$existingPicId];
                $finalDriver = (string)$oldRow['storage_driver'];
                $finalRef = (string)$oldRow['storage_ref'];
                $origName = (string)($oldRow['original_filename'] ?? $origName);
                $mime = (string)($oldRow['mime_type'] ?? $mime);
                $fileSize = (int)($oldRow['file_size'] ?? $fileSize);
                $deviceLabel = (string)($oldRow['device_label'] ?? $deviceLabel);
            } elseif ($stageToken !== '' && $isOffline) {
                // Case 2: Newly captured/uploaded image staged on Offline local server
                $staged = self::resolveStagedFile($companyId, $stageToken);
                if (!$staged) {
                    continue;
                }
                if ($offlineBaseDir === null) {
                    $offlineBaseDir = self::resolveOfflineBaseDir($companyId);
                }
                $compDir = $offlineBaseDir . DIRECTORY_SEPARATOR . 'company_' . $companyId;
                self::ensureWritableDirectory($compDir);

                $safeBc = preg_replace('/[^A-Za-z0-9_-]/', '_', $barcode) ?: 'bc';
                $safeBc = substr($safeBc, 0, 40);
                $uniqueFile = sprintf('p%d_pi%d_u%d_%s_%s.%s', $purchaseId, $purchaseItemId, $seq, $safeBc, bin2hex(random_bytes(6)), $staged['extension']);
                $destPath = $compDir . DIRECTORY_SEPARATOR . $uniqueFile;

                if (!@rename($staged['path'], $destPath)) {
                    if (!@copy($staged['path'], $destPath)) {
                        throw new RuntimeException("Failed to finalize image file for barcode {$barcode}.");
                    }
                    @unlink($staged['path']);
                }

                $finalDriver = self::DRIVER_OFFLINE_LOCAL;
                $finalRef = 'company_' . $companyId . '/' . $uniqueFile;
                $mime = $staged['mime_type'];
                $fileSize = $staged['file_size'];
            } elseif (
                in_array($clientStorageDriver, [self::DRIVER_BROWSER_OPFS, self::DRIVER_BROWSER_FSA, self::DRIVER_BROWSER_IDB], true)
                && $clientStorageRef !== ''
                && !str_contains($clientStorageRef, '..')
                && !str_contains($clientStorageRef, "\0")
                && strlen($clientStorageRef) <= 240
            ) {
                // Case 3: Cloud Edition — actual file stays strictly in user's local browser storage (OPFS/FSA/IDB)
                $finalDriver = $clientStorageDriver;
                $finalRef = $clientStorageRef;
            } else {
                continue;
            }

            $db->execute(
                "INSERT INTO `barcode_item_pictures`
                    (`company_id`, `purchase_id`, `purchase_item_id`, `item_id`, `item_barcode_id`, `barcode`, `unit_sequence`,
                     `storage_driver`, `storage_ref`, `original_filename`, `mime_type`, `file_size`, `device_label`, `created_by`, `created_at`, `updated_at`)
                 VALUES
                    (:cid, :pid, :piid, :iid, :ibid, :bc, :useq, :drv, :sref, :oname, :mime, :fsize, :dlabel, :cby, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    `item_barcode_id` = VALUES(`item_barcode_id`),
                    `unit_sequence` = VALUES(`unit_sequence`),
                    `storage_driver` = VALUES(`storage_driver`),
                    `storage_ref` = VALUES(`storage_ref`),
                    `original_filename` = VALUES(`original_filename`),
                    `mime_type` = VALUES(`mime_type`),
                    `file_size` = VALUES(`file_size`),
                    `device_label` = VALUES(`device_label`),
                    `updated_at` = NOW()",
                [
                    'cid'    => $companyId,
                    'pid'    => $purchaseId,
                    'piid'   => $purchaseItemId,
                    'iid'    => $itemId,
                    'ibid'   => $itemBarcodeId,
                    'bc'     => $barcode,
                    'useq'   => $seq,
                    'drv'    => $finalDriver,
                    'sref'   => $finalRef,
                    'oname'  => $origName,
                    'mime'   => $mime,
                    'fsize'  => $fileSize,
                    'dlabel' => $deviceLabel !== '' ? $deviceLabel : null,
                    'cby'    => $userId,
                ]
            );

            $insertedId = (int)$db->lastInsertId();
            if ($insertedId > 0) {
                $savedIds[] = $insertedId;
            }
        }

        return $savedIds;
    }

    /**
     * Persist barcode-wise item pictures for an Opening Stock Entry line using the exact same
     * storage pipeline (Offline local server dir / Cloud browser OPFS/FSA/IDB) as Purchase Entry.
     */
    public static function persistOpeningStockItemPictures(
        Database $db,
        int $companyId,
        int $entryId,
        int $entryItemId,
        int $itemId,
        array $unitBarcodes,
        array $unitPictures,
        ?int $userId = null,
        array $existingById = []
    ): array {
        if ($companyId <= 0 || $entryId <= 0 || $entryItemId <= 0 || empty($unitBarcodes) || empty($unitPictures)) {
            return [];
        }

        $isOffline = self::isOfflineEdition();
        $savedIds = [];
        $offlineBaseDir = null;

        foreach ($unitBarcodes as $unit) {
            $seq = max(1, (int)($unit['unit_seq'] ?? 1));
            $barcode = trim((string)($unit['barcode'] ?? ''));
            $itemBarcodeId = !empty($unit['item_barcode_id']) ? (int)$unit['item_barcode_id'] : null;
            if ($barcode === '') {
                continue;
            }

            $pic = $unitPictures[$seq] ?? $unitPictures[$barcode] ?? null;
            if (!is_array($pic)) {
                continue;
            }

            $existingPicId = (int)($pic['picture_id'] ?? 0);
            $stageToken = trim((string)($pic['stage_token'] ?? ''));
            $clientStorageDriver = trim((string)($pic['storage_driver'] ?? ''));
            $clientStorageRef = trim((string)($pic['storage_ref'] ?? ''));
            $origName = mb_substr(preg_replace('/[^\w.\- ()]/u', '_', (string)($pic['original_filename'] ?? 'photo.jpg')) ?: 'photo.jpg', 0, 180);
            $mime = (string)($pic['mime_type'] ?? 'image/jpeg');
            if (!isset(self::ALLOWED_MIME_EXT[$mime])) {
                $mime = 'image/jpeg';
            }
            $fileSize = max(0, (int)($pic['file_size'] ?? 0));
            $deviceLabel = mb_substr(trim((string)($pic['device_label'] ?? '')), 0, 120);

            $finalDriver = '';
            $finalRef = '';

            if ($existingPicId > 0 && isset($existingById[$existingPicId]) && $stageToken === '' && $clientStorageRef === '') {
                $oldRow = $existingById[$existingPicId];
                $finalDriver = (string)$oldRow['storage_driver'];
                $finalRef = (string)$oldRow['storage_ref'];
                $origName = (string)($oldRow['original_filename'] ?? $origName);
                $mime = (string)($oldRow['mime_type'] ?? $mime);
                $fileSize = (int)($oldRow['file_size'] ?? $fileSize);
                $deviceLabel = (string)($oldRow['device_label'] ?? $deviceLabel);
            } elseif ($existingPicId > 0 && isset($existingById[$existingPicId]) && $stageToken === '' && $clientStorageRef === (string)($existingById[$existingPicId]['storage_ref'] ?? '')) {
                $oldRow = $existingById[$existingPicId];
                $finalDriver = (string)$oldRow['storage_driver'];
                $finalRef = (string)$oldRow['storage_ref'];
                $origName = (string)($oldRow['original_filename'] ?? $origName);
                $mime = (string)($oldRow['mime_type'] ?? $mime);
                $fileSize = (int)($oldRow['file_size'] ?? $fileSize);
                $deviceLabel = (string)($oldRow['device_label'] ?? $deviceLabel);
            } elseif ($stageToken !== '' && $isOffline) {
                $staged = self::resolveStagedFile($companyId, $stageToken);
                if (!$staged) {
                    continue;
                }
                if ($offlineBaseDir === null) {
                    $offlineBaseDir = self::resolveOfflineBaseDir($companyId);
                }
                $compDir = $offlineBaseDir . DIRECTORY_SEPARATOR . 'company_' . $companyId;
                self::ensureWritableDirectory($compDir);

                $safeBc = preg_replace('/[^A-Za-z0-9_-]/', '_', $barcode) ?: 'bc';
                $safeBc = substr($safeBc, 0, 40);
                $uniqueFile = sprintf('os%d_oi%d_u%d_%s_%s.%s', $entryId, $entryItemId, $seq, $safeBc, bin2hex(random_bytes(6)), $staged['extension']);
                $destPath = $compDir . DIRECTORY_SEPARATOR . $uniqueFile;

                if (!@rename($staged['path'], $destPath)) {
                    if (!@copy($staged['path'], $destPath)) {
                        throw new RuntimeException("Failed to finalize image file for barcode {$barcode}.");
                    }
                    @unlink($staged['path']);
                }

                $finalDriver = self::DRIVER_OFFLINE_LOCAL;
                $finalRef = 'company_' . $companyId . '/' . $uniqueFile;
                $mime = $staged['mime_type'];
                $fileSize = $staged['file_size'];
            } elseif (
                in_array($clientStorageDriver, [self::DRIVER_BROWSER_OPFS, self::DRIVER_BROWSER_FSA, self::DRIVER_BROWSER_IDB], true)
                && $clientStorageRef !== ''
                && !str_contains($clientStorageRef, '..')
                && !str_contains($clientStorageRef, "\0")
                && strlen($clientStorageRef) <= 240
            ) {
                $finalDriver = $clientStorageDriver;
                $finalRef = $clientStorageRef;
            } else {
                continue;
            }

            $db->execute(
                "INSERT INTO `barcode_item_pictures`
                    (`company_id`, `purchase_id`, `purchase_item_id`, `opening_stock_entry_id`, `opening_stock_item_id`, `item_id`, `item_barcode_id`, `barcode`, `unit_sequence`,
                     `storage_driver`, `storage_ref`, `original_filename`, `mime_type`, `file_size`, `device_label`, `created_by`, `created_at`, `updated_at`)
                 VALUES
                    (:cid, NULL, NULL, :oeid, :oiid, :iid, :ibid, :bc, :useq, :drv, :sref, :oname, :mime, :fsize, :dlabel, :cby, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    `item_barcode_id` = VALUES(`item_barcode_id`),
                    `unit_sequence` = VALUES(`unit_sequence`),
                    `storage_driver` = VALUES(`storage_driver`),
                    `storage_ref` = VALUES(`storage_ref`),
                    `original_filename` = VALUES(`original_filename`),
                    `mime_type` = VALUES(`mime_type`),
                    `file_size` = VALUES(`file_size`),
                    `device_label` = VALUES(`device_label`),
                    `updated_at` = NOW()",
                [
                    'cid'    => $companyId,
                    'oeid'   => $entryId,
                    'oiid'   => $entryItemId,
                    'iid'    => $itemId,
                    'ibid'   => $itemBarcodeId,
                    'bc'     => $barcode,
                    'useq'   => $seq,
                    'drv'    => $finalDriver,
                    'sref'   => $finalRef,
                    'oname'  => $origName,
                    'mime'   => $mime,
                    'fsize'  => $fileSize,
                    'dlabel' => $deviceLabel !== '' ? $deviceLabel : null,
                    'cby'    => $userId,
                ]
            );

            $insertedId = (int)$db->lastInsertId();
            if ($insertedId > 0) {
                $savedIds[] = $insertedId;
            }
        }

        return $savedIds;
    }

    /**
     * Load all existing picture rows for an Opening Stock Entry keyed by `id` (preserved on Edit).
     */
    public static function getExistingPicturesByIdForOpeningStock(Database $db, int $companyId, int $entryId): array
    {
        if ($companyId <= 0 || $entryId <= 0) {
            return [];
        }
        try {
            $rows = $db->fetchAll(
                "SELECT * FROM `barcode_item_pictures` WHERE `company_id` = :cid AND `opening_stock_entry_id` = :eid",
                ['cid' => $companyId, 'eid' => $entryId]
            );
            $map = [];
            foreach ($rows as $r) {
                $map[(int)$r['id']] = $r;
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fetch all unit barcodes and their mapped pictures for an Opening Stock Entry.
     */
    public static function getUnitBarcodesWithPicturesForOpeningStock(int $companyId, int $entryId): array
    {
        if ($companyId <= 0 || $entryId <= 0) {
            return [];
        }
        self::ensureSchema();
        BarcodeService::ensureLineLevelBarcodeColumns();
        $db = Database::getInstance();

        $rows = $db->fetchAll(
            "SELECT
                ib.id AS item_barcode_id,
                ib.opening_stock_entry_id,
                ib.opening_stock_item_id,
                ib.unit_seq,
                ib.item_id,
                ib.barcode,
                ib.purchase_rate,
                ib.selling_rate,
                ib.mrp,
                ib.initial_qty,
                bip.id AS picture_id,
                bip.unit_sequence,
                bip.storage_driver,
                bip.storage_ref,
                bip.original_filename,
                bip.mime_type,
                bip.file_size,
                bip.device_label
             FROM `item_barcodes` ib
             LEFT JOIN `barcode_item_pictures` bip
               ON bip.company_id = ib.company_id
              AND (bip.item_barcode_id = ib.id OR (bip.opening_stock_item_id = ib.opening_stock_item_id AND LOWER(TRIM(bip.barcode)) = LOWER(TRIM(ib.barcode))))
             WHERE ib.company_id = :cid AND ib.opening_stock_entry_id = :eid
             ORDER BY ib.opening_stock_item_id ASC, ib.unit_seq ASC, ib.id ASC",
            ['cid' => $companyId, 'eid' => $entryId]
        );
        return $rows ?: [];
    }

    /**
     * Load all existing picture rows for a Purchase Bill keyed by `id` (used before replacing lines on Edit).
     */
    public static function getExistingPicturesByIdForPurchase(Database $db, int $companyId, int $purchaseId): array
    {
        if ($companyId <= 0 || $purchaseId <= 0) {
            return [];
        }
        try {
            $rows = $db->fetchAll(
                "SELECT * FROM `barcode_item_pictures` WHERE `company_id` = :cid AND `purchase_id` = :pid",
                ['cid' => $companyId, 'pid' => $purchaseId]
            );
            $map = [];
            foreach ($rows as $r) {
                $map[(int)$r['id']] = $r;
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Delete physical offline image files whose `storage_ref` is no longer referenced after a Purchase update/delete.
     */
    public static function cleanupOrphanedOfflineFiles(int $companyId, array $oldPictureRows, array $keptStorageRefs = []): void
    {
        if (!self::isOfflineEdition() || empty($oldPictureRows)) {
            return;
        }
        $keptSet = array_flip($keptStorageRefs);
        foreach ($oldPictureRows as $row) {
            if (($row['storage_driver'] ?? '') !== self::DRIVER_OFFLINE_LOCAL) {
                continue;
            }
            $ref = (string)($row['storage_ref'] ?? '');
            if ($ref === '' || isset($keptSet[$ref])) {
                continue;
            }
            $abs = self::resolvePictureAbsolutePath($companyId, $row);
            if ($abs !== null && is_file($abs)) {
                @unlink($abs);
            }
        }
    }

    /**
     * Fetch all individual purchased units/barcodes and their mapped pictures for a Purchase Bill (optionally filtered by Item ID).
     * Used by the Purchase Item-wise Report drill-down and Purchase Edit form.
     */
    public static function getUnitBarcodesWithPictures(int $companyId, int $purchaseId, ?int $itemId = null): array
    {
        if ($companyId <= 0 || $purchaseId <= 0) {
            return [];
        }
        self::ensureSchema();
        $db = Database::getInstance();

        $sql = "SELECT
                    ib.id AS item_barcode_id,
                    ib.purchase_id,
                    ib.purchase_item_id,
                    ib.item_id,
                    ib.barcode,
                    ib.purchase_rate,
                    ib.selling_rate,
                    ib.mrp,
                    ib.initial_qty,
                    ib.created_at AS barcode_created_at,
                    pi.item_name,
                    pi.unit_name,
                    pi.quantity AS line_quantity,
                    pi.rate AS line_rate,
                    bip.id AS picture_id,
                    bip.unit_sequence,
                    bip.storage_driver,
                    bip.storage_ref,
                    bip.original_filename,
                    bip.mime_type,
                    bip.file_size,
                    bip.device_label,
                    bip.created_at AS picture_created_at
                FROM `item_barcodes` ib
                JOIN `purchase_items` pi ON pi.id = ib.purchase_item_id AND pi.company_id = ib.company_id
                LEFT JOIN `barcode_item_pictures` bip
                    ON bip.company_id = ib.company_id
                   AND bip.purchase_item_id = ib.purchase_item_id
                   AND bip.barcode = ib.barcode
                WHERE ib.company_id = :cid AND ib.purchase_id = :pid";
        $params = ['cid' => $companyId, 'pid' => $purchaseId];

        if ($itemId !== null && $itemId > 0) {
            $sql .= " AND ib.item_id = :iid";
            $params['iid'] = $itemId;
        }
        $sql .= " ORDER BY ib.purchase_item_id ASC, COALESCE(bip.unit_sequence, 999999) ASC, ib.id ASC";

        try {
            return $db->fetchAll($sql, $params);
        } catch (\Throwable $e) {
            error_log('BarcodePictureService::getUnitBarcodesWithPictures warning: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Get picture & unit-barcode counts grouped by `purchase_item_id` for the Item Purchase History report table.
     */
    public static function getStatsByPurchaseItemIds(int $companyId, array $purchaseItemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $purchaseItemIds), static fn($v) => $v > 0)));
        if ($companyId <= 0 || empty($ids)) {
            return [];
        }
        self::ensureSchema();
        $db = Database::getInstance();
        $in = implode(',', $ids);
        $stats = [];

        try {
            $bcRows = $db->fetchAll(
                "SELECT `purchase_item_id`, COUNT(*) AS unit_count
                 FROM `item_barcodes`
                 WHERE `company_id` = :cid AND `purchase_item_id` IN ({$in})
                 GROUP BY `purchase_item_id`",
                ['cid' => $companyId]
            );
            foreach ($bcRows as $r) {
                $piId = (int)$r['purchase_item_id'];
                $stats[$piId] = ['unit_count' => (int)$r['unit_count'], 'picture_count' => 0];
            }

            $picRows = $db->fetchAll(
                "SELECT `purchase_item_id`, COUNT(*) AS pic_count
                 FROM `barcode_item_pictures`
                 WHERE `company_id` = :cid AND `purchase_item_id` IN ({$in})
                 GROUP BY `purchase_item_id`",
                ['cid' => $companyId]
            );
            foreach ($picRows as $r) {
                $piId = (int)$r['purchase_item_id'];
                if (!isset($stats[$piId])) {
                    $stats[$piId] = ['unit_count' => 0, 'picture_count' => 0];
                }
                $stats[$piId]['picture_count'] = (int)$r['pic_count'];
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }
        return $stats;
    }

    /**
     * Fetch a single picture record with strict company ownership verification.
     */
    public static function getPictureById(int $companyId, int $pictureId): ?array
    {
        if ($companyId <= 0 || $pictureId <= 0) {
            return null;
        }
        self::ensureSchema();
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT bip.*,
                    COALESCE(p.purchase_number, ose.entry_number) AS purchase_number,
                    COALESCE(p.purchase_date, ose.entry_date) AS purchase_date,
                    p.vendor_name,
                    i.name AS item_name,
                    i.code AS item_code
             FROM `barcode_item_pictures` bip
             LEFT JOIN `purchases` p ON p.id = bip.purchase_id AND p.company_id = bip.company_id
             LEFT JOIN `opening_stock_entries` ose ON ose.id = bip.opening_stock_entry_id AND ose.company_id = bip.company_id
             JOIN `items` i ON i.id = bip.item_id AND i.company_id = bip.company_id
             WHERE bip.id = :id AND bip.company_id = :cid
             LIMIT 1",
            ['id' => $pictureId, 'cid' => $companyId]
        );
        return $row ?: null;
    }

    /**
     * Safely resolve the absolute local filesystem path for an Offline picture record with path-traversal guard.
     */
    public static function resolvePictureAbsolutePath(int $companyId, array $pictureRow): ?string
    {
        if ($companyId <= 0 || ($pictureRow['storage_driver'] ?? '') !== self::DRIVER_OFFLINE_LOCAL) {
            return null;
        }
        $ref = str_replace('\\', '/', trim((string)($pictureRow['storage_ref'] ?? '')));
        if ($ref === '' || str_contains($ref, '..') || str_contains($ref, "\0")) {
            return null;
        }
        // Strictly enforce company directory isolation
        $expectedPrefix = 'company_' . $companyId . '/';
        if (!str_starts_with($ref, $expectedPrefix)) {
            return null;
        }
        $fileName = substr($ref, strlen($expectedPrefix));
        if ($fileName === '' || str_contains($fileName, '/') || !preg_match('/^[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp)$/i', $fileName)) {
            return null;
        }

        // Check both current effective dir and default dir (in case admin changed configured folder after older photos were saved)
        $cfg = self::getStorageConfig($companyId);
        $candidateBases = array_unique(array_filter([
            (string)($cfg['effective_offline_dir'] ?? ''),
            (string)($cfg['default_offline_dir'] ?? ''),
        ]));

        foreach ($candidateBases as $baseDir) {
            $realBase = @realpath($baseDir);
            if ($realBase === false) {
                continue;
            }
            $candidatePath = $realBase . DIRECTORY_SEPARATOR . 'company_' . $companyId . DIRECTORY_SEPARATOR . $fileName;
            $realFile = @realpath($candidatePath);
            if ($realFile !== false && str_starts_with($realFile, $realBase . DIRECTORY_SEPARATOR) && is_file($realFile)) {
                return $realFile;
            }
        }

        return null;
    }
}
