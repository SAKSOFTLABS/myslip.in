<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Services\FinancialYearMigrationService;
use App\Services\FinancialYearService;
use App\Services\FyOpeningSnapshotService;
use App\Services\FyReconciliationService;
use App\Services\FyClosingService;

/**
 * Financial Year Closing, Provisional Opening & Reconciliation Console Controller
 * Shared across Cloud SaaS, Offline Standalone, and Offline LAN Editions.
 */
class FinancialYearController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        FinancialYearMigrationService::ensureSchemaAndPermissions();
    }

    /**
     * Settings -> Financial Years Dashboard
     */
    public function index(): void
    {
        $companyId = (int)Session::getCompanyId();
        $activeFyId = (int)(Session::getFinancialYearId() ?? 0);
        $fys = FinancialYearService::getCompanyFinancialYears($companyId);

        // Attach active snapshot header summary & transaction counts per FY
        $db = \App\Core\Database::getInstance();
        foreach ($fys as &$fy) {
            $fid = (int)$fy['id'];
            $fy['active_snapshot'] = FyOpeningSnapshotService::getActiveSnapshot($companyId, $fid);
            $fy['sales_count'] = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `sales` WHERE `company_id` = :cid AND `financial_year_id` = :fid AND `status` = 'active'",
                ['cid' => $companyId, 'fid' => $fid]
            );
            $fy['purchases_count'] = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `purchases` WHERE `company_id` = :cid AND `financial_year_id` = :fid AND `status` = 'active'",
                ['cid' => $companyId, 'fid' => $fid]
            );
            $fy['pending_conflicts'] = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `fy_reconciliation_adjustments`
                 WHERE `company_id` = :cid AND `target_fy_id` = :fid AND `impact_severity` = 'conflict' AND `resolved_status` = 'needs_review'",
                ['cid' => $companyId, 'fid' => $fid]
            );
            $delCheck = FinancialYearService::getDeletionCheck($companyId, $fid);
            $fy['can_delete'] = !empty($delCheck['can_delete']);
            $fy['delete_block_reason'] = (string)($delCheck['reason'] ?? '');
        }
        unset($fy);

        // Suggest next sequential Indian FY start year for the "Create Financial Year" modal
        $todayFy = FinancialYearService::resolveIndianFyForDate(date('Y-m-d'));
        $suggestedStartYear = $todayFy['start_year'];
        if (!empty($fys)) {
            $latestStart = (int)substr((string)$fys[0]['start_date'], 0, 4);
            $suggestedStartYear = $latestStart + 1;
        }

        $recentAudit = FinancialYearService::getAuditEvents($companyId, null, 15);

        $this->view('settings.financial_years.index', [
            'pageTitle' => 'Financial Years & Closing Management',
            'financialYears' => $fys,
            'activeFyId' => $activeFyId,
            'suggestedStartYear' => $suggestedStartYear,
            'recentAudit' => $recentAudit,
        ]);
    }

    /**
     * Switch active session Financial Year (Navbar Dropdown or Console button)
     */
    public function switchFy(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        $userId = Session::getUserId();
        $isSuperAdmin = Session::isSuperAdmin();

        try {
            $fy = FinancialYearService::switchActiveFinancialYear($companyId, $id, $userId, $isSuperAdmin);
            $suffix = FinancialYearService::isLocked($fy) ? ' (Closed — Read-Only Mode)' : '';
            $this->flash('success', "Switched active Financial Year to FY {$fy['fy_name']}{$suffix}.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '' && str_starts_with($ref, url()) && !str_contains($ref, '/switch/')) {
            header('Location: ' . $ref);
            exit;
        }
        $this->redirect('/dashboard');
    }

    /**
     * Create a new Indian Financial Year (with optional provisional opening snapshot)
     */
    public function create(): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $userId = Session::getUserId();

        $startYear = (int)$this->request->input('start_year', 0);
        $setCurrent = !empty($this->request->input('set_current'));
        $generateOpening = $this->request->input('generate_opening', '1') === '1';

        try {
            $res = FinancialYearService::createFinancialYear(
                $companyId,
                $startYear,
                $userId,
                $setCurrent,
                $generateOpening,
                'Manual Financial Year creation from Settings'
            );
            $fy = $res['fy'];
            if (empty($res['created'])) {
                $this->flash('info', "Financial Year {$fy['fy_name']} already exists.");
            } else {
                if ($setCurrent) {
                    Session::setFinancialYear($fy);
                }
                $this->flash('success', "Financial Year {$fy['fy_name']} created successfully with opening balances initialized.");
            }
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/settings/financial-years');
    }

    /**
     * Inspect Versioned Opening Balances, Invoice-Wise Outstandings, Batch Barcode Stock & Reconciliation Deltas
     */
    public function snapshotDetails(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        $fy = FinancialYearService::getById($companyId, $id);
        if (!$fy) {
            $this->flash('danger', 'Financial Year not found.');
            $this->redirect('/settings/financial-years');
            return;
        }

        $snapId = (int)$this->request->input('snapshot_id', 0);
        $details = FyOpeningSnapshotService::getSnapshotDetails($companyId, $id, $snapId > 0 ? $snapId : null);
        $prevFy = !empty($fy['previous_fy_id'])
            ? FinancialYearService::getById($companyId, (int)$fy['previous_fy_id'])
            : null;

        $this->view('settings.financial_years.snapshot', [
            'pageTitle' => "Opening Balances & Carry-Forward — FY {$fy['fy_name']}",
            'fy' => $fy,
            'prevFy' => $prevFy,
            'details' => $details,
        ]);
    }

    /**
     * Sync / Reconcile Provisional Opening Balances for target FY `$id` from its previous FY
     */
    public function reconcile(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $userId = Session::getUserId();

        $targetFy = FinancialYearService::getById($companyId, $id);
        if (!$targetFy) {
            $this->flash('danger', 'Target Financial Year not found.');
            $this->redirect('/settings/financial-years');
            return;
        }
        if (empty($targetFy['previous_fy_id'])) {
            $this->flash('warning', "FY {$targetFy['fy_name']} is the initial Financial Year and has no previous year to reconcile from.");
            $this->redirect('/settings/financial-years');
            return;
        }
        if (FinancialYearService::isLocked($targetFy)) {
            $this->flash('danger', "Cannot reconcile opening balances of closed FY {$targetFy['fy_name']}.");
            $this->redirect('/settings/financial-years');
            return;
        }

        $reason = trim((string)$this->request->input('reason', ''));
        if ($reason === '') {
            $reason = "Manual Opening Balance Sync / Reconciliation for FY {$targetFy['fy_name']}";
        }

        try {
            $sourceFy = FinancialYearService::getById($companyId, (int)$targetFy['previous_fy_id']);
            $snapType = ($sourceFy && FinancialYearService::isLocked($sourceFy)) ? 'final' : 'reconciled';
            $result = FyReconciliationService::reconcile(
                $companyId,
                (int)$targetFy['previous_fy_id'],
                $id,
                $snapType,
                $userId,
                $reason
            );

            // Refresh session if user is currently on this FY
            if ((int)Session::getFinancialYearId() === $id) {
                $updatedFy = FinancialYearService::getById($companyId, $id);
                if ($updatedFy) {
                    Session::setFinancialYear($updatedFy);
                }
            }

            $ver = (int)($result['snapshot']['version_no'] ?? 1);
            $adjCount = (int)($result['counts']['total'] ?? 0);
            $conflicts = (int)($result['counts']['conflict'] ?? 0);

            if ($conflicts > 0) {
                $this->flash('warning', "Opening Snapshot v{$ver} generated ({$adjCount} change(s) logged, including {$conflicts} over-allocation conflict(s) requiring review). All new-year vouchers were preserved intact.");
            } else {
                $this->flash('success', "Opening Balances reconciled cleanly! Snapshot v{$ver} is now active ({$adjCount} adjustment(s) recorded).");
            }
            $this->redirect('/settings/financial-years/snapshot/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', 'Reconciliation failed: ' . $e->getMessage());
            $this->redirect('/settings/financial-years');
        }
    }

    /**
     * Final Closing Pre-Check & Confirmation Wizard
     */
    public function closeWizard(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        $fy = FinancialYearService::getById($companyId, $id);
        if (!$fy) {
            $this->flash('danger', 'Financial Year not found.');
            $this->redirect('/settings/financial-years');
            return;
        }
        if (FinancialYearService::isLocked($fy)) {
            $this->flash('info', "Financial Year {$fy['fy_name']} is already closed.");
            $this->redirect('/settings/financial-years');
            return;
        }

        try {
            $health = FyClosingService::runPreCloseHealthCheck($companyId, $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/settings/financial-years');
            return;
        }

        $this->view('settings.financial_years.close_wizard', [
            'pageTitle' => "Final Closing Wizard — FY {$fy['fy_name']}",
            'fy' => $fy,
            'health' => $health,
        ]);
    }

    /**
     * Execute Final Closing of `$id`
     */
    public function executeClose(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $userId = Session::getUserId();

        $transferAccId = (int)$this->request->input('profit_transfer_account_id', 0);
        $ackWarnings = !empty($this->request->input('acknowledge_warnings'));
        $notes = trim((string)$this->request->input('closing_notes', ''));

        try {
            $res = FyClosingService::closeFinancialYear(
                $companyId,
                $id,
                $transferAccId,
                $userId,
                $ackWarnings,
                $notes
            );

            $closedFy = $res['closed_fy'];
            $nextFy = $res['successor_fy'];

            // If user was on the just-closed FY, refresh session metadata so read-only lock takes effect immediately
            if ((int)Session::getFinancialYearId() === $id && $closedFy) {
                Session::setFinancialYear($closedFy);
            }

            $this->flash(
                'success',
                "Financial Year {$closedFy['fy_name']} has been formally CLOSED & LOCKED. Final Opening Balances for FY {$nextFy['fy_name']} (v" . ($res['reconciliation']['snapshot']['version_no'] ?? 1) . ") are now locked!"
            );
            $this->redirect('/settings/financial-years');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/settings/financial-years/close/' . $id);
        }
    }

    /**
     * Authorized Reopen of Closed Financial Year `$id`
     */
    public function reopen(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $userId = Session::getUserId();
        $reason = trim((string)$this->request->input('reopen_reason', ''));

        try {
            $reopened = FyClosingService::reopenFinancialYear($companyId, $id, $reason, $userId);
            if ((int)Session::getFinancialYearId() === $id && $reopened) {
                Session::setFinancialYear($reopened);
            }
            $this->flash('warning', "Financial Year {$reopened['fy_name']} has been REOPENED for audit adjustments. Remember to re-close and reconcile the next Financial Year when finished.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/settings/financial-years');
    }

    /**
     * Delete an empty, open leaf Financial Year
     */
    public function delete(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $userId = Session::getUserId();

        try {
            $res = FinancialYearService::deleteFinancialYear($companyId, $id, $userId);
            // If deleted FY was active in user's session, switch session cleanly to fallback FY
            if ((int)Session::getFinancialYearId() === $id && !empty($res['fallback_fy'])) {
                Session::setFinancialYear($res['fallback_fy']);
            }
            $this->flash('success', "Financial Year {$res['deleted_fy_name']} has been deleted.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/settings/financial-years');
    }

    /**
     * Full Immutable Financial Year Audit Trail
     */
    public function auditLog(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filterFyId = (int)$this->request->input('fy_id', 0);
        $fys = FinancialYearService::getCompanyFinancialYears($companyId);
        $events = FinancialYearService::getAuditEvents($companyId, $filterFyId > 0 ? $filterFyId : null, 250);

        $this->view('settings.financial_years.audit', [
            'pageTitle' => 'Financial Year Audit & Closing History',
            'financialYears' => $fys,
            'filterFyId' => $filterFyId,
            'events' => $events,
        ]);
    }
}
