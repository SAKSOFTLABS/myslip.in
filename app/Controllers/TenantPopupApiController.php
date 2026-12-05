<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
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
        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();
        if (!$companyId || !$userId) {
            $this->json(['success' => true, 'popup' => null]);
            return;
        }

        // Read live gst_enabled directly from companies table to stay 100% accurate
        $db = Database::getInstance();
        $compGst = $db->fetchValue("SELECT gst_enabled FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $gstEnabled = ($compGst !== false && $compGst !== null)
            ? ((int)$compGst === 1)
            : (bool)Session::get('gst_enabled', true);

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
