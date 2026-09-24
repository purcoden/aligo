/**
 * Test polling status di public/assets/js/payment-page.js.
 *
 * Berbeda dari test JS lain di folder ini (yang menduplikasi logika), file ASLI
 * dimuat ke sandbox `vm` dengan document/fetch/timer palsu, jadi yang diuji
 * adalah kodenya sendiri. Tanpa dependency: `node tests/js/payment-polling.test.js`.
 */
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const source = fs.readFileSync(
  path.join(path.dirname(fileURLToPath(import.meta.url)), '../../public/assets/js/payment-page.js'),
  'utf8'
);

/** Muat halaman dengan jam virtual; kembalikan kendali atas timer, fetch, dan visibilitas. */
function boot({ currentStatus = 'unpaid', responses = [] } = {}) {
  let now = 1_000_000;
  let seq = 0;
  const timers = new Map();
  const listeners = {};
  const fetches = [];
  let reloads = 0;

  const document = {
    hidden: false,
    getElementById: () => ({ textContent: JSON.stringify({ expiresAt: null, statusUrl: '/pembayaran/X/status', currentStatus }) }),
    querySelector: () => null,
    querySelectorAll: () => [],
    addEventListener: (type, fn) => { (listeners[type] ||= []).push(fn); },
  };

  const sandbox = {
    document,
    window: { location: { reload: () => { reloads++; } } },
    navigator: {},
    Date: { now: () => now },
    setTimeout: (fn, ms) => { const id = ++seq; timers.set(id, { fn, at: now + ms }); return id; },
    clearTimeout: (id) => { timers.delete(id); },
    fetch: (url) => {
      fetches.push({ url, at: now });
      const next = responses.shift() ?? { ok: true, body: { data: { payment_status: currentStatus, expired: false } } };
      if (next.reject) return Promise.reject(new Error('network'));
      return Promise.resolve({ ok: next.ok !== false, status: next.status ?? 200, json: () => Promise.resolve(next.body) });
    },
  };
  sandbox.window.document = document;
  vm.runInNewContext(source, sandbox);
  listeners.DOMContentLoaded.forEach((fn) => fn());

  const flush = () => new Promise((resolve) => setImmediate(resolve));

  return {
    fetches,
    get reloads() { return reloads; },
    pending: () => [...timers.values()].map((t) => t.at - now),
    /** Majukan jam ke timer berikutnya, jalankan, lalu biarkan promise fetch selesai. */
    async step() {
      const [id, timer] = [...timers.entries()].sort((a, b) => a[1].at - b[1].at)[0] ?? [];
      if (id === undefined) return false;
      timers.delete(id);
      now = timer.at;
      timer.fn();
      await flush();
      await flush();
      return true;
    },
    setHidden: async (hidden) => {
      document.hidden = hidden;
      (listeners.visibilitychange || []).forEach((fn) => fn());
      await flush();
      await flush();
    },
    advance: (ms) => { now += ms; },
  };
}

const tests = [];
const test = (name, fn) => tests.push([name, fn]);

test('jeda awal 5 detik, 10 detik setelah 2 menit, 15 detik setelah 4 menit', async () => {
  const page = boot();
  const gaps = [];
  let last = page.fetches.length;
  let lastAt = 1_000_000;

  for (let i = 0; i < 40 && (await page.step()); i++) {
    if (page.fetches.length > last) {
      gaps.push(page.fetches[page.fetches.length - 1].at - lastAt);
      lastAt = page.fetches[page.fetches.length - 1].at;
      last = page.fetches.length;
    }
  }

  assert.equal(gaps[0], 5000, 'poll pertama setelah 5 dtk');
  assert.ok(gaps.slice(0, 20).every((g) => g === 5000), 'lima detik selama 2 menit pertama');
  assert.ok(gaps.includes(10000), 'ada tahap 10 detik');
  assert.equal(gaps[gaps.length - 1], 15000, 'akhirnya 15 detik');
  assert.ok(gaps.every((g, i) => i === 0 || g >= gaps[i - 1]), 'jeda tidak pernah memendek');
});

test('tab tersembunyi menghentikan polling dan tidak ada request baru', async () => {
  const page = boot();
  await page.setHidden(true);

  assert.deepEqual(page.pending(), [], 'timer dibatalkan saat tab tersembunyi');
  assert.equal(await page.step(), false);
  assert.equal(page.fetches.length, 0);
});

test('tab terlihat kembali langsung mengecek sekali lalu melanjutkan jadwal', async () => {
  const page = boot();
  await page.setHidden(true);
  await page.setHidden(false);

  assert.equal(page.fetches.length, 1, 'satu cek langsung saat terlihat');
  assert.equal(page.pending().length, 1, 'tepat satu timer berikutnya (tidak ganda)');
});

test('perubahan status memuat ulang halaman dan menghentikan polling', async () => {
  const page = boot({ responses: [{ ok: true, body: { data: { payment_status: 'paid', expired: false } } }] });
  await page.step();

  assert.equal(page.reloads, 1);
  assert.deepEqual(page.pending(), [], 'tidak ada polling lanjutan setelah reload');
});

test('kedaluwarsa juga memicu reload', async () => {
  const page = boot({ responses: [{ ok: true, body: { data: { payment_status: 'unpaid', expired: true } } }] });
  await page.step();

  assert.equal(page.reloads, 1);
});

test('error 429/jaringan tidak mempercepat polling (minimal 10 detik) dan tidak reload', async () => {
  const page = boot({ responses: [{ ok: false, status: 429, body: {} }, { reject: true }] });

  await page.step();
  assert.ok(page.pending()[0] >= 10000, 'setelah 429 jeda minimal 10 dtk');
  await page.step();
  assert.ok(page.pending()[0] >= 10000, 'setelah error jaringan jeda minimal 10 dtk');
  assert.equal(page.reloads, 0);
});

test('tidak pernah ada dua request sekaligus', async () => {
  const page = boot();
  await page.step();
  await page.setHidden(true);
  await page.setHidden(false);
  await page.setHidden(false); // visibilitychange ganda tidak menggandakan cek

  assert.ok(page.pending().length <= 1);
});

test('status yang bukan unpaid/awaiting_verification tidak dipoll', async () => {
  const page = boot({ currentStatus: 'paid' });

  assert.deepEqual(page.pending(), []);
  assert.equal(page.fetches.length, 0);
});

let failed = 0;
for (const [name, fn] of tests) {
  try {
    await fn();
    console.log(`ok   - ${name}`);
  } catch (e) {
    failed++;
    console.error(`FAIL - ${name}\n       ${e.message}`);
  }
}

console.log(`\n${tests.length - failed}/${tests.length} lulus`);
process.exit(failed ? 1 : 0);
