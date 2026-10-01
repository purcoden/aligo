/**
 * social-proof.js — notifikasi "social proof" di beranda ALIGO.
 *
 * PENTING: ini BUKAN data transaksi. Nama pembeli dan waktu ("baru saja",
 * "2 menit lalu") dikarang di sini secara acak; produk & item diambil dari
 * katalog nyata yang dikirim server lewat
 * <script type="application/json" data-role="social-proof-data"> (hasil
 * StorefrontController::socialProofPool()). Tidak ada satu pun field
 * pelanggan / transaksi asli yang ikut, dan teksnya sengaja memakai
 * "lagi lihat" — bukan klaim bahwa pembelian benar-benar terjadi.
 *
 * Menggantikan order-toast.js lama (dihapus). Kontrak DOM:
 *   [data-role="social-proof"]        wadah, membawa data-first-delay /
 *                                     data-interval-min / data-interval-max /
 *                                     data-visible (ms)
 *   [data-role="social-proof-name"]   nama dummy
 *   [data-role="social-proof-text"]   "lagi lihat <strong>item</strong>"
 *   [data-role="social-proof-meta"]   "Produk · waktu"
 *   [data-role="social-proof-close"]  tombol tutup (mematikan untuk sesi ini)
 *   [data-role="social-proof-data"]   <script type="application/json"> array
 *                                     { product, item }
 */
(function () {
  'use strict';

  var DISMISS_KEY = 'ag_social_proof_off';

  // Kolam nama depan Indonesia. Cukup banyak supaya jarang berulang dalam
  // satu sesi; hanya nama depan, tidak menunjuk orang tertentu.
  var NAMES = [
    'Rizky', 'Dwi', 'Agus', 'Putri', 'Bagus', 'Sarah', 'Fajar', 'Intan',
    'Rangga', 'Nabila', 'Yoga', 'Citra', 'Reza', 'Alya', 'Dimas', 'Salsa',
    'Bayu', 'Kirana', 'Iqbal', 'Maya', 'Arif', 'Gita', 'Hendra', 'Rina',
    'Aldi', 'Tari', 'Fikri', 'Wulan', 'Ilham', 'Dinda', 'Rafi', 'Ayu',
    'Galih', 'Sinta', 'Naufal', 'Vina', 'Rendi', 'Lala', 'Aditya', 'Nadia',
    'Ridho', 'Fani', 'Wahyu', 'Tika', 'Andre', 'Mega', 'Surya', 'Dela',
    'Rio', 'Nisa', 'Farhan', 'Cindy', 'Angga', 'Bella', 'Ari', 'Devi',
    'Panji', 'Ratna', 'Eka', 'Yudha', 'Zaki', 'Lia', 'Irfan', 'Anggun',
    'Taufik', 'Mira', 'Adit', 'Karin', 'Bima', 'Sasha', 'Danang', 'Fara'
  ];

  var TIMES = [
    'baru saja', 'kurang dari 1 menit lalu', '2 menit lalu', '3 menit lalu',
    '5 menit lalu', '7 menit lalu', 'beberapa menit lalu', '10 menit lalu'
  ];

  // Hanya mobile (<768px, sama dengan tabbar bawah). Di desktop notifikasi tidak ditampilkan.
  function isMobile() {
    return window.matchMedia && window.matchMedia('(max-width: 767px)').matches;
  }

  function prefersReducedMotion() {
    return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function readPool() {
    var tag = document.querySelector('[data-role="social-proof-data"]');
    if (!tag) return [];
    try {
      var parsed = JSON.parse(tag.textContent || '[]');
      if (!Array.isArray(parsed)) return [];
      return parsed.filter(function (row) {
        return row && typeof row.product === 'string' && typeof row.item === 'string' &&
          row.product !== '' && row.item !== '';
      });
    } catch (e) {
      return [];
    }
  }

  // Pengacak yang tidak mengulang nilai sampai seluruh kolam terpakai, dan
  // tidak pernah mengembalikan nilai yang sama dua kali berturut-turut.
  function makePicker(items) {
    var bag = [];
    var last = null;

    function refill() {
      bag = items.slice();
      for (var i = bag.length - 1; i > 0; i--) {
        var j = Math.floor(Math.random() * (i + 1));
        var tmp = bag[i]; bag[i] = bag[j]; bag[j] = tmp;
      }
    }

    return function next() {
      if (!items.length) return null;
      if (!bag.length) refill();
      var value = bag.pop();
      if (items.length > 1 && value === last) {
        // tukar dengan kandidat lain supaya tidak berturut-turut sama
        if (!bag.length) refill();
        var swap = bag.pop();
        bag.push(value);
        value = swap;
      }
      last = value;
      return value;
    };
  }

  function pick(list) {
    return list[Math.floor(Math.random() * list.length)];
  }

  document.addEventListener('DOMContentLoaded', function () {
    var box = document.querySelector('[data-role="social-proof"]');
    if (!box) return;

    var pool = readPool();
    if (!pool.length) return;

    try {
      if (window.sessionStorage && sessionStorage.getItem(DISMISS_KEY) === '1') return;
    } catch (e) { /* akses storage bisa dilarang; abaikan */ }

    var nameEl = box.querySelector('[data-role="social-proof-name"]');
    var textEl = box.querySelector('[data-role="social-proof-text"]');
    var metaEl = box.querySelector('[data-role="social-proof-meta"]');
    var closeEl = box.querySelector('[data-role="social-proof-close"]');

    var firstDelay = parseInt(box.getAttribute('data-first-delay'), 10) || 6000;
    var intMin = parseInt(box.getAttribute('data-interval-min'), 10) || 15000;
    var intMax = parseInt(box.getAttribute('data-interval-max'), 10) || 20000;
    var visibleMs = parseInt(box.getAttribute('data-visible'), 10) || 5000;
    if (intMax < intMin) intMax = intMin;

    var nextName = makePicker(NAMES);
    var nextEntry = makePicker(pool);
    var hideTimer = null;
    var cycleTimer = null;
    var stopped = false;

    function gap() {
      return intMin + Math.random() * (intMax - intMin);
    }

    function hide() {
      box.classList.remove('is-visible');
      var done = function () {
        box.hidden = true;
        box.removeEventListener('transitionend', done);
      };
      if (prefersReducedMotion()) {
        done();
      } else {
        box.addEventListener('transitionend', done);
      }
    }

    function show() {
      if (stopped) return;

      // Jeda saat tab tidak terlihat atau bukan mobile — jangan menumpuk notifikasi.
      if (document.hidden || !isMobile()) {
        cycleTimer = window.setTimeout(show, gap());
        return;
      }

      var entry = nextEntry();
      if (!entry) return;

      nameEl.textContent = nextName() || 'Seseorang';
      textEl.innerHTML = 'lagi lihat ';
      var strong = document.createElement('strong');
      strong.textContent = entry.item;
      textEl.appendChild(strong);
      metaEl.textContent = entry.product + ' · ' + pick(TIMES);

      box.hidden = false;
      // paksa reflow supaya transisi masuk berjalan
      void box.offsetWidth;
      box.classList.add('is-visible');

      hideTimer = window.setTimeout(hide, visibleMs);
      cycleTimer = window.setTimeout(show, visibleMs + gap());
    }

    if (closeEl) {
      closeEl.addEventListener('click', function () {
        stopped = true;
        window.clearTimeout(hideTimer);
        window.clearTimeout(cycleTimer);
        hide();
        try {
          if (window.sessionStorage) sessionStorage.setItem(DISMISS_KEY, '1');
        } catch (e) { /* abaikan */ }
      });
    }

    cycleTimer = window.setTimeout(show, firstDelay);
  });
})();
