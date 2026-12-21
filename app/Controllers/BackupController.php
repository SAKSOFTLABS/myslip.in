<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\BackupEngine;
use App\Services\BarcodeLicenseService;

class BackupController extends Controller
{
    public function index(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $recentBackups = $companyId > 0 ? BackupEngine::listRecentBackups($companyId, 15) : [];

        $this->view('settings.backup', [
            'pageTitle' => 'Database Backup & Restore',
            'recentBackups' => $recentBackups,
            'isOfflineEdition' => BarcodeLicenseService::isOfflineEdition(),
        ]);
    }

    public function download(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        if ($companyId <= 0) {
            $this->flash('danger', 'No active company selected.');
            $this->redirect('/settings/backup');
            return;
        }

        try {
            $backup = BackupEngine::createPortableBackup($companyId, $userId);
            $filePath = $backup['file_path'];
            $fileName = $backup['file_name'];

            if (!is_file($filePath) || !is_readable($filePath)) {
                throw new \RuntimeException('Backup file could not be read for download.');
            }

            AuditLog::log('Portable Backup Downloaded', 'Backup', $companyId, [
                'file_name' => $fileName,
                'total_rows' => $backup['total_rows'],
                'source_edition' => $backup['source_edition'],
            ]);

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            readfile($filePath);
            exit;
        } catch (\Throwable $e) {
            $this->flash('danger', 'Backup download failed: ' . $e->getMessage());
            $this->redirect('/settings/backup');
        }
    }

    public function restore(): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        if ($companyId <= 0) {
            $this->flash('danger', 'No active company selected.');
            $this->redirect('/settings/backup');
            return;
        }

        if (empty($_FILES['backup_file']) || !isset($_FILES['backup_file']['error'])) {
            $this->flash('danger', 'Please select a valid MYSLIP backup file (.json).');
            $this->redirect('/settings/backup');
            return;
        }

        $uploadErr = (int)$_FILES['backup_file']['error'];
        if ($uploadErr !== UPLOAD_ERR_OK) {
            $errMsg = match ($uploadErr) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded backup file exceeds server upload size limit.',
                UPLOAD_ERR_PARTIAL => 'Backup file was only partially uploaded. Please try again.',
                UPLOAD_ERR_NO_FILE => 'Please choose a backup file (.json) to restore.',
                default => 'File upload failed (error code ' . $uploadErr . ').',
            };
            $this->flash('danger', $errMsg);
            $this->redirect('/settings/backup');
            return;
        }

        $tmpPath = (string)($_FILES['backup_file']['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            $this->flash('danger', 'Invalid uploaded backup file.');
            $this->redirect('/settings/backup');
            return;
        }

        $rawContent = @file_get_contents($tmpPath);
        if ($rawContent === false || $rawContent === '') {
            $this->flash('danger', 'Failed to read uploaded backup file (file is empty).');
            $this->redirect('/settings/backup');
            return;
        }

        try {
            $summary = BackupEngine::restoreBackup($companyId, $rawContent, $userId);
            $counts = $summary['counts'] ?? [];
            $fyName = (string)($summary['active_fy']['fy_name'] ?? '');

            $parts = [];
            if (!empty($counts['items'])) $parts[] = (int)$counts['items'] . ' Items';
            if (!empty($counts['customers'])) $parts[] = (int)$counts['customers'] . ' Customers';
            if (!empty($counts['vendors'])) $parts[] = (int)$counts['vendors'] . ' Vendors';
            if (!empty($counts['accounts'])) $parts[] = (int)$counts['accounts'] . ' Accounts';
            if (!empty($counts['sales'])) $parts[] = (int)$counts['sales'] . ' Sales';
            if (!empty($counts['purchases'])) $parts[] = (int)$counts['purchases'] . ' Purchases';
            if (!empty($counts['receipts'])) $parts[] = (int)$counts['receipts'] . ' Receipts';
            if (!empty($counts['payments'])) $parts[] = (int)$counts['payments'] . ' Payments';
            if (!empty($counts['journals'])) $parts[] = (int)$counts['journals'] . ' Journals';
            if (!empty($counts['ledger_entries'])) $parts[] = (int)$counts['ledger_entries'] . ' Ledger Entries';
            if (!empty($counts['stock_movements'])) $parts[] = (int)$counts['stock_movements'] . ' Stock Movements';
            if (!empty($counts['company_settings'])) $parts[] = (int)$counts['company_settings'] . ' Global Settings';
            if (!empty($counts['pre_orders'])) $parts[] = (int)$counts['pre_orders'] . ' Pre-Orders';

            AuditLog::log('Portable Backup Restored', 'Backup', $companyId, [
                'total_rows' => (int)($summary['total_rows'] ?? 0),
                'financial_year' => $fyName,
            ]);

            $detailText = !empty($parts)
                ? ('Restored: ' . implode(', ', $parts) . ($fyName !== '' ? " (Active FY: {$fyName})" : '') . '.')
                : ('Restored ' . (int)($summary['total_rows'] ?? 0) . ' records successfully.');

            $this->flash('success', 'Company database restored successfully! ' . $detailText);
        } catch (\Throwable $e) {
            error_log('BackupController::restore failed: ' . $e->getMessage());
            $this->flash('danger', 'Restore failed: ' . $e->getMessage());
        }

        $this->redirect('/settings/backup');
    }
}
