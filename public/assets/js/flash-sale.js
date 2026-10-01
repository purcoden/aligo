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
 *   4. Marquee: SATU PRODUK = SATU KARTU. Server menulis daftar asli sekali. Animasi
 *      tanpa putus hanya dinyalakan bila daftar asli LEBIH LEBAR dari area marquee; saat
 *      itu ditambahkan tepat satu salinan teknis (aria-hidden + inert) dan durasi
 *      disesuaikan dengan lebar. Bila semua kartu muat: diam, tanpa salinan, tanpa animasi.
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

  // ---- Marquee: salin hanya bila perlu -------------------------------------
  var track = marquee.querySelector('[data-role="flash-track"]');
  var half = marquee.querySelector('[data-role="flash-half"]');
  var PX_PER_SECOND = 45;
  var clone = null;

  function visibleCards() {
    return Array.prototype.filter.call(half.children, function (c) { return !c.hidden; });
  }

  function layoutMarquee() {
    if (clone) { clone.remove(); clone = null; }
    marquee.classList.remove('is-looping');
    marquee.style.removeProperty('--flash-duration');

    if (visibleCards().length === 0) return;

    // Lebar daftar asli saat diam (ada padding kiri; padding kanan = jarak ke salinan).
    var contentWidth = half.getBoundingClientRect().width;
    if (contentWidth <= marquee.clientWidth) return; // semua muat: diam, 1 produk = 1 kartu

    // Saat berjalan padding kiri dibuang. Animasi hanya bila SATU setengah itu sendiri lebih lebar
    // dari area: dengan begitu produk yang sama tidak pernah terlihat dua kali dalam satu layar
    // (produk di posisi p dan salinannya di p + lebar-setengah tidak muat dalam satu jendela).
    // Selisih sempit di antaranya dibiarkan diam dan bisa digeser (overflow-x di CSS).
    var loopWidth = contentWidth - (parseFloat(getComputedStyle(half).paddingLeft) || 0);
    if (loopWidth <= marquee.clientWidth) return;

    clone = half.cloneNode(true);
    clone.removeAttribute('data-role');
    clone.removeAttribute('aria-label');
    clone.setAttribute('aria-hidden', 'true');
    Array.prototype.forEach.call(clone.querySelectorAll('li'), function (li) {
      li.setAttribute('aria-hidden', 'true');
      li.setAttribute('inert', '');
    });
    Array.prototype.forEach.call(clone.querySelectorAll('a'), function (a) { a.setAttribute('tabindex', '-1'); });
    track.appendChild(clone);

    marquee.style.setProperty('--flash-duration', Math.max(20, Math.round(loopWidth / PX_PER_SECOND)) + 's');
    marquee.classList.add('is-looping');
  }

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(layoutMarquee, 150);
  });

  function tick() {
    var t = now();
    var nextEnd = Infinity;
    var anyVisible = false;

    var hiddenNow = false;

    cards.forEach(function (card) {
      var end = Number(card.getAttribute('data-flash-end'));
      if (end <= t) {
        if (!card.hidden) { card.hidden = true; hiddenNow = true; }
        return;
      }
      anyVisible = true;
      if (end < nextEnd) nextEnd = end;
    });

    if (hiddenNow) layoutMarquee(); // jumlah kartu berubah: hitung ulang perlu-tidaknya animasi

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

  // `cards` hanya kartu asli (salinan dibuat sesudahnya dan tidak ikut dihitung/ditandai).
  layoutMarquee();
  timer = setInterval(tick, 1000);
  tick();
  window.addEventListener('load', layoutMarquee); // lebar final setelah gambar/font dimuat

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
