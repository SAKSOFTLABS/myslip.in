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

    private function getCompanyStateInfo(int $companyId): array
    {
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT `state`, `state_code` FROM `companies` WHERE `id` = :cid LIMIT 1",
            ['cid' => $companyId]
        );
        $state = trim((string)($row['state'] ?? Session::get('company_state', 'Maharashtra')));
        $stateCode = trim((string)($row['state_code'] ?? Session::get('company_state_code', '27')));
        if ($state === '' && isset(INDIAN_STATES[$stateCode])) {
            $state = INDIAN_STATES[$stateCode];
        }
        return ['state' => $state, 'state_code' => $stateCode];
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
        $compState = $this->getCompanyStateInfo($companyId);

        $this->view('transactions.pre_orders.form', [
            'pageTitle' => 'Create Pre-Order',
            'preOrder' => null,
            'nextVoucherNumber' => $nextNumber,
            'items' => $items,
            'customers' => $customers,
            'depositAccounts' => $depositAccounts,
            'states' => INDIAN_STATES,
            'companyState' => $compState['state'],
            'companyStateCode' => $compState['state_code'],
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
            $initialBookings = $created['bookings'] ?? [];
            if (count($initialBookings) === 1 && !empty($initialBookings[0]['id'])) {
                $this->redirect('/pre-orders/bookings/' . (int)$initialBookings[0]['id'] . '/invoice?just_created=1');
                return;
            }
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
        $compState = $this->getCompanyStateInfo($companyId);
        $db = Database::getInstance();
        $company = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $companyId]) ?: [];

        $bookingWhatsAppUrls = [];
        foreach (($preOrder['bookings'] ?? []) as $bk) {
            $mergedBk = array_merge($bk, [
                'voucher_number' => $preOrder['voucher_number'] ?? '',
                'item_name' => $preOrder['item_name'] ?? '',
                'unit_name' => $preOrder['unit_name'] ?? 'PCS',
                'delivery_date' => $preOrder['delivery_date'] ?? null,
            ]);
            $bookingWhatsAppUrls[(int)$bk['id']] = $this->buildBookingWhatsAppDirectUrl($mergedBk, $company);
        }

        $this->view('transactions.pre_orders.show', [
            'pageTitle' => 'Pre-Order ' . $preOrder['voucher_number'],
            'preOrder' => $preOrder,
            'customers' => $customers,
            'depositAccounts' => $depositAccounts,
            'openAddCustomer' => $openAddCustomer,
            'states' => INDIAN_STATES,
            'companyState' => $compState['state'],
            'companyStateCode' => $compState['state_code'],
            'bookingWhatsAppUrls' => $bookingWhatsAppUrls,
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
        $compState = $this->getCompanyStateInfo($companyId);

        $this->view('transactions.pre_orders.form', [
            'pageTitle' => 'Edit Pre-Order ' . $preOrder['voucher_number'],
            'preOrder' => $preOrder,
            'nextVoucherNumber' => $preOrder['voucher_number'],
            'items' => $items,
            'customers' => $customers,
            'depositAccounts' => $depositAccounts,
            'states' => INDIAN_STATES,
            'companyState' => $compState['state'],
            'companyStateCode' => $compState['state_code'],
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
     * POST /pre-orders/delete/{id} — Permanently delete Pre-Order & all related transactions
     */
    public function delete(int $id): void
    {
        $this->validateCsrf();
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        try {
            $summary = PreOrderService::deletePreOrder($companyId, $id, (int)(Session::getUserId() ?? 0));
            $parts = [];
            if ($summary['bookings_deleted'] > 0) $parts[] = "{$summary['bookings_deleted']} booking(s)";
            if ($summary['receipts_deleted'] > 0) $parts[] = "{$summary['receipts_deleted']} receipt(s)";
            if ($summary['allocations_deleted'] > 0) $parts[] = "{$summary['allocations_deleted']} stock allocation(s)";
            if ($summary['drafts_deleted'] > 0) $parts[] = "{$summary['drafts_deleted']} sales draft(s)";
            if ($summary['sales_deleted'] > 0) $parts[] = "{$summary['sales_deleted']} sales invoice(s)";
            $detail = !empty($parts) ? (' Removed: ' . implode(', ', $parts) . '.') : '';
            $this->flash('success', "Pre-Order [{$summary['voucher_number']}] permanently deleted.{$detail}");
            $this->redirect('/pre-orders');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/pre-orders/view/' . $id);
        }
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
            $createdBooking = PreOrderService::addBooking($companyId, $fyId, $id, $userId, [
                'customer_id' => $this->request->input('customer_id'),
                'quantity' => $this->request->input('quantity'),
                'rate' => $this->request->input('rate'),
                'booking_date' => $this->request->input('booking_date'),
                'paid_amount' => $this->request->input('paid_amount', 0),
                'payment_mode' => $this->request->input('payment_mode', 'credit'),
                'deposit_account_id' => $this->request->input('deposit_account_id'),
                'payment_reference' => $this->request->input('payment_reference'),
                'remarks' => $this->request->input('remarks'),
            ]);
            if (!empty($createdBooking['id'])) {
                $this->redirect('/pre-orders/bookings/' . (int)$createdBooking['id'] . '/invoice?just_created=1');
                return;
            }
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
        $db = Database::getInstance();
        $company = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $companyId]) ?: [];
        $bookingWhatsAppUrl = $this->buildBookingWhatsAppDirectUrl($booking, $company);

        $this->view('transactions.pre_orders.booking_show', [
            'pageTitle' => 'Booking — ' . $booking['customer_name'] . ' (' . $booking['voucher_number'] . ')',
            'booking' => $booking,
            'depositAccounts' => $depositAccounts,
            'bookingWhatsAppUrl' => $bookingWhatsAppUrl,
        ]);
    }

    /**
     * Build deterministic public verification token for a Pre-Order Booking Invoice.
     */
    private function buildPreOrderInvoiceToken(array $booking): string
    {
        return substr(hash('sha256', (string)$booking['id'] . '|' . (string)($booking['voucher_number'] ?? '') . '|' . (string)($booking['created_at'] ?? 'myslip-po')), 0, 16);
    }

    private function buildPreOrderInvoiceNumber(array $booking): string
    {
        $vno = trim((string)($booking['voucher_number'] ?? 'PO'));
        return 'PO-' . $vno . '-' . str_pad((string)((int)($booking['id'] ?? 0)), 3, '0', STR_PAD_LEFT);
    }

    private function buildPreOrderWhatsAppMessage(array $booking, array $company, string $publicUrl): string
    {
        $companyName = trim((string)($company['company_name'] ?? 'MYSLIP'));
        $customerName = trim((string)($booking['customer_name'] ?? 'Customer'));
        $poInvNo = $this->buildPreOrderInvoiceNumber($booking);
        $itemName = trim((string)($booking['item_name'] ?? 'Item'));
        $unit = trim((string)($booking['unit_name'] ?? 'PCS'));
        $qty = (float)($booking['quantity'] ?? 0);
        $qtyStr = floor($qty) == $qty ? number_format($qty, 0) : rtrim(rtrim(number_format($qty, 3), '0'), '.');
        $totalAmt = round((float)($booking['total_amount'] ?? 0), 2);
        $paidAmt = round((float)($booking['paid_amount'] ?? 0), 2);
        $balAmt = max(0.0, round((float)($booking['balance_amount'] ?? ($totalAmt - $paidAmt)), 2));
        $bDate = formatDate($booking['booking_date'] ?? date('Y-m-d'));
        $delDate = !empty($booking['delivery_date']) ? formatDate($booking['delivery_date']) : '';
        $statusText = ($balAmt <= 0.009) ? 'Paid' : (($paidAmt > 0.009) ? 'Partially Paid (Credit Balance)' : 'Pending (Credit)');

        $msg = "Hello {$customerName},\n\n";
        $msg .= "Thank you for your Pre-Order booking with *{$companyName}*!\n";
        $msg .= "Here are your Pre-Order Invoice details:\n\n";
        $msg .= "• *Pre-Order Invoice:* {$poInvNo}\n";
        $msg .= "• *Booking Date:* {$bDate}\n";
        if ($delDate !== '') {
            $msg .= "• *Expected Delivery:* {$delDate}\n";
        }
        $msg .= "• *Item:* {$itemName} ({$qtyStr} {$unit})\n";
        $msg .= "• *Total Amount:* " . formatCurrency($totalAmt) . "\n";
        $msg .= "• *Paid Amount:* " . formatCurrency($paidAmt) . "\n";
        if ($balAmt > 0.009) {
            $msg .= "• *Balance Payable:* " . formatCurrency($balAmt) . "\n";
        }
        $msg .= "• *Payment Status:* {$statusText}\n";

        if ($balAmt > 0.009 && !empty($company['upi_id'])) {
            $msg .= "\n*Pay Pending Balance via UPI:* {$company['upi_id']} (Dynamic QR included on invoice)\n";
        }
        if ($publicUrl !== '') {
            $msg .= "\n*View / Download Pre-Order Invoice:*\n{$publicUrl}\n";
        }
        $msg .= "\nBest regards,\n*{$companyName}*";
        return $msg;
    }

    private function buildBookingWhatsAppDirectUrl(array $booking, array $company): string
    {
        $token = $this->buildPreOrderInvoiceToken($booking);
        $publicUrl = full_url('/pre-orders/invoice/' . (int)$booking['id'] . '?token=' . $token);
        $msg = $this->buildPreOrderWhatsAppMessage($booking, $company, $publicUrl);
        $digits = preg_replace('/\D+/', '', (string)($booking['customer_mobile'] ?? ''));
        if (strlen($digits) === 10) {
            $phone = '91' . $digits;
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $phone = '91' . substr($digits, 1);
        } else {
            $phone = $digits;
        }
        if ($phone !== '' && strlen($phone) >= 10) {
            return 'https://wa.me/' . $phone . '?text=' . rawurlencode($msg);
        }
        return url('/pre-orders/bookings/' . (int)$booking['id'] . '/invoice');
    }

    private function renderPreOrderInvoiceView(array $booking, int $companyId, bool $isPublic): void
    {
        $db = Database::getInstance();
        $company = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $companyId]) ?: [];
        $settings = $db->fetchOne("SELECT * FROM `invoice_settings` WHERE `company_id` = :cid LIMIT 1", ['cid' => $companyId]) ?: [];

        $poInvoiceNo = $this->buildPreOrderInvoiceNumber($booking);
        $token = $this->buildPreOrderInvoiceToken($booking);
        $publicUrl = full_url('/pre-orders/invoice/' . (int)$booking['id'] . '?token=' . $token);
        $whatsappMessage = $this->buildPreOrderWhatsAppMessage($booking, $company, $publicUrl);

        // Synthetic `$sale` payload so `layouts/print.php` (Print, PDF Download, WhatsApp Share) works natively
        $saleCompat = [
            'id' => (int)$booking['id'],
            'invoice_number' => $poInvoiceNo,
            'invoice_date' => $booking['booking_date'] ?? date('Y-m-d'),
            'customer_name' => $booking['customer_name'] ?? 'Customer',
            'customer_mobile' => $booking['customer_mobile'] ?? '',
            'grand_total' => (float)($booking['total_amount'] ?? 0),
            'paid_amount' => (float)($booking['paid_amount'] ?? 0),
            'balance_amount' => (float)($booking['balance_amount'] ?? 0),
        ];

        $justCreatedBanner = (!$isPublic && !empty($this->request->input('just_created')))
            ? 'Customer Booking Saved — Ready to Print or Share'
            : '';

        $this->view('transactions.pre_orders.invoice', [
            'pageTitle' => 'Pre-Order Invoice ' . $poInvoiceNo,
            'booking' => $booking,
            'company' => $company,
            'settings' => $settings,
            'sale' => $saleCompat,
            'format' => 'a4',
            'isPublicView' => $isPublic,
            'customerMobile' => (string)($booking['customer_mobile'] ?? ''),
            'publicInvoiceUrl' => $publicUrl,
            'whatsappMessage' => $whatsappMessage,
            'documentLabel' => 'Pre-Order Invoice',
            'backUrl' => url('/pre-orders/view/' . (int)$booking['pre_order_id']),
            'backLabel' => 'Back to Pre-Order',
            'justCreatedBanner' => $justCreatedBanner,
        ], 'print');
    }

    /**
     * GET /pre-orders/bookings/{id}/invoice — Authenticated Pre-Order Customer Invoice (Print / PDF / WhatsApp + Dynamic UPI QR)
     */
    public function bookingInvoice(int $id): void
    {
        $companyId = $this->guardModuleEnabled();
        if (!$companyId) return;

        $booking = PreOrderService::getBookingDetails($companyId, $id);
        if (!$booking) {
            $this->flash('danger', 'Pre-Order customer booking not found.');
            $this->redirect('/pre-orders');
            return;
        }

        $this->renderPreOrderInvoiceView($booking, $companyId, false);
    }

    /**
     * GET /pre-orders/invoice/{id}?token=... — Public Token-Verified Pre-Order Invoice (for Customer WhatsApp Link)
     */
    public function publicBookingInvoice(int $id): void
    {
        $providedToken = trim((string)$this->request->input('token', ''));
        $companyId = PreOrderService::getBookingCompanyId($id);
        if ($companyId <= 0 || $providedToken === '') {
            http_response_code(404);
            echo 'Pre-Order Invoice not found or invalid link.';
            return;
        }

        $booking = PreOrderService::getBookingDetails($companyId, $id);
        if (!$booking) {
            http_response_code(404);
            echo 'Pre-Order Invoice not found.';
            return;
        }

        $expectedToken = $this->buildPreOrderInvoiceToken($booking);
        if (!hash_equals($expectedToken, $providedToken)) {
            http_response_code(403);
            echo 'Invalid or expired Pre-Order Invoice link.';
            return;
        }

        $this->renderPreOrderInvoiceView($booking, $companyId, true);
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
