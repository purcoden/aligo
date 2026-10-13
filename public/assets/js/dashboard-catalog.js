/* ALIGO — pencarian katalog di dashboard (/dashboard/order/{kategori}).
   Menyaring kartu yang sudah ada di halaman (<=~50 per kategori) di sisi klien;
   tidak ada request tambahan. Tanpa inline script (CSP script-src 'self'). */
(function () {
  'use strict';

  var input = document.querySelector('[data-role="catalog-search"]');
  if (!input) return;

  var items = Array.prototype.slice.call(document.querySelectorAll('[data-role="catalog-item"]'));
  var empty = document.querySelector('[data-role="catalog-empty"]');
  var popular = document.querySelector('[data-role="catalog-popular"]');

  function normalize(value) {
    return String(value || '').toLowerCase().replace(/\s+/g, ' ').trim();
  }

  function apply() {
    var query = normalize(input.value);
    var shown = 0;

    items.forEach(function (item) {
      var match = query === '' || normalize(item.getAttribute('data-name')).indexOf(query) !== -1;
      item.hidden = !match;
      if (match) shown += 1;
    });

    /* Bagian "Populer" disembunyikan selama mencari supaya hasil tidak ganda. */
    if (popular) popular.hidden = query !== '';
    if (empty) empty.hidden = shown !== 0;
  }

  input.addEventListener('input', apply);

  /* Enter di kolom pencarian tidak boleh mengirim form halaman lain. */
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') e.preventDefault();
  });
})();
