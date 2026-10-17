/**
 * Test responsivitas notifikasi "baru order" (public/assets/js/social-proof.js): hanya tampil di mobile (<768px),
 * tersembunyi di desktop, ikut menyesuaikan saat ukuran layar berubah, dan tidak mengulang nama.
 * File ASLI dimuat ke sandbox `vm` dengan DOM/matchMedia/timer palsu. Jalankan: `node tests/js/social-proof.test.js`.
 */
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const source = fs.readFileSync(
  path.join(path.dirname(fileURLToPath(import.meta.url)), '../../public/assets/js/social-proof.js'),
  'utf8'
);

let passed = 0;
async function test(name, fn) { await fn(); passed++; console.log('ok - ' + name); }

function makeEnv({ mobile, entries }) {
  const timers = [];
  const classes = new Set();
  const media = { matches: mobile, listeners: [] };
  const box = {
    hidden: true,
    attrs: { 'data-first-delay': '10', 'data-interval-min': '10', 'data-interval-max': '10', 'data-visible': '5' },
    getAttribute(n) { return this.attrs[n] ?? null; },
    classList: { add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c) },
    addEventListener() {}, removeEventListener() {},
    get offsetWidth() { return 1; },
    querySelector(sel) { return els[sel] || null; },
  };
  const mk = () => ({ _t: '', children: [], set textContent(v) { this._t = v; this.children = []; }, get textContent() { return this._t + this.children.map((c) => c.textContent).join(''); }, appendChild(c) { this.children.push(c); }, addEventListener() {} });
  const els = {
    '[data-role="social-proof-name"]': mk(), '[data-role="social-proof-text"]': mk(),
    '[data-role="social-proof-meta"]': mk(), '[data-role="social-proof-close"]': mk(),
  };
  const dataTag = { textContent: JSON.stringify(entries) };
  const store = {};
  let domReady = null;
  const document = {
    hidden: false,
    addEventListener(t, fn) { if (t === 'DOMContentLoaded') domReady = fn; },
    querySelector(sel) { return sel === '[data-role="social-proof"]' ? box : sel === '[data-role="social-proof-data"]' ? dataTag : null; },
    createElement: () => mk(),
  };
  const window = {
    matchMedia(q) {
      return {
        get matches() { return q.includes('max-width') ? media.matches : false; },
        addEventListener(t, fn) { media.listeners.push(fn); },
      };
    },
    sessionStorage: { getItem: (k) => store[k] ?? null, setItem: (k, v) => { store[k] = v; } },
    setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
    clearTimeout: () => {},
  };
  const ctx = vm.createContext({ window, document, sessionStorage: window.sessionStorage, Date, Math, JSON, parseInt, isNaN, Array, console });
  vm.runInContext(source, ctx);
  domReady();
  return {
    box, els, media, store,
    runTimers() { const due = timers.splice(0); due.forEach((t) => t.fn()); },
    setMobile(v) { media.matches = v; media.listeners.forEach((fn) => fn()); },
    shown: () => classes.has('is-visible'),
  };
}

const recent = (name, mins = 5) => ({ name, product: 'Mobile Legends', item: '86 Diamonds', at: new Date(Date.now() - mins * 60000).toISOString() });

await test('mobile: notifikasi tampil dengan format "baru order <produk>" dan waktu nyata', () => {
  const e = makeEnv({ mobile: true, entries: [recent('Rizky')] });
  e.runTimers();
  assert.equal(e.box.hidden, false);
  assert.ok(e.shown());
  assert.equal(e.els['[data-role="social-proof-text"]'].textContent, 'baru order Mobile Legends');
  assert.equal(e.els['[data-role="social-proof-meta"]'].textContent, '86 Diamonds · 5 menit lalu');
  assert.equal(e.els['[data-role="social-proof-name"]'].textContent.toLowerCase(), 'rizky');
});

await test('desktop: notifikasi tidak pernah ditampilkan dan antrean tidak dihabiskan', () => {
  const e = makeEnv({ mobile: false, entries: [recent('Rizky')] });
  e.runTimers(); e.runTimers();
  assert.equal(e.box.hidden, true);
  assert.ok(!e.shown());
  assert.equal(e.store['ag_social_proof_seen'], undefined);
});

await test('layar diperlebar ke desktop saat tampil: langsung disembunyikan; kembali ke mobile: dilanjutkan', () => {
  const e = makeEnv({ mobile: true, entries: [recent('Rizky'), recent('Dewi')] });
  e.runTimers();
  assert.ok(e.shown());
  e.setMobile(false);
  assert.equal(e.box.hidden, true);
  assert.ok(!e.shown());
  e.runTimers();                       // jadwal berikutnya jatuh saat desktop: tetap tersembunyi
  assert.ok(!e.shown());
  e.setMobile(true);
  e.runTimers();
  assert.ok(e.shown());
});

await test('tanpa transaksi valid (kosong/kedaluwarsa/masa depan): tidak ada notifikasi', () => {
  for (const entries of [[], [recent('Lama', 60 * 24 * 30)], [{ ...recent('Depan'), at: new Date(Date.now() + 3600000).toISOString() }]]) {
    const e = makeEnv({ mobile: true, entries });
    e.runTimers();
    assert.equal(e.box.hidden, true);
  }
});

await test('nama sama tidak ditampilkan dua kali (duplikat dalam data maupun riwayat sesi)', () => {
  const e = makeEnv({ mobile: true, entries: [recent('Rizky'), recent('rizky')] });
  e.runTimers();
  assert.ok(e.shown());
  e.runTimers(); e.runTimers();
  assert.equal(JSON.parse(e.store['ag_social_proof_seen']).length, 1);
});

console.log(passed + ' test lulus');
