<?php
$waTemplateValue = $settings['whatsapp_message_template'] ?? ($defaultWhatsappTemplate ?? \App\Services\WhatsAppTemplateEngine::getDefaultTemplate());
$waCategories = $variableCategories ?? \App\Services\WhatsAppTemplateEngine::getVariableCategories($company ?? null);
$waSampleMap = $sampleMap ?? \App\Services\WhatsAppTemplateEngine::getSampleMap($company ?? null);
$waDefaultTpl = $defaultWhatsappTemplate ?? \App\Services\WhatsAppTemplateEngine::getDefaultTemplate();
$waCompanyDisplayName = trim((string)($company['company_name'] ?? \App\Core\Session::get('company_name', 'MYSLIP Traders')));
?>

<style>
/* WhatsApp Dynamic Variable Chips & Live Preview */
.wa-vars-panel {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 16px;
}
.wa-var-category {
    margin-bottom: 12px;
}
.wa-var-category:last-child {
    margin-bottom: 0;
}
.wa-var-category-title {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #475569;
    margin-bottom: 7px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.wa-var-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
.wa-var-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 11px;
    font-size: 0.81rem;
    font-weight: 600;
    line-height: 1.2;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #1e293b;
    cursor: pointer;
    user-select: none;
    transition: all 0.16s ease;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}
.wa-var-chip .wa-chip-icon {
    font-size: 0.82rem;
    opacity: 0.9;
}
.wa-var-chip .wa-chip-plus {
    font-size: 0.7rem;
    opacity: 0.45;
    transition: opacity 0.15s ease, transform 0.15s ease;
}
.wa-var-chip:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
}
.wa-var-chip:hover .wa-chip-plus {
    opacity: 0.95;
    transform: scale(1.15);
}
.wa-var-chip:active {
    transform: scale(0.96);
}
.wa-var-chip:focus-visible {
    outline: 2px solid #25D366;
    outline-offset: 2px;
}

/* Category Tints */
.wa-cat-customer .wa-var-chip {
    border-color: #bfdbfe;
    background: #eff6ff;
    color: #1e40af;
}
.wa-cat-customer .wa-var-chip:hover {
    background: #dbeafe;
    border-color: #60a5fa;
}
.wa-cat-invoice .wa-var-chip {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #166534;
}
.wa-cat-invoice .wa-var-chip:hover {
    background: #dcfce7;
    border-color: #4ade80;
}
.wa-cat-business .wa-var-chip {
    border-color: #ddd6fe;
    background: #f5f3ff;
    color: #5b21b6;
}
.wa-cat-business .wa-var-chip:hover {
    background: #ede9fe;
    border-color: #a78bfa;
}

/* Click Confirmation State on Chip */
.wa-var-chip.wa-chip-inserted {
    background: #16a34a !important;
    border-color: #15803d !important;
    color: #ffffff !important;
    box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.25) !important;
}

/* Textarea Editor */
.wa-template-textarea {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    font-size: 0.92rem;
    line-height: 1.55;
    border-radius: 10px;
    border: 1.5px solid #cbd5e1;
    padding: 12px 14px;
    resize: vertical;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
.wa-template-textarea:focus {
    border-color: #25D366;
    box-shadow: 0 0 0 3px rgba(37, 211, 102, 0.16);
}
.wa-template-textarea.wa-editor-pulse {
    border-color: #16a34a !important;
    box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.22) !important;
}

/* Inline Non-Intrusive Feedback Pill */
.wa-insert-feedback {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.76rem;
    font-weight: 600;
    color: #15803d;
    background: #dcfce7;
    border: 1px solid #86efac;
    border-radius: 999px;
    padding: 2px 10px;
    opacity: 0;
    transform: translateY(3px);
    transition: opacity 0.2s ease, transform 0.2s ease;
    pointer-events: none;
}
.wa-insert-feedback.show {
    opacity: 1;
    transform: translateY(0);
}

/* WhatsApp Live Preview Frame */
.wa-preview-shell {
    border-radius: 14px;
    overflow: hidden;
    border: 1px solid #cbd5e1;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
    background: #efeae2;
}
.wa-preview-header {
    background: #075e54;
    color: #ffffff;
    padding: 10px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.wa-preview-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.18);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}
.wa-preview-body {
    padding: 16px 14px;
    min-height: 290px;
    max-height: 460px;
    overflow-y: auto;
    background-color: #efeae2;
    background-image: radial-gradient(rgba(11, 20, 26, 0.05) 1px, transparent 1px);
    background-size: 16px 16px;
}
.wa-preview-bubble {
    background: #d9fdd3;
    color: #111b21;
    border-radius: 10px 0 10px 10px;
    padding: 10px 13px 7px 13px;
    max-width: 94%;
    margin-left: auto;
    box-shadow: 0 1px 2px rgba(11, 20, 26, 0.14);
    font-size: 0.87rem;
    line-height: 1.48;
    word-wrap: break-word;
    white-space: pre-wrap;
    position: relative;
}
.wa-preview-meta {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 4px;
    font-size: 0.68rem;
    color: #667781;
    margin-top: 4px;
}
.wa-preview-meta .bi-check2-all {
    color: #53bdeb;
    font-size: 0.88rem;
}
.wa-preview-highlight {
    background: #bbf7d0;
    color: #14532d;
    padding: 0 3px;
    border-radius: 4px;
    animation: waPreviewFlash 1.4s ease forwards;
}
.wa-preview-link {
    color: #027eb5;
    text-decoration: underline;
    word-break: break-all;
}
@keyframes waPreviewFlash {
    0% { background: #4ade80; color: #052e16; }
    65% { background: #bbf7d0; color: #14532d; }
    100% { background: transparent; color: inherit; }
}
@media (max-width: 576px) {
    .wa-var-chip {
        padding: 7px 12px;
        font-size: 0.82rem;
    }
    .wa-preview-bubble {
        max-width: 100%;
    }
}
</style>

<div class="row g-4 align-items-start">
    <!-- Left Column: Variable Chips + Message Editor -->
    <div class="col-lg-7">
        <!-- Categorized Clickable Variable Buttons -->
        <div class="wa-vars-panel mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2 pb-2 border-bottom">
                <div>
                    <div class="fw-bold text-dark small d-flex align-items-center gap-1">
                        <i class="bi bi-magic text-success"></i>
                        <span>Insert Dynamic Details</span>
                    </div>
                    <div class="text-muted" style="font-size: 0.76rem;">
                        Click any button to insert it at your cursor position — no need to type variable codes manually.
                    </div>
                </div>
            </div>

            <?php foreach ($waCategories as $cat): ?>
                <div class="wa-var-category <?= e($cat['badge_class']) ?>">
                    <div class="wa-var-category-title">
                        <i class="bi <?= e($cat['icon']) ?>"></i>
                        <span><?= e($cat['title']) ?></span>
                    </div>
                    <div class="wa-var-chips">
                        <?php foreach ($cat['variables'] as $var): ?>
                            <button type="button"
                                    class="wa-var-chip"
                                    data-var-token="<?= e($var['token']) ?>"
                                    data-var-label="<?= e($var['label']) ?>"
                                    data-bs-toggle="tooltip"
                                    data-bs-placement="top"
                                    data-bs-trigger="hover focus"
                                    title="<?= e($var['description']) ?>"
                                    aria-label="Insert <?= e($var['label']) ?>">
                                <i class="bi <?= e($var['icon']) ?> wa-chip-icon"></i>
                                <span><?= e($var['label']) ?></span>
                                <i class="bi bi-plus-lg wa-chip-plus"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Message Template Textarea -->
        <div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <label class="form-label fw-bold small text-dark mb-0" for="waTemplateEditor">
                        <i class="bi bi-chat-text me-1 text-success"></i> WhatsApp Invoice Message
                    </label>
                    <span id="waInsertFeedback" class="wa-insert-feedback" role="status" aria-live="polite">
                        <i class="bi bi-check-circle-fill"></i>
                        <span id="waInsertFeedbackText">Inserted</span>
                    </span>
                </div>
                <button type="button" id="btnResetWaTemplate" class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size: 0.76rem;" title="Restore default WhatsApp invoice message">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Default
                </button>
            </div>

            <textarea name="whatsapp_message_template"
                      id="waTemplateEditor"
                      class="form-control wa-template-textarea"
                      rows="10"
                      placeholder="Type your WhatsApp invoice message here and click the buttons above to insert customer, invoice, or business details..."
                      required><?= e($waTemplateValue) ?></textarea>

            <div class="d-flex flex-wrap justify-content-between align-items-center mt-2 text-muted" style="font-size: 0.76rem;">
                <span>
                    <i class="bi bi-info-circle me-1"></i>
                    Supports WhatsApp formatting: <code>*bold*</code>, <code>_italic_</code>, <code>~strike~</code>, emojis &amp; line breaks.
                </span>
                <span id="waCharCount" class="fw-semibold">0 characters</span>
            </div>
        </div>
    </div>

    <!-- Right Column: Real-Time WhatsApp Live Preview -->
    <div class="col-lg-5">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="fw-bold small text-dark">
                <i class="bi bi-whatsapp text-success me-1"></i> Live WhatsApp Preview
            </span>
            <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">
                Updates Live
            </span>
        </div>

        <div class="wa-preview-shell">
            <div class="wa-preview-header">
                <div class="wa-preview-avatar">
                    <i class="bi bi-shop"></i>
                </div>
                <div class="min-w-0">
                    <div class="fw-bold small text-truncate"><?= e($waCompanyDisplayName) ?></div>
                    <div style="font-size: 0.7rem; opacity: 0.85;">WhatsApp Invoice Preview</div>
                </div>
            </div>
            <div class="wa-preview-body">
                <div class="wa-preview-bubble">
                    <div id="waLivePreviewContent"></div>
                    <div class="wa-preview-meta">
                        <span id="waPreviewTime"><?= date('h:i A') ?></span>
                        <i class="bi bi-check2-all"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="small text-muted mt-2" style="font-size: 0.75rem;">
            <i class="bi bi-sparkles text-success me-1"></i>
            Preview displays sample customer &amp; invoice values. Actual invoice details are filled in automatically when sharing via WhatsApp.
        </div>
    </div>
</div>

<script>
(function() {
    const WA_SAMPLE_MAP = <?= json_encode($waSampleMap, JSON_UNESCAPED_UNICODE) ?>;
    const WA_DEFAULT_TEMPLATE = <?= json_encode($waDefaultTpl, JSON_UNESCAPED_UNICODE) ?>;

    function escapeWaHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatWhatsAppPreviewHtml(rawText, highlightToken) {
        if (!rawText || !rawText.trim()) {
            return '<span class="text-muted fst-italic">Start typing or click any detail button to preview your WhatsApp invoice message...</span>';
        }

        // 1. Escape HTML first for complete XSS safety
        let safe = escapeWaHtml(rawText);

        // 2. Replace dynamic variables with sample values (optionally highlighting newly inserted one)
        Object.keys(WA_SAMPLE_MAP).forEach(function(token) {
            const sampleVal = escapeWaHtml(WA_SAMPLE_MAP[token].value || '');
            const escapedToken = escapeWaHtml(token);
            const replacement = (highlightToken && token === highlightToken)
                ? '<mark class="wa-preview-highlight">' + sampleVal + '</mark>'
                : sampleVal;
            safe = safe.split(escapedToken).join(replacement);
        });

        // 3. Apply safe WhatsApp inline formatting (*bold*, _italic_, ~strike~) and style URLs
        safe = safe.replace(/\*([^\*\n]+)\*/g, '<strong>$1</strong>');
        safe = safe.replace(/(^|[\s(])_([^_\n]+)_(?=$|[\s.,!?:;)])/g, '$1<em>$2</em>');
        safe = safe.replace(/~([^~\n]+)~/g, '<del>$1</del>');
        safe = safe.replace(/(https?:\/\/[^\s<]+)/g, '<span class="wa-preview-link">$1</span>');

        return safe;
    }

    document.addEventListener('DOMContentLoaded', function() {
        const editor = document.getElementById('waTemplateEditor');
        const previewEl = document.getElementById('waLivePreviewContent');
        const charCountEl = document.getElementById('waCharCount');
        const feedbackEl = document.getElementById('waInsertFeedback');
        const feedbackTextEl = document.getElementById('waInsertFeedbackText');
        const resetBtn = document.getElementById('btnResetWaTemplate');
        const chips = document.querySelectorAll('.wa-var-chip');

        if (!editor || !previewEl) return;

        // Track last cursor / selection position so mobile tap (which blurs textarea first) still inserts accurately
        let savedStart = editor.value.length;
        let savedEnd = editor.value.length;
        let hasTrackedSelection = false;
        let feedbackTimer = null;
        let editorPulseTimer = null;

        function saveSelection() {
            if (typeof editor.selectionStart === 'number' && typeof editor.selectionEnd === 'number') {
                savedStart = editor.selectionStart;
                savedEnd = editor.selectionEnd;
                hasTrackedSelection = true;
            }
        }

        function updatePreview(highlightToken) {
            const val = editor.value || '';
            previewEl.innerHTML = formatWhatsAppPreviewHtml(val, highlightToken || null);
            if (charCountEl) {
                const len = val.length;
                charCountEl.textContent = len + (len === 1 ? ' character' : ' characters');
            }
        }

        function showFeedback(message) {
            if (!feedbackEl || !feedbackTextEl) return;
            feedbackTextEl.textContent = message;
            feedbackEl.classList.add('show');
            if (feedbackTimer) clearTimeout(feedbackTimer);
            feedbackTimer = setTimeout(function() {
                feedbackEl.classList.remove('show');
            }, 2200);
        }

        function insertVariableAtCursor(token, label, chipBtn) {
            const text = editor.value || '';
            let start = hasTrackedSelection ? savedStart : text.length;
            let end = hasTrackedSelection ? savedEnd : text.length;

            // If editor currently has focus, read live selection directly
            if (document.activeElement === editor && typeof editor.selectionStart === 'number') {
                start = editor.selectionStart;
                end = editor.selectionEnd;
            }

            start = Math.max(0, Math.min(start, text.length));
            end = Math.max(start, Math.min(end, text.length));

            const before = text.substring(0, start);
            const after = text.substring(end);

            // Smart spacing so inserted variable reads naturally without breaking formatting symbols (*, _, ~, etc.)
            const charBefore = before.length > 0 ? before.charAt(before.length - 1) : '';
            const charAfter = after.length > 0 ? after.charAt(0) : '';

            const needsLeadingSpace = charBefore !== '' && /[A-Za-z0-9,.:;!?)\]]/.test(charBefore);
            const needsTrailingSpace = charAfter !== '' && /[A-Za-z0-9]/.test(charAfter);

            const inserted = (needsLeadingSpace ? ' ' : '') + token + (needsTrailingSpace ? ' ' : '');
            const newText = before + inserted + after;
            const newCaretPos = before.length + (needsLeadingSpace ? 1 : 0) + token.length;

            editor.value = newText;
            editor.focus();
            editor.setSelectionRange(newCaretPos, newCaretPos);

            savedStart = newCaretPos;
            savedEnd = newCaretPos;
            hasTrackedSelection = true;

            // Visual feedback: chip pulse + editor highlight + non-intrusive inline confirmation + live preview highlight
            if (chipBtn) {
                chipBtn.classList.add('wa-chip-inserted');
                setTimeout(function() {
                    chipBtn.classList.remove('wa-chip-inserted');
                }, 480);
            }

            editor.classList.remove('wa-editor-pulse');
            void editor.offsetWidth;
            editor.classList.add('wa-editor-pulse');
            if (editorPulseTimer) clearTimeout(editorPulseTimer);
            editorPulseTimer = setTimeout(function() {
                editor.classList.remove('wa-editor-pulse');
            }, 650);

            showFeedback(label + ' inserted');
            updatePreview(token);
        }

        ['keyup', 'mouseup', 'select', 'click', 'input', 'blur'].forEach(function(evt) {
            editor.addEventListener(evt, saveSelection);
        });

        editor.addEventListener('input', function() {
            updatePreview(null);
        });

        // Initialize Bootstrap tooltips for variable buttons (desktop hover/focus)
        if (window.bootstrap && window.bootstrap.Tooltip) {
            chips.forEach(function(btn) {
                window.bootstrap.Tooltip.getOrCreateInstance(btn, {
                    trigger: 'hover focus',
                    container: 'body'
                });
            });
        }

        chips.forEach(function(btn) {
            // Prevent desktop mousedown from stealing focus/selection from textarea
            btn.addEventListener('mousedown', function(e) {
                e.preventDefault();
            });

            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const token = this.getAttribute('data-var-token');
                const label = this.getAttribute('data-var-label') || 'Variable';
                if (!token) return;

                // Hide tooltip immediately on click so it doesn't linger on touch devices
                if (window.bootstrap && window.bootstrap.Tooltip) {
                    const tip = window.bootstrap.Tooltip.getInstance(this);
                    if (tip) tip.hide();
                }

                insertVariableAtCursor(token, label, this);
            });
        });

        if (resetBtn) {
            resetBtn.addEventListener('click', function() {
                editor.value = WA_DEFAULT_TEMPLATE;
                editor.focus();
                const len = editor.value.length;
                editor.setSelectionRange(len, len);
                savedStart = len;
                savedEnd = len;
                hasTrackedSelection = true;
                updatePreview(null);
                showFeedback('Default template restored');
            });
        }

        // Initial render of live preview
        updatePreview(null);
    });
})();
</script>
