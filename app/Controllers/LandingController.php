<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\BillDesignSetting;
use App\Models\Plan;
use App\Models\SubscriptionPaymentSetting;

class LandingController extends Controller
{
    private function resolveSupportWhatsapp(): string
    {
        $whatsappNumber = '';
        try {
            $paySettings = (new SubscriptionPaymentSetting())->getSettings();
            $whatsappNumber = preg_replace('/[^0-9]/', '', (string)($paySettings['support_whatsapp'] ?? ''));
        } catch (\Throwable $e) {
            // Optional table
        }
        if ($whatsappNumber === '') {
            try {
                $bdSettings = (new BillDesignSetting())->getSettings();
                $whatsappNumber = preg_replace('/[^0-9]/', '', (string)($bdSettings['whatsapp_number'] ?? ''));
            } catch (\Throwable $e) {
                // Optional table
            }
        }
        if (strlen($whatsappNumber) === 10) {
            $whatsappNumber = '91' . $whatsappNumber;
        }
        return $whatsappNumber;
    }

    /**
     * Find the latest Offline Edition full installer (.exe) in public/downloads or public/updates
     */
    private function findOfflineInstallerFile(): ?string
    {
        $root = dirname(__DIR__, 2);
        $directCandidates = [
            $root . '/public/downloads/MYSLIP-Studio-Setup-x64.exe',
            $root . '/public/updates/MYSLIP-Studio-Setup-x64.exe',
            $root . '/public/downloads/Myslip-Electron-Setup-x64.exe',
            $root . '/public/updates/Myslip-Electron-Setup-x64.exe',
        ];
        foreach ($directCandidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        $patterns = [
            $root . '/public/downloads/MYSLIP-Studio-Setup-*.exe',
            $root . '/public/updates/MYSLIP-Studio-Setup-*.exe',
            $root . '/public/downloads/Myslip-Electron-Setup-*.exe',
            $root . '/public/downloads/MYSLIP-Offline-Setup-*.exe',
            $root . '/public/updates/Myslip-Electron-Setup-*.exe',
            $root . '/public/updates/MYSLIP-Offline-Setup-*.exe',
        ];
        $matches = [];
        foreach ($patterns as $pattern) {
            $found = glob($pattern);
            if (is_array($found)) {
                foreach ($found as $f) {
                    if (is_file($f)) {
                        $matches[] = $f;
                    }
                }
            }
        }
        if (empty($matches)) {
            return null;
        }
        usort($matches, static fn(string $a, string $b) => filemtime($b) <=> filemtime($a));
        return $matches[0];
    }

    /**
     * Read offline update manifest (public/updates/offline-latest.json)
     */
    private function readOfflineManifest(): array
    {
        $manifestPath = dirname(__DIR__, 2) . '/public/updates/offline-latest.json';
        if (!is_file($manifestPath)) {
            return [];
        }
        $raw = ltrim((string)@file_get_contents($manifestPath), "\xEF\xBB\xBF");
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Find latest lightweight offline patch ZIP in public/updates/
     */
    private function findOfflinePatchFile(): ?string
    {
        $updatesDir = dirname(__DIR__, 2) . '/public/updates';
        $manifest = $this->readOfflineManifest();
        if (!empty($manifest['patch_url'])) {
            $name = basename((string)parse_url((string)$manifest['patch_url'], PHP_URL_PATH));
            $candidate = $updatesDir . '/' . $name;
            if ($name !== '' && is_file($candidate)) {
                return $candidate;
            }
        }
        $zips = glob($updatesDir . '/myslip-app-patch-*.zip') ?: [];
        if (empty($zips)) {
            return null;
        }
        usort($zips, static fn(string $a, string $b) => filemtime($b) <=> filemtime($a));
        return $zips[0];
    }

    private function streamBinaryFile(string $filePath, string $contentType, ?string $downloadName = null): void
    {
        $filename = $downloadName ?: basename($filePath);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        @set_time_limit(0);
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filePath));
        $fp = fopen($filePath, 'rb');
        if ($fp !== false) {
            while (!feof($fp)) {
                echo fread($fp, 1048576);
                flush();
            }
            fclose($fp);
        }
        exit;
    }

    public function index(): void
    {
        $planModel = new Plan();
        $plans = $planModel->all(['status' => 'active'], 'price ASC');

        $this->view('landing.index', [
            'plans' => $plans,
            'supportWhatsapp' => $this->resolveSupportWhatsapp(),
        ], 'landing');
    }

    /**
     * Dedicated Download Center Page (/downloads) — Cloud & Offline Windows Installers
     */
    public function downloads(): void
    {
        $root = dirname(__DIR__, 2);
        $cloudExePath = is_file($root . '/public/downloads/MySlip-Setup.exe')
            ? $root . '/public/downloads/MySlip-Setup.exe'
            : (is_file($root . '/public/downloads/MySlip.exe') ? $root . '/public/downloads/MySlip.exe' : null);
        $cloudZipPath = is_file($root . '/public/downloads/MySlip-Windows-App.zip')
            ? $root . '/public/downloads/MySlip-Windows-App.zip'
            : null;

        $offlineExePath = $this->findOfflineInstallerFile();
        $manifest = $this->readOfflineManifest();
        $offlineExternalUrl = trim((string)env('OFFLINE_INSTALLER_URL', (string)($manifest['installer_url'] ?? '')));
        $offlinePatchPath = $this->findOfflinePatchFile();

        $this->view('landing.downloads', [
            'pageTitle' => 'Download Center — Cloud & Offline Windows Installers',
            'supportWhatsapp' => $this->resolveSupportWhatsapp(),
            'cloudExe' => [
                'available' => $cloudExePath !== null,
                'filename' => $cloudExePath ? basename($cloudExePath) : 'MySlip-Setup.exe',
                'size_bytes' => $cloudExePath ? (int)filesize($cloudExePath) : 0,
                'updated_at' => $cloudExePath ? date('d M Y', (int)filemtime($cloudExePath)) : '',
            ],
            'cloudZip' => [
                'available' => $cloudZipPath !== null,
                'filename' => $cloudZipPath ? basename($cloudZipPath) : 'MySlip-Windows-App.zip',
                'size_bytes' => $cloudZipPath ? (int)filesize($cloudZipPath) : 0,
            ],
            'offlineExe' => [
                'available' => ($offlineExePath !== null || $offlineExternalUrl !== ''),
                'is_external' => ($offlineExePath === null && $offlineExternalUrl !== ''),
                'external_url' => $offlineExternalUrl,
                'filename' => $offlineExePath ? basename($offlineExePath) : 'MYSLIP-Studio-Setup-x64.exe',
                'size_bytes' => $offlineExePath ? (int)filesize($offlineExePath) : (int)($manifest['installer_size_bytes'] ?? 0),
                'updated_at' => $offlineExePath ? date('d M Y', (int)filemtime($offlineExePath)) : ($manifest['released_at'] ?? ''),
                'version' => (string)($manifest['version'] ?? '1.12.0'),
                'display_version' => (string)($manifest['display_version'] ?? ('V' . ltrim((string)($manifest['version'] ?? '1.12.0'), 'vV'))),
            ],
            'offlinePatch' => [
                'available' => $offlinePatchPath !== null,
                'filename' => $offlinePatchPath ? basename($offlinePatchPath) : '',
                'size_bytes' => $offlinePatchPath ? (int)filesize($offlinePatchPath) : (int)($manifest['patch_size_bytes'] ?? 0),
                'version' => (string)($manifest['version'] ?? '1.0.0'),
                'released_at' => (string)($manifest['released_at'] ?? ''),
                'sha256' => (string)($manifest['patch_sha256'] ?? $manifest['sha256'] ?? ''),
                'release_notes' => is_array($manifest['release_notes'] ?? null) ? $manifest['release_notes'] : [],
            ],
        ], 'landing');
    }

    /**
     * Direct download of Cloud Windows desktop setup installer (.exe)
     */
    public function downloadApp(): void
    {
        $baseDir = dirname(__DIR__, 2) . '/public/downloads';
        $setupPath = $baseDir . '/MySlip-Setup.exe';
        $exePath = file_exists($setupPath) ? $setupPath : $baseDir . '/MySlip.exe';

        if (!file_exists($exePath)) {
            http_response_code(404);
            die("Cloud Windows desktop installer file not found.");
        }

        $this->streamBinaryFile($exePath, 'application/vnd.microsoft.portable-executable');
    }

    /**
     * Direct download of Cloud Windows desktop ZIP package
     */
    public function downloadZip(): void
    {
        $zipPath = dirname(__DIR__, 2) . '/public/downloads/MySlip-Windows-App.zip';
        if (!file_exists($zipPath)) {
            http_response_code(404);
            die("Cloud Windows ZIP package not found.");
        }

        $this->streamBinaryFile($zipPath, 'application/zip', 'MySlip-Windows-App.zip');
    }

    /**
     * Direct download of Offline Edition (Myslip - Electron) Windows full setup installer (.exe)
     */
    public function downloadOfflineSetup(): void
    {
        $offlineExe = $this->findOfflineInstallerFile();
        if ($offlineExe !== null) {
            $root = dirname(__DIR__, 2);
            $downloadsDir = realpath($root . '/public/downloads');
            $updatesDir = realpath($root . '/public/updates');
            $resolvedExe = realpath($offlineExe);
            $baseName = basename($offlineExe);

            // Redirect to Apache static file URL for large (~250 MB) EXEs to enable native resume & prevent PHP timeouts
            if ($resolvedExe && $downloadsDir && str_starts_with($resolvedExe, $downloadsDir)) {
                header('Location: ' . url('/downloads/' . rawurlencode($baseName)), true, 302);
                exit;
            }
            if ($resolvedExe && $updatesDir && str_starts_with($resolvedExe, $updatesDir)) {
                header('Location: ' . url('/updates/' . rawurlencode($baseName)), true, 302);
                exit;
            }

            $this->streamBinaryFile($offlineExe, 'application/vnd.microsoft.portable-executable');
        }

        $manifest = $this->readOfflineManifest();
        $externalUrl = trim((string)env('OFFLINE_INSTALLER_URL', (string)($manifest['installer_url'] ?? '')));
        if ($externalUrl !== '') {
            header('Location: ' . $externalUrl, true, 302);
            exit;
        }

        http_response_code(404);
        die("Offline installer (MYSLIP-Studio-Setup-x64.exe) is not yet uploaded to public/downloads/. Please upload it via cPanel/FTP or configure OFFLINE_INSTALLER_URL.");
    }

    /**
     * Direct download of latest Offline Edition lightweight USB patch (.zip)
     */
    public function downloadOfflinePatch(): void
    {
        $patchPath = $this->findOfflinePatchFile();
        if ($patchPath === null) {
            http_response_code(404);
            die("Offline USB patch package not found.");
        }

        $this->streamBinaryFile($patchPath, 'application/zip');
    }
}
