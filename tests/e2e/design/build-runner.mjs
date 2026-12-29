import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { loadRules } from './rules.ts';
import { rolePlans } from './pages.mjs';
import { auditPage } from './page-audit.js';

const dir = dirname(fileURLToPath(import.meta.url));
const root = resolve(dir, '../../..');
const roleKey = process.argv[2];
const outPath = process.argv[3] ?? resolve(dir, '.runners', `run-${roleKey}.js`);
if (!roleKey || !rolePlans[roleKey]) {
    console.error('Peran tidak dikenal:', roleKey);
    process.exit(1);
}
const plan = rolePlans[roleKey];
const rules = await loadRules(root);
const rulesPlain = {
    colors: rules.colors,
    paletteRgb: rules.paletteRgb,
    forbidden: rules.forbidden,
    surfaces: rules.surfaces,
    layout: rules.layout,
    components: rules.components,
    rounded: rules.rounded,
    typography: rules.typography,
    menuPerRole: rules.menuPerRole,
    prd: { allEnums: rules.prd.allEnums, enums: rules.prd.enums, statusLabels: rules.prd.statusLabels },
};
function loadEnvValue(file, key) {
    const full = resolve(root, file);
    if (!existsSync(full)) return '';
    for (const rawLine of readFileSync(full, 'utf8').split('\n')) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) continue;
        const idx = line.indexOf('=');
        if (idx === -1) continue;
        if (line.slice(0, idx).trim() !== key) continue;
        let value = line.slice(idx + 1).trim();
        if ((value.startsWith("'") && value.endsWith("'")) || (value.startsWith('"') && value.endsWith('"'))) value = value.slice(1, -1);
        return value;
    }
    return '';
}
const pass = process.env.SEED_DEFAULT_PASSWORD || loadEnvValue('.env', 'SEED_DEFAULT_PASSWORD');
const baseUrl = process.env.E2E_BASE_URL || 'http://127.0.0.1:8123';
const axePath = resolve(dir, 'vendor/axe.min.js');
const auditSource = auditPage.toString();

const code = `async (page) => {
  const BASE = ${JSON.stringify(baseUrl)};
  const RULES = ${JSON.stringify(rulesPlain)};
  const ROLE = ${JSON.stringify({ key: roleKey, label: plan.label, internal: plan.internal, login: plan.login, email: plan.email ?? null })};
  const PAGES = ${JSON.stringify(plan.pages)};
  const PASS = ${JSON.stringify(pass)};
  const AXE_PATH = ${JSON.stringify(axePath)};
  const VIEWPORTS = [[360,740],[768,1024],[1280,656],[1366,768]];
  const SKIP_DEEP = [768, 1366];
  const auditPage = ${auditSource};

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
      await page.setViewportSize({ width: 1280, height: 656 });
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

  const slugify = (u) => u === '/' ? 'home' : u.replace(/^\\//, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/-+$/g, '').slice(0, 80);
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
              violations: res.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 4).map((n) => ({ target: n.target.join(' ').slice(0, 90), summary: (n.failureSummary || '').replace(/\\s+/g, ' ').slice(0, 160) })), count: v.nodes.length })),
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
    const out = '/tmp/opencode/audit-raw/${roleKey}-part' + partNo + '.json';
    await ctx.storageState({ path: out });
    parts.push(out);
    await ctx.clearCookies({ name: /^audit_/ });
  }
  return { role: ROLE.key, pages: PAGES.length, screens: shotCount, login: loginInfo, bytes: encoded.length, parts: parts.length, firstPart: parts[0] };
}`;

mkdirSync('/tmp/opencode/audit-raw', { recursive: true });
writeFileSync(outPath, code);
console.log('runner written', outPath, code.length);
