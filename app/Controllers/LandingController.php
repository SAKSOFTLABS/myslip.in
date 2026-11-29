<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\Plan;

class LandingController extends Controller
{
    public function index(): void
    {
        $planModel = new Plan();
        $plans = $planModel->all(['status' => 'active'], 'price ASC');

        $this->view('landing.index', [
            'plans' => $plans
        ], 'landing');
    }

    /**
     * Direct download of Windows desktop setup installer (.exe)
     */
    public function downloadApp(): void
    {
        $baseDir = dirname(__DIR__, 2) . '/public/downloads';
        $setupPath = $baseDir . '/MySlip-Setup.exe';
        $exePath = file_exists($setupPath) ? $setupPath : $baseDir . '/MySlip.exe';

        if (!file_exists($exePath)) {
            http_response_code(404);
            die("Desktop application installer file not found.");
        }

        $filename = basename($exePath);

        header('Content-Description: File Transfer');
        header('Content-Type: application/vnd.microsoft.portable-executable');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($exePath));
        readfile($exePath);
        exit;
    }

    /**
     * Direct download of Windows desktop ZIP package
     */
    public function downloadZip(): void
    {
        $zipPath = dirname(__DIR__, 2) . '/public/downloads/MySlip-Windows-App.zip';
        if (!file_exists($zipPath)) {
            http_response_code(404);
            die("ZIP package not found.");
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="MySlip-Windows-App.zip"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        exit;
    }
}
