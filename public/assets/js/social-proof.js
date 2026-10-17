/**
 * social-proof.js — notifikasi pembelian di beranda ALIGO.
 *
 * DATA NYATA: tiap entri adalah satu transaksi sukses yang valid untuk produk yang masih aktif di katalog,
 * dikirim server lewat <script type="application/json" data-role="social-proof-data">
 * (App\Support\SocialProofFeed): { name, product, item, at }.
 *   - name    nama DEPAN saja (privasi); kapitalisasinya diacak di sini
 *   - product nama produk/kategori, item nama nominal (sesuai katalog)
 *   - at      waktu transaksi (ISO 8601); teks "N menit lalu" dihitung dari sini, bukan dikarang
 * Tidak ada data karangan: bila tidak ada entri valid, tidak ada notifikasi sama sekali.
 *
 * Riwayat: nama yang sudah tampil dicatat (sessionStorage) dan tidak muncul lagi di sesi ini; setelah semua
 * entri tampil, notifikasi berhenti.
 *
 * Kontrak DOM:
 *   [data-role="social-proof"]        wadah, membawa data-first-delay / data-interval-min /
 *                                     data-interval-max / data-visible (ms)
 *   [data-role="social-proof-name"]   nama depan
 *   [data-role="social-proof-text"]   "baru order <strong>produk</strong>"
 *   [data-role="social-proof-meta"]   "Nominal · waktu"
 *   [data-role="social-proof-close"]  tombol tutup (mematikan untuk sesi ini)
 *   [data-role="social-proof-data"]   <script type="application/json"> array entri
 */
(function () {
  'use strict';

  var DISMISS_KEY = 'ag_social_proof_off';
  var SEEN_KEY = 'ag_social_proof_seen';
  var MAX_AGE_MS = 7 * 24 * 3600 * 1000;   // pengaman klien; jendela sebenarnya ditentukan server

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
      var now = Date.now();
      var seenNames = {};
      return parsed.filter(function (row) {
        if (!row || typeof row.name !== 'string' || typeof row.product !== 'string' ||
            typeof row.item !== 'string' || typeof row.at !== 'string') return false;
        if (row.name === '' || row.product === '' || row.item === '') return false;
        var t = Date.parse(row.at);
        if (isNaN(t) || t > now + 60000 || now - t > MAX_AGE_MS) return false;
        var key = row.name.toLowerCase();
        if (seenNames[key]) return false;   // satu nama satu kali
        seenNames[key] = true;
        return true;
      });
    } catch (e) {
      return [];
    }
  }

  function readSeen() {
    try {
      var raw = window.sessionStorage && sessionStorage.getItem(SEEN_KEY);
      var list = raw ? JSON.parse(raw) : [];
      return Array.isArray(list) ? list.filter(function (n) { return typeof n === 'string'; }) : [];
    } catch (e) {
      return [];
    }
  }

  function writeSeen(list) {
    try {
      if (window.sessionStorage) sessionStorage.setItem(SEEN_KEY, JSON.stringify(list.slice(-200)));
    } catch (e) { /* abaikan */ }
  }

  function shuffle(list) {
    var a = list.slice();
    for (var i = a.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var tmp = a[i]; a[i] = a[j]; a[j] = tmp;
    }
    return a;
  }

  // Variasi kapitalisasi acak: huruf kecil semua, Awal Kapital, KAPITAL SEMUA, dan campuran.
  function styleName(name) {
    var lower = name.toLowerCase();
    var r = Math.random();
    if (r < 0.30) return lower;
    if (r < 0.60) return lower.charAt(0).toUpperCase() + lower.slice(1);
    if (r < 0.72) return lower.toUpperCase();
    if (r < 0.84) return lower.charAt(0) + lower.slice(1).toUpperCase();   // rIZKY
    var out = '';
    for (var i = 0; i < lower.length; i++) {
      out += (i === 0 ? Math.random() < 0.5 : Math.random() < 0.4) ? lower.charAt(i).toUpperCase() : lower.charAt(i);
    }
    return out;
  }

  // Waktu relatif dari timestamp transaksi yang sebenarnya.
  function relTime(iso) {
    var mins = Math.max(0, Math.floor((Date.now() - Date.parse(iso)) / 60000));
    if (mins < 1) return 'baru saja';
    if (mins < 60) return mins + ' menit lalu';
    var hours = Math.floor(mins / 60);
    if (hours < 24) return hours + ' jam lalu';
    return Math.floor(hours / 24) + ' hari lalu';
  }

  document.addEventListener('DOMContentLoaded', function () {
    var box = document.querySelector('[data-role="social-proof"]');
    if (!box) return;

    try {
      if (window.sessionStorage && sessionStorage.getItem(DISMISS_KEY) === '1') return;
    } catch (e) { /* akses storage bisa dilarang; abaikan */ }

    var seen = readSeen();
    var queue = shuffle(readPool().filter(function (row) {
      return seen.indexOf(row.name.toLowerCase()) === -1;
    }));
    if (!queue.length) return;   // tidak ada transaksi valid yang belum tampil: sembunyikan

    var nameEl = box.querySelector('[data-role="social-proof-name"]');
    var textEl = box.querySelector('[data-role="social-proof-text"]');
    var metaEl = box.querySelector('[data-role="social-proof-meta"]');
    var closeEl = box.querySelector('[data-role="social-proof-close"]');

    var firstDelay = parseInt(box.getAttribute('data-first-delay'), 10) || 6000;
    var intMin = parseInt(box.getAttribute('data-interval-min'), 10) || 15000;
    var intMax = parseInt(box.getAttribute('data-interval-max'), 10) || 20000;
    var visibleMs = parseInt(box.getAttribute('data-visible'), 10) || 5000;
    if (intMax < intMin) intMax = intMin;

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

      var entry = queue.pop();
      if (!entry) return;   // semua entri sudah tampil: berhenti, tidak mengulang nama

      seen.push(entry.name.toLowerCase());
      writeSeen(seen);

      nameEl.textContent = styleName(entry.name);
      // "baru order <nama produk>": nama persis dari katalog aktif; nominal + waktu nyata di baris meta.
      textEl.textContent = 'baru order ';
      var strong = document.createElement('strong');
      strong.textContent = entry.product;
      textEl.appendChild(strong);
      metaEl.textContent = entry.item + ' · ' + relTime(entry.at);

      box.hidden = false;
      // paksa reflow supaya transisi masuk berjalan
      void box.offsetWidth;
      box.classList.add('is-visible');

      hideTimer = window.setTimeout(hide, visibleMs);
      if (queue.length) cycleTimer = window.setTimeout(show, visibleMs + gap());
    }

    // Layar diperlebar ke desktop saat notifikasi tampil: sembunyikan seketika (CSS juga menyembunyikannya).
    // Antrean tidak dihabiskan selama bukan mobile; show() hanya menjadwal ulang.
    var mql = window.matchMedia ? window.matchMedia('(max-width: 767px)') : null;
    function onViewportChange() {
      if (mql && !mql.matches) {
        window.clearTimeout(hideTimer);
        box.classList.remove('is-visible');
        box.hidden = true;
      }
    }
    if (mql) {
      if (mql.addEventListener) mql.addEventListener('change', onViewportChange);
      else if (mql.addListener) mql.addListener(onViewportChange);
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
