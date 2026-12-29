/**
 * Fungsi audit yang dijalankan di dalam halaman (page.evaluate).
 * Menerima { rules, isMobile, viewport } dan mengembalikan pengukuran.
 * Semua nilai acuan berasal dari rules (DESIGN.md/PRD.md).
 */
export function auditPage({ rules, isMobile }) {
    const parseColor = (input) => {
        if (!input) return null;
        const str = String(input).trim().toLowerCase();
        if (!str || str === 'none' || str === 'transparent') return [0, 0, 0, 0];
        if (str === 'white') return [255, 255, 255, 1];
        if (str === 'black') return [0, 0, 0, 1];
        if (str.startsWith('#')) {
            const h = str.slice(1);
            const f = h.length === 3 ? h.split('').map((c) => c + c).join('') : h;
            if (f.length >= 6) {
                return [parseInt(f.slice(0, 2), 16), parseInt(f.slice(2, 4), 16), parseInt(f.slice(4, 6), 16), f.length === 8 ? parseInt(f.slice(6, 8), 16) / 255 : 1];
            }
            return null;
        }
        const num = (v) => {
            const t = String(v).trim();
            if (t.endsWith('%')) return parseFloat(t) / 100;
            return parseFloat(t);
        };
        let m = str.match(/^rgba?\(([^)]+)\)$/);
        if (m) {
            const parts = m[1].split(/[\s,\/]+/).filter(Boolean).map(num);
            const scale = m[1].includes('%') && !m[1].split('/')[0].includes(' ') ? 2.55 : 1;
            let a = parts.length > 3 ? parts[3] : 1;
            if (m[1].split('/')[1]?.includes('%')) a = a;
            return [Math.round(parts[0] * (m[1].trim().split(/\s+/)[0].endsWith('%') ? 2.55 : 1)), Math.round(parts[1] * (m[1].trim().split(/\s+/)[1]?.endsWith('%') ? 2.55 : 1)), Math.round(parts[2] * (m[1].trim().split(/\s+/)[2]?.endsWith('%') ? 2.55 : 1)), a];
        }
        const oklabToSrgb = (L, a, b, alpha) => {
            const l_ = L + 0.3963377774 * a + 0.2158037573 * b;
            const m_ = L - 0.1055613458 * a - 0.0638541728 * b;
            const s_ = L - 0.0894841775 * a - 1.291485548 * b;
            const l = l_ ** 3, mm = m_ ** 3, s = s_ ** 3;
            let r = 4.0767416621 * l - 3.3077115913 * mm + 0.2309699292 * s;
            let g = -1.2684380046 * l + 2.6097574011 * mm - 0.3413193965 * s;
            let bl = -0.0041960863 * l - 0.7034186147 * mm + 1.707614701 * s;
            const gamma = (v) => {
                v = Math.min(1, Math.max(0, v));
                return v <= 0.0031308 ? 12.92 * v : 1.055 * (v ** (1 / 2.4)) - 0.055;
            };
            return [Math.round(gamma(r) * 255), Math.round(gamma(g) * 255), Math.round(gamma(bl) * 255), alpha];
        };
        m = str.match(/^oklab\(([^)]+)\)$/);
        if (m) {
            const [main, alphaPart] = m[1].split('/');
            const [L, a, b] = main.trim().split(/\s+/).map(num);
            return oklabToSrgb(L, a, b, alphaPart ? num(alphaPart) : 1);
        }
        m = str.match(/^oklch\(([^)]+)\)$/);
        if (m) {
            const [main, alphaPart] = m[1].split('/');
            const [L, C, H] = main.trim().split(/\s+/).map(num);
            const rad = (H * Math.PI) / 180;
            return oklabToSrgb(L, C * Math.cos(rad), C * Math.sin(rad), alphaPart ? num(alphaPart) : 1);
        }
        m = str.match(/^color\(srgb\s+([^)]+)\)$/);
        if (m) {
            const [main, alphaPart] = m[1].split('/');
            const [r, g, b] = main.trim().split(/\s+/).map(num);
            return [Math.round(r * 255), Math.round(g * 255), Math.round(b * 255), alphaPart ? num(alphaPart) : 1];
        }
        return null;
    };
    const toHex = ([r, g, b]) => '#' + [r, g, b].map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');
    const palette = rules.paletteRgb.map((c) => c);
    const neutral = [[255, 255, 255], [0, 0, 0]];
    const isPalette = (rgb) => palette.some((p) => Math.abs(p[0] - rgb[0]) <= 2 && Math.abs(p[1] - rgb[1]) <= 2 && Math.abs(p[2] - rgb[2]) <= 2)
        || neutral.some((p) => Math.abs(p[0] - rgb[0]) <= 2 && Math.abs(p[1] - rgb[1]) <= 2 && Math.abs(p[2] - rgb[2]) <= 2);
    const rgbToHue = ([r, g, b]) => {
        r /= 255; g /= 255; b /= 255;
        const mx = Math.max(r, g, b), mn = Math.min(r, g, b);
        if (mx === mn) return null;
        const d = mx - mn;
        let h;
        if (mx === r) h = ((g - b) / d) % 6;
        else if (mx === g) h = (b - r) / d + 2;
        else h = (r - g) / d + 4;
        h *= 60;
        return h < 0 ? h + 360 : h;
    };
    const sat = ([r, g, b]) => {
        const mx = Math.max(r, g, b), mn = Math.min(r, g, b);
        return mx === 0 ? 0 : (mx - mn) / mx;
    };
    const primaryRgb = rules.colors.primary.rgb;
    const isPrimary = (rgb, alpha) => alpha > 0.5 && Math.abs(rgb[0] - primaryRgb[0]) <= 3 && Math.abs(rgb[1] - primaryRgb[1]) <= 3 && Math.abs(rgb[2] - primaryRgb[2]) <= 3;
    const describe = (el) => {
        if (!el) return 'null';
        const cls = typeof el.className === 'string' ? el.className : el.getAttribute('class') || '';
        return (el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (cls ? '.' + cls.trim().split(/\s+/).slice(0, 3).join('.') : '')).slice(0, 90);
    };
    const visible = (el) => {
        const r = el.getBoundingClientRect();
        if (r.width < 1 || r.height < 1) return false;
        const cs = getComputedStyle(el);
        return cs.visibility !== 'hidden' && cs.display !== 'none';
    };
    const textOf = (el) => (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 50);

    const de = document.documentElement;
    const body = document.body;
    const all = [...document.querySelectorAll('body *')];

    // ---------- Layout ----------
    const winW = window.innerWidth;
    const hScroll = de.scrollWidth > de.clientWidth + 1;
    const overflowEls = all.filter(visible).map((el) => ({ el, r: el.getBoundingClientRect() }))
        .filter(({ r }) => r.right > winW + 1 || r.left < -1)
        .slice(0, 6).map(({ el, r }) => ({ sel: describe(el), right: Math.round(r.right), left: Math.round(r.left) }));

    const rail = document.querySelector('.app-rail');
    const railWrap = document.querySelector('.app-rail-frame') || document.querySelector('[data-slot="sidebar"]');
    const railRect = rail && visible(rail) ? rail.getBoundingClientRect() : null;
    const railWrapRect = railWrap ? railWrap.getBoundingClientRect() : null;
    const header = document.querySelector('header');
    const headerRect = header ? header.getBoundingClientRect() : null;
    const main = document.querySelector('#main-content') || document.querySelector('main');
    const content = main;
    const contentRect = content ? content.getBoundingClientRect() : null;
    const bottomNav = document.querySelector('nav[aria-label="Navigasi mobile"]');
    const bottomNavVisible = bottomNav && visible(bottomNav);
    const bottomNavItems = bottomNavVisible ? [...bottomNav.querySelectorAll('a,button')].map((b) => textOf(b)) : [];

    const tablesVisible = [...document.querySelectorAll('table')].filter(visible).map((t) => {
        const r = t.getBoundingClientRect();
        return { rows: t.querySelectorAll('tr').length, w: Math.round(r.width) };
    });

    // Touch targets (mobile)
    const interactiveSel = 'a[href], button, input:not([type=hidden]), select, textarea, [role="button"], summary';
    const touch = isMobile ? [...document.querySelectorAll(interactiveSel)].filter(visible).filter((el) => !el.closest('.sr-only, [aria-hidden="true"]')).map((el) => {
        let r = el.getBoundingClientRect();
        // Input/checkbox di dalam <label> memakai area label sebagai target sentuh efektif.
        const label = (el.tagName === 'INPUT' || el.getAttribute('role') === 'checkbox') ? el.closest('label') : null;
        if (label && visible(label)) {
            const lr = label.getBoundingClientRect();
            if (lr.width > r.width || lr.height > r.height) r = lr;
        }
        return { sel: describe(el), text: textOf(el), w: Math.round(r.width), h: Math.round(r.height) };
    }).filter((x) => x.w < rules.layout.minTouchPx || x.h < rules.layout.minTouchPx) : [];

    // Clipped text & card overflow
    const clipped = [];
    for (const el of all) {
        if (!visible(el) || !el.innerText || el.children.length > 0) continue;
        const cs = getComputedStyle(el);
        if ((cs.overflow === 'hidden' || cs.overflowX === 'hidden' || cs.textOverflow === 'ellipsis' || cs.whiteSpace === 'nowrap') && el.scrollWidth > el.clientWidth + 2 && el.clientWidth > 0) {
            clipped.push({ sel: describe(el), text: textOf(el), scrollW: el.scrollWidth, clientW: el.clientWidth });
            if (clipped.length >= 8) break;
        }
    }
    const cardOverflow = [];
    const cardNodes = document.querySelectorAll('.card-surface, .panel');
    for (const card of cardNodes) {
        if (!visible(card)) continue;
        const cr = card.getBoundingClientRect();
        const bad = [...card.querySelectorAll('*')].filter(visible).find((child) => {
            const r = child.getBoundingClientRect();
            return r.width > 0 && (r.right > cr.right + 3 || r.left < cr.left - 3) && getComputedStyle(child).position !== 'fixed';
        });
        if (bad) {
            const br = bad.getBoundingClientRect();
            cardOverflow.push({ card: describe(card), child: describe(bad), over: Math.round(Math.max(br.right - cr.right, cr.left - br.left)) });
        }
        if (cardOverflow.length >= 6) break;
    }

    // ---------- Styles ----------
    const offPalette = {};
    const purple = {};
    const addColor = (raw, el, bucket) => {
        const c = parseColor(raw);
        if (!c) return;
        const [, , , a] = c;
        if (a === 0) return;
        if (!isPalette(c)) {
            const key = toHex(c);
            if (!bucket[key]) bucket[key] = { count: 0, sample: describe(el) };
            bucket[key].count++;
        }
        if (rules.forbidden.purple) {
            const hue = rgbToHue(c);
            if (hue !== null && hue >= rules.forbidden.purpleHueMin && hue <= rules.forbidden.purpleHueMax && sat(c) > 0.15) {
                const key = toHex(c);
                if (!purple[key]) purple[key] = { count: 0, sample: describe(el), hue: Math.round(hue) };
                purple[key].count++;
            }
        }
    };
    const fontFamilies = {};
    for (const el of all.slice(0, 2500)) {
        if (!visible(el)) continue;
        const cs = getComputedStyle(el);
        addColor(cs.color, el, offPalette);
        addColor(cs.backgroundColor, el, offPalette);
        // Gradient (latar mesh, panel, rail) juga harus memakai warna dari palet dan tanpa ungu.
        if (cs.backgroundImage && /gradient/i.test(cs.backgroundImage)) {
            for (const m of String(cs.backgroundImage).matchAll(/rgba?\([^)]+\)|color\([^)]+\)|oklch\([^)]+\)/gi)) {
                const gc = parseColor(m[0]);
                if (gc && gc[3] > 0) addColor(m[0], el, offPalette);
            }
        }
        if (parseFloat(cs.borderTopWidth) > 0) addColor(cs.borderTopColor, el, offPalette);
        if (parseFloat(cs.borderLeftWidth) > 0) addColor(cs.borderLeftColor, el, offPalette);
        if (cs.fill && cs.fill !== 'none' && el instanceof SVGElement) addColor(cs.fill, el, offPalette);
        if (el.children.length === 0 && (el.textContent || '').trim() && !(el instanceof SVGElement)) {
            const fam = cs.fontFamily.split(',')[0].replace(/["']/g, '').trim();
            fontFamilies[fam] = (fontFamilies[fam] || 0) + 1;
        }
    }

    const radii = { cards: [], contentCards: [], inputs: [], primaryButtons: [] };
    // Panel adalah bingkai kaca (putih 45%, blur 20px, radius 28px, halo).
    for (const el of document.querySelectorAll('.panel, .app-rail-frame')) {
        if (!visible(el)) continue;
        const cs = getComputedStyle(el);
        radii.cards.push({
            sel: describe(el),
            kind: el.classList.contains('app-rail-frame') ? 'rail-frame' : 'panel',
            radius: cs.borderRadius,
            bf: cs.backdropFilter || cs.webkitBackdropFilter,
            bg: cs.backgroundColor,
            bgAlpha: (parseColor(cs.backgroundColor) || [0, 0, 0, 0])[3],
            expectedRadius: el.classList.contains('app-rail-frame') ? (rules.layout.railFrameRadiusPx ?? rules.rounded['rail-frame'] ?? rules.surfaces.panelRadiusPx) : rules.surfaces.panelRadiusPx,
        });
    }
    // Card adalah permukaan putih solid (radius 20px, padding 20px, tanpa blur).
    for (const el of document.querySelectorAll('.card-surface')) {
        if (!visible(el)) continue;
        const cs = getComputedStyle(el);
        radii.contentCards.push({
            sel: describe(el),
            radius: cs.borderRadius,
            bgAlpha: (parseColor(cs.backgroundColor) || [0, 0, 0, 0])[3],
            bf: cs.backdropFilter || 'none',
            expectedRadius: rules.surfaces.cardRadiusPx,
        });
    }
    for (const el of document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=range]):not([type=file]), select, textarea')) {
        if (!visible(el)) continue;
        const cs = getComputedStyle(el);
        const r = el.getBoundingClientRect();
        radii.inputs.push({ sel: describe(el), radius: cs.borderRadius, height: Math.round(r.height), label: el.labels && el.labels.length > 0 ? el.labels[0].innerText.trim().slice(0, 30) : (el.getAttribute('aria-label') || '') });
    }
    let primaryButtonCount = 0;
    const primaryButtons = [];
    for (const el of document.querySelectorAll('button, a[href], [role="button"]')) {
        if (!visible(el)) continue;
        const cs = getComputedStyle(el);
        const c = parseColor(cs.backgroundColor);
        if (c && isPrimary(c, c[3])) {
            primaryButtonCount++;
            primaryButtons.push({ sel: describe(el), text: textOf(el), radius: cs.borderRadius, bg: toHex(parseColor(cs.backgroundColor)) });
        }
    }

    // Permukaan kaca (Panel) & solid (Card).
    const blink = rules.surfaces.panelBlurPx;
    const panelAlphaPct = rules.surfaces.panelOpacity;
    const blurPx = (bf) => {
        const m = String(bf || '').match(/blur\(([\d.]+)px\)/);
        return m ? Number(m[1]) : 0;
    };
    const glassSurfaces = radii.cards.map((c) => ({
        sel: c.sel,
        hasBlur: blurPx(c.bf) >= blink - 0.5,
        semiTransparent: c.bgAlpha > 0 && c.bgAlpha < 0.98,
        bgAlpha: Math.round(c.bgAlpha * 100),
        needBlur: blink,
        opacityOk: Math.abs(c.bgAlpha * 100 - panelAlphaPct) <= 6,
        radiusOk: Math.abs(parseFloat(c.radius) - (c.expectedRadius || rules.surfaces.panelRadiusPx)) <= 1,
        blurPx: blurPx(c.bf),
    }));
    const cardSurfaces = radii.contentCards.map((c) => ({
        sel: c.sel,
        solid: c.bgAlpha >= 0.98,
        bgAlpha: Math.round(c.bgAlpha * 100),
        noBlur: !c.bf || c.bf === 'none' || blurPx(c.bf) === 0,
        radiusOk: Math.abs(parseFloat(c.radius) - (c.expectedRadius || rules.surfaces.cardRadiusPx)) <= 1,
        radius: c.radius,
    }));
    const surfaceReadable = (sel) => [...document.querySelectorAll(sel)].filter(visible).map((el) => {
        let node = el, alpha = 0, depth = 0;
        while (node && depth < 8) {
            const c = parseColor(getComputedStyle(node).backgroundColor);
            if (c && c[3] > 0.01) { alpha = c[3]; break; }
            node = node.parentElement; depth++;
        }
        return { sel: describe(el), bgAlpha: Math.round(alpha * 100) };
    });
    const tableSurface = surfaceReadable('table');
    const formSurface = surfaceReadable('form');

    const fontInfo = {
        jakartaLoaded: document.fonts.check('16px "Plus Jakarta Sans"'),
        fontsStatus: document.fonts.status,
        jakartaFaces: [...document.fonts].filter((f) => f.family.includes('Plus Jakarta Sans')).map((f) => f.status),
        bodyFamily: getComputedStyle(body).fontFamily,
        families: fontFamilies,
    };

    // ---------- Contrast (composite background, tanpa backdrop-filter) ----------
    const lum = ([r, g, b]) => {
        const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
        return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
    };
    const contrast = (fg, bg) => {
        const l1 = lum(fg), l2 = lum(bg);
        return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
    };
    const blend = (fg, bg) => {
        const a = fg[3] ?? 1;
        return [fg[0] * a + bg[0] * (1 - a), fg[1] * a + bg[1] * (1 - a), fg[2] * a + bg[2] * (1 - a)];
    };
    const baseBg = (() => {
        // Latar aplikasi kini mesh gradient (DESIGN.md # Background): pakai token bg-base-mid
        // sebagai perkiraan konservatif untuk teks yang duduk langsung di atas lapisan latar.
        const mid = rules.colors['bg-base-mid'];
        if (mid && mid.rgb) return mid.rgb;
        const s = rules.colors['background-start'].rgb, e = rules.colors['background-end'].rgb;
        return [(s[0] + e[0]) / 2, (s[1] + e[1]) / 2, (s[2] + e[2]) / 2];
    })();
    const gradientColor = (bgImage) => {
        if (!bgImage || !/gradient/i.test(bgImage)) return null;
        const colors = [...String(bgImage).matchAll(/rgba?\([^)]+\)/g)]
            .map((m) => parseColor(m[0]))
            .filter((c) => c && c[3] > 0.5);
        return colors.length ? colors[0] : null;
    };
    const effectiveBg = (el) => {
        const stack = [];
        let node = el;
        while (node && node !== document.documentElement) {
            const cs = getComputedStyle(node);
            const c = parseColor(cs.backgroundColor);
            if (c && c[3] > 0.01) stack.push(c);
            else {
                const g = gradientColor(cs.backgroundImage);
                if (g) stack.push(g);
            }
            node = node.parentElement;
        }
        let out = baseBg;
        for (let i = stack.length - 1; i >= 0; i--) out = blend(stack[i], out);
        return out;
    };
    const contrastIssues = [];
    const checkedText = new Set();
    for (const el of all) {
        if (!visible(el) || el.children.length > 0 || !(el.textContent || '').trim()) continue;
        if (el instanceof SVGElement) continue;
        // Teks yang disembunyikan secara visual (sr-only) tidak wajib memenuhi kontras teks tampak.
        if (el.closest('.sr-only, [aria-hidden="true"], [hidden]')) continue;
        const text = (el.textContent || '').trim();
        if (!text) continue;
        const cs = getComputedStyle(el);
        if (parseFloat(cs.opacity) < 0.5) continue;
        const fg = parseColor(cs.color);
        if (!fg) continue;
        const bg = effectiveBg(el);
        const ratio = contrast(blend(fg, bg), bg);
        const size = parseFloat(cs.fontSize);
        const weight = parseInt(cs.fontWeight, 10) || 400;
        const large = size >= 24 || (size >= 18.66 && weight >= 700);
        const need = large ? 3 : 4.5;
        if (ratio < need && !checkedText.has(text + ratio.toFixed(1))) {
            checkedText.add(text + ratio.toFixed(1));
            contrastIssues.push({ sel: describe(el), text: text.slice(0, 40), ratio: Math.round(ratio * 100) / 100, need, fg: toHex(fg), bg: toHex(bg), size });
            if (contrastIssues.length >= 10) break;
        }
    }

    // ---------- A11y ----------
    const headings = [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].filter(visible).map((h) => ({ tag: h.tagName.toLowerCase(), text: textOf(h) }));
    let headingOrderOk = true;
    let prev = 0;
    for (const h of headings) {
        const level = Number(h.tag.slice(1));
        if (prev === 0 && level !== 1) headingOrderOk = false;
        if (prev > 0 && level > prev + 1) headingOrderOk = false;
        prev = level;
    }
    const iconButtonsNoLabel = [...document.querySelectorAll('button, a[href], [role="button"]')].filter(visible).filter((el) => {
        const txt = (el.innerText || '').trim();
        const hasImgAlt = !!el.querySelector('img[alt]:not([alt=""])');
        const label = el.getAttribute('aria-label') || el.getAttribute('title') || el.getAttribute('aria-labelledby');
        return !txt && !hasImgAlt && !label;
    }).map(describe).slice(0, 6);
    const inputsNoLabel = [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea')].filter(visible).filter((el) => {
        const label = (el.labels && el.labels.length > 0) || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby');
        return !label;
    }).map(describe).slice(0, 6);
    const imgsNoAlt = [...document.querySelectorAll('img')].filter(visible).filter((img) => !img.hasAttribute('alt')).map(describe).slice(0, 5);
    const brokenImages = [...document.querySelectorAll('img')].filter((img) => img.complete && img.naturalWidth === 0 && img.getAttribute('src')).map((img) => img.getAttribute('src')).slice(0, 5);
    const skipLink = !!document.querySelector('a[href="#main-content"], a[href="#content"], a.skip-link');

    // ---------- Content / PRD ----------
    const bodyText = (body.innerText || '');
    const englishList = (rules.englishWords || ['Submit', 'Save', 'Cancel', 'Loading', 'Error', 'Delete', 'Continue', 'Search', 'Login', 'Logout', 'Next', 'Back', 'Welcome']);
    const englishHits = [];
    for (const word of englishList) {
        const re = new RegExp(`\\b${word}\\b`, 'i');
        const m = bodyText.match(re);
        if (m) {
            const idx = bodyText.toLowerCase().indexOf(word.toLowerCase());
            englishHits.push({ word: m[0], sample: bodyText.slice(Math.max(0, idx - 25), idx + 25).replace(/\s+/g, ' ') });
        }
    }
    const rawEnumHits = [];
    for (const group of rules.prd.allEnums || []) {
        for (const code of group) {
            if (!code.includes('_')) continue;
            if (new RegExp(`\\b${code}\\b`).test(bodyText)) rawEnumHits.push(code);
        }
    }
    const nikHits = (bodyText.match(/\b\d{16}\b/g) || []).slice(0, 3);
    const urlSensitive = /(passphrase|password|nik=|npwp=|rekening|account_number|otp|secret)=/i.test(location.href) || /(passphrase|password|nik|npwp|rekening|otp|secret)/i.test(location.search + location.hash);
    const passwordInputs = [...document.querySelectorAll('input[type=password]')].filter(visible).length;

    const statusBadges = [...document.querySelectorAll('span,div')].filter(visible).filter((el) => {
        const cs = getComputedStyle(el);
        return el.children.length === 0 && /1100|700|600/.test(cs.fontWeight) && parseFloat(cs.borderRadius) > 1000 && (el.innerText || '').trim().length === 0;
    }).length;

    // ---------- New DESIGN.md measurements (typography, spacing, edges, menu) ----------
    const pxOf = (v) => { const n = parseFloat(v); return Number.isFinite(n) ? Math.round(n * 100) / 100 : null; };
    const topBarEl = document.querySelector('header.sticky') || document.querySelector('header');
    const topBarRect = topBarEl ? topBarEl.getBoundingClientRect() : null;
    const pageHeaderEl = main ? main.querySelector('header') : null;
    const pageHeaderRect = pageHeaderEl ? pageHeaderEl.getBoundingClientRect() : null;
    const h1El = main ? main.querySelector('h1') : null;
    const h1Rect = h1El ? h1El.getBoundingClientRect() : null;
    const firstPanel = main ? [...main.querySelectorAll('.panel')].find(visible) : [...document.querySelectorAll('.panel')].find(visible);
    const firstPanelRect = firstPanel ? firstPanel.getBoundingClientRect() : null;
    const firstCard = main ? [...main.querySelectorAll('.card-surface')].find(visible) : [...document.querySelectorAll('.card-surface')].find(visible);
    const firstCardRect = firstCard ? firstCard.getBoundingClientRect() : null;
    const firstCardCs = firstCard ? getComputedStyle(firstCard) : null;
    const firstPanelCs = firstPanel ? getComputedStyle(firstPanel) : null;

    const headerActionEls = pageHeaderEl ? [...pageHeaderEl.querySelectorAll('a[href], button')].filter(visible) : [];
    const lastHeaderAction = headerActionEls.length ? headerActionEls[headerActionEls.length - 1] : null;
    const lastHeaderActionRect = lastHeaderAction ? lastHeaderAction.getBoundingClientRect() : null;

    const firstVisible = (sel) => [...document.querySelectorAll(sel)].find(visible) || null;
    const sizeOf = (el) => (el ? pxOf(getComputedStyle(el).fontSize) : null);
    const typographyMeasured = {
        pageTitle: sizeOf(h1El || firstVisible('.text-page-title')),
        cardTitle: sizeOf(firstVisible('.text-card-title')),
        body: sizeOf(firstVisible('.text-body')),
        bodyParagraph: sizeOf(firstVisible('p.text-body')),
        small: sizeOf(firstVisible('.text-small')),
        input: sizeOf(firstVisible('input:not([type=hidden]), textarea, select')),
        button: sizeOf(firstVisible('.text-button') || firstVisible('main button')),
        menu: sizeOf(firstVisible('.app-rail-frame .rail-item')),
        tableHead: sizeOf(firstVisible('th')),
        tableCell: sizeOf(firstVisible('td')),
        tag: sizeOf(firstVisible('.text-tag')),
        stat: sizeOf(firstVisible('.text-stat')),
        bodyBase: pxOf(getComputedStyle(body).fontSize),
    };

    const fontOffenders = [];
    let minVisibleFont = null;
    for (const el of all) {
        if (!visible(el) || el instanceof SVGElement) continue;
        if (el.closest('.sr-only, [aria-hidden="true"], [hidden]')) continue;
        const ownText = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 0);
        if (!ownText) continue;
        const sz = parseFloat(getComputedStyle(el).fontSize);
        if (!Number.isFinite(sz)) continue;
        if (minVisibleFont === null || sz < minVisibleFont) minVisibleFont = sz;
        if (sz < 11) {
            fontOffenders.push({ sel: describe(el), size: Math.round(sz * 100) / 100, text: textOf(el) });
            if (fontOffenders.length >= 12) break;
        }
    }

    const gridGaps = main ? [...main.querySelectorAll('.grid')].filter(visible).map((g) => {
        const cs = getComputedStyle(g);
        const kids = [...g.children].filter(visible).map((c) => c.getBoundingClientRect());
        let vgapMin = null;
        for (let i = 1; i < kids.length; i++) {
            for (let j = 0; j < i; j++) {
                if (kids[i].top >= kids[j].bottom - 0.5) {
                    const gap = Math.round((kids[i].top - kids[j].bottom) * 100) / 100;
                    if (vgapMin === null || gap < vgapMin) vgapMin = gap;
                }
            }
        }
        return { sel: describe(g), cols: kids.length, rowGap: pxOf(cs.rowGap), columnGap: pxOf(cs.columnGap), gap: pxOf(cs.gap), vgapMin };
    }).slice(0, 8) : [];

    const railLabels = [...document.querySelectorAll('.app-rail .rail-item')].filter(visible).map((el) => textOf(el)).filter(Boolean);
    const bellEl = document.querySelector('button[aria-label="Notifikasi"]');
    const design = {
        typography: typographyMeasured,
        minVisibleFont: minVisibleFont === null ? null : Math.round(minVisibleFont * 100) / 100,
        fontOffenders,
        spacing: {
            panelPadding: firstPanelCs ? pxOf(firstPanelCs.paddingTop) : null,
            cardPadding: firstCardCs ? pxOf(firstCardCs.paddingTop) : null,
            panelCardInset: firstPanelRect && firstCardRect ? Math.round((firstCardRect.left - firstPanelRect.left) * 100) / 100 : null,
            headerToFirstPanel: pageHeaderRect && firstPanelRect ? Math.round((firstPanelRect.top - pageHeaderRect.bottom) * 100) / 100 : null,
            mainTopGap: topBarRect && contentRect ? Math.round((contentRect.top - topBarRect.bottom) * 100) / 100 : null,
            grids: gridGaps,
        },
        edges: {
            railRight: railRect ? Math.round(railRect.right) : null,
            topBarLeft: topBarRect ? Math.round(topBarRect.left) : null,
            contentLeft: contentRect ? Math.round(contentRect.left) : null,
            edgeDelta: railRect && topBarRect ? Math.round((topBarRect.left - railRect.right) * 100) / 100 : null,
            topBarBottom: topBarRect ? Math.round(topBarRect.bottom) : null,
            pageHeaderTop: pageHeaderRect ? Math.round(pageHeaderRect.top) : null,
            headerGap: topBarRect && pageHeaderRect ? Math.round((pageHeaderRect.top - topBarRect.bottom) * 100) / 100 : null,
            firstCardLeft: firstCardRect ? Math.round(firstCardRect.left * 100) / 100 : null,
            h1Left: h1Rect ? Math.round(h1Rect.left * 100) / 100 : null,
            h1CardDelta: h1Rect && firstCardRect ? Math.round((h1Rect.left - firstCardRect.left) * 100) / 100 : null,
            actionRight: lastHeaderActionRect ? Math.round(lastHeaderActionRect.right * 100) / 100 : null,
            cardRight: firstCardRect ? Math.round(firstCardRect.right * 100) / 100 : null,
            actionCardDelta: lastHeaderActionRect && firstCardRect ? Math.round((lastHeaderActionRect.right - firstCardRect.right) * 100) / 100 : null,
        },
        menu: {
            railLabels,
            hasNotifikasiInRail: railLabels.some((label) => /notifikasi/i.test(label)),
            bottomNavItems,
            hasBell: !!bellEl && visible(bellEl),
            bellUnreadBadge: !!bellEl?.querySelector('span'),
        },
        primaryButtonColors: [...new Set(primaryButtons.map((b) => b.bg))],
    };

    return {
        design,
        url: location.href,
        title: document.title,
        lang: de.lang,
        viewport: { w: winW, h: window.innerHeight },
        layout: {
            docWidth: de.scrollWidth, clientWidth: de.clientWidth, hScroll,
            overflowEls,
            rail: railRect ? { width: Math.round(railRect.width), right: Math.round(railRect.right), visible: true } : null,
            railFrameRight: (() => { const f = document.querySelector('.app-rail-frame'); return f && visible(f) ? Math.round(f.getBoundingClientRect().right) : null; })(),
            railWrapWidth: railWrapRect ? Math.round(railWrapRect.width) : null,
            railWrapHeight: railWrapRect ? Math.round(railWrapRect.height) : null,
            headerLeft: headerRect ? Math.round(headerRect.left) : null,
            contentLeft: contentRect ? Math.round(contentRect.left) : null,
            contentSel: describe(content),
            bottomNav: bottomNavVisible ? { items: bottomNavItems, count: bottomNavItems.length } : null,
            tablesVisible,
            touchTargets: touch.slice(0, 20), touchCount: touch.length,
            clipped, cardOverflow,
        },
        style: {
            offPalette: Object.entries(offPalette).map(([hex, v]) => ({ hex, ...v })),
            purple: Object.entries(purple).map(([hex, v]) => ({ hex, ...v })),
            radii,
            primaryButtonCount,
            primaryButtons,
            glassSurfaces,
            cardSurfaces,
            tableSurface,
            formSurface,
            fonts: fontInfo,
        },
        contrastIssues,
        a11y: { headings, headingOrderOk, h1Count: headings.filter((h) => h.tag === 'h1').length, iconButtonsNoLabel, inputsNoLabel, imgsNoAlt, brokenImages, skipLink, emptyBadges: statusBadges },
        content: { englishHits, rawEnumHits: [...new Set(rawEnumHits)].slice(0, 12), nikHits, urlSensitive, passwordInputs },
    };
}
