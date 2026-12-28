/**
 * payment-page.js — halaman /pembayaran/{reference}.
 *
 * Sengaja TIDAK mencoba merender ulang state pembayaran di klien: begitu
 * polling mendeteksi payment_status berubah (atau waktu habis), halaman
 * di-reload penuh supaya Blade yang me-render — satu sumber kebenaran,
 * bukan dua implementasi (server + JS) yang bisa saling berbeda.
 *
 * Kontrak DOM:
 *   #payment-data                          payload JSON dari server
 *   [data-role="pay-countdown"]            teks hitung mundur
 *   [data-copy="<nilai>"]                  tombol salin ke clipboard
 *   [data-role="qr-download"]              tombol unduh QRIS manual (mengunduh <img> di .ag-pay-qr)
 *   [data-role="secret-toggle"]            tampil/sembunyi kata sandi/PIN hasil pesanan
 *   [data-role="fulfillment-poll-stopped"] pesan saat polling hasil dihentikan (batas waktu)
 *
 * Hasil pesanan (token/kode/link/akses) TIDAK dirender oleh JS: polling hanya
 * mendeteksi perubahan status fulfillment lalu memuat ulang halaman, sehingga
 * Blade (dengan kontrol kepemilikan sisi server) tetap satu-satunya perender.
 */
(function () {
  'use strict';

  function readJSON(id) {
    var el = document.getElementById(id);
    if (!el) return null;
    try {
      return JSON.parse(el.textContent || 'null');
    } catch (e) {
      return null;
    }
  }

  function pad(n) { return String(n).padStart(2, '0'); }

  function initCountdown(expiresAt) {
    var el = document.querySelector('[data-role="pay-countdown"]');
    if (!el || !expiresAt) return;

    var target = new Date(expiresAt).getTime();

    function tick() {
      var diff = target - Date.now();

      if (diff <= 0) {
        el.textContent = 'Waktu pembayaran habis.';
        return;
      }

      var h = Math.floor(diff / 3600000);
      var m = Math.floor((diff % 3600000) / 60000);
      var s = Math.floor((diff % 60000) / 1000);

      el.textContent = h > 0
        ? 'Bayar sebelum ' + h + ':' + pad(m) + ':' + pad(s) + ' lagi'
        : 'Bayar sebelum ' + pad(m) + ':' + pad(s) + ' lagi';

      setTimeout(tick, 1000);
    }

    tick();
  }

  function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
      // Label asli diambil SEKALI (bukan saat klik): klik kedua ketika tombol
      // masih berlabel "Tersalin!" tidak boleh menjadikannya label permanen.
      var labelEl = btn.querySelector('[data-copy-label]') || btn;
      var original = labelEl.textContent;
      var resetTimer = null;

      btn.addEventListener('click', function () {
        var value = String(btn.getAttribute('data-copy') || '').trim();

        function done(ok) {
          labelEl.textContent = ok ? 'Berhasil disalin' : 'Gagal menyalin';
          if (resetTimer !== null) clearTimeout(resetTimer);
          resetTimer = setTimeout(function () {
            labelEl.textContent = original;
            resetTimer = null;
          }, 1800);
        }

        function fallbackCopy() {
          var temp = document.createElement('textarea');
          temp.value = value;
          temp.setAttribute('readonly', '');
          temp.style.position = 'fixed';
          temp.style.opacity = '0';
          document.body.appendChild(temp);
          temp.select();
          var ok = false;
          try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
          document.body.removeChild(temp);
          done(ok);
        }

        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(value).then(function () { done(true); }, fallbackCopy);
          return;
        }

        fallbackCopy();
      });
    });
  }

  // Kata sandi/PIN hasil pesanan disembunyikan sampai diketuk. Nilai sudah ada
  // di DOM (dirender server untuk pemilik); ini hanya tampilan.
  function initSecretToggles() {
    document.querySelectorAll('[data-role="secret-toggle"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var cell = btn.parentElement;
        var mask = cell && cell.querySelector('[data-role="secret-mask"]');
        var value = cell && cell.querySelector('[data-role="secret-value"]');
        if (!mask || !value) return;

        var show = value.hidden;
        value.hidden = !show;
        mask.hidden = show;
        btn.textContent = show ? 'Sembunyikan' : 'Tampilkan';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      });
    });
  }

  // Jeda polling status menurut lamanya halaman terbuka: rapat di awal (pelanggan
  // baru saja membayar), lalu merenggang supaya banyak pembeli yang menunggu tidak
  // membanjiri server. Webhook tetap jalur utama; polling hanya menyusulkan tampilan.
  //   0 – 2 menit : 5 dtk   |   2 – 4 menit : 10 dtk   |   lebih dari itu : 15 dtk
  function pollDelay(elapsedMs) {
    if (elapsedMs < 120000) return 5000;
    if (elapsedMs < 240000) return 10000;
    return 15000;
  }

  // Status fulfillment yang masih berjalan (belum final).
  var FULFILLMENT_OPEN = ['pending', 'processing'];
  var SETTLED = ['paid', 'manual'];

  function initPolling(statusUrl, currentStatus, fulfillmentStatus, pollMaxMinutes) {
    if (!statusUrl) return;

    // Dua alasan untuk terus memeriksa: pembayaran belum selesai, ATAU sudah
    // lunas tetapi fulfillment masih berjalan (berhenti begitu sukses/gagal).
    var paymentPollable = ['unpaid', 'awaiting_verification'].indexOf(currentStatus) !== -1;
    var fulfillmentPollable = SETTLED.indexOf(currentStatus) !== -1
      && FULFILLMENT_OPEN.indexOf(fulfillmentStatus) !== -1;
    if (!paymentPollable && !fulfillmentPollable) return;

    // Pesanan berdurasi panjang tidak dipoll tanpa batas.
    var maxMs = fulfillmentPollable ? Math.max(1, Number(pollMaxMinutes) || 30) * 60000 : null;

    var startedAt = Date.now();
    var timer = null;
    var inFlight = false;
    var stopped = false;

    function clearTimer() {
      if (timer !== null) {
        clearTimeout(timer);
        timer = null;
      }
    }

    // Tab tersembunyi tidak dipoll sama sekali; begitu terlihat lagi langsung cek.
    function schedule(delay) {
      clearTimer();
      if (stopped || document.hidden) return;
      timer = setTimeout(tick, delay);
    }

    function stopWithNotice() {
      stopped = true;
      clearTimer();
      var note = document.querySelector('[data-role="fulfillment-poll-stopped"]');
      if (note) note.hidden = false;
    }

    function tick() {
      timer = null;
      if (stopped || document.hidden || inFlight) return;

      if (maxMs !== null && Date.now() - startedAt >= maxMs) {
        stopWithNotice();
        return;
      }

      inFlight = true;

      function done(failed) {
        inFlight = false;
        var delay = pollDelay(Date.now() - startedAt);
        // Gagal (jaringan putus / 429): jangan mempercepat, beri jeda minimal 10 dtk.
        schedule(failed ? Math.max(delay, 10000) : delay);
      }

      fetch(statusUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (res) {
          if (!res.ok) throw new Error('http ' + res.status);
          return res.json();
        })
        .then(function (body) {
          var data = body.data || {};
          var nextFulfillment = data.fulfillment && data.fulfillment.status;
          var fulfillmentChanged = fulfillmentPollable && nextFulfillment && nextFulfillment !== fulfillmentStatus;

          if (data.payment_status !== currentStatus || data.expired || fulfillmentChanged) {
            stopped = true;
            inFlight = false;
            clearTimer();
            if (window.AligoLoading) {
              window.AligoLoading.start({ title: 'Memperbarui status pembayaran...', delay: 0, blocking: true });
            }
            window.location.reload();
            return;
          }
          done(false);
        })
        .catch(function () { done(true); });
    }

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        clearTimer();
      } else if (!stopped && !inFlight && timer === null) {
        tick();
      }
    });

    schedule(pollDelay(0));
  }

  // Unduh QRIS sebagai berkas gambar (Blob + object URL + <a download>), TANPA
  // berpindah halaman atau membuka tab. Sumber gambar:
  //  - data URL  -> didecode langsung di browser;
  //  - selain itu -> rute same-origin (href tombol) yang mengirim attachment
  //    tervalidasi. Tidak fetch langsung ke CDN karena CSP connect-src 'self'.
  // Hasilnya dicek benar-benar bertipe image/* sebelum disimpan; gagal -> pesan
  // ramah, tidak pernah ada fallback yang membuka URL gambar.
  var QR_ERROR = 'QRIS belum bisa diunduh. Coba lagi, atau tangkap layar kode QR di atas.';

  function dataUrlToBlob(src) {
    var m = /^data:([^;,]+)?(;base64)?,(.*)$/i.exec(src);
    if (!m) return null;
    var body = m[2] ? atob(decodeURIComponent(m[3])) : decodeURIComponent(m[3]);
    var bytes = new Uint8Array(body.length);
    for (var i = 0; i < body.length; i++) bytes[i] = body.charCodeAt(i);
    return new Blob([bytes], { type: m[1] || '' });
  }

  function saveBlob(blob, base) {
    var ext = (blob.type.split('/')[1] || 'png').split('+')[0].replace('jpeg', 'jpg');
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = base + '.' + ext;
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }

  function initQrDownload() {
    document.querySelectorAll('[data-role="qr-download"]').forEach(function (link) {
      var label = link.querySelector('[data-role="qr-download-label"]');
      var idleText = label ? label.textContent : '';
      var error = null;

      function setBusy(busy) {
        link.setAttribute('aria-busy', busy ? 'true' : 'false');
        link.style.pointerEvents = busy ? 'none' : '';
        if (label) label.textContent = busy ? 'Menyiapkan...' : idleText;
      }

      function showError(msg) {
        if (!error) {
          error = document.createElement('p');
          error.className = 'ag-pay-qr__error';
          error.setAttribute('role', 'alert');
          link.insertAdjacentElement('afterend', error);
        }
        error.textContent = msg || '';
        error.hidden = !msg;
      }

      link.addEventListener('click', function (e) {
        // Selalu dicegat: tidak ada navigasi bawaan <a> (yang bisa membuka halaman/
        // tab bila balasan bukan attachment). Klik ganda ditelan selama proses.
        e.preventDefault();
        if (link.getAttribute('aria-busy') === 'true') return;

        if (!window.fetch || !window.URL || !window.Blob) {
          showError(QR_ERROR);
          return;
        }

        var img = link.closest('.ag-pay-qr') && link.closest('.ag-pay-qr').querySelector('img');
        var src = img ? img.src : '';
        var base = (link.getAttribute('download') || 'QRIS').replace(/\.[a-z0-9]+$/i, '');

        setBusy(true);
        showError('');

        var blobPromise;
        try {
          blobPromise = /^data:/i.test(src)
            ? Promise.resolve(dataUrlToBlob(src))
            : fetch(link.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (res) {
                if (!res.ok) throw new Error('http ' + res.status);
                return res.blob();
              });
        } catch (err) {
          blobPromise = Promise.reject(err);
        }

        blobPromise
          .then(function (blob) {
            if (!blob || !blob.size || !/^image\/(png|jpe?g|webp|gif)$/i.test(blob.type)) {
              throw new Error('bukan gambar');
            }
            saveBlob(blob, base);
          })
          .catch(function () { showError(QR_ERROR); })
          .then(function () { setTimeout(function () { setBusy(false); }, 600); });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initQrDownload();
    var data = readJSON('payment-data');
    if (!data) return;

    initCountdown(data.expiresAt);
    initCopyButtons();
    initSecretToggles();
    initPolling(data.statusUrl, data.currentStatus, data.fulfillmentStatus, data.pollMaxMinutes);
  });
})();
