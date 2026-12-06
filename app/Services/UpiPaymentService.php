<?php
namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\SubscriptionPaymentSetting;
use App\Models\SubscriptionPaymentRequest;

/**
 * Dynamic UPI QR Payment Orchestrator for Subscription Upgrades
 *
 * Modular design ready for future automated UPI/gateway verification while enforcing
 * strict manual Super Admin verification, DB-level row locking, and duplicate UTR prevention.
 */
class UpiPaymentService
{
    public const PROOF_MAX_BYTES = 5242880; // 5 MB
    public const ALLOWED_PROOF_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /**
     * Validate Indian UPI VPA / ID format (e.g., merchant@okhdfcbank, myslip.in@icici)
     */
    public static function validateUpiId(string $upiId): bool
    {
        $clean = trim($upiId);
        if ($clean === '' || strlen($clean) > 100) {
            return false;
        }
        return (bool)preg_match('/^[a-zA-Z0-9.\-_]{2,64}@[a-zA-Z][a-zA-Z0-9.\-]{1,63}$/', $clean);
    }

    /**
     * Build a properly URL-encoded NPCI standard UPI payment URI
     */
    public static function buildUpiUri(
        string $upiId,
        string $payeeName,
        float $amount,
        string $paymentReference,
        string $description
    ): string {
        $params = [
            'pa' => trim($upiId),
            'pn' => trim($payeeName) ?: 'MYSLIP.IN',
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
            'tr' => trim($paymentReference),
            'tn' => function_exists('mb_substr') ? mb_substr(trim($description), 0, 80) : substr(trim($description), 0, 80),
        ];

        $parts = [];
        foreach ($params as $k => $v) {
            $parts[] = $k . '=' . rawurlencode($v);
        }

        return 'upi://pay?' . implode('&', $parts);
    }

    /**
     * Generate a guaranteed unique payment reference (e.g., MYSLIP-20261206-C17-A4F91C)
     */
    public static function generatePaymentReference(int $companyId): string
    {
        $db = Database::getInstance();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $ref = sprintf(
                'MYSLIP-%s-C%d-%s',
                date('Ymd'),
                $companyId,
                strtoupper(bin2hex(random_bytes(3)))
            );
            $exists = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `subscription_payment_requests` WHERE `payment_reference` = :ref",
                ['ref' => $ref]
            );
            if ($exists === 0) {
                return $ref;
            }
        }
        return 'MYSLIP-' . date('YmdHis') . '-C' . $companyId . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /**
     * Create (or reuse fresh unsubmitted) payment request for UPI QR checkout.
     * Always recalculates exact payable amount from server `plans` table and live Super Admin UPI settings.
     */
    public static function initiateCheckoutRequest(int $companyId, int $userId, int $planId, bool $forceNew = false): array
    {
        $settingModel = new SubscriptionPaymentSetting();
        $settings = $settingModel->getSettings();

        if (empty($settings['upi_enabled']) || !self::validateUpiId((string)($settings['upi_id'] ?? ''))) {
            throw new \RuntimeException('Dynamic UPI QR payment is currently disabled or not configured by the administrator.');
        }

        $db = Database::getInstance();
        $plan = $db->fetchOne("SELECT * FROM `plans` WHERE `id` = :id AND `status` = 'active' LIMIT 1", ['id' => $planId]);
        if (!$plan) {
            throw new \RuntimeException('Selected subscription plan is not available.');
        }

        $pricing = SubscriptionEngine::calculatePlanPayable($plan);
        if ($pricing['amount'] <= 0) {
            throw new \RuntimeException('UPI QR payment is only available for paid subscription plans.');
        }

        $upiId = trim((string)$settings['upi_id']);
        $payeeName = trim((string)($settings['payee_name'] ?: 'MYSLIP.IN'));

        // Check if company already has a PENDING_VERIFICATION request for this plan
        $reqModel = new SubscriptionPaymentRequest();
        $pending = $reqModel->findPendingForCompanyPlan($companyId, $planId);
        if ($pending) {
            return [
                'already_pending' => true,
                'request' => $pending,
                'plan' => $plan,
                'settings' => $settings,
                'qr_svg' => QrCodeService::generateSvg((string)$pending['upi_uri'], 230),
            ];
        }

        // Reuse a fresh INITIATED draft ONLY if settings (UPI ID / Payee / Amount) still match exactly
        if (!$forceNew) {
            $draft = $db->fetchOne(
                "SELECT * FROM `subscription_payment_requests`
                 WHERE `company_id` = :comp_id AND `plan_id` = :plan_id AND `status` = 'INITIATED'
                   AND `upi_id_snapshot` = :upi AND `payee_name_snapshot` = :payee AND `amount` = :amt
                   AND `created_at` >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                 ORDER BY `id` DESC LIMIT 1",
                [
                    'comp_id' => $companyId,
                    'plan_id' => $planId,
                    'upi' => $upiId,
                    'payee' => $payeeName,
                    'amt' => $pricing['amount']
                ]
            );
            if ($draft) {
                return [
                    'already_pending' => false,
                    'request' => $draft,
                    'plan' => $plan,
                    'settings' => $settings,
                    'qr_svg' => QrCodeService::generateSvg((string)$draft['upi_uri'], 230),
                ];
            }
        }

        // Determine company's current plan ID for Super Admin verification context
        $currentSub = SubscriptionEngine::getCompanySubscription($companyId);
        $currentPlanId = $currentSub ? (int)$currentSub['plan_id'] : null;

        $paymentRef = self::generatePaymentReference($companyId);
        $description = 'MYSLIP ' . $plan['name'] . ' Plan (' . $paymentRef . ')';
        $upiUri = self::buildUpiUri($upiId, $payeeName, $pricing['amount'], $paymentRef, $description);

        $db->execute(
            "INSERT INTO `subscription_payment_requests`
             (`company_id`, `user_id`, `plan_id`, `current_plan_id`, `payment_reference`, `amount`, `currency`,
              `billing_cycle`, `duration_days`, `payment_method`, `upi_id_snapshot`, `payee_name_snapshot`, `upi_uri`, `status`)
             VALUES
             (:comp_id, :uid, :plan_id, :cur_plan, :ref, :amt, 'INR',
              :cycle, :days, 'upi_qr', :upi, :payee, :uri, 'INITIATED')",
            [
                'comp_id' => $companyId,
                'uid' => $userId,
                'plan_id' => $planId,
                'cur_plan' => $currentPlanId,
                'ref' => $paymentRef,
                'amt' => $pricing['amount'],
                'cycle' => $pricing['billing_cycle'],
                'days' => $pricing['duration_days'],
                'upi' => $upiId,
                'payee' => $payeeName,
                'uri' => $upiUri,
            ]
        );
        $reqId = (int)$db->lastInsertId();
        $requestRow = $reqModel->findForCompany($reqId, $companyId);

        return [
            'already_pending' => false,
            'request' => $requestRow,
            'plan' => $plan,
            'settings' => $settings,
            'qr_svg' => QrCodeService::generateSvg($upiUri, 230),
        ];
    }

    /**
     * Phase 4: Submit UTR / Transaction ID, payment date, remarks, and optional proof attachment.
     * NEVER activates the subscription — transitions strictly to PENDING_VERIFICATION.
     */
    public static function submitPaymentProof(
        int $companyId,
        int $userId,
        string $paymentReference,
        string $utrNumber,
        string $paymentDate,
        ?string $userRemarks = null,
        ?array $uploadedFile = null
    ): array {
        $reqModel = new SubscriptionPaymentRequest();
        $req = $reqModel->findByReferenceForCompany($paymentReference, $companyId);

        if (!$req) {
            throw new \RuntimeException('Invalid payment reference or unauthorized access.');
        }

        if ($req['status'] !== 'INITIATED') {
            throw new \RuntimeException('Payment details have already been submitted for this reference (' . $req['status'] . ').');
        }

        $cleanUtr = strtoupper(trim($utrNumber));
        if ($cleanUtr === '' || !preg_match('/^[A-Z0-9\-_\/]{6,64}$/', $cleanUtr)) {
            throw new \InvalidArgumentException('Please enter a valid UPI Transaction ID / UTR (6–64 alphanumeric characters).');
        }

        if ($reqModel->isUtrAlreadyApproved($cleanUtr)) {
            throw new \InvalidArgumentException('This UTR / Transaction Reference Number has already been used for an approved payment.');
        }

        // Prevent duplicate pending submission with the exact same UTR
        $db = Database::getInstance();
        $dupPending = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `subscription_payment_requests`
             WHERE UPPER(TRIM(`utr_number`)) = :utr AND `status` = 'PENDING_VERIFICATION' AND `id` != :id",
            ['utr' => $cleanUtr, 'id' => (int)$req['id']]
        );
        if ($dupPending > 0) {
            throw new \InvalidArgumentException('This UTR is already pending verification in another payment request.');
        }

        $cleanDate = trim($paymentDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) || !strtotime($cleanDate)) {
            throw new \InvalidArgumentException('Please enter a valid payment date.');
        }
        if ($cleanDate > date('Y-m-d', strtotime('+1 day'))) {
            throw new \InvalidArgumentException('Payment date cannot be in the future.');
        }

        // Validate & store optional payment proof outside public webroot
        $proofPath = null;
        $proofOrigName = null;
        $proofMime = null;

        if ($uploadedFile !== null && isset($uploadedFile['error']) && (int)$uploadedFile['error'] !== UPLOAD_ERR_NO_FILE) {
            $stored = self::storeProofFile($uploadedFile);
            $proofPath = $stored['relative_path'];
            $proofOrigName = $stored['original_name'];
            $proofMime = $stored['mime_type'];
        }

        $remarksClean = $userRemarks !== null ? mb_substr(trim($userRemarks), 0, 500) : null;

        // Atomic status transition: only update if STILL 'INITIATED' (prevents double submission)
        $affected = $db->execute(
            "UPDATE `subscription_payment_requests`
             SET `user_id` = :uid,
                 `utr_number` = :utr,
                 `payment_date` = :pdate,
                 `proof_file_path` = :ppath,
                 `proof_original_name` = :porig,
                 `proof_mime_type` = :pmime,
                 `user_remarks` = :remarks,
                 `status` = 'PENDING_VERIFICATION',
                 `submitted_at` = NOW()
             WHERE `id` = :id AND `company_id` = :comp_id AND `status` = 'INITIATED'",
            [
                'uid' => $userId,
                'utr' => $cleanUtr,
                'pdate' => $cleanDate,
                'ppath' => $proofPath,
                'porig' => $proofOrigName,
                'pmime' => $proofMime,
                'remarks' => $remarksClean !== '' ? $remarksClean : null,
                'id' => (int)$req['id'],
                'comp_id' => $companyId,
            ]
        );

        if ($affected === 0) {
            if ($proofPath) {
                @unlink(self::resolveProofAbsolutePath($proofPath));
            }
            throw new \RuntimeException('This payment request was already submitted.');
        }

        AuditLog::log('Subscription UPI Payment Submitted', 'Subscriptions', (int)$req['id'], [
            'payment_reference' => $req['payment_reference'],
            'plan_id' => (int)$req['plan_id'],
            'amount' => (float)$req['amount'],
            'utr_number' => $cleanUtr,
            'has_proof' => $proofPath !== null
        ]);

        return $reqModel->findForCompany((int)$req['id'], $companyId);
    }

    /**
     * Phase 6: Super Admin Transactional Payment Approval & Subscription Activation
     * Uses SELECT ... FOR UPDATE row locking + unique approved_utr_unique index to prevent double activation.
     */
    public static function approvePaymentRequest(int $requestId, int $adminUserId, ?string $adminRemarks = null): array
    {
        $db = Database::getInstance();
        $remarksClean = $adminRemarks !== null ? mb_substr(trim($adminRemarks), 0, 500) : null;

        return $db->transaction(function (Database $db) use ($requestId, $adminUserId, $remarksClean) {
            // 1. Lock the payment request row exclusively
            $req = $db->fetchOne(
                "SELECT * FROM `subscription_payment_requests` WHERE `id` = :id FOR UPDATE",
                ['id' => $requestId]
            );

            if (!$req) {
                throw new \RuntimeException('Payment request not found.');
            }

            if ($req['status'] !== 'PENDING_VERIFICATION') {
                throw new \RuntimeException("Payment request cannot be approved because its current status is {$req['status']}.");
            }

            // 2. Verify company & plan integrity
            $company = $db->fetchOne("SELECT `id`, `company_name` FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => (int)$req['company_id']]);
            if (!$company) {
                throw new \RuntimeException('Associated company no longer exists.');
            }

            $plan = $db->fetchOne("SELECT * FROM `plans` WHERE `id` = :pid LIMIT 1", ['pid' => (int)$req['plan_id']]);
            if (!$plan) {
                throw new \RuntimeException('Requested subscription plan no longer exists.');
            }

            $amount = round((float)$req['amount'], 2);
            if ($amount <= 0) {
                throw new \RuntimeException('Invalid payable amount on payment request.');
            }

            // 3. Enforce unique UTR approval (prevents reusing a UTR across requests or companies)
            $normUtr = strtoupper(trim((string)($req['utr_number'] ?? '')));
            if ($normUtr === '') {
                throw new \RuntimeException('Cannot approve a payment request without a valid UTR / Transaction Reference Number.');
            }

            $dupUtr = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `subscription_payment_requests`
                 WHERE (`approved_utr_unique` = :utr1 OR (UPPER(TRIM(`utr_number`)) = :utr2 AND `status` = 'APPROVED'))
                   AND `id` != :id",
                ['utr1' => $normUtr, 'utr2' => $normUtr, 'id' => $requestId]
            );
            if ($dupUtr > 0) {
                throw new \RuntimeException("UTR \"{$normUtr}\" has already been approved for another subscription payment.");
            }

            // 4. Activate / upgrade subscription via existing SubscriptionEngine
            $newSubId = SubscriptionEngine::activateSubscription((int)$req['company_id'], (int)$req['plan_id'], [
                'duration_days' => (int)$req['duration_days'],
                'amount_paid' => $amount,
                'payment_method' => 'UPI / QR Code',
                'gateway_tx_id' => $normUtr,
                'notes' => 'UPI Verified Ref: ' . $req['payment_reference'] . ' | UTR: ' . $normUtr . ($remarksClean ? (' | ' . $remarksClean) : ''),
            ]);

            // 5. Record verified transaction in existing payment_gateway_transactions table for unified ledger
            $db->execute(
                "INSERT INTO `payment_gateway_transactions`
                 (`company_id`, `user_id`, `plan_id`, `gateway`, `order_id`, `payment_id`, `amount`, `currency`, `status`, `payload_json`)
                 VALUES
                 (:comp_id, :uid, :plan_id, 'manual', :ord, :pid, :amt, :curr, 'success', :payload)",
                [
                    'comp_id' => (int)$req['company_id'],
                    'uid' => (int)$req['user_id'],
                    'plan_id' => (int)$req['plan_id'],
                    'ord' => $req['payment_reference'],
                    'pid' => $normUtr,
                    'amt' => $amount,
                    'curr' => $req['currency'] ?: 'INR',
                    'payload' => json_encode([
                        'payment_method' => 'upi_qr',
                        'upi_id' => $req['upi_id_snapshot'],
                        'payment_date' => $req['payment_date'],
                        'verified_by' => $adminUserId,
                        'subscription_id' => $newSubId,
                    ])
                ]
            );

            // 6. Mark payment request as APPROVED with unique approved_utr_unique lock
            $db->execute(
                "UPDATE `subscription_payment_requests`
                 SET `status` = 'APPROVED',
                     `approved_utr_unique` = :utr_uniq,
                     `admin_remarks` = :remarks,
                     `verified_by` = :admin_id,
                     `verified_at` = NOW(),
                     `activated_subscription_id` = :sub_id
                 WHERE `id` = :id AND `status` = 'PENDING_VERIFICATION'",
                [
                    'utr_uniq' => $normUtr,
                    'remarks' => $remarksClean !== '' ? $remarksClean : null,
                    'admin_id' => $adminUserId,
                    'sub_id' => $newSubId,
                    'id' => $requestId,
                ]
            );

            // 7. Audit Log
            AuditLog::log('Subscription UPI Payment Approved', 'SuperAdmin', $requestId, [
                'company_id' => (int)$req['company_id'],
                'company_name' => $company['company_name'],
                'plan_name' => $plan['name'],
                'amount' => $amount,
                'payment_reference' => $req['payment_reference'],
                'utr_number' => $normUtr,
                'activated_subscription_id' => $newSubId,
            ]);

            return [
                'request_id' => $requestId,
                'subscription_id' => $newSubId,
                'company_name' => $company['company_name'],
                'plan_name' => $plan['name'],
                'utr_number' => $normUtr,
            ];
        });
    }

    /**
     * Phase 5: Super Admin Payment Rejection (does NOT activate subscription)
     */
    public static function rejectPaymentRequest(int $requestId, int $adminUserId, string $rejectionReason, ?string $adminRemarks = null): array
    {
        $reasonClean = mb_substr(trim($rejectionReason), 0, 500);
        if ($reasonClean === '') {
            throw new \InvalidArgumentException('A clear rejection reason is required so the company user knows what to fix.');
        }
        $remarksClean = $adminRemarks !== null ? mb_substr(trim($adminRemarks), 0, 500) : null;

        $db = Database::getInstance();
        return $db->transaction(function (Database $db) use ($requestId, $adminUserId, $reasonClean, $remarksClean) {
            $req = $db->fetchOne(
                "SELECT * FROM `subscription_payment_requests` WHERE `id` = :id FOR UPDATE",
                ['id' => $requestId]
            );

            if (!$req) {
                throw new \RuntimeException('Payment request not found.');
            }
            if ($req['status'] !== 'PENDING_VERIFICATION') {
                throw new \RuntimeException("Payment request cannot be rejected because its status is already {$req['status']}.");
            }

            $db->execute(
                "UPDATE `subscription_payment_requests`
                 SET `status` = 'REJECTED',
                     `rejection_reason` = :reason,
                     `admin_remarks` = :remarks,
                     `verified_by` = :admin_id,
                     `verified_at` = NOW()
                 WHERE `id` = :id AND `status` = 'PENDING_VERIFICATION'",
                [
                    'reason' => $reasonClean,
                    'remarks' => $remarksClean !== '' ? $remarksClean : null,
                    'admin_id' => $adminUserId,
                    'id' => $requestId,
                ]
            );

            AuditLog::log('Subscription UPI Payment Rejected', 'SuperAdmin', $requestId, [
                'company_id' => (int)$req['company_id'],
                'payment_reference' => $req['payment_reference'],
                'utr_number' => $req['utr_number'],
                'rejection_reason' => $reasonClean,
            ]);

            return [
                'request_id' => $requestId,
                'payment_reference' => $req['payment_reference'],
            ];
        });
    }

    /**
     * Securely validate & save uploaded payment proof outside public webroot
     */
    public static function storeProofFile(array $file): array
    {
        if (!isset($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('Payment proof file upload failed. Please try again.');
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::PROOF_MAX_BYTES) {
            throw new \InvalidArgumentException('Payment proof file must be under 5 MB.');
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !file_exists($tmpName)) {
            throw new \InvalidArgumentException('Uploaded file could not be verified.');
        }

        // Strict MIME inspection using finfo (never trust client-supplied $_FILES['type'] or filename extension)
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower((string)$finfo->file($tmpName));

        if (!isset(self::ALLOWED_PROOF_MIMES[$detectedMime])) {
            throw new \InvalidArgumentException('Only JPG, PNG, WEBP images or PDF files are allowed for payment proof.');
        }

        // Secondary image validation for image uploads
        if (str_starts_with($detectedMime, 'image/') && @getimagesize($tmpName) === false) {
            throw new \InvalidArgumentException('Uploaded image file appears corrupted or invalid.');
        }

        $safeExt = self::ALLOWED_PROOF_MIMES[$detectedMime];
        $safeFilename = 'proof_' . date('Ymd') . '_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
        $relPath = 'storage/uploads/subscription_proofs/' . $safeFilename;
        $absDir = dirname(__DIR__, 2) . '/storage/uploads/subscription_proofs';

        if (!is_dir($absDir)) {
            @mkdir($absDir, 0750, true);
        }

        $absPath = $absDir . '/' . $safeFilename;

        $moved = is_uploaded_file($tmpName)
            ? @move_uploaded_file($tmpName, $absPath)
            : @copy($tmpName, $absPath);

        if (!$moved) {
            throw new \RuntimeException('Failed to securely save uploaded payment proof.');
        }

        $origName = basename((string)($file['name'] ?? $safeFilename));
        $origName = preg_replace('/[^a-zA-Z0-9._\-\s]/', '_', $origName);

        return [
            'relative_path' => $relPath,
            'original_name' => mb_substr($origName, 0, 200),
            'mime_type' => $detectedMime,
        ];
    }

    /**
     * Resolve safe absolute path inside storage/uploads/subscription_proofs/ (prevents path traversal)
     */
    public static function resolveProofAbsolutePath(?string $relativePath): ?string
    {
        if (empty($relativePath)) {
            return null;
        }
        $baseDir = realpath(dirname(__DIR__, 2) . '/storage/uploads/subscription_proofs');
        if (!$baseDir) {
            return null;
        }
        $filename = basename($relativePath);
        $full = $baseDir . DIRECTORY_SEPARATOR . $filename;
        $realFull = realpath($full);
        if (!$realFull || !str_starts_with($realFull, $baseDir)) {
            return null;
        }
        return $realFull;
    }

    /**
     * Stream a proof file securely to an authorized Super Admin or owning company user
     */
    public static function streamProofFile(array $requestRow): void
    {
        $absPath = self::resolveProofAbsolutePath($requestRow['proof_file_path'] ?? null);
        if (!$absPath || !is_file($absPath)) {
            \App\Core\Response::abort(404, 'Payment proof file not found.');
        }

        $mime = $requestRow['proof_mime_type'] ?: 'application/octet-stream';
        if (!isset(self::ALLOWED_PROOF_MIMES[$mime])) {
            $mime = 'application/octet-stream';
        }

        $downloadName = basename((string)($requestRow['proof_original_name'] ?: basename($absPath)));

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($absPath));
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $downloadName) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        readfile($absPath);
        exit;
    }
}
