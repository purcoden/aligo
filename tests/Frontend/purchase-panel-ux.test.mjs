import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const PANEL_JS_PATH = path.resolve(process.cwd(), 'public/assets/js/purchase-panel.js');
const PANEL_JS = fs.readFileSync(PANEL_JS_PATH, 'utf8');

/**
 * Lightweight DOM harness untuk mengeksekusi public/assets/js/purchase-panel.js
 * secara nyata di Node tanpa dependency eksternal.
 */
class ClassList {
  constructor(el) {
    this.el = el;
    this.set = new Set();
  }
  syncFromString(str) {
    this.set = new Set(String(str || '').split(/\s+/).filter(Boolean));
  }
  toString() {
    return Array.from(this.set).join(' ');
  }
  add(...names) {
    for (const n of names) if (n) this.set.add(n);
    this.el._className = this.toString();
  }
  remove(...names) {
    for (const n of names) this.set.delete(n);
    this.el._className = this.toString();
  }
  toggle(name, force) {
    if (force === undefined) {
      if (this.set.has(name)) this.set.delete(name);
      else this.set.add(name);
    } else if (force) {
      this.set.add(name);
    } else {
      this.set.delete(name);
    }
    this.el._className = this.toString();
    return this.set.has(name);
  }
  contains(name) {
    return this.set.has(name);
  }
}

class MiniElement {
  constructor(tagName) {
    this.tagName = tagName.toUpperCase();
    this.attrs = new Map();
    this.children = [];
    this.parentNode = null;
    this.listeners = new Map();
    this.style = {};
    this.value = '';
    this.hidden = false;
    this._disabled = false;
    this._textContent = '';
    this._innerHTML = '';
    this._className = '';
    this.classList = new ClassList(this);
    this.offsetHeight = 48;
    this.scrollHeight = 0;
    this.offsetParent = {};
  }

  get id() {
    return this.attrs.get('id') || '';
  }
  set id(v) {
    this.attrs.set('id', String(v));
  }

  get className() {
    return this._className;
  }
  set className(v) {
    this._className = String(v || '');
    this.classList.syncFromString(this._className);
  }

  get disabled() {
    return this._disabled;
  }
  set disabled(v) {
    this._disabled = Boolean(v);
    if (this._disabled) this.attrs.set('disabled', '');
    else this.attrs.delete('disabled');
  }

  get textContent() {
    return this._textContent;
  }
  set textContent(v) {
    this._textContent = String(v ?? '');
  }

  get innerHTML() {
    return this._innerHTML;
  }
  set innerHTML(html) {
    this._innerHTML = String(html || '');
    this.children = [];
    parseHtmlInto(this, this._innerHTML);
  }

  get offsetWidth() {
    return 100;
  }

  get dataset() {
    const out = {};
    for (const [k, v] of this.attrs.entries()) {
      if (k.startsWith('data-')) {
        const camel = k.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase());
        out[camel] = v;
      }
    }
    return out;
  }

  setAttribute(name, value) {
    const key = name.toLowerCase();
    const val = String(value ?? '');
    this.attrs.set(key, val);
    if (key === 'class') this.className = val;
    if (key === 'disabled') this._disabled = true;
    if (key === 'hidden') this.hidden = true;
    if (key === 'value') this.value = val;
  }

  getAttribute(name) {
    const key = name.toLowerCase();
    if (key === 'class') return this._className;
    return this.attrs.has(key) ? this.attrs.get(key) : null;
  }

  hasAttribute(name) {
    return this.attrs.has(name.toLowerCase());
  }

  removeAttribute(name) {
    const key = name.toLowerCase();
    this.attrs.delete(key);
    if (key === 'disabled') this._disabled = false;
    if (key === 'hidden') this.hidden = false;
  }

  appendChild(child) {
    child.parentNode = this;
    this.children.push(child);
    return child;
  }

  removeChild(child) {
    const idx = this.children.indexOf(child);
    if (idx >= 0) this.children.splice(idx, 1);
    child.parentNode = null;
    return child;
  }

  addEventListener(type, fn) {
    if (!this.listeners.has(type)) this.listeners.set(type, []);
    this.listeners.get(type).push(fn);
  }

  removeEventListener(type, fn) {
    const arr = this.listeners.get(type);
    if (!arr) return;
    const idx = arr.indexOf(fn);
    if (idx >= 0) arr.splice(idx, 1);
  }

  dispatchEvent(event) {
    const evt = Object.assign({ target: this, preventDefault() {} }, event);
    const arr = this.listeners.get(evt.type) || [];
    for (const fn of arr) fn.call(this, evt);
  }

  click() {
    if (this.disabled) return;
    this.dispatchEvent({ type: 'click', target: this });
  }

  input(val) {
    this.value = String(val);
    this.dispatchEvent({ type: 'input', target: this });
  }

  change(val) {
    if (val !== undefined) this.value = String(val);
    this.dispatchEvent({ type: 'change', target: this });
  }

  focus() {}
  scrollIntoView() {}
  contains(node) {
    let cur = node;
    while (cur) {
      if (cur === this) return true;
      cur = cur.parentNode;
    }
    return false;
  }

  closest(selector) {
    let cur = this;
    while (cur) {
      if (matchesSelector(cur, selector)) return cur;
      cur = cur.parentNode;
    }
    return null;
  }

  querySelectorAll(selector) {
    const results = [];
    const selectors = selector.split(',').map((s) => s.trim()).filter(Boolean);
    const walk = (node) => {
      for (const child of node.children) {
        if (selectors.some((sel) => matchesSelector(child, sel))) {
          results.push(child);
        }
        walk(child);
      }
    };
    walk(this);
    return results;
  }

  querySelector(selector) {
    return this.querySelectorAll(selector)[0] || null;
  }
}

function matchesSelector(el, sel) {
  let s = sel.trim();
  // Support simple compound selectors like:
  // button, input[data-role="pp-zone"], .pp-nominal-btn:not([disabled]), [data-pay-group]:not([disabled]), #id
  const notMatch = s.match(/:not\(\[([^\]]+)\]\)/);
  if (notMatch) {
    if (el.hasAttribute(notMatch[1])) return false;
    s = s.replace(notMatch[0], '');
  }

  const tagMatch = s.match(/^([a-zA-Z0-9-]+)/);
  if (tagMatch) {
    if (el.tagName !== tagMatch[1].toUpperCase()) return false;
    s = s.slice(tagMatch[0].length);
  }

  const idMatches = [...s.matchAll(/#([a-zA-Z0-9_-]+)/g)];
  for (const m of idMatches) {
    if (el.id !== m[1]) return false;
    s = s.replace(m[0], '');
  }

  const classMatches = [...s.matchAll(/\.([a-zA-Z0-9_-]+)/g)];
  for (const m of classMatches) {
    if (!el.classList.contains(m[1])) return false;
    s = s.replace(m[0], '');
  }

  const attrMatches = [...s.matchAll(/\[([a-zA-Z0-9_-]+)(?:="([^"]*)")?\]/g)];
  for (const m of attrMatches) {
    const attrName = m[1];
    const expected = m[2];
    if (expected === undefined) {
      if (!el.hasAttribute(attrName)) return false;
    } else if (el.getAttribute(attrName) !== expected) {
      return false;
    }
    s = s.replace(m[0], '');
  }

  return s.trim() === '';
}

const VOID_TAGS = new Set(['img', 'input', 'br', 'hr', 'meta', 'link', 'path', 'polyline']);

function parseHtmlInto(root, html) {
  const stack = [root];
  const tokenRe = /<\/([a-zA-Z0-9-]+)\s*>|<([a-zA-Z0-9-]+)([^>]*?)\/?>|([^<]+)/g;
  let match;
  while ((match = tokenRe.exec(html)) !== null) {
    const [, closeTag, openTag, rawAttrs, text] = match;
    const parent = stack[stack.length - 1];
    if (closeTag) {
      for (let i = stack.length - 1; i > 0; i--) {
        if (stack[i].tagName === closeTag.toUpperCase()) {
          stack.length = i;
          break;
        }
      }
    } else if (openTag) {
      const el = new MiniElement(openTag);
      const attrRe = /([a-zA-Z0-9_-]+)(?:\s*=\s*"([^"]*)")?/g;
      let am;
      while ((am = attrRe.exec(rawAttrs || '')) !== null) {
        const attrName = am[1];
        const attrVal = am[2] !== undefined ? am[2] : '';
        el.setAttribute(attrName, attrVal);
      }
      parent.appendChild(el);
      const selfClosing = VOID_TAGS.has(openTag.toLowerCase()) || /\/\s*>$/.test(match[0]);
      if (!selfClosing) stack.push(el);
    } else if (text) {
      parent._textContent += text;
    }
  }
}

function createPanelHarness(detailOverride = {}) {
  const detail = Object.assign({
    name: 'Mobile Legends',
    kind: 'game',
    image: '/assets/images/ml.webp',
    idLabel: 'User ID',
    idPlaceholder: 'Masukkan User ID',
    zoneLabel: 'Zone ID',
    zonePlaceholder: 'Masukkan Zone ID',
    zoneNumeric: true,
    zoneMinLength: 4,
    noTarget: false,
    requireCheck: false,
    nicknameUrl: null,
    checkoutUrl: '/checkout',
    voucherUrl: '/voucher/check',
    customer: null,
    quantity: { enabled: false, min: 1, max: null },
    manualUniqueCodeMax: 999,
    paymentChannels: {
      manual_transfer: {
        label: 'Transfer Manual',
        accounts: [
          { id: 1, bank_name: 'BCA', account_number: '1234567890', logo: '/bca.png' },
        ],
      },
      qris: {
        label: 'QRIS',
        min_amount: 1000,
        methods: [
          { code: 'QRIS', label: 'QRIS', logo: '/qris.png', min: 1000, max: 5000000 },
        ],
      },
    },
    categories: [
      {
        label: 'Pilih Nominal',
        items: [
          {
            id: 101,
            name: 'MOBILE LEGENDS 20 Diamond',
            price: 7000,
            priceUnit: 1,
            outOfStock: false,
            orderLocked: true,
            soldOut: false,
            status: 'order_locked',
            stock: null,
            instant: false,
          },
          {
            id: 102,
            name: 'MOBILE LEGENDS 50 Diamond',
            price: 16600,
            priceUnit: 1,
            outOfStock: false,
            orderLocked: true,
            soldOut: false,
            status: 'order_locked',
            stock: null,
            instant: false,
          },
          {
            id: 103,
            name: 'MOBILE LEGENDS 100 Diamond (Habis)',
            price: 22300,
            priceUnit: 1,
            outOfStock: true,
            orderLocked: false,
            soldOut: true,
            status: 'out_of_stock',
            stock: 0,
            instant: false,
          },
        ],
      },
    ],
  }, detailOverride);

  const docRoot = new MiniElement('html');
  const body = new MiniElement('body');
  docRoot.appendChild(body);

  const jsonScript = new MiniElement('script');
  jsonScript.id = 'product-data';
  jsonScript.textContent = JSON.stringify(detail);
  body.appendChild(jsonScript);

  const panel = new MiniElement('div');
  panel.setAttribute('data-js', 'purchase-panel');
  panel.innerHTML = `
    <div data-role="pp-toast" hidden><span data-role="pp-toast-text"></span></div>
    <div data-role="pp-tabs">
      <button type="button" data-role="pp-tab-transaksi"></button>
      <button type="button" data-role="pp-tab-keterangan"></button>
    </div>
    <div data-role="pp-transaksi-col">
      <div class="pp-step" data-role="pp-account-step"></div>
      <div class="pp-step" data-role="pp-nominal-step"></div>
      <div class="pp-step" data-role="pp-quantity-step" hidden></div>
      <div class="pp-step" data-role="pp-payment-step"></div>
      <div class="pp-step" data-role="pp-contact-step"></div>
    </div>
    <div data-role="pp-keterangan-col" hidden></div>
    <div data-role="pp-sidebar">
      <div data-role="pp-order-summary"></div>
      <div data-role="pp-cta" data-state="empty">
        <div data-role="pp-cta-summary"></div>
        <button type="button" class="pp-order-btn is-disabled" data-role="pp-order-button" disabled aria-disabled="true" data-checkout-ready="false">
          <span data-role="pp-order-button-label">Pesan sekarang</span>
        </button>
      </div>
    </div>
  `;
  body.appendChild(panel);

  const docListeners = new Map();
  const winListeners = new Map();
  const fetchCalls = [];

  const document = {
    documentElement: {
      clientWidth: 1280,
      style: { setProperty() {} },
    },
    body,
    getElementById(id) {
      return id === 'product-data' ? jsonScript : docRoot.querySelector('#' + id);
    },
    querySelector(sel) {
      if (sel === 'meta[name="csrf-token"]') {
        return { getAttribute: () => 'test-csrf-token' };
      }
      return docRoot.querySelector(sel);
    },
    querySelectorAll(sel) {
      return docRoot.querySelectorAll(sel);
    },
    createElement(tag) {
      return new MiniElement(tag);
    },
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    },
    removeEventListener(type, fn) {
      const arr = docListeners.get(type);
      if (!arr) return;
      const idx = arr.indexOf(fn);
      if (idx >= 0) arr.splice(idx, 1);
    },
  };

  const windowObj = {
    innerHeight: 900,
    location: { href: '' },
    matchMedia: (q) => ({
      matches: q.includes('min-width: 1024px'),
      addEventListener() {},
    }),
    addEventListener(type, fn) {
      if (!winListeners.has(type)) winListeners.set(type, []);
      winListeners.get(type).push(fn);
    },
    removeEventListener() {},
    requestAnimationFrame: (fn) => { fn(); return 1; },
    cancelAnimationFrame() {},
    crypto: {
      getRandomValues(arr) {
        for (let i = 0; i < arr.length; i++) arr[i] = (i * 17 + 5) & 255;
        return arr;
      },
    },
  };

  const sandbox = {
    window: windowObj,
    document,
    console,
    Intl,
    Promise,
    Uint8Array,
    Uint32Array,
    setTimeout,
    clearTimeout,
    requestAnimationFrame: windowObj.requestAnimationFrame,
    cancelAnimationFrame: windowObj.cancelAnimationFrame,
    fetch(url, opts) {
      fetchCalls.push({ url, opts });
      return Promise.resolve({
        ok: false,
        status: 422,
        json: () => Promise.resolve({
          message: 'Pemesanan produk ini belum dibuka. Silakan coba lagi nanti.',
          errors: { service_id: ['Pemesanan produk ini belum dibuka. Silakan coba lagi nanti.'] },
        }),
      });
    },
  };

  vm.runInNewContext(PANEL_JS, sandbox, { filename: 'purchase-panel.js' });
  for (const fn of docListeners.get('DOMContentLoaded') || []) fn();

  return {
    panel,
    fetchCalls,
    nominalBtn: (id) => panel.querySelector(`[data-nominal-id="${id}"]`),
    orderBtn: () => panel.querySelector('[data-role="pp-order-button"]'),
    targetInput: () => panel.querySelector('[data-role="pp-target"]'),
    zoneInput: () => panel.querySelector('[data-role="pp-zone"]'),
    nameInput: () => panel.querySelector('[data-role="pp-name"]'),
    emailInput: () => panel.querySelector('[data-role="pp-email"]'),
    phoneInput: () => panel.querySelector('[data-role="pp-phone"]'),
    payGroupBtn: (group) => panel.querySelector(`[data-pay-group="${group}"]`),
    orderSummary: () => panel.querySelector('[data-role="pp-order-summary"]'),
  };
}

test('nominal tersedia tetap bisa dipilih walau orderLocked=true, tanpa mengisi data akun terlebih dahulu', () => {
  const h = createPanelHarness();

  const btn101 = h.nominalBtn(101);
  const btn102 = h.nominalBtn(102);
  assert.ok(btn101 && btn102, 'Kartu nominal tersedia harus terender');

  // Status terpisah secara eksplisit di DOM
  assert.equal(btn101.disabled, false);
  assert.equal(btn101.getAttribute('data-order-locked'), 'true');
  assert.equal(btn101.getAttribute('data-out-of-stock'), 'false');
  assert.equal(btn101.getAttribute('data-nominal-status'), 'order_locked');

  // Klik nominal tanpa mengisi User ID / Zone ID / kontak -> tidak error
  assert.doesNotThrow(() => btn101.click());
  assert.equal(btn101.classList.contains('is-selected'), true);
  assert.equal(btn101.getAttribute('aria-pressed'), 'true');
  assert.match(h.orderSummary().innerHTML, /MOBILE LEGENDS 20 Diamond/);

  // Ganti pilihan nominal kapan saja
  btn102.click();
  assert.equal(btn101.classList.contains('is-selected'), false);
  assert.equal(btn101.getAttribute('aria-pressed'), 'false');
  assert.equal(btn102.classList.contains('is-selected'), true);
  assert.equal(btn102.getAttribute('aria-pressed'), 'true');
  assert.match(h.orderSummary().innerHTML, /MOBILE LEGENDS 50 Diamond/);

  // Checkout tetap disabled karena data wajib belum lengkap
  assert.equal(h.orderBtn().disabled, true);
  assert.equal(h.orderBtn().getAttribute('data-checkout-ready'), 'false');
});

test('nominal outOfStock tetap disabled dan tidak bisa dipilih', () => {
  const h = createPanelHarness();

  const btn101 = h.nominalBtn(101);
  const btn103 = h.nominalBtn(103);

  assert.equal(btn103.disabled, true);
  assert.equal(btn103.getAttribute('aria-disabled'), 'true');
  assert.equal(btn103.getAttribute('data-out-of-stock'), 'true');
  assert.equal(btn103.getAttribute('data-nominal-status'), 'out_of_stock');
  assert.equal(btn103.classList.contains('is-soldout'), true);

  // Pilih 101 dulu, lalu coba paksa dispatch click ke 103
  btn101.click();
  btn103.dispatchEvent({ type: 'click', target: btn103 });

  assert.equal(btn103.classList.contains('is-selected'), false);
  assert.equal(btn103.getAttribute('aria-pressed'), 'false');
  assert.equal(btn101.classList.contains('is-selected'), true);
});

test('checkout tetap disabled jika nominal belum dipilih meskipun data akun & kontak sudah lengkap', () => {
  const h = createPanelHarness();

  // Isi seluruh input akun & kontak sebelum memilih nominal
  h.targetInput().input('12345678');
  h.zoneInput().input('1234');
  h.nameInput().input('Budi Santoso');
  h.emailInput().input('budi@gmail.com');
  h.phoneInput().input('081374928154');

  // Belum memilih nominal -> checkout wajib tetap disabled
  assert.equal(h.orderBtn().disabled, true);
  assert.equal(h.orderBtn().getAttribute('aria-disabled'), 'true');
  assert.equal(h.orderBtn().getAttribute('data-checkout-ready'), 'false');

  // Setelah memilih nominal tersedia + metode bayar -> otomatis aktif tanpa reload
  h.nominalBtn(101).click();
  assert.equal(h.orderBtn().disabled, true, 'Masih disabled sebelum metode pembayaran dipilih');

  h.payGroupBtn('qris').click();
  assert.equal(h.orderBtn().disabled, false);
  assert.equal(h.orderBtn().getAttribute('aria-disabled'), 'false');
  assert.equal(h.orderBtn().getAttribute('data-checkout-ready'), 'true');
});

test('checkout tetap disabled jika data wajib kosong atau format tidak valid, lalu otomatis aktif saat valid', () => {
  const h = createPanelHarness();

  // Awal: disabled
  assert.equal(h.orderBtn().disabled, true);

  // Pilih nominal & metode pembayaran dulu (sebelum isi akun & kontak)
  h.nominalBtn(101).click();
  h.payGroupBtn('qris').click();
  assert.equal(h.orderBtn().disabled, true);

  // Isi User ID saja (Zone ID kosong)
  h.targetInput().input('12345678');
  assert.equal(h.orderBtn().disabled, true);

  // Isi Zone ID
  h.zoneInput().input('1234');
  assert.equal(h.orderBtn().disabled, true);

  // Isi Nama & Email tidak valid & No WA
  h.nameInput().input('Budi Santoso');
  h.emailInput().input('bukan-email');
  h.phoneInput().input('081374928154');
  assert.equal(h.orderBtn().disabled, true, 'Format email tidak valid harus tetap mendisable checkout');

  // Perbaiki Email, tetapi No WA tidak valid
  h.emailInput().input('budi@gmail.com');
  h.phoneInput().input('123');
  assert.equal(h.orderBtn().disabled, true, 'Format nomor WhatsApp tidak valid harus tetap mendisable checkout');

  // Perbaiki No WA -> semua data wajib lengkap & valid -> tombol checkout otomatis aktif!
  h.phoneInput().input('081374928154');
  assert.equal(h.orderBtn().disabled, false);
  assert.equal(h.orderBtn().getAttribute('data-checkout-ready'), 'true');
  assert.equal(h.orderBtn().classList.contains('is-disabled'), false);

  // Kosongkan kembali User ID -> tombol checkout otomatis kembali disabled
  h.targetInput().input('');
  assert.equal(h.orderBtn().disabled, true);
  assert.equal(h.orderBtn().getAttribute('data-checkout-ready'), 'false');
});

test('ringkasan checkout & sticky CTA manual/QRIS tidak menampilkan Biaya Admin Rp0, tetap menampilkan Kode Unik & Total Transfer, dan biaya gateway tetap tampil', () => {
  const h = createPanelHarness({
    initialUniqueCodes: {
      'qris_manual:0': 321,
      'manual_transfer:1': 456,
    },
    paymentChannels: {
      qris_manual: {
        label: 'QRIS Manual',
        badge: 'Kirim bukti',
        min_amount: 0,
        fee: { flat: 0, percent: 0 },
        methods: [
          { code: 'qris_manual', label: 'QRIS — Scan & Kirim Bukti', logo: '/assets/images/payment/qris.webp' },
        ],
      },
      manual_transfer: {
        label: 'Transfer Manual',
        min_amount: 0,
        fee: { flat: 0, percent: 0 },
        accounts: [
          { id: 1, bank_name: 'BCA', account_number: '1234567890', logo: '/assets/images/payment/bca-manual.webp' },
          { id: 2, bank_name: 'Blue BCA', account_number: '9876543210', logo: '/assets/images/payment/blu-bca.svg' },
        ],
      },
      virtual_account: {
        label: 'Virtual Account',
        min_amount: 1000,
        fee: { flat: 4000, percent: 0 },
        methods: [
          { code: 'BRIVA', label: 'BRI Virtual Account', fee: { flat: 4000, percent: 0 } },
        ],
      },
    },
  });

  h.nominalBtn(101).click(); // harga Rp 7.000

  // 1. QRIS Manual: tidak menampilkan badge "Kirim bukti", subtitle "Scan & Kirim Bukti", maupun Biaya Admin;
  //    tetap menampilkan judul "QRIS Manual", logo QRIS, harga, Kode Unik Rp 321 & Total Transfer Rp 7.321
  const qrisBtn = h.payGroupBtn('qris_manual');
  assert.ok(qrisBtn, 'QRIS Manual harus tampil di metode pembayaran');
  qrisBtn.click();

  const paymentStepHtml = h.panel.querySelector('[data-role="pp-payment-step"]').innerHTML;
  assert.match(paymentStepHtml, /QRIS Manual/, 'Judul QRIS Manual harus tetap tampil');
  assert.match(paymentStepHtml, /qris\.webp/, 'Logo QRIS harus tetap tampil');
  assert.doesNotMatch(paymentStepHtml, /Kirim bukti/i, 'Badge Kirim bukti tidak boleh tampil pada QRIS Manual');
  assert.doesNotMatch(paymentStepHtml, /Scan &amp; Kirim Bukti|Scan & Kirim Bukti/i, 'Subtitle Scan & Kirim Bukti tidak boleh tampil pada QRIS Manual');
  assert.equal(h.panel.querySelector('[data-pay-group="qris_manual"] .pp-pay-card__badge'), null);
  assert.equal(h.panel.querySelector('[data-pay-group="qris_manual"] .pp-pay-card__note'), null);
  assert.equal(h.panel.querySelector('[data-method-key="qris_manual"] .pp-pay-tile__label'), null);

  const qrisSummaryHtml = h.orderSummary().innerHTML;
  const qrisCtaHtml = h.panel.querySelector('[data-role="pp-cta-summary"]').innerHTML;
  assert.doesNotMatch(qrisSummaryHtml, /Biaya Admin/i, 'Ringkasan QRIS Manual tidak boleh menampilkan Biaya Admin');
  assert.doesNotMatch(qrisCtaHtml, /Biaya Admin/i, 'Sticky CTA QRIS Manual tidak boleh menampilkan Biaya Admin');
  assert.match(qrisSummaryHtml, /Kode Unik/, 'Ringkasan QRIS Manual harus menampilkan Kode Unik');
  assert.match(qrisCtaHtml, /Kode Unik/, 'Sticky CTA QRIS Manual harus menampilkan Kode Unik');
  assert.match(qrisSummaryHtml, /Rp 321/, 'Kode unik dari server (321) harus tampil sebelum konfirmasi');
  assert.match(qrisSummaryHtml, /Total Transfer/);

  const qrisTotalText = h.orderSummary().querySelector('[data-role="pp-total-value"]').textContent;
  assert.equal(Number(qrisTotalText.replace(/\D+/g, '')), 7321, 'Total Transfer QRIS Manual harus 7.000 + 321 = 7.321');

  // 2. Transfer Manual: tidak menampilkan Biaya Admin, menampilkan Kode Unik Rp 456 & Total Transfer Rp 7.456
  h.payGroupBtn('manual_transfer').click();
  const bcaBtn = h.panel.querySelector('[data-method-key="1"]');
  assert.ok(bcaBtn, 'Rekening manual BCA harus tersedia');
  bcaBtn.click();

  const manualSummaryHtml = h.orderSummary().innerHTML;
  const manualCtaHtml = h.panel.querySelector('[data-role="pp-cta-summary"]').innerHTML;
  assert.doesNotMatch(manualSummaryHtml, /Biaya Admin/i, 'Ringkasan Transfer Manual tidak boleh menampilkan Biaya Admin');
  assert.doesNotMatch(manualCtaHtml, /Biaya Admin/i, 'Sticky CTA Transfer Manual tidak boleh menampilkan Biaya Admin');
  assert.match(manualSummaryHtml, /Kode Unik/);
  assert.match(manualSummaryHtml, /Rp 456/);
  const manualTotalText = h.orderSummary().querySelector('[data-role="pp-total-value"]').textContent;
  assert.equal(Number(manualTotalText.replace(/\D+/g, '')), 7456, 'Total Transfer Manual harus 7.000 + 456 = 7.456');

  // 3. Payment Gateway berbiaya (Virtual Account): Biaya Admin Rp 4.000 tetap tampil & total = 7.000 + 4.000 = 11.000
  h.payGroupBtn('virtual_account').click();
  const vaMethodBtn = h.panel.querySelector('[data-method-key="BRIVA"]');
  assert.ok(vaMethodBtn, 'Metode VA BRIVA harus tersedia');
  vaMethodBtn.click();

  const vaSummaryHtml = h.orderSummary().innerHTML;
  const vaCtaHtml = h.panel.querySelector('[data-role="pp-cta-summary"]').innerHTML;
  assert.match(vaSummaryHtml, /Biaya Admin/, 'Ringkasan gateway berbiaya harus tetap menampilkan Biaya Admin');
  assert.match(vaSummaryHtml, /Rp 4\.000/, 'Biaya Admin gateway Rp 4.000 harus tetap tampil');
  assert.match(vaCtaHtml, /Biaya Admin/, 'Sticky CTA gateway berbiaya harus tetap menampilkan Biaya Admin');
  assert.doesNotMatch(vaSummaryHtml, /Kode Unik/, 'Gateway non-manual tidak menampilkan Kode Unik');
  const vaTotalText = h.orderSummary().querySelector('[data-role="pp-total-value"]').textContent;
  assert.equal(Number(vaTotalText.replace(/\D+/g, '')), 11000, 'Total gateway harus 7.000 + 4.000 = 11.000');
});
