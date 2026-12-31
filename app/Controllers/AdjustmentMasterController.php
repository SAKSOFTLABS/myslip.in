<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\BillAdjustmentService;
use InvalidArgumentException;

/**
 * Adjustment Master Controller (/adjustments)
 * Manages configurable Bill Adjustments / Additional Charges particulars per company.
 */
class AdjustmentMasterController extends Controller
{
    public function index(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->flash('danger', 'Please select an active company first.');
            $this->redirect('/dashboard');
            return;
        }

        BillAdjustmentService::ensureDefaultsForCompany($companyId);
        $masters = BillAdjustmentService::getMasters($companyId, null, false);
        $accounts = BillAdjustmentService::getSelectableAccounts($companyId);

        $this->view('masters.adjustments.index', [
            'pageTitle' => 'Bill Adjustments Master',
            'masters' => $masters,
            'accounts' => $accounts,
            'calcBases' => BillAdjustmentService::CALC_BASES,
            'gstTreatments' => BillAdjustmentService::GST_TREATMENTS,
            'applicableVouchers' => BillAdjustmentService::APPLICABLE_VOUCHERS,
        ]);
    }

    public function store(): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            $id = BillAdjustmentService::saveMaster($companyId, $userId, $this->request->all());
            AuditLog::log('Adjustment Master Created', 'Adjustments', $id, [
                'name' => trim((string)$this->request->input('name', '')),
                'nature' => (string)$this->request->input('nature', ''),
            ]);
            $this->flash('success', 'Adjustment particular created successfully.');
        } catch (InvalidArgumentException $e) {
            $this->flash('danger', $e->getMessage());
        } catch (\Throwable $e) {
            error_log('AdjustmentMasterController::store error: ' . $e->getMessage());
            $this->flash('danger', 'Failed to create adjustment particular: ' . $e->getMessage());
        }

        $this->redirect('/adjustments');
    }

    public function update(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            BillAdjustmentService::saveMaster($companyId, $userId, $this->request->all(), $id);
            AuditLog::log('Adjustment Master Updated', 'Adjustments', $id, [
                'name' => trim((string)$this->request->input('name', '')),
                'nature' => (string)$this->request->input('nature', ''),
            ]);
            $this->flash('success', 'Adjustment particular updated successfully.');
        } catch (InvalidArgumentException $e) {
            $this->flash('danger', $e->getMessage());
        } catch (\Throwable $e) {
            error_log('AdjustmentMasterController::update error: ' . $e->getMessage());
            $this->flash('danger', 'Failed to update adjustment particular: ' . $e->getMessage());
        }

        $this->redirect('/adjustments');
    }

    public function toggle(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        try {
            $isActive = BillAdjustmentService::toggleMaster($companyId, $id, $userId);
            AuditLog::log('Adjustment Master Toggled', 'Adjustments', $id, ['is_active' => $isActive]);
            $this->flash('success', 'Adjustment particular ' . ($isActive ? 'activated' : 'deactivated') . '.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/adjustments');
    }

    public function delete(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);

        try {
            BillAdjustmentService::deleteMaster($companyId, $id);
            AuditLog::log('Adjustment Master Deleted', 'Adjustments', $id, []);
            $this->flash('success', 'Adjustment particular deleted successfully.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/adjustments');
    }
}
