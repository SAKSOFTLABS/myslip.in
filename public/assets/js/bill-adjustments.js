/**
 * MYSLIP.IN — Bill Adjustments / Additional Charges Grid Engine (Sales & Purchase)
 *
 * Strictly 3-column grid: Particulars | Percentage (%) | Amount (₹)
 * Two-way Percentage <-> Amount calculation (last-edited field drives, zero loop risk,
 * NaN/Infinity safe on zero base), multi-GST-rate proportional tax recalculation matching
 * `App\Services\BillAdjustmentService::computeVoucherAdjustments()` exactly.
 */
(function () {
    'use strict';

    const cfg = window.BILL_ADJ_CONFIG;
    if (!cfg || !cfg.enabled) return;

    const masters = Array.isArray(cfg.masters) ? cfg.masters : [];
    const mastersById = {};
    masters.forEach(m => { mastersById[String(m.id)] = m; });

    let adjRowSeq = 0;
    let isRecalculating = false;

    function round2(n) {
        const v = Number(n);
        if (!Number.isFinite(v)) return 0;
        return Math.round((v + Number.EPSILON) * 100) / 100;
    }

    function round4(n) {
        const v = Number(n);
        if (!Number.isFinite(v)) return 0;
        return Math.round((v + Number.EPSILON) * 10000) / 10000;
    }

    function escHtml(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getItemTotalsAndBuckets() {
        const rows = document.querySelectorAll('#billingItemsBody tr');
        const isGst = window.GST_ENABLED === true;
        let itemSubtotal = 0;
        let itemTaxable = 0;
        let itemCgst = 0;
        let itemSgst = 0;
        let itemIgst = 0;
        const buckets = {};

        rows.forEach(r => {
            const qty = Math.max(0, parseFloat(r.querySelector('.item-qty')?.value || 0) || 0);
            const rate = Math.max(0, parseFloat(r.querySelector('.item-rate')?.value || 0) || 0);
            const discAmt = Math.max(0, parseFloat(r.querySelector('.item-disc-amt')?.value || 0) || 0);
            const taxable = Math.max(0, parseFloat(r.querySelector('.item-taxable')?.value || 0) || 0);
            const cgst = Math.max(0, parseFloat(r.querySelector('.item-cgst-amt')?.value || 0) || 0);
            const sgst = Math.max(0, parseFloat(r.querySelector('.item-sgst-amt')?.value || 0) || 0);
            const igst = Math.max(0, parseFloat(r.querySelector('.item-igst-amt')?.value || 0) || 0);
            const gstRate = isGst ? round2(parseFloat(r.querySelector('.item-gst-rate')?.value || 0) || 0) : 0;

            const gross = round2(qty * rate);
            itemSubtotal += Math.max(0, round2(gross - discAmt));
            itemTaxable += taxable;
            itemCgst += cgst;
            itemSgst += sgst;
            itemIgst += igst;

            const rk = gstRate.toFixed(2);
            if (!buckets[rk]) buckets[rk] = { rate: gstRate, taxable: 0 };
            buckets[rk].taxable += taxable;
        });

        itemSubtotal = round2(itemSubtotal);
        itemTaxable = round2(itemTaxable);
        const itemTaxTotal = round2(itemCgst + itemSgst + itemIgst);

        return {
            bases: {
                item_subtotal: itemSubtotal,
                taxable_subtotal: itemTaxable,
                voucher_total_before_adjustments: round2(itemTaxable + itemTaxTotal)
            },
            itemTaxable,
            itemCgst: round2(itemCgst),
            itemSgst: round2(itemSgst),
            itemIgst: round2(itemIgst),
            itemTaxTotal,
            buckets
        };
    }

    function resolveRowMeta(tr) {
        // Historical snapshot stored on row dataset takes precedence during edit
        if (tr.dataset.snapName) {
            return {
                name: tr.dataset.snapName,
                nature: tr.dataset.snapNature || 'addition',
                calc_base: tr.dataset.snapBase || 'taxable_subtotal',
                gst_treatment: tr.dataset.snapGst || 'non_taxable'
            };
        }
        const mid = tr.querySelector('.ba-master-select')?.value || '';
        const m = mastersById[mid];
        if (!m) return null;
        return {
            name: m.name || '',
            nature: m.nature || 'addition',
            calc_base: m.calc_base || 'taxable_subtotal',
            gst_treatment: m.gst_treatment || 'non_taxable'
        };
    }

    function buildOptionsHtml(selectedMasterId, snapName) {
        let html = '<option value="">— Select Particular —</option>';
        let found = false;
        masters.forEach(m => {
            const sel = String(m.id) === String(selectedMasterId || '');
            if (sel) found = true;
            html += `<option value="${escHtml(m.id)}" ${sel ? 'selected' : ''}>${escHtml(m.name)}</option>`;
        });
        if (!found && selectedMasterId && snapName) {
            html += `<option value="${escHtml(selectedMasterId)}" selected>${escHtml(snapName)}</option>`;
        } else if (!found && snapName) {
            html += `<option value="" selected>${escHtml(snapName)}</option>`;
        }
        return html;
    }

    window.addBillAdjustmentRow = function (prefill = null) {
        const tbody = document.getElementById('billAdjustmentsBody');
        if (!tbody) return;
        const idx = adjRowSeq++;
        const tr = document.createElement('tr');
        tr.dataset.rowIdx = String(idx);

        const isSnap = prefill && prefill.id;
        const masterId = prefill ? (prefill.adjustment_master_id || '') : '';
        const inputMode = prefill ? (prefill.input_mode || 'amount') : 'amount';
        const pctVal = prefill && Number(prefill.percentage) > 0 ? Number(prefill.percentage).toFixed(2) : '';
        const amtVal = prefill && Number(prefill.amount) > 0 ? Number(prefill.amount).toFixed(2) : '';

        tr.dataset.inputMode = inputMode;
        if (isSnap) {
            tr.dataset.existingId = String(prefill.id);
            tr.dataset.snapName = String(prefill.adjustment_name || '');
            tr.dataset.snapNature = String(prefill.nature || 'addition');
            tr.dataset.snapBase = String(prefill.calc_base || 'taxable_subtotal');
            tr.dataset.snapGst = String(prefill.gst_treatment || 'non_taxable');
        }

        tr.innerHTML = `
            <td class="ps-2">
                <input type="hidden" name="bill_adjustments[${idx}][existing_id]" class="ba-existing-id" value="${isSnap ? escHtml(prefill.id) : ''}">
                <input type="hidden" name="bill_adjustments[${idx}][input_mode]" class="ba-input-mode" value="${escHtml(inputMode)}">
                <select name="bill_adjustments[${idx}][adjustment_master_id]" class="form-select form-select-sm ba-master-select py-0" style="font-size:0.8rem;height:28px;">
                    ${buildOptionsHtml(masterId, prefill ? prefill.adjustment_name : '')}
                </select>
            </td>
            <td class="text-end">
                <input type="number" step="0.01" min="0" max="100" name="bill_adjustments[${idx}][percentage]" class="form-control form-control-sm text-end ba-pct-input py-0" style="font-size:0.8rem;height:28px;" placeholder="0.00" value="${escHtml(pctVal)}">
            </td>
            <td class="pe-2">
                <div class="d-flex align-items-center gap-1 justify-content-end">
                    <input type="number" step="0.01" min="0" name="bill_adjustments[${idx}][amount]" class="form-control form-control-sm text-end ba-amt-input py-0 fw-semibold" style="font-size:0.8rem;height:28px;" placeholder="0.00" value="${escHtml(amtVal)}">
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 ba-remove-btn" title="Remove row" style="line-height:1;">
                        <i class="bi bi-x-lg" style="font-size:0.75rem;"></i>
                    </button>
                </div>
            </td>
        `;

        tbody.appendChild(tr);

        const selEl = tr.querySelector('.ba-master-select');
        const pctEl = tr.querySelector('.ba-pct-input');
        const amtEl = tr.querySelector('.ba-amt-input');
        const modeEl = tr.querySelector('.ba-input-mode');
        const remBtn = tr.querySelector('.ba-remove-btn');

        selEl.addEventListener('change', function () {
            // Switching master clears snapshot lock so newly selected master rules apply
            delete tr.dataset.snapName;
            delete tr.dataset.snapNature;
            delete tr.dataset.snapBase;
            delete tr.dataset.snapGst;
            tr.querySelector('.ba-existing-id').value = '';

            const m = mastersById[this.value];
            if (m) {
                if (m.default_calc_method === 'percent' && parseFloat(m.default_percent || 0) > 0) {
                    tr.dataset.inputMode = 'percent';
                    modeEl.value = 'percent';
                    pctEl.value = parseFloat(m.default_percent).toFixed(2);
                } else {
                    tr.dataset.inputMode = m.default_calc_method === 'percent' ? 'percent' : 'amount';
                    modeEl.value = tr.dataset.inputMode;
                }
            }
            window.recalculateBillAdjustments({ activeRow: tr, activeField: null });
        });

        pctEl.addEventListener('input', function () {
            tr.dataset.inputMode = 'percent';
            modeEl.value = 'percent';
            window.recalculateBillAdjustments({ activeRow: tr, activeField: 'percent' });
        });

        amtEl.addEventListener('input', function () {
            tr.dataset.inputMode = 'amount';
            modeEl.value = 'amount';
            window.recalculateBillAdjustments({ activeRow: tr, activeField: 'amount' });
        });

        remBtn.addEventListener('click', function () {
            tr.remove();
            window.recalculateBillAdjustments();
        });
    };

    window.recalculateBillAdjustments = function (context = null) {
        if (isRecalculating) return;
        isRecalculating = true;

        try {
            const tbody = document.getElementById('billAdjustmentsBody');
            if (!tbody) return;

            const isGst = window.GST_ENABLED === true;
            const isInterstate = window.IS_INTERSTATE === true;
            const activeRow = context && context.activeRow ? context.activeRow : null;
            const activeField = context && context.activeField ? context.activeField : null;

            const { bases, itemTaxable, itemCgst, itemSgst, itemIgst, itemTaxTotal, buckets } = getItemTotalsAndBuckets();
            const trs = Array.from(tbody.querySelectorAll('tr'));

            let taxableAdjNet = 0;
            let nonTaxableAdjNet = 0;
            const summaryLines = [];

            trs.forEach(tr => {
                const meta = resolveRowMeta(tr);
                const pctEl = tr.querySelector('.ba-pct-input');
                const amtEl = tr.querySelector('.ba-amt-input');
                const modeEl = tr.querySelector('.ba-input-mode');
                if (!pctEl || !amtEl || !meta) return;

                const baseAmt = Math.max(0, Number(bases[meta.calc_base] ?? bases.taxable_subtotal) || 0);
                const mode = (tr.dataset.inputMode === 'percent') ? 'percent' : 'amount';
                if (modeEl) modeEl.value = mode;

                let pct = 0;
                let amt = 0;

                if (mode === 'percent') {
                    const rawP = parseFloat(pctEl.value);
                    let safeP = Number.isFinite(rawP) ? rawP : 0;
                    if (safeP < 0) safeP = 0;
                    if (safeP > 100) safeP = 100;
                    pct = round4(safeP);
                    amt = baseAmt > 0 ? round2((baseAmt * pct) / 100) : 0;

                    if (!(tr === activeRow && activeField === 'percent') && pctEl.value !== '') {
                        pctEl.value = pct.toFixed(2);
                    }
                    if (!(tr === activeRow && activeField === 'amount')) {
                        amtEl.value = (pct > 0 || amt > 0) ? amt.toFixed(2) : '';
                    }
                } else {
                    const rawA = parseFloat(amtEl.value);
                    let safeA = Number.isFinite(rawA) ? rawA : 0;
                    if (safeA < 0) safeA = 0;
                    if (meta.nature === 'deduction' && baseAmt > 0 && meta.gst_treatment === 'reduce_taxable_proportional' && safeA > baseAmt) {
                        safeA = baseAmt;
                    }
                    amt = round2(safeA);
                    pct = baseAmt > 0 ? round4((amt / baseAmt) * 100) : 0;

                    if (!(tr === activeRow && activeField === 'amount') && amtEl.value !== '') {
                        amtEl.value = amt.toFixed(2);
                    }
                    if (!(tr === activeRow && activeField === 'percent')) {
                        pctEl.value = (amt > 0) ? pct.toFixed(2) : '';
                    }
                }

                if (amt <= 0) return;

                const signed = meta.nature === 'deduction' ? -amt : amt;
                const isTaxAffecting = isGst && (
                    (meta.nature === 'deduction' && meta.gst_treatment === 'reduce_taxable_proportional') ||
                    (meta.nature === 'addition' && meta.gst_treatment === 'taxable_pro_rata')
                );
                if (isTaxAffecting) {
                    taxableAdjNet += signed;
                } else {
                    nonTaxableAdjNet += signed;
                }

                summaryLines.push({
                    name: meta.name,
                    nature: meta.nature,
                    amount: amt,
                    signed
                });
            });

            // Clamp taxable base >= 0
            let adjTaxableDelta = round2(taxableAdjNet);
            if (itemTaxable + adjTaxableDelta < 0) {
                adjTaxableDelta = -itemTaxable;
            }

            // Multi-GST-rate proportional tax recalculation
            let cgstTotal = itemCgst;
            let sgstTotal = itemSgst;
            let igstTotal = itemIgst;
            let totalTax = itemTaxTotal;

            if (isGst && Math.abs(adjTaxableDelta) > 0.0001 && itemTaxable > 0) {
                const keys = Object.keys(buckets);
                let newCgst = 0, newSgst = 0, newIgst = 0;
                let allocated = 0;
                keys.forEach((k, i) => {
                    const b = buckets[k];
                    const share = (i === keys.length - 1)
                        ? round2(adjTaxableDelta - allocated)
                        : round2(adjTaxableDelta * (b.taxable / itemTaxable));
                    if (i !== keys.length - 1) allocated += share;

                    const newBucketTaxable = Math.max(0, round2(b.taxable + share));
                    const bTax = b.rate > 0 ? round2((newBucketTaxable * b.rate) / 100) : 0;
                    if (isInterstate) {
                        newIgst += bTax;
                    } else {
                        const half = round2(bTax / 2);
                        newCgst += half;
                        newSgst += half;
                    }
                });
                cgstTotal = round2(newCgst);
                sgstTotal = round2(newSgst);
                igstTotal = round2(newIgst);
                totalTax = round2(cgstTotal + sgstTotal + igstTotal);
            }

            const netTaxable = round2(itemTaxable + adjTaxableDelta);
            const preRound = Math.max(0, round2(netTaxable + totalTax + nonTaxableAdjNet));
            const grandTotal = Math.round(preRound);
            const roundOff = round2(grandTotal - preRound);

            // Push live adjustment summary rows into the right-hand summary table
            renderSummaryAdjustmentRows(summaryLines);

            // Update DOM totals safely
            const setTxt = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
            const setVal = (id, v) => { const e = document.getElementById(id); if (e) e.value = v; };

            setTxt('displayTaxableAmount', netTaxable.toFixed(2));
            setVal('inputTaxableAmount', netTaxable.toFixed(2));
            setTxt('displayCgstAmount', cgstTotal.toFixed(2));
            setVal('inputCgstAmount', cgstTotal.toFixed(2));
            setTxt('displaySgstAmount', sgstTotal.toFixed(2));
            setVal('inputSgstAmount', sgstTotal.toFixed(2));
            setTxt('displayIgstAmount', igstTotal.toFixed(2));
            setVal('inputIgstAmount', igstTotal.toFixed(2));
            setVal('inputTotalTaxAmount', totalTax.toFixed(2));
            setTxt('displayRoundOff', roundOff.toFixed(2));
            setVal('inputRoundOff', roundOff.toFixed(2));
            setTxt('displayGrandTotal', grandTotal.toFixed(2));
            setVal('inputGrandTotal', grandTotal.toFixed(2));

            // Keep Paid Amount / Balance Due synced with existing payment mode logic
            const payMode = document.getElementById('paymentModeSelect')?.value || 'credit';
            const paidEl = document.getElementById('inputPaidAmount');
            if (paidEl) {
                if (payMode === 'cash' || payMode === 'upi' || payMode === 'bank') {
                    paidEl.value = grandTotal.toFixed(2);
                } else if (paidEl.dataset.manual !== 'true') {
                    paidEl.value = '0.00';
                }
                const paidVal = Math.max(0, Math.min(grandTotal, parseFloat(paidEl.value || 0) || 0));
                const balVal = Math.max(0, round2(grandTotal - paidVal));
                setTxt('displayBalanceAmount', balVal.toFixed(2));
                setVal('inputBalanceAmount', balVal.toFixed(2));
            }
        } finally {
            isRecalculating = false;
        }
    };

    function renderSummaryAdjustmentRows(lines) {
        // Remove previous dynamic rows
        document.querySelectorAll('.bill-adj-summary-row').forEach(r => r.remove());
        if (!lines.length) return;

        const roundOffSpan = document.getElementById('displayRoundOff');
        const anchorRow = roundOffSpan ? roundOffSpan.closest('tr') : null;
        if (!anchorRow || !anchorRow.parentNode) return;

        lines.forEach(line => {
            const tr = document.createElement('tr');
            tr.className = 'bill-adj-summary-row small';
            const isAdd = line.nature === 'addition';
            const sign = isAdd ? '+' : '−';
            const cls = isAdd ? 'text-success' : 'text-danger';
            tr.innerHTML = `
                <td class="text-muted">${escHtml(line.name)} (${isAdd ? 'Add' : 'Less'}):</td>
                <td class="text-end fw-semibold ${cls}">${sign} ₹ ${line.amount.toFixed(2)}</td>
            `;
            anchorRow.parentNode.insertBefore(tr, anchorRow);
        });
    }

    // Initialize existing saved rows (on edit) or keep empty ready to add
    document.addEventListener('DOMContentLoaded', function () {
        const existing = Array.isArray(cfg.existing) ? cfg.existing : [];
        if (existing.length > 0) {
            existing.forEach(row => window.addBillAdjustmentRow(row));
        }
        // Recalculate once after billing.js populates existing item rows
        setTimeout(() => { window.recalculateBillAdjustments(); }, 80);
    });
})();
