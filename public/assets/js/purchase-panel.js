/**
 * purchase-panel.js — panel pembelian di halaman produk storefront.
 *
 * PENTING: berkas ini BUKAN salinan versi statis (aligo-static). Versi statis
 * hanya demo — ia membaca payment-groups.json, punya step "Pilih Pembayaran"
 * palsu dan "Kode Promo" palsu, lalu berhenti di showToast('Fitur pembayaran
 * belum tersedia.'). Yang di bawah ini terhubung ke backend:
 *
 *   - cek ID/nickname     -> POST {detail.nicknameUrl}   (throttle:30,1)
 *   - checkout            -> POST {detail.checkoutUrl}   (throttle:20,1)
 *   - pembayaran          -> redirect ke halaman /pembayaran/{reference} milik
 *                            sendiri (lihat App\Http\Controllers\Store\
 *                            PaymentController) — BUKAN Midtrans Snap.
 *
 * ADA step "Pilih Pembayaran" (STEP_PAYMENT) — dan ini SUNGGUHAN, beda dari
 * versi statis: kanal (VA/cstore/QRIS/e-wallet/transfer manual) harus dipilih
 * DI SINI, sebelum checkout, karena tiap grup kanal punya minimal transaksi
 * dan biaya layanan sendiri (lihat detail.paymentChannels, dikirim dari
 * App\Support\PaymentChannelCatalog) yang menentukan gross_amount yang
 * ditagihkan — beda dari Snap lama yang membiarkan pelanggan pilih kanal
 * SETELAH tagihan terbit. Fee yang dihitung di sini (estimateFee()) MURNI
 * untuk tampilan; App\Services\Midtrans\PaymentService::quote() menghitung
 * ulang secara otoritatif di server saat checkout.
 *
 * Tidak ada step promo: backend belum punya modul voucher, dan input yang
 * selalu menolak kode lebih buruk daripada tidak ada input sama sekali.
 *
 * Cek ID OTOMATIS — tidak ada tombol "Cek ID". Begitu ID (dan Server, bila
 * ada) terisi lengkap, permintaan dikirim sendiri setelah jeda singkat
 * (debounce, lihat DEBOUNCE_CHECK_MS) supaya tidak menembak API di setiap
 * ketukan tombol. Berlaku untuk semua layanan yang providernya mendukung cek
 * ID (detail.nicknameUrl terisi) — bukan hanya game tertentu.
 *
 * Filter nominal berdasarkan RENTANG HARGA — beberapa katalog (Mobile
 * Legends dkk) punya ratusan nominal sekaligus (lihat NOMINAL_FILTER_
 * THRESHOLD). Di atas ambang itu, sebuah baris chip rentang harga muncul di
 * atas grid nominal, dihitung dari sebaran harga milik kategori itu sendiri
 * — bukan angka tetap yang sama untuk semua kategori, dan bukan dikelompokkan
 * dari kode provider (kode seperti "MLBR"/"MLPH"/"FFMAX" adalah nama pool
 * internal provider, bukan sesuatu yang berarti bagi pelanggan).
 *
 * Semua angka yang menentukan uang (harga, batas jumlah, layanan yang boleh
 * dipesan, biaya layanan) datang dari #product-data — dirender server. Nilai
 * di state klien hanya untuk tampilan; server memvalidasi ulang seluruhnya di
 * CheckoutController + PaymentService.
 *
 * Kontrak DOM (lihat store/product.blade.php):
 *   [data-js="purchase-panel"]                    root
 *   #product-data                                 payload JSON dari server
 *   pp-toast / pp-toast-text                      toast 3 detik
 *   pp-tabs, pp-tab-transaksi, pp-tab-keterangan  tab mobile
 *   pp-transaksi-col, pp-keterangan-col, pp-sidebar
 *   pp-account-step, pp-nominal-step, pp-quantity-step, pp-payment-step, pp-contact-step
 *   pp-order-summary, pp-order-button
 */
(function () {
  'use strict';

  // Ikon mata uang di baris harga nominal. TIDAK ADA fallback universal:
  // ikon hanya dipasang bila nama nominal jelas menyebut mata uang yang
  // aset ikonnya memang sudah tersedia di /assets/images/general/. Currency
  // asing/tak dikenal, langganan (Netflix/Spotify), pulsa, dan social =>
  // harga tampil polos tanpa ikon. Cocokkan dari NAMA NOMINAL, bukan nama
  // game/kategori. Urutan penting: aturan spesifik didahulukan, "diamond"
  // paling akhir supaya mata uang lain tidak keburu tertangkap.
  var NOMINAL_ICON_BASE = '/assets/images/general/';
  var NOMINAL_ICON_RULES = [
    { re: /\bb[-\s]?chip\b/i,            file: 'honkai-impact-3-bchip-icon.webp' },
    { re: /nyan\s*berr(?:y|ies)/i,       file: 'ragnarok-origin-nyan-berry-icon.webp' },
    { re: /\bfc\s*points?\b/i,           file: 'fc-mobile-points-icon.png' },
    { re: /member\w*\s*mingguan/i,       file: 'member-mingguan-icon.webp' },
    { re: /member\w*\s*bulanan/i,        file: 'member-bulanan-icon.webp' },
    { re: /\bcand(?:y|ies)\b/i,          file: 'sausage-man-candies-icon.webp' },
    { re: /\brub(?:y|ies)\b/i,           file: 'metal-slug-ruby-icon.webp' },
    { re: /\bUC\b/i,                     file: 'uc-icon.webp' },
    { re: /\bCP\b/i,                     file: 'codm-cp-icon.webp' },
    { re: /\bNC\b/i,                     file: 'pubg-new-state-nc-icon.webp' },
    { re: /\bVP\b|valorant\s*point|\bvalorant\b/i, file: 'valorant-points-icon.webp' },
    // Batas kata di depan saja (bukan di belakang) supaya salah ketik data
    // provider seperti "14 Diamondss" tetap tertangkap; "diamond" adalah kata
    // yang cukup khas sehingga tidak perlu batas di belakang.
    { re: /\bdiamonds?/i,                file: 'diamond-icon.png' },
  ];
  var DEBOUNCE_CHECK_MS = 600;
  // Filter rentang harga baru ditampilkan kalau satu grup nominal punya lebih
  // dari ini banyak item — grup kecil (Free Fire, PLN, dst) tidak perlu
  // difilter sama sekali.
  var NOMINAL_FILTER_THRESHOLD = 24;

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatIDR(value) {
    return new Intl.NumberFormat('id-ID').format(value);
  }

  /**
   * <img> ikon mata uang untuk baris harga sebuah nominal, atau '' bila nama
   * nominal tidak cocok dengan mata uang yang aset ikonnya tersedia. Sengaja
   * tanpa fallback diamond — lihat NOMINAL_ICON_RULES.
   *
   * Hanya katalog `game` yang punya mata uang in-game. Pulsa/paket data
   * (prepaid) dan followers/likes (social) tidak pernah berikon — sekaligus
   * mencegah salah tangkap seperti paket TV "... Paket Diamond ...".
   */
  function nominalIconHtml(name, kind) {
    if (kind !== 'game') {
      return '';
    }
    var text = String(name == null ? '' : name);
    for (var i = 0; i < NOMINAL_ICON_RULES.length; i++) {
      if (NOMINAL_ICON_RULES[i].re.test(text)) {
        return '<img src="' + NOMINAL_ICON_BASE + NOMINAL_ICON_RULES[i].file +
          '" alt="" class="pp-nominal-btn__icon"> ';
      }
    }
    return '';
  }

  /** "4811111111111114" -> "•••• •••• •••• 1114" — dipakai HANYA untuk
   *  ringkasan tampilan setelah kartu disimpan, tidak pernah dikirim ke
   *  server dalam bentuk apa pun (state.card cuma hidup di tab browser ini). */
  function maskCardNumber(number) {
    var digits = String(number || '').replace(/\D/g, '');
    var last4 = digits.slice(-4);
    return '•••• •••• •••• ' + (last4 || '----');
  }

  /** "4811111111111114" -> "4811 1111 1111 1114" — kosmetik saat mengetik. */
  function formatCardNumberInput(value) {
    return String(value || '').replace(/\D/g, '').slice(0, 19).replace(/(.{4})/g, '$1 ').trim();
  }

  function readJSON(id) {
    var el = document.getElementById(id);
    if (!el) return null;
    try {
      return JSON.parse(el.textContent || 'null');
    } catch (e) {
      console.error('purchase-panel: gagal membaca #' + id, e);
      return null;
    }
  }

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  /**
   * Membaca body respons Laravel apa pun status-nya. 422 dari validasi punya
   * bentuk {message, errors:{field:[...]}}; pesan di errors lebih spesifik
   * daripada "The given data was invalid", jadi itu yang dipakai.
   */
  function postJSON(url, payload) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
      },
      body: JSON.stringify(payload),
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (body) {
        if (response.ok) return body;

        var message = body.message || 'Terjadi kesalahan. Coba lagi sebentar lagi.';
        if (body.errors) {
          var first = Object.keys(body.errors)[0];
          if (first && body.errors[first] && body.errors[first][0]) {
            message = body.errors[first][0];
          }
        }
        var error = new Error(message);
        error.status = response.status;
        throw error;
      });
    });
  }

  function initPurchasePanel(root) {
    var detail = readJSON('product-data');
    if (!detail) {
      console.error('purchase-panel: #product-data tidak ada / tidak valid.');
      return;
    }

    var customer = detail.customer || null;
    var quantityRules = detail.quantity || { enabled: false, min: 1, max: null };
    var paymentChannels = detail.paymentChannels || {};

    var state = {
      target: '',
      zone: '',
      selectedNominal: null,
      quantity: quantityRules.min || 1,
      name: customer ? customer.name || '' : '',
      email: customer ? customer.email || '' : '',
      phone: customer ? customer.phone || '' : '',
      idVerified: false,
      nickname: null,
      checking: false,
      recheckPending: false,
      submitting: false,
      activeTab: 'transaksi',
      priceFilterKey: null,
      paymentGroup: null,
      paymentMethod: null,
      manualAccountId: null,
      card: { number: '', expMonth: '', expYear: '', cvv: '' },
    };

    var hasZoneField = Boolean(detail.zoneLabel);
    var zoneOptions = Array.isArray(detail.zoneOptions) ? detail.zoneOptions : [];
    var canCheckId = Boolean(detail.nicknameUrl);
    var requireCheck = Boolean(detail.requireCheck) && canCheckId;

    // Produk kode/voucher: tidak ada kolom Data Tujuan. Provider tetap butuh
    // data_no non-kosong -> backend mengisinya dari nomor HP pelanggan
    // (lihat OrderService::resolveTarget). Untuk pelanggan yang sudah login,
    // di-prefill di sini supaya lock/dedup checkout tetap stabil.
    var noTarget = Boolean(detail.noTarget);
    if (noTarget) {
      state.target = state.target || (customer && customer.phone) || '';
    }

    var toastTimer = null;

    var toastEl = root.querySelector('[data-role="pp-toast"]');
    var toastTextEl = root.querySelector('[data-role="pp-toast-text"]');
    var paymentStepEl = root.querySelector('[data-role="pp-payment-step"]');
    var tabTransaksiBtn = root.querySelector('[data-role="pp-tab-transaksi"]');
    var tabKeteranganBtn = root.querySelector('[data-role="pp-tab-keterangan"]');
    var transaksiCol = root.querySelector('[data-role="pp-transaksi-col"]');
    var keteranganCol = root.querySelector('[data-role="pp-keterangan-col"]');
    var sidebarEl = root.querySelector('[data-role="pp-sidebar"]');
    var accountStepEl = root.querySelector('[data-role="pp-account-step"]');
    var nominalStepEl = root.querySelector('[data-role="pp-nominal-step"]');
    var quantityStepEl = root.querySelector('[data-role="pp-quantity-step"]');
    var contactStepEl = root.querySelector('[data-role="pp-contact-step"]');
    var orderSummaryEl = root.querySelector('[data-role="pp-order-summary"]');
    var orderButtonEl = root.querySelector('[data-role="pp-order-button"]');
    var orderButtonLabelEl = root.querySelector('[data-role="pp-order-button-label"]');
    var ctaEl = root.querySelector('[data-role="pp-cta"]');
    var ctaSummaryEl = root.querySelector('[data-role="pp-cta-summary"]');

    // Modal kartu kredit hidup DI LUAR root (lihat product.blade.php —
    // ditaruh sekali secara statis, bukan dirender ulang oleh
    // renderPaymentStep()) supaya listener-nya cukup dipasang sekali di boot(),
    // tidak dobel setiap kali step pembayaran digambar ulang.
    var ccModalEl = document.querySelector('[data-role="pp-cc-modal"]');
    var ccModalErrorEl = ccModalEl ? ccModalEl.querySelector('[data-role="pp-cc-modal-error"]') : null;
    var ccNumberInput = ccModalEl ? ccModalEl.querySelector('[data-role="cc-number-modal"]') : null;
    var ccExpMonthInput = ccModalEl ? ccModalEl.querySelector('[data-role="cc-exp-month-modal"]') : null;
    var ccExpYearInput = ccModalEl ? ccModalEl.querySelector('[data-role="cc-exp-year-modal"]') : null;
    var ccCvvInput = ccModalEl ? ccModalEl.querySelector('[data-role="cc-cvv-modal"]') : null;

    // Modal generik pilih sub-metode (bank VA/gerai/e-wallet/rekening manual)
    // — sama seperti ccModalEl, statis di luar root, listener dipasang sekali.
    var methodModalEl = document.querySelector('[data-role="pp-method-modal"]');
    var methodModalTitleEl = methodModalEl ? methodModalEl.querySelector('[data-role="pp-method-modal-title"]') : null;
    var methodModalListEl = methodModalEl ? methodModalEl.querySelector('[data-role="pp-method-modal-list"]') : null;

    /* ---------------------------------------------------------------- toast */

    function showToast(message) {
      if (toastTextEl) toastTextEl.textContent = message;
      if (toastEl) toastEl.hidden = false;
      if (toastTimer) clearTimeout(toastTimer);
      toastTimer = setTimeout(function () {
        if (toastEl) toastEl.hidden = true;
      }, 3500);
    }

    /* ------------------------------------------------------- derived state */

    function accountMissing() {
      return (!noTarget && !state.target.trim()) || (hasZoneField && !state.zone.trim());
    }

    /** Nominal & metode pembayaran ditampilkan langsung tanpa menunggu data
     *  akun/ID — pelanggan bisa lihat harga & cara bayar lebih dulu. ID tetap
     *  auto-dicek begitu diisi (lihat onAccountFieldChanged/checkId), dan
     *  untuk provider yang mewajibkannya (requireCheck) verifikasi baru
     *  ditegakkan sebagai syarat submit di validateBeforeOrder() — bukan
     *  syarat untuk sekadar melihat pilihan. */
    function nominalLocked() {
      return false;
    }

    function total() {
      return state.selectedNominal ? state.selectedNominal.price * state.quantity : 0;
    }

    /**
     * Estimasi biaya layanan untuk satu grup kanal pada total() saat ini —
     * MURNI untuk tampilan (lihat catatan besar di kepala berkas ini).
     * group tanpa 'fee_type' (mis. belum ada di paymentChannels) -> 0.
     */
    function estimateFee(group) {
      var rule = paymentChannels[group];
      if (!rule) return 0;
      if (rule.fee_type === 'percent') return Math.ceil(total() * (rule.fee_value / 100));
      return rule.fee_value || 0;
    }

    function grandTotal() {
      return state.paymentGroup ? total() + estimateFee(state.paymentGroup) : total();
    }

    function quantityBounds() {
      var item = state.selectedNominal;
      var min = Math.max(1, quantityRules.min || 1);
      var max = quantityRules.max || null;

      // Batas per layanan (meta.min/meta.max milik VIP Reseller) menang atas
      // batas global: itu yang benar-benar ditolak provider.
      if (item) {
        if (item.min != null) min = Math.max(min, item.min);
        if (item.max != null) max = max == null ? item.max : Math.min(max, item.max);
      }
      return { min: min, max: max };
    }

    function clampQuantity(value) {
      var bounds = quantityBounds();
      var next = Number(value) || bounds.min;
      next = Math.max(bounds.min, next);
      if (bounds.max != null) next = Math.min(bounds.max, next);
      return next;
    }

    // Nomor step TETAP, dihitung sekali di sini dari step mana saja yang
    // sungguhan ada untuk kategori ini — bukan dihitung ulang tiap render.
    // Sebelumnya stepHeaderHtml() menaikkan sendiri sebuah counter bersama
    // setiap kali dipanggil, dan karena renderNominalStep() dipanggil ulang
    // di banyak tempat (tiap ketukan ID, tiap klik chip filter harga, tiap
    // pilih nominal), angkanya terus naik alih-alih tetap "2" — itu sebabnya
    // nomornya bisa menunjukkan "12" padahal step-nya cuma ada empat.
    var STEP_ACCOUNT = 1;
    var STEP_NOMINAL = 2;
    var STEP_QUANTITY = quantityRules.enabled ? 3 : null;
    var STEP_PAYMENT = quantityRules.enabled ? 4 : 3;
    var STEP_CONTACT = STEP_PAYMENT + 1;

    function stepHeaderHtml(number, title) {
      return (
        '<div class="pp-step__header">' +
        '<div class="pp-step__number">' + number + '</div>' +
        '<h2 class="pp-step__title">' + escapeHtml(title) + '</h2>' +
        '</div>'
      );
    }

    /* -------------------------------------------------- step: data akun */

    var COMBO_CHEVRON =
      '<svg class="pp-combo__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<path d="m6 9 6 6 6-6"/></svg>';

    function zoneFieldHtml() {
      if (!hasZoneField) return '';

      var label = '<span id="ppZoneLabel" class="pp-field__label">' + escapeHtml(detail.zoneLabel) + '</span>';

      // Daftar Server/Region -> custom listbox. Native <select> membuat teks
      // <option> tak terbaca di tema gelap Chrome; listbox ini bertema, tetap
      // aksesibel (role=combobox/listbox/option, aria-expanded/selected,
      // navigasi keyboard panah/Enter/Esc).
      if (zoneOptions.length) {
        var placeholder = detail.zonePlaceholder || ('Pilih ' + detail.zoneLabel);
        var opts = zoneOptions.map(function (opt, i) {
          return '<li class="pp-combo__opt" role="option" id="ppZoneOpt-' + i + '" ' +
            'data-value="' + escapeHtml(opt.value) + '" aria-selected="false">' +
            escapeHtml(opt.label) + '</li>';
        }).join('');

        return '<div>' + label +
          '<div class="pp-combo" data-role="pp-zone-combo">' +
          '<button type="button" class="pp-input pp-combo__btn" data-role="pp-zone-btn" ' +
          'role="combobox" aria-haspopup="listbox" aria-expanded="false" ' +
          'aria-labelledby="ppZoneLabel" aria-controls="ppZoneList">' +
          '<span class="pp-combo__value" data-role="pp-zone-value" data-placeholder="' +
          escapeHtml(placeholder) + '">' + escapeHtml(placeholder) + '</span>' + COMBO_CHEVRON +
          '</button>' +
          '<ul id="ppZoneList" class="pp-combo__list" role="listbox" aria-labelledby="ppZoneLabel" ' +
          'data-role="pp-zone-list" hidden>' + opts + '</ul>' +
          '</div></div>';
      }

      // Mobile Legends dkk: zone-nya nomor unik tiap akun, bukan daftar tetap.
      // Server/Region berupa teks (mis. Tarisland) memakai keyboard biasa.
      var zonePlaceholder = detail.zonePlaceholder || ('Masukkan ' + detail.zoneLabel);
      var zoneInputmode = detail.zoneNumeric === false ? '' : ' inputmode="numeric"';
      return '<div>' +
        '<label for="ppZone" class="pp-field__label">' + escapeHtml(detail.zoneLabel) + '</label>' +
        '<input id="ppZone" type="text" data-role="pp-zone" class="pp-input" placeholder="' +
        escapeHtml(zonePlaceholder) + '"' + zoneInputmode + ' autocomplete="off"></div>';
    }

    /**
     * Custom listbox Server/Region — pola "select-only combobox" (WAI-ARIA 1.2):
     * tombol role=combobox + popup role=listbox, virtual focus via
     * aria-activedescendant, navigasi panah/Home/End/Enter/Esc. Menulis
     * langsung ke state.zone.
     *
     * Popup memakai position:fixed dan diposisikan lewat JS dari kotak tombol.
     * Alasan: `.pp-step` punya `overflow:hidden` (sudut membulat) dan storefront
     * meng-`clip` overflow-x global — popup absolute akan terpotong, terutama di
     * mobile. position:fixed lolos dari klip itu karena tak ada ancestor yang
     * jadi containing block (tidak ada transform/filter/contain di jalurnya).
     * positionList() mengunci lebar & sisi di dalam viewport (tak pernah keluar
     * layar) dan membalik ke atas bila ruang bawah kurang.
     */
    function wireZoneCombo(scope) {
      var combo = scope.querySelector('[data-role="pp-zone-combo"]');
      if (!combo) return;

      var btn = combo.querySelector('[data-role="pp-zone-btn"]');
      var list = combo.querySelector('[data-role="pp-zone-list"]');
      var valueEl = combo.querySelector('[data-role="pp-zone-value"]');
      var opts = Array.prototype.slice.call(list.querySelectorAll('[role="option"]'));
      var activeIndex = -1;
      var EDGE_GAP = 12;   // jarak aman minimum dari tepi layar (px)

      function isOpen() { return !list.hidden; }

      function setActive(i) {
        activeIndex = i;
        opts.forEach(function (o, idx) { o.classList.toggle('is-active', idx === i); });
        btn.setAttribute('aria-activedescendant', i >= 0 ? opts[i].id : '');
        if (i >= 0) opts[i].scrollIntoView({ block: 'nearest' });
      }

      /* Hitung ulang top/left/width/max-height popup dari kotak tombol. */
      function positionList() {
        var r = btn.getBoundingClientRect();
        var vw = document.documentElement.clientWidth;
        var vh = window.innerHeight;

        var width = Math.min(r.width, vw - EDGE_GAP * 2);
        var left = Math.min(Math.max(r.left, EDGE_GAP), vw - width - EDGE_GAP);

        var spaceBelow = vh - r.bottom - EDGE_GAP;
        var spaceAbove = r.top - EDGE_GAP;

        // Ukur tinggi natural popup (termasuk border, box-sizing default UA di
        // sini border-box via reset) tanpa batas, lalu terapkan.
        list.style.width = width + 'px';
        list.style.left = left + 'px';
        list.style.maxHeight = 'none';
        var contentH = Math.ceil(list.getBoundingClientRect().height);

        var openUp = spaceBelow < Math.min(contentH, 220) && spaceAbove > spaceBelow;
        var avail = openUp ? spaceAbove : spaceBelow;
        var h = Math.max(Math.min(contentH, avail), 96);

        list.style.maxHeight = h + 'px';
        list.style.top = (openUp ? Math.max(EDGE_GAP, r.top - 6 - h) : r.bottom + 6) + 'px';
      }

      /* Scroll/resize saat popup terbuka: ikuti tombol; tutup bila tombol keluar
         viewport. Dilepas sendiri bila panel sudah dirender ulang. */
      function onViewportChange() {
        if (!btn.isConnected) {
          window.removeEventListener('scroll', onViewportChange, true);
          window.removeEventListener('resize', onViewportChange);
          return;
        }
        if (!isOpen()) return;
        var r = btn.getBoundingClientRect();
        if (r.bottom <= 0 || r.top >= window.innerHeight) { close(false); return; }
        positionList();
      }

      function open() {
        if (isOpen()) return;
        list.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        combo.classList.add('is-open');
        positionList();
        var sel = 0;
        opts.forEach(function (o, i) { if (o.getAttribute('aria-selected') === 'true') sel = i; });
        setActive(sel);
        document.addEventListener('pointerdown', onDocDown, true);
        window.addEventListener('scroll', onViewportChange, true);
        window.addEventListener('resize', onViewportChange);
      }

      function close(focusBtn) {
        if (!isOpen()) return;
        list.hidden = true;
        btn.setAttribute('aria-expanded', 'false');
        btn.setAttribute('aria-activedescendant', '');
        combo.classList.remove('is-open');
        activeIndex = -1;
        document.removeEventListener('pointerdown', onDocDown, true);
        window.removeEventListener('scroll', onViewportChange, true);
        window.removeEventListener('resize', onViewportChange);
        if (focusBtn) btn.focus();
      }

      function choose(opt) {
        opts.forEach(function (o) { o.setAttribute('aria-selected', String(o === opt)); });
        valueEl.textContent = opt.textContent;
        valueEl.classList.remove('is-placeholder');
        if (state.zone !== opt.dataset.value) {
          state.zone = opt.dataset.value;
          onAccountFieldChanged();
        }
        close(true);
      }

      function onDocDown(e) { if (!combo.contains(e.target)) close(false); }

      btn.addEventListener('click', function () { isOpen() ? close(false) : open(); });

      // Semua keyboard di tombol (elemen yang menerima fokus).
      btn.addEventListener('keydown', function (e) {
        var k = e.key;
        if (!isOpen()) {
          if (k === 'ArrowDown' || k === 'ArrowUp' || k === 'Enter' || k === ' ') { e.preventDefault(); open(); }
          return;
        }
        if (k === 'Escape') { e.preventDefault(); close(true); }
        else if (k === 'Tab') { close(false); }
        else if (k === 'Enter' || k === ' ') { e.preventDefault(); if (activeIndex >= 0) choose(opts[activeIndex]); }
        else if (k === 'ArrowDown') { e.preventDefault(); setActive(Math.min(opts.length - 1, activeIndex + 1)); }
        else if (k === 'ArrowUp') { e.preventDefault(); setActive(Math.max(0, activeIndex - 1)); }
        else if (k === 'Home') { e.preventDefault(); setActive(0); }
        else if (k === 'End') { e.preventDefault(); setActive(opts.length - 1); }
      });

      opts.forEach(function (opt) {
        opt.addEventListener('click', function () { choose(opt); });
        opt.addEventListener('mousemove', function () { setActive(opts.indexOf(opt)); });
      });

      // Refleksikan nilai yang sudah ada (mis. render ulang panel).
      var current = null;
      opts.forEach(function (o) { if (o.dataset.value === state.zone) current = o; });
      if (current) {
        current.setAttribute('aria-selected', 'true');
        valueEl.textContent = current.textContent;
      } else {
        valueEl.classList.add('is-placeholder');
      }
    }

    function renderAccountStep() {
      // Tidak ada tombol "Cek ID": begitu ID (+ Server, bila ada) terisi
      // lengkap, checkIdDebounced() menembak sendiri (lihat pemasangan event
      // di bawah). Baris status ada di markup dari awal tapi kosong/hidden —
      // hanya terisi setelah cek yang sungguhan selesai, tidak pernah
      // menampilkan info sebelum ada hasil.
      var statusHtml = canCheckId
        ? '<p class="pp-check-id__status" data-role="pp-check-id-status" hidden></p>'
        : '';

      // Voucher/kode: tidak ada field yang perlu diisi, hanya keterangan.
      var fieldsHtml = noTarget
        ? '<p class="pp-hint">' + escapeHtml(detail.idTooltip
            || 'Kode dikirim otomatis ke Riwayat Pesanan dan email setelah pembayaran dikonfirmasi.') + '</p>'
        : '<div class="pp-field-grid">' +
            '<div>' +
            '<label for="ppTarget" class="pp-field__label">' + escapeHtml(detail.idLabel) + '</label>' +
            '<input id="ppTarget" type="text" data-role="pp-target" class="pp-input" autocomplete="off" placeholder="' +
            escapeHtml(detail.idPlaceholder || 'Masukkan ' + detail.idLabel) + '">' +
            (detail.idTooltip ? '<p class="pp-hint">' + escapeHtml(detail.idTooltip) + '</p>' : '') +
            '</div>' +
            zoneFieldHtml() +
          '</div>';

      accountStepEl.innerHTML =
        stepHeaderHtml(STEP_ACCOUNT, detail.accountHeading || 'Data Tujuan') +
        '<div class="pp-step__body">' +
        fieldsHtml +
        statusHtml +
        // Kotak "Informasi" amber — ringkasan keterangan provider yang penting
        // bagi pembeli (jam layanan, proses manual, dsb). Terpisah jelas dari
        // input; isinya diisi renderAccountNotice(), disembunyikan bila kosong.
        '<div class="pp-account-notice" data-role="pp-account-notice" hidden></div>' +
        '</div>';

      renderAccountNotice();

      var targetInput = accountStepEl.querySelector('[data-role="pp-target"]');
      if (targetInput) {
        targetInput.value = state.target;
        targetInput.addEventListener('input', function (e) {
          state.target = e.target.value;
          onAccountFieldChanged();
        });
      }

      // Field kedua: dropdown Server/Region -> custom listbox; selain itu
      // kolom teks biasa (Zone ID / Server bebas / Nama Profil).
      wireZoneCombo(accountStepEl);

      var zoneInput = accountStepEl.querySelector('input[data-role="pp-zone"]');
      if (zoneInput) {
        zoneInput.value = state.zone;
        zoneInput.addEventListener('input', function (e) {
          state.zone = e.target.value;
          onAccountFieldChanged();
        });
      }
    }

    // Ikon peringatan (inline SVG, sejalan dengan ikon lain di storefront —
    // bukan emoji Unicode). Tidak berasal dari data, jadi aman disuntik.
    var NOTICE_ICON =
      '<svg class="pp-account-notice__icon" viewBox="0 0 24 24" fill="none" ' +
      'stroke="currentColor" stroke-width="2" stroke-linecap="round" ' +
      'stroke-linejoin="round" aria-hidden="true">' +
      '<path d="M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>' +
      '</svg>';

    /**
     * Kotak "Informasi" — ringkasan keterangan provider yang sudah disaring
     * server (detail.accountNotice / selectedNominal.notice) menjadi 1-2 kalimat
     * baku. Sekadar ditampilkan, TIDAK dipakai untuk logika order. Tidak muncul
     * bila tidak ada informasi tambahan yang relevan.
     */
    function renderAccountNotice() {
      var el = accountStepEl.querySelector('[data-role="pp-account-notice"]');
      if (!el) return;

      var notice = (state.selectedNominal && state.selectedNominal.notice)
        || detail.accountNotice
        || '';
      notice = String(notice).trim();

      if (!notice) {
        el.hidden = true;
        el.innerHTML = '';
        return;
      }

      el.hidden = false;
      el.innerHTML = NOTICE_ICON +
        '<div class="pp-account-notice__body">' +
        '<p class="pp-account-notice__title">Informasi</p>' +
        '<p class="pp-account-notice__text">' + escapeHtml(notice) + '</p>' +
        '</div>';
    }

    var checkIdTimer = null;

    /** Dipanggil tiap ID/Server berubah. Membatalkan verifikasi sebelumnya —
     *  kalau tidak, pelanggan bisa cek ID A lalu mengganti ke ID B dan tetap
     *  lolos — lalu menjadwalkan cek ulang otomatis bila datanya sudah
     *  lengkap. */
    function onAccountFieldChanged() {
      if (checkIdTimer) clearTimeout(checkIdTimer);
      checkIdTimer = null;

      if (state.idVerified || state.nickname) {
        state.idVerified = false;
        state.nickname = null;
      }

      // Nominal tidak lagi terkunci oleh status akun/ID (lihat
      // nominalLocked()), tapi tetap dirender ulang di sini karena nickname
      // yang ditampilkan di ringkasan pesanan (state.nickname) baru saja
      // direset di atas.
      renderNominalStep();

      if (!canCheckId || accountMissing()) {
        renderCheckStatus(null);
        return;
      }

      renderCheckStatus(null);
      checkIdTimer = setTimeout(function () {
        checkIdTimer = null;
        checkId();
      }, DEBOUNCE_CHECK_MS);
    }

    function renderCheckStatus(status) {
      var el = accountStepEl.querySelector('[data-role="pp-check-id-status"]');
      if (!el) return;

      if (!status) {
        el.hidden = true;
        el.textContent = '';
        el.className = 'pp-check-id__status';
        return;
      }

      el.hidden = false;
      el.textContent = status.message;
      el.className = 'pp-check-id__status is-' + status.type;
    }

    // Nomor urut permintaan cek ID. Respons yang nomornya bukan yang terbaru
    // sudah basi dan dibuang — tapi `state.checking` tetap harus dilepas,
    // kalau tidak, cek berikutnya (ID/Zone yang sudah selesai diketik) tidak
    // pernah jalan dan tombol pesan terkunci selamanya.
    var checkSeq = 0;

    function isStale(seq, target, zone) {
      return seq !== checkSeq || target !== state.target || zone !== state.zone;
    }

    // Zone/Server bertipe numerik bebas (mis. Zone ID Mobile Legends) —
    // dropdown/listbox (zoneOptions) TIDAK termasuk, karena nilainya selalu
    // dipasang utuh sekali pilih, bukan diketik digit per digit. Server/Region
    // berupa TEKS (zoneNumeric === false, mis. "ASIA-3", nama profil) juga
    // TIDAK pernah digate di sini — panjang teks bebas tidak bisa diasumsikan.
    //
    // Debounce (DEBOUNCE_CHECK_MS) saja tidak cukup: kalau pelanggan jeda
    // sejenak di tengah mengetik Zone ID (mis. "192" lalu jeda sebelum lanjut
    // "57"), timer bisa menembak dengan nilai yang baru separuh diketik dan
    // provider otomatis membalas "tidak ditemukan" — padahal pelanggan belum
    // selesai.
    //
    // Ambang batasnya (detail.zoneMinLength) SENGAJA datang dari server
    // (App\Support\DataTujuanField::spec(), diisi per preset di
    // config/vipayment.php), BUKAN angka tetap di sini — supaya tidak diam-
    // diam jadi asumsi "semua zone numerik minimal N digit" yang cuma benar
    // untuk Mobile Legends. Default 1 (praktis tanpa gate) kalau server tidak
    // mengirim nilainya (payload lama/preset yang belum diatur), supaya game
    // baru tidak pernah ke-block auto-check-nya oleh angka yang dituning
    // untuk game lain.
    function zoneReadyForCheck() {
      if (!hasZoneField || zoneOptions.length || detail.zoneNumeric === false) return true;

      var minLength = detail.zoneMinLength > 0 ? detail.zoneMinLength : 1;

      return state.zone.trim().length >= minLength;
    }

    function checkId() {
      if (accountMissing() || !zoneReadyForCheck()) return;

      // Masih ada cek yang berjalan: jangan tumpuk request, cukup tandai
      // supaya data terbaru dicek begitu request itu selesai.
      if (state.checking) {
        state.recheckPending = true;
        return;
      }

      var seq = ++checkSeq;
      var requestedTarget = state.target;
      var requestedZone = state.zone;

      state.checking = true;
      state.recheckPending = false;
      renderCheckStatus({ type: 'loading', message: 'Mengecek ID...' });

      postJSON(detail.nicknameUrl, { target: requestedTarget, zone: requestedZone || null })
        .then(function (body) {
          if (isStale(seq, requestedTarget, requestedZone)) return;

          if (body.found === false) {
            state.idVerified = false;
            state.nickname = null;
            renderCheckStatus({ type: 'error', message: body.message || 'ID tujuan tidak ditemukan. Periksa lagi ID yang kamu masukkan.' });
          } else {
            state.idVerified = true;
            state.nickname = body.nickname || null;
            renderCheckStatus({ type: 'ok', message: body.message || body.nickname });
          }
        })
        .catch(function (err) {
          if (isStale(seq, requestedTarget, requestedZone)) return;
          state.idVerified = false;
          state.nickname = null;
          renderCheckStatus({ type: 'error', message: (err && err.message) || 'Cek ID sedang tidak bisa dilakukan. Coba lagi sebentar lagi.' });
        })
        .then(function () {
          state.checking = false;
          renderNominalStep();

          var stale = isStale(seq, requestedTarget, requestedZone);
          if (state.recheckPending || stale) {
            state.recheckPending = false;
            // Data berubah selama request berjalan dan timer debounce-nya
            // sudah lewat — cek ulang dengan nilai terbaru.
            if (!checkIdTimer) checkId();
          }
        });
    }

    /* ---------------------------------------------------- step: nominal */

    /**
     * Chip filter rentang harga. Dibangun dari sebaran harga item di GRUP itu
     * sendiri (bukan angka tetap yang sama untuk tiap kategori): sebuah
     * kategori dengan nominal Rp1.000 - Rp50.000 dan kategori lain dengan
     * Rp100.000 - Rp8.000.000 butuh potongan rentang yang berbeda supaya
     * masing-masing benar-benar menyaring, bukan cuma dekorasi.
     *
     * @return {Array<{key: string, label: string, min: number, max: number|null}>}
     */
    function buildPriceBrackets(items) {
      if (items.length <= NOMINAL_FILTER_THRESHOLD) return [];

      var prices = items.map(function (item) { return item.price; }).sort(function (a, b) { return a - b; });
      var min = prices[0];
      var max = prices[prices.length - 1];
      if (min === max) return [];

      // Titik potong di kuartil sebaran harga yang sesungguhnya, bukan dibagi
      // rata dari min-max: harga top-up hampir selalu miring ke nominal
      // kecil, jadi pembagian rata membuat satu bracket berisi 90% item dan
      // tiga sisanya nyaris kosong.
      function quantile(q) {
        var pos = (prices.length - 1) * q;
        var base = Math.floor(pos);
        var rest = pos - base;
        return prices[base + 1] !== undefined
          ? prices[base] + rest * (prices[base + 1] - prices[base])
          : prices[base];
      }

      var q1 = Math.round(quantile(0.25));
      var q2 = Math.round(quantile(0.5));
      var q3 = Math.round(quantile(0.75));

      // Kuartil yang berhimpit (banyak item di harga yang sama) akan membuat
      // bracket kosong atau duplikat — dedup sambil menjaga urutan.
      var cuts = [];
      [q1, q2, q3].forEach(function (c) {
        if (c > min && c < max && cuts.indexOf(c) === -1) cuts.push(c);
      });

      var brackets = [];
      var lower = min;
      cuts.forEach(function (cut) {
        brackets.push({ min: lower, max: cut });
        lower = cut;
      });
      brackets.push({ min: lower, max: null });

      return brackets.map(function (b, i) {
        var label = b.max == null
          ? '> Rp ' + formatIDR(b.min)
          : (i === 0 ? '< Rp ' + formatIDR(b.max) : 'Rp ' + formatIDR(b.min) + '–' + formatIDR(b.max));
        return { key: String(i), label: label, min: b.min, max: b.max };
      });
    }

    function itemInBracket(item, bracket) {
      if (!bracket) return true;
      if (bracket.max == null) return item.price >= bracket.min;
      return item.price >= bracket.min && item.price < bracket.max;
    }

    function renderNominalStep() {
      var locked = nominalLocked();

      // Terkunci: pilihan nominal TIDAK dirender sama sekali — bukan
      // ditampilkan pudar/tidak bisa diklik. Grid, filter harga, dan seluruh
      // tombol nominal baru masuk ke DOM begitu locked berubah jadi false.
      if (locked) {
        var lockMessage = canCheckId && !accountMissing()
          ? (state.checking ? 'Mengecek ID...' : 'ID belum terverifikasi. Periksa kembali ' + escapeHtml(detail.idLabel) + (hasZoneField ? ' dan ' + escapeHtml(detail.zoneLabel) : '') + '.')
          : 'Isi data akun terlebih dahulu untuk membuka pilihan nominal.';

        nominalStepEl.innerHTML =
          stepHeaderHtml(STEP_NOMINAL, 'Pilih nominal') +
          '<div class="pp-step__body"><div class="pp-note">' + lockMessage + '</div></div>';
        return;
      }

      var allItems = (detail.categories || []).reduce(function (acc, group) {
        return acc.concat(group.items || []);
      }, []);
      var brackets = buildPriceBrackets(allItems);

      // Filter tersisa dari render sebelumnya dibuang kalau grupnya berubah
      // (mis. tidak lagi punya cukup item untuk difilter).
      if (brackets.length === 0) state.priceFilterKey = null;

      var filterHtml = '';
      if (brackets.length > 0) {
        var chips = '<button type="button" class="pp-price-filter__chip' +
          (state.priceFilterKey == null ? ' is-active' : '') + '" data-price-filter="">Semua</button>';
        brackets.forEach(function (b) {
          chips += '<button type="button" class="pp-price-filter__chip' +
            (state.priceFilterKey === b.key ? ' is-active' : '') + '" data-price-filter="' + b.key + '">' +
            escapeHtml(b.label) + '</button>';
        });
        filterHtml = '<div class="pp-price-filter" data-role="pp-price-filter">' + chips + '</div>';
      }

      var activeBracket = brackets.filter(function (b) { return b.key === state.priceFilterKey; })[0] || null;

      var visibleCount = 0;
      var groupsHtml = (detail.categories || []).map(function (group) {
        var visibleItems = (group.items || []).filter(function (item) { return itemInBracket(item, activeBracket); });
        visibleCount += visibleItems.length;
        if (visibleItems.length === 0) return '';

        var itemsHtml = visibleItems.map(function (item) {
          var selected = state.selectedNominal && state.selectedNominal.id === item.id;
          return (
            '<button type="button" class="pp-nominal-btn' + (selected ? ' is-selected' : '') +
            '" aria-pressed="' + (selected ? 'true' : 'false') +
            '" data-nominal-id="' + escapeHtml(item.id) + '">' +
            (item.notice ? '<span class="pp-nominal-btn__note" title="' + escapeHtml(item.notice) + '">&#9432;</span>' : '') +
            '<div class="pp-nominal-btn__body">' +
            // item.badgesHtml: <svg> ikon pengganti emoji marketing provider,
            // dibangun server dari daftar ikon tetap (App\Support\ServiceLabel) —
            // bukan dari string provider, jadi aman disuntik tanpa escape.
            '<p class="pp-nominal-btn__name">' + (item.badgesHtml || '') + escapeHtml(item.name) +
            // Nominal dengan nama identik antar-region hanya dibedakan kodenya.
            // Menyembunyikan kode berarti menjual layanan region lain ke pemain
            // Indonesia, dan pesanannya ditolak provider.
            (item.variant ? '<span class="pp-nominal-btn__variant">' + escapeHtml(item.variant) + '</span>' : '') +
            '</p>' +
            '<p class="pp-nominal-btn__price">' +
            nominalIconHtml(item.name, detail.kind) + 'Rp ' + formatIDR(item.price) +
            '</p>' +
            '</div>' +
            '</button>'
          );
        }).join('');

        return (
          '<div class="pp-nominal-category">' +
          '<h3 class="pp-nominal-category__label">' + escapeHtml(group.label) + '</h3>' +
          '<div class="pp-nominal-grid">' + itemsHtml + '</div>' +
          '</div>'
        );
      }).join('');

      var emptyNote = (brackets.length > 0 && visibleCount === 0)
        ? '<p class="ag-empty-state">Tidak ada nominal di rentang harga ini.</p>'
        : '';

      nominalStepEl.innerHTML =
        stepHeaderHtml(STEP_NOMINAL, 'Pilih nominal') +
        '<div class="pp-step__body">' + filterHtml + emptyNote +
        '<div class="pp-nominal-categories">' + groupsHtml + '</div>' +
        '</div>';

      nominalStepEl.querySelectorAll('[data-nominal-id]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          selectNominal(btn.getAttribute('data-nominal-id'));
        });
      });

      nominalStepEl.querySelectorAll('[data-price-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var key = btn.getAttribute('data-price-filter');
          state.priceFilterKey = key === '' ? null : key;
          renderNominalStep();
        });
      });
    }

    function findNominal(id) {
      var found = null;
      (detail.categories || []).some(function (group) {
        return (group.items || []).some(function (item) {
          if (String(item.id) === String(id)) {
            found = item;
            return true;
          }
          return false;
        });
      });
      return found;
    }

    /** Sinkronkan kelas .is-selected + aria-pressed pada tombol nominal yang
     *  sudah ada di DOM — tanpa merender ulang seluruh grid, supaya transisi
     *  CSS "selected" berjalan mulus dan tidak ada flicker. `pop` hanya true
     *  saat pilihan datang dari klik pengguna (animasi highlight sekali). */
    function markSelectedNominal(pop) {
      var selectedBtn = null;
      nominalStepEl.querySelectorAll('[data-nominal-id]').forEach(function (btn) {
        var on = Boolean(state.selectedNominal) &&
          String(btn.getAttribute('data-nominal-id')) === String(state.selectedNominal.id);
        btn.classList.toggle('is-selected', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        if (on) selectedBtn = btn;
      });

      // Satu reflow saja (bukan di dalam loop) untuk me-restart animasi highlight.
      if (pop && selectedBtn) {
        selectedBtn.classList.remove('pp-nominal-btn--pop');
        void selectedBtn.offsetWidth;
        selectedBtn.classList.add('pp-nominal-btn--pop');
      }
    }

    function selectNominal(id) {
      state.selectedNominal = findNominal(id);
      state.quantity = clampQuantity(state.quantity);

      // Nominal baru bisa mengubah kelayakan grup kanal (minimal transaksi) —
      // pilihan sebelumnya dilepas alih-alih diam-diam dipertahankan padahal
      // mungkin sudah tidak lagi memenuhi syarat.
      state.paymentGroup = null;
      state.paymentMethod = null;
      state.manualAccountId = null;
      state.card = { number: '', expMonth: '', expYear: '', cvv: '' };

      // Grid nominal TIDAK dirender ulang di sini (dulu renderNominalStep()):
      // cukup tandai tombol terpilih supaya highlight-nya beranimasi.
      markSelectedNominal(true);
      renderQuantityStep();
      renderPaymentStep();
      renderOrderSummary();
      renderAccountNotice();
    }

    /* --------------------------------------------------- step: jumlah */

    function renderQuantityStep() {
      if (!quantityRules.enabled) {
        quantityStepEl.hidden = true;
        quantityStepEl.innerHTML = '';
        return;
      }

      quantityStepEl.hidden = false;

      var bounds = quantityBounds();
      var boundsNote = bounds.max != null
        ? 'Minimal ' + formatIDR(bounds.min) + ', maksimal ' + formatIDR(bounds.max) + ' per pesanan.'
        : 'Minimal ' + formatIDR(bounds.min) + ' per pesanan.';

      quantityStepEl.innerHTML =
        stepHeaderHtml(STEP_QUANTITY, 'Masukkan jumlah') +
        '<div class="pp-step__body"><div class="pp-quantity-row">' +
        '<button type="button" aria-label="Kurangi jumlah" data-role="pp-qty-dec" class="pp-btn pp-btn--secondary">-</button>' +
        '<input type="number" aria-label="Jumlah pembelian" data-role="pp-qty-input" class="pp-input" ' +
        'min="' + bounds.min + '"' + (bounds.max != null ? ' max="' + bounds.max + '"' : '') +
        ' value="' + state.quantity + '">' +
        '<button type="button" aria-label="Tambah jumlah" data-role="pp-qty-inc" class="pp-btn pp-btn--primary">+</button>' +
        '</div><p class="pp-hint">' + escapeHtml(boundsNote) + '</p></div>';

      var input = quantityStepEl.querySelector('[data-role="pp-qty-input"]');

      function commit(value) {
        state.quantity = clampQuantity(value);
        input.value = state.quantity;
        renderPaymentStep();
        renderOrderSummary();
      }

      input.addEventListener('input', function (e) { commit(e.target.value); });
      quantityStepEl.querySelector('[data-role="pp-qty-inc"]').addEventListener('click', function () { commit(state.quantity + 1); });
      quantityStepEl.querySelector('[data-role="pp-qty-dec"]').addEventListener('click', function () { commit(state.quantity - 1); });
    }

    /* ----------------------------------------------- step: pembayaran */

    // Urutan tampil tetap, terlepas dari urutan key di JSON.
    var PAYMENT_GROUP_ORDER = ['virtual_account', 'cstore', 'qris', 'qris_manual', 'ewallet', 'credit_card', 'manual_transfer'];

    function feeLabel(group) {
      var rule = paymentChannels[group];
      if (!rule) return '';
      var fee = estimateFee(group);
      if (fee <= 0) return 'Gratis';
      return rule.fee_type === 'percent'
        ? '+Rp ' + formatIDR(fee) + ' (' + rule.fee_value + '%)'
        : '+Rp ' + formatIDR(fee);
    }

    /** Estimasi kelayakan MURNI untuk tampilan (mengaktifkan/menonaktifkan
     *  tombol grup) — server tetap menolak dengan pesan yang sama persis
     *  bila state klien ini basi (mis. total berubah tanpa render ulang). */
    function groupEligible(group) {
      var rule = paymentChannels[group];
      if (!rule) return false;
      if (group === 'manual_transfer') return (rule.accounts || []).length > 0;
      if (!rule.methods || !rule.methods.length) return false;
      return total() >= (rule.min_amount || 0);
    }

    /** Kelayakan pilihan LENGKAP untuk grup yang butuh sub-metode — dipakai
     *  untuk memutuskan apakah menampilkan ringkasan atau tombol "+ Pilih",
     *  dan apakah modal boleh ditutup tanpa membatalkan grup yang dipilih. */
    function hasCompleteSelection(group) {
      if (group === 'manual_transfer') return Boolean(state.manualAccountId);
      if (group === 'credit_card') return Boolean(state.card.number && state.card.expMonth && state.card.expYear && state.card.cvv);
      return Boolean(state.paymentMethod);
    }

    function selectPaymentGroup(group) {
      if (!groupEligible(group) || state.paymentGroup === group) return;

      state.paymentGroup = group;
      state.paymentMethod = null;
      state.manualAccountId = null;
      state.card = { number: '', expMonth: '', expYear: '', cvv: '' };

      var rule = paymentChannels[group] || {};
      var optionCount = group === 'manual_transfer' ? (rule.accounts || []).length : (rule.methods || []).length;

      // Satu-satunya pilihan dalam grup langsung terpilih — tidak perlu buka
      // modal segala kalau memang cuma ada satu opsi (mis. QRIS, atau
      // transfer manual saat rekeningnya baru satu).
      if (optionCount === 1) {
        if (group === 'manual_transfer') state.manualAccountId = rule.accounts[0].id;
        else state.paymentMethod = rule.methods[0].code;
      }

      renderPaymentStep();
      renderOrderSummary();

      // Grup yang masih butuh input lanjutan langsung membuka modalnya saat
      // itu juga — bukan menampilkan tombol tambahan yang berarti klik
      // ekstra, dan bukan pula ditunda sampai "Pesan Sekarang" (bikin tombol
      // itu terasa tidak konsisten: kadang langsung checkout, kadang malah
      // membuka modal dulu).
      if (group === 'credit_card') {
        openCardModal();
      } else if (optionCount > 1) {
        openMethodModal(group);
      }
    }

    function selectPaymentMethod(code) {
      state.paymentMethod = code;
    }

    function selectManualAccount(id) {
      state.manualAccountId = id;
    }

    /* ------------------------------------------------- modal kartu kredit */

    function openCardModal() {
      if (!ccModalEl) return;

      // Draft field diisi dari state.card saat modal dibuka (bukan dua arah
      // langsung ke state.card) supaya klik "Batal" tidak diam-diam
      // menyimpan ketikan yang belum disetujui.
      ccNumberInput.value = formatCardNumberInput(state.card.number);
      ccExpMonthInput.value = state.card.expMonth;
      ccExpYearInput.value = state.card.expYear;
      ccCvvInput.value = state.card.cvv;
      setCardModalError('');

      ccModalEl.hidden = false;
      requestAnimationFrame(function () { ccModalEl.classList.add('is-open'); });
      document.body.style.overflow = 'hidden';
      ccNumberInput.focus();
    }

    function closeCardModal() {
      if (!ccModalEl) return;
      ccModalEl.classList.remove('is-open');
      document.body.style.overflow = '';
      setTimeout(function () { ccModalEl.hidden = true; }, 200);

      // Batal/tutup tanpa kartu tersimpan tidak boleh membuat kartu "Kartu
      // Kredit/Debit" tetap kelihatan terpilih padahal checkout-nya pasti
      // ditolak validasi server (card_token wajib untuk grup ini).
      if (state.paymentGroup === 'credit_card' && !hasCompleteSelection('credit_card')) {
        state.paymentGroup = null;
        state.paymentMethod = null;
      }

      renderPaymentStep();
      renderOrderSummary();
    }

    function setCardModalError(message) {
      if (!ccModalErrorEl) return;
      ccModalErrorEl.textContent = message;
      ccModalErrorEl.hidden = !message;
    }

    function saveCardModal() {
      var number = ccNumberInput.value.replace(/\D/g, '');
      var expMonth = ccExpMonthInput.value.trim();
      var expYear = ccExpYearInput.value.trim();
      var cvv = ccCvvInput.value.trim();

      if (number.length < 13 || number.length > 19) return setCardModalError('Nomor kartu tidak valid.');
      if (!/^(0[1-9]|1[0-2])$/.test(expMonth)) return setCardModalError('Bulan berlaku harus 01–12.');
      if (!/^\d{4}$/.test(expYear)) return setCardModalError('Tahun berlaku harus 4 digit, mis. 2028.');
      if (!/^\d{3,4}$/.test(cvv)) return setCardModalError('CVV harus 3–4 digit.');

      state.card = { number: number, expMonth: expMonth, expYear: expYear, cvv: cvv };
      closeCardModal(); // hasCompleteSelection sudah benar di titik ini -> tidak akan deselect grup
    }

    /* ---------------------------------------- modal pilih sub-metode ---- */

    function openMethodModal(group) {
      if (!methodModalEl) return;

      var rule = paymentChannels[group] || {};
      if (methodModalTitleEl) methodModalTitleEl.textContent = 'Pilih ' + (rule.label || 'Metode');

      var items = group === 'manual_transfer'
        ? (rule.accounts || []).map(function (acc) {
          return { key: String(acc.id), logo: acc.logo, label: acc.bank_name, sub: acc.account_number, selected: state.manualAccountId === acc.id };
        })
        : (rule.methods || []).map(function (m) {
          return { key: m.code, logo: m.logo, label: m.label, sub: '', selected: state.paymentMethod === m.code };
        });

      methodModalListEl.innerHTML = items.map(function (item) {
        return (
          '<button type="button" class="pp-method-row' + (item.selected ? ' is-selected' : '') + '" data-method-key="' + escapeHtml(item.key) + '">' +
          '<img src="' + escapeHtml(item.logo) + '" alt="" class="pp-method-row__logo">' +
          '<span class="pp-method-row__text">' +
          '<span class="pp-method-row__label">' + escapeHtml(item.label) + '</span>' +
          (item.sub ? '<span class="pp-method-row__sub">' + escapeHtml(item.sub) + '</span>' : '') +
          '</span>' +
          '<span class="pp-method-row__check"></span>' +
          '</button>'
        );
      }).join('');

      methodModalListEl.querySelectorAll('[data-method-key]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var key = btn.getAttribute('data-method-key');
          if (group === 'manual_transfer') selectManualAccount(Number(key));
          else selectPaymentMethod(key);
          closeMethodModal();
        });
      });

      methodModalEl.hidden = false;
      requestAnimationFrame(function () { methodModalEl.classList.add('is-open'); });
      document.body.style.overflow = 'hidden';
    }

    function closeMethodModal() {
      if (!methodModalEl) return;
      methodModalEl.classList.remove('is-open');
      document.body.style.overflow = '';
      setTimeout(function () { methodModalEl.hidden = true; }, 200);

      // Ditutup tanpa memilih apa pun -> grup ini dianggap batal terpilih,
      // sama seperti perlakuan modal kartu kredit (lihat closeCardModal()).
      if (state.paymentGroup && state.paymentGroup !== 'credit_card' && !hasCompleteSelection(state.paymentGroup)) {
        state.paymentGroup = null;
      }

      renderPaymentStep();
      renderOrderSummary();
    }

    /** Ringkasan sub-metode terpilih (atau tombol buka modal bila belum ada)
     *  untuk grup yang punya lebih dari satu opsi — lihat openMethodModal(). */
    function methodSummaryHtml(group) {
      var rule = paymentChannels[group] || {};

      if (!hasCompleteSelection(group)) {
        return '<button type="button" class="ag-btn ag-btn--primary ag-btn--block" data-role="pp-method-open">+ Pilih ' + escapeHtml(rule.label || 'Metode') + '</button>';
      }

      var logo = '', label = '', sub = '';

      if (group === 'manual_transfer') {
        var acc = (rule.accounts || []).filter(function (a) { return a.id === state.manualAccountId; })[0];
        if (acc) { logo = acc.logo; label = acc.bank_name; sub = acc.account_number; }
      } else {
        var m = (rule.methods || []).filter(function (x) { return x.code === state.paymentMethod; })[0];
        if (m) { logo = m.logo; label = m.label; }
      }

      return (
        '<div class="pp-method-summary">' +
        '<div class="pp-method-summary__info">' +
        '<img src="' + escapeHtml(logo) + '" alt="" class="pp-method-summary__logo">' +
        '<span class="pp-method-summary__text">' +
        '<span class="pp-method-summary__label">' + escapeHtml(label) + '</span>' +
        (sub ? '<span class="pp-method-summary__sub">' + escapeHtml(sub) + '</span>' : '') +
        '</span>' +
        '</div>' +
        '<button type="button" class="ag-btn ag-btn--ghost" data-role="pp-method-open">Ganti</button>' +
        '</div>'
      );
    }

    function renderPaymentStep() {
      if (!paymentStepEl) return;

      if (!state.selectedNominal) {
        paymentStepEl.innerHTML =
          stepHeaderHtml(STEP_PAYMENT, 'Metode pembayaran') +
          '<div class="pp-step__body"><div class="pp-note">Pilih nominal terlebih dahulu.</div></div>';
        return;
      }

      var groupsHtml = PAYMENT_GROUP_ORDER.filter(function (g) { return paymentChannels[g]; }).map(function (group) {
        var rule = paymentChannels[group];
        var eligible = groupEligible(group);
        var selected = state.paymentGroup === group;
        var note = eligible
          ? feeLabel(group)
          : (group === 'manual_transfer' ? 'Belum tersedia' : 'Minimal Rp ' + formatIDR(rule.min_amount));

        return (
          '<button type="button" class="pp-pay-group' + (selected ? ' is-selected' : '') + (!eligible ? ' is-disabled' : '') +
          '" data-pay-group="' + group + '"' + (!eligible ? ' disabled' : '') + '>' +
          '<span class="pp-pay-group__label">' + escapeHtml(rule.label) + '</span>' +
          '<span class="pp-pay-group__fee">' + escapeHtml(note) + '</span>' +
          '</button>'
        );
      }).join('');

      var extraHtml = '';

      if (state.paymentGroup === 'credit_card') {
        // Kartu kredit tidak punya beberapa metode untuk dipilih (satu-
        // satunya opsi otomatis terpilih di selectPaymentGroup()) — di
        // sinilah ringkasan kartu / tombol buka modal ditampilkan sebagai
        // gantinya. Input nomor kartu sungguhan ada di modal statis (lihat
        // product.blade.php pp-cc-modal), bukan di sini.
        extraHtml = hasCompleteSelection('credit_card')
          ? (
            '<div class="pp-cc-summary">' +
            '<div class="pp-cc-summary__info">' +
            '<span class="pp-cc-summary__mask">' + escapeHtml(maskCardNumber(state.card.number)) + '</span>' +
            '<span class="pp-cc-summary__exp">Exp ' + escapeHtml(state.card.expMonth) + '/' + escapeHtml(state.card.expYear) + '</span>' +
            '</div>' +
            '<button type="button" class="ag-btn ag-btn--ghost" data-role="pp-cc-open">Ubah</button>' +
            '</div>'
          )
          : '<button type="button" class="ag-btn ag-btn--primary ag-btn--block" data-role="pp-cc-open">+ Isi Data Kartu</button>';
      } else if (state.paymentGroup) {
        var rule = paymentChannels[state.paymentGroup] || {};
        var optionCount = state.paymentGroup === 'manual_transfer' ? (rule.accounts || []).length : (rule.methods || []).length;
        if (optionCount > 1) extraHtml = methodSummaryHtml(state.paymentGroup);
      }

      paymentStepEl.innerHTML =
        stepHeaderHtml(STEP_PAYMENT, 'Metode pembayaran') +
        '<div class="pp-step__body">' +
        '<div class="pp-pay-groups">' + groupsHtml + '</div>' +
        extraHtml +
        '</div>';

      paymentStepEl.querySelectorAll('[data-pay-group]').forEach(function (btn) {
        btn.addEventListener('click', function () { selectPaymentGroup(btn.getAttribute('data-pay-group')); });
      });

      var openCcBtn = paymentStepEl.querySelector('[data-role="pp-cc-open"]');
      if (openCcBtn) openCcBtn.addEventListener('click', openCardModal);

      var openMethodBtn = paymentStepEl.querySelector('[data-role="pp-method-open"]');
      if (openMethodBtn) openMethodBtn.addEventListener('click', function () { openMethodModal(state.paymentGroup); });
    }

    /* --------------------------------------------------- step: kontak */

    function renderContactStep() {
      // Pelanggan yang sudah login tidak perlu mengisi ulang: kontaknya diambil
      // dari akun di server (CheckoutController mengabaikan field ini).
      if (customer) {
        contactStepEl.innerHTML =
          stepHeaderHtml(STEP_CONTACT, 'Detail kontak') +
          '<div class="pp-step__body">' +
          '<div class="pp-note">Bukti pembayaran dikirim ke <strong>' + escapeHtml(customer.email) +
          '</strong>. Ubah lewat pengaturan akun bila perlu.</div>' +
          '</div>';
        return;
      }

      contactStepEl.innerHTML =
        stepHeaderHtml(STEP_CONTACT, 'Detail kontak') +
        '<div class="pp-step__body"><div class="pp-contact">' +
        '<div><label for="ppName" class="pp-field__label">Nama</label>' +
        '<input id="ppName" type="text" data-role="pp-name" class="pp-input" placeholder="Nama kamu" autocomplete="name"></div>' +
        '<div><label for="ppEmail" class="pp-field__label">Email</label>' +
        '<input id="ppEmail" type="email" data-role="pp-email" class="pp-input" placeholder="nama@email.com" autocomplete="email"></div>' +
        '<div><label for="ppPhone" class="pp-field__label">No. WhatsApp</label>' +
        '<input id="ppPhone" type="tel" data-role="pp-phone" class="pp-input" placeholder="08xxxxxxxxxx" autocomplete="tel">' +
        '<p class="pp-hint">Nomor ini dihubungi bila pesanan bermasalah.</p></div>' +
        '</div></div>';

      contactStepEl.querySelector('[data-role="pp-name"]').addEventListener('input', function (e) { state.name = e.target.value; });
      contactStepEl.querySelector('[data-role="pp-email"]').addEventListener('input', function (e) { state.email = e.target.value; });
      contactStepEl.querySelector('[data-role="pp-phone"]').addEventListener('input', function (e) { state.phone = e.target.value; });
    }

    /* -------------------------------------------------- ringkasan pesanan */

    /* Nomor & harga di bar CTA selalu diambil dari state.selectedNominal —
       tidak ada teks/harga yang di-hardcode. */
    var lastCtaKey = null;

    function renderStickyCta() {
      var nominal = state.selectedNominal;
      var key = nominal ? (nominal.id + '|' + nominal.price) : 'empty';

      // Desktop (>=1024px): label statis "Pesan sekarang" seperti sebelumnya.
      var texts = desktopQuery.matches
        ? { empty: 'Pesan sekarang', selected: 'Pesan sekarang' }
        : { empty: 'Pilih Nominal Top Up', selected: 'Beli sekarang' };

      if (orderButtonLabelEl) {
        orderButtonLabelEl.textContent = nominal ? texts.selected : texts.empty;
      }
      if (ctaEl) ctaEl.setAttribute('data-state', nominal ? 'selected' : 'empty');

      if (ctaSummaryEl && key !== lastCtaKey) {
        ctaSummaryEl.innerHTML = nominal
          ? '<p class="pp-cta__name">' + (nominal.badgesHtml || '') + escapeHtml(nominal.name) + '</p>' +
            '<p class="pp-cta__from">Dari</p>' +
            '<p class="pp-cta__price">Rp ' + formatIDR(nominal.price) + '</p>' +
            '<p class="pp-cta__tax">Pajak akan dikenakan saat checkout</p>'
          : '';
      }
      lastCtaKey = key;
      measureCta();
    }

    /* Tinggi bar CTA ditulis ke --pp-cta-h supaya FAB WhatsApp & toast bisa
       menghindarinya lewat CSS (storefront.css bagian R). `scrollHeight`
       ringkasan dipakai agar nilainya sudah benar walau animasi max-height
       masih berjalan. `offsetParent === null` -> bar sedang display:none
       (tab "Keterangan") atau display:contents (desktop) -> anggap 0. */
    function measureCta() {
      if (!ctaEl) return;
      var h = 0;
      if (ctaEl.offsetParent !== null) {
        var btn = orderButtonEl ? orderButtonEl.offsetHeight : 48;
        var summary = state.selectedNominal && ctaSummaryEl ? ctaSummaryEl.scrollHeight : 0;
        var chrome = state.selectedNominal ? 34 : 0; // padding + gap saat kartu tampil
        h = btn + summary + chrome + 16;
      }
      document.documentElement.style.setProperty('--pp-cta-h', h ? h + 'px' : '0px');
    }

    function renderOrderSummary() {
      renderStickyCta();

      if (!state.selectedNominal) {
        orderSummaryEl.innerHTML = '<span data-role="pp-order-summary-empty">Belum ada item produk yang dipilih.</span>';
        return;
      }

      var fee = state.paymentGroup ? estimateFee(state.paymentGroup) : 0;

      orderSummaryEl.innerHTML =
        '<div class="pp-order-summary__body">' +
        '<p class="pp-order-summary__name">' + escapeHtml(state.selectedNominal.name) + '</p>' +
        (state.nickname ? '<p class="pp-order-summary__qty">Untuk: ' + escapeHtml(state.nickname) + '</p>' : '') +
        '<p class="pp-order-summary__qty">Jumlah: ' + formatIDR(state.quantity) + '</p>' +
        (fee > 0 ? '<p class="pp-order-summary__qty">Biaya layanan: Rp ' + formatIDR(fee) + '</p>' : '') +
        '<div class="pp-order-summary__total"><span>Total</span>' +
        '<span class="pp-order-summary__total-value">Rp ' + formatIDR(grandTotal()) + '</span></div>' +
        '</div>';
    }

    /* ------------------------------------------------------------ checkout */

    function setSubmitting(value) {
      state.submitting = value;
      if (!orderButtonEl) return;
      orderButtonEl.disabled = value;
      orderButtonEl.classList.toggle('is-loading', value);
    }

    function validateBeforeOrder() {
      if (accountMissing()) return 'Isi data akun terlebih dahulu.';
      if (requireCheck && !state.idVerified) return 'ID belum terverifikasi. Periksa kembali data akun.';
      if (!state.selectedNominal) return 'Pilih nominal terlebih dahulu.';
      if (!state.paymentGroup) return 'Pilih metode pembayaran terlebih dahulu.';
      if (state.paymentGroup === 'manual_transfer' && !state.manualAccountId) return 'Pilih rekening tujuan transfer.';
      if (state.paymentGroup !== 'manual_transfer' && !state.paymentMethod) return 'Pilih metode pembayaran terlebih dahulu.';

      if (state.paymentGroup === 'credit_card') {
        var c = state.card;
        if (!c.number.trim() || !c.expMonth.trim() || !c.expYear.trim() || !c.cvv.trim()) {
          return 'Lengkapi data kartu terlebih dahulu.';
        }
        if (!window.MidtransNew3ds) {
          return 'Modul pembayaran kartu gagal dimuat. Muat ulang halaman lalu coba lagi.';
        }
      }

      if (!customer) {
        if (!state.name.trim()) return 'Nama wajib diisi.';
        if (!state.email.trim()) return 'Email wajib diisi untuk pengiriman bukti pembayaran.';
        if (!state.phone.trim()) return 'Nomor WhatsApp wajib diisi.';
      }
      return null;
    }

    /**
     * Persyaratan pertama yang belum lengkap — URUTANNYA WAJIB sama dengan
     * validateBeforeOrder() supaya sorotan cocok dengan pesan toast. Hanya
     * memetakan "mana yang harus diisi", tidak memvalidasi ulang / mengubah
     * apa pun. { step } = kontainer .pp-step (selalu ada di markup Blade),
     * { focus } = kolom/tombol yang paling relevan (boleh null).
     */
    function firstUnmetTarget() {
      if (!noTarget && !state.target.trim()) {
        return { step: accountStepEl, focus: accountStepEl.querySelector('[data-role="pp-target"]') };
      }
      if (hasZoneField && !state.zone.trim()) {
        return {
          step: accountStepEl,
          focus: accountStepEl.querySelector('[data-role="pp-zone-btn"], input[data-role="pp-zone"]'),
        };
      }
      if (requireCheck && !state.idVerified) {
        return { step: accountStepEl, focus: accountStepEl.querySelector('[data-role="pp-target"]') };
      }
      if (!state.selectedNominal) {
        return { step: nominalStepEl, focus: nominalStepEl.querySelector('.pp-nominal-btn:not([disabled])') };
      }

      var paymentUnmet =
        !state.paymentGroup ||
        (state.paymentGroup === 'manual_transfer' && !state.manualAccountId) ||
        (state.paymentGroup !== 'manual_transfer' && !state.paymentMethod) ||
        (state.paymentGroup === 'credit_card' && (
          !state.card.number.trim() || !state.card.expMonth.trim() ||
          !state.card.expYear.trim() || !state.card.cvv.trim()
        ));
      if (paymentUnmet) {
        var pf = paymentStepEl.querySelector('[data-role="pp-cc-open"]') ||
          paymentStepEl.querySelector('[data-role="pp-method-open"]') ||
          paymentStepEl.querySelector('[data-pay-group]:not([disabled])');
        return { step: paymentStepEl, focus: pf };
      }

      if (!customer) {
        if (!state.name.trim()) return { step: contactStepEl, focus: contactStepEl.querySelector('[data-role="pp-name"]') };
        if (!state.email.trim()) return { step: contactStepEl, focus: contactStepEl.querySelector('[data-role="pp-email"]') };
        if (!state.phone.trim()) return { step: contactStepEl, focus: contactStepEl.querySelector('[data-role="pp-phone"]') };
      }
      return null;
    }

    var nudgeTimer = null;

    /** Selain toast: bawa mata (dan kursor) user ke bagian yang harus diisi. */
    function guideToUnmet() {
      var t = firstUnmetTarget();
      if (!t || !t.step) return;

      // Step transaksi tinggal di kolom "Transaksi"; pastikan tab itu aktif
      // di mobile (defensif — CTA memang tersembunyi di tab "Keterangan").
      if (!desktopQuery.matches && state.activeTab !== 'transaksi') {
        state.activeTab = 'transaksi';
        applyTabUI();
      }

      var smooth = !reduceMotionQuery.matches;
      try {
        t.step.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
      } catch (e) {
        t.step.scrollIntoView();
      }

      // Lepas sorotan dari step mana pun sebelumnya (klik beruntun ke syarat
      // yang berbeda) — timer-nya tunggal.
      if (nudgeTimer) clearTimeout(nudgeTimer);
      root.querySelectorAll('.pp-step--nudge').forEach(function (s) { s.classList.remove('pp-step--nudge'); });
      void t.step.offsetWidth; // reflow: restart animasi sorotan
      t.step.classList.add('pp-step--nudge');
      nudgeTimer = setTimeout(function () {
        root.querySelectorAll('.pp-step--nudge').forEach(function (s) { s.classList.remove('pp-step--nudge'); });
      }, 1800);

      if (t.focus) {
        setTimeout(function () {
          try { t.focus.focus({ preventScroll: true }); }
          catch (e) { try { t.focus.focus(); } catch (e2) {} }
        }, smooth ? 320 : 0);
      }
    }

    /**
     * Tokenisasi kartu lewat Midtrans (window.MidtransNew3ds, dimuat dari
     * script midtrans-new-3ds.min.js di product.blade.php) — nomor kartu
     * dikirim LANGSUNG dari browser ke Midtrans, tidak pernah singgah di
     * server ALIGO. token_id yang dikembalikan hanya berlaku ~3 menit
     * (batas dari Midtrans), jadi dipanggil tepat sebelum checkout, bukan
     * lebih awal.
     */
    function getCreditCardToken() {
      return new Promise(function (resolve, reject) {
        window.MidtransNew3ds.getCardToken({
          card_number: state.card.number.replace(/\s+/g, ''),
          card_exp_month: state.card.expMonth.trim(),
          card_exp_year: state.card.expYear.trim(),
          card_cvv: state.card.cvv.trim(),
        }, {
          onSuccess: function (res) { resolve(res.token_id); },
          onFailure: function (res) { reject(new Error((res.status_message) || 'Data kartu ditolak. Periksa kembali nomor/masa berlaku/CVV.')); },
        });
      });
    }

    function handleOrder() {
      if (state.submitting) return;

      var error = validateBeforeOrder();
      if (error) {
        showToast(error);
        guideToUnmet();
        return;
      }

      setSubmitting(true);

      var tokenize = state.paymentGroup === 'credit_card'
        ? getCreditCardToken()
        : Promise.resolve(null);

      tokenize
        .then(function (cardToken) {
          var payload = {
            service_id: state.selectedNominal.id,
            target: state.target.trim(),
            zone: state.zone.trim() || null,
            quantity: quantityRules.enabled ? state.quantity : 1,
            payment_group: state.paymentGroup,
            payment_channel: state.paymentGroup === 'manual_transfer' ? 'manual' : state.paymentMethod,
            manual_transfer_account_id: state.paymentGroup === 'manual_transfer' ? state.manualAccountId : null,
            card_token: cardToken,
          };

          if (!customer) {
            payload.name = state.name.trim();
            payload.email = state.email.trim();
            payload.phone = state.phone.trim();
          }

          return postJSON(detail.checkoutUrl, payload);
        })
        .then(function (body) {
          var data = body.data || {};
          openPayment(data);
        })
        .catch(function (err) {
          showToast(err.message);
        })
        .then(function () {
          setSubmitting(false);
        });
    }

    /* ------------------------------------------------- popup iframe 3DS -- */

    var threeDsModalEl = document.querySelector('[data-role="pp-3ds-modal"]');
    var threeDsFrameEl = threeDsModalEl ? threeDsModalEl.querySelector('[data-role="pp-3ds-frame"]') : null;

    /**
     * Wajib iframe, BUKAN pindah halaman penuh — lihat catatan di
     * product.blade.php. Ini mengikuti persis contoh resmi Midtrans
     * (popupModal.openPopup(redirect_url) pada dokumentasi/README
     * midtrans-nodejs-client & midtrans-python-client mereka).
     */
    function open3dsPopup(url) {
      if (!threeDsModalEl || !threeDsFrameEl) return;
      threeDsFrameEl.src = url;
      threeDsModalEl.hidden = false;
      document.body.style.overflow = 'hidden';
    }

    function close3dsPopup() {
      if (!threeDsModalEl || !threeDsFrameEl) return;
      threeDsModalEl.hidden = true;
      threeDsFrameEl.src = 'about:blank';
      document.body.style.overflow = '';
    }

    /**
     * Pesanan dan tagihannya sudah sah terbit di titik ini (lihat
     * CheckoutController) — redirect_url selalu ada pada respons sukses,
     * menuju halaman /pembayaran/{reference} milik sendiri (bukan Midtrans
     * Snap — lihat App\Http\Controllers\Store\PaymentController).
     *
     * Kartu kredit adalah satu-satunya kanal yang butuh langkah tambahan:
     * three_ds_redirect_url dibuka lewat MidtransNew3ds.authenticate() di
     * DALAM IFRAME (open3dsPopup) — bukan window.location.href. Apa pun
     * hasilnya, pelanggan tetap diarahkan ke halaman pembayaran milik
     * sendiri sesudahnya — status akhirnya ditentukan webhook, bukan
     * callback ini (callback bisa saja tidak sempat jalan kalau pelanggan
     * menutup tab di tengah verifikasi).
     */
    function openPayment(data) {
      if (data.three_ds_redirect_url && window.MidtransNew3ds) {
        window.MidtransNew3ds.authenticate(data.three_ds_redirect_url, {
          performAuthentication: function (redirectUrl) { open3dsPopup(redirectUrl); },
          onSuccess: function () { close3dsPopup(); window.location.href = data.redirect_url; },
          onPending: function () { close3dsPopup(); window.location.href = data.redirect_url; },
          onFailure: function () { close3dsPopup(); window.location.href = data.redirect_url; },
        });
        return;
      }

      if (data.redirect_url) {
        window.location.href = data.redirect_url;
        return;
      }
      showToast('Pesanan dibuat, tapi halaman pembayaran gagal dibuka. Cek email untuk link bayarnya.');
    }

    /* ------------------------------------------------- tab + responsif */

    var desktopQuery = window.matchMedia('(min-width: 1024px)');
    var reduceMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');

    function applyTabUI() {
      var isDesktop = desktopQuery.matches;
      var showTransaksi = isDesktop || state.activeTab === 'transaksi';

      if (transaksiCol) transaksiCol.hidden = !showTransaksi;
      if (sidebarEl) sidebarEl.hidden = !showTransaksi;
      if (keteranganCol) keteranganCol.hidden = isDesktop || state.activeTab !== 'keterangan';
      if (tabTransaksiBtn) tabTransaksiBtn.classList.toggle('is-active', state.activeTab === 'transaksi');
      if (tabKeteranganBtn) tabKeteranganBtn.classList.toggle('is-active', state.activeTab === 'keterangan');

      // Bar CTA bisa jadi baru saja disembunyikan/ditampilkan oleh toggle di
      // atas — perbarui --pp-cta-h supaya WhatsApp/toast ikut menyesuaikan.
      measureCta();
    }

    // Label CTA & tinggi bar berbeda antara mobile dan desktop — hitung ulang
    // saat menyeberangi breakpoint 1024px, dan saat lebar viewport berubah
    // (nama nominal panjang bisa berganti jumlah baris).
    function onViewportChange() {
      applyTabUI();
      renderStickyCta();
    }

    if (tabTransaksiBtn) {
      tabTransaksiBtn.addEventListener('click', function () { state.activeTab = 'transaksi'; applyTabUI(); });
    }
    if (tabKeteranganBtn) {
      tabKeteranganBtn.addEventListener('click', function () { state.activeTab = 'keterangan'; applyTabUI(); });
    }
    if (desktopQuery.addEventListener) desktopQuery.addEventListener('change', onViewportChange);
    else if (desktopQuery.addListener) desktopQuery.addListener(onViewportChange); // Safari < 14

    var ctaResizeRaf = null;
    window.addEventListener('resize', function () {
      if (ctaResizeRaf) cancelAnimationFrame(ctaResizeRaf);
      ctaResizeRaf = requestAnimationFrame(measureCta);
    });

    if (orderButtonEl) orderButtonEl.addEventListener('click', handleOrder);

    if (ccModalEl) {
      ccModalEl.querySelectorAll('[data-role="pp-cc-modal-close"]').forEach(function (el) {
        el.addEventListener('click', closeCardModal);
      });
      ccModalEl.querySelector('[data-role="pp-cc-modal-save"]').addEventListener('click', saveCardModal);
      ccNumberInput.addEventListener('input', function () {
        ccNumberInput.value = formatCardNumberInput(ccNumberInput.value);
      });
      // Enter di field mana pun langsung submit modal, kecuali sedang
      // mengetik nomor kartu (Enter di situ lebih sering salah pencet).
      [ccExpMonthInput, ccExpYearInput, ccCvvInput].forEach(function (input) {
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') saveCardModal(); });
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !ccModalEl.hidden) closeCardModal();
      });
    }

    if (methodModalEl) {
      methodModalEl.querySelectorAll('[data-role="pp-method-modal-close"]').forEach(function (el) {
        el.addEventListener('click', closeMethodModal);
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !methodModalEl.hidden) closeMethodModal();
      });
    }

    /* ----------------------------------------------------------- boot */

    renderAccountStep();
    renderNominalStep();
    renderQuantityStep();
    renderPaymentStep();
    renderContactStep();
    renderOrderSummary();
    applyTabUI();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-js="purchase-panel"]').forEach(initPurchasePanel);
  });
})();