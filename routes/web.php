<?php
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\TenantMiddleware;
use App\Middleware\SuperAdminMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\FinancialYearGuardMiddleware;

// -------------------------------------------------------------
// 1. PUBLIC & GUEST ROUTES
// -------------------------------------------------------------
Router::get('/', 'LandingController@index');
Router::get('/login', 'AuthController@showLogin');
Router::post('/login', 'AuthController@login');
Router::get('/register', 'AuthController@showRegister');
Router::post('/register', 'AuthController@register');
Router::get('/logout', 'AuthController@logout');
Router::get('/forgot-password', 'AuthController@showForgotPassword');
Router::post('/forgot-password', 'AuthController@forgotPassword');
Router::get('/reset-password', 'AuthController@showResetPassword');
Router::post('/reset-password', 'AuthController@resetPassword');
Router::get('/invoices/view/{id}', 'InvoicePrintController@publicView');
Router::get('/pre-orders/invoice/{id}', 'PreOrderController@publicBookingInvoice');
Router::get('/downloads', 'LandingController@downloads');
Router::get('/download', 'LandingController@downloadApp');
Router::get('/download/app', 'LandingController@downloadApp');
Router::get('/download/exe', 'LandingController@downloadApp');
Router::get('/download/setup', 'LandingController@downloadApp');
Router::get('/download/cloud', 'LandingController@downloadApp');
Router::get('/download/cloud-zip', 'LandingController@downloadZip');
Router::get('/download/zip', 'LandingController@downloadZip');
Router::get('/download/offline', 'LandingController@downloadOfflineSetup');
Router::get('/download/offline-patch', 'LandingController@downloadOfflinePatch');

// Public Signed Payment Gateway Webhooks (HMAC-SHA256 Verified — No Session Auth)
Router::post('/api/webhooks/razorpay', 'RazorpayController@webhook');

// -------------------------------------------------------------
// 2. TENANT ONBOARDING & COMPANY SWITCHING (Requires Login)
// -------------------------------------------------------------
Router::get('/company/create', 'CompanyController@create', [AuthMiddleware::class]);
Router::post('/company/store', 'CompanyController@store', [AuthMiddleware::class]);
Router::get('/company/switch', 'CompanyController@switchCompany', [AuthMiddleware::class]);
Router::get('/company/switch/{id}', 'CompanyController@selectCompany', [AuthMiddleware::class]);

// -------------------------------------------------------------
// 3. CORE SAAS ROUTES (Requires Auth + Tenant + Subscription + RBAC)
// -------------------------------------------------------------
$saasMiddlewares = [AuthMiddleware::class, TenantMiddleware::class, SubscriptionMiddleware::class];
$perm = static fn(string $permission): array => [...$saasMiddlewares, PermissionMiddleware::require($permission)];
$permAny = static fn(array $permissions): array => [...$saasMiddlewares, PermissionMiddleware::requireAny($permissions)];
$permWrite = static fn(string $permission): array => [...$saasMiddlewares, FinancialYearGuardMiddleware::class, PermissionMiddleware::require($permission)];
$permAnyWrite = static fn(array $permissions): array => [...$saasMiddlewares, FinancialYearGuardMiddleware::class, PermissionMiddleware::requireAny($permissions)];

// Dashboard
Router::get('/dashboard', 'DashboardController@index', $perm('dashboard.view'));

// Items Master & Taxonomy
Router::get('/items', 'ItemController@index', $perm('items.view'));
Router::get('/items/create', 'ItemController@create', $perm('items.create'));
Router::post('/items/store', 'ItemController@store', $perm('items.create'));
Router::post('/items/quick-store', 'ItemController@quickStore', $perm('items.create'));
Router::post('/items/update-sale-price', 'ItemController@updateSalePrice', $perm('items.edit'));
Router::get('/items/edit/{id}', 'ItemController@edit', $perm('items.edit'));
Router::post('/items/update/{id}', 'ItemController@update', $perm('items.edit'));
Router::get('/items/delete/{id}', 'ItemController@delete', $perm('items.delete'));
Router::post('/items/delete/{id}', 'ItemController@delete', $perm('items.delete'));
Router::get('/items/search', 'ItemController@search', $permAny(['items.view', 'sales.create', 'sales.edit', 'purchases.create', 'purchases.edit', 'returns.create', 'returns.create_purchase', 'items.adjust_stock']));
Router::get('/items/barcode/{code}', 'ItemController@findByBarcode', $permAny(['items.view', 'sales.create', 'sales.edit', 'purchases.create', 'purchases.edit']));
Router::get('/units', 'ItemController@units', $perm('items.manage_units'));
Router::post('/units/store', 'ItemController@storeUnit', $perm('items.manage_units'));
Router::get('/units/delete/{id}', 'ItemController@deleteUnit', $perm('items.manage_units'));
Router::post('/groups/store', 'ItemController@storeGroup', $perm('items.manage_units'));
Router::get('/groups/delete/{id}', 'ItemController@deleteGroup', $perm('items.manage_units'));

// Bill Adjustments Master
Router::get('/adjustments', 'AdjustmentMasterController@index', $perm('adjustments.view'));
Router::post('/adjustments/store', 'AdjustmentMasterController@store', $perm('adjustments.create'));
Router::post('/adjustments/update/{id}', 'AdjustmentMasterController@update', $perm('adjustments.edit'));
Router::post('/adjustments/toggle/{id}', 'AdjustmentMasterController@toggle', $perm('adjustments.manage'));
Router::post('/adjustments/delete/{id}', 'AdjustmentMasterController@delete', $perm('adjustments.manage'));

// Customer Master
Router::get('/customers', 'CustomerController@index', $perm('customers.view'));
Router::get('/customers/create', 'CustomerController@create', $perm('customers.create'));
Router::post('/customers/store', 'CustomerController@store', $perm('customers.create'));
Router::post('/customers/quick-store', 'CustomerController@quickStore', $perm('customers.create'));
Router::get('/customers/edit/{id}', 'CustomerController@edit', $perm('customers.edit'));
Router::post('/customers/update/{id}', 'CustomerController@update', $perm('customers.edit'));
Router::get('/customers/delete/{id}', 'CustomerController@delete', $perm('customers.delete'));
Router::post('/customers/delete/{id}', 'CustomerController@delete', $perm('customers.delete'));
Router::get('/customers/ledger/{id}', 'CustomerController@ledger', $perm('customers.view_ledger'));

// Vendor Master
Router::get('/vendors', 'VendorController@index', $perm('vendors.view'));
Router::get('/vendors/create', 'VendorController@create', $perm('vendors.create'));
Router::post('/vendors/store', 'VendorController@store', $perm('vendors.create'));
Router::post('/vendors/quick-store', 'VendorController@quickStore', $perm('vendors.create'));
Router::get('/vendors/edit/{id}', 'VendorController@edit', $perm('vendors.edit'));
Router::post('/vendors/update/{id}', 'VendorController@update', $perm('vendors.edit'));
Router::get('/vendors/delete/{id}', 'VendorController@delete', $perm('vendors.delete'));
Router::post('/vendors/delete/{id}', 'VendorController@delete', $perm('vendors.delete'));
Router::get('/vendors/ledger/{id}', 'VendorController@ledger', $perm('vendors.view_ledger'));

// Chart of Accounts Master
Router::get('/accounts', 'AccountController@index', $perm('accounts.view'));
Router::get('/accounts/create', 'AccountController@create', $perm('accounts.create'));
Router::post('/accounts/store', 'AccountController@store', $perm('accounts.create'));
Router::post('/accounts/quick-store', 'AccountController@quickStore', $perm('accounts.create'));
Router::get('/accounts/edit/{id}', 'AccountController@edit', $perm('accounts.edit'));
Router::post('/accounts/update/{id}', 'AccountController@update', $perm('accounts.edit'));
Router::get('/accounts/delete/{id}', 'AccountController@delete', $perm('accounts.delete'));
Router::post('/accounts/delete/{id}', 'AccountController@delete', $perm('accounts.delete'));
Router::get('/accounts/ledger/{id}', 'AccountController@ledger', $perm('accounts.view_ledger'));

// Sales Invoices
Router::get('/sales', 'SalesController@index', $perm('sales.view'));
Router::get('/sales/create', 'SalesController@create', $permWrite('sales.create'));
Router::post('/sales/store', 'SalesController@store', $permWrite('sales.create'));
Router::get('/sales/view/{id}', 'SalesController@viewInvoice', $perm('sales.view'));
Router::get('/sales/edit/{id}', 'SalesController@edit', $permWrite('sales.edit'));
Router::post('/sales/update/{id}', 'SalesController@update', $permWrite('sales.edit'));
Router::get('/sales/delete/{id}', 'SalesController@delete', $permWrite('sales.delete'));
Router::post('/sales/delete/{id}', 'SalesController@delete', $permWrite('sales.delete'));
Router::post('/sales/cancel/{id}', 'SalesController@cancel', $permWrite('sales.cancel'));

// Dedicated Barcode-Based Sales POS Window (Gated by Global Settings -> Enable Sales POS Window + RBAC)
Router::get('/sales-pos', 'SalesPosController@index', $perm('sales_pos.view'));
Router::get('/sales-pos/lookup', 'SalesPosController@lookupBarcode', $perm('sales_pos.view'));
Router::post('/sales-pos/store', 'SalesPosController@store', $permWrite('sales.create'));

// Purchase Bills
Router::get('/purchases', 'PurchaseController@index', $perm('purchases.view'));

// Pre-Order Management (Gated by Global Settings -> Enable Pre-Order + RBAC)
Router::get('/pre-orders', 'PreOrderController@index', $perm('pre_order.view'));
Router::get('/pre-orders/create', 'PreOrderController@create', $permWrite('pre_order.create'));
Router::post('/pre-orders/store', 'PreOrderController@store', $permWrite('pre_order.create'));
Router::get('/pre-orders/view/{id}', 'PreOrderController@show', $perm('pre_order.view'));
Router::get('/pre-orders/edit/{id}', 'PreOrderController@edit', $permWrite('pre_order.edit'));
Router::post('/pre-orders/update/{id}', 'PreOrderController@update', $permWrite('pre_order.edit'));
Router::post('/pre-orders/cancel/{id}', 'PreOrderController@cancel', $permWrite('pre_order.cancel'));
Router::post('/pre-orders/delete/{id}', 'PreOrderController@delete', $permWrite('pre_order.delete'));
Router::post('/pre-orders/{id}/bookings/store', 'PreOrderController@addBooking', $permWrite('pre_order.add_booking'));
Router::post('/pre-orders/bookings/update/{id}', 'PreOrderController@updateBooking', $permWrite('pre_order.add_booking'));
Router::post('/pre-orders/bookings/cancel/{id}', 'PreOrderController@cancelBooking', $permWrite('pre_order.cancel_booking'));
Router::get('/pre-orders/bookings/{id}', 'PreOrderController@bookingShow', $perm('pre_order.view'));
Router::get('/pre-orders/bookings/{id}/invoice', 'PreOrderController@bookingInvoice', $perm('pre_order.view'));
Router::post('/pre-orders/bookings/{id}/payments', 'PreOrderController@recordPayment', $permWrite('pre_order.record_payment'));
Router::post('/pre-orders/payments/reverse/{id}', 'PreOrderController@reversePayment', $permWrite('pre_order.record_payment'));
Router::post('/pre-orders/{id}/allocate', 'PreOrderController@allocateStock', $permWrite('pre_order.allocate_stock'));
Router::post('/pre-orders/{id}/generate-drafts', 'PreOrderController@generateDrafts', $permWrite('pre_order.generate_draft'));
Router::post('/pre-orders/customers/{customerId}/generate-draft', 'PreOrderController@generateCustomerDraft', $permWrite('pre_order.generate_draft'));
Router::get('/pre-orders/drafts', 'PreOrderController@draftsIndex', $perm('pre_order.view'));
Router::get('/pre-orders/drafts/{id}', 'PreOrderController@draftShow', $perm('pre_order.view'));
Router::post('/pre-orders/drafts/{id}/finalise', 'PreOrderController@draftFinalise', $permWrite('sales.create'));
Router::post('/pre-orders/drafts/{id}/cancel', 'PreOrderController@draftCancel', $permWrite('pre_order.generate_draft'));
Router::get('/pre-orders/reports', 'PreOrderController@reports', $perm('pre_order.view_reports'));
Router::get('/purchases/create', 'PurchaseController@create', $permWrite('purchases.create'));
Router::post('/purchases/store', 'PurchaseController@store', $permWrite('purchases.create'));
Router::get('/purchases/view/{id}', 'PurchaseController@viewBill', $perm('purchases.view'));
Router::get('/purchases/edit/{id}', 'PurchaseController@edit', $permWrite('purchases.edit'));
Router::post('/purchases/update/{id}', 'PurchaseController@update', $permWrite('purchases.edit'));
Router::get('/purchases/delete/{id}', 'PurchaseController@delete', $permWrite('purchases.delete'));
Router::post('/purchases/delete/{id}', 'PurchaseController@delete', $permWrite('purchases.delete'));
Router::post('/purchases/cancel/{id}', 'PurchaseController@cancel', $permWrite('purchases.cancel'));

// Returns (Credit / Debit Notes)
Router::get('/returns', 'ReturnController@salesIndex', $perm('returns.view'));
Router::get('/returns/sales', 'ReturnController@salesIndex', $perm('returns.view'));
Router::get('/returns/sales/create', 'ReturnController@createSalesReturn', $permWrite('returns.create'));
Router::post('/returns/sales/store', 'ReturnController@storeSalesReturn', $permWrite('returns.create'));
Router::get('/returns/purchases', 'ReturnController@purchasesIndex', $permAny(['returns.view_purchase', 'returns.view']));
Router::get('/returns/purchases/create', 'ReturnController@createPurchaseReturn', $permAnyWrite(['returns.create_purchase', 'returns.create']));
Router::post('/returns/purchases/store', 'ReturnController@storePurchaseReturn', $permAnyWrite(['returns.create_purchase', 'returns.create']));
Router::get('/purchase-returns', 'ReturnController@purchasesIndex', $permAny(['returns.view_purchase', 'returns.view']));

// Financial Vouchers (Receipts, Payments, Journals)
Router::get('/vouchers/receipts', 'VoucherController@receiptsIndex', $perm('receipts.view'));
Router::get('/vouchers/receipts/create', 'VoucherController@createReceipt', $permWrite('receipts.create'));
Router::post('/vouchers/receipts/store', 'VoucherController@storeReceipt', $permWrite('receipts.create'));
Router::get('/vouchers/receipts/view/{id}', 'VoucherController@viewReceipt', $perm('receipts.view'));
Router::get('/vouchers/receipts/edit/{id}', 'VoucherController@editReceipt', $permWrite('receipts.edit'));
Router::post('/vouchers/receipts/update/{id}', 'VoucherController@updateReceipt', $permWrite('receipts.edit'));
Router::post('/vouchers/receipts/delete/{id}', 'VoucherController@deleteReceipt', $permWrite('receipts.delete'));
Router::get('/vouchers/receipts/delete/{id}', 'VoucherController@deleteReceipt', $permWrite('receipts.delete'));

Router::get('/vouchers/payments', 'VoucherController@paymentsIndex', $perm('payments.view'));
Router::get('/vouchers/payments/create', 'VoucherController@createPayment', $permWrite('payments.create'));
Router::post('/vouchers/payments/store', 'VoucherController@storePayment', $permWrite('payments.create'));
Router::get('/vouchers/payments/view/{id}', 'VoucherController@viewPayment', $perm('payments.view'));
Router::get('/vouchers/payments/edit/{id}', 'VoucherController@editPayment', $permWrite('payments.edit'));
Router::post('/vouchers/payments/update/{id}', 'VoucherController@updatePayment', $permWrite('payments.edit'));
Router::post('/vouchers/payments/delete/{id}', 'VoucherController@deletePayment', $permWrite('payments.delete'));
Router::get('/vouchers/payments/delete/{id}', 'VoucherController@deletePayment', $permWrite('payments.delete'));

Router::get('/vouchers/journals', 'VoucherController@journalsIndex', $perm('journals.view'));
Router::get('/vouchers/journals/create', 'VoucherController@createJournal', $permWrite('journals.create'));
Router::post('/vouchers/journals/store', 'VoucherController@storeJournal', $permWrite('journals.create'));
Router::get('/vouchers/journals/view/{id}', 'VoucherController@viewJournal', $perm('journals.view'));
Router::get('/vouchers/journals/edit/{id}', 'VoucherController@editJournal', $permWrite('journals.edit'));
Router::post('/vouchers/journals/update/{id}', 'VoucherController@updateJournal', $permWrite('journals.edit'));
Router::post('/vouchers/journals/delete/{id}', 'VoucherController@deleteJournal', $permWrite('journals.delete'));
Router::get('/vouchers/journals/delete/{id}', 'VoucherController@deleteJournal', $permWrite('journals.delete'));

// Delivery Status Update Module (Completed Sales & Pre-Orders)
Router::get('/delivery-status', 'DeliveryStatusController@index', $perm('delivery_status.view'));
Router::post('/delivery-status/update', 'DeliveryStatusController@update', $perm('delivery_status.update'));
Router::get('/delivery-status/history/{id}', 'DeliveryStatusController@history', $perm('delivery_status.view'));

// Reports & Financial Statements
Router::get('/reports', 'ReportController@index', $perm('reports.view'));

// Sales Report Module Suite
Router::get('/reports/sales', 'SalesReportController@billWise', $perm('reports.view_sales'));
Router::get('/reports/sales/bill-wise', 'SalesReportController@billWise', $perm('reports.view_sales'));
Router::get('/reports/sales/bill-wise/export', 'SalesReportController@exportBillWise', $permAny(['reports.export_sales', 'reports.export']));
Router::get('/reports/sales/payments/{id}', 'SalesReportController@paymentHistory', $perm('reports.view_sales'));
Router::get('/reports/sales/item-wise', 'SalesReportController@itemWise', $perm('reports.view_sales'));
Router::get('/reports/sales/item-wise/export', 'SalesReportController@exportItemWise', $permAny(['reports.export_sales', 'reports.export']));
Router::get('/reports/sales/item-history/{id}', 'SalesReportController@itemSalesHistory', $perm('reports.view_sales'));
Router::get('/reports/sales/profit', 'SalesReportController@profit', $permAny(['reports.view_profit', 'sales.view_profit_margin']));
Router::get('/reports/profit-report', 'SalesReportController@profit', $permAny(['reports.view_profit', 'sales.view_profit_margin']));
Router::get('/reports/sales/profit/export', 'SalesReportController@exportProfit', $permAny(['reports.view_profit', 'sales.view_profit_margin']));
Router::get('/reports/sales/profit/invoice/{id}', 'SalesReportController@profitInvoice', $permAny(['reports.view_profit', 'sales.view_profit_margin']));
Router::get('/reports/sales/profit/invoice/{id}/export', 'SalesReportController@exportProfitInvoice', $permAny(['reports.view_profit', 'sales.view_profit_margin']));

// Purchase Report Module Suite
Router::get('/reports/purchases', 'PurchaseReportController@billWise', $perm('reports.view_purchases'));
Router::get('/reports/purchases/bill-wise', 'PurchaseReportController@billWise', $perm('reports.view_purchases'));
Router::get('/reports/purchases/bill-wise/export', 'PurchaseReportController@exportBillWise', $permAny(['reports.export_purchases', 'purchases.export', 'reports.export']));
Router::get('/reports/purchases/payments/{id}', 'PurchaseReportController@paymentHistory', $perm('reports.view_purchases'));
Router::get('/reports/purchases/item-wise', 'PurchaseReportController@itemWise', $perm('reports.view_purchases'));
Router::get('/reports/purchases/item-wise/export', 'PurchaseReportController@exportItemWise', $permAny(['reports.export_purchases', 'purchases.export', 'reports.export']));
Router::get('/reports/purchases/item-history/{id}', 'PurchaseReportController@itemPurchaseHistory', $perm('reports.view_purchases'));
Router::get('/reports/purchases/item-bill/{purchaseId}/{itemId}', 'PurchaseReportController@itemBillUnits', $perm('reports.view_purchases'));
Router::get('/reports/purchase/bill-wise', 'PurchaseReportController@billWise', $perm('reports.view_purchases'));
Router::get('/reports/purchase/item-wise', 'PurchaseReportController@itemWise', $perm('reports.view_purchases'));
Router::get('/reports/purchase-returns', 'PurchaseReportController@billWise', $perm('reports.view_purchases'));

// Outstanding Report Module Suite (Amount Receivable & Amount Payable — Party-wise Summary + Drill-Down)
Router::get('/reports/outstanding', 'OutstandingReportController@receivable', $permAny(['reports.view_sales', 'reports.view_purchases']));
Router::get('/reports/outstanding/receivable', 'OutstandingReportController@receivable', $perm('reports.view_sales'));
Router::get('/reports/outstanding/receivable/export', 'OutstandingReportController@exportReceivable', $permAny(['reports.export_sales', 'sales.export', 'reports.export']));
Router::get('/reports/outstanding/receivable/party/{id}', 'OutstandingReportController@receivableParty', $perm('reports.view_sales'));
Router::get('/reports/outstanding/receivable/party/{id}/export', 'OutstandingReportController@exportReceivableParty', $permAny(['reports.export_sales', 'sales.export', 'reports.export']));
Router::get('/reports/outstanding/payable', 'OutstandingReportController@payable', $perm('reports.view_purchases'));
Router::get('/reports/outstanding/payable/export', 'OutstandingReportController@exportPayable', $permAny(['reports.export_purchases', 'purchases.export', 'reports.export']));
Router::get('/reports/outstanding/payable/party/{id}', 'OutstandingReportController@payableParty', $perm('reports.view_purchases'));
Router::get('/reports/outstanding/payable/party/{id}/export', 'OutstandingReportController@exportPayableParty', $permAny(['reports.export_purchases', 'purchases.export', 'reports.export']));

// Accounts Reports Module Suite (7 Complete Accounting Reports)
Router::get('/reports/accounts/cash-book', 'AccountingReportController@cashBook', $perm('reports.view_cash_book'));
Router::get('/reports/accounts/bank-book', 'AccountingReportController@bankBook', $perm('reports.view_bank_book'));
Router::get('/reports/accounts/day-book', 'AccountingReportController@dayBook', $perm('reports.view_day_book'));
Router::get('/reports/accounts/ledger', 'AccountingReportController@ledger', $perm('reports.view_ledger'));
Router::get('/reports/accounts/profit-loss', 'AccountingReportController@profitAndLoss', $perm('reports.view_profit_loss'));
Router::get('/reports/accounts/trial-balance', 'AccountingReportController@trialBalance', $perm('reports.view_trial_balance'));
Router::get('/reports/accounts/balance-sheet', 'AccountingReportController@balanceSheet', $perm('reports.view_balance_sheet'));

// Legacy & Short Accounting Report Aliases
Router::get('/reports/cash-book', 'AccountingReportController@cashBook', $perm('reports.view_cash_book'));
Router::get('/reports/bank-book', 'AccountingReportController@bankBook', $perm('reports.view_bank_book'));
Router::get('/reports/day-book', 'AccountingReportController@dayBook', $perm('reports.view_day_book'));
Router::get('/reports/ledger', 'AccountingReportController@ledger', $perm('reports.view_ledger'));
Router::get('/reports/trial-balance', 'AccountingReportController@trialBalance', $perm('reports.view_trial_balance'));
Router::get('/reports/profit-loss', 'AccountingReportController@profitAndLoss', $perm('reports.view_profit_loss'));
Router::get('/reports/balance-sheet', 'AccountingReportController@balanceSheet', $perm('reports.view_balance_sheet'));
Router::get('/reports/item-profit', 'ReportController@itemProfit', $permAny(['reports.view_profit', 'sales.view_profit_margin']));
Router::get('/reports/stock', 'StockReportController@index', $perm('reports.view_stock'));
Router::get('/reports/stock-report', 'StockReportController@index', $perm('reports.view_stock'));
Router::get('/reports/stock/export', 'StockReportController@export', $permAny(['reports.export_stock', 'reports.export']));
Router::get('/reports/stock/history/{id}', 'StockReportController@history', $perm('reports.view_stock'));
Router::get('/reports/stock/history/{itemId}', 'StockReportController@history', $perm('reports.view_stock'));
Router::get('/reports/stock/history', 'StockReportController@history', $perm('reports.view_stock'));
Router::get('/reports/stock-history/{id}', 'StockReportController@history', $perm('reports.view_stock'));
Router::get('/reports/stock-history/{itemId}', 'StockReportController@history', $perm('reports.view_stock'));
Router::get('/reports/stock-history', 'StockReportController@history', $perm('reports.view_stock'));
Router::get('/reports/stock/history/{id}/export', 'StockReportController@exportHistory', $permAny(['reports.export_stock', 'reports.export']));
Router::get('/reports/stock/history/{itemId}/export', 'StockReportController@exportHistory', $permAny(['reports.export_stock', 'reports.export']));
Router::get('/reports/stock/history/export', 'StockReportController@exportHistory', $permAny(['reports.export_stock', 'reports.export']));
Router::get('/reports/gst', 'GstReportController@index', $perm('gst_reports.view'));
Router::get('/reports/gst/gstr1', 'GstReportController@gstr1', $perm('gst_reports.view'));
Router::get('/reports/gst/gstr3b', 'GstReportController@gstr3b', $perm('gst_reports.view'));
Router::get('/reports/gst/composition', 'GstReportController@composition', $perm('gst_reports.view'));
Router::get('/reports/gst/composition/export', 'GstReportController@exportComposition', $perm('gst_reports.view'));
Router::post('/reports/gst/composition/payment', 'GstReportController@recordCompositionPayment', $perm('gst_reports.view'));
Router::post('/reports/gst/composition/payment/cancel/{id}', 'GstReportController@cancelCompositionPayment', $perm('gst_reports.view'));

// Printing Invoices (A4, A5, Thermal)
Router::get('/invoices/print/{id}', 'InvoicePrintController@printInvoice', $perm('sales.print'));

// Bill Designs Gallery & Activation (Tenant Scoped)
Router::get('/settings/bill-designs', 'BillDesignController@gallery', $perm('settings.manage_bill_designs'));
Router::get('/settings/bill-designs/preview/{id}', 'BillDesignController@preview', $perm('settings.manage_bill_designs'));
Router::post('/settings/bill-designs/activate/{id}', 'BillDesignController@activate', $perm('settings.manage_bill_designs'));

// Custom Drag & Drop Invoice Designer & Portable .myslipdesign Import / Export
Router::get('/settings/bill-designs/designer', 'CustomBillDesignController@designer', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/save', 'CustomBillDesignController@save', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/activate/{id}', 'CustomBillDesignController@activate', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/deactivate', 'CustomBillDesignController@deactivate', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/duplicate/{id}', 'CustomBillDesignController@duplicate', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/delete/{id}', 'CustomBillDesignController@delete', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::get('/settings/bill-designs/custom/export/{id}', 'CustomBillDesignController@export', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/import/preview', 'CustomBillDesignController@importPreview', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/import/confirm', 'CustomBillDesignController@importConfirm', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::get('/settings/bill-designs/custom/preview/{id}', 'CustomBillDesignController@preview', $permAny(['settings.manage_bill_designs', 'settings.manage']));
Router::post('/settings/bill-designs/custom/preview-draft', 'CustomBillDesignController@previewDraft', $permAny(['settings.manage_bill_designs', 'settings.manage']));

// Bill Designs Tenant APIs
Router::get('/api/bill-designs', 'BillDesignApiController@index', $perm('settings.manage_bill_designs'));
Router::get('/api/bill-designs/{id}', 'BillDesignApiController@show', $perm('settings.manage_bill_designs'));
Router::get('/api/bill-designs/{id}/preview', 'BillDesignApiController@previewData', $perm('settings.manage_bill_designs'));
Router::post('/api/bill-designs/{id}/activate', 'BillDesignApiController@activate', $perm('settings.manage_bill_designs'));
Router::get('/api/company/bill-design-settings', 'BillDesignApiController@companySettings', $permAny(['settings.manage_bill_designs', 'sales.print']));
Router::get('/api/company/available-bill-designs', 'BillDesignApiController@availableDesigns', $perm('settings.manage_bill_designs'));

// Tenant Popups Delivery & Tracking APIs (Available to all active authenticated company users)
Router::get('/api/popups/active', 'TenantPopupApiController@active', $saasMiddlewares);
Router::post('/api/popups/interact', 'TenantPopupApiController@interact', $saasMiddlewares);

// Settings, Opening Stock, Backup
Router::get('/settings', 'SettingsController@index', $perm('settings.manage'));
Router::get('/settings/global', 'SettingsController@globalSettings', $perm('settings.manage'));
Router::post('/settings/global/update', 'SettingsController@updateGlobalSettings', $perm('settings.manage'));
Router::post('/settings/global/voucher-prefix', 'SettingsController@saveVoucherPrefixConfig', $perm('settings.manage'));
Router::post('/settings/global/sale-price-config', 'SettingsController@saveSalePriceConfig', $perm('settings.manage'));
Router::post('/settings/global/item-picture-storage', 'SettingsController@saveItemPictureStorageConfig', $perm('settings.manage'));

// Barcode-wise Item Picture Capture & Controlled Viewing Endpoints (Cloud & Offline/LAN)
Router::post('/api/barcode-pictures/stage', 'BarcodePictureController@stageUpload', $permAny(['purchases.create', 'purchases.edit']));
Router::post('/api/barcode-pictures/discard-stage', 'BarcodePictureController@discardStage', $permAny(['purchases.create', 'purchases.edit']));
Router::get('/api/barcode-pictures/stage-preview/{token}', 'BarcodePictureController@stagePreview', $permAny(['purchases.create', 'purchases.edit']));
Router::get('/api/barcode-pictures/{id}/meta', 'BarcodePictureController@meta', $permAny(['reports.view_purchases', 'purchases.view']));
Router::get('/api/barcode-pictures/{id}/image', 'BarcodePictureController@image', $permAny(['reports.view_purchases', 'purchases.view']));

// Settings -> Bulk Updations -> Import Items (Excel Bulk Import)
Router::get('/settings/bulk-updations/import-items', 'BulkUpdateController@importItems', $perm('items.create'));
Router::get('/settings/bulk-updations/import-items/template', 'BulkUpdateController@downloadItemTemplate', $perm('items.create'));
Router::post('/settings/bulk-updations/import-items/upload', 'BulkUpdateController@uploadItemFile', $perm('items.create'));
Router::post('/settings/bulk-updations/import-items/preview', 'BulkUpdateController@previewItemImport', $perm('items.create'));
Router::post('/settings/bulk-updations/import-items/confirm', 'BulkUpdateController@confirmItemImport', $perm('items.create'));

// Premium Barcode Management, Printer Configuration, Visual Designer & Print Engine
Router::get('/settings/barcode/config', 'BarcodeController@getConfig', $permAny(['barcode.view_config', 'barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/config', 'BarcodeController@saveConfig', $permAny(['barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/activate-license', 'BarcodeController@activateLicense', $permAny(['barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/printer-config', 'BarcodeController@savePrinterConfig', $permAny(['barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/printer-config/reset', 'BarcodeController@resetPrinterConfig', $permAny(['barcode.manage_config', 'settings.manage']));
Router::get('/settings/barcode/designer', 'BarcodeController@designer', $permAny(['barcode.design', 'barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/templates/save', 'BarcodeController@saveTemplate', $permAny(['barcode.design', 'barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/templates/duplicate', 'BarcodeController@duplicateTemplate', $permAny(['barcode.design', 'barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/templates/default', 'BarcodeController@setDefaultTemplate', $permAny(['barcode.design', 'barcode.manage_config', 'settings.manage']));
Router::post('/settings/barcode/templates/delete', 'BarcodeController@deleteTemplate', $permAny(['barcode.design', 'barcode.manage_config', 'settings.manage']));
Router::post('/barcode/assign-item', 'BarcodeController@assignItemBarcode', $permAny(['barcode.generate', 'items.edit', 'settings.manage']));
Router::post('/barcode/print', 'BarcodeController@printLabels', $permAny(['barcode.print', 'settings.manage']));
Router::get('/barcode/print-test', 'BarcodeController@printTest', $permAny(['barcode.print', 'barcode.design', 'barcode.manage_config', 'settings.manage']));
// Settings -> Financial Years (Indian FY Management, Provisional Opening, Reconciliation, Final Closing & Reopen)
Router::get('/settings/financial-years', 'FinancialYearController@index', $permAny(['fy.view', 'fy.close', 'settings.manage']));
Router::get('/settings/financial-years/switch/{id}', 'FinancialYearController@switchFy', $permAny(['fy.switch', 'fy.view', 'dashboard.view']));
Router::post('/settings/financial-years/create', 'FinancialYearController@create', $permAny(['fy.create', 'settings.manage']));
Router::get('/settings/financial-years/snapshot/{id}', 'FinancialYearController@snapshotDetails', $permAny(['fy.view', 'fy.reconcile', 'fy.close', 'settings.manage']));
Router::post('/settings/financial-years/reconcile/{id}', 'FinancialYearController@reconcile', $permAny(['fy.reconcile', 'fy.close', 'settings.manage']));
Router::get('/settings/financial-years/close/{id}', 'FinancialYearController@closeWizard', $permAny(['fy.close', 'settings.manage']));
Router::post('/settings/financial-years/close/{id}', 'FinancialYearController@executeClose', $permAny(['fy.close', 'settings.manage']));
Router::post('/settings/financial-years/reopen/{id}', 'FinancialYearController@reopen', $permAny(['fy.reopen', 'settings.manage']));
Router::post('/settings/financial-years/delete/{id}', 'FinancialYearController@delete', $permAny(['fy.create', 'fy.close', 'settings.manage']));
Router::get('/settings/financial-years/audit', 'FinancialYearController@auditLog', $permAny(['fy.view_audit', 'fy.view', 'settings.manage']));

Router::get('/settings/opening-stock', 'SettingsController@openingStock', $perm('items.adjust_stock'));
Router::get('/settings/opening-stock/create', 'SettingsController@openingStockCreate', $permWrite('items.adjust_stock'));
Router::post('/settings/opening-stock/store', 'SettingsController@saveOpeningStock', $permWrite('items.adjust_stock'));
Router::post('/settings/opening-stock', 'SettingsController@saveOpeningStock', $permWrite('items.adjust_stock'));
Router::get('/settings/opening-stock/view/{id}', 'SettingsController@openingStockView', $perm('items.adjust_stock'));
Router::get('/settings/opening-stock/edit/{id}', 'SettingsController@openingStockEdit', $permWrite('items.adjust_stock'));
Router::post('/settings/opening-stock/update/{id}', 'SettingsController@openingStockUpdate', $permWrite('items.adjust_stock'));
Router::post('/settings/opening-stock/delete/{id}', 'SettingsController@openingStockDelete', $permWrite('items.adjust_stock'));
Router::get('/settings/opening-stock/delete/{id}', 'SettingsController@openingStockDelete', $permWrite('items.adjust_stock'));
Router::get('/settings/company', 'SettingsController@company', $perm('settings.manage'));
Router::post('/settings/company/update', 'SettingsController@updateCompany', $perm('settings.manage'));
Router::post('/settings/company/gst-transition', 'SettingsController@recordGstTransition', $perm('settings.manage'));
Router::get('/settings/invoice', 'SettingsController@invoice', $perm('settings.manage_invoice'));
Router::post('/settings/invoice/update', 'SettingsController@updateInvoice', $perm('settings.manage_invoice'));
Router::get('/settings/whatsapp-template', 'SettingsController@whatsappTemplate', $perm('settings.manage_whatsapp'));
Router::post('/settings/whatsapp-template/update', 'SettingsController@updateWhatsappTemplate', $perm('settings.manage_whatsapp'));

// Team & User Management (Multi-User RBAC Module)
Router::get('/settings/users', 'UserManagementController@index', $permAny(['users.view', 'users.manage']));
Router::get('/settings/users/create', 'UserManagementController@create', $permAny(['users.create', 'users.manage']));
Router::post('/settings/users/store', 'UserManagementController@store', $permAny(['users.create', 'users.manage']));
Router::get('/settings/users/edit/{id}', 'UserManagementController@edit', $permAny(['users.edit', 'users.manage']));
Router::post('/settings/users/update/{id}', 'UserManagementController@update', $permAny(['users.edit', 'users.manage']));
Router::post('/settings/users/toggle-status/{id}', 'UserManagementController@toggleStatus', $permAny(['users.deactivate', 'users.manage']));
Router::post('/settings/users/delete/{id}', 'UserManagementController@delete', $permAny(['users.deactivate', 'users.manage']));
Router::post('/settings/users/reset-password/{id}', 'UserManagementController@resetPassword', $permAny(['users.reset_password', 'users.manage']));
Router::get('/settings/users/permissions/{id}', 'UserManagementController@permissions', $permAny(['users.manage_overrides', 'users.manage']));
Router::post('/settings/users/permissions/{id}', 'UserManagementController@savePermissions', $permAny(['users.manage_overrides', 'users.manage']));
Router::post('/settings/users/permissions/{id}/reset', 'UserManagementController@resetPermissions', $permAny(['users.manage_overrides', 'users.manage']));
Router::get('/settings/users/history/{id}', 'UserManagementController@history', $permAny(['users.view_history', 'users.revoke_sessions', 'users.manage']));
Router::post('/settings/users/revoke-session/{id}', 'UserManagementController@revokeSession', $permAny(['users.revoke_sessions', 'users.manage']));
Router::post('/settings/users/revoke-all-sessions/{id}', 'UserManagementController@revokeAllSessions', $permAny(['users.revoke_sessions', 'users.manage']));

// Role Management & Dynamic Permission Templates
Router::get('/settings/roles', 'RoleController@index', $permAny(['users.manage_roles', 'users.manage']));
Router::get('/settings/roles/create', 'RoleController@create', $permAny(['users.manage_roles', 'users.manage']));
Router::post('/settings/roles/store', 'RoleController@store', $permAny(['users.manage_roles', 'users.manage']));
Router::get('/settings/roles/edit/{id}', 'RoleController@edit', $permAny(['users.manage_roles', 'users.manage']));
Router::post('/settings/roles/update/{id}', 'RoleController@update', $permAny(['users.manage_roles', 'users.manage']));
Router::post('/settings/roles/duplicate/{id}', 'RoleController@duplicate', $permAny(['users.manage_roles', 'users.manage']));
Router::post('/settings/roles/delete/{id}', 'RoleController@delete', $permAny(['users.manage_roles', 'users.manage']));
Router::get('/settings/roles/users/{id}', 'RoleController@assignedUsers', $permAny(['users.manage_roles', 'users.manage']));

// Backup Routes
Router::get('/settings/backup', 'BackupController@index', $perm('backup.create'));
Router::get('/settings/backup/download', 'BackupController@download', $perm('backup.create'));
Router::post('/settings/backup/restore', 'BackupController@restore', $perm('backup.restore'));
Router::get('/backup', 'BackupController@index', $perm('backup.create'));
Router::get('/backup/download', 'BackupController@download', $perm('backup.create'));
Router::post('/backup/restore', 'BackupController@restore', $perm('backup.restore'));

// Subscription & Upgrade (Excluded from SubscriptionMiddleware so expired/suspended tenants can still view plans & pay via UPI QR)
$subViewMw = [AuthMiddleware::class, TenantMiddleware::class];
$subUpgradeMw = [AuthMiddleware::class, TenantMiddleware::class, PermissionMiddleware::require('settings.manage_subscription')];
Router::get('/subscription', 'SubscriptionController@index', $subViewMw);
Router::get('/subscription/plans', 'SubscriptionController@index', $subViewMw);
Router::get('/subscription/upi-checkout/{id}', 'SubscriptionController@upiCheckout', $subViewMw);
Router::post('/subscription/upi-submit', 'SubscriptionController@submitUpiPayment', $subViewMw);
Router::get('/subscription/payments/proof/{id}', 'SubscriptionController@viewOwnProof', $subViewMw);
Router::post('/subscription/upgrade/{id}', 'SubscriptionController@upgrade', $subUpgradeMw);

// Razorpay Online Checkout & Verification (Subscriptions, Renewals & Paid Bill Designs)
Router::post('/razorpay/order/subscription/{id}', 'RazorpayController@createSubscriptionOrder', $subViewMw);
Router::post('/razorpay/order/bill-design/{id}', 'RazorpayController@createBillDesignOrder', $perm('settings.manage_bill_designs'));
Router::post('/razorpay/verify', 'RazorpayController@verifyPayment', $subViewMw);

// -------------------------------------------------------------
// 4. SUPER ADMIN PORTAL (/sakadmin) — Strictly Isolated
// -------------------------------------------------------------
$superAdminMiddlewares = [AuthMiddleware::class, SuperAdminMiddleware::class];

Router::get('/sakadmin', 'SuperAdminController@dashboard', $superAdminMiddlewares);
Router::get('/sakadmin/dashboard', 'SuperAdminController@dashboard', $superAdminMiddlewares);
Router::post('/sakadmin/rbac/sync', 'SuperAdminController@syncRbacDatabase', $superAdminMiddlewares);
Router::get('/sakadmin/companies', 'SuperAdminController@companies', $superAdminMiddlewares);
Router::post('/sakadmin/companies/toggle/{id}', 'SuperAdminController@toggleCompanyStatus', $superAdminMiddlewares);
Router::post('/sakadmin/companies/delete/{id}', 'SuperAdminController@deleteCompany', $superAdminMiddlewares);
Router::post('/sakadmin/companies/subscription/{id}', 'SuperAdminController@updateCompanySubscription', $superAdminMiddlewares);
Router::get('/sakadmin/plans', 'SuperAdminController@plans', $superAdminMiddlewares);
Router::post('/sakadmin/plans/update/{id}', 'SuperAdminController@updatePlan', $superAdminMiddlewares);

// Super Admin Razorpay & Dynamic UPI QR Subscription Settings & Payment Verification
Router::get('/sakadmin/subscription-settings/upi', 'SuperAdminUpiPaymentController@upiSettings', $superAdminMiddlewares);
Router::post('/sakadmin/subscription-settings/upi', 'SuperAdminUpiPaymentController@saveUpiSettings', $superAdminMiddlewares);
Router::post('/sakadmin/subscription-settings/razorpay', 'SuperAdminUpiPaymentController@saveRazorpaySettings', $superAdminMiddlewares);
Router::post('/sakadmin/subscription-settings/razorpay/test', 'SuperAdminUpiPaymentController@testRazorpayConnection', $superAdminMiddlewares);
Router::get('/sakadmin/subscription-settings/upi/preview', 'SuperAdminUpiPaymentController@previewQr', $superAdminMiddlewares);
Router::get('/sakadmin/subscription-payments', 'SuperAdminUpiPaymentController@payments', $superAdminMiddlewares);
Router::get('/sakadmin/subscription-payments/proof/{id}', 'SuperAdminUpiPaymentController@viewProof', $superAdminMiddlewares);
Router::post('/sakadmin/subscription-payments/approve/{id}', 'SuperAdminUpiPaymentController@approve', $superAdminMiddlewares);
Router::post('/sakadmin/subscription-payments/reject/{id}', 'SuperAdminUpiPaymentController@reject', $superAdminMiddlewares);

// Super Admin Offline License Generator & Offline Tenants (MYSLIP Studio)
Router::get('/sakadmin/offline-licenses', 'SuperAdminOfflineLicenseController@index', $superAdminMiddlewares);
Router::get('/sakadmin/offline-licenses/lookup', 'SuperAdminOfflineLicenseController@lookupBySystemId', $superAdminMiddlewares);
Router::post('/sakadmin/offline-licenses/tenants/store', 'SuperAdminOfflineLicenseController@storeTenant', $superAdminMiddlewares);
Router::post('/sakadmin/offline-licenses/tenants/delete/{id}', 'SuperAdminOfflineLicenseController@deleteTenant', $superAdminMiddlewares);
Router::post('/sakadmin/offline-licenses/signing-key', 'SuperAdminOfflineLicenseController@saveSigningKey', $superAdminMiddlewares);
Router::post('/sakadmin/offline-licenses/generate', 'SuperAdminOfflineLicenseController@generate', $superAdminMiddlewares);
Router::get('/sakadmin/offline-licenses/download/{id}', 'SuperAdminOfflineLicenseController@download', $superAdminMiddlewares);
Router::post('/sakadmin/offline-licenses/revoke/{id}', 'SuperAdminOfflineLicenseController@revoke', $superAdminMiddlewares);
// Offline Barcode Add-On License Generator (/sakadmin/barcode-licenses)
Router::get('/sakadmin/barcode-licenses', 'SuperAdminBarcodeLicenseController@index', $superAdminMiddlewares);
Router::post('/sakadmin/barcode-licenses/decode', 'SuperAdminBarcodeLicenseController@decode', $superAdminMiddlewares);
Router::post('/sakadmin/barcode-licenses/generate', 'SuperAdminBarcodeLicenseController@generate', $superAdminMiddlewares);
Router::post('/sakadmin/barcode-licenses/revoke/{id}', 'SuperAdminBarcodeLicenseController@revoke', $superAdminMiddlewares);
Router::get('/sakadmin/users', 'SuperAdminController@users', $superAdminMiddlewares);
Router::post('/sakadmin/users/reset-password/{id}', 'SuperAdminController@resetUserPassword', $superAdminMiddlewares);
Router::get('/sakadmin/logs', 'SuperAdminController@logs', $superAdminMiddlewares);

// Super Admin Bill Design Management
Router::get('/sakadmin/bill-designs', 'SuperAdminBillDesignController@index', $superAdminMiddlewares);
Router::get('/sakadmin/bill-designs/create', 'SuperAdminBillDesignController@create', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/store', 'SuperAdminBillDesignController@store', $superAdminMiddlewares);
Router::get('/sakadmin/bill-designs/edit/{id}', 'SuperAdminBillDesignController@edit', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/update/{id}', 'SuperAdminBillDesignController@update', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/publish/{id}', 'SuperAdminBillDesignController@publish', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/unpublish/{id}', 'SuperAdminBillDesignController@unpublish', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/archive/{id}', 'SuperAdminBillDesignController@archive', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/duplicate/{id}', 'SuperAdminBillDesignController@duplicate', $superAdminMiddlewares);
Router::get('/sakadmin/bill-designs/preview/{id}', 'SuperAdminBillDesignController@preview', $superAdminMiddlewares);

// Super Admin Company Entitlements (Manual Paid Design Access Grant & Revoke)
Router::get('/sakadmin/bill-designs/entitlements', 'SuperAdminBillDesignController@entitlements', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/entitlements/grant', 'SuperAdminBillDesignController@grantAccess', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/entitlements/revoke/{id}', 'SuperAdminBillDesignController@revokeAccess', $superAdminMiddlewares);

// Super Admin WhatsApp Enquiry Settings
Router::get('/sakadmin/bill-designs/settings', 'SuperAdminBillDesignController@whatsappSettings', $superAdminMiddlewares);
Router::post('/sakadmin/bill-designs/settings', 'SuperAdminBillDesignController@updateWhatsappSettings', $superAdminMiddlewares);

// Super Admin Tenant Popups Management
Router::get('/sakadmin/popups', 'SuperAdminPopupController@index', $superAdminMiddlewares);
Router::get('/sakadmin/popups/create', 'SuperAdminPopupController@create', $superAdminMiddlewares);
Router::post('/sakadmin/popups/store', 'SuperAdminPopupController@store', $superAdminMiddlewares);
Router::get('/sakadmin/popups/edit/{id}', 'SuperAdminPopupController@edit', $superAdminMiddlewares);
Router::post('/sakadmin/popups/update/{id}', 'SuperAdminPopupController@update', $superAdminMiddlewares);
Router::post('/sakadmin/popups/toggle/{id}', 'SuperAdminPopupController@toggle', $superAdminMiddlewares);
Router::post('/sakadmin/popups/reset/{id}', 'SuperAdminPopupController@resetStats', $superAdminMiddlewares);
Router::post('/sakadmin/popups/delete/{id}', 'SuperAdminPopupController@delete', $superAdminMiddlewares);

// Legacy /admin route redirects to /sakadmin
Router::get('/admin', function() {
    \App\Core\Response::redirect('/sakadmin');
});
Router::get('/admin/{p1}', function($p1) {
    \App\Core\Response::redirect('/sakadmin/' . $p1);
});
Router::get('/admin/{p1}/{p2}', function($p1, $p2) {
    \App\Core\Response::redirect('/sakadmin/' . $p1 . '/' . $p2);
});
Router::get('/admin/{p1}/{p2}/{p3}', function($p1, $p2, $p3) {
    \App\Core\Response::redirect('/sakadmin/' . $p1 . '/' . $p2 . '/' . $p3);
});

// Super Admin Bill Design APIs
Router::post('/api/admin/bill-designs', 'BillDesignApiController@adminStore', $superAdminMiddlewares);
Router::put('/api/admin/bill-designs/{id}', 'BillDesignApiController@adminUpdate', $superAdminMiddlewares);
Router::post('/api/admin/bill-designs/{id}', 'BillDesignApiController@adminUpdate', $superAdminMiddlewares);
Router::post('/api/admin/bill-designs/{id}/publish', 'BillDesignApiController@adminPublish', $superAdminMiddlewares);
Router::post('/api/admin/bill-designs/{id}/unpublish', 'BillDesignApiController@adminUnpublish', $superAdminMiddlewares);
Router::post('/api/admin/bill-designs/{id}/archive', 'BillDesignApiController@adminArchive', $superAdminMiddlewares);
Router::post('/api/admin/bill-designs/{id}/duplicate', 'BillDesignApiController@adminDuplicate', $superAdminMiddlewares);
Router::post('/api/admin/company-template-access/grant', 'BillDesignApiController@adminGrantAccess', $superAdminMiddlewares);
Router::post('/api/admin/company-template-access/revoke', 'BillDesignApiController@adminRevokeAccess', $superAdminMiddlewares);
Router::get('/api/admin/company-template-access', 'BillDesignApiController@adminEntitlements', $superAdminMiddlewares);
Router::post('/api/admin/bill-design-settings', 'BillDesignApiController@adminSaveSettings', $superAdminMiddlewares);

// API aliases for /api/sakadmin
Router::post('/api/sakadmin/bill-designs', 'BillDesignApiController@adminStore', $superAdminMiddlewares);
Router::put('/api/sakadmin/bill-designs/{id}', 'BillDesignApiController@adminUpdate', $superAdminMiddlewares);
Router::post('/api/sakadmin/bill-designs/{id}', 'BillDesignApiController@adminUpdate', $superAdminMiddlewares);
Router::post('/api/sakadmin/bill-designs/{id}/publish', 'BillDesignApiController@adminPublish', $superAdminMiddlewares);
Router::post('/api/sakadmin/bill-designs/{id}/unpublish', 'BillDesignApiController@adminUnpublish', $superAdminMiddlewares);
Router::post('/api/sakadmin/bill-designs/{id}/archive', 'BillDesignApiController@adminArchive', $superAdminMiddlewares);
Router::post('/api/sakadmin/bill-designs/{id}/duplicate', 'BillDesignApiController@adminDuplicate', $superAdminMiddlewares);
Router::post('/api/sakadmin/company-template-access/grant', 'BillDesignApiController@adminGrantAccess', $superAdminMiddlewares);
Router::post('/api/sakadmin/company-template-access/revoke', 'BillDesignApiController@adminRevokeAccess', $superAdminMiddlewares);
Router::get('/api/sakadmin/company-template-access', 'BillDesignApiController@adminEntitlements', $superAdminMiddlewares);
Router::post('/api/sakadmin/bill-design-settings', 'BillDesignApiController@adminSaveSettings', $superAdminMiddlewares);
