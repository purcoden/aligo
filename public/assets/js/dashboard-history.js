/* ALIGO — interaksi Riwayat Transaksi dashboard.
   - Jendela "Detail Pesanan" (<dialog>) diisi dari data-detail tombol baris.
     Memakai textContent (bukan innerHTML): nilai berasal dari data pelanggan/provider.
   - Salin tujuan ke clipboard.
   - Jumlah baris per halaman langsung diterapkan; legenda status bisa ditutup.
   Tanpa JS tombol Detail tetap tautan biasa ke halaman pesanan, dan pencarian
   tetap berjalan lewat tombol "Cari". Tanpa inline script (CSP script-src 'self'). */
(function () {
  'use strict';

  var dialog = document.querySelector('[data-role="trx-dialog"]');

  /* ---- Detail pesanan ---------------------------------------------------- */
  if (dialog && typeof dialog.showModal === 'function') {
    var rowsEl = dialog.querySelector('[data-role="trx-rows"]');
    var openLink = dialog.querySelector('[data-role="trx-open"]');
    var payLink = dialog.querySelector('[data-role="trx-pay"]');
    var lastTrigger = null;

    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-role="trx-detail"]');
      if (!btn) return;

      var rows;
      try {
        rows = JSON.parse(btn.getAttribute('data-detail') || '[]');
      } catch (err) {
        return; /* data rusak: biarkan tautan biasa ke halaman pesanan */
      }

      e.preventDefault();
      lastTrigger = btn;

      rowsEl.replaceChildren();
      rows.forEach(function (pair) {
        var tr = document.createElement('tr');
        var th = document.createElement('th');
        var td = document.createElement('td');
        th.scope = 'row';
        th.textContent = pair[0];
        td.textContent = pair[1];
        tr.appendChild(th);
        tr.appendChild(td);
        rowsEl.appendChild(tr);
      });

      var url = btn.getAttribute('data-url') || '#';
      openLink.setAttribute('href', url);
      payLink.setAttribute('href', url);
      payLink.hidden = btn.getAttribute('data-pay') !== '1';

      dialog.showModal();
    });

    if (!dialog.hasAttribute('closedby')) {
      dialog.setAttribute('closedby', 'any');
    }

    dialog.addEventListener('click', function (e) {
      /* Fallback untuk browser tanpa closedby="any" (mis. Safari) */
      if (!('closedBy' in HTMLDialogElement.prototype) && e.target === dialog) dialog.close();
      if (e.target.closest('[data-role="trx-close"]')) dialog.close();
    });

    dialog.addEventListener('close', function () {
      if (lastTrigger && document.contains(lastTrigger)) lastTrigger.focus();
    });

    var printBtn = dialog.querySelector('[data-role="trx-print"]');
    if (printBtn) {
      printBtn.addEventListener('click', function () {
        document.body.classList.add('ag-printing-detail');
        window.print();
        document.body.classList.remove('ag-printing-detail');
      });
    }
  }

  /* ---- Salin tujuan ------------------------------------------------------- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-role="copy-target"]');
    if (!btn) return;

    var text = btn.getAttribute('data-copy') || '';

    function done() {
      btn.classList.add('is-copied');
      btn.setAttribute('title', 'Tersalin');
      setTimeout(function () {
        btn.classList.remove('is-copied');
        btn.setAttribute('title', 'Salin');
      }, 1500);
    }

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () {});
    } else {
      var input = btn.parentNode.querySelector('input');
      if (input) {
        input.select();
        try { document.execCommand('copy'); done(); } catch (err) { /* abaikan */ }
      }
    }
  });

  /* ---- Baris per halaman langsung diterapkan ------------------------------ */
  var per = document.querySelector('[data-role="history-per-page"]');
  if (per && per.form) {
    per.addEventListener('change', function () { per.form.submit(); });
  }

  /* ---- Legenda status dapat ditutup (diingat selama sesi tab) -------------- */
  var legend = document.querySelector('[data-role="status-legend"]');
  if (legend) {
    var key = 'ag-history-legend-closed';
    var closed = false;
    try { closed = window.sessionStorage.getItem(key) === '1'; } catch (err) { /* abaikan */ }
    legend.hidden = closed;

    var close = legend.querySelector('[data-role="status-legend-close"]');
    if (close) {
      close.addEventListener('click', function () {
        legend.hidden = true;
        try { window.sessionStorage.setItem(key, '1'); } catch (err) { /* abaikan */ }
      });
    }
  }
})();
