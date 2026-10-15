/**
 * Test perilaku chat di public/assets/js/assistant.js: status pesan (Mengirim/Terkirim/Dibaca/Gagal),
 * indikator tiga titik tanpa teks, sukses, error, timeout, dan respons terlambat.
 * File ASLI dimuat ke sandbox `vm` dengan DOM/fetch/timer palsu. Jalankan: `node tests/js/assistant-chat.test.js`.
 */
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const source = fs.readFileSync(
  path.join(path.dirname(fileURLToPath(import.meta.url)), '../../public/assets/js/assistant.js'),
  'utf8'
);

class El {
  constructor(tag) {
    this.tag = tag; this.children = []; this.parentNode = null; this.attrs = {}; this.listeners = {};
    this.className = ''; this._text = ''; this.value = ''; this.style = {}; this.scrollTop = 0; this.scrollHeight = 0;
    const self = this;
    this.classList = {
      toggle(c, on) { const s = new Set(self.className.split(' ').filter(Boolean)); (on ? s.add(c) : s.delete(c)); self.className = [...s].join(' '); },
      add(c) { this.toggle(c, true); }, remove(c) { this.toggle(c, false); },
      contains(c) { return self.className.split(' ').includes(c); },
    };
  }
  get firstChild() { return this.children[0] || null; }
  get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
  set textContent(v) { this._text = String(v); this.children = []; }
  set innerHTML(v) { this.children = []; this._text = ''; }
  appendChild(c) { c.parentNode = this; this.children.push(c); return c; }
  removeChild(c) { this.children = this.children.filter((x) => x !== c); c.parentNode = null; }
  setAttribute(n, v) { this.attrs[n] = String(v); }
  getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; }
  addEventListener(t, fn) { (this.listeners[t] ||= []).push(fn); }
  focus() {}
  find(pred, out = []) { if (pred(this)) out.push(this); this.children.forEach((c) => c.find(pred, out)); return out; }
}

const enc = new TextEncoder();

function boot() {
  const ids = {};
  for (const id of ['ag-as-win', 'ag-as-launcher', 'ag-as-log', 'ag-as-form', 'ag-as-input', 'ag-as-send', 'ag-as-close']) ids[id] = new El('div');
  ids['ag-as-win'].setAttribute('data-endpoint', '/asisten/chat');
  ids['ag-as-win'].setAttribute('data-max', '500');
  ids['ag-as-win'].setAttribute('data-wa', '0851 2360 7821');

  let now = 0, seq = 0;
  const timers = new Map();
  const fetches = [];
  const body = new El('body');
  const document = {
    body,
    getElementById: (id) => ids[id] || null,
    querySelector: () => null,
    createElement: (t) => new El(t),
    addEventListener() {},
  };

  const sandbox = {
    document, console, TextDecoder, AbortController, JSON, Math, Date: { now: () => now },
    setTimeout(fn, ms) { const id = ++seq; timers.set(id, { at: now + ms, fn }); return id; },
    clearTimeout(id) { timers.delete(id); },
    fetch(url, opts) {
      return new Promise((resolve, reject) => {
        const call = { url, opts, resolve, reject };
        opts.signal?.addEventListener?.('abort', () => reject(new Error('aborted')));
        fetches.push(call);
      });
    },
  };
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);

  const flush = () => new Promise((r) => setImmediate(r));
  async function advance(ms) {
    const end = now + ms;
    for (;;) {
      const due = [...timers.entries()].filter(([, t]) => t.at <= end).sort((a, b) => a[1].at - b[1].at)[0];
      if (!due) break;
      timers.delete(due[0]); now = due[1].at; due[1].fn(); await flush();
    }
    now = end; await flush();
  }

  const log = ids['ag-as-log'];
  const rows = () => log.children.filter((c) => c.className.includes('ag-as-msg'));
  const userRows = () => rows().filter((r) => r.className.includes('--user'));
  const dots = () => log.find((e) => e.className === 'ag-as-typing')[0];
  const statusOf = (row) => row._statusEl && row._statusEl.textContent;

  async function type(text) {
    ids['ag-as-input'].value = text;
    ids['ag-as-form'].listeners.submit[0]({ preventDefault() {} });
    await flush();
  }

  /** Respons stream yang event-nya dikirim manual (menguji bahwa status mengikuti event, bukan timer). */
  function streamResponse(index) {
    let push, close;
    const queue = []; let waiting = null; let closed = false; let aborted = false; let rejectWait = null;
    const reader = {
      read() {
        if (aborted) return Promise.reject(new Error('aborted'));
        if (queue.length) return Promise.resolve({ done: false, value: queue.shift() });
        if (closed) return Promise.resolve({ done: true });
        return new Promise((r, rej) => { waiting = r; rejectWait = rej; });
      },
    };
    // Seperti browser: abort pada fetch memutus pembacaan stream yang sedang berjalan.
    queueMicrotask(() => fetches[index]?.opts.signal?.addEventListener('abort', () => { aborted = true; if (rejectWait) rejectWait(new Error('aborted')); }));
    push = (ev) => { const v = enc.encode(JSON.stringify(ev) + '\n'); if (waiting) { const w = waiting; waiting = null; w({ done: false, value: v }); } else queue.push(v); };
    close = () => { closed = true; if (waiting) { const w = waiting; waiting = null; w({ done: true }); } };
    const res = { ok: true, status: 200, headers: { get: () => 'application/x-ndjson; charset=utf-8' }, body: { getReader: () => reader } };
    return { res, push, close };
  }
  const jsonResponse = (status, data) => ({ ok: status < 400, status, headers: { get: () => 'application/json' }, json: () => Promise.resolve(data) });

  return { advance, flush, fetches, rows, userRows, dots, statusOf, type, ids, dotsCount: () => log.find((e) => e.className === 'ag-as-typing').length, streamResponse: () => streamResponse(fetches.length - 1), jsonResponse };
}

let passed = 0;
async function test(name, fn) { await fn(); passed++; console.log('ok -', name); }

await test('status mengikuti event server: Mengirim -> Terkirim -> Dibaca, lalu balasan menggantikan titik', async () => {
  const t = boot();
  await t.type('halo');
  const row = t.userRows()[0];
  assert.equal(t.statusOf(row), 'Mengirim…');
  assert.equal(t.dots(), undefined, 'titik belum tampil sebelum "Dibaca"');

  const s = t.streamResponse();
  t.fetches[0].resolve(s.res); await t.flush();
  await t.advance(5000);                       // waktu berlalu tanpa event: status TIDAK boleh maju sendiri
  assert.equal(t.statusOf(row), 'Mengirim…');

  s.push({ type: 'received' }); await t.flush();
  assert.equal(t.statusOf(row), 'Terkirim');
  s.push({ type: 'started' }); await t.flush();
  assert.equal(t.statusOf(row), 'Terkirim', 'ada jeda singkat sebelum Dibaca');
  assert.equal(t.dots(), undefined);
  await t.advance(700);
  assert.equal(t.statusOf(row), 'Dibaca');
  assert.ok(t.dots(), 'titik tiga muncul setelah Dibaca');

  s.push({ type: 'reply', reply: 'Halo juga', fallback: false }); s.close(); await t.flush();
  await t.advance(1000);
  assert.equal(t.dots(), undefined, 'titik hilang setelah balasan');
  assert.equal(t.rows().at(-1).textContent, 'Halo juga');
  assert.equal(t.statusOf(row), 'Dibaca');
  assert.equal(t.ids['ag-as-send'].disabled, false);
});

await test('indikator hanya tiga titik tanpa teks apa pun', async () => {
  const t = boot();
  await t.type('halo');
  const s = t.streamResponse();
  t.fetches[0].resolve(s.res);
  s.push({ type: 'received' }); s.push({ type: 'started' }); await t.flush();
  await t.advance(700);
  const d = t.dots();
  assert.equal(d.children.length, 3);
  assert.equal(d.textContent, '');
  assert.equal(d.getAttribute('aria-hidden'), 'true');
  assert.equal(t.rows().at(-1).textContent, '', 'baris titik tidak memuat teks (mis. "mengetik")');
});

await test('status tidak pernah mundur dan event ganda tidak menduplikasi', async () => {
  const t = boot();
  await t.type('halo');
  const row = t.userRows()[0];
  const s = t.streamResponse();
  t.fetches[0].resolve(s.res);
  s.push({ type: 'started' }); s.push({ type: 'received' }); s.push({ type: 'received' });
  await t.flush();
  await t.advance(700);
  assert.equal(t.statusOf(row), 'Dibaca');
  assert.equal(t.dotsCount(), 1, 'hanya satu indikator titik');
  assert.equal(row.firstChild.find((e) => e.className === 'ag-as-status').length, 1);
});

await test('pesan ditolak server (429 JSON): Gagal terkirim, tanpa pernah Dibaca, titik hilang', async () => {
  const t = boot();
  await t.type('halo');
  t.fetches[0].resolve(t.jsonResponse(429, {})); await t.flush();
  await t.advance(1000);
  assert.equal(t.statusOf(t.userRows()[0]), 'Gagal terkirim');
  assert.equal(t.dots(), undefined);
  assert.match(t.rows().at(-1).textContent, /Terlalu banyak pesan/);
  assert.equal(t.ids['ag-as-input'].readOnly, false);
});

await test('jaringan putus sebelum dikonfirmasi: Gagal terkirim + pesan koneksi', async () => {
  const t = boot();
  await t.type('halo');
  t.fetches[0].reject(new Error('net')); await t.flush();
  await t.advance(1000);
  assert.equal(t.statusOf(t.userRows()[0]), 'Gagal terkirim');
  assert.match(t.rows().at(-1).textContent, /koneksi ke ALIGO terputus/);
  assert.equal(t.dots(), undefined);
});

await test('timeout 60 dtk setelah Dibaca: status tetap Dibaca, titik hilang, error tampil', async () => {
  const t = boot();
  await t.type('halo');
  const s = t.streamResponse();
  t.fetches[0].resolve(s.res);
  s.push({ type: 'received' }); s.push({ type: 'started' }); await t.flush();
  await t.advance(700);
  assert.equal(t.statusOf(t.userRows()[0]), 'Dibaca');
  assert.ok(t.dots());
  await t.advance(60500);                      // AbortController menembak; fetch ditolak
  s.close();                                    // stream tidak pernah mengirim reply
  await t.advance(1000);
  assert.equal(t.dots(), undefined);
  assert.equal(t.statusOf(t.userRows()[0]), 'Dibaca');
  assert.match(t.rows().at(-1).textContent, /terputus/);
  assert.equal(t.ids['ag-as-send'].disabled, false);
});

await test('respons terlambat dari request lama tidak menduplikasi atau menimpa request berikutnya', async () => {
  const t = boot();
  await t.type('pertama');
  const first = t.streamResponse();
  t.fetches[0].resolve(first.res);
  first.push({ type: 'received' }); first.push({ type: 'started' }); await t.flush();
  await t.advance(60500);                      // timeout request pertama
  first.close(); await t.advance(1000);

  await t.type('kedua');
  const second = t.streamResponse();
  t.fetches[1].resolve(second.res);
  second.push({ type: 'received' }); second.push({ type: 'started' }); await t.flush();
  // balasan terlambat milik request pertama baru datang sekarang: harus diabaikan
  first.push({ type: 'reply', reply: 'JAWABAN LAMA', fallback: false }); await t.flush();
  second.push({ type: 'reply', reply: 'jawaban kedua', fallback: false }); second.close(); await t.flush();
  await t.advance(1000);
  const texts = t.rows().map((r) => r.textContent);
  assert.ok(!texts.includes('JAWABAN LAMA'));
  assert.equal(texts.filter((x) => x === 'jawaban kedua').length, 1);
  assert.equal(t.dots(), undefined);
});

await test('pengiriman saat masih menunggu diabaikan (tidak ada request ganda)', async () => {
  const t = boot();
  await t.type('satu');
  await t.type('dua');
  assert.equal(t.fetches.length, 1);
  assert.equal(t.userRows().length, 1);
});

await test('balasan fallback dari server ditandai error dan tidak masuk riwayat terkirim', async () => {
  const t = boot();
  await t.type('satu');
  const s = t.streamResponse();
  t.fetches[0].resolve(s.res);
  s.push({ type: 'received' }); s.push({ type: 'started' });
  s.push({ type: 'reply', reply: 'Maaf, ALIGO sedang tidak dapat menjawab', fallback: true }); s.close();
  await t.flush(); await t.advance(1000);
  assert.ok(t.rows().at(-1).className.includes('ag-as-msg--error'));
  await t.type('dua');
  const sent = JSON.parse(t.fetches[1].opts.body);
  assert.deepEqual(sent.history, []);
});

await test('tanpa event started dari server, status tidak pernah Dibaca dan titik tidak muncul', async () => {
  const t = boot();
  await t.type('halo');
  const s = t.streamResponse();
  t.fetches[0].resolve(s.res);
  s.push({ type: 'received' }); await t.flush();
  await t.advance(30000);
  assert.equal(t.statusOf(t.userRows()[0]), 'Terkirim');
  assert.equal(t.dots(), undefined);
});

await test('balasan datang sebelum jeda Dibaca selesai: Dibaca tampil dulu, satu balasan, titik hilang', async () => {
  const t = boot();
  await t.type('halo');
  const s = t.streamResponse();
  t.fetches[0].resolve(s.res);
  s.push({ type: 'received' }); s.push({ type: 'started' });
  s.push({ type: 'reply', reply: 'cepat', fallback: false }); s.close();
  await t.flush();
  await t.advance(2000);
  assert.equal(t.statusOf(t.userRows()[0]), 'Dibaca');
  assert.equal(t.rows().filter((r) => r.textContent === 'cepat').length, 1);
  assert.equal(t.dots(), undefined);
  assert.equal(t.fetches.length, 1);
});

await test('gagal sebelum Dibaca: titik tidak pernah muncul', async () => {
  const t = boot();
  await t.type('halo');
  t.fetches[0].reject(new Error('net')); await t.flush();
  assert.equal(t.dots(), undefined);
  await t.advance(2000);
  assert.equal(t.dots(), undefined);
  assert.equal(t.statusOf(t.userRows()[0]), 'Gagal terkirim');
});

console.log(`\n${passed} test lulus`);
