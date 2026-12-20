<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\BarcodeLicenseService;

/**
 * Cloud Super Admin — Offline Barcode Feature License Generator & Ledger (/sakadmin/barcode-licenses)
 *
 * Decodes a customer's System+Company Unique Barcode Request Key (`MSBC1-...`) from Myslip Offline
 * to show full company details, then issues a 26-char signed Barcode License Key (`MYBCL1-XXXX-XXXX-XXXX-XXXX`).
 */
class SuperAdminBarcodeLicenseController extends Controller
{
    public function index(): void
    {
        BarcodeLicenseService::ensureSuperAdminTable();
        $db = Database::getInstance();

        $search = trim((string)$this->request->input('search', ''));
        $sql = "SELECT bl.*, u.full_name AS issued_by_name
                FROM `offline_barcode_licenses` bl
                LEFT JOIN `users` u ON u.id = bl.issued_by";
        $params = [];
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= " WHERE bl.system_id LIKE :s1 OR bl.company_name LIKE :s2 OR bl.license_id LIKE :s3 OR bl.mobile LIKE :s4 OR bl.gstin LIKE :s5 OR bl.license_key LIKE :s6";
            $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like, 's5' => $like, 's6' => $like];
        }
        $sql .= " ORDER BY bl.id DESC LIMIT 200";
        $licenses = $db->fetchAll($sql, $params);

        $newlyGenerated = Session::get('_last_generated_barcode_license');
        Session::remove('_last_generated_barcode_license');

        $stats = [
            'total' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_barcode_licenses`"),
            'active' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_barcode_licenses` WHERE `status` = 'active' AND (`expiry_date` IS NULL OR `expiry_date` >= CURDATE())"),
            'lifetime' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_barcode_licenses` WHERE `status` = 'active' AND `validity_type` = 'lifetime'"),
            'revenue' => (float)$db->fetchValue("SELECT COALESCE(SUM(`amount_collected`), 0) FROM `offline_barcode_licenses` WHERE `status` = 'active'"),
        ];

        $this->view('superadmin.barcode_licenses', [
            'pageTitle' => 'Offline Barcode License Generator',
            'licenses' => $licenses,
            'stats' => $stats,
            'search' => $search,
            'newlyGenerated' => $newlyGenerated,
        ], 'superadmin');
    }

    /**
     * POST /sakadmin/barcode-licenses/decode — Live AJAX decode of Unique Request Key (`MSBC1-...`)
     */
    public function decode(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        BarcodeLicenseService::ensureSuperAdminTable();
        $rawCode = trim((string)$this->request->input('request_code', ''));
        if ($rawCode === '') {
            $this->jsonError('Please paste the customer Unique Barcode Request Key.', [], 422);
            return;
        }

        try {
            $decoded = BarcodeLicenseService::decodeCompanyRequestKey($rawCode);
            $db = Database::getInstance();
            $previous = $db->fetchAll(
                "SELECT `id`, `license_id`, `validity_type`, `expiry_date`, `license_key`, `status`, `created_at`
                 FROM `offline_barcode_licenses`
                 WHERE `system_id` = :sid AND `company_local_id` = :cid
                 ORDER BY `id` DESC LIMIT 5",
                ['sid' => $decoded['system_id'], 'cid' => (int)$decoded['company_id']]
            );
            $decoded['existing_licenses'] = $previous;

            $this->jsonSuccess('Company details decoded successfully.', $decoded);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    /**
     * POST /sakadmin/barcode-licenses/generate — Generate 26-char signed Offline Barcode License Key
     */
    public function generate(): void
    {
        $this->validateCsrf();
        BarcodeLicenseService::ensureSuperAdminTable();
        $db = Database::getInstance();

        $rawCode = trim((string)$this->request->input('request_code', ''));
        if ($rawCode === '') {
            $this->flash('danger', 'Please paste the customer Unique Barcode Request Key (MSBC1-...).');
            $this->redirect('/sakadmin/barcode-licenses');
            return;
        }

        try {
            $decoded = BarcodeLicenseService::decodeCompanyRequestKey($rawCode);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/sakadmin/barcode-licenses');
            return;
        }

        $validityType = trim((string)$this->request->input('validity_type', 'lifetime'));
        if (!in_array($validityType, ['lifetime', '1_month', '6_months', '1_year', 'custom'], true)) {
            $validityType = 'lifetime';
        }

        $expiryDate = null;
        if ($validityType === '1_month') {
            $expiryDate = date('Y-m-d', strtotime('+1 month'));
        } elseif ($validityType === '6_months') {
            $expiryDate = date('Y-m-d', strtotime('+6 months'));
        } elseif ($validityType === '1_year') {
            $expiryDate = date('Y-m-d', strtotime('+1 year'));
        } elseif ($validityType === 'custom') {
            $expiryDate = parseDateToDb((string)$this->request->input('expiry_date', ''));
            if (!$expiryDate || $expiryDate < date('Y-m-d')) {
                $this->flash('danger', 'Please select a valid future custom expiry date.');
                $this->redirect('/sakadmin/barcode-licenses');
                return;
            }
        }

        $amountCollected = round(max(0.0, (float)$this->request->input('amount_collected', 0)), 2);
        $paymentRef = trim((string)$this->request->input('payment_reference', ''));
        $notes = trim((string)$this->request->input('notes', ''));

        try {
            $licenseKey = BarcodeLicenseService::generateBarcodeLicenseKey(
                $decoded['system_id'],
                (int)$decoded['company_id'],
                $expiryDate
            );

            $licenseId = 'BCL-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            $db->execute(
                "INSERT INTO `offline_barcode_licenses`
                 (`license_id`, `request_code`, `system_id`, `company_local_id`, `company_name`, `mobile`, `gstin`, `city`, `state`, `validity_type`, `expiry_date`, `amount_collected`, `payment_reference`, `license_key`, `status`, `notes`, `issued_by`, `created_at`)
                 VALUES
                 (:lid, :rc, :sid, :cid, :cname, :mob, :gst, :ct, :st, :vtype, :exp, :amt, :pref, :lkey, 'active', :notes, :uid, NOW())",
                [
                    'lid' => $licenseId,
                    'rc' => $decoded['request_key'],
                    'sid' => $decoded['system_id'],
                    'cid' => (int)$decoded['company_id'],
                    'cname' => $decoded['company_name'],
                    'mob' => $decoded['mobile'] !== '' ? $decoded['mobile'] : null,
                    'gst' => $decoded['gstin'] !== '' ? $decoded['gstin'] : null,
                    'ct' => $decoded['city'] !== '' ? $decoded['city'] : null,
                    'st' => $decoded['state'] !== '' ? $decoded['state'] : null,
                    'vtype' => $validityType,
                    'exp' => $expiryDate,
                    'amt' => $amountCollected,
                    'pref' => $paymentRef !== '' ? $paymentRef : null,
                    'lkey' => $licenseKey,
                    'notes' => $notes !== '' ? $notes : null,
                    'uid' => Session::getUserId(),
                ]
            );

            $newId = (int)$db->lastInsertId();
            AuditLog::log('Offline Barcode License Generated', 'SuperAdmin', $newId, [
                'license_id' => $licenseId,
                'system_id' => $decoded['system_id'],
                'company_local_id' => (int)$decoded['company_id'],
                'company_name' => $decoded['company_name'],
                'validity_type' => $validityType,
                'expiry_date' => $expiryDate,
                'amount_collected' => $amountCollected,
            ]);

            Session::set('_last_generated_barcode_license', [
                'id' => $newId,
                'license_id' => $licenseId,
                'system_id' => $decoded['system_id'],
                'company_id' => (int)$decoded['company_id'],
                'company_name' => $decoded['company_name'],
                'mobile' => $decoded['mobile'],
                'gstin' => $decoded['gstin'],
                'city' => $decoded['city'],
                'state' => $decoded['state'],
                'validity_type' => $validityType,
                'expiry_date' => $expiryDate,
                'amount_collected' => $amountCollected,
                'license_key' => $licenseKey,
            ]);

            $this->flash('success', "Offline Barcode License [{$licenseId}] generated for {$decoded['company_name']}.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to generate Barcode License: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/barcode-licenses');
    }

    /**
     * POST /sakadmin/barcode-licenses/revoke/{id}
     */
    public function revoke(int $id): void
    {
        $this->validateCsrf();
        BarcodeLicenseService::ensureSuperAdminTable();
        $db = Database::getInstance();

        $db->execute(
            "UPDATE `offline_barcode_licenses`
             SET `status` = 'revoked', `revoked_by` = :uid, `revoked_at` = NOW()
             WHERE `id` = :id",
            ['uid' => Session::getUserId(), 'id' => $id]
        );

        AuditLog::log('Offline Barcode License Revoked', 'SuperAdmin', $id, []);
        $this->flash('warning', 'Barcode license marked as revoked in Super Admin ledger.');
        $this->redirect('/sakadmin/barcode-licenses');
    }
}
