<?php
$flashes = \App\Core\Session::getFlashes();
if (!empty($flashes)):
?>
<div class="alerts-wrapper mb-3">
<?php
    foreach ($flashes as $type => $messages):
        $alertClass = match($type) {
            'error', 'danger' => 'danger',
            'success' => 'success',
            'warning' => 'warning',
            default => 'info'
        };
        $iconClass = match($type) {
            'error', 'danger' => 'bi-exclamation-triangle-fill',
            'success' => 'bi-check-circle-fill',
            'warning' => 'bi-exclamation-circle-fill',
            default => 'bi-info-circle-fill'
        };
        $title = match($type) {
            'error', 'danger' => 'Error',
            'success' => 'Success',
            'warning' => 'Attention',
            default => 'Notice'
        };
        foreach ($messages as $msg):
?>
    <!-- Dismissible Banner Alert -->
    <div class="alert alert-<?= $alertClass ?> alert-dismissible fade show d-flex align-items-start gap-2 shadow-sm mb-3 border-start border-4 border-<?= $alertClass ?>" role="alert">
        <i class="bi <?= $iconClass ?> fs-5 text-<?= $alertClass ?> flex-shrink-0 mt-1"></i>
        <div class="flex-grow-1">
            <strong><?= $title ?>:</strong> <?= e($msg) ?>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php 
        endforeach;
    endforeach;
?>
</div>
<?php
endif;
?>
