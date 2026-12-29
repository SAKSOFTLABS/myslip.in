<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Security;
use App\Models\Customer;
use App\Models\Item;
use App\Services\DeliveryStatusService;
use App\Services\PermissionService;
use InvalidArgumentException;
use Throwable;

/**
 * Operational Delivery Status Update Controller
 * Tracks delivery progress separately for Completed Sales and Pre-Orders.
 */
class DeliveryStatusController extends Controller
{
    private function assertFeatureEnabled(int $companyId, bool $isJson = false): bool
    {
        if (!DeliveryStatusService::isEnabled($companyId)) {
            $msg = 'Delivery Status Update is disabled in Global Settings.';
            if ($isJson) {
                $this->jsonError($msg, [], 403);
            } else {
                $this->flash('warning', $msg);
                $this->redirect('/dashboard');
            }
            return false;
        }
        return true;
    }

    /**
     * GET /delivery-status
     */
    public function index(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $fyId      = (int)(Session::getFinancialYearId() ?? 0);

        if (!$this->assertFeatureEnabled($companyId, false)) {
            return;
        }

        DeliveryStatusService::ensureSchemaAndPermissions();

        $activeTab = strtolower(trim((string)$this->request->input('tab', 'sales')));
        if (!in_array($activeTab, ['sales', 'pre_orders'], true)) {
            $activeTab = 'sales';
        }

        $restrictions = PermissionService::getRestrictions();
        $isOwnOnly = ($restrictions['record_scope'] ?? 'all') === 'own';
        $allowedCustIds = $restrictions['allowed_customer_ids'] ?? [];
        $currentUserId = (int)(Session::getUserId() ?? 0);

        // Separate Completed Sales filters
        $salesFilters = [
            'from_date'            => parseDateToDb($this->request->input('s_from_date')) ?: '',
            'to_date'              => parseDateToDb($this->request->input('s_to_date')) ?: '',
            'customer_id'          => (int)$this->request->input('s_customer_id', 0),
            'item_id'              => (int)$this->request->input('s_item_id', 0),
            'delivery_status'      => strtolower(trim((string)$this->request->input('s_status', 'all'))),
            'search'               => trim((string)$this->request->input('s_search', '')),
            'created_by'           => $isOwnOnly ? $currentUserId : 0,
            'allowed_customer_ids' => $allowedCustIds,
        ];
        if (!in_array($salesFilters['delivery_status'], ['all', 'pending', 'delivered', 'cancelled'], true)) {
            $salesFilters['delivery_status'] = 'all';
        }

        // Separate Pre-Orders filters
        $preOrderFilters = [
            'from_date'            => parseDateToDb($this->request->input('p_from_date')) ?: '',
            'to_date'              => parseDateToDb($this->request->input('p_to_date')) ?: '',
            'expected_from_date'   => parseDateToDb($this->request->input('p_exp_from')) ?: '',
            'expected_to_date'     => parseDateToDb($this->request->input('p_exp_to')) ?: '',
            'customer_id'          => (int)$this->request->input('p_customer_id', 0),
            'item_id'              => (int)$this->request->input('p_item_id', 0),
            'delivery_status'      => strtolower(trim((string)$this->request->input('p_status', 'all'))),
            'search'               => trim((string)$this->request->input('p_search', '')),
            'allowed_customer_ids' => $allowedCustIds,
        ];
        if (!in_array($preOrderFilters['delivery_status'], ['all', 'pending', 'delivered', 'cancelled'], true)) {
            $preOrderFilters['delivery_status'] = 'all';
        }

        $salesData    = DeliveryStatusService::getCompletedSalesRows($companyId, $fyId, $salesFilters);
        $preOrderData = DeliveryStatusService::getPreOrderRows($companyId, $fyId, $preOrderFilters);

        $customers = (new Customer())->all(['status' => 'active'], 'name ASC');
        if (!empty($allowedCustIds)) {
            $allowedSet = array_flip(array_map('intval', $allowedCustIds));
            $customers = array_values(array_filter($customers, static fn($c) => isset($allowedSet[(int)$c['id']])));
        }
        $items = (new Item())->all(['is_deleted' => 0], 'name ASC');

        $canUpdate = PermissionService::can(null, 'delivery_status.update');

        $this->view('transactions.delivery_status.index', [
            'pageTitle'       => 'Delivery Status Update',
            'activeTab'       => $activeTab,
            'salesRows'       => $salesData['rows'],
            'salesSummary'    => $salesData['summary'],
            'salesFilters'    => $salesFilters,
            'preOrderRows'    => $preOrderData['rows'],
            'preOrderSummary' => $preOrderData['summary'],
            'preOrderFilters' => $preOrderFilters,
            'customers'       => $customers,
            'items'           => $items,
            'canUpdate'       => $canUpdate,
        ]);
    }

    /**
     * POST /delivery-status/update
     * Update delivery status (`pending` | `delivered`) for one individual item/barcode unit.
     */
    public function update(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId    = (int)(Session::getUserId() ?? 0);

        if (!$this->assertFeatureEnabled($companyId, true)) {
            return;
        }
        if (!PermissionService::can(null, 'delivery_status.update')) {
            $this->jsonError('You do not have permission to update delivery status (delivery_status.update).', [], 403);
            return;
        }

        try {
            $res = DeliveryStatusService::updateStatus($companyId, $userId, [
                'source_type'    => $this->request->input('source_type', ''),
                'source_id'      => $this->request->input('source_id', 0),
                'source_item_id' => $this->request->input('source_item_id', 0),
                'unit_key'       => $this->request->input('unit_key', ''),
                'new_status'     => $this->request->input('new_status', ''),
                'remarks'        => $this->request->input('remarks', ''),
            ]);

            $label = $res['delivery_status'] === DeliveryStatusService::STATUS_DELIVERED ? 'Delivered' : 'Pending';
            $this->jsonSuccess("Delivery status updated to {$label}.", $res);
        } catch (InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (Throwable $e) {
            error_log('DeliveryStatusController::update error: ' . $e->getMessage());
            $this->jsonError('Failed to update delivery status: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * GET /delivery-status/history/{id}
     * Return immutable delivery status audit history for a delivery record.
     */
    public function history(int $id): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if (!$this->assertFeatureEnabled($companyId, true)) {
            return;
        }

        $rows = DeliveryStatusService::getHistory($companyId, $id);
        $formatted = array_map(static function (array $h): array {
            return [
                'id'              => (int)$h['id'],
                'previous_status' => ucfirst((string)$h['previous_status']),
                'new_status'      => ucfirst((string)$h['new_status']),
                'barcode'         => (string)($h['barcode'] ?? ''),
                'delivered_at'    => !empty($h['delivered_at']) ? date('d-m-Y h:i A', strtotime((string)$h['delivered_at'])) : null,
                'remarks'         => (string)($h['remarks'] ?? ''),
                'changed_by_name' => (string)($h['changed_by_name'] ?? 'User'),
                'changed_at'      => !empty($h['changed_at']) ? date('d-m-Y h:i A', strtotime((string)$h['changed_at'])) : '',
            ];
        }, $rows);

        $this->jsonSuccess('Delivery history loaded.', ['history' => $formatted]);
    }
}
