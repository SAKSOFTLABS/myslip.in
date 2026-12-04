<div class="row justify-content-center">
    <div class="col-xl-11">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h4 class="fw-bold mb-1">
                    <i class="bi bi-whatsapp text-success me-2"></i> WhatsApp Invoice Message Template
                </h4>
                <p class="text-muted small mb-0">
                    Customize the WhatsApp message sent with your sales invoices using one-click dynamic detail buttons.
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= url('/settings/invoice') ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-printer me-1"></i> Invoice Print Settings
                </a>
            </div>
        </div>

        <div class="card-custom">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-chat-left-text me-2 text-success"></i> Message Template Editor</span>
                <span class="badge bg-light text-dark border small fw-normal">Applies to all Sales Invoices</span>
            </div>
            <div class="card-body p-4">
                <form action="<?= url('/settings/whatsapp-template/update') ?>" method="POST">
                    <?= csrf_field() ?>

                    <?php
                    \App\Core\View::partial('settings._whatsapp_template_editor', [
                        'company' => $company ?? null,
                        'settings' => $settings ?? [],
                        'variableCategories' => $variableCategories ?? [],
                        'sampleMap' => $sampleMap ?? [],
                        'defaultWhatsappTemplate' => $defaultWhatsappTemplate ?? ''
                    ]);
                    ?>

                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a href="<?= url('/settings') ?>" class="btn btn-outline-secondary fw-semibold px-3">Cancel</a>
                        <button type="submit" class="btn btn-success fw-bold px-4 shadow-sm" style="background-color: #25D366; border-color: #25D366;">
                            <i class="bi bi-check2-circle me-1"></i> Save WhatsApp Template
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
