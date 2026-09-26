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
function fakeButton(label, copy) {
  const listeners = {};
  return {
    textContent: label,
    attrs: { 'data-copy': copy },
    getAttribute(name) { return this.attrs[name] ?? null; },
    setAttribute(name, value) { this.attrs[name] = value; },
    addEventListener(type, fn) { (listeners[type] ||= []).push(fn); },
    click() { (listeners.click || []).forEach((fn) => fn()); },
  };
}

function boot({ currentStatus = 'unpaid', responses = [], fulfillmentStatus, pollMaxMinutes, copyButtons = [], secretToggles = [] } = {}) {
  let now = 1_000_000;
  let seq = 0;
  const timers = new Map();
  const listeners = {};
  const fetches = [];
  let reloads = 0;

  const stopNote = { hidden: true };

  const document = {
    hidden: false,
    getElementById: () => ({
      textContent: JSON.stringify({ expiresAt: null, statusUrl: '/pembayaran/X/status', currentStatus, fulfillmentStatus, pollMaxMinutes }),
    }),
    querySelector: (sel) => (sel.includes('fulfillment-poll-stopped') ? stopNote : null),
    querySelectorAll: (sel) => (sel === '[data-copy]' ? copyButtons : sel.includes('secret-toggle') ? secretToggles : []),
    addEventListener: (type, fn) => { (listeners[type] ||= []).push(fn); },
    // Jalur salin cadangan (tanpa Clipboard API).
    createElement: () => ({ style: {}, select() {}, value: '' }),
    body: { appendChild() {}, removeChild() {} },
    execCommand: () => true,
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
    stopNote,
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

// ---- polling fulfillment setelah pembayaran lunas ----------------------------------

const processing = (extra = {}) => ({
  ok: true,
  body: { data: { payment_status: 'paid', expired: false, fulfillment: { status: 'processing', ...extra } } },
});
const finished = (status) => ({
  ok: true,
  body: { data: { payment_status: 'paid', expired: false, fulfillment: { status } } },
});

test('sudah lunas tetapi fulfillment masih processing: tetap dipoll dan tidak reload', async () => {
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'processing', responses: [processing(), processing()] });

  assert.equal(page.pending().length, 1, 'ada jadwal polling walau payment_status = paid');
  await page.step();
  assert.equal(page.fetches.length, 1);
  assert.equal(page.reloads, 0, 'status sama: tidak reload');
  assert.equal(page.pending().length, 1, 'polling berlanjut');
});

test('fulfillment berubah ke success: reload lalu berhenti', async () => {
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'processing', responses: [processing(), finished('success')] });

  await page.step();
  await page.step();

  assert.equal(page.reloads, 1, 'reload agar Blade merender hasil');
  assert.deepEqual(page.pending(), [], 'tidak ada polling setelah final');
});

test('fulfillment gagal juga memuat ulang dan berhenti', async () => {
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'processing', responses: [finished('failed')] });

  await page.step();

  assert.equal(page.reloads, 1);
  assert.deepEqual(page.pending(), []);
});

test('fulfillment yang sudah final saat halaman dimuat tidak dipoll', () => {
  for (const status of ['success', 'failed']) {
    const page = boot({ currentStatus: 'paid', fulfillmentStatus: status });
    assert.deepEqual(page.pending(), [], status);
    assert.equal(page.fetches.length, 0, status);
  }
});

test('pembayaran manual (payment_status = manual) juga dipoll selama fulfillment berjalan', () => {
  const page = boot({ currentStatus: 'manual', fulfillmentStatus: 'processing' });

  assert.equal(page.pending().length, 1);
});

test('backend lama tanpa blok fulfillment tidak memicu reload', async () => {
  const page = boot({
    currentStatus: 'paid',
    fulfillmentStatus: 'processing',
    responses: [{ ok: true, body: { data: { payment_status: 'paid', expired: false } } }],
  });

  await page.step();

  assert.equal(page.reloads, 0);
  assert.equal(page.pending().length, 1);
});

test('perubahan payment_status saat fulfillment dipoll tetap memicu reload', async () => {
  const page = boot({
    currentStatus: 'paid',
    fulfillmentStatus: 'processing',
    responses: [{ ok: true, body: { data: { payment_status: 'refund', expired: false, fulfillment: { status: 'processing' } } } }],
  });

  await page.step();

  assert.equal(page.reloads, 1);
});

test('polling fulfillment berhenti setelah batas waktu dan menampilkan pesan', async () => {
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'processing', pollMaxMinutes: 1 });

  for (let i = 0; i < 40 && page.pending().length; i++) {
    await page.step();
  }

  assert.deepEqual(page.pending(), [], 'berhenti setelah 1 menit');
  assert.equal(page.stopNote.hidden, false, 'pesan "berhenti memeriksa" tampil');
  assert.equal(page.reloads, 0);
  assert.ok(page.fetches.length >= 1 && page.fetches.length <= 15, 'tidak polling tanpa batas');
});

test('backoff dan tab tersembunyi tetap berlaku untuk polling fulfillment', async () => {
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'processing' });

  await page.setHidden(true);
  assert.deepEqual(page.pending(), [], 'tab tersembunyi tidak dipoll');

  await page.setHidden(false);
  assert.equal(page.fetches.length, 1, 'cek langsung saat terlihat lagi');
  assert.equal(page.pending().length, 1, 'tepat satu timer berikutnya');
});

// ---- tombol salin & kata sandi ------------------------------------------------------------

test('tombol salin: berubah "Tersalin!" lalu kembali ke label asli', async () => {
  const btn = fakeButton('Salin Token', '12345678901234567890');
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'success', copyButtons: [btn] });

  btn.click();
  assert.equal(btn.textContent, 'Tersalin!');

  await page.step();
  assert.equal(btn.textContent, 'Salin Token');
});

test('tombol salin: klik ganda cepat TIDAK menjadikan "Tersalin!" label permanen', async () => {
  const btn = fakeButton('Salin Kode', 'ABCD-1234-EFGH');
  const page = boot({ currentStatus: 'paid', fulfillmentStatus: 'success', copyButtons: [btn] });

  btn.click();
  btn.click();
  btn.click();

  assert.equal(btn.textContent, 'Tersalin!');
  while (page.pending().length) await page.step();

  assert.equal(btn.textContent, 'Salin Kode', 'label asli pulih setelah klik ganda');
});

test('tombol tampilkan/sembunyikan kata sandi', () => {
  const mask = { hidden: false };
  const value = { hidden: true };
  const cell = { querySelector: (sel) => (sel.includes('secret-mask') ? mask : sel.includes('secret-value') ? value : null) };
  const toggle = { ...fakeButton('Tampilkan', ''), parentElement: cell };
  toggle.attrs = {};
  boot({ currentStatus: 'paid', fulfillmentStatus: 'success', secretToggles: [toggle] });

  toggle.click();
  assert.equal(value.hidden, false);
  assert.equal(mask.hidden, true);
  assert.equal(toggle.textContent, 'Sembunyikan');

  toggle.click();
  assert.equal(value.hidden, true);
  assert.equal(mask.hidden, false);
  assert.equal(toggle.textContent, 'Tampilkan');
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
