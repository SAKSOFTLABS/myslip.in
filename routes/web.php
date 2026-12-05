<?php
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\TenantMiddleware;
use App\Middleware\SuperAdminMiddleware;
use App\Middleware\SubscriptionMiddleware;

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
Router::get('/download', 'LandingController@downloadApp');
Router::get('/download/app', 'LandingController@downloadApp');
Router::get('/download/exe', 'LandingController@downloadApp');
Router::get('/download/setup', 'LandingController@downloadApp');
Router::get('/download/zip', 'LandingController@downloadZip');

// -------------------------------------------------------------
// 2. TENANT ONBOARDING & COMPANY SWITCHING (Requires Login)
// -------------------------------------------------------------
Router::get('/company/create', 'CompanyController@create', [AuthMiddleware::class]);
Router::post('/company/store', 'CompanyController@store', [AuthMiddleware::class]);
Router::get('/company/switch', 'CompanyController@switchCompany', [AuthMiddleware::class]);
Router::get('/company/switch/{id}', 'CompanyController@selectCompany', [AuthMiddleware::class]);

// -------------------------------------------------------------
// 3. CORE SAAS ROUTES (Requires Auth + Tenant + Subscription)
// -------------------------------------------------------------
$saasMiddlewares = [AuthMiddleware::class, TenantMiddleware::class, SubscriptionMiddleware::class];

// Dashboard
Router::get('/dashboard', 'DashboardController@index', $saasMiddlewares);

// Items Master & Taxonomy
Router::get('/items', 'ItemController@index', $saasMiddlewares);
Router::get('/items/create', 'ItemController@create', $saasMiddlewares);
Router::post('/items/store', 'ItemController@store', $saasMiddlewares);
Router::post('/items/quick-store', 'ItemController@quickStore', $saasMiddlewares);
Router::get('/items/edit/{id}', 'ItemController@edit', $saasMiddlewares);
Router::post('/items/update/{id}', 'ItemController@update', $saasMiddlewares);
Router::get('/items/delete/{id}', 'ItemController@delete', $saasMiddlewares);
Router::get('/items/search', 'ItemController@search', $saasMiddlewares);
Router::get('/items/barcode/{code}', 'ItemController@findByBarcode', $saasMiddlewares);
Router::get('/units', 'ItemController@units', $saasMiddlewares);
Router::post('/units/store', 'ItemController@storeUnit', $saasMiddlewares);
Router::get('/units/delete/{id}', 'ItemController@deleteUnit', $saasMiddlewares);
Router::post('/groups/store', 'ItemController@storeGroup', $saasMiddlewares);
Router::get('/groups/delete/{id}', 'ItemController@deleteGroup', $saasMiddlewares);

// Customer Master
Router::get('/customers', 'CustomerController@index', $saasMiddlewares);
Router::get('/customers/create', 'CustomerController@create', $saasMiddlewares);
Router::post('/customers/store', 'CustomerController@store', $saasMiddlewares);
Router::post('/customers/quick-store', 'CustomerController@quickStore', $saasMiddlewares);
Router::get('/customers/edit/{id}', 'CustomerController@edit', $saasMiddlewares);
Router::post('/customers/update/{id}', 'CustomerController@update', $saasMiddlewares);
Router::get('/customers/delete/{id}', 'CustomerController@delete', $saasMiddlewares);
Router::get('/customers/ledger/{id}', 'CustomerController@ledger', $saasMiddlewares);

// Vendor Master
Router::get('/vendors', 'VendorController@index', $saasMiddlewares);
Router::get('/vendors/create', 'VendorController@create', $saasMiddlewares);
Router::post('/vendors/store', 'VendorController@store', $saasMiddlewares);
Router::post('/vendors/quick-store', 'VendorController@quickStore', $saasMiddlewares);
Router::get('/vendors/edit/{id}', 'VendorController@edit', $saasMiddlewares);
Router::post('/vendors/update/{id}', 'VendorController@update', $saasMiddlewares);
Router::get('/vendors/delete/{id}', 'VendorController@delete', $saasMiddlewares);
Router::get('/vendors/ledger/{id}', 'VendorController@ledger', $saasMiddlewares);

// Chart of Accounts Master
Router::get('/accounts', 'AccountController@index', $saasMiddlewares);
Router::get('/accounts/create', 'AccountController@create', $saasMiddlewares);
Router::post('/accounts/store', 'AccountController@store', $saasMiddlewares);
Router::post('/accounts/quick-store', 'AccountController@quickStore', $saasMiddlewares);
Router::get('/accounts/edit/{id}', 'AccountController@edit', $saasMiddlewares);
Router::post('/accounts/update/{id}', 'AccountController@update', $saasMiddlewares);
Router::get('/accounts/delete/{id}', 'AccountController@delete', $saasMiddlewares);
Router::get('/accounts/ledger/{id}', 'AccountController@ledger', $saasMiddlewares);

// Sales Invoices
Router::get('/sales', 'SalesController@index', $saasMiddlewares);
Router::get('/sales/create', 'SalesController@create', $saasMiddlewares);
Router::post('/sales/store', 'SalesController@store', $saasMiddlewares);
Router::get('/sales/view/{id}', 'SalesController@viewInvoice', $saasMiddlewares);
Router::get('/sales/edit/{id}', 'SalesController@edit', $saasMiddlewares);
Router::post('/sales/update/{id}', 'SalesController@update', $saasMiddlewares);
Router::get('/sales/delete/{id}', 'SalesController@delete', $saasMiddlewares);
Router::post('/sales/delete/{id}', 'SalesController@delete', $saasMiddlewares);
Router::post('/sales/cancel/{id}', 'SalesController@cancel', $saasMiddlewares);

// Purchase Bills
Router::get('/purchases', 'PurchaseController@index', $saasMiddlewares);
Router::get('/purchases/create', 'PurchaseController@create', $saasMiddlewares);
Router::post('/purchases/store', 'PurchaseController@store', $saasMiddlewares);
Router::get('/purchases/view/{id}', 'PurchaseController@viewBill', $saasMiddlewares);
Router::get('/purchases/edit/{id}', 'PurchaseController@edit', $saasMiddlewares);
Router::post('/purchases/update/{id}', 'PurchaseController@update', $saasMiddlewares);
Router::get('/purchases/delete/{id}', 'PurchaseController@delete', $saasMiddlewares);
Router::post('/purchases/delete/{id}', 'PurchaseController@delete', $saasMiddlewares);
Router::post('/purchases/cancel/{id}', 'PurchaseController@cancel', $saasMiddlewares);

// Returns (Credit / Debit Notes)
Router::get('/returns', 'ReturnController@salesIndex', $saasMiddlewares);
Router::get('/returns/sales', 'ReturnController@salesIndex', $saasMiddlewares);
Router::get('/returns/sales/create', 'ReturnController@createSalesReturn', $saasMiddlewares);
Router::post('/returns/sales/store', 'ReturnController@storeSalesReturn', $saasMiddlewares);
Router::get('/returns/purchases', 'ReturnController@purchasesIndex', $saasMiddlewares);
Router::get('/returns/purchases/create', 'ReturnController@createPurchaseReturn', $saasMiddlewares);
Router::post('/returns/purchases/store', 'ReturnController@storePurchaseReturn', $saasMiddlewares);
Router::get('/purchase-returns', 'ReturnController@purchasesIndex', $saasMiddlewares);

// Financial Vouchers (Receipts, Payments, Journals)
Router::get('/vouchers/receipts', 'VoucherController@receiptsIndex', $saasMiddlewares);
Router::get('/vouchers/receipts/create', 'VoucherController@createReceipt', $saasMiddlewares);
Router::post('/vouchers/receipts/store', 'VoucherController@storeReceipt', $saasMiddlewares);
Router::get('/vouchers/receipts/view/{id}', 'VoucherController@viewReceipt', $saasMiddlewares);
Router::get('/vouchers/receipts/edit/{id}', 'VoucherController@editReceipt', $saasMiddlewares);
Router::post('/vouchers/receipts/update/{id}', 'VoucherController@updateReceipt', $saasMiddlewares);
Router::post('/vouchers/receipts/delete/{id}', 'VoucherController@deleteReceipt', $saasMiddlewares);
Router::get('/vouchers/receipts/delete/{id}', 'VoucherController@deleteReceipt', $saasMiddlewares);

Router::get('/vouchers/payments', 'VoucherController@paymentsIndex', $saasMiddlewares);
Router::get('/vouchers/payments/create', 'VoucherController@createPayment', $saasMiddlewares);
Router::post('/vouchers/payments/store', 'VoucherController@storePayment', $saasMiddlewares);
Router::get('/vouchers/payments/view/{id}', 'VoucherController@viewPayment', $saasMiddlewares);
Router::get('/vouchers/payments/edit/{id}', 'VoucherController@editPayment', $saasMiddlewares);
Router::post('/vouchers/payments/update/{id}', 'VoucherController@updatePayment', $saasMiddlewares);
Router::post('/vouchers/payments/delete/{id}', 'VoucherController@deletePayment', $saasMiddlewares);
Router::get('/vouchers/payments/delete/{id}', 'VoucherController@deletePayment', $saasMiddlewares);

Router::get('/vouchers/journals', 'VoucherController@journalsIndex', $saasMiddlewares);
Router::get('/vouchers/journals/create', 'VoucherController@createJournal', $saasMiddlewares);
Router::post('/vouchers/journals/store', 'VoucherController@storeJournal', $saasMiddlewares);
Router::get('/vouchers/journals/view/{id}', 'VoucherController@viewJournal', $saasMiddlewares);
Router::get('/vouchers/journals/edit/{id}', 'VoucherController@editJournal', $saasMiddlewares);
Router::post('/vouchers/journals/update/{id}', 'VoucherController@updateJournal', $saasMiddlewares);
Router::post('/vouchers/journals/delete/{id}', 'VoucherController@deleteJournal', $saasMiddlewares);
Router::get('/vouchers/journals/delete/{id}', 'VoucherController@deleteJournal', $saasMiddlewares);

// Reports & Financial Statements
Router::get('/reports', 'ReportController@index', $saasMiddlewares);

// Sales Report Module Suite
Router::get('/reports/sales', 'SalesReportController@billWise', $saasMiddlewares);
Router::get('/reports/sales/bill-wise', 'SalesReportController@billWise', $saasMiddlewares);
Router::get('/reports/sales/bill-wise/export', 'SalesReportController@exportBillWise', $saasMiddlewares);
Router::get('/reports/sales/payments/{id}', 'SalesReportController@paymentHistory', $saasMiddlewares);
Router::get('/reports/sales/item-wise', 'SalesReportController@itemWise', $saasMiddlewares);
Router::get('/reports/sales/item-wise/export', 'SalesReportController@exportItemWise', $saasMiddlewares);
Router::get('/reports/sales/item-history/{id}', 'SalesReportController@itemSalesHistory', $saasMiddlewares);
Router::get('/reports/sales/profit', 'SalesReportController@profit', $saasMiddlewares);
Router::get('/reports/profit-report', 'SalesReportController@profit', $saasMiddlewares);
Router::get('/reports/sales/profit/export', 'SalesReportController@exportProfit', $saasMiddlewares);
Router::get('/reports/sales/profit/invoice/{id}', 'SalesReportController@profitInvoice', $saasMiddlewares);
Router::get('/reports/sales/profit/invoice/{id}/export', 'SalesReportController@exportProfitInvoice', $saasMiddlewares);

// Purchase Report Module Suite
Router::get('/reports/purchases', 'PurchaseReportController@billWise', $saasMiddlewares);
Router::get('/reports/purchases/bill-wise', 'PurchaseReportController@billWise', $saasMiddlewares);
Router::get('/reports/purchases/bill-wise/export', 'PurchaseReportController@exportBillWise', $saasMiddlewares);
Router::get('/reports/purchases/payments/{id}', 'PurchaseReportController@paymentHistory', $saasMiddlewares);
Router::get('/reports/purchases/item-wise', 'PurchaseReportController@itemWise', $saasMiddlewares);
Router::get('/reports/purchases/item-wise/export', 'PurchaseReportController@exportItemWise', $saasMiddlewares);
Router::get('/reports/purchases/item-history/{id}', 'PurchaseReportController@itemPurchaseHistory', $saasMiddlewares);
Router::get('/reports/purchase/bill-wise', 'PurchaseReportController@billWise', $saasMiddlewares);
Router::get('/reports/purchase/item-wise', 'PurchaseReportController@itemWise', $saasMiddlewares);
Router::get('/reports/purchase-returns', 'PurchaseReportController@billWise', $saasMiddlewares);

// Accounts Reports Module Suite (7 Complete Accounting Reports)
Router::get('/reports/accounts/cash-book', 'AccountingReportController@cashBook', $saasMiddlewares);
Router::get('/reports/accounts/bank-book', 'AccountingReportController@bankBook', $saasMiddlewares);
Router::get('/reports/accounts/day-book', 'AccountingReportController@dayBook', $saasMiddlewares);
Router::get('/reports/accounts/ledger', 'AccountingReportController@ledger', $saasMiddlewares);
Router::get('/reports/accounts/profit-loss', 'AccountingReportController@profitAndLoss', $saasMiddlewares);
Router::get('/reports/accounts/trial-balance', 'AccountingReportController@trialBalance', $saasMiddlewares);
Router::get('/reports/accounts/balance-sheet', 'AccountingReportController@balanceSheet', $saasMiddlewares);

// Legacy & Short Accounting Report Aliases
Router::get('/reports/cash-book', 'AccountingReportController@cashBook', $saasMiddlewares);
Router::get('/reports/bank-book', 'AccountingReportController@bankBook', $saasMiddlewares);
Router::get('/reports/day-book', 'AccountingReportController@dayBook', $saasMiddlewares);
Router::get('/reports/ledger', 'AccountingReportController@ledger', $saasMiddlewares);
Router::get('/reports/trial-balance', 'AccountingReportController@trialBalance', $saasMiddlewares);
Router::get('/reports/profit-loss', 'AccountingReportController@profitAndLoss', $saasMiddlewares);
Router::get('/reports/balance-sheet', 'AccountingReportController@balanceSheet', $saasMiddlewares);
Router::get('/reports/item-profit', 'ReportController@itemProfit', $saasMiddlewares);
Router::get('/reports/stock', 'StockReportController@index', $saasMiddlewares);
Router::get('/reports/stock-report', 'StockReportController@index', $saasMiddlewares);
Router::get('/reports/stock/export', 'StockReportController@export', $saasMiddlewares);
Router::get('/reports/stock/history/{id}', 'StockReportController@history', $saasMiddlewares);
Router::get('/reports/stock/history/{itemId}', 'StockReportController@history', $saasMiddlewares);
Router::get('/reports/stock/history', 'StockReportController@history', $saasMiddlewares);
Router::get('/reports/stock-history/{id}', 'StockReportController@history', $saasMiddlewares);
Router::get('/reports/stock-history/{itemId}', 'StockReportController@history', $saasMiddlewares);
Router::get('/reports/stock-history', 'StockReportController@history', $saasMiddlewares);
Router::get('/reports/stock/history/{id}/export', 'StockReportController@exportHistory', $saasMiddlewares);
Router::get('/reports/stock/history/{itemId}/export', 'StockReportController@exportHistory', $saasMiddlewares);
Router::get('/reports/stock/history/export', 'StockReportController@exportHistory', $saasMiddlewares);
Router::get('/reports/gst', 'GstReportController@index', $saasMiddlewares);
Router::get('/reports/gst/gstr1', 'GstReportController@gstr1', $saasMiddlewares);
Router::get('/reports/gst/gstr3b', 'GstReportController@gstr3b', $saasMiddlewares);

// Printing Invoices (A4, A5, Thermal)
Router::get('/invoices/print/{id}', 'InvoicePrintController@printInvoice', $saasMiddlewares);

// Bill Designs Gallery & Activation (Tenant Scoped)
Router::get('/settings/bill-designs', 'BillDesignController@gallery', $saasMiddlewares);
Router::get('/settings/bill-designs/preview/{id}', 'BillDesignController@preview', $saasMiddlewares);
Router::post('/settings/bill-designs/activate/{id}', 'BillDesignController@activate', $saasMiddlewares);

// Bill Designs Tenant APIs
Router::get('/api/bill-designs', 'BillDesignApiController@index', $saasMiddlewares);
Router::get('/api/bill-designs/{id}', 'BillDesignApiController@show', $saasMiddlewares);
Router::get('/api/bill-designs/{id}/preview', 'BillDesignApiController@previewData', $saasMiddlewares);
Router::post('/api/bill-designs/{id}/activate', 'BillDesignApiController@activate', $saasMiddlewares);
Router::get('/api/company/bill-design-settings', 'BillDesignApiController@companySettings', $saasMiddlewares);
Router::get('/api/company/available-bill-designs', 'BillDesignApiController@availableDesigns', $saasMiddlewares);

// Tenant Popups Delivery & Tracking APIs
Router::get('/api/popups/active', 'TenantPopupApiController@active', $saasMiddlewares);
Router::post('/api/popups/interact', 'TenantPopupApiController@interact', $saasMiddlewares);

// Settings, Backup & Team
Router::get('/settings', 'SettingsController@index', $saasMiddlewares);
Router::get('/settings/opening-stock', 'SettingsController@openingStock', $saasMiddlewares);
Router::get('/settings/opening-stock/create', 'SettingsController@openingStockCreate', $saasMiddlewares);
Router::post('/settings/opening-stock/store', 'SettingsController@saveOpeningStock', $saasMiddlewares);
Router::post('/settings/opening-stock', 'SettingsController@saveOpeningStock', $saasMiddlewares);
Router::get('/settings/opening-stock/view/{id}', 'SettingsController@openingStockView', $saasMiddlewares);
Router::get('/settings/opening-stock/edit/{id}', 'SettingsController@openingStockEdit', $saasMiddlewares);
Router::post('/settings/opening-stock/update/{id}', 'SettingsController@openingStockUpdate', $saasMiddlewares);
Router::post('/settings/opening-stock/delete/{id}', 'SettingsController@openingStockDelete', $saasMiddlewares);
Router::get('/settings/opening-stock/delete/{id}', 'SettingsController@openingStockDelete', $saasMiddlewares);
Router::get('/settings/company', 'SettingsController@company', $saasMiddlewares);
Router::post('/settings/company/update', 'SettingsController@updateCompany', $saasMiddlewares);
Router::get('/settings/invoice', 'SettingsController@invoice', $saasMiddlewares);
Router::post('/settings/invoice/update', 'SettingsController@updateInvoice', $saasMiddlewares);
Router::get('/settings/whatsapp-template', 'SettingsController@whatsappTemplate', $saasMiddlewares);
Router::post('/settings/whatsapp-template/update', 'SettingsController@updateWhatsappTemplate', $saasMiddlewares);
Router::get('/settings/users', 'SettingsController@users', $saasMiddlewares);
Router::get('/settings/backup', 'BackupController@index', $saasMiddlewares);
Router::get('/settings/backup/download', 'BackupController@download', $saasMiddlewares);
Router::post('/settings/backup/restore', 'BackupController@restore', $saasMiddlewares);

// Backup Direct Routes
Router::get('/backup', 'BackupController@index', $saasMiddlewares);
Router::get('/backup/download', 'BackupController@download', $saasMiddlewares);
Router::post('/backup/restore', 'BackupController@restore', $saasMiddlewares);

// Subscription & Upgrade
Router::get('/subscription', 'SubscriptionController@index', [AuthMiddleware::class, TenantMiddleware::class]);
Router::get('/subscription/plans', 'SubscriptionController@index', [AuthMiddleware::class, TenantMiddleware::class]);
Router::post('/subscription/upgrade/{id}', 'SubscriptionController@upgrade', [AuthMiddleware::class, TenantMiddleware::class]);

// -------------------------------------------------------------
// 4. SUPER ADMIN PORTAL (/sakadmin)
// -------------------------------------------------------------
$superAdminMiddlewares = [AuthMiddleware::class, SuperAdminMiddleware::class];

Router::get('/sakadmin', 'SuperAdminController@dashboard', $superAdminMiddlewares);
Router::get('/sakadmin/dashboard', 'SuperAdminController@dashboard', $superAdminMiddlewares);
Router::get('/sakadmin/companies', 'SuperAdminController@companies', $superAdminMiddlewares);
Router::post('/sakadmin/companies/toggle/{id}', 'SuperAdminController@toggleCompanyStatus', $superAdminMiddlewares);
Router::post('/sakadmin/companies/delete/{id}', 'SuperAdminController@deleteCompany', $superAdminMiddlewares);
Router::post('/sakadmin/companies/subscription/{id}', 'SuperAdminController@updateCompanySubscription', $superAdminMiddlewares);
Router::get('/sakadmin/plans', 'SuperAdminController@plans', $superAdminMiddlewares);
Router::post('/sakadmin/plans/update/{id}', 'SuperAdminController@updatePlan', $superAdminMiddlewares);
Router::get('/sakadmin/users', 'SuperAdminController@users', $superAdminMiddlewares);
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
