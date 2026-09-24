/**
 * aligo-loading.js — sistem loading global storefront ALIGO.
 *
 * Satu lapisan UI untuk semua proses yang terasa lama: checkout, submit form,
 * unggah bukti, dan perpindahan halaman (blocking). Tidak ada spinner buatan sendiri di
 * tiap halaman — semuanya lewat window.AligoLoading.
 *
 * Aturan UX:
 *  - Proses cepat (< SHOW_DELAY) tidak menampilkan apa pun, jadi tidak berkedip.
 *  - Begitu tampil, minimal MIN_VISIBLE ms supaya tidak muncul-hilang sekejap.
 *  - Ada dua mode: `blocking` (kartu di tengah + menahan klik; untuk order,
 *    pembayaran, unggah) dan soft (pil kecil di bawah header, hanya untuk proses latar; tidak menutup
 *    CTA, WhatsApp, atau bottom navigation).
 *  - Gagal -> lapisan yang sama berubah jadi pesan error dengan tombol Tutup.
 *  - Hanya satu lapisan aktif; start() baru menggantikan yang lama, jadi tidak
 *    pernah ada loading ganda.
 *
 * API:
 *   var h = AligoLoading.start({ title, text, blocking, delay, slowText, slowAfter });
 *   h.update({ title, text });  h.done();  h.fail(pesan, { title, onRetry, retryLabel });
 *   AligoLoading.track(promise, opts)  // start + done/fail otomatis; opts.errorMessage = teks aman saat gagal
 *   AligoLoading.reset()               // dipanggil saat halaman dipulihkan dari bfcache
 *
 * Form (POST/GET) dan tautan internal ditangani otomatis. Kustomisasi lewat atribut:
 *   data-loading="off"         lewati form/tautan ini
 *   data-loading-title="..."   judul  |  data-loading-text="..."  teks kecil
 */
(function () {
  'use strict';

  if (window.AligoLoading) return;

  var SHOW_DELAY = 350;
  var MIN_VISIBLE = 500;
  var SLOW_AFTER = 12000;
  var FADE_MS = 200;
  var FORM_MAX_MS = 90000;
  var NAV_MAX_MS = 15000;
  var SOFT_ERROR_MS = 8000;

  var root = null;
  var els = {};
  var current = null;
  var hideTimer = null;
  var seq = 0;

  function build() {
    if (root) return;

    root = document.createElement('div');
    root.className = 'ag-load';
    root.hidden = true;
    root.innerHTML =
      '<div class="ag-load__bar" aria-hidden="true"></div>' +
      '<div class="ag-load__card" role="status" aria-live="polite" aria-atomic="true">' +
        '<span class="ag-load__icon" aria-hidden="true"></span>' +
        '<div class="ag-load__body">' +
          '<p class="ag-load__title"></p>' +
          '<p class="ag-load__text" hidden></p>' +
          '<div class="ag-load__actions" hidden>' +
            '<button type="button" class="ag-load__btn ag-load__btn--ghost" data-act="close">Tutup</button>' +
            '<button type="button" class="ag-load__btn" data-act="retry" hidden>Coba lagi</button>' +
          '</div>' +
        '</div>' +
      '</div>';
    document.body.appendChild(root);

    // Overlay blocking tidak boleh meneruskan scroll ke halaman di belakangnya.
    // preventDefault (bukan overflow:hidden di body) supaya tidak ada layout shift.
    ['wheel', 'touchmove'].forEach(function (type) {
      root.addEventListener(type, function (e) {
        if (root.classList.contains('is-blocking') && e.cancelable) e.preventDefault();
      }, { passive: false });
    });

    els.title = root.querySelector('.ag-load__title');
    els.text = root.querySelector('.ag-load__text');
    els.actions = root.querySelector('.ag-load__actions');
    els.close = root.querySelector('[data-act="close"]');
    els.retry = root.querySelector('[data-act="retry"]');

    els.close.addEventListener('click', function () { dismiss(); });
    els.retry.addEventListener('click', function () {
      var h = current;
      var retry = h && h.retry;
      dismiss();
      if (retry) retry();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && current && current.failed) dismiss();
    });
  }

  function clearTimers(h) {
    Object.keys(h.timers).forEach(function (k) { clearTimeout(h.timers[k]); });
    h.timers = {};
  }

  function release(h) {
    if (h.released) return;
    h.released = true;
    if (h.opts.onRelease) {
      try { h.opts.onRelease(); } catch (e) { /* jangan sampai menahan UI */ }
    }
  }

  function render(h) {
    build();
    var failed = !!h.failed;

    root.classList.toggle('is-blocking', !!h.opts.blocking);
    root.classList.toggle('is-soft', !h.opts.blocking);
    root.classList.toggle('is-error', failed);

    els.title.textContent = h.title || '';
    var text = h.text || '';
    els.text.textContent = text;
    els.text.hidden = !text;

    els.actions.hidden = !failed;
    els.retry.hidden = !(failed && h.retry);
    if (failed && h.retryLabel) els.retry.textContent = h.retryLabel;
  }

  function display(h) {
    if (h.ended && !h.failed) return;
    if (current !== h) return;

    build();
    clearTimeout(hideTimer);
    render(h);
    root.hidden = false;
    h.shown = true;
    h.shownAt = h.shownAt || Date.now();

    // Frame berikutnya supaya transisi masuk benar-benar berjalan.
    requestAnimationFrame(function () {
      if (current === h) root.classList.add('is-visible');
    });

    if (h.failed) {
      if (!h.opts.blocking) {
        h.timers.auto = setTimeout(dismiss, SOFT_ERROR_MS);
      } else {
        try { els.close.focus({ preventScroll: true }); } catch (e) { /* noop */ }
      }
    }
  }

  function hide(h) {
    if (current !== h) return;
    current = null;
    if (!root) return;
    root.classList.remove('is-visible');
    clearTimeout(hideTimer);
    hideTimer = setTimeout(function () {
      if (!current) root.hidden = true;
    }, FADE_MS);
  }

  function dismiss() {
    var h = current;
    if (!h) return;
    clearTimers(h);
    h.ended = true;
    release(h);
    hide(h);
    if (h.onClose) h.onClose();
  }

  function supersede(h) {
    clearTimers(h);
    h.ended = true;
    release(h);
  }

  function start(opts) {
    opts = opts || {};
    if (current) supersede(current);

    var h = {
      id: ++seq,
      opts: opts,
      title: opts.title || 'Memuat data...',
      text: opts.text || '',
      timers: {},
      shown: false,
      ended: false,
      failed: false,
    };
    current = h;

    h.timers.show = setTimeout(function () { display(h); }, opts.delay != null ? opts.delay : SHOW_DELAY);

    if (opts.slowText) {
      h.timers.slow = setTimeout(function () {
        if (h.ended) return;
        h.text = opts.slowText;
        if (h.shown && current === h) render(h);
      }, opts.slowAfter || SLOW_AFTER);
    }
    if (opts.maxMs) {
      h.timers.max = setTimeout(function () {
        if (!h.ended) api.fail(opts.maxText || 'Proses memakan waktu lebih lama dari biasanya. Periksa koneksi internet Anda, lalu coba lagi.');
      }, opts.maxMs);
    }

    var api = {
      update: function (next) {
        if (h.ended) return;
        next = next || {};
        if (next.title != null) h.title = next.title;
        if (next.text != null) h.text = next.text;
        if (h.shown && current === h) render(h);
      },
      done: function () {
        if (h.ended) return;
        h.ended = true;
        clearTimers(h);
        release(h);
        if (!h.shown) {
          if (current === h) current = null;
          return;
        }
        var wait = Math.max(0, MIN_VISIBLE - (Date.now() - h.shownAt));
        setTimeout(function () { hide(h); }, wait);
      },
      fail: function (message, o) {
        if (h.failed || (h.ended && current !== h)) return;
        o = o || {};
        clearTimers(h);
        h.ended = true;
        h.failed = true;
        h.title = o.title || 'Terjadi kendala';
        h.text = message || 'Terjadi kesalahan. Coba lagi sebentar lagi.';
        h.retry = o.onRetry || null;
        h.retryLabel = o.retryLabel || 'Coba lagi';
        h.onClose = o.onClose || null;
        release(h);
        display(h);
      },
    };

    if (opts.autoEndMs) h.timers.autoEnd = setTimeout(api.done, opts.autoEndMs);
    return api;
  }

  function reset() {
    if (!current) return;
    var h = current;
    clearTimers(h);
    h.ended = true;
    release(h);
    current = null;
    if (root) {
      root.classList.remove('is-visible');
      root.hidden = true;
    }
  }

  function track(promise, opts) {
    var h = start(opts);
    return Promise.resolve(promise).then(
      function (value) { h.done(); return value; },
      function (err) {
        if (opts && opts.silentError) h.done();
        // Pesan exception/jaringan mentah ("Failed to fetch", teks server) tidak
        // pernah ditampilkan; pemanggil menyediakan kalimat amannya lewat errorMessage.
        else h.fail(opts && opts.errorMessage);
        throw err;
      }
    );
  }

  /* ------------------------------------------------------------ form otomatis */

  function hasFile(form) {
    var inputs = form.querySelectorAll('input[type="file"]');
    for (var i = 0; i < inputs.length; i++) {
      if (inputs[i].files && inputs[i].files.length) return true;
    }
    return false;
  }

  function formCopy(form) {
    var title = form.getAttribute('data-loading-title');
    var text = form.getAttribute('data-loading-text');
    var method = (form.getAttribute('method') || 'get').toLowerCase();

    if (title) return { title: title, text: text || '' };
    if (hasFile(form)) return { title: 'Mengunggah berkas...', text: text || 'Mohon tunggu, jangan tutup halaman ini.' };
    if (method === 'get') return { title: 'Memuat data...', text: text || '' };
    return { title: 'Sedang memproses...', text: text || 'Mohon tunggu sebentar.' };
  }

  function lockForm(form) {
    var buttons = Array.prototype.slice.call(
      form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]')
    ).filter(function (b) { return !b.disabled; });

    // Ditunda satu tick: tombol submit yang disable-d di dalam event submit
    // ikut keluar dari data form (nama/nilainya hilang dari request).
    setTimeout(function () {
      buttons.forEach(function (b) {
        b.disabled = true;
        b.setAttribute('aria-busy', 'true');
      });
    }, 0);

    return function unlock() {
      form.removeAttribute('data-ag-busy');
      buttons.forEach(function (b) {
        b.disabled = false;
        b.removeAttribute('aria-busy');
      });
    };
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.tagName !== 'FORM') return;
    if (form.getAttribute('data-loading') === 'off') return;
    if ((form.getAttribute('target') || '').toLowerCase() === '_blank') return;
    if (form.getAttribute('method') === 'dialog') return;

    if (form.hasAttribute('data-ag-busy')) {
      e.preventDefault(); // klik ganda saat proses masih berjalan
      return;
    }
    // Validasi klien yang gagal sudah memanggil preventDefault() lebih dulu.
    if (e.defaultPrevented) return;

    form.setAttribute('data-ag-busy', '');
    var copy = formCopy(form);
    var unlock = lockForm(form);

    start({
      title: copy.title,
      text: copy.text,
      blocking: true, // POST = order/bayar/unggah; GET = pindah halaman. Keduanya membuat user menunggu.
      slowText: 'Masih diproses. Mohon tunggu dan jangan kirim ulang.',
      maxMs: FORM_MAX_MS,
      onRelease: unlock,
    });
  });

  /* ---------------------------------------------------------- tautan internal */

  document.addEventListener('click', function (e) {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;

    // Handler lain (menu, carousel, dsb.) bisa membatalkan navigasi setelah kita.
    setTimeout(function () {
      if (e.defaultPrevented || current) return;
      if (a.getAttribute('data-loading') === 'off' || a.hasAttribute('download')) return;
      var target = (a.getAttribute('target') || '').toLowerCase();
      if (target && target !== '_self') return;
      if (a.protocol !== 'http:' && a.protocol !== 'https:') return;
      if (a.origin !== window.location.origin) return;
      if (a.pathname === window.location.pathname && a.search === window.location.search) return;

      start({ title: 'Memuat halaman...', delay: 700, blocking: true, autoEndMs: NAV_MAX_MS });
    }, 0);
  });

  // Tombol "kembali" bisa memulihkan halaman dari bfcache dengan form/loading
  // yang masih terkunci.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    reset();
    document.querySelectorAll('form[data-ag-busy]').forEach(function (f) {
      f.removeAttribute('data-ag-busy');
      f.querySelectorAll('[aria-busy="true"]').forEach(function (b) {
        b.disabled = false;
        b.removeAttribute('aria-busy');
      });
    });
  });

  window.AligoLoading = { start: start, track: track, reset: reset };
})();
