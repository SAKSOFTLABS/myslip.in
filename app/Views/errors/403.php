<?php
$pageTitle = $pageTitle ?? 'Access Denied';
$errorMessage = $errorMessage ?? 'You do not have the required permission to view or perform this action.';
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Access Denied | <?= e($companyName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #f1f5f9;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        .access-card {
            max-width: 480px;
            width: 92%;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
        }
        .icon-ring {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
        }
    </style>
</head>
<body>
    <div class="card access-card bg-white p-4 p-md-5 text-center">
        <div class="mb-3">
            <span class="icon-ring"><i class="bi bi-shield-lock-fill"></i></span>
        </div>
        <span class="badge bg-danger-subtle text-danger border border-danger-subtle mb-2 px-3 py-1">HTTP 403 · Access Denied</span>
        <h4 class="fw-bold text-dark mb-2">Permission Required</h4>
        <p class="text-muted small mb-4"><?= e($errorMessage) ?></p>
        <div class="d-flex justify-content-center gap-2 flex-wrap">
            <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm px-3">
                <i class="bi bi-arrow-left me-1"></i> Go Back
            </a>
            <a href="<?= url('/dashboard') ?>" class="btn btn-primary btn-sm px-3">
                <i class="bi bi-speedometer2 me-1"></i> Return to Dashboard
            </a>
            <a href="<?= url('/logout') ?>" class="btn btn-outline-danger btn-sm px-3">
                <i class="bi bi-box-arrow-right me-1"></i> Sign Out
            </a>
        </div>
        <div class="mt-4 pt-3 border-top text-muted" style="font-size: 0.78rem;">
            If you believe you need access to this feature, please contact your Company Administrator.
        </div>
    </div>
</body>
</html>
