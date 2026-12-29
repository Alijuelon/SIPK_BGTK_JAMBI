#!/usr/bin/env node
/**
 * Bukti desain DESIGN.md (bagian 7): login formulir nyata tiap peran,
 * ukur (a) menu & lonceng, (b) tipografi, (c) jarak, (d) tepi/judul,
 * (e) URL setelah login, (f) warna tombol utama & ketiadaan ungu,
 * pada 4 viewport: 1280x656, 1366x768, 768x1024, 360x740.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

function loadEnv(file) {
    const full = path.join(root, file);
    if (!fs.existsSync(full)) return {};
    const out = {};
    for (const rawLine of fs.readFileSync(full, 'utf8').split('\n')) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) continue;
        const idx = line.indexOf('=');
        if (idx === -1) continue;
        const key = line.slice(0, idx).trim();
        let value = line.slice(idx + 1).trim();
        if ((value.startsWith("'") && value.endsWith("'")) || (value.startsWith('"') && value.endsWith('"'))) value = value.slice(1, -1);
        out[key] = value;
    }
    return out;
}

const env = loadEnv('.env');
const password = process.env.SEED_DEFAULT_PASSWORD || env.SEED_DEFAULT_PASSWORD;
const baseUrl = process.env.E2E_BASE_URL || 'http://127.0.0.1:8123';
if (!password) {
    console.error('SEED_DEFAULT_PASSWORD tidak tersedia');
    process.exit(1);
}

const ACCOUNTS = [
    { role: 'peserta', email: 'peserta@sipk.test', home: '/dashboard' },
    { role: 'panitia_pj', email: 'panitia.pj@sipk.test', home: '/panitia' },
    { role: 'panitia_ketua', email: 'panitia.ketua@sipk.test', home: '/panitia' },
    { role: 'panitia_anggota', email: 'panitia.anggota@sipk.test', home: '/panitia' },
    { role: 'panitia_keuangan', email: 'panitia.keuangan@sipk.test', home: '/panitia' },
    { role: 'fasilitator', email: 'fasilitator.1@sipk.test', home: '/fasilitator/sesi' },
    { role: 'admin_bgtk', email: 'admin.bgtk@sipk.test', home: '/admin-bgtk' },
    { role: 'super_admin', email: 'super.admin@sipk.test', home: '/super-admin' },
    { role: 'keuangan_staf', email: 'staf.keuangan@sipk.test', home: '/keuangan' },
    { role: 'keuangan_ppk', email: 'ppk@sipk.test', home: '/keuangan' },
    { role: 'keuangan_ppspm', email: 'ppspm@sipk.test', home: '/keuangan' },
    { role: 'keuangan_bendahara', email: 'bendahara@sipk.test', home: '/keuangan' },
    { role: 'pimpinan', email: 'pimpinan.kasubbag@sipk.test', home: '/pimpinan' },
    { role: 'plh', email: 'plh.pimpinan@sipk.test', home: '/pimpinan' },
];

const VIEWPORTS = [[1280, 656], [1366, 768], [768, 1024], [360, 740]];
const filter = (process.env.PROOF_ROLES || '').split(',').map((s) => s.trim()).filter(Boolean);
const accounts = filter.length ? ACCOUNTS.filter((a) => filter.includes(a.role)) : ACCOUNTS;
const SCREENSHOT_ROLES = ['peserta', 'admin_bgtk', 'pimpinan'];

const measure = () => {
    const vis = (el) => {
        const r = el.getBoundingClientRect();
        if (r.width < 1 || r.height < 1) return false;
        const cs = getComputedStyle(el);
        return cs.visibility !== 'hidden' && cs.display !== 'none';
    };
    const px = (v) => { const n = parseFloat(v); return Number.isFinite(n) ? Math.round(n * 100) / 100 : null; };
    const main = document.querySelector('#main-content') || document.querySelector('main');
    const topBar = document.querySelector('header.sticky') || document.querySelector('header');
    const pageHeader = main ? main.querySelector('header') : null;
    const rail = document.querySelector('.app-rail');
    const railFrame = document.querySelector('.app-rail-frame');
    const railRect = railFrame && vis(railFrame) ? railFrame.getBoundingClientRect() : (rail && vis(rail) ? rail.getBoundingClientRect() : null);
    const topRect = topBar ? topBar.getBoundingClientRect() : null;
    const phRect = pageHeader ? pageHeader.getBoundingClientRect() : null;
    const mainRect = main ? main.getBoundingClientRect() : null;
    const h1 = main ? main.querySelector('h1') : null;
    const h1Rect = h1 ? h1.getBoundingClientRect() : null;
    const panels = main ? [...main.querySelectorAll('.panel')].filter(vis) : [];
    const cards = main ? [...main.querySelectorAll('.card-surface')].filter(vis) : [];
    const firstPanel = panels[0] || null;
    const firstCard = cards[0] || null;
    const panelRect = firstPanel ? firstPanel.getBoundingClientRect() : null;
    const cardRect = firstCard ? firstCard.getBoundingClientRect() : null;
    const pCs = firstPanel ? getComputedStyle(firstPanel) : null;
    const cCs = firstCard ? getComputedStyle(firstCard) : null;

    const size = (sel) => {
        const el = [...document.querySelectorAll(sel)].find(vis);
        return el ? px(getComputedStyle(el).fontSize) : null;
    };
    const actionEls = pageHeader ? [...pageHeader.querySelectorAll('a[href], button')].filter(vis) : [];
    const lastAction = actionEls.length ? actionEls[actionEls.length - 1] : null;
    const lastActionRect = lastAction ? lastAction.getBoundingClientRect() : null;
    const firstMainButton = [...(main ? main.querySelectorAll('button, a[href]') : [])].find((el) => vis(el) && /rounded-button|bg-primary/.test(el.className || ''));
    const typography = {
        page_title: size('main h1'),
        card_title: size('.text-card-title'),
        body: size('.text-body'),
        small: size('.text-small'),
        stat: size('.text-stat'),
        tag: size('.text-tag'),
        menu: size('.app-rail .rail-item'),
        button: lastAction ? px(getComputedStyle(lastAction).fontSize) : (firstMainButton ? px(getComputedStyle(firstMainButton).fontSize) : size('main .text-button')),
        table_head: size('th'),
        table_cell: size('td'),
        input: size('input:not([type=hidden]), textarea, select'),
        body_base: px(getComputedStyle(document.body).fontSize),
    };

    const grids = main ? [...main.querySelectorAll('.grid')].filter(vis).map((g) => {
        const cs = getComputedStyle(g);
        return { gap: px(cs.gap), rowGap: px(cs.rowGap), columnGap: px(cs.columnGap) };
    }) : [];
    const topLevelGaps = [];
    const pageRoot = pageHeader ? pageHeader.parentElement : (main ? main.firstElementChild : null);
    if (pageRoot) {
        const kids = [...pageRoot.children].filter(vis).map((c) => c.getBoundingClientRect());
        for (let i = 1; i < kids.length; i++) {
            const gap = Math.round((kids[i].top - kids[i - 1].bottom) * 100) / 100;
            if (gap >= 0) topLevelGaps.push(gap);
        }
    }
    const headerToPanel = phRect && panelRect ? Math.round((panelRect.top - phRect.bottom) * 100) / 100 : null;

    const railLabels = [...document.querySelectorAll('.app-rail-frame .rail-item')].filter(vis).map((el) => (el.innerText || '').trim()).filter(Boolean);
    const cardRights = cards.map((c) => c.getBoundingClientRect().right);
    const cardLefts = cards.map((c) => c.getBoundingClientRect().left);
    const cardsRightEdge = cardRights.length ? Math.max(...cardRights) : null;
    const cardsLeftEdge = cardLefts.length ? Math.min(...cardLefts) : null;
    const bottomNav = document.querySelector('nav[aria-label="Navigasi mobile"]');
    const bottomNavItems = bottomNav && vis(bottomNav) ? [...bottomNav.querySelectorAll('a,button')].map((b) => (b.innerText || '').trim()).filter(Boolean) : [];
    const bell = document.querySelector('button[aria-label="Notifikasi"]');

    // Warna tombol utama & pemindaian ungu (computed rgb).
    const parse = (str) => {
        const m = String(str || '').match(/rgba?\(([^)]+)\)/);
        if (!m) return null;
        const p = m[1].split(/[\s,\/]+/).filter(Boolean).map(Number);
        return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1];
    };
    const purple = [];
    const purpleHue = ([r, g, b]) => {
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
    const sat = ([r, g, b]) => { const mx = Math.max(r, g, b), mn = Math.min(r, g, b); return mx === 0 ? 0 : (mx - mn) / mx; };
    const scanColor = (raw) => {
        const c = parse(raw);
        if (!c || c[3] === 0) return;
        const h = purpleHue(c);
        if (h !== null && h >= 250 && h <= 310 && sat(c) > 0.15) purple.push({ color: raw, hue: Math.round(h) });
    };
    for (const el of document.querySelectorAll('body *')) {
        if (!vis(el)) continue;
        const cs = getComputedStyle(el);
        scanColor(cs.color);
        scanColor(cs.backgroundColor);
        if (parseFloat(cs.borderTopWidth) > 0) scanColor(cs.borderTopColor);
        if (parseFloat(cs.borderLeftWidth) > 0) scanColor(cs.borderLeftColor);
        if (cs.backgroundImage && /gradient/i.test(cs.backgroundImage)) {
            for (const m of String(cs.backgroundImage).matchAll(/rgba?\([^)]+\)/g)) scanColor(m[0]);
        }
    }
    const primaryEls = [...document.querySelectorAll('button, a[href], [role="button"]')].filter(vis).map((el) => {
        const bg = getComputedStyle(el).backgroundColor;
        const c = parse(bg);
        return c && c[3] > 0.5 && Math.abs(c[0] - 59) <= 2 && Math.abs(c[1] - 111) <= 2 && Math.abs(c[2] - 212) <= 2 ? bg : null;
    }).filter(Boolean);

    return {
        url: location.pathname,
        typography,
        spacing: {
            panel_padding: pCs ? px(pCs.paddingTop) : null,
            card_padding: cCs ? px(cCs.paddingTop) : null,
            card_inset: panelRect && cardRect ? Math.round((cardRect.left - panelRect.left) * 100) / 100 : null,
            header_to_panel: headerToPanel,
            top_level_gaps: topLevelGaps,
            grids,
            main_top_gap: mainRect && topRect ? Math.round((mainRect.top - topRect.bottom) * 100) / 100 : null,
        },
        edges: {
            rail_right: railRect ? Math.round(railRect.right) : null,
            topbar_left: topRect ? Math.round(topRect.left) : null,
            content_left: mainRect ? Math.round(mainRect.left) : null,
            edge_delta: railRect && topRect ? Math.round((topRect.left - railRect.right) * 100) / 100 : null,
            header_gap: topRect && phRect ? Math.round((phRect.top - topRect.bottom) * 100) / 100 : null,
            h1_left: h1Rect ? Math.round(h1Rect.left * 100) / 100 : null,
            card_left: cardsLeftEdge ? Math.round(cardsLeftEdge * 100) / 100 : null,
            h1_card_delta: h1Rect && cardsLeftEdge ? Math.round((h1Rect.left - cardsLeftEdge) * 100) / 100 : null,
            action_right: lastActionRect ? Math.round(lastActionRect.right * 100) / 100 : null,
            card_right: cardsRightEdge ? Math.round(cardsRightEdge * 100) / 100 : null,
            action_card_delta: lastActionRect && cardsRightEdge ? Math.round((lastActionRect.right - cardsRightEdge) * 100) / 100 : null,
        },
        menu: {
            rail_labels: railLabels,
            rail_has_notifikasi: railLabels.some((l) => /notifikasi/i.test(l)),
            bottom_nav_items: bottomNavItems,
            bottom_nav_has_notifikasi: bottomNavItems.some((l) => /notifikasi/i.test(l)),
            bell_present: !!bell && vis(bell),
        },
        colors: {
            primary_button_bgs: [...new Set(primaryEls)],
            purple_count: purple.length,
            purple_samples: purple.slice(0, 5),
        },
    };
};

const browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome',
    args: ['--no-sandbox', '--disable-dev-shm-usage'],
});

const results = [];
const inputsByViewport = {};
let failed = 0;

for (const account of accounts) {
    const context = await browser.newContext({ baseURL: baseUrl, viewport: { width: 1280, height: 656 } });
    const page = await context.newPage();
    page.setDefaultTimeout(25000);
    const errors = [];
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text().slice(0, 160)); });
    page.on('pageerror', (e) => errors.push('pageerror: ' + String(e).slice(0, 160)));
    page.on('response', (r) => { if (r.status() >= 400) errors.push('http-' + r.status() + ': ' + r.url().replace(baseUrl, '').slice(0, 120)); });

    let login = { ok: false, url: '', expected: account.home };
    try {
        await page.goto('/login', { waitUntil: 'networkidle' });
        await page.waitForSelector('#email', { state: 'visible' });
        await page.waitForTimeout(500);
        await page.fill('#email', account.email);
        await page.fill('#password', password);
        await Promise.all([
            page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 20000 }),
            page.locator('form button[type="submit"]').click(),
        ]);
        await page.waitForLoadState('networkidle').catch(() => {});
        const pathname = new URL(page.url()).pathname;
        login = { ok: pathname === account.home, url: pathname, expected: account.home };
    } catch (e) {
        login = { ok: false, url: new URL(page.url()).pathname, expected: account.home, error: String(e).slice(0, 160) };
    }

    const roleResult = { role: account.role, email: account.email, login, viewports: {} };

    for (const [w, h] of VIEWPORTS) {
        const vp = `${w}x${h}`;
        const entry = { errors: [] };
        try {
            await page.setViewportSize({ width: w, height: h });
            const beforeErrors = errors.length;
            await page.goto(account.home, { waitUntil: 'networkidle' });
            await page.waitForTimeout(250);
            const data = await page.evaluate(measure);
            // Uji juga keadaan rail menciut (desktop/tablet), lalu kembalikan.
            if (w >= 768) {
                const toggle = page.locator('button[aria-label="Buka atau ciutkan navigasi"]').first();
                if (await toggle.count()) {
                    await toggle.click();
                    await page.waitForTimeout(350);
                    entry.collapsed = await page.evaluate(measure);
                    await toggle.click();
                    await page.waitForTimeout(350);
                }
            }
            // Buka drawer mobile untuk memastikan menu lengkap tanpa Notifikasi.
            if (w === 360) {
                const more = page.locator('button[aria-label="Lainnya"]');
                if (await more.count()) {
                    await more.first().click();
                    await page.waitForTimeout(250);
                    const drawerText = await page.locator('[role="dialog"]').first().innerText().catch(() => '');
                    data.menu.drawer_labels = drawerText.split('\n').map((s) => s.trim()).filter(Boolean).slice(0, 40);
                    data.menu.drawer_has_notifikasi = /notifikasi/i.test(drawerText);
                    await page.keyboard.press('Escape').catch(() => {});
                    await page.waitForTimeout(150);
                } else {
                    data.menu.drawer_labels = [];
                    data.menu.drawer_has_notifikasi = false;
                }
            }
            entry.measure = data;
            entry.errors = errors.slice(beforeErrors);
            if (SCREENSHOT_ROLES.includes(account.role)) {
                const dir = path.join(root, 'docs/ui-review/after');
                fs.mkdirSync(dir, { recursive: true });
                await page.screenshot({ path: path.join(dir, `${account.role}-dashboard-${vp}.png`), fullPage: true });
            }
            // Ukur input (halaman profil) & tabel (halaman akun admin) sekali per viewport.
            if (w === 1280 || w === 768) {
                if (!inputsByViewport[vp]) {
                    if (account.role === 'peserta') {
                        await page.goto('/settings/profile', { waitUntil: 'networkidle' });
                        await page.waitForTimeout(200);
                        const inp = await page.evaluate(() => {
                            const el = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio])')].find((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; });
                            return el ? { size: parseFloat(getComputedStyle(el).fontSize), height: Math.round(el.getBoundingClientRect().height) } : null;
                        });
                        inputsByViewport[vp] = { ...(inputsByViewport[vp] || {}), input: inp };
                    }
                    if (account.role === 'admin_bgtk') {
                        await page.goto('/admin-bgtk/accounts', { waitUntil: 'networkidle' });
                        await page.waitForTimeout(200);
                        const tbl = await page.evaluate(() => {
                            const vis = (el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
                            const th = [...document.querySelectorAll('th')].find(vis);
                            const td = [...document.querySelectorAll('td')].find(vis);
                            return { head: th ? parseFloat(getComputedStyle(th).fontSize) : null, cell: td ? parseFloat(getComputedStyle(td).fontSize) : null };
                        });
                        inputsByViewport[vp] = { ...(inputsByViewport[vp] || {}), table: tbl };
                    }
                }
            }
        } catch (e) {
            entry.error = String(e).slice(0, 200);
        }
        roleResult.viewports[vp] = entry;
    }
    results.push(roleResult);
    const okViewports = Object.values(roleResult.viewports).filter((v) => v.measure).length;
    console.log(`${account.role}: login=${login.ok ? 'OK' : 'FAIL'} (${login.url || login.error}) viewports=${okViewports}/${VIEWPORTS.length}`);
    await context.close();
}

await browser.close();

const outPath = path.join(root, 'docs/ui-review/design-proof.json');
fs.writeFileSync(outPath, JSON.stringify({ generatedAt: new Date().toISOString(), baseUrl, viewports: VIEWPORTS, inputsByViewport, results }, null, 2));

// Validasi ringkas terhadap skala DESIGN.md.
const EXPECT = {
    page_title: 20, card_title: 14, body: 13, small: 12, stat: 24, tag: 11, menu: 13, button: 13,
    table_head: 11, table_cell: 12, input: 13, body_base: 13,
};
const failures = [];
for (const r of results) {
    if (!r.login.ok) failures.push(`${r.role}: URL login ${r.login.url} != ${r.login.expected}`);
    for (const [vp, entry] of Object.entries(r.viewports)) {
        if (!entry.measure) { failures.push(`${r.role} ${vp}: tidak terukur ${entry.error || ''}`); continue; }
        const m = entry.measure;
        for (const [key, want] of Object.entries(EXPECT)) {
            const got = m.typography[key];
            if (got !== null && got !== want) failures.push(`${r.role} ${vp}: ${key} ${got} != ${want}`);
            if (got === null && ['page_title', 'card_title', 'body', 'small', 'menu', 'button'].includes(key)) failures.push(`${r.role} ${vp}: ${key} tidak ada`);
        }
        if (m.menu.rail_has_notifikasi) failures.push(`${r.role} ${vp}: Notifikasi ada di sidebar`);
        if (m.menu.bottom_nav_has_notifikasi) failures.push(`${r.role} ${vp}: Notifikasi ada di bottom nav`);
        if (m.menu.drawer_has_notifikasi) failures.push(`${r.role} ${vp}: Notifikasi ada di drawer`);
        if (!m.menu.bell_present) failures.push(`${r.role} ${vp}: lonceng tidak ada`);
        if (m.spacing.panel_padding !== 6) failures.push(`${r.role} ${vp}: padding panel ${m.spacing.panel_padding} != 6`);
        if (m.spacing.card_padding !== 16) failures.push(`${r.role} ${vp}: padding card ${m.spacing.card_padding} != 16`);
        if (m.spacing.card_inset !== 7) failures.push(`${r.role} ${vp}: inset card ${m.spacing.card_inset} != 7`);
        if (m.spacing.header_to_panel !== 12) failures.push(`${r.role} ${vp}: jarak header-panel ${m.spacing.header_to_panel} != 12`);
        for (const g of m.spacing.top_level_gaps) if (Math.abs(g - 12) > 1.01) failures.push(`${r.role} ${vp}: gap vertikal ${g} != 12`);
        for (const g of m.spacing.grids) {
            if (g.rowGap !== 12 || g.columnGap !== 12) failures.push(`${r.role} ${vp}: grid gap ${JSON.stringify(g)} != 12`);
        }
        if (m.spacing.main_top_gap !== 20) failures.push(`${r.role} ${vp}: jarak top bar-main ${m.spacing.main_top_gap} != 20`);
        if (m.edges.header_gap !== 20) failures.push(`${r.role} ${vp}: jarak top bar-header ${m.edges.header_gap} != 20`);
        if (m.edges.h1_card_delta !== 0) failures.push(`${r.role} ${vp}: judul tidak sejajar kartu (${m.edges.h1_card_delta})`);
        if (m.edges.action_card_delta !== null && Math.abs(m.edges.action_card_delta) > 1) failures.push(`${r.role} ${vp}: tombol utama tidak sejajar tepi kanan kartu (${m.edges.action_card_delta})`);
        if (m.edges.rail_right !== null && Math.abs(m.edges.edge_delta - 20) > 1) failures.push(`${r.role} ${vp}: tepi konten ${m.edges.edge_delta} != 20`);
        if (entry.collapsed) {
            const c = entry.collapsed;
            if (Math.abs(c.edges.edge_delta - 20) > 1) failures.push(`${r.role} ${vp} rail menciut: tepi konten ${c.edges.edge_delta} != 20`);
            if (Math.abs(c.edges.h1_card_delta) > 1) failures.push(`${r.role} ${vp} rail menciut: judul tidak sejajar kartu (${c.edges.h1_card_delta})`);
            if (c.edges.action_card_delta !== null && Math.abs(c.edges.action_card_delta) > 1) failures.push(`${r.role} ${vp} rail menciut: tombol tidak sejajar kartu (${c.edges.action_card_delta})`);
            if (c.menu.rail_has_notifikasi) failures.push(`${r.role} ${vp} rail menciut: Notifikasi ada di sidebar`);
        }
        if (m.colors.purple_count > 0) failures.push(`${r.role} ${vp}: warna ungu ${JSON.stringify(m.colors.purple_samples)}`);
        const expectedPrimary = 'rgb(59, 111, 212)';
        if (!m.colors.primary_button_bgs.includes(expectedPrimary)) failures.push(`${r.role} ${vp}: tombol utama bukan ${expectedPrimary} (${JSON.stringify(m.colors.primary_button_bgs)})`);
        if (entry.errors.length) failures.push(`${r.role} ${vp}: error runtime ${JSON.stringify(entry.errors.slice(0, 3))}`);
    }
}

const summary = {
    accounts: results.length,
    viewports: VIEWPORTS.length,
    totalMeasurements: results.length * VIEWPORTS.length,
    failures,
    inputsByViewport,
};
fs.writeFileSync(path.join(root, 'docs/ui-review/design-proof-summary.json'), JSON.stringify(summary, null, 2));
console.log(`\nSelesai: ${results.length} akun × ${VIEWPORTS.length} viewport. Kegagalan: ${failures.length}`);
for (const f of failures.slice(0, 40)) console.log('FAIL', f);
process.exit(failures.length ? 1 : 0);
