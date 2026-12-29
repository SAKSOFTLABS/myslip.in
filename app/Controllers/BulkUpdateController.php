<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Core\Session;
use App\Services\BulkItemImportService;
use App\Services\ExcelSpreadsheetService;
use RuntimeException;

/**
 * MYSLIP.IN — Settings -> Bulk Updations Controller (Cloud & Offline Shared)
 */
class BulkUpdateController extends Controller
{
    private function getTempDir(): string
    {
        $candidates = [];

        // 1. Prefer Offline/Deployment writable data_dir (e.g. C:\ProgramData\MYSLIP\tmp_imports)
        //    so Program Files read-only installations never fail on write.
        if (class_exists('\App\Core\DeploymentContainer')) {
            try {
                $dataDir = trim((string)\App\Core\DeploymentContainer::config('paths.data_dir', ''));
                if ($dataDir !== '') {
                    $candidates[] = rtrim($dataDir, "\\/") . DIRECTORY_SEPARATOR . 'tmp_imports';
                }
            } catch (\Throwable $e) {
                // ignore and continue to fallbacks
            }
        }
        $envDataDir = trim((string)env('MYSLIP_DATA_DIR', ''));
        if ($envDataDir !== '') {
            $candidates[] = rtrim($envDataDir, "\\/") . DIRECTORY_SEPARATOR . 'tmp_imports';
        }

        // 2. Cloud / standard project storage directory
        $candidates[] = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'tmp_imports';

        // 3. Guaranteed writable OS temp directory fallback
        $candidates[] = rtrim(sys_get_temp_dir(), "\\/") . DIRECTORY_SEPARATOR . 'myslip_tmp_imports';

        $dir = '';
        foreach (array_unique($candidates) as $candidate) {
            if (!is_dir($candidate)) {
                @mkdir($candidate, 0775, true);
            }
            if (!is_dir($candidate)) {
                continue;
            }
            // Verify real write capability (Windows ACLs on Program Files can fool is_writable())
            $probe = $candidate . DIRECTORY_SEPARATOR . '.write_test_' . getmypid();
            if (@file_put_contents($probe, '1') !== false) {
                @unlink($probe);
                $dir = $candidate;
                break;
            }
        }

        if ($dir === '') {
            throw new RuntimeException('No writable temporary directory available for item import.');
        }

        // Opportunistically clean temp import batches older than 2 hours
        $cutoff = time() - 7200;
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'imp_*.json') ?: [] as $f) {
            if (@filemtime($f) < $cutoff) {
                @unlink($f);
            }
        }
        return $dir;
    }

    private function resolveBatchPath(int $companyId, string $token): string
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $token)) {
            throw new RuntimeException('Invalid or expired upload session token. Please re-upload your Excel file.');
        }
        return $this->getTempDir() . DIRECTORY_SEPARATOR . "imp_{$companyId}_{$token}.json";
    }

    /**
     * GET /settings/bulk-updations/import-items
     */
    public function importItems(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $db = Database::getInstance();

        $units = $db->fetchAll(
            "SELECT `id`, `name`, `short_name` FROM `units` WHERE (`company_id` IS NULL OR `company_id` = :cid) AND `status` = 'active' ORDER BY `short_name` ASC",
            ['cid' => $companyId]
        );
        $groups = $db->fetchAll(
            "SELECT `id`, `name` FROM `item_groups` WHERE `company_id` = :cid AND `status` = 'active' ORDER BY `name` ASC",
            ['cid' => $companyId]
        );

        $this->view('settings.bulk_updations.import_items', [
            'pageTitle' => 'Import Items — Bulk Updations',
            'targetFields' => BulkItemImportService::getTargetFields(),
            'units' => $units,
            'groups' => $groups,
            'gstEnabled' => (bool)Session::get('gst_enabled', true),
        ]);
    }

    /**
     * GET /settings/bulk-updations/import-items/template — Download ready-to-fill .xlsx Excel Template
     */
    public function downloadItemTemplate(): void
    {
        try {
            $tpl = BulkItemImportService::getTemplateDefinition();
            $xlsxBytes = ExcelSpreadsheetService::generateXlsxBinary($tpl['headers'], $tpl['rows'], 'Import Items');

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $fileName = 'myslip_import_items_template.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Content-Length: ' . strlen($xlsxBytes));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $xlsxBytes;
            exit;
        } catch (\Throwable $e) {
            $this->flash('danger', 'Unable to generate Excel template: ' . $e->getMessage());
            $this->redirect('/settings/bulk-updations/import-items');
        }
    }

    /**
     * POST /settings/bulk-updations/import-items/upload — Parse Excel (.xlsx/.xls/.csv) and return columns + auto-mapping
     */
    public function uploadItemFile(): void
    {
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        if (empty($_FILES['excel_file']) || !isset($_FILES['excel_file']['error'])) {
            $this->jsonError('Please choose an Excel file (.xlsx or .xls) to upload.', [], 422);
            return;
        }

        $uploadErr = (int)$_FILES['excel_file']['error'];
        if ($uploadErr !== UPLOAD_ERR_OK) {
            $msg = match ($uploadErr) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds maximum allowed size.',
                UPLOAD_ERR_NO_FILE => 'Please select an Excel file (.xlsx or .xls).',
                default => 'File upload failed (error code ' . $uploadErr . ').',
            };
            $this->jsonError($msg, [], 422);
            return;
        }

        $tmpPath = (string)($_FILES['excel_file']['tmp_name'] ?? '');
        $origName = (string)($_FILES['excel_file']['name'] ?? 'upload.xlsx');
        $fileSize = (int)($_FILES['excel_file']['size'] ?? 0);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            $this->jsonError('Unsupported file type. Please upload an Excel (.xlsx or .xls) file.', [], 422);
            return;
        }
        if ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
            $this->jsonError('Excel file size must be between 1 byte and 10 MB.', [], 422);
            return;
        }

        try {
            $parsed = ExcelSpreadsheetService::parseFile($tmpPath, $origName);
            if ($parsed['total_rows'] === 0) {
                $this->jsonError('The Excel file contains headers only and no item rows to import.', [], 422);
                return;
            }
            if ($parsed['total_rows'] > BulkItemImportService::MAX_IMPORT_ROWS) {
                $this->jsonError('Maximum ' . BulkItemImportService::MAX_IMPORT_ROWS . ' rows are allowed per import batch. Please split large files.', [], 422);
                return;
            }

            $token = bin2hex(random_bytes(12));
            $batchPath = $this->resolveBatchPath($companyId, $token);
            $batchData = [
                'company_id' => $companyId,
                'original_name' => $origName,
                'format' => $parsed['format'],
                'headers' => $parsed['headers'],
                'rows' => $parsed['rows'],
                'created_at' => time(),
            ];
            if (@file_put_contents($batchPath, json_encode($batchData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
                throw new RuntimeException('Failed to store temporary upload batch on server.');
            }

            $autoMap = BulkItemImportService::autoMapColumns($parsed['headers']);
            $sampleRows = array_slice($parsed['rows'], 0, 5);

            $this->jsonSuccess('Excel file parsed successfully.', [
                'batch_token' => $token,
                'file_name' => $origName,
                'format' => strtoupper($parsed['format']),
                'total_rows' => $parsed['total_rows'],
                'headers' => $parsed['headers'],
                'sample_rows' => $sampleRows,
                'auto_mapping' => $autoMap,
            ]);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    /**
     * POST /settings/bulk-updations/import-items/preview — Validate mapped columns & return row-by-row preview
     */
    public function previewItemImport(): void
    {
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $token = trim((string)$this->request->input('batch_token', ''));
        $rawMap = $this->request->input('mapping', []);
        if (is_string($rawMap)) {
            $rawMap = json_decode($rawMap, true) ?: [];
        }
        if (!is_array($rawMap)) {
            $rawMap = [];
        }
        $autoCreateGroups = !empty($this->request->input('auto_create_groups'));

        try {
            $batchPath = $this->resolveBatchPath($companyId, $token);
            if (!is_file($batchPath)) {
                throw new RuntimeException('Upload session expired. Please re-upload your Excel file.');
            }
            $batch = json_decode((string)file_get_contents($batchPath), true);
            if (!is_array($batch) || (int)($batch['company_id'] ?? 0) !== $companyId) {
                throw new RuntimeException('Upload batch does not belong to the active company.');
            }

            $result = BulkItemImportService::validateMappedRows(
                $companyId,
                $batch['rows'] ?? [],
                $rawMap,
                ['auto_create_groups' => $autoCreateGroups]
            );

            $this->jsonSuccess('Validation preview ready.', $result);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    /**
     * POST /settings/bulk-updations/import-items/confirm — Commit validated items to existing Item Master
     */
    public function confirmItemImport(): void
    {
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $token = trim((string)$this->request->input('batch_token', ''));
        $rawMap = $this->request->input('mapping', []);
        if (is_string($rawMap)) {
            $rawMap = json_decode($rawMap, true) ?: [];
        }
        if (!is_array($rawMap)) {
            $rawMap = [];
        }
        $autoCreateGroups = !empty($this->request->input('auto_create_groups'));

        try {
            $batchPath = $this->resolveBatchPath($companyId, $token);
            if (!is_file($batchPath)) {
                throw new RuntimeException('Upload session expired or already imported. Please upload a new Excel file.');
            }
            $batch = json_decode((string)file_get_contents($batchPath), true);
            if (!is_array($batch) || (int)($batch['company_id'] ?? 0) !== $companyId) {
                throw new RuntimeException('Upload batch does not belong to the active company.');
            }

            $result = BulkItemImportService::executeImport(
                $companyId,
                $fyId,
                $userId,
                $batch['rows'] ?? [],
                $rawMap,
                ['auto_create_groups' => $autoCreateGroups]
            );

            // Clean up temp batch immediately after import
            @unlink($batchPath);

            $msg = "Import complete: {$result['imported_count']} item(s) imported successfully";
            if ($result['total_skipped_or_failed'] > 0) {
                $msg .= ", {$result['total_skipped_or_failed']} skipped/failed";
            }
            $msg .= '.';

            $this->jsonSuccess($msg, $result);
        } catch (\Throwable $e) {
            $this->jsonError('Import failed: ' . $e->getMessage(), [], 422);
        }
    }
}
