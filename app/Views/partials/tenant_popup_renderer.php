<?php
/**
 * Shared Dynamic Tenant Popup Styles, SVG Presets & Client Renderer
 *
 * Used in two modes:
 *  - $popupPreviewMode = true  -> Provides CSS + SVG presets + render helper for Super Admin Live Preview
 *  - $popupPreviewMode = false -> Also mounts the live tenant overlay modal & polls /api/popups/active
 */
$popupPreviewMode = !empty($popupPreviewMode);
?>
<style>
.myslip-popup-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(15, 23, 42, 0.48);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 18px;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.28s ease, visibility 0.28s ease;
}
.myslip-popup-backdrop.show {
    opacity: 1;
    visibility: visible;
}
.myslip-popup-card {
    position: relative;
    width: 100%;
    max-width: 780px;
    background: #ffffff;
    border-radius: 22px;
    box-shadow: 0 28px 65px -12px rgba(15, 23, 42, 0.34), 0 12px 24px -8px rgba(15, 23, 42, 0.16);
    overflow: hidden;
    transform: translateY(16px) scale(0.97);
    transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1);
    font-family: inherit;
}
.myslip-popup-backdrop.show .myslip-popup-card,
.myslip-popup-card.preview-static {
    transform: translateY(0) scale(1);
}
.myslip-popup-wave {
    position: absolute;
    left: 0;
    bottom: 0;
    width: 100%;
    height: 76px;
    pointer-events: none;
    z-index: 0;
}
.myslip-popup-close {
    position: absolute;
    top: 16px;
    right: 16px;
    z-index: 4;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: none;
    background: #eef4fc;
    color: #1e293b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    cursor: pointer;
    transition: background-color 0.15s ease, transform 0.15s ease;
}
.myslip-popup-close:hover {
    background: #dbeafe;
    color: #0f172a;
    transform: scale(1.06);
}
.myslip-popup-body {
    position: relative;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 28px;
    padding: 32px 38px 36px 34px;
}
.myslip-popup-body.no-visual {
    display: block;
    padding: 36px 44px;
}
.myslip-popup-left {
    flex: 0 0 42%;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    justify-content: space-between;
    min-width: 0;
}
.myslip-popup-brand {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 18px;
    user-select: none;
}
.myslip-popup-brand-icon {
    font-size: 1.65rem;
    color: #0284c7;
    line-height: 1;
}
.myslip-popup-brand-text {
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #0f172a;
    line-height: 1;
}
.myslip-popup-brand-text span {
    background: linear-gradient(135deg, #06b6d4 0%, #0284c7 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.myslip-popup-visual {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
}
.myslip-popup-visual svg {
    width: 100%;
    max-width: 265px;
    height: auto;
    display: block;
}
.myslip-popup-visual img {
    max-width: 100%;
    max-height: 225px;
    object-fit: contain;
    border-radius: 14px;
}
.myslip-popup-right {
    flex: 1 1 58%;
    min-width: 0;
    padding-top: 4px;
}
.myslip-popup-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #eaf1fe;
    color: #1d4ed8;
    font-weight: 700;
    font-size: 0.85rem;
    padding: 7px 16px;
    border-radius: 999px;
    margin-bottom: 16px;
}
.myslip-popup-badge i {
    font-size: 0.95rem;
}
.myslip-popup-title {
    margin: 0 0 12px 0;
    line-height: 1.18;
    letter-spacing: -0.02em;
}
.myslip-popup-title-prefix {
    display: block;
    font-size: 1.9rem;
    font-weight: 800;
    color: #0f172a;
}
.myslip-popup-title-highlight {
    display: block;
    font-size: 2.05rem;
    font-weight: 800;
    background: linear-gradient(90deg, #0284c7 0%, #1d4ed8 65%, #1e40af 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.myslip-popup-desc {
    color: #334155;
    font-size: 0.98rem;
    line-height: 1.55;
    margin: 0 0 24px 0;
    white-space: pre-line;
}
.myslip-popup-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
}
.myslip-popup-btn-secondary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 22px;
    border-radius: 10px;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    color: #1e293b;
    font-weight: 600;
    font-size: 0.92rem;
    cursor: pointer;
    transition: all 0.16s ease;
}
.myslip-popup-btn-secondary:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a;
}
.myslip-popup-btn-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 24px;
    border-radius: 10px;
    border: none;
    background: linear-gradient(135deg, #0284c7 0%, #1d4ed8 100%);
    color: #ffffff !important;
    text-decoration: none !important;
    font-weight: 700;
    font-size: 0.93rem;
    cursor: pointer;
    box-shadow: 0 8px 20px -4px rgba(29, 78, 216, 0.45);
    transition: transform 0.16s ease, box-shadow 0.16s ease;
}
.myslip-popup-btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 12px 24px -4px rgba(29, 78, 216, 0.55);
    color: #ffffff !important;
}

@media (max-width: 720px) {
    .myslip-popup-body {
        flex-direction: column;
        text-align: center;
        padding: 24px 20px 28px;
        gap: 16px;
    }
    .myslip-popup-left {
        flex: none;
        width: 100%;
        align-items: center;
    }
    .myslip-popup-visual svg {
        max-width: 195px;
    }
    .myslip-popup-title-prefix {
        font-size: 1.45rem;
    }
    .myslip-popup-title-highlight {
        font-size: 1.58rem;
    }
    .myslip-popup-actions {
        justify-content: center;
    }
}
</style>

<script>
window.MYSLIP_POPUP_SVGS = {
    laptop_receipt: `
        <svg viewBox="0 0 320 250" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="152" cy="130" r="98" fill="#E0F2FE"/>
            <circle cx="90" cy="172" r="46" fill="#BAE6FD" opacity="0.65"/>
            <path d="M236 52 L248 34" stroke="#0284C7" stroke-width="5" stroke-linecap="round"/>
            <path d="M254 68 L272 56" stroke="#06B6D4" stroke-width="5" stroke-linecap="round"/>
            <path d="M261 91 L280 87" stroke="#38BDF8" stroke-width="4.5" stroke-linecap="round"/>
            <g transform="rotate(-4 156 146)">
                <rect x="46" y="72" width="218" height="136" rx="14" fill="#0F172A"/>
                <rect x="55" y="81" width="200" height="118" rx="8" fill="url(#msScreenGrad)"/>
                <path d="M26 208 H286 L274 224 C272 227 268 229 264 229 H48 C44 229 40 227 38 224 L26 208Z" fill="#CBD5E1"/>
                <rect x="130" y="212" width="52" height="5" rx="2.5" fill="#94A3B8"/>
                <rect x="74" y="138" width="16" height="5" rx="2.5" fill="#38BDF8" opacity="0.8"/>
                <rect x="70" y="150" width="20" height="5" rx="2.5" fill="#38BDF8" opacity="0.6"/>
                <rect x="76" y="162" width="14" height="5" rx="2.5" fill="#38BDF8" opacity="0.8"/>
                <rect x="94" y="42" width="122" height="148" rx="10" fill="#FFFFFF" filter="url(#msShadow)"/>
                <path d="M94 186 L104 194 L114 186 L124 194 L134 186 L144 194 L154 186 L164 194 L174 186 L184 194 L194 186 L204 194 L216 186 V176 H94 V186Z" fill="#FFFFFF"/>
                <rect x="104" y="42" width="102" height="10" rx="5" fill="#0F172A" opacity="0.85"/>
                <text x="155" y="84" text-anchor="middle" font-family="system-ui, -apple-system, sans-serif" font-weight="800" font-size="22" fill="#0F172A">MYSLIP</text>
                <rect x="112" y="102" width="58" height="7" rx="3.5" fill="#93C5FD"/>
                <rect x="182" y="102" width="18" height="7" rx="3.5" fill="#60A5FA"/>
                <rect x="112" y="118" width="48" height="7" rx="3.5" fill="#BFDBFE"/>
                <rect x="182" y="118" width="18" height="7" rx="3.5" fill="#93C5FD"/>
                <rect x="112" y="134" width="64" height="7" rx="3.5" fill="#93C5FD"/>
                <rect x="182" y="134" width="18" height="7" rx="3.5" fill="#60A5FA"/>
                <rect x="112" y="150" width="42" height="7" rx="3.5" fill="#DBEAFE"/>
                <circle cx="195" cy="158" r="24" fill="#22C55E"/>
                <path d="M184 158 L192 166 L207 150" stroke="#FFFFFF" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
            </g>
            <defs>
                <linearGradient id="msScreenGrad" x1="55" y1="81" x2="255" y2="199" gradientUnits="userSpaceOnUse">
                    <stop stop-color="#0EA5E9"/>
                    <stop offset="1" stop-color="#1D4ED8"/>
                </linearGradient>
                <filter id="msShadow" x="82" y="34" width="146" height="174" filterUnits="userSpaceOnUse">
                    <feDropShadow dx="0" dy="8" stdDeviation="6" flood-color="#0F172A" flood-opacity="0.18"/>
                </filter>
            </defs>
        </svg>`,
    announcement: `
        <svg viewBox="0 0 300 230" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="150" cy="118" r="92" fill="#E0F2FE"/>
            <circle cx="215" cy="65" r="28" fill="#DBEAFE"/>
            <path d="M85 110 L195 62 V174 L85 138 Z" fill="url(#msMegaGrad)"/>
            <rect x="54" y="106" width="36" height="36" rx="10" fill="#0F172A"/>
            <path d="M98 140 L114 182 C116 188 122 190 128 188 L138 184 C143 182 145 176 143 171 L130 144 Z" fill="#1E293B"/>
            <ellipse cx="195" cy="118" rx="12" ry="56" fill="#0284C7"/>
            <path d="M225 90 L250 78" stroke="#0EA5E9" stroke-width="6" stroke-linecap="round"/>
            <path d="M230 118 H260" stroke="#1D4ED8" stroke-width="6" stroke-linecap="round"/>
            <path d="M225 146 L250 158" stroke="#38BDF8" stroke-width="6" stroke-linecap="round"/>
            <defs>
                <linearGradient id="msMegaGrad" x1="85" y1="62" x2="195" y2="174" gradientUnits="userSpaceOnUse">
                    <stop stop-color="#38BDF8"/>
                    <stop offset="1" stop-color="#1D4ED8"/>
                </linearGradient>
            </defs>
        </svg>`,
    gst_shield: `
        <svg viewBox="0 0 300 230" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="150" cy="115" r="92" fill="#DCFCE7"/>
            <path d="M150 34 L222 62 V122 C222 164 191 196 150 208 C109 196 78 164 78 122 V62 L150 34 Z" fill="url(#msShieldGrad)"/>
            <path d="M150 50 L208 73 V120 C208 154 183 181 150 192 C117 181 92 154 92 120 V73 L150 50 Z" fill="#FFFFFF" opacity="0.16"/>
            <path d="M122 120 L142 140 L182 98" stroke="#FFFFFF" stroke-width="11" stroke-linecap="round" stroke-linejoin="round"/>
            <defs>
                <linearGradient id="msShieldGrad" x1="78" y1="34" x2="222" y2="208" gradientUnits="userSpaceOnUse">
                    <stop stop-color="#10B981"/>
                    <stop offset="1" stop-color="#0284C7"/>
                </linearGradient>
            </defs>
        </svg>`,
    rocket_upgrade: `
        <svg viewBox="0 0 300 230" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="150" cy="118" r="92" fill="#EDE9FE"/>
            <path d="M150 34 C185 66 196 112 184 156 H116 C104 112 115 66 150 34 Z" fill="url(#msRocketGrad)"/>
            <circle cx="150" cy="102" r="20" fill="#FFFFFF"/>
            <circle cx="150" cy="102" r="12" fill="#38BDF8"/>
            <path d="M116 130 L88 158 L112 164 Z" fill="#1D4ED8"/>
            <path d="M184 130 L212 158 L188 164 Z" fill="#1D4ED8"/>
            <path d="M134 156 L150 200 L166 156 Z" fill="#F59E0B"/>
            <path d="M142 156 L150 184 L158 156 Z" fill="#FEF08A"/>
            <defs>
                <linearGradient id="msRocketGrad" x1="112" y1="34" x2="188" y2="156" gradientUnits="userSpaceOnUse">
                    <stop stop-color="#0EA5E9"/>
                    <stop offset="1" stop-color="#4F46E5"/>
                </linearGradient>
            </defs>
        </svg>`
};

window.buildMyslipPopupCardHtml = function(popup, isPreview) {
    const esc = function(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    };

    const showLogo = !!popup.show_brand_logo;
    const imgType = popup.image_type || 'preset';
    let visualHtml = '';
    if (imgType === 'preset') {
        visualHtml = window.MYSLIP_POPUP_SVGS[popup.image_preset] || window.MYSLIP_POPUP_SVGS.laptop_receipt;
    } else if ((imgType === 'upload' || imgType === 'url') && popup.image_url) {
        visualHtml = '<img src="' + esc(popup.image_url) + '" alt="Popup Visual">';
    }

    const hasLeftCol = showLogo || visualHtml !== '';
    const badgeHtml = popup.badge_text
        ? '<div class="myslip-popup-badge">'
          + (popup.badge_icon ? '<i class="bi ' + esc(popup.badge_icon) + '"></i>' : '')
          + '<span>' + esc(popup.badge_text) + '</span></div>'
        : '';

    const titleHtml = (popup.title_prefix || popup.title_highlight)
        ? '<h2 class="myslip-popup-title">'
          + (popup.title_prefix ? '<span class="myslip-popup-title-prefix">' + esc(popup.title_prefix) + '</span>' : '')
          + (popup.title_highlight ? '<span class="myslip-popup-title-highlight">' + esc(popup.title_highlight) + '</span>' : '')
          + '</h2>'
        : '';

    const descHtml = popup.description
        ? '<p class="myslip-popup-desc">' + esc(popup.description) + '</p>'
        : '';

    const secBtn = popup.secondary_btn_text
        ? '<button type="button" class="myslip-popup-btn-secondary" data-popup-action="dismiss">' + esc(popup.secondary_btn_text) + '</button>'
        : '';

    let priBtn = '';
    if (popup.primary_btn_text) {
        if (isPreview) {
            priBtn = '<button type="button" class="myslip-popup-btn-primary">'
                + '<span>' + esc(popup.primary_btn_text) + '</span><i class="bi bi-chevron-right"></i></button>';
        } else {
            const href = popup.primary_btn_url ? esc(popup.primary_btn_url) : 'javascript:void(0)';
            const targetAttr = (popup.primary_btn_url && popup.primary_btn_new_tab) ? ' target="_blank" rel="noopener noreferrer"' : '';
            priBtn = '<a href="' + href + '"' + targetAttr + ' class="myslip-popup-btn-primary" data-popup-action="click">'
                + '<span>' + esc(popup.primary_btn_text) + '</span><i class="bi bi-chevron-right"></i></a>';
        }
    }

    return ''
        + '<div class="myslip-popup-card ' + (isPreview ? 'preview-static' : '') + '">'
        + '  <svg class="myslip-popup-wave" viewBox="0 0 780 76" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">'
        + '    <path d="M0 32 C130 0, 260 66, 420 48 C560 32, 660 58, 780 68 L780 76 L0 76 Z" fill="#E0F2FE" opacity="0.65"/>'
        + '    <path d="M0 48 C150 20, 290 74, 490 64 L780 76 L0 76 Z" fill="#DBEAFE" opacity="0.55"/>'
        + '  </svg>'
        + '  <button type="button" class="myslip-popup-close" data-popup-action="dismiss" aria-label="Close"><i class="bi bi-x-lg"></i></button>'
        + '  <div class="myslip-popup-body ' + (hasLeftCol ? '' : 'no-visual') + '">'
        + (hasLeftCol
            ? '    <div class="myslip-popup-left">'
              + (showLogo ? '<div class="myslip-popup-brand"><i class="bi bi-receipt-cutoff myslip-popup-brand-icon"></i><span class="myslip-popup-brand-text">MY<span>SLIP</span></span></div>' : '')
              + (visualHtml ? '<div class="myslip-popup-visual">' + visualHtml + '</div>' : '')
              + '    </div>'
            : '')
        + '    <div class="myslip-popup-right">'
        +        badgeHtml + titleHtml + descHtml
        +        ((secBtn || priBtn) ? '<div class="myslip-popup-actions">' + secBtn + priBtn + '</div>' : '')
        + '    </div>'
        + '  </div>'
        + '</div>';
};
</script>

<?php if (!$popupPreviewMode): ?>
<div id="myslipTenantPopupRoot" class="myslip-popup-backdrop" role="dialog" aria-modal="true" aria-hidden="true"></div>
<script>
(function() {
    let popupTimer = null;
    let activePopup = null;
    const root = document.getElementById('myslipTenantPopupRoot');
    if (!root) return;

    const ACTIVE_API_URL = <?= json_encode(url('/api/popups/active')) ?>;
    const INTERACT_API_URL = <?= json_encode(url('/api/popups/interact')) ?>;

    function sendInteraction(popupId, action) {
        if (!popupId) return;
        const body = new URLSearchParams({ popup_id: String(popupId), action: action });
        fetch(INTERACT_API_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body.toString(),
            credentials: 'same-origin'
        }).catch(function() {});
    }

    function closePopup(recordDismiss) {
        if (popupTimer) {
            clearTimeout(popupTimer);
            popupTimer = null;
        }
        const closingId = activePopup ? activePopup.id : 0;
        activePopup = null;
        root.classList.remove('show');
        root.setAttribute('aria-hidden', 'true');
        setTimeout(function() {
            if (!root.classList.contains('show')) {
                root.innerHTML = '';
            }
        }, 300);
        if (recordDismiss && closingId) {
            sendInteraction(closingId, 'dismissed');
        }
    }

    function showPopup(popup) {
        activePopup = popup;
        root.innerHTML = window.buildMyslipPopupCardHtml(popup, false);
        root.setAttribute('aria-hidden', 'false');
        requestAnimationFrame(function() {
            root.classList.add('show');
        });
        sendInteraction(popup.id, 'seen');
    }

    function checkTenantPopup() {
        if (popupTimer) {
            clearTimeout(popupTimer);
            popupTimer = null;
        }
        const currentPath = window.location.pathname || '/dashboard';
        const sep = ACTIVE_API_URL.includes('?') ? '&' : '?';
        fetch(ACTIVE_API_URL + sep + 'path=' + encodeURIComponent(currentPath), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(res) {
            if (!res || !res.success || !res.popup) return;
            const delayMs = Math.max(0, parseInt(res.popup.delay_seconds || 0, 10)) * 1000;
            popupTimer = setTimeout(function() {
                showPopup(res.popup);
            }, delayMs);
        })
        .catch(function() {});
    }

    root.addEventListener('click', function(e) {
        if (e.target === root) {
            closePopup(true);
            return;
        }
        const dismissEl = e.target.closest('[data-popup-action="dismiss"]');
        if (dismissEl) {
            e.preventDefault();
            closePopup(true);
            return;
        }
        const clickEl = e.target.closest('[data-popup-action="click"]');
        if (clickEl && activePopup) {
            const pid = activePopup.id;
            const hasUrl = !!activePopup.primary_btn_url;
            sendInteraction(pid, 'clicked');
            if (!hasUrl) {
                e.preventDefault();
                closePopup(false);
            } else {
                closePopup(false);
            }
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && root.classList.contains('show')) {
            closePopup(true);
        }
    });

    // Expose hooks for seamless navigation and global Esc priority handling
    window.myslipCheckTenantPopup = checkTenantPopup;
    window.myslipCloseTenantPopup = function() {
        if (root && root.classList.contains('show')) {
            closePopup(true);
            return true;
        }
        return false;
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkTenantPopup);
    } else {
        checkTenantPopup();
    }
})();
</script>
<?php endif; ?>
