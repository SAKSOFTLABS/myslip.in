<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\TenantPopupService;

/**
 * Super Admin Tenant Popups Controller (/sakadmin/popups)
 */
class SuperAdminPopupController extends Controller
{
    private TenantPopupService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new TenantPopupService();
    }

    public function index(): void
    {
        $popups = $this->service->getAllPopupsWithStats();
        $this->view('superadmin.popups.index', [
            'pageTitle' => 'Tenant Popups & Announcements',
            'popups' => $popups,
        ], 'superadmin');
    }

    public function create(): void
    {
        $this->view('superadmin.popups.form', [
            'pageTitle' => 'Create Tenant Popup',
            'popup' => null,
            'companies' => $this->service->getAllCompanies(),
            'pageOptions' => TenantPopupService::getAvailablePageOptions(),
            'presets' => TenantPopupService::getBuiltInPresets(),
            'badgeIcons' => TenantPopupService::getBadgeIcons(),
        ], 'superadmin');
    }

    public function edit(int $id): void
    {
        $popup = $this->service->getPopupById($id);
        if (!$popup) {
            $this->flash('danger', 'Popup not found.');
            $this->redirect('/sakadmin/popups');
            return;
        }

        $this->view('superadmin.popups.form', [
            'pageTitle' => 'Edit Tenant Popup',
            'popup' => $popup,
            'companies' => $this->service->getAllCompanies(),
            'pageOptions' => TenantPopupService::getAvailablePageOptions(),
            'presets' => TenantPopupService::getBuiltInPresets(),
            'badgeIcons' => TenantPopupService::getBadgeIcons(),
        ], 'superadmin');
    }

    public function store(): void
    {
        $this->validateCsrf();
        $this->handleSave(null);
    }

    public function update(int $id): void
    {
        $this->validateCsrf();
        $existing = $this->service->getPopupById($id);
        if (!$existing) {
            $this->flash('danger', 'Popup not found.');
            $this->redirect('/sakadmin/popups');
            return;
        }
        $this->handleSave($id, $existing);
    }

    public function toggle(int $id): void
    {
        $this->validateCsrf();
        $newState = $this->service->toggleStatus($id);
        if ($newState === null) {
            $this->flash('danger', 'Popup not found.');
        } else {
            AuditLog::log('Super Admin Toggled Popup', 'SuperAdmin', $id, ['is_active' => $newState]);
            $this->flash('success', $newState ? 'Popup activated.' : 'Popup paused.');
        }
        $this->redirect('/sakadmin/popups');
    }

    public function resetStats(int $id): void
    {
        $this->validateCsrf();
        $this->service->resetInteractions($id);
        AuditLog::log('Super Admin Reset Popup Views', 'SuperAdmin', $id);
        $this->flash('success', 'Popup view & dismissal history cleared. One-time popups will show again to eligible tenants.');
        $this->redirect('/sakadmin/popups');
    }

    public function delete(int $id): void
    {
        $this->validateCsrf();
        if ($this->service->deletePopup($id)) {
            AuditLog::log('Super Admin Deleted Popup', 'SuperAdmin', $id);
            $this->flash('success', 'Popup deleted permanently.');
        } else {
            $this->flash('danger', 'Popup not found.');
        }
        $this->redirect('/sakadmin/popups');
    }

    private function handleSave(?int $id, ?array $existing = null): void
    {
        $redirectBack = $id ? ('/sakadmin/popups/edit/' . $id) : '/sakadmin/popups/create';

        $name = trim((string)$this->request->input('name', ''));
        $titlePrefix = trim((string)$this->request->input('title_prefix', ''));
        $titleHighlight = trim((string)$this->request->input('title_highlight', ''));

        if ($name === '' || ($titlePrefix === '' && $titleHighlight === '')) {
            $this->flash('danger', 'Campaign Name and Headline are required.');
            $this->redirect($redirectBack);
            return;
        }

        $targetType = trim((string)$this->request->input('target_type', 'all'));
        if (!in_array($targetType, ['all', 'selected', 'gst', 'non_gst'], true)) {
            $targetType = 'all';
        }

        $targetCompanies = $this->request->input('target_companies', []);
        if (!is_array($targetCompanies)) {
            $targetCompanies = [];
        }
        if ($targetType === 'selected' && empty($targetCompanies)) {
            $this->flash('danger', 'Please select at least one tenant company for Selected Tenants targeting.');
            $this->redirect($redirectBack);
            return;
        }

        $displayFreq = trim((string)$this->request->input('display_frequency', 'one_time'));
        if (!in_array($displayFreq, ['one_time', 'every_refresh'], true)) {
            $displayFreq = 'one_time';
        }

        $pageScope = trim((string)$this->request->input('page_scope', 'all_pages'));
        if (!in_array($pageScope, ['all_pages', 'selected_pages'], true)) {
            $pageScope = 'all_pages';
        }

        $selectedPages = $this->request->input('selected_pages', []);
        if (!is_array($selectedPages)) {
            $selectedPages = [];
        }
        $customPagesRaw = trim((string)$this->request->input('custom_pages', ''));
        if ($customPagesRaw !== '') {
            foreach (preg_split('/[\r\n,]+/', $customPagesRaw) as $cp) {
                $cp = trim($cp);
                if ($cp !== '') {
                    $selectedPages[] = '/' . ltrim($cp, '/');
                }
            }
        }
        if ($pageScope === 'selected_pages' && empty($selectedPages)) {
            $this->flash('danger', 'Please choose at least one page when Page Scope is set to Selected Pages.');
            $this->redirect($redirectBack);
            return;
        }

        $startDate = parseDateToDb($this->request->input('start_date'));
        $endDate = parseDateToDb($this->request->input('end_date'));
        if ($startDate && $endDate && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        // Image handling (preset / upload / url / none)
        $imageType = trim((string)$this->request->input('image_type', 'preset'));
        if (!in_array($imageType, ['preset', 'upload', 'url', 'none'], true)) {
            $imageType = 'preset';
        }
        $imagePreset = trim((string)$this->request->input('image_preset', 'laptop_receipt'));
        if (!array_key_exists($imagePreset, TenantPopupService::getBuiltInPresets())) {
            $imagePreset = 'laptop_receipt';
        }
        $imagePath = $existing['image_path'] ?? '';

        if ($imageType === 'url') {
            $imagePath = trim((string)$this->request->input('image_url', ''));
        } elseif ($imageType === 'upload') {
            if (!empty($_FILES['image_file']['name']) && (int)($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $uploaded = $this->handleImageUpload($_FILES['image_file']);
                if ($uploaded === null) {
                    $this->flash('danger', 'Invalid image upload. Please upload PNG, JPG, WEBP, GIF, or SVG under 2 MB.');
                    $this->redirect($redirectBack);
                    return;
                }
                $imagePath = $uploaded;
            } elseif (empty($imagePath)) {
                $imageType = 'preset';
            }
        } elseif ($imageType === 'preset' || $imageType === 'none') {
            $imagePath = '';
        }

        $payload = [
            'name' => $name,
            'show_brand_logo' => $this->request->input('show_brand_logo') ? 1 : 0,
            'badge_text' => trim((string)$this->request->input('badge_text', '')),
            'badge_icon' => trim((string)$this->request->input('badge_icon', '')),
            'title_prefix' => $titlePrefix,
            'title_highlight' => $titleHighlight,
            'description' => trim((string)$this->request->input('description', '')),
            'image_type' => $imageType,
            'image_preset' => $imagePreset,
            'image_path' => $imagePath,
            'primary_btn_text' => trim((string)$this->request->input('primary_btn_text', '')),
            'primary_btn_url' => trim((string)$this->request->input('primary_btn_url', '')),
            'primary_btn_new_tab' => $this->request->input('primary_btn_new_tab') ? 1 : 0,
            'secondary_btn_text' => trim((string)$this->request->input('secondary_btn_text', '')),
            'target_type' => $targetType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'display_frequency' => $displayFreq,
            'page_scope' => $pageScope,
            'selected_pages_list' => $selectedPages,
            'delay_seconds' => (int)$this->request->input('delay_seconds', 2),
            'priority' => (int)$this->request->input('priority', 10),
            'is_active' => $this->request->input('is_active') ? 1 : 0,
        ];

        $savedId = $this->service->savePopup($id, $payload, $targetCompanies, Session::getUserId());
        AuditLog::log($id ? 'Super Admin Updated Popup' : 'Super Admin Created Popup', 'SuperAdmin', $savedId, ['name' => $name]);

        $this->flash('success', $id ? "Popup [{$name}] updated successfully." : "Popup [{$name}] created successfully.");
        $this->redirect('/sakadmin/popups');
    }

    private function handleImageUpload(array $file): ?string
    {
        if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
            return null;
        }
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'];
        if (!in_array($ext, $allowed, true)) {
            return null;
        }

        $publicDir = dirname(__DIR__, 2) . '/public';
        $uploadDir = $publicDir . '/uploads/popups';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $filename = 'popup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return null;
        }

        return 'uploads/popups/' . $filename;
    }
}
