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
 * Accepts a customer's 26-char Barcode System Key (`MYSLPB-XXXX-XXXX-XXXX-XXXX`, with fixed `MYSLPB` prefix)
 * or pasted WhatsApp snippet, auto-resolves company details from Super Admin ledgers, and issues
 * a 26-char HMAC-SHA256 signed Barcode License Key (`MYBCL1-XXXX-XXXX-XXXX-XXXX`).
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
            $sql .= " WHERE bl.request_code LIKE :s1 OR bl.system_id LIKE :s2 OR bl.company_name LIKE :s3 OR bl.license_id LIKE :s4 OR bl.mobile LIKE :s5 OR bl.gstin LIKE :s6 OR bl.license_key LIKE :s7";
            $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like, 's5' => $like, 's6' => $like, 's7' => $like];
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
     * POST /sakadmin/barcode-licenses/decode — Live AJAX lookup & parsing of `MYSLPB-XXXX-XXXX-XXXX-XXXX`
     */
    public function decode(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $rawCode = trim((string)$this->request->input('request_code', ''));
        if ($rawCode === '') {
            $this->jsonError('Please enter the customer Barcode System Key (MYSLPB-XXXX-XXXX-XXXX-XXXX).', [], 422);
            return;
        }

        try {
            $resolved = BarcodeLicenseService::resolveKeyForSuperAdmin($rawCode);
            $this->jsonSuccess('Barcode System Key validated.', $resolved);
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
            $this->flash('danger', 'Please enter the customer Barcode System Key (MYSLPB-XXXX-XXXX-XXXX-XXXX).');
            $this->redirect('/sakadmin/barcode-licenses');
            return;
        }

        try {
            $resolved = BarcodeLicenseService::resolveKeyForSuperAdmin($rawCode);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/sakadmin/barcode-licenses');
            return;
        }

        $barcodeKey = $resolved['barcode_system_key'];
        $companyName = trim((string)$this->request->input('company_name', $resolved['company_name']));
        if ($companyName === '') {
            $this->flash('danger', 'Company Name is required to record this Barcode license.');
            $this->redirect('/sakadmin/barcode-licenses');
            return;
        }
        $mobile = preg_replace('/[^0-9+]/', '', trim((string)$this->request->input('mobile', $resolved['mobile'])));
        $gstin = strtoupper(trim((string)$this->request->input('gstin', $resolved['gstin'])));
        $city = trim((string)$this->request->input('city', $resolved['city']));
        $state = trim((string)$this->request->input('state', $resolved['state']));
        $companyLocalId = max(1, (int)$this->request->input('company_local_id', $resolved['company_id']));
        $hardwareSysId = $resolved['hardware_system_id'] !== '' ? $resolved['hardware_system_id'] : $barcodeKey;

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
            $licenseKey = BarcodeLicenseService::generateBarcodeLicenseKey($barcodeKey, $expiryDate);
            $licenseId = 'BCL-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            $db->execute(
                "INSERT INTO `offline_barcode_licenses`
                 (`license_id`, `request_code`, `system_id`, `company_local_id`, `company_name`, `mobile`, `gstin`, `city`, `state`, `validity_type`, `expiry_date`, `amount_collected`, `payment_reference`, `license_key`, `status`, `notes`, `issued_by`, `created_at`)
                 VALUES
                 (:lid, :rc, :sid, :cid, :cname, :mob, :gst, :ct, :st, :vtype, :exp, :amt, :pref, :lkey, 'active', :notes, :uid, NOW())",
                [
                    'lid' => $licenseId,
                    'rc' => $barcodeKey,
                    'sid' => $hardwareSysId,
                    'cid' => $companyLocalId,
                    'cname' => $companyName,
                    'mob' => $mobile !== '' ? $mobile : null,
                    'gst' => $gstin !== '' ? $gstin : null,
                    'ct' => $city !== '' ? $city : null,
                    'st' => $state !== '' ? $state : null,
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
                'barcode_system_key' => $barcodeKey,
                'company_name' => $companyName,
                'validity_type' => $validityType,
                'expiry_date' => $expiryDate,
                'amount_collected' => $amountCollected,
            ]);

            Session::set('_last_generated_barcode_license', [
                'id' => $newId,
                'license_id' => $licenseId,
                'barcode_system_key' => $barcodeKey,
                'system_id' => $hardwareSysId,
                'company_id' => $companyLocalId,
                'company_name' => $companyName,
                'mobile' => $mobile,
                'gstin' => $gstin,
                'city' => $city,
                'state' => $state,
                'validity_type' => $validityType,
                'expiry_date' => $expiryDate,
                'amount_collected' => $amountCollected,
                'license_key' => $licenseKey,
            ]);

            $this->flash('success', "Offline Barcode License [{$licenseId}] generated for {$companyName}.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to generate Barcode License: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/barcode-licenses');
    }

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
