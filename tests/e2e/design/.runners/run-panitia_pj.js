async (page) => {
  const BASE = 'http://localhost:8000';
  const RULES = {"colors":{"primary":{"hex":"#3767ca","rgb":[55,103,202]},"primary-dark":{"hex":"#2f5fc0","rgb":[47,95,192]},"primary-light":{"hex":"#4a7fe3","rgb":[74,127,227]},"chart-active":{"hex":"#5b8def","rgb":[91,141,239]},"chart-inactive":{"hex":"#d6e4fb","rgb":[214,228,251]},"background-start":{"hex":"#eef4ff","rgb":[238,244,255]},"background-end":{"hex":"#dceafb","rgb":[220,234,251]},"bg-base-top":{"hex":"#f2f6ff","rgb":[242,246,255]},"bg-base-mid":{"hex":"#e9f1fc","rgb":[233,241,252]},"bg-base-bottom":{"hex":"#f8f0f3","rgb":[248,240,243]},"bg-blob-blue":{"hex":"rgba(91,141,239,0.22)","rgb":[91,141,239]},"bg-blob-mint":{"hex":"rgba(110,214,200,0.26)","rgb":[110,214,200]},"bg-blob-peach":{"hex":"rgba(255,196,150,0.22)","rgb":[255,196,150]},"bg-blob-rose":{"hex":"rgba(247,170,190,0.22)","rgb":[247,170,190]},"bg-blob-gold":{"hex":"rgba(244,205,110,0.16)","rgb":[244,205,110]},"text":{"hex":"#17233c","rgb":[23,35,60]},"text-secondary":{"hex":"#4a5874","rgb":[74,88,116]},"text-muted":{"hex":"#616d88","rgb":[97,109,136]},"surface":{"hex":"#ffffff","rgb":[255,255,255]},"surface-soft":{"hex":"#f3f6fc","rgb":[243,246,252]},"border":{"hex":"#e3eaf6","rgb":[227,234,246]},"input-border":{"hex":"#dce3f0","rgb":[220,227,240]},"success":{"hex":"#15803d","rgb":[21,128,61]},"warning":{"hex":"#b45309","rgb":[180,83,9]},"danger":{"hex":"#b91c1c","rgb":[185,28,28]},"tag-blue-bg":{"hex":"#e6eefd","rgb":[230,238,253]},"tag-blue-text":{"hex":"#2f5fc0","rgb":[47,95,192]},"tag-teal-bg":{"hex":"#ddf3f1","rgb":[221,243,241]},"tag-teal-text":{"hex":"#0f766e","rgb":[15,118,110]},"tag-amber-bg":{"hex":"#fdf0dc","rgb":[253,240,220]},"tag-amber-text":{"hex":"#9a5b0a","rgb":[154,91,10]},"tag-rose-bg":{"hex":"#fce6ec","rgb":[252,230,236]},"tag-rose-text":{"hex":"#a12a4b","rgb":[161,42,75]},"tag-green-bg":{"hex":"#e1f4e7","rgb":[225,244,231]},"tag-green-text":{"hex":"#13723a","rgb":[19,114,58]},"tag-slate-bg":{"hex":"#edf1f7","rgb":[237,241,247]},"tag-slate-text":{"hex":"#475569","rgb":[71,85,105]},"tag-red-bg":{"hex":"#fde8e8","rgb":[253,232,232]},"tag-red-text":{"hex":"#b91c1c","rgb":[185,28,28]}},"paletteRgb":[[55,103,202],[47,95,192],[74,127,227],[91,141,239],[214,228,251],[238,244,255],[220,234,251],[242,246,255],[233,241,252],[248,240,243],[91,141,239],[110,214,200],[255,196,150],[247,170,190],[244,205,110],[23,35,60],[74,88,116],[97,109,136],[255,255,255],[243,246,252],[227,234,246],[220,227,240],[21,128,61],[180,83,9],[185,28,28],[230,238,253],[47,95,192],[221,243,241],[15,118,110],[253,240,220],[154,91,10],[252,230,236],[161,42,75],[225,244,231],[19,114,58],[237,241,247],[71,85,105],[253,232,232],[185,28,28]],"forbidden":{"newColors":true,"purple":true,"neon":true,"darkThemes":false,"officialLogos":true,"purpleHueMin":250,"purpleHueMax":310},"surfaces":{"panelOpacity":45,"panelFallbackOpacity":75,"panelBlurPx":20,"panelBorderPx":1,"panelBorderOpacity":70,"panelRadiusPx":28,"panelPaddingPx":8,"cardOpacity":100,"cardRadiusPx":20,"cardPaddingPx":20,"innerRadiusPx":16,"overlayOpacity":30,"overlayBlurPx":4,"readableOpacity":100,"cardBlurPx":20,"cardBorderPx":1},"layout":{"minTouchPx":44,"bottomNavMaxItems":5,"topBarHeightPx":56,"railWidthPx":72,"railExpandedWidthPx":232,"railFramePaddingPx":6,"railFrameRadiusPx":32,"railMarginPx":12,"contentGridColumns":12},"components":{"badgeTones":{"Valid":{"tone":"Success","color":"tag-green"},"Lulus":{"tone":"Success","color":"tag-green"},"Cair":{"tone":"Success","color":"tag-green"},"Terhubung":{"tone":"Success","color":"tag-green"},"Menunggu":{"tone":"Warning","color":"tag-amber"},"Perlu Revisi":{"tone":"Warning","color":"tag-amber"},"Diproses":{"tone":"Warning","color":"tag-amber"},"Manual":{"tone":"Warning","color":"tag-amber"},"Ditolak":{"tone":"Danger","color":"tag-red"},"Gagal":{"tone":"Danger","color":"tag-red"},"Dicabut":{"tone":"Danger","color":"tag-red"}},"toneTokens":{"success":"tag-green","warning":"tag-amber","danger":"tag-red","info":"tag-blue","neutral":"tag-slate"},"inputHeightPx":40,"primaryButtonPerScreen":1,"cardTitleWeight":700,"statSizePx":30},"rounded":{"panel":28,"card":20,"inner":16,"input":10,"button":12,"pill":999},"typography":{"fontFamily":"Plus Jakarta Sans","page-title":{"fontSize":"24px","fontWeight":700},"card-title":{"fontSize":"16px","fontWeight":700},"body":{"fontSize":"14px","fontWeight":400},"table-head":{"fontSize":"12px","fontWeight":600},"table-cell":{"fontSize":"13px","fontWeight":500},"tag":{"fontSize":"11px","fontWeight":600},"stat":{"fontSize":"30px","fontWeight":700}},"menuPerRole":{"public":["Beranda","Program","Pengumuman","Cek Sertifikat","Masuk","Daftar"],"peserta":["Beranda","Program","Kegiatan Saya","Sertifikat","Profil"],"panitia":["Beranda","Kegiatan","Peserta","Pembelajaran","Surat"],"fasilitator":["Beranda","Jadwal","Materi","Penilaian","Profil"],"keuangan":["Beranda","Anggaran","Klaim","Nominatif","SPJ"],"pimpinan":["Dashboard","Persetujuan","Tanda Tangan","Sertifikat"],"admin-bgtk":["Beranda","Akun","Kegiatan","Monitoring","Master Data"],"super-admin":["Beranda","Akun Admin","Keamanan","Integrasi","Audit Log"],"internal":["Beranda","Akun","Kegiatan","Monitoring","Master Data"],"participant":["Beranda","Program","Kegiatan Saya","Sertifikat","Profil"]},"prd":{"allEnums":[["super_admin","admin_bgtk","panitia","peserta","fasilitator","ppk","ppspm","bendahara","staf_keuangan","pimpinan","plh_pimpinan"],["asn_pns","asn_pppk","non_asn"],["surat_pemanggilan","surat_tugas","sertifikat","spd","kuitansi","daftar_hadir"],["luring","daring","hybrid"],["draft","pending_approval","open","ongoing","completed","archived"],["pj","ketua","anggota","keuangan"],["draft","submitted","revision","valid","rejected","selected","waitlisted","confirmed","active_participant","withdrawn","replaced","passed","failed"],["pending","valid","revision","rejected"],["qr_dynamic","manual_correction"],["pending","validated","rejected"],["materi","bahan_tayang"],["pretest","posttest","survey"],["multiple_choice","essay","scale"],["pretest","posttest","task","survey","rtl"],["uang_harian","transport","honor_fasilitator","akomodasi"],["asn_gol_1_2","asn_gol_3","asn_gol_4","non_asn_npwp","non_asn_non_npwp"],["pending","valid","revision"],["calculated","verified","ppk_approved","ppspm_tested","paid","returned"],["peserta","fasilitator","panitia"],["pending","paid"],["surat_pemanggilan","surat_tugas","sertifikat","spd","kuitansi","daftar_hadir"],["draft","pending_tte","signed","failed","revoked"],["whatsapp","email"],["queued","sent","failed"]],"enums":{"user_roles":["super_admin","admin_bgtk","panitia","peserta","fasilitator","ppk","ppspm","bendahara","staf_keuangan","pimpinan","plh_pimpinan"],"gtk_profiles":["asn_pns","asn_pppk","non_asn"],"document_templates":["surat_pemanggilan","surat_tugas","sertifikat","spd","kuitansi","daftar_hadir"],"programs":["luring","daring","hybrid"],"program_committees":["pj","ketua","anggota","keuangan"],"registrations":["draft","submitted","revision","valid","rejected","selected","waitlisted","confirmed","active_participant","withdrawn","replaced","passed","failed"],"registration_documents":["pending","valid","revision","rejected"],"attendances":["qr_dynamic","manual_correction"],"learning_materials":["materi","bahan_tayang"],"questions":["pretest","posttest","survey"],"evaluations_and_tasks":["pretest","posttest","task","survey","rtl"],"tariff_rates":["uang_harian","transport","honor_fasilitator","akomodasi"],"tax_rules":["asn_gol_1_2","asn_gol_3","asn_gol_4","non_asn_npwp","non_asn_non_npwp"],"travel_claims":["pending","valid","revision"],"nominative_lists":["calculated","verified","ppk_approved","ppspm_tested","paid","returned"],"nominative_items":["peserta","fasilitator","panitia"],"tte_documents":["surat_pemanggilan","surat_tugas","sertifikat","spd","kuitansi","daftar_hadir"],"notification_logs":["whatsapp","email"]},"statusLabels":{"draft":"draf","submitted":"diajukan","revision":"perlu revisi","valid":"valid","rejected":"ditolak","selected":"calon peserta","waitlisted":"cadangan","confirmed":"konfirmasi hadir","active_participant":"peserta aktif","passed":"lulus","failed":"tidak lulus","withdrawn":"mundur","replaced":"diganti"}}};
  const ROLE = {"key":"panitia_pj","label":"Panitia — PJ","internal":true,"login":true,"email":"panitia.pj@demo.local"};
  const PAGES = ["/panitia","/panitia/kegiatan/1/pendaftar","/panitia/kegiatan/1/pembelajaran","/panitia/kegiatan/1/bank-soal","/panitia/kegiatan/1/tugas","/panitia/kegiatan/1/penilaian","/panitia/kegiatan/1/rekap-nilai","/panitia/assessment/1/preview","/panitia/survei/1/hasil","/kegiatan/1/kelulusan","/kegiatan/3/kelulusan","/kegiatan/1/surat","/tte/antrean","/kegiatan/1/presensi/rekap","/sesi/1/presensi/review","/sesi/1/presensi/rekap","/sesi/1/qr","/kegiatan/1/keuangan","/pendaftaran/1/hasil-kelulusan"];
  const PASS = "password";
  const AXE_PATH = "/home/ali-juelon/Programming/Laravel/sistem-informasi-gtk-bgtk/tests/e2e/design/vendor/axe.min.js";
  const VIEWPORTS = [[360,740],[768,1024],[1280,720],[1440,900]];
  const SKIP_DEEP = [768, 1440];
  const auditPage = function auditPage({ rules, isMobile }) {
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
            primaryButtons.push({ sel: describe(el), text: textOf(el), radius: cs.borderRadius });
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

    return {
        url: location.href,
        title: document.title,
        lang: de.lang,
        viewport: { w: winW, h: window.innerHeight },
        layout: {
            docWidth: de.scrollWidth, clientWidth: de.clientWidth, hScroll,
            overflowEls,
            rail: railRect ? { width: Math.round(railRect.width), right: Math.round(railRect.right), visible: true } : null,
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
};

  const ctx = page.context();
  const events = [];
  const onConsole = (m) => { if (m.type() === 'error' || m.type() === 'warning') events.push({ t: 'console-' + m.type(), v: m.text().slice(0, 200) }); };
  const onPageError = (e) => events.push({ t: 'pageerror', v: String(e).slice(0, 200) });
  const onReqFail = (r) => events.push({ t: 'requestfailed', v: r.url().slice(0, 140) + ' ' + (r.failure()?.errorText || '') });
  const onResp = (r) => { if (r.status() >= 400) events.push({ t: 'http-' + r.status(), v: r.url().replace(BASE, '').slice(0, 140) }); };
  page.on('console', onConsole); page.on('pageerror', onPageError); page.on('requestfailed', onReqFail); page.on('response', onResp);

  const results = { role: ROLE, pages: [], meta: {} };
  let loginInfo = { attempted: false };
  if (ROLE.login) {
    await ctx.clearCookies();
    try {
      await page.setViewportSize({ width: 1280, height: 720 });
      await page.goto(BASE + '/login', { waitUntil: 'networkidle', timeout: 20000 });
      await page.waitForTimeout(900);
      await page.fill('#email', ROLE.email);
      await page.fill('#password', PASS);
      await Promise.all([
        page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 }).catch(() => {}),
        page.evaluate(() => { const f = document.querySelector('#email')?.closest('form'); if (f) f.requestSubmit(); }),
      ]);
      await page.waitForLoadState('networkidle').catch(() => {});
      loginInfo = { attempted: true, ok: !page.url().includes('/login') && !page.url().includes('two-factor-challenge'), url: page.url().replace(BASE, ''), challenge: page.url().includes('two-factor-challenge') };
    } catch (e) {
      loginInfo = { attempted: true, ok: false, error: String(e).slice(0, 200) };
    }
  }
  if (!ROLE.login) { await ctx.clearCookies(); }
  results.meta.login = loginInfo;

  const slugify = (u) => u === '/' ? 'home' : u.replace(/^\//, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/-+$/g, '').slice(0, 80);
  const compact = (raw, deep) => {
    if (!deep) {
      return {
        url: raw.url, title: raw.title, lang: raw.lang, vw: raw.viewport,
        l: {
          hScroll: raw.layout.hScroll, docW: raw.layout.docWidth, clientW: raw.layout.clientWidth,
          rail: raw.layout.rail, headerLeft: raw.layout.headerLeft, contentLeft: raw.layout.contentLeft,
          bottomNav: raw.layout.bottomNav, tables: raw.layout.tablesVisible.length, touchCount: raw.layout.touchCount,
          overflow: raw.layout.overflowEls.length,
        },
        s: {
          offPalette: raw.style.offPalette.map((c) => c.hex + 'x' + c.count), purple: raw.style.purple.map((c) => c.hex + 'x' + c.count),
          primaryButtonCount: raw.style.primaryButtonCount,
          cardRadii: [...new Set(raw.style.radii.cards.map((c) => c.radius))],
          contentCardRadii: [...new Set((raw.style.radii.contentCards || []).map((c) => c.radius))],
          inputRadii: [...new Set(raw.style.radii.inputs.map((c) => c.radius))],
          inputHeight: [...new Set(raw.style.radii.inputs.map((c) => c.height))],
          fonts: { ok: raw.style.fonts.jakartaLoaded, families: Object.keys(raw.style.fonts.families).slice(0, 5) },
          glassBad: raw.style.glassSurfaces.filter((g) => !g.hasBlur || !g.semiTransparent || g.opacityOk === false || g.radiusOk === false).length,
          cardBad: (raw.style.cardSurfaces || []).filter((c) => !c.solid || !c.noBlur || !c.radiusOk).length,
          tableLow: raw.style.tableSurface.filter((t) => t.bgAlpha < RULES.surfaces.readableOpacity - 2).map((t) => t.sel).slice(0, 3),
          formLow: raw.style.formSurface.filter((t) => t.bgAlpha < RULES.surfaces.readableOpacity - 2).map((t) => t.sel).slice(0, 3),
        },
        a11y: {
          h1: raw.a11y.h1Count, headingOrderOk: raw.a11y.headingOrderOk, skipLink: raw.a11y.skipLink,
          iconNoLabel: raw.a11y.iconButtonsNoLabel.length, inputsNoLabel: raw.a11y.inputsNoLabel.length,
          imgsNoAlt: raw.a11y.imgsNoAlt.length, broken: raw.a11y.brokenImages.length, emptyBadges: raw.a11y.emptyBadges,
        },
        c: raw.content, contrastCount: raw.contrastIssues.length,
      };
    }
    return {
      ...raw,
      style: {
        ...raw.style,
        offPalette: raw.style.offPalette.slice(0, 15),
        radii: {
          cards: raw.style.radii.cards.slice(0, 10),
          contentCards: (raw.style.radii.contentCards || []).slice(0, 10),
          inputs: raw.style.radii.inputs.filter((i) => i.radius !== RULES.rounded.input + 'px' || i.height !== RULES.components.inputHeightPx).slice(0, 12),
          inputTotal: raw.style.radii.inputs.length,
          primaryButtons: raw.style.radii.primaryButtons.slice(0, 6),
        },
        glassSurfaces: raw.style.glassSurfaces.filter((g) => !g.hasBlur || !g.semiTransparent || g.opacityOk === false || g.radiusOk === false).slice(0, 8),
        glassTotal: raw.style.glassSurfaces.length,
        cardSurfaces: (raw.style.cardSurfaces || []).filter((c) => !c.solid || !c.noBlur || !c.radiusOk).slice(0, 8),
        cardTotal: (raw.style.cardSurfaces || []).length,
        tableSurface: raw.style.tableSurface.filter((t) => t.bgAlpha < RULES.surfaces.readableOpacity - 2).slice(0, 6),
        formSurface: raw.style.formSurface.filter((t) => t.bgAlpha < RULES.surfaces.readableOpacity - 2).slice(0, 6),
        fonts: { ...raw.style.fonts, families: Object.fromEntries(Object.entries(raw.style.fonts.families).slice(0, 8)) },
      },
      layout: {
        ...raw.layout,
        touchTargets: raw.layout.touchTargets.slice(0, 10),
        overflowEls: raw.layout.overflowEls.slice(0, 5),
        clipped: raw.layout.clipped.slice(0, 5),
        cardOverflow: raw.layout.cardOverflow.slice(0, 5),
        tablesVisible: raw.layout.tablesVisible.slice(0, 4),
      },
      a11y: { ...raw.a11y, headings: raw.a11y.headings.slice(0, 12) },
      contrastIssues: raw.contrastIssues.slice(0, 8),
    };
  };

  let shotCount = 0;
  for (const url of PAGES) {
    const slug = slugify(url);
    for (const [w, h] of VIEWPORTS) {
      const deep = !SKIP_DEEP.includes(w);
      const evStart = events.length;
      let status = 0;
      let gotoError = null;
      try {
        await page.setViewportSize({ width: w, height: h });
        const resp = await page.goto(BASE + url, { waitUntil: 'load', timeout: 25000 });
        status = resp ? resp.status() : 0;
        await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
        await page.evaluate(() => document.fonts.ready).catch(() => {});
        await page.waitForTimeout(200);
      } catch (e) {
        gotoError = String(e).slice(0, 200);
      }
      const finalUrl = page.url();
      const shot = 'docs/ui-review/screens/' + ROLE.key + '/' + slug + '-' + w + 'x' + h + '.png';
      try { await page.screenshot({ path: shot, fullPage: true }); shotCount++; } catch (e) {}
      let raw = null;
      try { raw = await page.evaluate(auditPage, { rules: RULES, isMobile: w < 768 }); } catch (e) { raw = { error: String(e).slice(0, 200) }; }
      if (raw && !raw.error) raw = compact(raw, deep);
      let axe = null;
      let dark = null;
      if (w === 1280 && status < 400) {
        try {
          await page.addScriptTag({ path: AXE_PATH });
          const ax = await page.evaluate(async () => {
            const res = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } });
            return {
              violations: res.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 4).map((n) => ({ target: n.target.join(' ').slice(0, 90), summary: (n.failureSummary || '').replace(/\s+/g, ' ').slice(0, 160) })), count: v.nodes.length })),
              incomplete: res.incomplete.filter((v) => v.id === 'color-contrast').map((v) => ({ id: v.id, count: v.nodes.length, sample: v.nodes.slice(0, 3).map((n) => n.target.join(' ').slice(0, 90)) })),
            };
          });
          axe = ax;
        } catch (e) { axe = { error: String(e).slice(0, 160) }; }
        try {
          const snap = () => page.evaluate(() => {
            const card = document.querySelector('.glass-surface');
            const bodyCs = getComputedStyle(document.body);
            return { bodyBg: bodyCs.backgroundColor, bodyImg: bodyCs.backgroundImage, bodyColor: bodyCs.color, cardBg: card ? getComputedStyle(card).backgroundColor : null, headerBg: document.querySelector('header') ? getComputedStyle(document.querySelector('header')).backgroundColor : null };
          });
          const light = await snap();
          await page.emulateMedia({ colorScheme: 'dark' });
          await page.waitForTimeout(120);
          const darkSnap = await snap();
          await page.emulateMedia({ colorScheme: 'light' });
          dark = JSON.stringify(light) === JSON.stringify(darkSnap) ? { identical: true } : { identical: false, light, dark: darkSnap };
        } catch (e) { dark = { error: String(e).slice(0, 120) }; }
      }
      // Rail collapse + focus + dialog + reload (first page, 1280 only)
      const extras = {};
      if (url === PAGES[0] && w === 1280) {
        if (ROLE.internal) {
          try {
            const trigger = page.locator('button[aria-label="Buka atau ciutkan navigasi"]');
            if (await trigger.count()) {
              const before = await page.evaluate(() => Math.round(document.querySelector('.app-rail')?.getBoundingClientRect().width || 0));
              await trigger.first().click();
              await page.waitForTimeout(450);
              const collapsed = await page.evaluate(() => Math.round(document.querySelector('.app-rail')?.getBoundingClientRect().width || 0));
              const wrapCollapsed = await page.evaluate(() => Math.round(document.querySelector('[data-slot="sidebar"]')?.getBoundingClientRect().width || 0));
              await trigger.first().click();
              await page.waitForTimeout(450);
              const reopened = await page.evaluate(() => Math.round(document.querySelector('.app-rail')?.getBoundingClientRect().width || 0));
              extras.rail = { before, collapsed, wrapCollapsed, reopened };
            }
          } catch (e) { extras.railError = String(e).slice(0, 120); }
          // Dialog Bantuan + Esc
          try {
            const help = page.locator('button[aria-label="Bantuan"]');
            if (await help.count()) {
              await help.first().click();
              await page.waitForTimeout(200);
              const open = await page.locator('[role="dialog"]').count();
              const focusedInside = await page.evaluate(() => !!document.activeElement?.closest('[role="dialog"]'));
              await page.keyboard.press('Escape');
              await page.waitForTimeout(200);
              const stillOpen = await page.locator('[role="dialog"]').count();
              extras.dialog = { opened: open > 0, focusedInside, closedByEsc: stillOpen === 0 };
            }
          } catch (e) { extras.dialogError = String(e).slice(0, 120); }
        }
        // Keyboard focus visibility
        try {
          await page.goto(BASE + url, { waitUntil: 'load' });
          await page.waitForLoadState('networkidle', { timeout: 2000 }).catch(() => {});
          const seq = [];
          for (let i = 0; i < 10; i++) {
            await page.keyboard.press('Tab');
            seq.push(await page.evaluate(() => {
              const el = document.activeElement;
              if (!el || el === document.body) return { tag: 'body', visible: false };
              const cs = getComputedStyle(el);
              const visible = (cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth) > 0) || cs.boxShadow !== 'none' || !!el.matches(':focus-visible');
              return { tag: el.tagName.toLowerCase(), text: (el.innerText || el.getAttribute('aria-label') || '').trim().slice(0, 25), visible };
            }));
          }
          extras.focus = { steps: seq.length, invisible: seq.filter((s) => !s.visible).length, firstInvisible: seq.find((s) => !s.visible) || null };
        } catch (e) { extras.focusError = String(e).slice(0, 120); }
        // Reload deep URL
        try {
          await page.reload({ waitUntil: 'load' });
          await page.waitForLoadState('networkidle', { timeout: 2000 }).catch(() => {});
          extras.reload = { url: page.url().replace(BASE, ''), title: await page.title(), ok: page.url().replace(BASE, '').split('?')[0] === url || !page.url().includes('/login') };
        } catch (e) { extras.reloadError = String(e).slice(0, 120); }
      }
      results.pages.push({
        page: url, slug, viewport: w + 'x' + h, status, finalUrl: finalUrl.replace(BASE, ''), gotoError,
        shot, checks: raw, axe, dark, extras: Object.keys(extras).length ? extras : undefined,
        events: events.slice(evStart).slice(0, 12),
      });
    }
  }
  page.off('console', onConsole); page.off('pageerror', onPageError); page.off('requestfailed', onReqFail); page.off('response', onResp);

  // Persist hasil via storageState (chunked cookie, path /__audit sehingga tidak dikirim ke aplikasi)
  const json = JSON.stringify(results);
  const encoded = encodeURIComponent(json);
  const CHUNK = 2500;
  const PARTS = 55;
  const parts = [];
  let idx = 0;
  for (let offset = 0, partNo = 0; offset < encoded.length; offset += CHUNK * PARTS, partNo++) {
    const cookies = [];
    for (let i = 0; i < PARTS && offset + i * CHUNK < encoded.length; i++) {
      cookies.push({ name: 'audit_' + partNo + '_' + i, value: encoded.slice(offset + i * CHUNK, offset + (i + 1) * CHUNK), url: BASE + '/__audit' });
      idx++;
    }
    await ctx.addCookies(cookies);
    const out = '/tmp/opencode/audit-raw/panitia_pj-part' + partNo + '.json';
    await ctx.storageState({ path: out });
    parts.push(out);
    await ctx.clearCookies({ name: /^audit_/ });
  }
  return { role: ROLE.key, pages: PAGES.length, screens: shotCount, login: loginInfo, bytes: encoded.length, parts: parts.length, firstPart: parts[0] };
}