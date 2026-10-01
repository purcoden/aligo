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
 *   3. Auto-scroll berbasis scrollLeft: jeda saat hover/sentuh/geser manual, lanjut dari
 *      posisi terakhir (tidak reset ke awal).
 *   4. Marquee: SATU PRODUK = SATU KARTU. Server menulis daftar asli sekali. Auto-scroll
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
  var stride = 0;   // lebar satu putaran; 0 = tidak berjalan
  var pos = 0;      // posisi gulir float (scrollLeft bisa dibulatkan browser)

  function visibleCards() {
    return Array.prototype.filter.call(half.children, function (c) { return !c.hidden; });
  }

  function layoutMarquee() {
    if (clone) { clone.remove(); clone = null; }
    marquee.classList.remove('is-looping');
    stride = 0;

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

    marquee.classList.add('is-looping');
    stride = clone.offsetLeft - half.offsetLeft; // jarak satu putaran penuh (lebar satu setengah)
    pos = marquee.scrollLeft = Math.min(pos, stride);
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

  // ---- Auto-scroll kanan -> kiri berbasis scrollLeft --------------------------
  // Konten bergerak ke kiri (scrollLeft bertambah). Pengguna bebas menggeser manual ke kedua arah;
  // saat itu auto-scroll berhenti, lalu lanjut dari posisi terakhir (tidak pernah reset ke awal).
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var RESUME_MS = 1000;
  var hovering = false;   // kursor mouse di atas marquee
  var holding = false;    // jari/mouse sedang menekan
  var focused = false;
  var idleTimer = null;
  var lastFrame = 0;
  var lastSet = -1;       // scrollLeft terakhir yang kita tulis sendiri (event scroll datang asinkron)

  function paused() {
    return hovering || holding || focused || idleTimer !== null || document.hidden;
  }

  function setScroll(x) {
    marquee.scrollLeft = x;
    lastSet = marquee.scrollLeft;
  }

  function frame(ts) {
    var dt = lastFrame ? Math.min(ts - lastFrame, 100) : 0;
    lastFrame = ts;
    if (stride && !reduceMotion && !paused()) {
      pos += PX_PER_SECOND * dt / 1000;
      if (pos >= stride) pos -= stride;
      setScroll(pos);
    }
    requestAnimationFrame(frame);
  }

  // Di titik awal tidak ada ruang untuk geser ke kanan; lompat ke salinan yang identik secara visual.
  function allowLeftward() {
    if (stride && marquee.scrollLeft < 1) { setScroll(stride); pos = stride; }
  }

  // Gulir manual (sentuh, roda, drag, keyboard): ambil posisi sebenarnya, jeda, lanjut setelah diam.
  function userMoved() {
    clearTimeout(idleTimer);
    idleTimer = setTimeout(function () { idleTimer = null; pos = marquee.scrollLeft; }, RESUME_MS);
  }

  marquee.addEventListener('scroll', function () {
    if (!stride || Math.abs(marquee.scrollLeft - lastSet) < 0.5) return;
    var x = marquee.scrollLeft;
    if (x >= stride) { x -= stride; setScroll(x); }
    pos = x;
    userMoved();
  }, { passive: true });

  marquee.addEventListener('wheel', function () {
    if (!stride) return;
    allowLeftward();
    pos = marquee.scrollLeft;
    userMoved();
  }, { passive: true });

  marquee.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') hovering = true; });
  marquee.addEventListener('pointerleave', function (e) {
    if (e.pointerType !== 'mouse') return;
    hovering = false;
    pos = marquee.scrollLeft;
  });

  // Sentuh: tahan selama jari menempel; momentum geser tetap memperpanjang jeda lewat event scroll.
  marquee.addEventListener('touchstart', function () {
    holding = true;
    clearTimeout(idleTimer);
    idleTimer = null;
    allowLeftward();
  }, { passive: true });
  function touchEnd() { holding = false; pos = marquee.scrollLeft; userMoved(); }
  marquee.addEventListener('touchend', touchEnd, { passive: true });
  marquee.addEventListener('touchcancel', touchEnd, { passive: true });

  // Drag dengan mouse (desktop). Klik sesudah drag ditelan agar tidak membuka produk.
  var drag = null;
  marquee.addEventListener('pointerdown', function (e) {
    if (e.pointerType !== 'mouse' || e.button !== 0) return;
    allowLeftward();
    drag = { x: e.clientX, left: marquee.scrollLeft, moved: false };
  });
  window.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var dx = e.clientX - drag.x;
    if (!drag.moved && Math.abs(dx) < 5) return;
    drag.moved = true;
    marquee.classList.add('is-dragging');
    marquee.scrollLeft = drag.left - dx;
  });
  window.addEventListener('pointerup', function () {
    if (!drag) return;
    var moved = drag.moved;
    drag = null;
    marquee.classList.remove('is-dragging');
    if (moved) {
      var swallow = function (ev) { ev.preventDefault(); ev.stopPropagation(); };
      marquee.addEventListener('click', swallow, { capture: true, once: true });
      setTimeout(function () { marquee.removeEventListener('click', swallow, true); }, 0);
    }
  });
  marquee.addEventListener('dragstart', function (e) { e.preventDefault(); });

  marquee.addEventListener('focusin', function (e) {
    // Hanya fokus keyboard yang menjeda; fokus akibat klik/drag mouse tidak boleh menahan selamanya.
    try { focused = e.target.matches(':focus-visible'); } catch (err) { focused = true; }
  });
  marquee.addEventListener('focusout', function () { focused = false; pos = marquee.scrollLeft; });

  requestAnimationFrame(frame);
})();
