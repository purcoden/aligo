/**
 * flash-sale.js — countdown + jeda sentuh untuk marquee Flash Sale beranda.
 *
 * Marquee itu sendiri murni CSS (public/assets/css/flash-sale.css). Berkas ini
 * hanya mengurus:
 *   1. Countdown global ke berakhirnya Flash Sale terdekat. Waktu dihitung dari
 *      epoch SERVER (data-server-now) ditambah waktu berjalan sejak halaman
 *      dimuat, bukan jam perangkat — jam HP yang meleset tidak membuat
 *      countdown salah. Epoch tidak bergantung zona waktu.
 *   2. Kartu yang periodenya habis disembunyikan; countdown pindah ke periode
 *      berikutnya; bila tak ada yang tersisa, seluruh section disembunyikan.
 *   3. Jeda marquee saat disentuh (hover/fokus sudah ditangani CSS).
 *
 * Ini hanya tampilan: harga & kuota yang berlaku selalu diputuskan server saat
 * checkout (OrderService::draft()).
 */
(function () {
  'use strict';

  var section = document.querySelector('[data-role="flash-sale"]');
  if (!section) return;

  var countdown = section.querySelector('[data-role="flash-countdown"]');
  var marquee = section.querySelector('[data-role="flash-marquee"]');
  var cards = Array.prototype.slice.call(section.querySelectorAll('[data-flash-end]'));
  var units = {
    d: countdown.querySelector('[data-unit="d"]'),
    h: countdown.querySelector('[data-unit="h"]'),
    m: countdown.querySelector('[data-unit="m"]'),
    s: countdown.querySelector('[data-unit="s"]'),
  };

  var serverNow = Number(section.getAttribute('data-server-now')) || Date.now();
  var loadedAt = performance.now();

  function now() {
    return serverNow + (performance.now() - loadedAt);
  }

  function pad(n) {
    return n < 10 ? '0' + n : String(n);
  }

  var timer = null;

  function tick() {
    var t = now();
    var nextEnd = Infinity;
    var anyVisible = false;

    cards.forEach(function (card) {
      var end = Number(card.getAttribute('data-flash-end'));
      if (end <= t) {
        card.hidden = true;
        return;
      }
      anyVisible = true;
      if (end < nextEnd) nextEnd = end;
    });

    if (!anyVisible) {
      section.hidden = true;
      clearInterval(timer);
      return;
    }

    var left = Math.max(0, Math.floor((nextEnd - t) / 1000));
    units.d.textContent = pad(Math.floor(left / 86400));
    units.h.textContent = pad(Math.floor((left % 86400) / 3600));
    units.m.textContent = pad(Math.floor((left % 3600) / 60));
    units.s.textContent = pad(left % 60);
  }

  timer = setInterval(tick, 1000);
  tick();

  // Sentuh: tahan marquee selama jari menempel, lanjut sebentar setelah dilepas.
  var resumeTimer = null;

  function hold() {
    clearTimeout(resumeTimer);
    marquee.classList.add('is-paused');
  }

  function release() {
    clearTimeout(resumeTimer);
    resumeTimer = setTimeout(function () {
      marquee.classList.remove('is-paused');
    }, 1500);
  }

  marquee.addEventListener('touchstart', hold, { passive: true });
  marquee.addEventListener('touchend', release, { passive: true });
  marquee.addEventListener('touchcancel', release, { passive: true });
})();
