/**
 * MYSLIP.IN — Zero-Dependency Pure SVG 1D Barcode Encoder (Cloud & Offline)
 * Mirrors App\Services\BarcodeEncoder exactly: CODE128, CODE39, EAN13, EAN8, UPCA.
 */
(function(global) {
    'use strict';

    const CODE128_PATTERNS = [
        '11011001100','11001101100','11001100110','10010011000','10010001100','10001001100','10011001000','10011000100',
        '10001100100','11001001000','11001000100','11000100100','10110011100','10011011100','10011001110','10111001100',
        '10011101100','10011100110','11001110010','11001011100','11001001110','11011100100','11001110100','11101101110',
        '11101001100','11100101100','11100100110','11101100100','11100110100','11100110010','11011011000','11011000110',
        '11000110110','10100011000','10001011000','10001000110','10110001000','10001101000','10001100010','11010001000',
        '11000101000','11000100010','10110111000','10110001110','10001101110','10111011000','10111000110','10001110110',
        '11101110110','11010001110','11000101110','11011101000','11011100010','11011101110','11101011000','11101000110',
        '11100010110','11101101000','11101100010','11100011010','11101111010','11001000010','11110001010','10100110000',
        '10100001100','10010110000','10010000110','10000101100','10000100110','10110010000','10110000100','10011010000',
        '10011000010','10000110100','10000110010','11000010010','11001010000','11110111010','11000010100','10001111010',
        '10100111100','10010111100','10010011110','10111100100','10011110100','10011110010','11110100100','11110010100',
        '11110010010','11011011110','11011110110','11110110110','10101111000','10100011110','10001011110','10111101000',
        '10111100010','11110101000','11110100010','10111011110','10111101110','11101011110','11110101110','11010000100',
        '11010010000','11010011100','1100011101011'
    ];

    const CODE39_MAP = {
        '0':'nnnwwnwnn','1':'wnnwnnnnw','2':'nnwwnnnnw','3':'wnwwnnnnn','4':'nnnwwnnnw','5':'wnnwwnnnn',
        '6':'nnwwwnnnn','7':'nnnwnnwnw','8':'wnnwnnwnn','9':'nnwwnnwnn','A':'wnnnnwnnw','B':'nnwnnwnnw',
        'C':'wnwnnwnnn','D':'nnnnwwnnw','E':'wnnnwwnnn','F':'nnwnwwnnn','G':'nnnnnwwnw','H':'wnnnnwwnn',
        'I':'nnwnnwwnn','J':'nnnnwwwnn','K':'wnnnnnnww','L':'nnwnnnnww','M':'wnwnnnnwn','N':'nnnnwnnww',
        'O':'wnnnwnnwn','P':'nnwnwnnwn','Q':'nnnnnnwww','R':'wnnnnnwwn','S':'nnwnnnwwn','T':'nnnnwnwwn',
        'U':'wwnnnnnnw','V':'nwwnnnnnw','W':'wwwnnnnnn','X':'nwnnwnnnw','Y':'wwnnwnnnn','Z':'nwwnwnnnn',
        '-':'nwnnnnwnw','.':'wwnnnnwnn',' ':'nwwnnnwnn','$':'nwnwnwnnn','/':'nwnwnnnwn','+':'nwnnnwnwn',
        '%':'nnnwnwnwn','*':'nwnnwnwnn'
    };

    const EAN_L = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
    const EAN_G = ['0100111','0110011','0011011','0100001','0011101','0111001','0000101','0010001','0001001','0010111'];
    const EAN_R = ['1110010','1100110','1101100','1000010','1011100','1001110','1010000','1000100','1001000','1110100'];
    const EAN13_PARITY = ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'];

    function normalizeFormat(fmt) {
        const f = String(fmt || 'CODE128').toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (f === 'CODE128B' || f === 'C128') return 'CODE128';
        if (f === 'C39') return 'CODE39';
        return ['CODE128', 'CODE39', 'EAN13', 'EAN8', 'UPCA'].includes(f) ? f : 'CODE128';
    }

    function gs1CheckDigit(digits) {
        let sum = 0;
        const len = digits.length;
        for (let i = 0; i < len; i++) {
            const d = parseInt(digits[len - 1 - i], 10);
            sum += (i % 2 === 0) ? (d * 3) : d;
        }
        return (10 - (sum % 10)) % 10;
    }

    function validate(value, format) {
        const fmt = normalizeFormat(format);
        const val = String(value || '').trim();
        if (!val) return { valid: false, normalized: '', error: 'Barcode value cannot be empty.' };

        if (fmt === 'CODE128') {
            if (val.length > 80) return { valid: false, normalized: '', error: 'Code 128 cannot exceed 80 characters.' };
            for (let i = 0; i < val.length; i++) {
                const c = val.charCodeAt(i);
                if (c < 32 || c > 126) return { valid: false, normalized: '', error: 'Code 128 supports printable ASCII only.' };
            }
            return { valid: true, normalized: val, error: null };
        }
        if (fmt === 'CODE39') {
            const upper = val.toUpperCase();
            if (upper.length > 48) return { valid: false, normalized: '', error: 'Code 39 cannot exceed 48 characters.' };
            for (let i = 0; i < upper.length; i++) {
                const ch = upper[i];
                if (ch === '*' || !CODE39_MAP[ch]) {
                    return { valid: false, normalized: '', error: `Code 39 cannot encode "${ch}".` };
                }
            }
            return { valid: true, normalized: upper, error: null };
        }
        if (fmt === 'EAN13') {
            if (!/^\d{12,13}$/.test(val)) return { valid: false, normalized: '', error: 'EAN-13 requires 12 or 13 digits only.' };
            const base = val.slice(0, 12);
            const check = gs1CheckDigit(base);
            if (val.length === 13 && parseInt(val[12], 10) !== check) {
                return { valid: false, normalized: '', error: `Invalid EAN-13 check digit (expected ${check}).` };
            }
            return { valid: true, normalized: base + String(check), error: null };
        }
        if (fmt === 'EAN8') {
            if (!/^\d{7,8}$/.test(val)) return { valid: false, normalized: '', error: 'EAN-8 requires 7 or 8 digits only.' };
            const base = val.slice(0, 7);
            const check = gs1CheckDigit(base);
            if (val.length === 8 && parseInt(val[7], 10) !== check) {
                return { valid: false, normalized: '', error: `Invalid EAN-8 check digit (expected ${check}).` };
            }
            return { valid: true, normalized: base + String(check), error: null };
        }
        if (fmt === 'UPCA') {
            if (!/^\d{11,12}$/.test(val)) return { valid: false, normalized: '', error: 'UPC-A requires 11 or 12 digits only.' };
            const base = val.slice(0, 11);
            const check = gs1CheckDigit(base);
            if (val.length === 12 && parseInt(val[11], 10) !== check) {
                return { valid: false, normalized: '', error: `Invalid UPC-A check digit (expected ${check}).` };
            }
            return { valid: true, normalized: base + String(check), error: null };
        }
        return { valid: false, normalized: '', error: 'Unsupported symbology.' };
    }

    function encodeBits(value, format) {
        const chk = validate(value, format);
        if (!chk.valid) return { ok: false, bits: '', normalized: '', error: chk.error };
        const fmt = normalizeFormat(format);
        const val = chk.normalized;

        if (fmt === 'CODE128') {
            const codes = [104];
            let sum = 104;
            for (let i = 0; i < val.length; i++) {
                const c = val.charCodeAt(i) - 32;
                codes.push(c);
                sum += c * (i + 1);
            }
            codes.push(sum % 103);
            codes.push(106);
            return { ok: true, bits: codes.map(c => CODE128_PATTERNS[c]).join(''), normalized: val, error: null };
        }
        if (fmt === 'CODE39') {
            const full = '*' + val + '*';
            let bits = '';
            for (let i = 0; i < full.length; i++) {
                const pat = CODE39_MAP[full[i]];
                for (let j = 0; j < 9; j++) {
                    bits += (j % 2 === 0 ? '1' : '0').repeat(pat[j] === 'w' ? 3 : 1);
                }
                if (i < full.length - 1) bits += '0';
            }
            return { ok: true, bits, normalized: val, error: null };
        }
        if (fmt === 'EAN13') {
            const parity = EAN13_PARITY[parseInt(val[0], 10)];
            let bits = '101';
            for (let i = 1; i <= 6; i++) {
                const d = parseInt(val[i], 10);
                bits += parity[i - 1] === 'G' ? EAN_G[d] : EAN_L[d];
            }
            bits += '01010';
            for (let i = 7; i <= 12; i++) bits += EAN_R[parseInt(val[i], 10)];
            bits += '101';
            return { ok: true, bits, normalized: val, error: null };
        }
        if (fmt === 'EAN8') {
            let bits = '101';
            for (let i = 0; i < 4; i++) bits += EAN_L[parseInt(val[i], 10)];
            bits += '01010';
            for (let i = 4; i < 8; i++) bits += EAN_R[parseInt(val[i], 10)];
            bits += '101';
            return { ok: true, bits, normalized: val, error: null };
        }
        if (fmt === 'UPCA') {
            let bits = '101';
            for (let i = 0; i < 6; i++) bits += EAN_L[parseInt(val[i], 10)];
            bits += '01010';
            for (let i = 6; i < 12; i++) bits += EAN_R[parseInt(val[i], 10)];
            bits += '101';
            return { ok: true, bits, normalized: val, error: null };
        }
        return { ok: false, bits: '', normalized: '', error: 'Unsupported symbology.' };
    }

    function sanitizeColor(c, fallback) {
        const s = String(c || '').trim();
        if (s.toLowerCase() === 'transparent') return 'transparent';
        return /^#[0-9a-fA-F]{3,6}$/.test(s) ? s : fallback;
    }

    function renderSvg(value, format, opts) {
        const enc = encodeBits(value, format);
        if (!enc.ok) {
            const escaped = String(enc.error || 'Invalid barcode').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            return `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:7pt;color:#b91c1c;border:1px dashed #ef4444;padding:1px;text-align:center;line-height:1.1;overflow:hidden;">${escaped}</div>`;
        }
        const bits = enc.bits;
        const quiet = 8;
        const totalModules = bits.length + quiet * 2;
        const barColor = sanitizeColor(opts && opts.barColor, '#000000');
        const bgColor = sanitizeColor(opts && opts.bgColor, 'transparent');
        const barHeight = 100;
        let rects = '';
        let i = 0;
        while (i < bits.length) {
            if (bits[i] === '1') {
                const start = i;
                while (i < bits.length && bits[i] === '1') i++;
                rects += `<rect x="${start + quiet}" y="0" width="${i - start}" height="${barHeight}" fill="${barColor}"/>`;
            } else {
                i++;
            }
        }
        const bgRect = bgColor !== 'transparent'
            ? `<rect x="0" y="0" width="${totalModules}" height="${barHeight}" fill="${bgColor}"/>`
            : '';
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalModules} ${barHeight}" preserveAspectRatio="none" style="width:100%;height:100%;display:block;shape-rendering:crispEdges;">${bgRect}${rects}</svg>`;
    }

    global.MyslipBarcodeEncoder = {
        normalizeFormat,
        validate,
        encodeBits,
        renderSvg
    };
})(typeof window !== 'undefined' ? window : globalThis);
