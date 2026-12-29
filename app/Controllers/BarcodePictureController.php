<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Security;
use App\Services\BarcodePictureService;
use InvalidArgumentException;
use Throwable;

/**
 * Authenticated, Company-Isolated Controller for Barcode-wise Item Pictures.
 *
 * - Offline Standalone & LAN Server: stages validated uploads, streams stored images via
 *   controlled authenticated endpoints (never exposing raw local filesystem paths).
 * - Cloud Edition: returns picture metadata (`storage_driver`, `storage_ref`, `device_label`)
 *   so the browser loads the actual image binary from its local OPFS / File System Access API / IndexedDB storage.
 */
class BarcodePictureController extends Controller
{
    /**
     * POST /api/barcode-pictures/stage
     * Stage a captured/uploaded image on the Offline server prior to Purchase Bill submission.
     */
    public function stageUpload(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }
        if (!BarcodePictureService::isEnabled($companyId)) {
            $this->jsonError('Enable Item Picture Against Barcode is turned OFF in Global Settings.', [], 403);
            return;
        }
        if (!BarcodePictureService::isOfflineEdition()) {
            $this->jsonError('Cloud Edition saves photos strictly in local browser storage rather than uploading to the cloud server.', [], 400);
            return;
        }

        if (empty($_FILES['picture']) || !is_array($_FILES['picture'])) {
            $this->jsonError('No picture file received.', [], 422);
            return;
        }

        $barcode = trim((string)$this->request->input('barcode', ''));

        try {
            $staged = BarcodePictureService::stageOfflineUpload($companyId, $userId, $_FILES['picture'], $barcode);
            $staged['preview_url'] = url('/api/barcode-pictures/stage-preview/' . rawurlencode($staged['stage_token']));
            $this->jsonSuccess('Picture captured and staged.', $staged);
        } catch (InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (Throwable $e) {
            error_log('BarcodePictureController::stageUpload error: ' . $e->getMessage());
            $this->jsonError('Failed to save picture to local storage: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * POST /api/barcode-pictures/discard-stage
     * Delete a staged temporary image if the user retakes or removes it before saving the Purchase Bill.
     */
    public function discardStage(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid security token.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        $stageToken = trim((string)$this->request->input('stage_token', ''));
        if ($companyId <= 0 || $stageToken === '') {
            $this->jsonSuccess('Nothing to discard.');
            return;
        }

        BarcodePictureService::discardStagedUpload($companyId, $stageToken);
        $this->jsonSuccess('Staged picture removed.');
    }

    /**
     * GET /api/barcode-pictures/stage-preview/{token}
     * Stream a staged image preview strictly for the active company.
     */
    public function stagePreview(string $token): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0 || !BarcodePictureService::isOfflineEdition()) {
            http_response_code(404);
            exit;
        }

        $resolved = BarcodePictureService::resolveStagedFile($companyId, $token);
        if (!$resolved || !is_file($resolved['path'])) {
            http_response_code(404);
            exit;
        }

        $this->streamImageFile($resolved['path'], $resolved['mime_type'], false);
    }

    /**
     * GET /api/barcode-pictures/{id}/meta
     * Return authenticated, company-scoped picture metadata for the View Picture modal.
     */
    public function meta(int $id): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('Unauthorized.', [], 403);
            return;
        }

        $pic = BarcodePictureService::getPictureById($companyId, $id);
        if (!$pic) {
            $this->jsonError('Picture not found or unauthorized access.', [], 404);
            return;
        }

        $isOfflineImg = ($pic['storage_driver'] === BarcodePictureService::DRIVER_OFFLINE_LOCAL);
        $fileExists = $isOfflineImg ? (BarcodePictureService::resolvePictureAbsolutePath($companyId, $pic) !== null) : null;

        $this->jsonSuccess('Picture metadata loaded.', [
            'id'                => (int)$pic['id'],
            'purchase_id'       => (int)$pic['purchase_id'],
            'purchase_item_id'  => (int)$pic['purchase_item_id'],
            'item_id'           => (int)$pic['item_id'],
            'item_name'         => (string)$pic['item_name'],
            'item_code'         => (string)($pic['item_code'] ?? ''),
            'purchase_number'   => (string)$pic['purchase_number'],
            'purchase_date'     => (string)$pic['purchase_date'],
            'vendor_name'       => (string)$pic['vendor_name'],
            'barcode'           => (string)$pic['barcode'],
            'unit_sequence'     => (int)$pic['unit_sequence'],
            'storage_driver'    => (string)$pic['storage_driver'],
            'storage_ref'       => $isOfflineImg ? null : (string)$pic['storage_ref'],
            'original_filename' => (string)($pic['original_filename'] ?? ''),
            'mime_type'         => (string)$pic['mime_type'],
            'file_size'         => (int)$pic['file_size'],
            'device_label'      => (string)($pic['device_label'] ?? ''),
            'created_at'        => (string)$pic['created_at'],
            'image_url'         => $isOfflineImg ? url('/api/barcode-pictures/' . (int)$pic['id'] . '/image') : null,
            'file_exists'       => $fileExists,
        ]);
    }

    /**
     * GET /api/barcode-pictures/{id}/image
     * Stream an Offline/LAN stored barcode item photograph with strict company isolation.
     */
    public function image(int $id): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            http_response_code(403);
            exit;
        }

        $pic = BarcodePictureService::getPictureById($companyId, $id);
        if (!$pic || ($pic['storage_driver'] ?? '') !== BarcodePictureService::DRIVER_OFFLINE_LOCAL) {
            http_response_code(404);
            exit;
        }

        $absPath = BarcodePictureService::resolvePictureAbsolutePath($companyId, $pic);
        if ($absPath === null || !is_file($absPath)) {
            http_response_code(404);
            exit;
        }

        $mime = (string)($pic['mime_type'] ?? 'image/jpeg');
        if (!isset(BarcodePictureService::ALLOWED_MIME_EXT[$mime])) {
            $mime = 'image/jpeg';
        }
        $this->streamImageFile($absPath, $mime, true);
    }

    private function streamImageFile(string $absPath, string $mimeType, bool $cacheable): void
    {
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . (string)@filesize($absPath));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="barcode-item.' . (BarcodePictureService::ALLOWED_MIME_EXT[$mimeType] ?? 'jpg') . '"');
        if ($cacheable) {
            header('Cache-Control: private, max-age=3600');
        } else {
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        readfile($absPath);
        exit;
    }
}
