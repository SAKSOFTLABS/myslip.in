<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Services\TenantPopupService;

/**
 * Tenant Popup Delivery & Interaction API
 */
class TenantPopupApiController extends Controller
{
    private TenantPopupService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new TenantPopupService();
    }

    /**
     * GET /api/popups/active?path=/dashboard
     */
    public function active(): void
    {
        if (Session::isSuperAdmin()) {
            $this->json(['success' => true, 'popup' => null]);
            return;
        }

        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();
        if (!$companyId || !$userId) {
            $this->json(['success' => true, 'popup' => null]);
            return;
        }

        $gstEnabled = (bool)Session::get('gst_enabled', true);
        $path = trim((string)$this->request->input('path', '/dashboard'));

        $popup = $this->service->getEligiblePopupForTenant($companyId, $userId, $gstEnabled, $path);
        $this->json([
            'success' => true,
            'popup' => $popup,
        ]);
    }

    /**
     * POST /api/popups/interact
     * Body: popup_id, action ('seen' | 'dismissed' | 'clicked')
     */
    public function interact(): void
    {
        if (Session::isSuperAdmin()) {
            $this->json(['success' => true]);
            return;
        }

        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();
        $popupId = (int)$this->request->input('popup_id', 0);
        $action = trim((string)$this->request->input('action', 'seen'));

        if ($popupId > 0 && $companyId && $userId && in_array($action, ['seen', 'dismissed', 'clicked'], true)) {
            $this->service->recordInteraction($popupId, $companyId, $userId, $action);
        }

        $this->json(['success' => true]);
    }
}
