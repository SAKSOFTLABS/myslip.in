<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Item;
use App\Services\GlobalSettingsService;
use App\Services\NumberingEngine;
use App\Services\PermissionService;
use App\Services\PreOrderService;

/**
 * MYSLIP.IN — Pre-Order Management Controller (Cloud & Offline Shared)
 * Enforces `Enable Pre-Order` Global Setting + RBAC permissions + company isolation on every route.
 */
class PreOrderController extends Controller
{
    private function guardModuleEnabled(): ?int
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0 || !GlobalSettingsService::isPreOrderEnabled($companyId)) {
            $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
            if ($isAjax) {
                $this->jsonError('Pre-Order module is disabled in Settings → Global Settings → Voucher Settings.', [], 403);
                return null;
            }
            $this->flash('warning', 'Pre-Order module is currently disabled. Enable "Enable Pre-Order" under Settings → Global Settings → Voucher Settings.');
            $this->redirect('/dashboard');
            return null;
        }
        PreOrderService::ensureSchemaAndPermissions();
        return $companyId;
    }

    private function getCashBankAccounts(int $companyId): array
    {
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT `id`, `account_name`, `is_cash`, `is_bank`
             FROM `accounts`
             WHERE `company_id` = :cid AND `is_deleted` = 0 AND `status` = 'active' AND (`is_cash` = 1 OR `is_bank` = 1)
             ORDER BY `is_cash` DESC, `account_name` ASC",
            ['cid' => $companyId]
        );
    }

    /**
     * GET /pre-orders — Dashboard KPIs & Filterable Pre-Order List
     */
    public function index(): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $filters = [
            'start_date' => parseDateToDb($this->request->input('start_date')),
            'end_date' => parseDateToDb($this->request->input('end_date')),
            'delivery_date' => parseDateToDb($this->request->input('delivery_date')),
            'item_id' => $this->request->input('item_id'),
            'voucher_number' => trim((string)$this->request->input('voucher_number', '')),
            'status' => trim((string)$this->request->input('status', 'all')),
            'payment_status' => trim((string)$this->request->input('payment_status', 'all')),
        ];

        $preOrders = PreOrderService::listPreOrders($companyId, $filters);
        $kpis = PreOrderService::getDashboardKpis($companyId);
        $items = (new Item())->getItemsWithDetails();
        $openDraftsCount = count(PreOrderService::listSalesDrafts($companyId, 'draft'));

        $this->view('transactions.pre_orders.index', [
            'pageTitle' => 'Pre-Orders',
            'preOrders' => $preOrders,
            'kpis' => $kpis,
            'items' => $items,
            'openDraftsCount' => $openDraftsCount,
            'rawFilters' => [
                'start_date' => (string)$this->request->input('start_date', ''),
                'end_date' => (string)$this->request->input('end_date', ''),
                'delivery_date' => (string)$this->request->input('delivery_date', ''),
                'item_id' => (string)$this->request->input('item_id', ''),
                'voucher_number' => $filters['voucher_number'],
                'status' => $filters['status'],
                'payment_status' => $filters['payment_status'],
            ],
        ]);
    }

    /**
     * GET /pre-orders/create — Create Single-Item Pre-Order Voucher + Optional Initial Customer Bookings
     */
    public function create(): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $nextNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'pre_order');
        $items = (new Item())->getItemsWithDetails();
        $customers = (new Customer())->getCustomersWithOutstanding();
        $depositAccounts = $this->getCashBankAccounts($companyId);

        $this->view('transactions.pre_orders.form', [
            'pageTitle' => 'Create Pre-Order',
            'preOrder' => null,
            'nextVoucherNumber' => $nextNumber,
            'items' => $items,
            'customers' => $customers,
            'depositAccounts' => $depositAccounts,
            'states' => INDIAN_STATES,
        ]);
    }

    /**
     * POST /pre-orders/store
     */
    public function store(): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            $created = PreOrderService::createPreOrder($companyId, $fyId, $userId, [
                'pre_order_date' => $this->request->input('pre_order_date'),
                'item_id' => $this->request->input('item_id'),
                'max_quantity' => $this->request->input('max_quantity'),
                'default_rate' => $this->request->input('default_rate'),
                'delivery_date' => $this->request->input('delivery_date'),
                'remarks' => $this->request->input('remarks'),
                'bookings' => $this->request->input('bookings', []),
            ]);
            $this->flash('success', "Pre-Order [{$created['voucher_number']}] created successfully.");
            $this->redirect('/pre-orders/view/' . (int)$created['id']);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/pre-orders/create');
        }
    }

    /**
     * GET /pre-orders/view/{id} — Pre-Order Details, Customer-wise Booking Grid, Payments, Allocation & Drafts
     */
    public function show(int $id): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $preOrder = PreOrderService::getPreOrderWithDetails($companyId, $id);
        if (!$preOrder) {
            $this->flash('danger', 'Pre-Order voucher not found.');
            $this->redirect('/pre-orders');
            return;
        }

        $customers = (new Customer())->getCustomersWithOutstanding();
        $depositAccounts = $this->getCashBankAccounts($companyId);
        $openAddCustomer = !empty($this->request->input('add_customer'));

        $this->view('transactions.pre_orders.show', [
            'pageTitle' => 'Pre-Order ' . $preOrder['voucher_number'],
            'preOrder' => $preOrder,
            'customers' => $customers,
            'depositAccounts' => $depositAccounts,
            'openAddCustomer' => $openAddCustomer,
            'states' => INDIAN_STATES,
        ]);
    }

    /**
     * GET /pre-orders/edit/{id}
     */
    public function edit(int $id): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $preOrder = PreOrderService::getPreOrderWithDetails($companyId, $id);
        if (!$preOrder) {
            $this->flash('danger', 'Pre-Order voucher not found.');
            $this->redirect('/pre-orders');
            return;
        }

        $items = (new Item())->getItemsWithDetails();
        $customers = (new Customer())->getCustomersWithOutstanding();
        $depositAccounts = $this->getCashBankAccounts($companyId);

        $this->view('transactions.pre_orders.form', [
            'pageTitle' => 'Edit Pre-Order ' . $preOrder['voucher_number'],
            'preOrder' => $preOrder,
            'nextVoucherNumber' => $preOrder['voucher_number'],
            'items' => $items,
            'customers' => $customers,
            'depositAccounts' => $depositAccounts,
            'states' => INDIAN_STATES,
        ]);
    }

    /**
     * POST /pre-orders/update/{id}
     */
    public function update(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        try {
            PreOrderService::updatePreOrder($companyId, $id, (int)(Session::getUserId() ?? 0), [
                'pre_order_date' => $this->request->input('pre_order_date'),
                'item_id' => $this->request->input('item_id'),
                'max_quantity' => $this->request->input('max_quantity'),
                'default_rate' => $this->request->input('default_rate'),
                'delivery_date' => $this->request->input('delivery_date'),
                'remarks' => $this->request->input('remarks'),
            ]);
            $this->flash('success', 'Pre-Order updated successfully.');
            $this->redirect('/pre-orders/view/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/pre-orders/edit/' . $id);
        }
    }

    /**
     * POST /pre-orders/cancel/{id}
     */
    public function cancel(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        try {
            PreOrderService::cancelPreOrder($companyId, $id, (int)(Session::getUserId() ?? 0), trim((string)$this->request->input('reason', '')));
            $this->flash('success', 'Pre-Order cancelled and any unconverted stock reservations have been released.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/pre-orders/view/' . $id);
    }

    /**
     * POST /pre-orders/{id}/bookings/store — Add customer booking inside existing Pre-Order
     */
    public function addBooking(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            PreOrderService::addBooking($companyId, $fyId, $id, $userId, [
                'customer_id' => $this->request->input('customer_id'),
                'quantity' => $this->request->input('quantity'),
                'rate' => $this->request->input('rate'),
                'booking_date' => $this->request->input('booking_date'),
                'paid_amount' => $this->request->input('paid_amount', 0),
                'payment_mode' => $this->request->input('payment_mode', 'cash'),
                'deposit_account_id' => $this->request->input('deposit_account_id'),
                'payment_reference' => $this->request->input('payment_reference'),
                'remarks' => $this->request->input('remarks'),
            ]);
            $this->flash('success', 'Customer booking added successfully.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/pre-orders/view/' . $id);
    }

    /**
     * POST /pre-orders/bookings/update/{id}
     */
    public function updateBooking(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $booking = PreOrderService::getBookingDetails($companyId, $id);
        $poId = $booking ? (int)$booking['pre_order_id'] : 0;

        try {
            PreOrderService::updateBooking($companyId, $id, (int)(Session::getUserId() ?? 0), [
                'quantity' => $this->request->input('quantity'),
                'rate' => $this->request->input('rate'),
                'remarks' => $this->request->input('remarks'),
            ]);
            $this->flash('success', 'Customer booking updated.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect($poId > 0 ? '/pre-orders/view/' . $poId : '/pre-orders');
    }

    /**
     * POST /pre-orders/bookings/cancel/{id}
     */
    public function cancelBooking(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $booking = PreOrderService::getBookingDetails($companyId, $id);
        $poId = $booking ? (int)$booking['pre_order_id'] : 0;

        try {
            PreOrderService::cancelBooking($companyId, $id, (int)(Session::getUserId() ?? 0), trim((string)$this->request->input('reason', '')));
            $this->flash('success', 'Customer booking cancelled and capacity restored.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect($poId > 0 ? '/pre-orders/view/' . $poId : '/pre-orders');
    }

    /**
     * GET /pre-orders/bookings/{id} — Detailed Customer-wise Pre-Order Booking View & Timeline
     */
    public function bookingShow(int $id): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $booking = PreOrderService::getBookingDetails($companyId, $id);
        if (!$booking) {
            $this->flash('danger', 'Customer booking not found.');
            $this->redirect('/pre-orders');
            return;
        }

        $depositAccounts = $this->getCashBankAccounts($companyId);

        $this->view('transactions.pre_orders.booking_show', [
            'pageTitle' => 'Booking — ' . $booking['customer_name'] . ' (' . $booking['voucher_number'] . ')',
            'booking' => $booking,
            'depositAccounts' => $depositAccounts,
        ]);
    }

    /**
     * POST /pre-orders/bookings/{id}/payments — Record customer advance payment (creates real Receipt + Liability ledger entry)
     */
    public function recordPayment(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);
        $redirectTo = trim((string)$this->request->input('redirect_to', ''));

        try {
            $res = PreOrderService::recordBookingPayment($companyId, $fyId, $id, $userId, [
                'amount' => $this->request->input('amount'),
                'payment_mode' => $this->request->input('payment_mode', 'cash'),
                'payment_date' => $this->request->input('payment_date'),
                'deposit_account_id' => $this->request->input('deposit_account_id'),
                'reference_no' => $this->request->input('reference_no'),
                'remarks' => $this->request->input('remarks'),
            ]);
            $this->flash('success', "Advance payment of ₹" . number_format((float)$res['amount'], 2) . " recorded (Receipt #{$res['receipt_number']}).");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        if ($redirectTo !== '' && str_starts_with($redirectTo, '/pre-orders')) {
            $this->redirect($redirectTo);
            return;
        }
        $this->redirect('/pre-orders/bookings/' . $id);
    }

    /**
     * POST /pre-orders/payments/reverse/{id} — Reverse/refund a Pre-Order advance payment
     */
    public function reversePayment(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $bookingId = (int)$this->request->input('booking_id', 0);
        try {
            PreOrderService::reverseBookingPayment($companyId, $id, (int)(Session::getUserId() ?? 0));
            $this->flash('success', 'Payment reversed and receipt ledger entry cancelled.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect($bookingId > 0 ? '/pre-orders/bookings/' . $bookingId : '/pre-orders');
    }

    /**
     * POST /pre-orders/{id}/allocate — Allocate available purchase batch stock to oldest bookings
     */
    public function allocateStock(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        try {
            $res = PreOrderService::allocateAvailableStockForPreOrder($companyId, $id, (int)(Session::getUserId() ?? 0));
            if ($res['allocated_count'] > 0) {
                $this->flash('success', "Allocated {$res['allocated_qty']} unit(s) across {$res['allocated_count']} customer booking(s).");
            } else {
                $this->flash('info', 'No additional unallocated Purchase Batch stock is currently available for this item.');
            }
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/pre-orders/view/' . $id);
    }

    /**
     * POST /pre-orders/{id}/generate-drafts — Generate customer-wise Sales Invoice Drafts for a Pre-Order
     */
    public function generateDrafts(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            $drafts = PreOrderService::generateSalesDrafts($companyId, $fyId, $userId, $id, null);
            $count = count($drafts);
            $this->flash('success', "Generated {$count} customer Sales Invoice Draft(s) ready for staff review.");
            if ($count === 1) {
                $this->redirect('/pre-orders/drafts/' . (int)$drafts[0]['draft_id']);
                return;
            }
            $this->redirect('/pre-orders/drafts');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/pre-orders/view/' . $id);
        }
    }

    /**
     * POST /pre-orders/customers/{customerId}/generate-draft — Combine eligible Pre-Order allocations for one customer
     */
    public function generateCustomerDraft(int $customerId): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            $drafts = PreOrderService::generateSalesDrafts($companyId, $fyId, $userId, null, $customerId);
            $this->flash('success', 'Customer Sales Invoice Draft generated for all eligible allocated Pre-Order items.');
            $this->redirect('/pre-orders/drafts/' . (int)$drafts[0]['draft_id']);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/pre-orders/drafts');
        }
    }

    /**
     * GET /pre-orders/drafts — Sales Conversion Drafts List
     */
    public function draftsIndex(): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $status = trim((string)$this->request->input('status', 'all'));
        $drafts = PreOrderService::listSalesDrafts($companyId, $status);

        $this->view('transactions.pre_orders.drafts_index', [
            'pageTitle' => 'Pre-Order Sales Drafts',
            'drafts' => $drafts,
            'statusFilter' => $status,
        ]);
    }

    /**
     * GET /pre-orders/drafts/{id} — Review & Finalise Sales Draft
     */
    public function draftShow(int $id): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $draft = PreOrderService::getDraftWithDetails($companyId, $id);
        if (!$draft) {
            $this->flash('danger', 'Sales Draft not found.');
            $this->redirect('/pre-orders/drafts');
            return;
        }

        $this->view('transactions.pre_orders.draft_show', [
            'pageTitle' => 'Sales Draft ' . $draft['draft_number'],
            'draft' => $draft,
            'canFinaliseSale' => PermissionService::can(null, 'sales.create'),
        ]);
    }

    /**
     * POST /pre-orders/drafts/{id}/finalise — Convert Draft to Final Sales Invoice (requires `sales.create`)
     */
    public function draftFinalise(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        if (!PermissionService::can(null, 'sales.create')) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You require Sales Create permission (sales.create) to finalise a Sales Invoice.');
            return;
        }

        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            $res = PreOrderService::finaliseSalesDraft($companyId, $fyId, $id, $userId, [
                'invoice_date' => $this->request->input('invoice_date'),
                'due_date' => $this->request->input('due_date'),
                'payment_mode' => $this->request->input('payment_mode', 'credit'),
                'extra_paid' => $this->request->input('extra_paid'),
                'notes' => $this->request->input('notes'),
                'rates' => $this->request->input('rates', []),
                'discounts' => $this->request->input('discounts', []),
            ]);
            $this->flash('success', "Sales Invoice [{$res['invoice_number']}] finalised successfully! Pre-Order advance of ₹" . number_format((float)$res['advance_applied'], 2) . " applied.");
            $this->redirect('/sales/view/' . (int)$res['sale_id']);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/pre-orders/drafts/' . $id);
        }
    }

    /**
     * POST /pre-orders/drafts/{id}/cancel
     */
    public function draftCancel(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        try {
            PreOrderService::cancelSalesDraft($companyId, $id, (int)(Session::getUserId() ?? 0));
            $this->flash('success', 'Sales Draft cancelled. Allocated stock reservation remains safely held for the customer.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/pre-orders/drafts');
    }

    /**
     * GET /pre-orders/reports — All 8 Pre-Order Reports & Dashboard KPIs
     */
    public function reports(): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $reportType = trim((string)$this->request->input('type', 'register'));
        $allowed = ['register', 'item_wise', 'customer_wise', 'pending_allocation', 'payments', 'outstanding_payments', 'sales_conversion', 'delivery_pending'];
        if (!in_array($reportType, $allowed, true)) {
            $reportType = 'register';
        }

        $filters = [
            'start_date' => parseDateToDb($this->request->input('start_date')),
            'end_date' => parseDateToDb($this->request->input('end_date')),
            'item_id' => $this->request->input('item_id'),
        ];

        $rows = PreOrderService::getReportData($companyId, $reportType, $filters);
        $kpis = PreOrderService::getDashboardKpis($companyId);
        $items = (new Item())->getItemsWithDetails();

        $this->view('transactions.pre_orders.reports', [
            'pageTitle' => 'Pre-Order Reports',
            'reportType' => $reportType,
            'rows' => $rows,
            'kpis' => $kpis,
            'items' => $items,
            'rawFilters' => [
                'start_date' => (string)$this->request->input('start_date', ''),
                'end_date' => (string)$this->request->input('end_date', ''),
                'item_id' => (string)$this->request->input('item_id', ''),
            ],
        ]);
    }
}
