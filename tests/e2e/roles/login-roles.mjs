#!/usr/bin/env node
/**
 * E2E Fase 0: login formulir nyata untuk tiap akun hasil seeder.
 * - Kredensial diambil dari .env (SEED_DEFAULT_PASSWORD)
 * - TOTP dihitung dari SEED_2FA_SECRET di .env.testing
 * Jalankan: node tests/e2e/roles/login-roles.mjs
 */
import fs from 'node:fs';
import { createHmac } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { generateSync } from 'otplib';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const require = createRequire(import.meta.url);

function loadEnv(file) {
    const full = path.join(root, file);
    if (!fs.existsSync(full)) return {};
    const out = {};
    for (const rawLine of fs.readFileSync(full, 'utf8').split('\n')) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) continue;
        const index = line.indexOf('=');
        if (index === -1) continue;
        const key = line.slice(0, index).trim();
        let value = line.slice(index + 1).trim();
        if (
            (value.startsWith("'") && value.endsWith("'")) ||
            (value.startsWith('"') && value.endsWith('"'))
        ) {
            value = value.slice(1, -1);
        }
        out[key] = value;
    }
    return out;
}

const localEnv = loadEnv('.env');
const testingEnv = loadEnv('.env.testing');
const password = process.env.SEED_DEFAULT_PASSWORD || localEnv.SEED_DEFAULT_PASSWORD;
const secret = process.env.SEED_2FA_SECRET || testingEnv.SEED_2FA_SECRET;
const baseUrl = process.env.E2E_BASE_URL || 'http://127.0.0.1:8123';

if (!password || !secret) {
    console.error('SEED_DEFAULT_PASSWORD (.env) dan SEED_2FA_SECRET (.env.testing) wajib tersedia.');
    process.exit(1);
}

function base32(bytes) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = 0;
    let value = 0;
    let out = '';
    for (const byte of bytes) {
        value = (value << 8) | byte;
        bits += 8;
        while (bits >= 5) {
            out += alphabet[(value >>> (bits - 5)) & 31];
            bits -= 5;
        }
    }
    if (bits > 0) out += alphabet[(value << (5 - bits)) & 31];
    return out;
}

function secretFor(email) {
    const digest = createHmac('sha256', secret).update(email).digest().subarray(0, 20);
    return base32(digest);
}

const ACCOUNTS = [
    ['super.admin@sipk.test', '/super-admin'],
    ['admin.bgtk@sipk.test', '/admin-bgtk'],
    ['pimpinan.kasubbag@sipk.test', '/pimpinan'],
    ['pimpinan.kepalabalai@sipk.test', '/pimpinan'],
    ['plh.pimpinan@sipk.test', '/pimpinan'],
    ['ppk@sipk.test', '/keuangan'],
    ['ppspm@sipk.test', '/keuangan'],
    ['bendahara@sipk.test', '/keuangan'],
    ['staf.keuangan@sipk.test', '/keuangan'],
    ['panitia.pj@sipk.test', '/panitia'],
    ['panitia.ketua@sipk.test', '/panitia'],
    ['panitia.anggota@sipk.test', '/panitia'],
    ['panitia.keuangan@sipk.test', '/panitia'],
    ['panitia.fasilitator@sipk.test', '/panitia'],
    ['fasilitator.1@sipk.test', '/fasilitator/sesi'],
    ['fasilitator.2@sipk.test', '/fasilitator/sesi'],
    ['peserta@sipk.test', '/dashboard'],
    ['peserta.baru@sipk.test', '/dashboard'],
    ['peserta.revisi@sipk.test', '/dashboard'],
    ['peserta.cadangan@sipk.test', '/dashboard'],
    ['peserta.lulus@sipk.test', '/dashboard'],
    ['peserta.undur@sipk.test', '/dashboard'],
];

const { chromium } = require('playwright');
const browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome',
    args: ['--no-sandbox', '--disable-dev-shm-usage'],
});

let failed = 0;

for (const [email, expectedPath] of ACCOUNTS) {
    const context = await browser.newContext({ baseURL: baseUrl, viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(15000);

    try {
        await page.goto('/login', { waitUntil: 'networkidle' });
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(password);
        await Promise.all([
            page.waitForURL('**/two-factor-challenge', { timeout: 15000 }),
            page.locator('form button[type="submit"]').click(),
        ]);

        const code = generateSync({ secret: secretFor(email) });
        const otpInput = page.locator('input[data-slot="input-otp"], input#otp').first();
        await otpInput.click();
        await otpInput.fill(code);

        await Promise.all([
            page.waitForURL((url) => !url.pathname.startsWith('/two-factor-challenge'), { timeout: 15000 }),
            page.locator('form button[type="submit"]').click(),
        ]);

        await page.waitForLoadState('domcontentloaded');
        const pathname = new URL(page.url()).pathname;
        const bodyText = await page.locator('body').innerText();
        const isErrorPage = /Terjadi kesalahan server|Akses ditolak/i.test(bodyText);
        const ok = pathname === expectedPath && !isErrorPage;
        if (!ok) {
            console.log(`FAIL ${email}: mendarat di ${pathname} (error=${isErrorPage}), seharusnya ${expectedPath}`);
            failed++;
        } else {
            console.log(`OK   ${email} -> ${pathname}`);
        }
    } catch (error) {
        console.log(`FAIL ${email}: ${error.message.split('\n')[0]}`);
        failed++;
    } finally {
        await context.close();
    }
}

await browser.close();

if (failed > 0) {
    console.error(`\n${failed} akun gagal login/mendarat di dashboard peran.`);
    process.exit(1);
}

console.log(`\nSemua ${ACCOUNTS.length} akun seeder berhasil login (form + TOTP) dan mendarat di dashboard perannya.`);
