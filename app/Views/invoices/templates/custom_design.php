<?php
/**
 * Unified Custom Drag & Drop Invoice Template View
 * Rendered via CustomInvoiceRendererService inside `layouts/print.php` for
 * Preview, Print Test, Browser Print, PDF Download, and Public WhatsApp View.
 */
$renderedHtml = $customRenderedHtml ?? '';
if ($renderedHtml === '' && !empty($customDesign) && is_array($customDesign)) {
    $ctx = \App\Services\CustomInvoiceRendererService::buildDataContext(
        $company ?? [],
        $sale ?? [],
        $settings ?? [],
        $customer ?? null,
        (string)($documentType ?? 'sales_invoice'),
        (string)($publicInvoiceUrl ?? '')
    );
    $renderedHtml = \App\Services\CustomInvoiceRendererService::renderHtml($customDesign, $ctx, !empty($isPreview));
}
echo $renderedHtml;
