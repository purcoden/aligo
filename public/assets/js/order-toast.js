/**
 * order-toast.js — notifikasi kecil "baru saja order" di pojok kiri bawah,
 * muncul berkala di semua halaman frontend pelanggan.
 *
 * PENTING: ini widget DEKORATIF/dummy. Nama dan layanan digenerate acak dari
 * daftar tetap di berkas ini — TIDAK menarik data transaksi sungguhan, dan
 * TIDAK melakukan panggilan jaringan apa pun. Beda dengan ticker "order
 * berjalan" di header (App\Support\StorefrontTicker), yang memakai data
 * transaksi asli saat tersedia: widget ini murni ilustrasi ramai.
 *
 * Sengaja terpisah dari sistem .ag-toast yang sudah ada (header-toast,
 * page-toast) — itu dipakai untuk umpan balik fungsional (error form,
 * status aksi), bukan buat konten dekoratif. Menyatukan keduanya berisiko
 * notifikasi asli (misalnya "gagal memuat data") tenggelam di antara
 * notifikasi dummy, atau sebaliknya dummy ini disangka pesan sungguhan dari
 * sistem kalau posisinya sama dengan toast fungsional.
 */
(function () {
  'use strict';

  var INTERVAL_MS = 10000;
  // Delay singkat sebelum toast pertama tampil supaya tidak langsung
  // muncul bersamaan dengan animasi masuk elemen lain di halaman.
  var FIRST_DELAY_MS = 3000;
  var VISIBLE_MS = 5000;

  var FIRST_NAMES = [
    'Rizky', 'Nadia', 'Bagas', 'Fajar', 'Ayu', 'Dimas', 'Putri', 'Andi',
    'Sari', 'Yoga', 'Dewi', 'Reza', 'Intan', 'Fikri', 'Wulan', 'Bayu',
    'Citra', 'Hendra', 'Melati', 'Aldi', 'Salsa', 'Doni', 'Rani', 'Iqbal',
    'Tania', 'Galih', 'Vina', 'Adit', 'Wira', 'Kirana',
  ];

  // Format: [teks aksi, [daftar layanan]] — dipisah per kategori supaya
  // kombinasi "beli 172 Diamond Mobile Legends" tetap masuk akal (bukan
  // "beli 172 Diamond Telkomsel").
  var ORDER_TEMPLATES = [
    {
      action: function (qty, item) { return 'top up ' + qty + ' Diamond ' + item; },
      items: ['Mobile Legends', 'Free Fire', 'Honor of Kings'],
      qty: [50, 86, 172, 244, 355, 572, 706, 1412],
    },
    {
      action: function (qty, item) { return 'beli ' + qty + ' UC ' + item; },
      items: ['PUBG Mobile'],
      qty: [60, 120, 180, 325, 385, 660, 1800],
    },
    {
      action: function (qty, item) { return 'top up ' + qty + ' Robux'; },
      items: [''],
      qty: [80, 400, 800, 1000, 1700],
    },
    {
      action: function (qty, item) { return 'beli Genshin ' + item; },
      items: ['Blessing of the Welkin Moon', 'Genesis Crystal 980'],
      qty: [null],
    },
    {
      action: function (qty, item) { return 'beli voucher ' + item; },
      items: ['Steam Wallet Rp 60.000', 'Steam Wallet Rp 120.000', 'Google Play Rp 50.000'],
      qty: [null],
    },
    {
      action: function (qty, item) { return 'top up ' + qty + ' Diamond ' + item; },
      items: ['Blockman Go', 'Identity V'],
      qty: [50, 100, 250, 500],
    },
    {
      action: function (qty, item) { return 'beli paket data ' + item; },
      items: ['Telkomsel 3GB/30 Hari', 'XL 5GB/30 Hari', 'Indosat 10GB/30 Hari'],
      qty: [null],
    },
    {
      action: function (qty, item) { return 'top up pulsa ' + item; },
      items: ['Telkomsel Rp 25.000', 'XL Rp 50.000', 'Tri Rp 20.000'],
      qty: [null],
    },
    {
      action: function (qty, item) { return 'beli ' + qty + ' Followers ' + item; },
      items: ['Instagram', 'TikTok', 'Shopee'],
      qty: [100, 500, 1000, 2000],
    },
    {
      action: function () { return 'berlangganan Netflix Premium'; },
      items: [''],
      qty: [null],
    },
    {
      action: function () { return 'berlangganan Spotify Premium'; },
      items: [''],
      qty: [null],
    },
  ];

  function pick(arr) {
    return arr[Math.floor(Math.random() * arr.length)];
  }

  function buildMessage() {
    var name = pick(FIRST_NAMES);
    var template = pick(ORDER_TEMPLATES);
    var item = pick(template.items);
    var qty = pick(template.qty);
    var text = template.action(qty, item);

    return { name: name, text: text };
  }

  function ensureContainer() {
    var el = document.querySelector('[data-role="order-toast"]');
    if (el) return el;

    el = document.createElement('div');
    el.className = 'ag-order-toast';
    el.setAttribute('data-role', 'order-toast');
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    el.hidden = true;

    el.innerHTML =
      '<span class="ag-order-toast__dot"></span>' +
      '<span class="ag-order-toast__text" data-role="order-toast-text"></span>' +
      '<button type="button" class="ag-order-toast__close" data-role="order-toast-close" aria-label="Tutup notifikasi">' +
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>' +
      '</button>';

    document.body.appendChild(el);

    el.querySelector('[data-role="order-toast-close"]').addEventListener('click', function () {
      hide(el);
    });

    return el;
  }

  var hideTimer = null;

  function show(el) {
    var msg = buildMessage();
    var textEl = el.querySelector('[data-role="order-toast-text"]');
    // textContent, bukan innerHTML: sekalipun isinya dari daftar tetap milik
    // berkas ini sendiri (bukan input pengguna), membiasakan textContent di
    // sini konsisten dengan cara data eksternal ditangani di tempat lain.
    textEl.textContent = '';

    var strong = document.createElement('b');
    strong.textContent = msg.name;
    textEl.appendChild(strong);
    textEl.appendChild(document.createTextNode(' baru saja ' + msg.text));

    if (hideTimer) clearTimeout(hideTimer);

    el.hidden = false;
    // Restart animasi masuk kalau toast sebelumnya belum sempat hilang.
    el.classList.remove('is-visible');
    // Force reflow supaya class yang dilepas-pasang lagi benar-benar memicu
    // transisi CSS, bukan diabaikan browser karena dianggap tidak berubah.
    void el.offsetWidth;
    el.classList.add('is-visible');

    hideTimer = setTimeout(function () { hide(el); }, VISIBLE_MS);
  }

  function hide(el) {
    el.classList.remove('is-visible');
    if (hideTimer) clearTimeout(hideTimer);
    // Ditunda supaya transisi CSS (opacity/transform) sempat selesai sebelum
    // elemen benar-benar disembunyikan dari accessibility tree.
    setTimeout(function () { el.hidden = true; }, 300);
  }

  document.addEventListener('DOMContentLoaded', function () {
    // prefers-reduced-motion tidak mematikan widget ini sama sekali — cukup
    // menghilangkan transisi geser/fade-nya lewat CSS (lihat storefront.css).
    // Kontennya sendiri (notifikasi non-krusial, bisa ditutup) tetap tampil.
    var el = ensureContainer();

    setTimeout(function () {
      show(el);
      setInterval(function () { show(el); }, INTERVAL_MS);
    }, FIRST_DELAY_MS);
  });
})();
