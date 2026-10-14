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

  /* Huruf kecil, tanda baca -> spasi ("By.U" -> "by u"). Sama dengan main.js. */
  function normalize(value) {
    return String(value || '').toLowerCase().replace(/[^a-z0-9À-ɏ]+/g, ' ').replace(/\s+/g, ' ').trim();
  }

  /* Nama + alias dari server (data-keywords, config/search_keywords.php). Semua kata
     kueri harus cocok; kata <=2 huruf ("ml", "ff") hanya cocok sebagai awal kata. */
  function matches(item, tokens, compact) {
    var name = normalize(item.getAttribute('data-name'));
    var keys = normalize((item.getAttribute('data-keywords') || '').replace(/\|/g, ' '));
    var haystack = ' ' + name + ' ' + keys + ' ';
    var ok = tokens.every(function (token) {
      return token.length <= 2 ? haystack.indexOf(' ' + token) !== -1 : haystack.indexOf(token) !== -1;
    });
    /* "freefire" -> "free fire" */
    return ok || (compact.length >= 4 && name.replace(/ /g, '').indexOf(compact) !== -1);
  }

  function apply() {
    var query = normalize(input.value);
    var tokens = query === '' ? [] : query.split(' ');
    var compact = query.replace(/ /g, '');
    var shown = 0;

    items.forEach(function (item) {
      var match = query === '' || matches(item, tokens, compact);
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
