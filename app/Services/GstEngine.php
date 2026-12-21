<?php
namespace App\Services;

use App\Core\Session;

/**
 * GST Calculation & Tax Determination Engine
 */
class GstEngine
{
    /**
     * Check if a transaction is Interstate (IGST) or Intrastate (CGST + SGST)
     */
    public static function isInterstate(string $companyStateCode, string $partyStateCode): bool
    {
        $companyStateCode = trim($companyStateCode);
        $partyStateCode = trim($partyStateCode);
        
        if (empty($companyStateCode) || empty($partyStateCode)) {
            return false;
        }

        return $companyStateCode !== $partyStateCode;
    }

    /**
     * Calculate tax breakdown from Taxable Amount and GST Rate
     */
    public static function calculateTax(float $taxableAmount, float $gstRate, bool $isInterstate, bool $gstEnabled = true): array
    {
        if (!$gstEnabled || $gstRate <= 0) {
            return [
                'taxable_amount' => round($taxableAmount, 2),
                'gst_rate' => 0.00,
                'cgst_rate' => 0.00,
                'cgst_amount' => 0.00,
                'sgst_rate' => 0.00,
                'sgst_amount' => 0.00,
                'igst_rate' => 0.00,
                'igst_amount' => 0.00,
                'total_tax' => 0.00,
                'total_amount' => round($taxableAmount, 2)
            ];
        }

        $taxableAmount = round($taxableAmount, 2);
        $totalTax = round(($taxableAmount * $gstRate) / 100, 2);

        if ($isInterstate) {
            return [
                'taxable_amount' => $taxableAmount,
                'gst_rate' => $gstRate,
                'cgst_rate' => 0.00,
                'cgst_amount' => 0.00,
                'sgst_rate' => 0.00,
                'sgst_amount' => 0.00,
                'igst_rate' => $gstRate,
                'igst_amount' => $totalTax,
                'total_tax' => $totalTax,
                'total_amount' => round($taxableAmount + $totalTax, 2)
            ];
        }

        $halfRate = round($gstRate / 2, 2);
        $halfTax = round($totalTax / 2, 2);

        return [
            'taxable_amount' => $taxableAmount,
            'gst_rate' => $gstRate,
            'cgst_rate' => $halfRate,
            'cgst_amount' => $halfTax,
            'sgst_rate' => $halfRate,
            'sgst_amount' => $halfTax,
            'igst_rate' => 0.00,
            'igst_amount' => 0.00,
            'total_tax' => round($halfTax * 2, 2),
            'total_amount' => round($taxableAmount + ($halfTax * 2), 2)
        ];
    }

    /**
     * Extract GST breakdown from a GST-inclusive amount.
     * Formula: Taxable = Inclusive / (1 + GST% / 100), GST = Inclusive - Taxable.
     */
    public static function calculateTaxFromInclusive(float $inclusiveAmount, float $gstRate, bool $isInterstate, bool $gstEnabled = true): array
    {
        $inclusiveAmount = max(0.0, round($inclusiveAmount, 2));

        if (!$gstEnabled || $gstRate <= 0) {
            return [
                'taxable_amount' => $inclusiveAmount,
                'gst_rate' => 0.00,
                'cgst_rate' => 0.00,
                'cgst_amount' => 0.00,
                'sgst_rate' => 0.00,
                'sgst_amount' => 0.00,
                'igst_rate' => 0.00,
                'igst_amount' => 0.00,
                'total_tax' => 0.00,
                'total_amount' => $inclusiveAmount
            ];
        }

        $taxableAmount = round($inclusiveAmount / (1 + ($gstRate / 100)), 2);
        $totalTax = round($inclusiveAmount - $taxableAmount, 2);

        if ($isInterstate) {
            return [
                'taxable_amount' => $taxableAmount,
                'gst_rate' => $gstRate,
                'cgst_rate' => 0.00,
                'cgst_amount' => 0.00,
                'sgst_rate' => 0.00,
                'sgst_amount' => 0.00,
                'igst_rate' => $gstRate,
                'igst_amount' => $totalTax,
                'total_tax' => $totalTax,
                'total_amount' => $inclusiveAmount
            ];
        }

        $halfRate = round($gstRate / 2, 2);
        $cgstAmount = round($totalTax / 2, 2);
        $sgstAmount = round($totalTax - $cgstAmount, 2);

        return [
            'taxable_amount' => $taxableAmount,
            'gst_rate' => $gstRate,
            'cgst_rate' => $halfRate,
            'cgst_amount' => $cgstAmount,
            'sgst_rate' => $halfRate,
            'sgst_amount' => $sgstAmount,
            'igst_rate' => 0.00,
            'igst_amount' => 0.00,
            'total_tax' => round($cgstAmount + $sgstAmount, 2),
            'total_amount' => $inclusiveAmount
        ];
    }

    /**
     * Compute line item taxable amount and GST after discounts.
     * Supports percentage-driven ('percent') and amount-driven ('amount') two-way discounts,
     * as well as both tax-exclusive ($taxInclusive = false) and tax-inclusive ($taxInclusive = true) pricing.
     */
    public static function computeLineItem(
        float $quantity,
        float $rate,
        float $discountPercent,
        float $discountAmount,
        float $gstRate,
        bool $isInterstate,
        bool $gstEnabled = true,
        string $discountMode = 'percent',
        bool $taxInclusive = false
    ): array {
        $quantity = max(0.0, $quantity);
        $rate = max(0.0, $rate);
        $gross = round($quantity * $rate, 2);

        $discountPercent = max(0.0, min(100.0, $discountPercent));
        $discountAmount = max(0.0, $discountAmount);
        $mode = strtolower(trim($discountMode));

        if ($gross <= 0.0) {
            $discountPercent = 0.00;
            $discountAmount = 0.00;
        } elseif ($mode === 'amount' || ($discountAmount > 0.0 && $discountPercent <= 0.0)) {
            $discountAmount = round(min($gross, $discountAmount), 2);
            $discountPercent = round(($discountAmount / $gross) * 100, 2);
        } else {
            $discountPercent = round($discountPercent, 2);
            $discountAmount = round(($gross * $discountPercent) / 100, 2);
            if ($discountAmount > $gross) {
                $discountAmount = $gross;
            }
        }

        $netAfterDiscount = max(0.0, round($gross - $discountAmount, 2));
        if ($taxInclusive && $gstEnabled && $gstRate > 0) {
            $tax = self::calculateTaxFromInclusive($netAfterDiscount, $gstRate, $isInterstate, $gstEnabled);
        } else {
            $tax = self::calculateTax($netAfterDiscount, $gstRate, $isInterstate, $gstEnabled);
        }

        return array_merge([
            'gross_amount' => $gross,
            'discount_percent' => $discountPercent,
            'discount_amount' => $discountAmount,
            'quantity' => $quantity,
            'rate' => $rate
        ], $tax);
    }

    /**
     * Check whether a company operates under GST Composition Scheme on a given transaction date.
     */
    public static function isCompositionMode(?int $companyId = null, ?string $asOfDate = null): bool
    {
        return GstCompositionService::isCompositionCompany($companyId, $asOfDate);
    }

    /**
     * Delegate Composition tax liability calculation for a period via the central GstEngine.
     */
    public static function calculateCompositionTax(int $companyId, string $fromDate, string $toDate, ?string $categoryOverride = null): array
    {
        return GstCompositionService::calculateCompositionLiability($companyId, $fromDate, $toDate, $categoryOverride);
    }
}
