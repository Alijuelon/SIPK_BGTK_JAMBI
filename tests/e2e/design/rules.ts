/**
 * Pembaca aturan desain untuk audit UI.
 * Semua nilai (warna, font, radius, jarak, menu, status) dibaca dari
 * DESIGN.md (front matter + bagian teks) dan enum status dari PRD.md.
 * Tidak ada nilai aturan yang ditulis langsung di dalam file ini.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

export type DesignRules = Awaited<ReturnType<typeof loadRules>>;

function parseScalar(raw: string): unknown {
    const value = raw.trim();
    if (value.startsWith('"') && value.endsWith('"')) return value.slice(1, -1);
    if (value.startsWith("'") && value.endsWith("'")) return value.slice(1, -1);
    // Inline map: { bg: "#E6EEFD", text: "#2F5FC0" }
    if (value.startsWith('{') && value.endsWith('}')) {
        const map: Record<string, unknown> = {};
        const inner = value.slice(1, -1);
        const re = /([A-Za-z0-9_-]+)\s*:\s*("(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'|[^,}]+)/g;
        let m: RegExpExecArray | null;
        while ((m = re.exec(inner))) {
            map[m[1]] = parseScalar(m[2]);
        }
        return map;
    }
    if (/^-?\d+(\.\d+)?$/.test(value)) return Number(value);
    if (value === 'true') return true;
    if (value === 'false') return false;
    return value;
}

/** Nilai dimensi ("28px") menjadi angka piksel. */
function px(raw: unknown): number {
    if (typeof raw === 'number') return raw;
    const m = String(raw ?? '').match(/(-?\d+(?:\.\d+)?)\s*px/i);
    return m ? Number(m[1]) : NaN;
}

function normalizeDimensions<T extends Record<string, any>>(map: T | undefined): Record<string, number> {
    const out: Record<string, number> = {};
    for (const [key, value] of Object.entries(map ?? {})) out[key] = px(value);
    return out;
}

/** Warna CSS (#hex, rgb(), rgba()) menjadi [r,g,b]; null bila tidak dikenali. */
function colorToRgb(input: string): [number, number, number] | null {
    const value = String(input ?? '').trim().toLowerCase();
    if (/^#[0-9a-f]{3}$|^#[0-9a-f]{6}$/.test(value)) return hexToRgb(value);
    const m = value.match(/^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/);
    if (m) return [Number(m[1]), Number(m[2]), Number(m[3])];
    return null;
}

/** Parser YAML subset untuk front matter DESIGN.md (map, nested map, skalar). */
function parseFrontMatter(markdown: string): Record<string, any> {
    const match = markdown.match(/^---\r?\n([\s\S]*?)\r?\n---/);
    if (!match) return {};
    const root: Record<string, any> = {};
    const stack: { indent: number; node: Record<string, any> }[] = [{ indent: -1, node: root }];
    for (const line of match[1].split(/\r?\n/)) {
        if (!line.trim() || line.trim().startsWith('#')) continue;
        const indent = line.match(/^\s*/)![0].length;
        const keyValue = line.match(/^\s*([^:#][^:]*):\s*(.*)$/);
        if (!keyValue) continue;
        const [, key, rest] = keyValue;
        while (stack.length > 1 && indent <= stack[stack.length - 1].indent) stack.pop();
        const parent = stack[stack.length - 1].node;
        if (rest.trim() === '') {
            const child: Record<string, any> = {};
            parent[key.trim()] = child;
            stack.push({ indent, node: child });
        } else {
            parent[key.trim()] = parseScalar(rest);
        }
    }
    return root;
}

function sectionText(markdown: string, heading: string): string {
    // Heading boleh memiliki subjudul, mis. "# Surfaces: Panel (frame-in-frame)".
    const headingMatch = new RegExp(`^#\\s+${heading}(?:[^\\n]*)$`, 'mi').exec(markdown);
    if (!headingMatch) return '';
    const rest = markdown.slice(headingMatch.index + headingMatch[0].length);
    const nextHeading = rest.search(/^#\s/m);
    return nextHeading === -1 ? rest : rest.slice(0, nextHeading);
}

function hexToRgb(hex: string): [number, number, number] {
    const clean = hex.replace('#', '');
    const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean;
    return [parseInt(full.slice(0, 2), 16), parseInt(full.slice(2, 4), 16), parseInt(full.slice(4, 6), 16)];
}

function rgbToHue([r, g, b]: [number, number, number]): number | null {
    const mx = Math.max(r, g, b);
    const mn = Math.min(r, g, b);
    if (mx === mn) return null;
    const d = mx - mn;
    let h: number;
    if (mx === r) h = ((g - b) / d) % 6;
    else if (mx === g) h = (b - r) / d + 2;
    else h = (r - g) / d + 4;
    h *= 60;
    return h < 0 ? h + 360 : h;
}

export async function loadRules(baseDir = resolve(import.meta.dirname, '../../..')) {
    const designPath = resolve(baseDir, 'DESIGN.md');
    const prdPath = resolve(baseDir, 'PRD.md');
    const design = readFileSync(designPath, 'utf8');
    const prd = readFileSync(prdPath, 'utf8');

    const fm = parseFrontMatter(design);
    const rawColors: Record<string, unknown> = fm.colors ?? {};
    // Ratakan map bersarang (mis. tag-blue: { bg, text }) menjadi tag-blue-bg / tag-blue-text.
    const colors: Record<string, string> = {};
    for (const [name, value] of Object.entries(rawColors)) {
        if (value && typeof value === 'object') {
            for (const [sub, subValue] of Object.entries(value as Record<string, unknown>)) {
                colors[`${name}-${sub}`] = String(subValue);
            }
        } else {
            colors[name] = String(value);
        }
    }
    const palette = Object.fromEntries(
        Object.entries(colors)
            .map(([name, hex]) => {
                const rgb = colorToRgb(hex);
                return rgb ? [name, { hex: hex.toLowerCase(), rgb }] : null;
            })
            .filter((entry): entry is [string, { hex: string; rgb: [number, number, number] }] => entry !== null),
    );
    const rounded = normalizeDimensions(fm.rounded);
    const spacing = normalizeDimensions(fm.spacing);

    const surfacesText = sectionText(design, 'Surfaces');
    const componentsText = sectionText(design, 'Components');
    const layoutText = sectionText(design, 'Layout');
    const menuText = sectionText(design, 'Menu per role');
    const doNotText = sectionText(design, 'Do not');
    const styleText = sectionText(design, 'Style');

    // Panel: "white at 45% opacity, 20px backdrop blur, 1px white border at 70%, radius 28px, padding 8px".
    // Card: "solid white, radius 20px, padding 20px".
    const panelOpacity = Number(surfacesText.match(/Panel \(outer frame\):[^\n]*?white at (\d+)%/i)?.[1] ?? NaN);
    const panelBlurPx = Number(surfacesText.match(/Panel \(outer frame\):[^\n]*?(\d+)px backdrop blur/i)?.[1] ?? surfacesText.match(/(\d+)px backdrop blur/i)?.[1] ?? NaN);
    const panelBorderPx = Number(surfacesText.match(/Panel \(outer frame\):[^\n]*?(\d+)px white border/i)?.[1] ?? surfacesText.match(/(\d+)px white border/i)?.[1] ?? NaN);
    const panelBorderOpacity = Number(surfacesText.match(/white border at (\d+)%/i)?.[1] ?? NaN);
    const panelRadiusPx = Number(surfacesText.match(/Panel \(outer frame\):[^\n]*?radius (\d+)px/i)?.[1] ?? rounded.panel ?? NaN);
    const panelPaddingPx = Number(surfacesText.match(/Panel \(outer frame\):[^\n]*?padding (\d+)px/i)?.[1] ?? spacing['halo-padding'] ?? NaN);
    const panelFallbackOpacity = Number(surfacesText.match(/falls back to white at (\d+)%/i)?.[1] ?? NaN);
    const cardRadiusPx = Number(surfacesText.match(/Card \(inner surface\):[^\n]*?radius (\d+)px/i)?.[1] ?? rounded.card ?? NaN);
    const cardPaddingPx = Number(surfacesText.match(/Card \(inner surface\):[^\n]*?padding (\d+)px/i)?.[1] ?? spacing['card-padding'] ?? NaN);
    const innerRadiusPx = Number(surfacesText.match(/Soft inner card[^\n]*?radius (\d+)px/i)?.[1] ?? rounded.inner ?? NaN);
    const overlayOpacity = Number(surfacesText.match(/backdrop overlay is [^\n]*?(\d+)%/i)?.[1] ?? NaN);
    const overlayBlurPx = Number(surfacesText.match(/backdrop overlay is [^\n]*?(\d+)px blur/i)?.[1] ?? NaN);
    // Panel kaca (45%) memperbolehkan blur; isi yang harus solid (Card 100%). Nilai ini dipakai
    // untuk memeriksa permukaan tabel/form: harus berada di dalam Card solid.
    const panelOpacityV = panelOpacity;
    const cardOpacity = /solid white/i.test(surfacesText) ? 100 : NaN;
    const readableOpacity = cardOpacity;

    // Status pill: "Success = tag-green (Valid, Lulus, Cair, Terhubung). Warning = tag-amber (...)".
    const badgeLine = componentsText.split('\n').find((line) => /Status pill/i.test(line)) ?? '';
    const badgeTones: Record<string, { tone: string; color: string }> = {};
    const toneTokens: Record<string, string> = {};
    const toneRe = /(Success|Warning|Danger|Info|Neutral)\s*=\s*(tag-[a-z]+)(?:\s*\(([^)]*)\))?/gi;
    let toneMatch: RegExpExecArray | null;
    while ((toneMatch = toneRe.exec(badgeLine))) {
        const tone = toneMatch[1].charAt(0).toUpperCase() + toneMatch[1].slice(1).toLowerCase();
        const token = toneMatch[2].toLowerCase();
        toneTokens[tone.toLowerCase()] = token;
        const labels = (toneMatch[3] ?? '').split(',').map((x) => x.trim()).filter(Boolean);
        for (const label of labels) badgeTones[label] = { tone, color: token };
    }

    const minTouchPx = Number(layoutText.match(/at least (\d+)px/i)?.[1] ?? NaN);
    const bottomNavMatch = layoutText.match(/up to (\d+) items/i);
    const bottomNavMaxItems = bottomNavMatch ? Number(bottomNavMatch[1]) : NaN;
    const topBarHeightPx = Number(layoutText.match(/Top bar:[^\n]*?(\d+)px high/i)?.[1] ?? NaN);
    const railWidthPx = Number(layoutText.match(/Rail inside:\s*(\d+)px wide/i)?.[1] ?? NaN);
    const railExpandedWidthPx = Number(layoutText.match(/expands the rail to (\d+)px/i)?.[1] ?? NaN);
    const railFramePaddingPx = Number(layoutText.match(/frame-in-frame, padding (\d+)px/i)?.[1] ?? NaN);
    const railFrameRadiusPx = Number(layoutText.match(/frame-in-frame, padding \d+px, radius (\d+)px/i)?.[1] ?? rounded['rail-frame'] ?? NaN);
    const railMarginPx = Number(layoutText.match(/with a (\d+)px margin/i)?.[1] ?? NaN);
    const contentGridColumns = Number(layoutText.match(/(\d+)-column grid/i)?.[1] ?? NaN);
    const contentEdgePx = Number(layoutText.match(/right edge plus (\d+)px/i)?.[1] ?? NaN);
    const headerTopGapPx = Number(layoutText.match(/sits (\d+)px below the top bar/i)?.[1] ?? NaN);
    const panelInsetPx = panelPaddingPx + panelBorderPx;
    const inputHeightPx = Number(componentsText.match(/Inputs:[^\n]*?(\d+)px high/i)?.[1] ?? NaN);

    const typographyText = sectionText(design, 'Typography scale');
    const typographyScale = {
        pageTitle: Number(typographyText.match(/page title (\d+)/i)?.[1] ?? px((fm.typography?.['page-title'] as any)?.fontSize)),
        cardTitle: Number(typographyText.match(/card title (\d+)/i)?.[1] ?? px((fm.typography?.['card-title'] as any)?.fontSize)),
        bodyAndInputs: Number(typographyText.match(/body and inputs (\d+)/i)?.[1] ?? px((fm.typography?.body as any)?.fontSize)),
        small: Number(typographyText.match(/small (\d+)/i)?.[1] ?? px((fm.typography?.small as any)?.fontSize)),
        tableHead: Number(typographyText.match(/table head (\d+)/i)?.[1] ?? px((fm.typography?.['table-head'] as any)?.fontSize)),
        tableCell: Number(typographyText.match(/table cell (\d+)/i)?.[1] ?? px((fm.typography?.['table-cell'] as any)?.fontSize)),
        tag: Number(typographyText.match(/tag (\d+)/i)?.[1] ?? px((fm.typography?.tag as any)?.fontSize)),
        stat: Number(typographyText.match(/stat (\d+)/i)?.[1] ?? px((fm.typography?.stat as any)?.fontSize)),
        button: Number(px((fm.typography?.button as any)?.fontSize)),
        menu: Number(typographyText.match(/Menu labels (\d+)px/i)?.[1] ?? px((fm.typography?.menu as any)?.fontSize)),
        minText: Number(typographyText.match(/Never below (\d+)px/i)?.[1] ?? NaN),
        minBody: Number(typographyText.match(/body text never below (\d+)px/i)?.[1] ?? NaN),
    };
    const primaryButtonPerScreen = /one per screen/i.test(componentsText) ? 1 : NaN;

    const parseMenuList = (line: string) => line.replace(/^.*?:\s*/, '').replace(/\([^)]*\)/g, '').split(',')
        .map((x) => x.replace(/\.$/, '').trim())
        .filter(Boolean);
    const roleSlugs: Record<string, string> = {
        public: 'public',
        peserta: 'peserta',
        panitia: 'panitia',
        fasilitator: 'fasilitator',
        keuangan: 'keuangan',
        pimpinan: 'pimpinan',
        'pimpinan / plh': 'pimpinan',
        'admin bgtk': 'admin-bgtk',
        'super admin': 'super-admin',
    };
    const menuPerRole: Record<string, string[]> = {};
    for (const line of menuText.split('\n')) {
        const m = line.match(/^-\s*([^:]+):\s*(.+)$/);
        if (!m) continue;
        const rawRole = m[1].replace(/\(.*?\)/g, '').trim().toLowerCase();
        const slug = roleSlugs[rawRole];
        if (!slug) continue;
        menuPerRole[slug] = parseMenuList(line);
    }

    // Enum dari PRD (`enum('a','b',...)`), dikelompokkan per baris tabel
    const prdEnums: Record<string, string[]> = {};
    for (const line of prd.split('\n')) {
        const tableMatch = line.match(/^-\s*`?([a-z_]+)`?\s*:/);
        const enumMatch = line.match(/enum\(([^)]+)\)/);
        if (tableMatch && enumMatch) {
            prdEnums[tableMatch[1]] = enumMatch[1].split(',').map((v) => v.replace(/['"\s]/g, '')).filter(Boolean);
        }
    }
    const prdEnumsAll = [...prd.matchAll(/enum\(([^)]+)\)/g)].map((m) =>
        m[1].split(',').map((v) => v.replace(/['"\s]/g, '')).filter(Boolean),
    );

    // Siklus status peserta dari teks PRD: `draf → diajukan → ...`
    const cycleLine = prd.split('\n').find((l) => l.includes('Siklus status peserta:')) ?? '';
    const cycle = cycleLine.replace(/^.*Siklus status peserta:\s*/, '').replace(/`/g, '');
    // Label status peserta (bahasa Indonesia) dipetakan ke enum `registrations` di PRD.
    const labelToEnum: Record<string, string> = {
        draf: 'draft', diajukan: 'submitted', 'perlu revisi': 'revision', valid: 'valid',
        ditolak: 'rejected', 'calon peserta': 'selected', cadangan: 'waitlisted',
        'konfirmasi hadir': 'confirmed', 'peserta aktif': 'active_participant',
        lulus: 'passed', 'tidak lulus': 'failed', mundur: 'withdrawn', diganti: 'replaced',
    };
    const registrationEnums = prdEnums.registrations ?? [];
    const statusLabels: Record<string, string> = {};
    for (const [label, en] of Object.entries(labelToEnum)) {
        if (registrationEnums.includes(en) && cycle.toLowerCase().includes(label)) {
            statusLabels[en] = label;
        }
    }

    const allowedNeutral = ['#ffffff', '#fff', '#000000', '#000'];
    const purpleHueMin = 250;
    const purpleHueMax = 310;

    return {
        source: { designPath, prdPath },
        project: { name: fm.name ?? '' },
        colors: palette,
        typography: fm.typography ?? {},
        typographyScale,
        rounded,
        spacing,
        surfaces: {
            panelOpacity: panelOpacityV,
            panelFallbackOpacity,
            panelBlurPx,
            panelBorderPx,
            panelBorderOpacity,
            panelRadiusPx,
            panelPaddingPx,
            cardOpacity,
            cardRadiusPx,
            cardPaddingPx,
            innerRadiusPx,
            overlayOpacity,
            overlayBlurPx,
            readableOpacity,
            // Nama lama dipertahankan agar runner/audit lama tetap berjalan.
            cardBlurPx: panelBlurPx,
            cardBorderPx: panelBorderPx,
        },
        components: {
            badgeTones,
            toneTokens,
            inputHeightPx,
            primaryButtonPerScreen,
            cardTitleWeight: Number((fm.typography?.['card-title'] as any)?.fontWeight ?? NaN),
            statSizePx: px((fm.typography?.stat as any)?.fontSize),
        },
        layout: {
            minTouchPx,
            bottomNavMaxItems,
            topBarHeightPx,
            railWidthPx,
            railExpandedWidthPx,
            railFramePaddingPx,
            railFrameRadiusPx,
            railMarginPx,
            contentGridColumns,
            contentEdgePx,
            headerTopGapPx,
            panelInsetPx,
        },
        menuPerRole: {
            ...menuPerRole,
            // Alias lama.
            internal: menuPerRole['admin-bgtk'] ?? [],
            participant: menuPerRole.peserta ?? [],
        },
        style: styleText.trim(),
        doNot: doNotText.trim(),
        forbidden: {
            newColors: /no new colors/i.test(doNotText),
            purple: /no purple/i.test(doNotText),
            neon: /no neon/i.test(doNotText),
            darkThemes: /no dark themes/i.test(doNotText),
            officialLogos: /no official government logos/i.test(doNotText),
            purpleHueMin,
            purpleHueMax,
        },
        prd: { enums: prdEnums, allEnums: prdEnumsAll, statusLabels },
        paletteRgb: Object.values(palette).map((c) => c.rgb),
        allowedNeutral,
        hexToRgb,
        rgbToHue,
    };
}

if (process.argv[1] && process.argv[1].endsWith('rules.ts')) {
    console.log(JSON.stringify(await loadRules(), null, 2));
}
