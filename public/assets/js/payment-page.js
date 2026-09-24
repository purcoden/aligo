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
      btn.addEventListener('click', function () {
        var value = btn.getAttribute('data-copy') || '';
        var original = btn.textContent;

        function done(ok) {
          btn.textContent = ok ? 'Tersalin!' : 'Gagal menyalin';
          setTimeout(function () { btn.textContent = original; }, 1800);
        }

        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(value).then(function () { done(true); }, function () { done(false); });
          return;
        }

        var temp = document.createElement('textarea');
        temp.value = value;
        temp.style.position = 'fixed';
        temp.style.opacity = '0';
        document.body.appendChild(temp);
        temp.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(temp);
        done(ok);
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

  function initPolling(statusUrl, currentStatus) {
    if (!statusUrl) return;

    var pollable = ['unpaid', 'awaiting_verification'];
    if (pollable.indexOf(currentStatus) === -1) return;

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

    function tick() {
      timer = null;
      if (stopped || document.hidden || inFlight) return;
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
          if (data.payment_status !== currentStatus || data.expired) {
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

  // Unduh QR yang sedang tampil: ambil src dari <img> di kartu yang sama, jadikan
  // blob supaya atribut download berlaku juga untuk URL lintas-origin (mis. CDN).
  // Kalau fetch gagal, biarkan perilaku bawaan <a download> berjalan.
  function initQrDownload() {
    document.querySelectorAll('[data-role="qr-download"]').forEach(function (link) {
      link.addEventListener('click', function (e) {
        var img = link.closest('.ag-pay-qr') && link.closest('.ag-pay-qr').querySelector('img');
        var src = img ? (img.currentSrc || img.src) : link.href;
        if (!window.fetch || !window.URL || !src) return;

        e.preventDefault();
        fetch(src, { credentials: 'same-origin' })
          .then(function (res) {
            if (!res.ok) throw new Error('http ' + res.status);
            return res.blob();
          })
          .then(function (blob) {
            var ext = (blob.type.split('/')[1] || 'png').split('+')[0].replace('jpeg', 'jpg');
            var base = (link.getAttribute('download') || 'QRIS').replace(/\.[a-z0-9]+$/i, '');
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = base + '.' + ext;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
          })
          .catch(function () {
            window.open(src, '_blank', 'noopener');
          });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initQrDownload();
    var data = readJSON('payment-data');
    if (!data) return;

    initCountdown(data.expiresAt);
    initCopyButtons();
    initPolling(data.statusUrl, data.currentStatus);
  });
})();
