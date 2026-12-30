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
 *                            PaymentController), detail bayar dari Tripay.
 *
 * ADA step "Pilih Pembayaran" (STEP_PAYMENT) — dan ini SUNGGUHAN, beda dari
 * versi statis: kanal (VA/cstore/QRIS/e-wallet/transfer manual) harus dipilih
 * DI SINI, sebelum checkout, karena tiap grup kanal punya minimal transaksi
 * dan biaya layanan sendiri (lihat detail.paymentChannels, dikirim dari
 * App\Support\PaymentChannelCatalog) yang menentukan gross_amount yang
 * ditagihkan. Fee yang dihitung di sini (estimateFee()) MURNI
 * untuk tampilan; App\Services\Payment\PaymentService::quote() menghitung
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
 * atas grid nominal dengan rentang TETAP yang sama untuk semua kategori
 * (lihat PRICE_BRACKETS) — bukan dikelompokkan dari kode provider (kode seperti "MLBR"/"MLPH"/"FFMAX" adalah nama pool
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
    { re: /\bfc\s*points?\b/i,           file: 'fc-mobile-points-icon.webp' },
    { re: /member\w*\s*mingguan/i,       file: 'member-mingguan-icon.webp' },
    { re: /member\w*\s*bulanan/i,        file: 'member-bulanan-icon.webp' },
    { re: /\bcand(?:y|ies)\b/i,          file: 'sausage-man-candies-icon.webp' },
    { re: /\brub(?:y|ies)\b/i,           file: 'metal-slug-ruby-icon.webp' },
    { re: /\bUC\b/i,                     file: 'uc-icon.webp' },
    { re: /\bCP\b/i,                     file: 'codm-cp-icon.webp' },
    { re: /\bNC\b/i,                     file: 'pubg-new-state-nc-icon.webp' },
    { re: /\bVP\b|valorant\s*point|\bvalorant\b/i, file: 'valorant-points-icon.webp' },
    // Diamond TIDAK dicocokkan di sini: server yang memutuskan lewat
    // item.isDiamond (ServiceLabel::mentionsDiamond, per item).
  ];
  var DIAMOND_ICON_FILE = 'aligo-diamond-icon.webp';
  var DEBOUNCE_CHECK_MS = 800;
  // Filter rentang harga baru ditampilkan kalau satu grup nominal punya lebih
  // Tampilkan filter harga hanya jika produk memiliki minimal 15 nominal aktif
  // yang benar-benar tersedia di storefront.
  var NOMINAL_FILTER_THRESHOLD = 15;
  // Rentang harga filter nominal: tetap untuk semua kategori.
  // min/max keduanya inklusif; item tepat di batas masuk rentang bawahnya
  // (250.000 -> "100.000–250.000"), kecuali batas rentang pertama (< 100.000).
  var PRICE_BRACKETS = [
    { key: 'lt100',   label: '< Rp100.000',       min: null,   max: 99999 },
    { key: '100-250', label: 'Rp100.000–250.000', min: 100000, max: 250000 },
    { key: '250-500', label: 'Rp250.000–500.000', min: 250001, max: 500000 },
    { key: 'gt500',   label: '> Rp500.000',       min: 500001, max: null }
  ];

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

  function formatForeignFromIDR(idrValue, currency) {
    if (!currency || !currency.rateIdrPerUnit || currency.rateIdrPerUnit <= 0) {
      return '';
    }
    var n = Number(idrValue) || 0;
    if (n <= 0) {
      return currency.symbol + ' 0';
    }
    var decimals = Math.max(0, parseInt(currency.decimals, 10) || 0);
    var factor = Math.pow(10, decimals);
    var converted = Math.ceil((n / Number(currency.rateIdrPerUnit)) * factor - 1e-9) / factor;
    var formatted = new Intl.NumberFormat('en-US', {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals,
    }).format(converted);
    return currency.symbol + ' ' + formatted;
  }

  function formatDisplayMoney(idrValue, currency) {
    if (currency && currency.rateIdrPerUnit && currency.rateIdrPerUnit > 0) {
      return formatForeignFromIDR(idrValue, currency);
    }
    return 'Rp ' + formatIDR(idrValue);
  }

  function formatBracketLabel(bracket, currency) {
    if (!currency || !currency.rateIdrPerUnit || currency.rateIdrPerUnit <= 0) {
      return bracket.label;
    }
    if (bracket.min == null && bracket.max != null) {
      return '< ' + formatForeignFromIDR(bracket.max + 1, currency);
    }
    if (bracket.min != null && bracket.max != null) {
      return formatForeignFromIDR(bracket.min, currency) + '–' + formatForeignFromIDR(bracket.max, currency);
    }
    if (bracket.min != null && bracket.max == null) {
      return '> ' + formatForeignFromIDR(bracket.min - 1, currency);
    }
    return bracket.label;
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
  function nominalIconFile(item, kind) {
    if (kind !== 'game') {
      return '';
    }
    var text = String(item && item.name != null ? item.name : '');
    var file = '';
    // Ikon Pass khusus Mobile Legends: server yang memutuskan (kategori + nama
    // item, ServiceLabel::mlbbPassIcon) — bukan dicocokkan dari nama di sini.
    if (item && item.passIcon) {
      file = item.passIcon;
    }
    // Mata uang spesifik (UC, CP, ...) menang atas flag diamond.
    for (var i = 0; !file && i < NOMINAL_ICON_RULES.length; i++) {
      if (NOMINAL_ICON_RULES[i].re.test(text)) {
        file = NOMINAL_ICON_RULES[i].file;
        break;
      }
    }
    if (!file && item && item.isDiamond) {
      file = DIAMOND_ICON_FILE;
    }
    return file;
  }

  function nominalIconHtml(item, kind) {
    var file = nominalIconFile(item, kind);
    return file
      ? '<img src="' + NOMINAL_ICON_BASE + file + '" alt="" class="pp-nominal-btn__icon"> '
      : '';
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

  var MSG_OUTAGE = 'Layanan sedang mengalami gangguan. Silakan coba lagi beberapa saat lagi.';
  var MSG_NETWORK = 'Koneksi terputus. Periksa koneksi internet Anda, lalu coba lagi.';
  var MSG_SESSION = 'Sesi Anda telah berakhir. Muat ulang halaman lalu coba lagi.';
  var MSG_GENERIC = 'Terjadi kesalahan. Silakan coba lagi beberapa saat lagi.';

  // Pesan validasi bawaan Laravel berbahasa Inggris ("The zone field is
  // required."). Jangan ditampilkan apa adanya.
  var ENGLISH_HINT = /\b(the|field|must|be|is|are|selected|invalid|required|may not|greater|less|characters)\b/i;

  /**
   * Membaca body respons Laravel apa pun status-nya, lalu menentukan pesan
   * yang AMAN untuk pengguna. Yang dipercaya hanya pesan 422/429 dari server
   * (aturan validasi/bisnis berbahasa Indonesia). Status 5xx, jaringan putus,
   * dan sesi kedaluwarsa tidak pernah meneruskan teks dari server/browser
   * ("Server Error", "Failed to fetch", pesan exception saat debug, dst.).
   *
   * @param {{serverMessage?: string}} [opts] serverMessage: pesan untuk 5xx
   *   yang sesuai konteks (mis. pemrosesan pesanan).
   */
  function postJSON(url, payload, opts) {
    var serverMessage = (opts && opts.serverMessage) || MSG_OUTAGE;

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

        var isMaintenance = response.status === 503 && Boolean(body && (body.checkout_disabled || body.maintenance));
        var message;
        if (response.status === 419) {
          message = MSG_SESSION;
        } else if (isMaintenance) {
          message = (typeof body.message === 'string' && body.message.trim() !== '')
            ? body.message.trim()
            : 'Checkout sedang dinonaktifkan sementara karena maintenance. Silakan coba beberapa saat lagi.';
        } else if (response.status === 422 || response.status === 429) {
          message = body.message;
          if (body.errors) {
            var first = Object.keys(body.errors)[0];
            if (first && body.errors[first] && body.errors[first][0]) {
              message = body.errors[first][0];
            }
          }
          if (!message || ENGLISH_HINT.test(message)) message = MSG_GENERIC;
        } else if (response.status >= 500) {
          message = serverMessage;
        } else {
          message = MSG_GENERIC;
        }

        var error = new Error(message);
        error.status = response.status;
        error.retryable = Boolean(body && body.retryable);
        error.retryAfter = body && body.retry_after ? Number(body.retry_after) : 0;
        if (isMaintenance) {
          error.isMaintenance = true;
          error.checkoutDisabled = Boolean(body.checkout_disabled);
        }
        throw error;
      });
    }, function () {
      // fetch() menolak hanya saat jaringan gagal — pesan aslinya
      // ("Failed to fetch", "Load failed") tidak berguna bagi pengguna.
      var error = new Error(MSG_NETWORK);
      error.network = true;
      throw error;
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
      region: null,
      checking: false,
      recheckPending: false,
      submitting: false,
      activeTab: 'transaksi',
      priceFilterKey: null,
      paymentGroup: null,
      paymentMethod: null,
      manualAccountId: null,
      // Transfer manual butuh satu popup info (waktu proses) sebelum order
      // benar-benar dibuat — true berarti popup itu sudah ditutup user pada
      // sesi pemilihan grup "manual_transfer" saat ini. Direset di
      // selectPaymentGroup() setiap kali grup pembayaran (di)pilih ulang,
      // termasuk memilih manual_transfer lagi setelah sempat pindah ke grup
      // lain. Lihat handleOrder()/openManualConfirmModal().
      manualConfirmed: false,
      // Kunci idempotency untuk SATU aksi "Bayar": dipakai ulang pada retry
      // (timeout/jaringan) supaya server tidak membuat pesanan kedua, dan
      // diganti bila isi pesanan berubah.
      checkoutKey: null,
      checkoutFingerprint: null,
      // Kode unik pembayaran manual (1..manualUniqueCodeMax): dihitung sekali
      // untuk kombinasi nominal+jumlah+kanal manual aktif, dilipat langsung ke
      // Total Transfer di ringkasan checkout, dan dikirim ke server sebagai
      // preferred_unique_code agar nominal akhir konsisten di seluruh alur.
      uniqueCode: null,
      uniqueCodeKey: null,
      // Voucher: potongan hanya dihitung bila hasil cek server masih cocok dengan produk,
      // jumlah, dan email saat ini (key); server memvalidasi ulang saat checkout.
      voucher: { code: '', ok: null, discount: 0, key: null, message: '', loading: false },
    };

    var hasZoneField = Boolean(detail.zoneLabel);
    var zoneOptions = Array.isArray(detail.zoneOptions) ? detail.zoneOptions : [];
    var canCheckId = Boolean(detail.nicknameUrl);
    var requireCheck = Boolean(detail.requireCheck) && canCheckId;
    var isPlnInquiry = Boolean(detail.isPlnInquiry) && canCheckId;
    var plnPostpaid = detail.plnPostpaid && typeof detail.plnPostpaid === 'object' ? detail.plnPostpaid : null;
    var plnMode = plnPostpaid ? 'postpaid' : 'token'; // dedicated page mode
    var lastPostpaidBill = null;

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

    // Grup metode pembayaran yang kartunya sedang terbuka (accordion) — UI-only,
    // bukan bagian dari state pesanan (lihat renderPaymentStep()).
    var expandedPayGroup = null;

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

    /**
     * Pemisahan tegas empat status UI produk:
     * - outOfStock    : stok benar-benar habis -> kartu non-interaktif, tidak bisa dipilih.
     * - orderLocked   : fulfillment provider belum aktif -> kartu TETAP bisa dipilih
     *                   untuk eksplorasi & kelengkapan form; backend tetap menolak
     *                   checkout saat fulfillment OFF.
     * - selected      : nominal valid (!outOfStock) sedang dipilih pengguna.
     * - checkoutReady : nominal valid dipilih DAN seluruh data wajib lengkap & valid.
     */
    function isOutOfStock(item) {
      if (!item) return true;
      return item.outOfStock !== undefined ? !!item.outOfStock : !!item.soldOut;
    }

    function isOrderLocked(item) {
      return Boolean(item && item.orderLocked);
    }

    function isNominalSelected(item) {
      return Boolean(
        item &&
        !isOutOfStock(item) &&
        state.selectedNominal &&
        String(state.selectedNominal.id) === String(item.id)
      );
    }

    function isValidEmail(value) {
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value || '').trim());
    }

    function isValidPhone(value) {
      var raw = String(value || '').trim();
      if (!raw || !/^[0-9+\-\s()]+$/.test(raw)) return false;
      var digits = raw.replace(/\D+/g, '');
      return digits.length >= 8 && digits.length <= 20;
    }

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

    function baseTotal() {
      if (!state.selectedNominal) return 0;
      // Harga Sosial Media per 1000 unit (priceUnit) — sama dengan VipService::sellPriceFor().
      return Math.ceil(state.selectedNominal.price * state.quantity / (state.selectedNominal.priceUnit || 1));
    }

    function voucherKey() {
      return state.selectedNominal
        ? [state.selectedNominal.id, state.quantity, (state.email || '').trim().toLowerCase()].join('|')
        : null;
    }

    function voucherDiscount() {
      return state.voucher.ok && state.voucher.key === voucherKey() ? state.voucher.discount : 0;
    }

    function total() {
      return Math.max(0, baseTotal() - voucherDiscount());
    }

    /**
     * Estimasi biaya layanan — MURNI untuk tampilan (lihat catatan besar di
     * kepala berkas ini). Aturan = flat + persen; metode boleh punya aturan
     * sendiri (Alfamart/Indomaret), selain itu mengikuti aturan grupnya.
     */
    function feeRule(group, methodCode) {
      var rule = paymentChannels[group];
      if (!rule) return null;
      if (methodCode) {
        var method = (rule.methods || []).filter(function (m) { return m.code === methodCode; })[0];
        if (method && method.fee) return method.fee;
      }
      return rule.fee || null;
    }

    function feeFromRule(rule) {
      if (!rule) return 0;
      var flat = rule.flat || 0;
      var pct = rule.percent || 0;
      var base = total();
      if (pct <= 0 || base <= 0) return flat;
      var rate = pct / 100;
      if (rate >= 1) return flat;
      return Math.max(0, Math.ceil((base + flat) / (1 - rate)) - base);
    }

    function estimateFee(group, methodCode) {
      if (methodCode === undefined && group === state.paymentGroup) methodCode = state.paymentMethod;
      return feeFromRule(feeRule(group, methodCode));
    }

    /**
     * true hanya bila user sudah memilih CHANNEL KONKRET di dalam grup yang
     * sedang aktif — bukan cuma membuka/expand kartu grupnya (toggleGroup()
     * men-set state.paymentGroup begitu kartu dibuka, sebelum tile mana pun
     * diklik). Dipakai murni untuk gerbang tampilan total/biaya (grandTotal,
     * ctaSummaryHtml, renderOrderSummary) — grup dengan >1 opsi (mis. VA
     * banyak bank, atau cstore Alfamart/Indomaret yang fee-nya BEDA per
     * metode, lihat PaymentSetting::feeRuleFor) sebelumnya menampilkan fee
     * level-grup yang belum tentu sama dengan channel yang akhirnya dipilih.
     * Grup 1-opsi tetap true sejak kartu dibuka karena selectPaymentGroup()
     * sudah auto-mengisi paymentMethod/manualAccountId untuk kasus itu.
     */
    function hasConcretePaymentChannel() {
      if (!state.paymentGroup) return false;
      return state.paymentGroup === 'manual_transfer'
        ? Boolean(state.manualAccountId)
        : Boolean(state.paymentMethod);
    }

    var serverUniqueCodes = Object.assign({}, detail.initialUniqueCodes || {});
    var quoteFetchKey = null;

    function manualScopeKey() {
      if (!state.paymentGroup || !isManualPaymentGroup(state.paymentGroup)) return null;
      if (state.paymentGroup === 'qris_manual') return 'qris_manual:0';
      return state.manualAccountId ? ('manual_transfer:' + String(state.manualAccountId)) : null;
    }

    function fetchServerUniqueCode(scopeKey) {
      if (!detail.quoteUrl || !state.selectedNominal || !scopeKey || quoteFetchKey === scopeKey) return;
      quoteFetchKey = scopeKey;

      var payload = {
        service_id: state.selectedNominal.id,
        quantity: state.quantity,
        payment_group: state.paymentGroup,
        payment_channel: state.paymentGroup === 'manual_transfer' ? 'manual' : state.paymentMethod,
      };
      if (state.paymentGroup === 'manual_transfer' && state.manualAccountId) {
        payload.manual_transfer_account_id = state.manualAccountId;
      }
      if (state.voucher && state.voucher.code) {
        payload.voucher_code = state.voucher.code;
      }

      fetch(detail.quoteUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(payload),
      })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (json) {
          if (json && Number(json.unique_code) > 0) {
            serverUniqueCodes[scopeKey] = Number(json.unique_code);
            state.uniqueCode = Number(json.unique_code);
            state.uniqueCodeKey = scopeKey;
            renderOrderSummary();
          }
        })
        .catch(function () { /* server tetap menentukan kode saat submit */ })
        .finally(function () {
          if (quoteFetchKey === scopeKey) quoteFetchKey = null;
        });
    }

    function manualUniqueCode() {
      if (!state.selectedNominal || !hasConcretePaymentChannel() || !isManualPaymentGroup(state.paymentGroup)) {
        state.uniqueCode = null;
        state.uniqueCodeKey = null;
        return 0;
      }
      var scopeKey = manualScopeKey();
      if (!scopeKey) return 0;

      var reserved = Number(serverUniqueCodes[scopeKey] || 0);
      if (reserved > 0) {
        state.uniqueCode = reserved;
        state.uniqueCodeKey = scopeKey;
        return reserved;
      }

      // Belum ada di initialUniqueCodes -> minta reservasi resmi ke server.
      fetchServerUniqueCode(scopeKey);
      return state.uniqueCodeKey === scopeKey && state.uniqueCode ? state.uniqueCode : 0;
    }

    function grandTotal() {
      if (!hasConcretePaymentChannel()) return total();
      return total() + estimateFee(state.paymentGroup) + manualUniqueCode();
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
      // Pengecekan username berjalan otomatis (debounce 800 ms) begitu seluruh
      // field wajib terisi. Tidak ada tombol manual Cek Username.
      var statusHtml = canCheckId
        ? '<div class="pp-check-id__status" data-role="pp-check-id-status" aria-live="polite" hidden></div>'
        : '';

      var guide = detail.accountGuide && typeof detail.accountGuide === 'object' ? detail.accountGuide : null;
      var guideIconBtn = guide
        ? '<button type="button" class="pp-guide-trigger" data-role="pp-guide-open" ' +
            'aria-label="Panduan pengisian data akun" title="Panduan" ' +
            'style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;margin-left:6px;' +
            'border-radius:9999px;border:1px solid rgba(56,189,248,0.6);background:rgba(56,189,248,0.12);color:#38BDF8;' +
            'font-size:11px;font-weight:700;line-height:1;cursor:pointer;vertical-align:middle;padding:0;">i</button>'
        : '';

      // Voucher/kode: tidak ada field yang perlu diisi; panduan hanya melalui tombol modal Panduan.
      var fieldsHtml = noTarget
        ? (guide
            ? '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">' +
                '<button type="button" class="pp-guide-trigger" data-role="pp-guide-open" ' +
                  'style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;' +
                  'border:1px solid rgba(56,189,248,0.45);background:rgba(56,189,248,0.1);color:#38BDF8;' +
                  'font-size:12.5px;font-weight:600;cursor:pointer;white-space:nowrap;">' +
                  '<span style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:9999px;border:1px solid currentColor;font-size:10px;font-weight:700;">i</span>' +
                  'Panduan</button>' +
              '</div>'
            : '')
        : '<div class="pp-field-grid">' +
            '<div>' +
            '<label for="ppTarget" class="pp-field__label" style="display:inline-flex;align-items:center;">' +
              '<span>' + escapeHtml(detail.idLabel) + '</span>' + guideIconBtn +
            '</label>' +
            (isPlnInquiry
              ? '<div class="pp-input-wrap">' +
                  '<input id="ppTarget" type="text" inputmode="numeric" data-role="pp-target" class="pp-input pp-input--pln" autocomplete="off" placeholder="' +
                  escapeHtml(detail.idPlaceholder || 'Masukkan ' + detail.idLabel) + '">' +
                  '<span class="pp-input-spinner" data-role="pp-pln-spinner" aria-hidden="true" hidden></span>' +
                '</div>'
              : '<input id="ppTarget" type="text" data-role="pp-target" class="pp-input" autocomplete="off" placeholder="' +
                escapeHtml(detail.idPlaceholder || 'Masukkan ' + detail.idLabel) + '">'
            ) +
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

      // Halaman khusus Tagihan Listrik PLN (/produk/pln-pascabayar): sembunyikan grid nominal token.
      if (isPlnInquiry && plnPostpaid && nominalStepEl) {
        nominalStepEl.hidden = true;
      }

      renderAccountNotice();

      var guideBtn = accountStepEl.querySelector('[data-role="pp-guide-open"]');
      if (guideBtn && guide) {
        guideBtn.addEventListener('click', function () {
          openAccountGuideModal(guide);
        });
      }

      var targetInput = accountStepEl.querySelector('[data-role="pp-target"]');
      if (targetInput) {
        targetInput.value = state.target;
        var syncTarget = function (e) {
          if (state.target !== e.target.value) {
            state.target = e.target.value;
            onAccountFieldChanged();
          }
        };
        targetInput.addEventListener('input', syncTarget);
        targetInput.addEventListener('change', syncTarget);
      }

      // Field kedua: dropdown Server/Region -> custom listbox; selain itu
      // kolom teks biasa (Zone ID / Server bebas / Nama Profil).
      wireZoneCombo(accountStepEl);

      var zoneInput = accountStepEl.querySelector('input[data-role="pp-zone"]');
      if (zoneInput) {
        zoneInput.value = state.zone;
        var syncZone = function (e) {
          if (state.zone !== e.target.value) {
            state.zone = e.target.value;
            onAccountFieldChanged();
          }
        };
        zoneInput.addEventListener('input', syncZone);
        zoneInput.addEventListener('change', syncZone);
      }
    }

    function openAccountGuideModal(guide) {
      var existing = document.getElementById('pp-account-guide-modal');
      if (existing) existing.remove();

      var fields = Array.isArray(guide.fields) ? guide.fields : [];
      var steps = Array.isArray(guide.steps) ? guide.steps : [];

      var fieldsHtml = fields.length
        ? '<div style="margin-bottom:14px;">' +
            '<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#94A3B8;margin-bottom:6px;">Data yang Diperlukan</div>' +
            '<div style="display:flex;flex-wrap:wrap;gap:6px;">' +
              fields.map(function (f) {
                return '<span style="display:inline-block;padding:4px 10px;border-radius:9999px;background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.35);color:#E0F2FE;font-size:12px;font-weight:600;">' + escapeHtml(f) + '</span>';
              }).join('') +
            '</div>' +
          '</div>'
        : '';

      var exampleHtml = guide.example
        ? '<div style="margin-bottom:14px;padding:10px 12px;border-radius:10px;background:#0B101B;border:1px solid rgba(148,163,184,0.2);">' +
            '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#94A3B8;margin-bottom:4px;">Contoh Pengisian</div>' +
            '<div style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px;color:#38BDF8;word-break:break-word;">' + escapeHtml(guide.example) + '</div>' +
          '</div>'
        : '';

      var stepsHtml = steps.length
        ? '<div style="margin-bottom:14px;">' +
            '<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#94A3B8;margin-bottom:8px;">Cara Menemukan Data Akun</div>' +
            '<ol style="margin:0;padding-left:18px;display:flex;flex-direction:column;gap:6px;color:#E2E8F0;font-size:13.5px;line-height:1.55;">' +
              steps.map(function (s) {
                return '<li>' + escapeHtml(s) + '</li>';
              }).join('') +
            '</ol>' +
          '</div>'
        : '';

      var noteHtml = guide.note
        ? '<div style="padding:10px 12px;border-radius:10px;background:rgba(245,158,11,0.1);border:1px solid rgba(245,158,11,0.3);color:#FDE68A;font-size:12.5px;line-height:1.5;">' +
            '<strong style="color:#FBBF24;">Catatan:</strong> ' + escapeHtml(guide.note) +
          '</div>'
        : '';

      var overlay = document.createElement('div');
      overlay.id = 'pp-account-guide-modal';
      overlay.setAttribute('role', 'dialog');
      overlay.setAttribute('aria-modal', 'true');
      overlay.setAttribute('aria-labelledby', 'pp-guide-modal-title');
      overlay.style.cssText =
        'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;' +
        'padding:16px;background:rgba(5,8,15,0.78);backdrop-filter:blur(4px);';

      overlay.innerHTML =
        '<div data-role="pp-guide-card" style="width:100%;max-width:480px;max-height:88vh;overflow-y:auto;' +
          'border-radius:16px;background:#121722;border:1px solid #263044;box-shadow:0 24px 60px rgba(0,0,0,0.55);' +
          'color:#F8FAFC;font-family:inherit;">' +
          '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid #1E293B;">' +
            '<div>' +
              '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#38BDF8;">Panduan</div>' +
              '<h3 id="pp-guide-modal-title" style="margin:2px 0 0;font-size:16px;font-weight:700;color:#F8FAFC;">' + escapeHtml(guide.title || 'Panduan Data Akun') + '</h3>' +
            '</div>' +
            '<button type="button" data-role="pp-guide-close" aria-label="Tutup panduan" ' +
              'style="width:32px;height:32px;border-radius:8px;border:1px solid #263044;background:#1A2233;color:#CBD5E1;font-size:18px;line-height:1;cursor:pointer;">&times;</button>' +
          '</div>' +
          '<div style="padding:18px 20px;">' +
            fieldsHtml +
            exampleHtml +
            stepsHtml +
            noteHtml +
          '</div>' +
          '<div style="padding:12px 20px 16px;display:flex;justify-content:flex-end;border-top:1px solid #1E293B;">' +
            '<button type="button" data-role="pp-guide-close" ' +
              'style="padding:8px 18px;border-radius:8px;border:none;background:#2563EB;color:#FFFFFF;font-size:13px;font-weight:600;cursor:pointer;">Mengerti</button>' +
          '</div>' +
        '</div>';

      function closeModal() {
        document.removeEventListener('keydown', onKeyDown);
        overlay.remove();
      }
      function onKeyDown(e) {
        if (e.key === 'Escape') closeModal();
      }

      overlay.addEventListener('click', function (e) {
        if (e.target === overlay) closeModal();
      });
      var closeBtns = overlay.querySelectorAll('[data-role="pp-guide-close"]');
      for (var i = 0; i < closeBtns.length; i++) {
        closeBtns[i].addEventListener('click', closeModal);
      }
      document.addEventListener('keydown', onKeyDown);
      document.body.appendChild(overlay);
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
        el.replaceChildren();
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
    var lastVerifiedPlnDigits = null;

    function normalizePlnDigits(value) {
      return String(value || '').replace(/[\s-]+/g, '');
    }

    function isPlnFormatReady(value) {
      return /^\d{11,12}$/.test(normalizePlnDigits(value));
    }

    function setPlnSpinner(visible) {
      if (!isPlnInquiry) return;
      var spinner = accountStepEl.querySelector('[data-role="pp-pln-spinner"]');
      if (spinner) spinner.hidden = !visible;
    }

    /** Dipanggil tiap ID/Server berubah. Membatalkan verifikasi sebelumnya —
     *  kalau tidak, pelanggan bisa cek ID A lalu mengganti ke ID B dan tetap
     *  lolos — lalu menjadwalkan cek ulang otomatis bila datanya sudah
     *  lengkap. */
    function onAccountFieldChanged() {
      if (checkIdTimer) clearTimeout(checkIdTimer);
      checkIdTimer = null;

      if (isPlnInquiry) {
        var currentDigits = normalizePlnDigits(state.target);
        // Jangan request ulang jika nomor yang sama sudah berhasil diverifikasi.
        if (state.idVerified && lastVerifiedPlnDigits !== null && currentDigits === lastVerifiedPlnDigits) {
          return;
        }
        // Batalkan / abaikan response request lama yang masih berjalan.
        checkSeq++;
        state.checking = false;
        state.recheckPending = false;
        setPlnSpinner(false);
        lastVerifiedPlnDigits = null;
      }

      if (state.idVerified || state.nickname || lastPostpaidBill) {
        state.idVerified = false;
        state.nickname = null;
        state.region = null;
        if (isPlnInquiry && plnMode === 'postpaid') {
          lastPostpaidBill = null;
          state.selectedNominal = null;
          renderPaymentStep();
        }
      }

      // Perbarui ringkasan pesanan (termasuk nickname yang baru direset) dan
      // status tombol checkout secara otomatis tanpa merender ulang grid nominal.
      renderOrderSummary();

      if (!canCheckId || accountMissing()) {
        renderCheckStatus(null);
        return;
      }

      renderCheckStatus(null);

      // Token PLN: hanya jadwalkan auto-check jika 11-12 digit angka valid.
      if (isPlnInquiry && !isPlnFormatReady(state.target)) {
        return;
      }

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
        el.replaceChildren();
        el.className = 'pp-check-id__status';
        return;
      }

      el.hidden = false;
      el.className = 'pp-check-id__status is-' + status.type;

      if (status.type === 'ok' && status.bill) {
        var bill = status.bill;
        el.innerHTML =
          '<div class="pp-check-card pp-check-card--ok pp-check-card--bill">' +
            '<div class="pp-check-card__head">' +
              '<span class="pp-check-card__icon pp-check-card__icon--ok" aria-hidden="true">' +
                '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' +
                  '<circle cx="10" cy="10" r="8.2"></circle>' +
                  '<path d="M6.6 10.2l2.3 2.3 4.6-4.8"></path>' +
                '</svg>' +
              '</span>' +
              '<div class="pp-check-card__identity">' +
                '<span class="pp-check-card__eyebrow">Tagihan PLN Pascabayar ditemukan</span>' +
                '<strong class="pp-check-card__username">' + escapeHtml(bill.customer_name || '-') + '</strong>' +
              '</div>' +
            '</div>' +
            '<dl class="pp-bill-details">' +
              '<div><dt>ID Pelanggan</dt><dd>' + escapeHtml(bill.customer_no || '-') + '</dd></div>' +
              '<div><dt>Periode Tagihan</dt><dd>' + escapeHtml(bill.period || '-') + '</dd></div>' +
              (bill.segment_power ? '<div><dt>Tarif / Daya</dt><dd>' + escapeHtml(bill.segment_power) + '</dd></div>' : '') +
              '<div><dt>Jumlah Tagihan</dt><dd>' + formatRp(bill.bill_amount || 0) + '</dd></div>' +
              '<div><dt>Biaya Admin</dt><dd>' + formatRp(bill.admin_fee || 0) + '</dd></div>' +
              '<div class="pp-bill-details__total"><dt>Total Pembayaran</dt><dd>' + formatRp(bill.total_amount || 0) + '</dd></div>' +
            '</dl>' +
            '<div class="pp-check-card__note">' +
              '<span class="pp-check-card__warn-icon" aria-hidden="true">' +
                '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' +
                  '<path d="M9.13 3.85L2.35 15.5a1 1 0 0 0 .87 1.5h13.56a1 1 0 0 0 .87-1.5L10.87 3.85a1 1 0 0 0-1.74 0Z"></path>' +
                  '<path d="M10 8v3.6"></path>' +
                  '<circle cx="10" cy="14.2" r="0.75" fill="currentColor" stroke="none"></circle>' +
                '</svg>' +
              '</span>' +
              '<span>Pastikan nama pelanggan dan rincian tagihan PLN sudah sesuai sebelum melanjutkan pembayaran.</span>' +
            '</div>' +
          '</div>';
        return;
      }

      var REGION_FLAG_SVGS = {
        ID: '<rect width="36" height="18" fill="#CE1126"/><rect y="18" width="36" height="18" fill="#FFFFFF"/>',
        MY: '<rect width="36" height="36" fill="#FFFFFF"/><rect y="0" width="36" height="2.6" fill="#CC0001"/><rect y="5.14" width="36" height="2.6" fill="#CC0001"/><rect y="10.28" width="36" height="2.6" fill="#CC0001"/><rect y="15.42" width="36" height="2.6" fill="#CC0001"/><rect y="20.56" width="36" height="2.6" fill="#CC0001"/><rect y="25.70" width="36" height="2.6" fill="#CC0001"/><rect y="30.84" width="36" height="5.16" fill="#CC0001"/><rect x="0" y="0" width="19" height="19" fill="#010066"/><circle cx="9.2" cy="10.2" r="5.0" fill="#FFCC00"/><circle cx="10.8" cy="10.2" r="4.1" fill="#010066"/><circle cx="14.6" cy="10.2" r="2.2" fill="#FFCC00"/>',
        SG: '<rect width="36" height="18" fill="#EF3340"/><rect y="18" width="36" height="18" fill="#FFFFFF"/><circle cx="12.2" cy="11.2" r="5.0" fill="#FFFFFF"/><circle cx="14.0" cy="11.2" r="4.2" fill="#EF3340"/><circle cx="18.6" cy="8.2" r="1.05" fill="#FFFFFF"/><circle cx="16.2" cy="10.1" r="1.05" fill="#FFFFFF"/><circle cx="21.0" cy="10.1" r="1.05" fill="#FFFFFF"/><circle cx="17.1" cy="13.0" r="1.05" fill="#FFFFFF"/><circle cx="20.1" cy="13.0" r="1.05" fill="#FFFFFF"/>',
        TH: '<rect width="36" height="36" fill="#A51931"/><rect y="6" width="36" height="24" fill="#F4F5F8"/><rect y="12" width="36" height="12" fill="#2D2A4A"/>',
        JP: '<rect width="36" height="36" fill="#FFFFFF"/><circle cx="18" cy="18" r="8.2" fill="#BC002D"/>',
        KR: '<rect width="36" height="36" fill="#FFFFFF"/><path d="M18 10 A8 8 0 0 1 18 26 A4 4 0 0 1 18 18 A4 4 0 0 0 18 10 Z" fill="#CD2E3A"/><path d="M18 26 A8 8 0 0 1 18 10 A4 4 0 0 1 18 18 A4 4 0 0 0 18 26 Z" fill="#0047A0"/><g stroke="#111827" stroke-width="1.4" stroke-linecap="butt"><line x1="6.5" y1="10.5" x2="11.0" y2="6.0"/><line x1="8.3" y1="12.3" x2="12.8" y2="7.8"/><line x1="25.0" y1="6.0" x2="29.5" y2="10.5"/><line x1="23.2" y1="7.8" x2="27.7" y2="12.3"/><line x1="6.5" y1="25.5" x2="11.0" y2="30.0"/><line x1="8.3" y1="23.7" x2="12.8" y2="28.2"/><line x1="25.0" y1="30.0" x2="29.5" y2="25.5"/><line x1="23.2" y1="28.2" x2="27.7" y2="23.7"/></g>',
        PH: '<rect width="36" height="18" fill="#0038A8"/><rect y="18" width="36" height="18" fill="#CE1126"/><polygon points="0,0 18,18 0,36" fill="#FFFFFF"/><circle cx="7" cy="18" r="3.4" fill="#FCD116"/>',
        VN: '<rect width="36" height="36" fill="#DA251D"/><polygon points="18,9 20.5,16.5 28.5,16.5 22,21 24.5,28.5 18,24 11.5,28.5 14,21 7.5,16.5 15.5,16.5" fill="#FFFF00"/>',
        CN: '<rect width="36" height="36" fill="#DE2910"/><polygon points="11,7 12.6,12 17.8,12 13.6,15 15.2,20 11,17 6.8,20 8.4,15 4.2,12 9.4,12" fill="#FFDE00"/>',
        TW: '<rect width="36" height="36" fill="#FE0000"/><rect width="18" height="18" fill="#000095"/><circle cx="9" cy="9" r="4.5" fill="#FFFFFF"/>',
        HK: '<rect width="36" height="36" fill="#DE2910"/><circle cx="18" cy="18" r="6" fill="#FFFFFF"/>',
        BR: '<rect width="36" height="36" fill="#009C3B"/><polygon points="18,5 32,18 18,31 4,18" fill="#FFDF00"/><circle cx="18" cy="18" r="6.2" fill="#002776"/>',
        RU: '<rect width="36" height="12" fill="#FFFFFF"/><rect y="12" width="36" height="12" fill="#0039A6"/><rect y="24" width="36" height="12" fill="#D52B1E"/>',
        TR: '<rect width="36" height="36" fill="#E30A17"/><circle cx="15.5" cy="18" r="7" fill="#FFFFFF"/><circle cx="17.5" cy="18" r="5.5" fill="#E30A17"/><polygon points="22.5,14.5 23.8,17.2 26.8,17.5 24.5,19.4 25.2,22.3 22.5,20.8 19.8,22.3 20.5,19.4 18.2,17.5 21.2,17.2" fill="#FFFFFF"/>',
        US: '<rect width="36" height="36" fill="#FFFFFF"/><rect y="0" width="36" height="2.8" fill="#B22234"/><rect y="5.5" width="36" height="2.8" fill="#B22234"/><rect y="11" width="36" height="2.8" fill="#B22234"/><rect y="16.6" width="36" height="2.8" fill="#B22234"/><rect y="22.1" width="36" height="2.8" fill="#B22234"/><rect y="27.7" width="36" height="2.8" fill="#B22234"/><rect y="33.2" width="36" height="2.8" fill="#B22234"/><rect width="18" height="19.4" fill="#3C3B6E"/>',
        GB: '<rect width="36" height="36" fill="#012169"/><path d="M0,0 L36,36 M36,0 L0,36" stroke="#FFFFFF" stroke-width="6"/><path d="M0,0 L36,36 M36,0 L0,36" stroke="#C8102E" stroke-width="3"/><path d="M18,0 V36 M0,18 H36" stroke="#FFFFFF" stroke-width="9"/><path d="M18,0 V36 M0,18 H36" stroke="#C8102E" stroke-width="5"/>',
        AU: '<rect width="36" height="36" fill="#00008B"/><rect width="18" height="18" fill="#012169"/><path d="M9,0 V18 M0,9 H18" stroke="#FFFFFF" stroke-width="4"/><path d="M9,0 V18 M0,9 H18" stroke="#C8102E" stroke-width="2.2"/><circle cx="26" cy="14" r="2.1" fill="#FFFFFF"/><circle cx="26" cy="25" r="2.6" fill="#FFFFFF"/>',
        IN: '<rect width="36" height="12" fill="#FF9933"/><rect y="12" width="36" height="12" fill="#FFFFFF"/><rect y="24" width="36" height="12" fill="#138808"/><circle cx="18" cy="18" r="4" fill="none" stroke="#000080" stroke-width="1.4"/>',
        DE: '<rect width="36" height="12" fill="#000000"/><rect y="12" width="36" height="12" fill="#DD0000"/><rect y="24" width="36" height="12" fill="#FFCE00"/>',
        FR: '<rect width="12" height="36" fill="#002395"/><rect x="12" width="12" height="36" fill="#FFFFFF"/><rect x="24" width="12" height="36" fill="#ED2939"/>',
        CA: '<rect width="9" height="36" fill="#FF0000"/><rect x="9" width="18" height="36" fill="#FFFFFF"/><rect x="27" width="9" height="36" fill="#FF0000"/><polygon points="18,10 20,16 25,16 21,19.5 22.5,25 18,22 13.5,25 15,19.5 11,16 16,16" fill="#FF0000"/>',
        MX: '<rect width="12" height="36" fill="#006847"/><rect x="12" width="12" height="36" fill="#FFFFFF"/><rect x="24" width="12" height="36" fill="#CE1126"/><circle cx="18" cy="18" r="3.2" fill="#8B5A2B"/>',
        SA: '<rect width="36" height="36" fill="#006C35"/><rect x="8" y="15" width="20" height="3" rx="1.5" fill="#FFFFFF"/><rect x="11" y="21" width="14" height="2" rx="1" fill="#FFFFFF"/>',
        AE: '<rect width="36" height="12" fill="#00732F"/><rect y="12" width="36" height="12" fill="#FFFFFF"/><rect y="24" width="36" height="12" fill="#000000"/><rect width="10" height="36" fill="#FF0000"/>',
        MM: '<rect width="36" height="12" fill="#FECB00"/><rect y="12" width="36" height="12" fill="#34B233"/><rect y="24" width="36" height="12" fill="#EA2839"/><polygon points="18,10 20.2,16.5 27,16.5 21.5,20.5 23.6,27 18,23 12.4,27 14.5,20.5 9,16.5 15.8,16.5" fill="#FFFFFF"/>',
        KH: '<rect width="36" height="36" fill="#032EA1"/><rect y="9" width="36" height="18" fill="#E00025"/><rect x="12" y="15" width="12" height="7" fill="#FFFFFF"/>',
        LA: '<rect width="36" height="36" fill="#CE1126"/><rect y="9" width="36" height="18" fill="#002868"/><circle cx="18" cy="18" r="5.5" fill="#FFFFFF"/>',
        BN: '<rect width="36" height="36" fill="#F7E017"/><polygon points="0,7 36,22 36,29 0,14" fill="#FFFFFF"/><polygon points="0,14 36,29 36,36 0,21" fill="#000000"/>',
      };

      function buildRegionFlagHtml(region) {
        if (!region || typeof region !== 'object') return '';
        var code = typeof region.code === 'string' ? region.code.trim().toUpperCase() : '';
        var name = typeof region.name === 'string' ? region.name.trim() : '';
        if (!code || !name || !REGION_FLAG_SVGS[code]) return '';
        var label = 'Region: ' + name;
        return (
          '<span class="pp-check-card__flag" role="img" tabindex="0"' +
            ' data-country-code="' + escapeHtml(code) + '"' +
            ' data-region-name="' + escapeHtml(name) + '"' +
            ' title="' + escapeHtml(label) + '"' +
            ' aria-label="' + escapeHtml(label) + '">' +
            '<svg class="pp-check-card__flag-svg" viewBox="0 0 36 36" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">' +
              REGION_FLAG_SVGS[code] +
            '</svg>' +
          '</span>'
        );
      }

      if (status.type === 'ok') {
        var username = String(status.username || status.message || '').trim();
        var pln = status.pln && typeof status.pln === 'object' ? status.pln : null;
        var regionFlagHtml = pln ? '' : buildRegionFlagHtml(status.region);
        var plnMetaHtml = '';
        if (pln) {
          var metaParts = [];
          if (pln.subscriber_id) {
            metaParts.push('<span>ID Pelanggan: <strong>' + escapeHtml(pln.subscriber_id) + '</strong></span>');
          } else if (pln.customer_no) {
            metaParts.push('<span>ID Pelanggan: <strong>' + escapeHtml(pln.customer_no) + '</strong></span>');
          }
          if (pln.meter_no && pln.meter_no !== pln.subscriber_id) {
            metaParts.push('<span>No. Meter: <strong>' + escapeHtml(pln.meter_no) + '</strong></span>');
          }
          if (pln.segment_power) {
            metaParts.push('<span>Tarif / Daya: <strong>' + escapeHtml(pln.segment_power) + '</strong></span>');
          }
          if (metaParts.length) {
            plnMetaHtml = '<div class="pp-check-card__meta">' + metaParts.join('') + '</div>';
          }
        }
        var identityBodyHtml = pln
          ? '<strong class="pp-check-card__username">' + escapeHtml(username) + '</strong>' + plnMetaHtml
          : '<div class="pp-check-card__rows">' +
              '<div class="pp-check-card__row">' +
                '<span class="pp-check-card__label">Nama Player</span>' +
                '<strong class="pp-check-card__username">' + escapeHtml(username) + '</strong>' +
              '</div>' +
              (regionFlagHtml
                ? '<div class="pp-check-card__row pp-check-card__row--region">' +
                    '<span class="pp-check-card__label">Region</span>' +
                    regionFlagHtml +
                  '</div>'
                : '') +
            '</div>';
        el.innerHTML =
          '<div class="pp-check-card pp-check-card--ok">' +
            '<div class="pp-check-card__head">' +
              '<span class="pp-check-card__icon pp-check-card__icon--ok" aria-hidden="true">' +
                '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' +
                  '<circle cx="10" cy="10" r="8.2"></circle>' +
                  '<path d="M6.6 10.2l2.3 2.3 4.6-4.8"></path>' +
                '</svg>' +
              '</span>' +
              '<div class="pp-check-card__identity">' +
                '<span class="pp-check-card__eyebrow">' + (pln ? 'Pelanggan PLN ditemukan' : 'Akun berhasil ditemukan') + '</span>' +
                identityBodyHtml +
              '</div>' +
            '</div>' +
            '<div class="pp-check-card__note">' +
              '<span class="pp-check-card__warn-icon" aria-hidden="true">' +
                '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' +
                  '<path d="M9.13 3.85L2.35 15.5a1 1 0 0 0 .87 1.5h13.56a1 1 0 0 0 .87-1.5L10.87 3.85a1 1 0 0 0-1.74 0Z"></path>' +
                  '<path d="M10 8v3.6"></path>' +
                  '<circle cx="10" cy="14.2" r="0.75" fill="currentColor" stroke="none"></circle>' +
                '</svg>' +
              '</span>' +
              '<span>' + (pln
                ? 'Pastikan nama pelanggan dan nomor meter PLN sudah sesuai sebelum melanjutkan pembayaran.'
                : 'Pastikan username sesuai dengan akun game Anda sebelum melanjutkan pesanan.') + '</span>' +
            '</div>' +
          '</div>';
        return;
      }

      if (status.type === 'loading') {
        el.innerHTML =
          '<div class="pp-check-card pp-check-card--loading">' +
            '<span class="pp-check-card__spinner" aria-hidden="true"></span>' +
            '<span class="pp-check-card__loading-text">' + escapeHtml(status.message || (isPlnInquiry ? 'Memeriksa data pelanggan PLN...' : 'Memeriksa username...')) + '</span>' +
          '</div>';
        return;
      }

      el.innerHTML =
        '<div class="pp-check-card pp-check-card--error" role="alert">' +
          '<div class="pp-check-card__head">' +
            '<span class="pp-check-card__icon pp-check-card__icon--error" aria-hidden="true">' +
              '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">' +
                '<circle cx="10" cy="10" r="8.2"></circle>' +
                '<path d="M10 6.2v4.4"></path>' +
                '<circle cx="10" cy="13.6" r="0.8" fill="currentColor" stroke="none"></circle>' +
              '</svg>' +
            '</span>' +
            '<div class="pp-check-card__identity">' +
              '<span class="pp-check-card__eyebrow">' + (isPlnInquiry ? 'Pengecekan pelanggan PLN tidak berhasil' : 'Pengecekan akun tidak berhasil') + '</span>' +
              '<span class="pp-check-card__err-msg">' + escapeHtml(status.message || 'ID tujuan tidak ditemukan. Periksa kembali data akun Anda.') + '</span>' +
              ((canCheckId && !status.noBill)
                ? '<div class="pp-check-card__actions"><button type="button" class="pp-check-card__retry" data-role="pp-check-retry">Coba Lagi</button></div>'
                : '') +
            '</div>' +
          '</div>' +
        '</div>';

      if (canCheckId) {
        var retryBtn = el.querySelector('[data-role="pp-check-retry"]');
        if (retryBtn) {
          retryBtn.addEventListener('click', function () {
            if (isPlnInquiry && !isPlnFormatReady(state.target)) return;
            if (accountMissing() || !zoneReadyForCheck()) return;
            lastAutoRetryKey = null;
            checkId();
          });
        }
      }
    }

    var lastAutoRetryKey = null;
    var autoRetryTimer = null;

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
    // konfigurasi preset backend), BUKAN angka tetap di sini — supaya tidak diam-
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
      if (isPlnInquiry && !isPlnFormatReady(state.target)) return;

      // Masih ada cek yang berjalan: jangan tumpuk request, cukup tandai
      // supaya data terbaru dicek begitu request itu selesai.
      if (state.checking) {
        state.recheckPending = true;
        return;
      }

      var seq = ++checkSeq;
      var requestedTarget = state.target;
      var requestedZone = state.zone;
      var isPostpaidCall = isPlnInquiry && plnMode === 'postpaid' && plnPostpaid;

      state.checking = true;
      state.recheckPending = false;
      setPlnSpinner(true);
      renderCheckStatus({
        type: 'loading',
        message: isPostpaidCall
          ? 'Memeriksa tagihan PLN Pascabayar...'
          : (isPlnInquiry ? 'Memeriksa data pelanggan PLN...' : 'Memeriksa username...'),
      });

      var endpointUrl = isPostpaidCall ? plnPostpaid.inquiryUrl : detail.nicknameUrl;

      postJSON(endpointUrl, { target: requestedTarget, zone: requestedZone || null })
        .then(function (body) {
          if (isStale(seq, requestedTarget, requestedZone)) return;

          if (isPostpaidCall) {
            if (!body.found || !body.has_bill || !body.bill) {
              state.idVerified = false;
              state.nickname = null;
              state.selectedNominal = null;
              lastVerifiedPlnDigits = null;
              lastPostpaidBill = null;
              renderCheckStatus({
                type: 'error',
                noBill: Boolean(body.no_bill),
                message: body.message || 'Tagihan PLN tidak ditemukan.',
              });
              renderOrderSummary();
              renderPaymentStep();
              return;
            }

            var bill = body.bill;
            state.idVerified = true;
            state.nickname = bill.customer_name || null;
            lastVerifiedPlnDigits = normalizePlnDigits(requestedTarget);
            lastPostpaidBill = bill;
            state.selectedNominal = {
              id: plnPostpaid.serviceId,
              code: plnPostpaid.serviceCode,
              name: 'Tagihan PLN Pascabayar' + (bill.period ? ' (' + bill.period + ')' : ''),
              price: Number(bill.total_amount || 0),
              available: true,
              min: 1,
              max: 1,
            };
            renderCheckStatus({ type: 'ok', bill: bill });
            renderOrderSummary();
            renderPaymentStep();
            return;
          }

          if (body.found === false) {
            state.idVerified = false;
            state.nickname = null;
            state.region = null;
            lastVerifiedPlnDigits = null;
            renderCheckStatus({ type: 'error', message: body.message || (isPlnInquiry ? 'Nomor meter atau ID pelanggan PLN tidak ditemukan.' : 'ID tujuan tidak ditemukan. Periksa kembali data akun Anda.') });
          } else {
            state.idVerified = true;
            state.nickname = body.nickname || null;
            state.region = (!isPlnInquiry && body.region && typeof body.region === 'object') ? body.region : null;
            if (isPlnInquiry) {
              lastVerifiedPlnDigits = normalizePlnDigits(requestedTarget);
            }
            renderCheckStatus({
              type: 'ok',
              username: body.nickname || body.message || '',
              region: state.region,
              pln: body.pln || null,
            });
          }
        })
        .catch(function (err) {
          if (isStale(seq, requestedTarget, requestedZone)) return;
          state.idVerified = false;
          state.nickname = null;
          state.region = null;
          lastVerifiedPlnDigits = null;

          // Auto-retry 1x bila provider mengirim rate-limit (HTTP 429 + retry_after)
          // agar pelanggan tidak gagal hanya karena jeda 5 detik VIP Reseller.
          var retryKey = requestedTarget + '|' + (requestedZone || '');
          if (err && err.retryable && err.retryAfter > 0 && lastAutoRetryKey !== retryKey) {
            lastAutoRetryKey = retryKey;
            var waitSec = Math.max(1, Math.min(10, Math.ceil(err.retryAfter)));
            renderCheckStatus({
              type: 'loading',
              message: 'Menunggu antrean cek username (' + waitSec + ' detik)...',
            });
            if (autoRetryTimer) clearTimeout(autoRetryTimer);
            autoRetryTimer = setTimeout(function () {
              autoRetryTimer = null;
              if (!isStale(seq, requestedTarget, requestedZone)) {
                checkId();
              }
            }, waitSec * 1000);
            return;
          }

          renderCheckStatus({ type: 'error', message: (err && err.message) || (isPlnInquiry ? 'Layanan pengecekan pelanggan PLN sedang bermasalah. Coba lagi sebentar lagi.' : 'Layanan pengecekan username sedang bermasalah. Coba lagi sebentar lagi.') });
        })
        .then(function () {
          if (seq === checkSeq) {
            setPlnSpinner(false);
          }
          state.checking = false;
          renderOrderSummary();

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
     * Chip filter rentang harga. Rentang TETAP dan sama untuk semua kategori
     * (konsisten antar produk).
     *
     * @return {Array<{key: string, label: string, min: number, max: number|null}>}
     */
    function buildPriceBrackets(items) {
      var availableCount = (items || []).filter(function (item) {
        return !isOutOfStock(item);
      }).length;
      if (availableCount < NOMINAL_FILTER_THRESHOLD) return [];
      return PRICE_BRACKETS.map(function (b) {
        return { key: b.key, label: formatBracketLabel(b, detail.currency), min: b.min, max: b.max };
      });
    }

    function itemInBracket(item, bracket) {
      if (!bracket) return true;
      if (bracket.min != null && item.price < bracket.min) return false;
      if (bracket.max != null && item.price > bracket.max) return false;
      return true;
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

      // Filter harga scroll horizontal di mobile sama seperti tab katalog
      // beranda (config/catalog_groups.php punya masalah yang sama), jadi
      // dibungkus kontrak DOM .ag-hscroll yang sama supaya fade + tombol
      // chevron reuse CSS/JS yang sudah ada — tidak ada gaya baru. Karena
      // filter ini dirender ulang tiap kali kategori/filter berubah (lewat
      // innerHTML, bukan sekali saat load halaman), hscroll-hint.js perlu
      // dipanggil ulang manual lewat window.AgHscroll.attach (lihat bawah).
      var filterHtml = '';
      if (brackets.length > 0) {
        var chips = '<button type="button" class="pp-price-filter__chip' +
          (state.priceFilterKey == null ? ' is-active' : '') + '" data-price-filter="">Semua</button>';
        brackets.forEach(function (b) {
          chips += '<button type="button" class="pp-price-filter__chip' +
            (state.priceFilterKey === b.key ? ' is-active' : '') + '" data-price-filter="' + b.key + '">' +
            escapeHtml(b.label) + '</button>';
        });
        filterHtml =
          '<div class="ag-hscroll ag-hscroll--pricefilter" data-role="hscroll" data-hscroll="none">' +
            '<div class="pp-price-filter ag-hscroll__viewport" data-role="hscroll-viewport">' + chips + '</div>' +
            '<button type="button" class="ag-hscroll__cue ag-hscroll__cue--start" aria-label="Geser filter harga ke kiri" tabindex="-1">' +
              '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>' +
            '</button>' +
            '<button type="button" class="ag-hscroll__cue ag-hscroll__cue--end" aria-label="Geser filter harga ke kanan" tabindex="-1">' +
              '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>' +
            '</button>' +
          '</div>';
      }

      var activeBracket = brackets.filter(function (b) { return b.key === state.priceFilterKey; })[0] || null;

      var visibleCount = 0;
      var mergedGroups = [];
      var mergedIndex = {};
      (detail.categories || []).forEach(function (group) {
        var visibleItems = (group.items || []).filter(function (item) { return itemInBracket(item, activeBracket); });
        if (visibleItems.length === 0) return;
        visibleCount += visibleItems.length;

        var labelKey = String(group.label || '');
        if (mergedIndex[labelKey] !== undefined) {
          mergedGroups[mergedIndex[labelKey]].items = mergedGroups[mergedIndex[labelKey]].items.concat(visibleItems);
        } else {
          mergedIndex[labelKey] = mergedGroups.length;
          mergedGroups.push({
            label: group.label,
            items: visibleItems.slice()
          });
        }
      });

      // Urutkan nominal di setiap subkategori berdasarkan harga termurah.
      mergedGroups.forEach(function (g) {
        g.items.sort(function (a, b) {
          return (Number(a.price) || 0) - (Number(b.price) || 0);
        });
      });

      var groupsHtml = mergedGroups.map(function (group) {
        var itemsHtml = group.items.map(function (item) {
          var outOfStock = isOutOfStock(item);
          var orderLocked = isOrderLocked(item);
          var selected = isNominalSelected(item);
          var status = outOfStock ? 'out_of_stock' : (orderLocked ? 'order_locked' : 'available');
          return (
            '<button type="button" class="pp-nominal-btn' +
            (selected ? ' is-selected' : '') +
            (outOfStock ? ' is-soldout' : '') +
            (orderLocked && !outOfStock ? ' is-order-locked' : '') + '"' +
            (outOfStock ? ' disabled aria-disabled="true"' : '') +
            ' aria-pressed="' + (selected ? 'true' : 'false') +
            '" data-nominal-id="' + escapeHtml(item.id) +
            '" data-nominal-status="' + status +
            '" data-out-of-stock="' + (outOfStock ? 'true' : 'false') +
            '" data-order-locked="' + (orderLocked ? 'true' : 'false') + '">' +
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
            (!outOfStock && item.promoDisplay
              ? '<div class="pp-nominal-promo">' +
                '<span class="pp-nominal-promo__badge">' + escapeHtml(item.promoDisplay.label) + '</span>' +
                (item.promoDisplay.hasValidReference && item.promoDisplay.referencePrice
                  ? '<span class="pp-nominal-promo__ref">' + escapeHtml(formatDisplayMoney(item.promoDisplay.referencePrice, detail.currency)) + '</span>'
                  : '') +
                '</div>'
              : '') +
            '<p class="pp-nominal-btn__price">' +
            nominalIconHtml(item, detail.kind) +
            (detail.currency
              ? ('<span class="pp-nominal-btn__fx" data-currency-code="' + escapeHtml(detail.currency.code) + '">' + escapeHtml(formatForeignFromIDR(item.price, detail.currency)) + '</span>')
              : ('Rp ' + formatIDR(item.price))) +
            '</p>' +
            '</div>' +
            // Band bawah kartu 2-tone: selalu ada supaya tinggi & bentuk kartu
            // seragam. Saat outOfStock tampil "Habis"; saat orderLocked (stok tersedia,
            // fulfillment OFF) biarkan kosong/netral tanpa label status tambahan.
            '<div class="pp-nominal-btn__footer">' +
            (outOfStock
              ? '<span class="pp-nominal-btn__soldout">Habis</span>'
              : lowStock(item)
              ? '<span class="pp-nominal-btn__stock">Sisa ' + formatIDR(item.stock) + '</span>'
              : '<span class="pp-nominal-btn__instant"><img src="/assets/images/icons/lightning.gif" alt="" class="pp-nominal-btn__instant-gif" width="16" height="16" loading="lazy" decoding="async"><span class="pp-nominal-btn__instant-text">Pengiriman <strong>INSTAN</strong></span></span>') +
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

      // hscroll-hint.js hanya auto-init sekali saat DOMContentLoaded; markup
      // filter harga baru dibuat setiap renderNominalStep() lewat innerHTML
      // di atas, jadi perlu dipasang ulang manual di sini.
      var hscrollWrap = nominalStepEl.querySelector('[data-role="hscroll"]');
      if (hscrollWrap && window.AgHscroll) window.AgHscroll.attach(hscrollWrap);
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

    // Ambang "tinggal sedikit". Angka dari server sudah berumur paling lama
    // satu putaran rotasi, jadi ini indikasi, bukan janji — jumlah yang mengikat
    // diperiksa ulang ke provider saat checkout.
    var LOW_STOCK_THRESHOLD = 10;

    function lowStock(item) {
      return typeof item.stock === 'number' && item.stock > 0 && item.stock <= LOW_STOCK_THRESHOLD;
    }

    function selectNominal(id) {
      var found = findNominal(id);
      // Hanya nominal yang benar-benar kehabisan stok (outOfStock) yang tidak boleh dipilih.
      // Status orderLocked (fulfillment OFF) tidak boleh menghalangi pemilihan nominal di UI;
      // backend tetap menolak checkout ketika fulfillment OFF.
      if (!found || isOutOfStock(found)) return;
      state.selectedNominal = found;
      state.quantity = clampQuantity(state.quantity);

      // Nominal baru bisa mengubah kelayakan grup kanal (minimal transaksi) —
      // pilihan sebelumnya dilepas alih-alih diam-diam dipertahankan padahal
      // mungkin sudah tidak lagi memenuhi syarat.
      state.paymentGroup = null;
      state.paymentMethod = null;
      state.manualAccountId = null;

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
        quantityStepEl.replaceChildren();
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
    var PAYMENT_GROUP_ORDER = ['virtual_account', 'cstore', 'qris', 'qris_manual', 'ewallet', 'manual_transfer'];

    /** Estimasi kelayakan MURNI untuk tampilan (mengaktifkan/menonaktifkan
     *  tombol grup) — server tetap menolak dengan pesan yang sama persis
     *  bila state klien ini basi (mis. total berubah tanpa render ulang). */
    function groupEligible(group) {
      var rule = paymentChannels[group];
      if (!rule) return false;
      if (group === 'manual_transfer') return (rule.accounts || []).length > 0;
      if (!rule.methods || !rule.methods.length) return false;
      if (total() < (rule.min_amount || 0)) return false;
      return eligibleMethods(group).length > 0;
    }

    /**
     * Batas nominal per channel dari Tripay (min/max) — dicek terhadap TOTAL
     * tagihan (harga + biaya layanan metode itu), sama seperti yang dikirim
     * ke Tripay. Null = boleh; selain itu teks alasannya.
     */
    function methodLimitNote(group, method) {
      var amount = total() + estimateFee(group, method.code);
      if (method.min && amount < method.min) return 'Minimal ' + formatDisplayMoney(method.min, detail.currency);
      if (method.max && amount > method.max) return 'Maksimal ' + formatDisplayMoney(method.max, detail.currency);
      return null;
    }

    function eligibleMethods(group) {
      var rule = paymentChannels[group] || {};
      return (rule.methods || []).filter(function (m) { return !methodLimitNote(group, m); });
    }

    /** Alasan tombol grup nonaktif, untuk ditampilkan di tombolnya. */
    function groupBlockedNote(group) {
      var rule = paymentChannels[group] || {};
      if (group === 'manual_transfer') return 'Belum tersedia';
      if (total() < (rule.min_amount || 0)) return 'Minimal ' + formatDisplayMoney(rule.min_amount, detail.currency);

      var methods = rule.methods || [];
      if (!methods.length) return 'Belum tersedia';

      var amount = total();
      var mins = methods.map(function (m) { return m.min || 0; });
      var maxs = methods.map(function (m) { return m.max || Infinity; });
      if (amount < Math.min.apply(null, mins)) return 'Minimal ' + formatDisplayMoney(Math.min.apply(null, mins), detail.currency);
      if (amount > Math.max.apply(null, maxs)) return 'Maksimal ' + formatDisplayMoney(Math.max.apply(null, maxs), detail.currency);
      return 'Tidak tersedia untuk nominal ini';
    }

    /** Nominal/jumlah berubah -> pilihan yang tak lagi memenuhi batas dilepas. */
    function dropStalePaymentSelection() {
      if (!state.paymentGroup) return;

      if (!groupEligible(state.paymentGroup)) {
        state.paymentGroup = null;
        state.paymentMethod = null;
        state.manualAccountId = null;
        return;
      }

      if (state.paymentMethod) {
        var rule = paymentChannels[state.paymentGroup] || {};
        var method = (rule.methods || []).filter(function (m) { return m.code === state.paymentMethod; })[0];
        if (!method || methodLimitNote(state.paymentGroup, method)) state.paymentMethod = null;
      }
    }

    /** Menetapkan grup aktif (tanpa render — dipanggil dari toggleGroup()).
     *  Grup dengan hanya satu opsi langsung memilih opsi itu juga, sama
     *  seperti sebelumnya, supaya tidak ada klik ekstra buat kanal seperti
     *  QRIS yang cuma satu metode. */
    function selectPaymentGroup(group) {
      state.paymentGroup = group;
      state.paymentMethod = null;
      state.manualAccountId = null;
      // Grup (di-)pilih ulang -> popup info transfer manual wajib tampil lagi
      // sebelum order berikutnya, walau sebelumnya sudah pernah ditutup.
      state.manualConfirmed = false;

      var rule = paymentChannels[group] || {};
      var optionCount = group === 'manual_transfer' ? (rule.accounts || []).length : (rule.methods || []).length;
      var usable = group === 'manual_transfer' ? [] : eligibleMethods(group);

      if (optionCount === 1) {
        if (group === 'manual_transfer') state.manualAccountId = rule.accounts[0].id;
        else if (usable.length === 1) state.paymentMethod = usable[0].code;
      }
    }

    function selectPaymentMethod(code) {
      state.paymentMethod = code;
      renderPaymentStep();
      renderOrderSummary();
    }

    function selectManualAccount(id) {
      state.manualAccountId = id;
      renderPaymentStep();
      renderOrderSummary();
    }

    /** Klik header kartu grup — buka/tutup panel logo di dalamnya (gaya
     *  accordion, gantinya modal terpisah). Grup lain otomatis tertutup:
     *  cuma satu kartu yang terbuka sekaligus. */
    function toggleGroup(group) {
      if (!groupEligible(group)) return;

      if (state.paymentGroup !== group) {
        selectPaymentGroup(group);
        expandedPayGroup = group;
      } else {
        expandedPayGroup = expandedPayGroup === group ? null : group;
      }

      renderPaymentStep();
      renderOrderSummary();
    }

    var PAY_CHEVRON =
      '<svg class="pp-pay-card__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<path d="m6 9 6 6 6-6"/></svg>';

    /** Label metode/rekening yang sedang terpilih di grup ini, buat teks
     *  ringkas di header kartu saat panelnya tertutup — null bila grup ini
     *  belum (lengkap) dipilih. */
    function selectedItemLabel(group) {
      if (group === 'qris_manual') {
        return null;
      }
      var rule = paymentChannels[group] || {};
      if (group === 'manual_transfer') {
        var acc = (rule.accounts || []).filter(function (a) { return a.id === state.manualAccountId; })[0];
        return acc ? acc.bank_name : null;
      }
      var m = (rule.methods || []).filter(function (x) { return x.code === state.paymentMethod; })[0];
      return m ? (m.label || null) : null;
    }

    /** Grid logo di dalam kartu grup yang sedang terbuka — bank VA/gerai/
     *  e-wallet/rekening manual, tergantung isi grup itu. */
    function payGroupPanelHtml(group) {
      var rule = paymentChannels[group] || {};

      // 'price' = harga nominal (+ jumlah) yang sudah dipilih user + biaya
      // metode itu — dibulatkan, tampil langsung di bawah tiap logo (kartu
      // ringkas), jadi ikut berubah kalau nominal/jumlah gantinya nanti
      // di-render ulang lewat renderPaymentStep(). 'sub' sekarang cuma
      // dipakai untuk alasan blocked (limit Tripay) atau nomor rekening
      // manual — info biaya sudah terwakili langsung di 'price'.
      var items = group === 'manual_transfer'
        ? (rule.accounts || []).map(function (acc) {
          return { key: String(acc.id), logo: acc.logo, label: acc.bank_name, price: total(), sub: acc.account_number, selected: state.manualAccountId === acc.id };
        })
        : (rule.methods || []).map(function (m) {
          var blocked = methodLimitNote(group, m);
          return {
            key: m.code,
            logo: m.logo,
            label: group === 'qris_manual' ? '' : (m.label || ''),
            price: total() + estimateFee(group, m.code),
            sub: blocked,
            disabled: Boolean(blocked),
            selected: state.paymentMethod === m.code,
          };
        });

      return '<div class="pp-pay-card__grid">' + items.map(function (item) {
        return (
          '<button type="button" class="pp-pay-tile' + (item.selected ? ' is-selected' : '') + (item.disabled ? ' is-disabled' : '') +
          '" data-method-key="' + escapeHtml(item.key) + '"' + (item.disabled ? ' disabled aria-disabled="true"' : '') + '>' +
          '<span class="pp-pay-tile__logo-wrap"><img src="' + escapeHtml(item.logo) + '" alt="" class="pp-pay-tile__logo"></span>' +
          '<span class="pp-pay-tile__price">' + escapeHtml(formatDisplayMoney(Math.round(item.price), detail.currency)) + '</span>' +
          (item.label ? '<span class="pp-pay-tile__label">' + escapeHtml(item.label) + '</span>' : '') +
          (item.sub ? '<span class="pp-pay-tile__sub">' + escapeHtml(item.sub) + '</span>' : '') +
          '</button>'
        );
      }).join('') + '</div>';
    }

    function renderPaymentStep() {
      if (!paymentStepEl) return;

      dropStalePaymentSelection();
      if (!state.paymentGroup) expandedPayGroup = null;

      if (!state.selectedNominal) {
        paymentStepEl.innerHTML =
          stepHeaderHtml(STEP_PAYMENT, 'Metode pembayaran') +
          '<div class="pp-step__body"><div class="pp-note">' + (plnMode === 'postpaid' ? 'Tagihan akan tersedia setelah pengecekan berhasil.' : 'Pilih nominal terlebih dahulu.') + '</div></div>';
        return;
      }

      var cardsHtml = PAYMENT_GROUP_ORDER.filter(function (g) { return paymentChannels[g]; }).map(function (group) {
        var rule = paymentChannels[group];
        var eligible = groupEligible(group);
        var selected = state.paymentGroup === group;
        var open = expandedPayGroup === group;
        var selectedLabel = eligible && selected ? selectedItemLabel(group) : null;
        var note = !eligible ? groupBlockedNote(group) : selectedLabel;

        return (
          '<div class="pp-pay-card' + (selected ? ' is-selected' : '') + (!eligible ? ' is-disabled' : '') + '">' +
          '<button type="button" class="pp-pay-card__head' + (open ? ' is-open' : '') +
          '" data-pay-group="' + group + '"' + (!eligible ? ' disabled' : '') + '>' +
          '<span class="pp-pay-card__text">' +
          '<span class="pp-pay-card__title">' + escapeHtml(rule.label) +
          (group !== 'qris_manual' && rule.badge ? ' <span class="pp-pay-card__badge">' + escapeHtml(rule.badge) + '</span>' : '') + '</span>' +
          (note ? '<span class="pp-pay-card__note">' + escapeHtml(note) + '</span>' : '') +
          '</span>' +
          PAY_CHEVRON +
          '</button>' +
          (eligible && open ? payGroupPanelHtml(group) : '') +
          '</div>'
        );
      }).join('');

      paymentStepEl.innerHTML =
        stepHeaderHtml(STEP_PAYMENT, 'Metode pembayaran') +
        '<div class="pp-step__body"><div class="pp-pay-accordion">' + cardsHtml + '</div></div>';

      paymentStepEl.querySelectorAll('[data-pay-group]:not([disabled])').forEach(function (btn) {
        btn.addEventListener('click', function () { toggleGroup(btn.getAttribute('data-pay-group')); });
      });

      paymentStepEl.querySelectorAll('[data-method-key]:not([disabled])').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var key = btn.getAttribute('data-method-key');
          if (state.paymentGroup === 'manual_transfer') selectManualAccount(Number(key));
          else selectPaymentMethod(key);
        });
      });
    }

    /* --------------------------------------------------- step: kontak */

    /* ------------------------------------------------------------ voucher */

    var voucherEl = null;

    function voucherBlockHtml() {
      return '<div class="pp-voucher" data-role="pp-voucher" style="margin-top:14px">' +
        '<label for="ppVoucher" class="pp-field__label">Kode voucher (opsional)</label>' +
        '<div style="display:flex;gap:8px">' +
        '<input id="ppVoucher" type="text" data-role="pp-voucher-input" class="pp-input" maxlength="40" autocomplete="off" ' +
        'autocapitalize="characters" placeholder="Masukkan kode voucher" value="' + escapeHtml(state.voucher.code) + '" style="flex:1;text-transform:uppercase">' +
        '<button type="button" data-role="pp-voucher-apply" class="pp-input" style="width:auto;cursor:pointer;font-weight:600;white-space:nowrap">Pakai</button>' +
        '</div><p class="pp-hint" data-role="pp-voucher-msg" aria-live="polite"></p></div>';
    }

    function renderVoucherMessage() {
      if (!voucherEl) return;
      var msg = voucherEl.querySelector('[data-role="pp-voucher-msg"]');
      var btn = voucherEl.querySelector('[data-role="pp-voucher-apply"]');
      btn.disabled = state.voucher.loading;
      btn.textContent = state.voucher.loading ? 'Memeriksa...' : (voucherDiscount() > 0 ? 'Ganti' : 'Pakai');
      msg.textContent = state.voucher.message || '';
      msg.style.color = state.voucher.ok === true ? '#16a34a' : (state.voucher.ok === false ? '#ef4444' : '');
    }

    function applyVoucher(silent) {
      var code = (state.voucher.code || '').trim();
      if (!code) {
        state.voucher = { code: '', ok: null, discount: 0, key: null, message: '', loading: false };
        renderVoucherMessage();
        renderOrderSummary();
        return Promise.resolve();
      }
      if (!state.selectedNominal) {
        state.voucher.ok = false;
        state.voucher.message = 'Pilih produk terlebih dahulu.';
        renderVoucherMessage();
        return Promise.resolve();
      }

      var key = voucherKey();
      state.voucher.loading = true;
      if (!silent) state.voucher.message = '';
      renderVoucherMessage();

      return postJSON(detail.voucherUrl, {
        code: code,
        service_id: state.selectedNominal.id,
        quantity: state.quantity,
        email: (state.email || '').trim() || null,
      }).then(function (body) {
        if (key !== voucherKey()) return;   // pilihan berubah selama menunggu
        var vMsg = body.message;
        if (body.valid && detail.currency && Number(body.discount) > 0) {
          vMsg = 'Voucher diterapkan: hemat ' + formatDisplayMoney(body.discount, detail.currency) + '.';
        }
        state.voucher = body.valid
          ? { code: body.code, ok: true, discount: body.discount, key: key, message: vMsg, loading: false }
          : { code: code, ok: false, discount: 0, key: null, message: body.message, loading: false };
      }).catch(function (err) {
        state.voucher = { code: code, ok: false, discount: 0, key: null, message: err.message, loading: false };
      }).then(function () {
        state.voucher.loading = false;
        renderVoucherMessage();
        renderOrderSummary();
      });
    }

    // Produk/jumlah/email berubah: periksa ulang diam-diam supaya potongan selalu sesuai.
    function revalidateVoucherIfStale() {
      if (state.voucher.ok && !state.voucher.loading && state.voucher.key !== voucherKey() && state.selectedNominal) {
        applyVoucher(true);
      }
    }

    function wireVoucher(scope) {
      voucherEl = scope.querySelector('[data-role="pp-voucher"]');
      if (!voucherEl) return;
      var input = voucherEl.querySelector('[data-role="pp-voucher-input"]');
      input.addEventListener('input', function (e) {
        state.voucher.code = e.target.value;
        if (state.voucher.ok !== null) {   // kode diubah: hasil lama tidak berlaku
          state.voucher.ok = null; state.voucher.discount = 0; state.voucher.key = null; state.voucher.message = '';
          renderVoucherMessage();
          renderOrderSummary();
        }
      });
      input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.isComposing && e.keyCode !== 229) { e.preventDefault(); applyVoucher(false); } });
      voucherEl.querySelector('[data-role="pp-voucher-apply"]').addEventListener('click', function () { applyVoucher(false); });
      renderVoucherMessage();
    }

    function renderContactStep() {
      // Pelanggan yang sudah login tidak perlu mengisi ulang: kontaknya diambil
      // dari akun di server (CheckoutController mengabaikan field ini).
      if (customer) {
        contactStepEl.innerHTML =
          stepHeaderHtml(STEP_CONTACT, 'Detail kontak') +
          '<div class="pp-step__body">' +
          '<div class="pp-note">Bukti pembayaran dikirim ke <strong>' + escapeHtml(customer.email) +
          '</strong>. Ubah lewat pengaturan akun bila perlu.</div>' +
          voucherBlockHtml() +
          '</div>';
        wireVoucher(contactStepEl);
        return;
      }

      contactStepEl.innerHTML =
        stepHeaderHtml(STEP_CONTACT, 'Detail kontak') +
        '<div class="pp-step__body"><div class="pp-contact">' +
        '<div><label for="ppName" class="pp-field__label">Nama</label>' +
        '<input id="ppName" type="text" data-role="pp-name" class="pp-input" placeholder="Nama Anda" autocomplete="name"></div>' +
        '<div><label for="ppEmail" class="pp-field__label">Email</label>' +
        '<input id="ppEmail" type="email" data-role="pp-email" class="pp-input" placeholder="nama@email.com" autocomplete="email"></div>' +
        '<div><label for="ppPhone" class="pp-field__label">No. WhatsApp</label>' +
        '<input id="ppPhone" type="tel" data-role="pp-phone" class="pp-input" placeholder="08xxxxxxxxxx" autocomplete="tel">' +
        '<p class="pp-hint">Nomor ini dihubungi bila pesanan bermasalah.</p></div>' +
        '</div>' + voucherBlockHtml() + '</div>';

      contactStepEl.querySelector('[data-role="pp-name"]').addEventListener('input', function (e) {
        state.name = e.target.value;
        syncCheckoutButton();
      });
      contactStepEl.querySelector('[data-role="pp-email"]').addEventListener('input', function (e) {
        state.email = e.target.value;
        syncCheckoutButton();
      });
      contactStepEl.querySelector('[data-role="pp-email"]').addEventListener('change', function () { renderOrderSummary(); });
      wireVoucher(contactStepEl);
      contactStepEl.querySelector('[data-role="pp-phone"]').addEventListener('input', function (e) {
        state.phone = e.target.value;
        syncCheckoutButton();
      });
    }

    /* -------------------------------------------------- ringkasan pesanan */

    /* Nomor & harga di bar CTA selalu diambil dari state.selectedNominal —
       tidak ada teks/harga yang di-hardcode. */
    var lastCtaKey = null;

    /* Panel ringkasan mobile (<1024px) = bagian atas bar CTA sticky. Tertutup:
       gambar kecil + game + nominal + total + chevron. Terbuka: rincian
       Harga / Jumlah / Biaya / Total Pembayaran (total di baris atas
       disembunyikan CSS saat terbuka supaya tidak tampil dua kali). Semua
       nilai dari state.selectedNominal & detail — tidak ada yang di-hardcode.
       Desktop memakai .pp-order-summary; .pp-cta__summary disembunyikan di sana. */
    var ctaOpen = false;

    function ctaSummaryHtml(nominal) {
      var fee = hasConcretePaymentChannel() ? estimateFee(state.paymentGroup) : 0;
      var uniqueCode = manualUniqueCode();
      var manualCta = isManualPaymentGroup(state.paymentGroup);
      var iconFile = nominalIconFile(nominal, detail.kind);
      var imgSrc = iconFile ? NOMINAL_ICON_BASE + iconFile : (detail.image || '');
      var imgHtml = imgSrc
        ? '<img class="pp-cta__img" src="' + escapeHtml(imgSrc) + '" alt="" width="36" height="36">'
        : '';

      function computeConsistentBreakdown(hargaProdukIdr, subtotalProdukIdr, adminFeeIdr, voucherIdr, uniqueCodeIdr, grandTotalIdr, cur) {
        if (!cur || !cur.rateIdrPerUnit) {
          var diskonIdr = Math.max(0, hargaProdukIdr - subtotalProdukIdr);
          return {
            ref: formatDisplayMoney(hargaProdukIdr, null),
            discount: diskonIdr > 0 ? '-' + formatDisplayMoney(diskonIdr, null) : formatDisplayMoney(0, null),
            subtotal: formatDisplayMoney(subtotalProdukIdr, null),
            fee: formatDisplayMoney(adminFeeIdr, null),
            voucher: formatDisplayMoney(voucherIdr, null),
            unique: formatDisplayMoney(uniqueCodeIdr, null),
            total: formatDisplayMoney(grandTotalIdr, null),
          };
        }
        var dec = Number.isInteger(cur.decimals) ? cur.decimals : 2;
        var factor = Math.pow(10, dec);
        var rate = Number(cur.rateIdrPerUnit);
        var sym = cur.symbol || '';
        function conv(v) {
          return v > 0 ? Math.ceil((v / rate) * factor - 1e-9) / factor : 0;
        }
        function roundDec(v) {
          return Math.round(Math.max(0, v) * factor) / factor;
        }
        function fmt(v) {
          return sym + ' ' + roundDec(v).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
        }
        var sub = conv(subtotalProdukIdr);
        var ref = hargaProdukIdr > subtotalProdukIdr ? Math.max(sub, conv(hargaProdukIdr)) : sub;
        var disc = roundDec(ref - sub);
        var vouch = voucherIdr > 0 ? Math.min(sub, conv(voucherIdr)) : 0;
        var uniq = uniqueCodeIdr > 0 ? conv(uniqueCodeIdr) : 0;
        var tot = conv(grandTotalIdr);
        var feeVal = adminFeeIdr > 0 ? roundDec(tot - (sub - vouch + uniq)) : 0;
        if (adminFeeIdr === 0) {
          tot = roundDec(sub - vouch + uniq);
        }
        return {
          ref: fmt(ref),
          discount: disc > 0 ? '-' + fmt(disc) : fmt(0),
          subtotal: fmt(sub),
          fee: fmt(feeVal),
          voucher: fmt(vouch),
          unique: fmt(uniq),
          total: fmt(tot),
        };
      }

      function renderCheckoutEstimateHtml(totalIdr) {
        var est = detail.checkoutEstimate;
        if (!est || est.rateIsStale || !(Number(est.rateIdrPerUnit) > 0) || !(totalIdr > 0)) {
          return '';
        }
        var dec = Number.isInteger(est.decimals) ? est.decimals : 2;
        var factor = Math.pow(10, dec);
        var rate = Number(est.rateIdrPerUnit);
        var converted = Math.round((totalIdr / rate) * factor + Number.EPSILON) / factor;
        var formatted = (est.symbol || est.code) + converted.toLocaleString('id-ID', {
          minimumFractionDigits: dec,
          maximumFractionDigits: dec
        });
        var updatedLabel = est.rateEffectiveLabel || est.rateEffectiveAt || '';
        return (
          '<div class="pp-fx-card" data-role="pp-checkout-estimate" data-estimate-currency="' + escapeHtml(est.code) + '" ' +
          'style="margin-top:12px;padding:12px 14px;border-radius:12px;background:linear-gradient(135deg,rgba(59,130,246,0.12),rgba(14,165,233,0.06));border:1px solid rgba(96,165,250,0.32);box-shadow:0 4px 14px rgba(15,23,42,0.14);">' +
          '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">' +
            '<span data-role="pp-fx-title" style="font-size:12px;font-weight:700;letter-spacing:0.01em;opacity:0.9;">Estimasi dalam ' + escapeHtml(est.code) + '</span>' +
            '<span data-role="pp-fx-idr-pill" style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:700;background:rgba(59,130,246,0.18);border:1px solid rgba(96,165,250,0.38);">Pembayaran tetap dalam IDR</span>' +
          '</div>' +
          '<div data-role="pp-fx-amount" style="margin-top:6px;font-size:22px;font-weight:800;line-height:1.2;letter-spacing:-0.02em;">' + escapeHtml(formatted) + '</div>' +
          '<div data-role="pp-fx-note" style="margin-top:6px;font-size:11.5px;line-height:1.45;opacity:0.82;">' + escapeHtml(est.disclaimer || 'Estimasi berdasarkan kurs referensi terakhir. Nilai aktual dapat berbeda.') + '</div>' +
          (updatedLabel ? '<div data-role="pp-fx-updated" style="margin-top:4px;font-size:11px;opacity:0.7;">Diperbarui: ' + escapeHtml(updatedLabel) + '</div>' : '') +
          '</div>'
        );
      }

      var qty = Math.max(1, parseInt(state.quantity, 10) || 1);
      var unitSell = Math.round(Number(nominal.price) || 0);
      var hasPromo = Boolean(
        nominal.promoDisplay &&
        nominal.promoDisplay.hasValidReference &&
        Math.round(Number(nominal.promoDisplay.referencePrice) || 0) > unitSell &&
        !isOutOfStock(nominal)
      );
      var unitRef = hasPromo ? Math.round(Number(nominal.promoDisplay.referencePrice)) : unitSell;
      var hargaProduk = unitRef * qty;
      var diskonProduk = hasPromo ? (unitRef - unitSell) * qty : 0;
      var subtotalProduk = hargaProduk - diskonProduk;
      var adminFee = manualCta ? 0 : Math.round(Number(fee) || 0);
      var brk = computeConsistentBreakdown(hargaProduk, subtotalProduk, adminFee, voucherDiscount(), uniqueCode, grandTotal(), detail.currency);

      return (
        '<button type="button" class="pp-cta__toggle" data-role="pp-cta-toggle" aria-expanded="' + (ctaOpen ? 'true' : 'false') +
        '" aria-controls="ppCtaDetails" aria-label="Rincian pesanan">' +
        imgHtml +
        '<span class="pp-cta__info">' +
        (detail.name ? '<span class="pp-cta__game">' + escapeHtml(detail.name) + '</span>' : '') +
        '<span class="pp-cta__name">' + (nominal.badgesHtml || '') + escapeHtml(nominal.name) + '</span>' +
        '<span class="pp-cta__price" data-role="pp-cta-price">' +
        escapeHtml(brk.total) +
        '</span>' +
        '</span>' +
        '<svg class="pp-cta__chev" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" ' +
        'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>' +
        '</button>' +
        '<dl class="pp-cta__details" id="ppCtaDetails"' + (ctaOpen ? '' : ' hidden') + '>' +
        '<div class="pp-cta__row"><dt>Harga Produk</dt><dd>' + escapeHtml(brk.ref) + '</dd></div>' +
        '<div class="pp-cta__row pp-cta__row--discount"><dt>Diskon Produk</dt><dd>' + escapeHtml(brk.discount) + '</dd></div>' +
        '<div class="pp-cta__row" data-role="pp-cta-fee-row"><dt>Biaya Admin</dt><dd>' + escapeHtml(brk.fee) + '</dd></div>' +
        '<div class="pp-cta__row pp-cta__row--subtotal"><dt>Subtotal Produk</dt><dd>' + escapeHtml(brk.subtotal) + '</dd></div>' +
        (voucherDiscount() > 0 ? '<div class="pp-cta__row"><dt>Voucher ' + escapeHtml(state.voucher.code) + '</dt><dd style="color:#16a34a">-' + escapeHtml(brk.voucher) + '</dd></div>' : '') +
        (uniqueCode > 0 ? '<div class="pp-cta__row" data-role="pp-cta-unique-row"><dt>Kode Unik</dt><dd>' + escapeHtml(brk.unique) + '</dd></div>' : '') +
        '<div class="pp-cta__row pp-cta__row--total"><dt>Total Keseluruhan</dt><dd>' + escapeHtml(brk.total) + '</dd></div>' +
        '</dl>' +
        renderCheckoutEstimateHtml(grandTotal())
      );
    }

    if (ctaSummaryEl) {
      ctaSummaryEl.addEventListener('click', function (e) {
        var toggle = e.target.closest('[data-role="pp-cta-toggle"]');
        if (!toggle) return;
        ctaOpen = !ctaOpen;
        toggle.setAttribute('aria-expanded', ctaOpen ? 'true' : 'false');
        var details = ctaSummaryEl.querySelector('#ppCtaDetails');
        if (details) details.hidden = !ctaOpen;
        measureCta();
      });
    }

    function renderStickyCta() {
      var nominal = state.selectedNominal;
      // Kunci render mencakup semua yang memengaruhi grandTotal() — jumlah dan
      // metode pembayaran, bukan cuma nominal — supaya kartu ini tidak diam
      // diam basi (lihat bug: harga tidak ikut update saat metode pembayaran
      // berbiaya dipilih).
      var key = nominal
        ? [nominal.id, state.quantity, state.paymentGroup, state.paymentMethod, state.manualAccountId, manualUniqueCode()].join('|')
        : 'empty';

      // Desktop (>=1024px): label statis "Pesan sekarang" seperti sebelumnya.
      var texts = desktopQuery.matches
        ? { empty: 'Pesan sekarang', selected: 'Pesan sekarang' }
        : { empty: 'Pilih Nominal Top Up', selected: 'Beli sekarang' };

      if (orderButtonLabelEl) {
        orderButtonLabelEl.textContent = nominal ? texts.selected : texts.empty;
      }
      if (ctaEl) ctaEl.setAttribute('data-state', nominal ? 'selected' : 'empty');

      if (ctaSummaryEl && key !== lastCtaKey) {
        ctaSummaryEl.innerHTML = nominal ? ctaSummaryHtml(nominal) : '';
      }
      lastCtaKey = key;
      syncCheckoutButton();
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
      revalidateVoucherIfStale();
      renderStickyCta();

      if (!state.selectedNominal) {
        orderSummaryEl.innerHTML = '<span data-role="pp-order-summary-empty">' + (plnMode === 'postpaid' ? 'Tagihan akan tersedia setelah pengecekan berhasil.' : 'Belum ada item produk yang dipilih.') + '</span>';
        return;
      }

      var fee = hasConcretePaymentChannel() ? estimateFee(state.paymentGroup) : 0;
      var uniqueCode = manualUniqueCode();
      var item = state.selectedNominal;

      // Gambar produk = ikon yang sama dengan kartu nominal (nominalIconFile);
      // bila nominal tidak punya ikon (voucher, pulsa, sosial media), jatuh ke
      // gambar game/kategori. Tidak ada aset baru.
      var iconFile = nominalIconFile(item, detail.kind);
      var imgSrc = iconFile ? NOMINAL_ICON_BASE + iconFile : (detail.image || '');
      var imgHtml = imgSrc
        ? '<img class="pp-order-summary__img' + (iconFile ? '' : ' pp-order-summary__img--game') +
          '" src="' + escapeHtml(imgSrc) + '" alt="" width="56" height="56">'
        : '';

      var manualSummary = isManualPaymentGroup(state.paymentGroup);
      function renderCheckoutEstimateHtml(totalIdr) {
        var est = detail.checkoutEstimate;
        if (!est || est.rateIsStale || !(Number(est.rateIdrPerUnit) > 0) || !(totalIdr > 0)) {
          return '';
        }
        var dec = Number.isInteger(est.decimals) ? est.decimals : 2;
        var factor = Math.pow(10, dec);
        var rate = Number(est.rateIdrPerUnit);
        var converted = Math.round((totalIdr / rate) * factor + Number.EPSILON) / factor;
        var formatted = (est.symbol || est.code) + converted.toLocaleString('id-ID', {
          minimumFractionDigits: dec,
          maximumFractionDigits: dec
        });
        var updatedLabel = est.rateEffectiveLabel || est.rateEffectiveAt || '';
        return (
          '<div class="pp-fx-card" data-role="pp-checkout-estimate" data-estimate-currency="' + escapeHtml(est.code) + '" ' +
          'style="margin-top:12px;padding:12px 14px;border-radius:12px;background:linear-gradient(135deg,rgba(59,130,246,0.12),rgba(14,165,233,0.06));border:1px solid rgba(96,165,250,0.32);box-shadow:0 4px 14px rgba(15,23,42,0.14);">' +
          '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">' +
            '<span data-role="pp-fx-title" style="font-size:12px;font-weight:700;letter-spacing:0.01em;opacity:0.9;">Estimasi dalam ' + escapeHtml(est.code) + '</span>' +
            '<span data-role="pp-fx-idr-pill" style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:700;background:rgba(59,130,246,0.18);border:1px solid rgba(96,165,250,0.38);">Pembayaran tetap dalam IDR</span>' +
          '</div>' +
          '<div data-role="pp-fx-amount" style="margin-top:6px;font-size:22px;font-weight:800;line-height:1.2;letter-spacing:-0.02em;">' + escapeHtml(formatted) + '</div>' +
          '<div data-role="pp-fx-note" style="margin-top:6px;font-size:11.5px;line-height:1.45;opacity:0.82;">' + escapeHtml(est.disclaimer || 'Estimasi berdasarkan kurs referensi terakhir. Nilai aktual dapat berbeda.') + '</div>' +
          (updatedLabel ? '<div data-role="pp-fx-updated" style="margin-top:4px;font-size:11px;opacity:0.7;">Diperbarui: ' + escapeHtml(updatedLabel) + '</div>' : '') +
          '</div>'
        );
      }

      var qty = Math.max(1, parseInt(state.quantity, 10) || 1);
      var unitSell = Math.round(Number(item.price) || 0);
      var hasPromo = Boolean(
        item.promoDisplay &&
        item.promoDisplay.hasValidReference &&
        Math.round(Number(item.promoDisplay.referencePrice) || 0) > unitSell &&
        !isOutOfStock(item)
      );
      var unitRef = hasPromo ? Math.round(Number(item.promoDisplay.referencePrice)) : unitSell;
      var hargaProduk = unitRef * qty;
      var diskonProduk = hasPromo ? (unitRef - unitSell) * qty : 0;
      var subtotalProduk = hargaProduk - diskonProduk;
      var adminFee = manualSummary ? 0 : Math.round(Number(fee) || 0);
      var cur = detail.currency;
      var brkSum = (function () {
        if (!cur || !cur.rateIdrPerUnit) {
          return {
            ref: formatDisplayMoney(hargaProduk, null),
            discount: diskonProduk > 0 ? '-' + formatDisplayMoney(diskonProduk, null) : formatDisplayMoney(0, null),
            subtotal: formatDisplayMoney(subtotalProduk, null),
            fee: formatDisplayMoney(adminFee, null),
            voucher: formatDisplayMoney(voucherDiscount(), null),
            unique: formatDisplayMoney(uniqueCode, null),
            total: formatDisplayMoney(grandTotal(), null),
          };
        }
        var dec = Number.isInteger(cur.decimals) ? cur.decimals : 2;
        var factor = Math.pow(10, dec);
        var rate = Number(cur.rateIdrPerUnit);
        var sym = cur.symbol || '';
        function conv(v) { return v > 0 ? Math.ceil((v / rate) * factor - 1e-9) / factor : 0; }
        function roundDec(v) { return Math.round(Math.max(0, v) * factor) / factor; }
        function fmt(v) { return sym + ' ' + roundDec(v).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec }); }
        var sub = conv(subtotalProduk);
        var ref = hargaProduk > subtotalProduk ? Math.max(sub, conv(hargaProduk)) : sub;
        var disc = roundDec(ref - sub);
        var vouch = voucherDiscount() > 0 ? Math.min(sub, conv(voucherDiscount())) : 0;
        var uniq = uniqueCode > 0 ? conv(uniqueCode) : 0;
        var tot = conv(grandTotal());
        var feeVal = adminFee > 0 ? roundDec(tot - (sub - vouch + uniq)) : 0;
        if (adminFee === 0) tot = roundDec(sub - vouch + uniq);
        return {
          ref: fmt(ref),
          discount: disc > 0 ? '-' + fmt(disc) : fmt(0),
          subtotal: fmt(sub),
          fee: fmt(feeVal),
          voucher: fmt(vouch),
          unique: fmt(uniq),
          total: fmt(tot),
        };
      })();

      orderSummaryEl.innerHTML =
        '<div class="pp-order-summary__body">' +
        '<div class="pp-order-summary__head">' + imgHtml +
        '<div class="pp-order-summary__title">' +
        (detail.name ? '<p class="pp-order-summary__game">' + escapeHtml(detail.name) + '</p>' : '') +
        '<p class="pp-order-summary__name">' + (item.badgesHtml || '') + escapeHtml(item.name) + '</p>' +
        '</div></div>' +
        (state.nickname ? '<p class="pp-order-summary__for">Untuk: ' + escapeHtml(state.nickname) + '</p>' : '') +
        '<dl class="pp-order-summary__rows">' +
        '<div class="pp-order-summary__row"><dt>Harga Produk</dt><dd>' + escapeHtml(brkSum.ref) + '</dd></div>' +
        '<div class="pp-order-summary__row pp-order-summary__row--discount"><dt>Diskon Produk</dt><dd>' + escapeHtml(brkSum.discount) + '</dd></div>' +
        '<div class="pp-order-summary__row" data-role="pp-fee-row"><dt>Biaya Admin</dt><dd>' + escapeHtml(brkSum.fee) + '</dd></div>' +
        '<div class="pp-order-summary__row pp-order-summary__row--subtotal"><dt>Subtotal Produk</dt><dd>' + escapeHtml(brkSum.subtotal) + '</dd></div>' +
        (voucherDiscount() > 0 ? '<div class="pp-order-summary__row" data-role="pp-voucher-row"><dt>Voucher ' + escapeHtml(state.voucher.code) + '</dt><dd style="color:#16a34a">-' + escapeHtml(brkSum.voucher) + '</dd></div>' : '') +
        (uniqueCode > 0 ? '<div class="pp-order-summary__row" data-role="pp-unique-code-row"><dt>Kode Unik</dt><dd>' + escapeHtml(brkSum.unique) + '</dd></div>' : '') +
        '</dl>' +
        '<div class="pp-order-summary__total"><span>Total Keseluruhan</span>' +
        '<span class="pp-order-summary__total-value" data-role="pp-total-value">' + escapeHtml(brkSum.total) + '</span></div>' +
        renderCheckoutEstimateHtml(grandTotal()) +
        '</div>';
    }

    /* ------------------------------------------------------------ checkout */

    function isCheckoutReady() {
      return Boolean(state.selectedNominal) && !isOutOfStock(state.selectedNominal) && !validateBeforeOrder();
    }

    function syncCheckoutButton() {
      if (!orderButtonEl) return;
      var checkoutReady = isCheckoutReady();
      var disabled = state.submitting;
      orderButtonEl.disabled = disabled;
      orderButtonEl.setAttribute('aria-disabled', disabled ? 'true' : 'false');
      orderButtonEl.setAttribute('data-checkout-ready', checkoutReady ? 'true' : 'false');
      orderButtonEl.classList.remove('is-disabled');
      orderButtonEl.classList.toggle('is-loading', state.submitting);
    }

    function setSubmitting(value) {
      state.submitting = value;
      syncCheckoutButton();
    }

    function validateBeforeOrder() {
      if (!state.selectedNominal || isOutOfStock(state.selectedNominal)) return plnMode === 'postpaid' ? 'Tagihan akan tersedia setelah pengecekan berhasil.' : 'Pilih nominal terlebih dahulu.';
      if (accountMissing()) return 'Isi data akun terlebih dahulu.';
      if (requireCheck && !state.idVerified) return 'ID belum terverifikasi. Periksa kembali data akun.';
      if (!state.paymentGroup) return 'Pilih metode pembayaran terlebih dahulu.';
      if (state.paymentGroup === 'manual_transfer' && !state.manualAccountId) return 'Pilih rekening tujuan transfer.';
      if (state.paymentGroup !== 'manual_transfer' && !state.paymentMethod) return 'Pilih metode pembayaran terlebih dahulu.';
      if (state.paymentGroup !== 'manual_transfer') {
        var selectedMethod = ((paymentChannels[state.paymentGroup] || {}).methods || [])
          .filter(function (m) { return m.code === state.paymentMethod; })[0];
        var limitNote = selectedMethod ? methodLimitNote(state.paymentGroup, selectedMethod) : null;
        if (limitNote) return limitNote + ' untuk ' + selectedMethod.label + '. Pilih metode lain.';
      }

      if (!customer) {
        if (!state.name.trim()) return 'Nama wajib diisi.';
        if (!state.email.trim()) return 'Email wajib diisi untuk pengiriman bukti pembayaran.';
        if (!isValidEmail(state.email)) return 'Format email tidak valid.';
        if (!state.phone.trim()) return 'Nomor WhatsApp wajib diisi.';
        if (!isValidPhone(state.phone)) return 'Format nomor WhatsApp tidak valid.';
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
      if (!state.selectedNominal || isOutOfStock(state.selectedNominal)) {
        return { step: nominalStepEl, focus: nominalStepEl.querySelector('.pp-nominal-btn:not([disabled])') };
      }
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

      var paymentUnmet =
        !state.paymentGroup ||
        (state.paymentGroup === 'manual_transfer' && !state.manualAccountId) ||
        (state.paymentGroup !== 'manual_transfer' && !state.paymentMethod);
      if (!paymentUnmet && state.paymentGroup !== 'manual_transfer') {
        var selectedMethod = ((paymentChannels[state.paymentGroup] || {}).methods || [])
          .filter(function (m) { return m.code === state.paymentMethod; })[0];
        if (selectedMethod && methodLimitNote(state.paymentGroup, selectedMethod)) {
          paymentUnmet = true;
        }
      }
      if (paymentUnmet) {
        var pf = paymentStepEl.querySelector('[data-method-key]:not([disabled])') ||
          paymentStepEl.querySelector('[data-pay-group]:not([disabled])');
        return { step: paymentStepEl, focus: pf };
      }

      if (!customer) {
        if (!state.name.trim()) return { step: contactStepEl, focus: contactStepEl.querySelector('[data-role="pp-name"]') };
        if (!state.email.trim() || !isValidEmail(state.email)) return { step: contactStepEl, focus: contactStepEl.querySelector('[data-role="pp-email"]') };
        if (!state.phone.trim() || !isValidPhone(state.phone)) return { step: contactStepEl, focus: contactStepEl.querySelector('[data-role="pp-phone"]') };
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
      var scrollTarget = t.focus || t.step;
      try {
        scrollTarget.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'center' });
      } catch (e) {
        scrollTarget.scrollIntoView();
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
     * Popup info "Pembayaran Manual" — interstitial WAJIB sebelum order
     * transfer manual pertama kali dibuat pada sesi pemilihan grup ini (lihat
     * state.manualConfirmed). Cuma tombol X: menutupnya = mengonfirmasi, klik
     * "Beli Sekarang" berikutnya baru benar-benar menjalankan handleOrder()
     * (POST checkout). Markup dibuat/dibuang dari DOM saat buka/tutup (bukan
     * lewat atribut hidden) supaya lepas dari .pp-cc-modal { display:flex }
     * yang SELALU flex terlepas dari hidden — kelas ini reuse styling
     * .pp-cc-modal (product.blade.php, sebelumnya modal kartu kredit) yang
     * sudah ada di payment.css tapi sudah tidak dipakai JS mana pun lagi;
     * TIDAK ada CSS baru yang ditambahkan untuk popup ini.
     */
    var manualConfirmModalEl = null;

    /** Grup yang dibuktikan lewat unggah bukti & diverifikasi admin (transfer
     *  manual + QRIS manual) — sama dengan VipTransaction::MANUAL_GROUPS. */
    function isManualPaymentGroup(group) {
      return group === 'manual_transfer' || group === 'qris_manual';
    }

    function closeManualConfirmModal() {
      var el = manualConfirmModalEl;
      if (!el) return;
      manualConfirmModalEl = null;
      state.manualConfirmed = true;
      el.classList.remove('is-open');
      // Selaras dengan durasi transisi .pp-cc-modal__box/.pp-cc-modal__backdrop
      // (.2s) supaya animasi keluar sempat terlihat sebelum elemen dibuang.
      setTimeout(function () {
        if (el.parentNode) el.parentNode.removeChild(el);
      }, 220);
    }

    function openManualConfirmModal() {
      if (manualConfirmModalEl) return;

      var el = document.createElement('div');
      el.className = 'pp-cc-modal';
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');
      el.setAttribute('aria-label', 'Pembayaran Manual');
      el.innerHTML =
        '<div class="pp-cc-modal__backdrop"></div>' +
        '<div class="pp-cc-modal__box" role="document">' +
        '<div class="pp-cc-modal__head">' +
        '<div class="pp-cc-modal__head-text"><h3>Pembayaran Manual</h3></div>' +
        '<button type="button" class="pp-cc-modal__x" aria-label="Tutup">&times;</button>' +
        '</div>' +
        '<div class="pp-cc-modal__body">' +
        '<p>Pembayaran dilakukan secara manual. Setelah Anda mengunggah bukti pembayaran, admin memverifikasinya secara manual dan lama prosesnya tidak dapat dipastikan.</p>' +
        '<p>Pastikan Anda mentransfer tepat sesuai nominal Total Transfer yang tertera. Pesanan baru diproses setelah pembayaran disetujui.</p>' +
        '</div>' +
        '</div>';

      document.body.appendChild(el);
      manualConfirmModalEl = el;

      el.querySelector('.pp-cc-modal__x').addEventListener('click', closeManualConfirmModal);

      // requestAnimationFrame: elemen harus sempat dirender pada state awal
      // (tanpa .is-open) dulu supaya transisi masuk .pp-cc-modal CSS jalan,
      // bukan langsung melompat ke kondisi akhir.
      requestAnimationFrame(function () {
        if (manualConfirmModalEl === el) el.classList.add('is-open');
      });
    }

    function newCheckoutKey() {
      var bytes = new Uint8Array(16);
      var c = window.crypto || window.msCrypto;
      if (c && c.getRandomValues) {
        c.getRandomValues(bytes);
      } else {
        for (var i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
      }
      return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    var orderConfirmModalEl = null;
    var orderConfirmKeyHandler = null;

    function resolveSelectedPaymentLabel() {
      var group = state.paymentGroup;
      if (!group) return '-';
      var itemLabel = selectedItemLabel(group);
      if (itemLabel) return itemLabel;
      var rule = paymentChannels[group] || {};
      return rule.label || group;
    }

    function resolveZoneDisplayValue() {
      var raw = state.zone.trim();
      if (!raw) return '';
      if (zoneOptions.length) {
        for (var i = 0; i < zoneOptions.length; i++) {
          var opt = zoneOptions[i];
          if (opt && String(opt.value) === raw) {
            return opt.label || raw;
          }
        }
      }
      return raw;
    }

    function closeOrderConfirmModal(force) {
      var el = orderConfirmModalEl;
      if (!el) return;
      if (state.submitting && !force) return;
      orderConfirmModalEl = null;
      if (orderConfirmKeyHandler) {
        document.removeEventListener('keydown', orderConfirmKeyHandler);
        orderConfirmKeyHandler = null;
      }
      el.classList.remove('is-open');
      document.body.style.overflow = '';
      setTimeout(function () {
        if (el.parentNode) el.parentNode.removeChild(el);
      }, 210);
    }

    function openOrderConfirmModal() {
      if (orderConfirmModalEl || state.submitting) return;

      var rows = [];
      if (state.nickname) {
        rows.push({ label: 'Username', value: state.nickname });
      }
      if (!noTarget && state.target.trim()) {
        var idLabel = detail.kind === 'game' ? 'ID' : (detail.targetLabel || 'ID');
        rows.push({ label: idLabel, value: state.target.trim() });
      } else if (noTarget && (state.phone || (customer && customer.phone))) {
        rows.push({ label: 'No. Tujuan', value: (state.phone || (customer && customer.phone) || '').trim() });
      }
      if (hasZoneField && state.zone.trim()) {
        rows.push({ label: 'Server', value: resolveZoneDisplayValue() });
      }

      var itemText = state.selectedNominal ? state.selectedNominal.name : '-';
      if (quantityRules.enabled && state.quantity > 1) {
        itemText += ' (×' + formatIDR(state.quantity) + ')';
      }
      rows.push({ label: 'Item', value: itemText });
      rows.push({ label: 'Product', value: detail.name || '-' });
      if (state.selectedNominal && state.selectedNominal.promoDisplay && !isOutOfStock(state.selectedNominal)) {
        rows.push({ label: 'Diskon Produk', value: state.selectedNominal.promoDisplay.label });
      }
      rows.push({ label: 'Payment', value: resolveSelectedPaymentLabel() });

      var rowsHtml = rows.map(function (r) {
        return '<div class="pp-confirm-modal__row"><dt>' + escapeHtml(r.label) + '</dt><dd>' + escapeHtml(r.value) + '</dd></div>';
      }).join('');

      var termsUrl = detail.termsUrl || '/syarat-ketentuan';

      var el = document.createElement('div');
      el.className = 'pp-confirm-modal';
      el.id = 'pp-order-confirm-modal';
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');
      el.setAttribute('aria-labelledby', 'ppConfirmModalTitle');
      el.innerHTML =
        '<div class="pp-confirm-modal__backdrop" data-role="pp-confirm-backdrop"></div>' +
        '<div class="pp-confirm-modal__box" role="document">' +
          '<div class="pp-confirm-modal__badge" aria-hidden="true">' +
            '<svg viewBox="0 0 112 96" width="104" height="88" fill="none" xmlns="http://www.w3.org/2000/svg">' +
              '<circle cx="56" cy="48" r="28" fill="#5CB874"/>' +
              '<path d="M44 48.5L52 56.5L68.5 40" stroke="#FFFFFF" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>' +
              '<rect x="33" y="13" width="6" height="6" rx="1" transform="rotate(28 33 13)" stroke="#94A3B8" stroke-width="1.8"/>' +
              '<path d="M81 11L85 21M76 18L88 15" stroke="#F87171" stroke-width="2.6" stroke-linecap="round"/>' +
              '<circle cx="94" cy="40" r="3" stroke="#94A3B8" stroke-width="1.8"/>' +
              '<path d="M22 68L25 75M19 72L28 71" stroke="#F87171" stroke-width="2.2" stroke-linecap="round"/>' +
              '<rect x="75" y="76" width="6" height="6" rx="1" transform="rotate(-18 75 76)" stroke="#94A3B8" stroke-width="1.8"/>' +
            '</svg>' +
          '</div>' +
          '<h3 class="pp-confirm-modal__title" id="ppConfirmModalTitle">Buat Pesanan</h3>' +
          '<p class="pp-confirm-modal__desc">Pastikan data akun Kamu dan produk yang Kamu pilih valid dan sesuai.</p>' +
          '<dl class="pp-confirm-modal__summary" data-role="pp-confirm-summary">' + rowsHtml + '</dl>' +
          '<label class="pp-confirm-modal__terms" for="ppConfirmTermsCheckbox">' +
            '<input type="checkbox" id="ppConfirmTermsCheckbox" class="pp-confirm-modal__checkbox" data-role="pp-confirm-terms">' +
            '<span>Dengan mengklik <strong>Pesan Sekarang</strong>, kamu sudah menyetujui <a href="' + escapeHtml(termsUrl) + '" target="_blank" rel="noopener">Syarat &amp; Ketentuan</a> yang berlaku</span>' +
          '</label>' +
          '<div class="pp-confirm-modal__actions">' +
            '<button type="button" class="pp-confirm-modal__btn pp-confirm-modal__btn--primary" data-role="pp-confirm-submit" disabled aria-disabled="true">Pesan Sekarang!</button>' +
            '<button type="button" class="pp-confirm-modal__btn pp-confirm-modal__btn--secondary" data-role="pp-confirm-cancel">Batalkan</button>' +
          '</div>' +
        '</div>';

      document.body.appendChild(el);
      document.body.style.overflow = 'hidden';
      orderConfirmModalEl = el;

      var termsCb = el.querySelector('[data-role="pp-confirm-terms"]');
      var submitBtn = el.querySelector('[data-role="pp-confirm-submit"]');
      var cancelBtn = el.querySelector('[data-role="pp-confirm-cancel"]');
      var backdropEl = el.querySelector('[data-role="pp-confirm-backdrop"]');

      function syncConfirmSubmit() {
        var canSubmit = Boolean(termsCb && termsCb.checked) && !state.submitting;
        if (submitBtn) {
          submitBtn.disabled = !canSubmit;
          submitBtn.setAttribute('aria-disabled', canSubmit ? 'false' : 'true');
        }
      }

      if (termsCb) {
        termsCb.addEventListener('change', syncConfirmSubmit);
      }

      if (cancelBtn) {
        cancelBtn.addEventListener('click', function () {
          closeOrderConfirmModal(false);
        });
      }

      if (backdropEl) {
        backdropEl.addEventListener('click', function () {
          closeOrderConfirmModal(false);
        });
      }

      if (submitBtn) {
        submitBtn.addEventListener('click', function () {
          if (state.submitting) return;
          if (!termsCb || !termsCb.checked) {
            showToast('Centang persetujuan Syarat & Ketentuan terlebih dahulu.');
            return;
          }
          submitBtn.disabled = true;
          submitBtn.setAttribute('aria-disabled', 'true');
          submitBtn.textContent = 'Memproses...';
          if (cancelBtn) cancelBtn.disabled = true;
          closeOrderConfirmModal(true);
          submitConfirmedOrder();
        });
      }

      orderConfirmKeyHandler = function (e) {
        if (e.key === 'Escape') {
          closeOrderConfirmModal(false);
        }
      };
      document.addEventListener('keydown', orderConfirmKeyHandler);

      requestAnimationFrame(function () {
        if (orderConfirmModalEl === el) {
          el.classList.add('is-open');
          if (termsCb) {
            try { termsCb.focus({ preventScroll: true }); } catch (e) {}
          }
        }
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

      // Kode voucher diisi tetapi belum dicek: tampilkan potongannya dulu, jangan diterapkan diam-diam.
      if ((state.voucher.code || '').trim() && voucherDiscount() === 0) {
        showToast('Klik "Pakai" untuk memeriksa voucher, atau kosongkan kolom voucher.');
        if (voucherEl) voucherEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }

      // Transfer manual: klik pertama pada sesi pemilihan grup ini cuma
      // membuka popup info waktu proses, TIDAK membuat order (tidak ada
      // setSubmitting/POST di jalur ini). Klik kedua (state.manualConfirmed
      // sudah true dari closeManualConfirmModal()) baru lanjut membuka modal
      // konfirmasi Buat Pesanan.
      if (isManualPaymentGroup(state.paymentGroup) && !state.manualConfirmed) {
        openManualConfirmModal();
        return;
      }

      // Tampilkan modal konfirmasi "Buat Pesanan" sebelum mengirim POST /checkout.
      openOrderConfirmModal();
    }

    function submitConfirmedOrder() {
      if (state.submitting) return;

      var error = validateBeforeOrder();
      if (error) {
        showToast(error);
        guideToUnmet();
        return;
      }

      setSubmitting(true);

      // Pesanan sedang dibuat: layar ditahan supaya tidak ada klik/bayar ganda.
      var loader = window.AligoLoading && window.AligoLoading.start({
        title: 'Sedang memproses pesanan...',
        text: 'Mohon tunggu dan jangan melakukan pembayaran ulang.',
        blocking: true,
        slowText: 'Masih diproses. Mohon tunggu dan jangan melakukan pembayaran ulang.',
      });
      var redirecting = false;

      Promise.resolve()
        .then(function () {
          var payload = {
            service_id: state.selectedNominal.id,
            category_slug: detail.slug || null,
            country_code: detail.countryCode || null,
            target: state.target.trim(),
            zone: state.zone.trim() || null,
            quantity: quantityRules.enabled ? state.quantity : 1,
            payment_group: state.paymentGroup,
            payment_channel: state.paymentGroup === 'manual_transfer' ? 'manual' : state.paymentMethod,
            manual_transfer_account_id: state.paymentGroup === 'manual_transfer' ? state.manualAccountId : null,
            terms_accepted: true,
          };

          if (isManualPaymentGroup(state.paymentGroup)) {
            var uniqueCode = manualUniqueCode();
            if (uniqueCode > 0) {
              payload.preferred_unique_code = uniqueCode;
            }
          }

          if (voucherDiscount() > 0) {
            payload.voucher_code = state.voucher.code;
          }

          if (!customer) {
            payload.name = state.name.trim();
            payload.email = state.email.trim();
            payload.phone = state.phone.trim();
          }

          var fingerprint = JSON.stringify(payload);
          if (!state.checkoutKey || state.checkoutFingerprint !== fingerprint) {
            state.checkoutKey = newCheckoutKey();
            state.checkoutFingerprint = fingerprint;
          }
          payload.idempotency_key = state.checkoutKey;

          return postJSON(detail.checkoutUrl, payload, {
            serverMessage: 'Terjadi kendala saat memproses pesanan. Silakan coba lagi.',
          });
        })
        .then(function (body) {
          var data = body.data || {};
          redirecting = Boolean(data.redirect_url);
          if (redirecting && loader) {
            loader.update({ title: 'Menyiapkan pembayaran...', text: 'Anda akan dialihkan ke halaman pembayaran.' });
          }
          openPayment(data, loader);
        })
        .catch(function (err) {
          if (err && err.isMaintenance) {
            if (loader && typeof loader.done === 'function') loader.done();
            else if (loader && typeof loader.close === 'function') loader.close();
            showCheckoutMaintenanceModal(err.message);
            return;
          }
          if (loader) loader.fail(err.message, { title: 'Pesanan belum dapat diproses' });
          else showToast(err.message);
        })
        .then(function () {
          // Setelah redirect tombol tetap terkunci sampai halaman berpindah;
          // membukanya sekarang memberi celah klik ganda saat navigasi.
          if (!redirecting) setSubmitting(false);
        });
    }

    function showCheckoutMaintenanceModal(message) {
      var existing = document.getElementById('aligoCheckoutMaintModal');
      if (existing) existing.remove();

      var overlay = document.createElement('div');
      overlay.id = 'aligoCheckoutMaintModal';
      overlay.setAttribute('role', 'dialog');
      overlay.setAttribute('aria-modal', 'true');
      overlay.setAttribute('aria-labelledby', 'aligoCheckoutMaintTitle');
      overlay.style.cssText = 'position:fixed;inset:0;z-index:10050;display:flex;align-items:center;justify-content:center;padding:18px;background:rgba(9,12,17,0.78);backdrop-filter:blur(4px);';

      var dialog = document.createElement('div');
      dialog.style.cssText = 'width:100%;max-width:440px;background:#121721;border:1px solid rgba(198,198,42,0.34);border-radius:20px;padding:28px 24px 22px;color:#F1F5F9;box-shadow:0 24px 64px rgba(0,0,0,0.55);text-align:center;';

      var iconWrap = document.createElement('div');
      iconWrap.style.cssText = 'width:68px;height:68px;margin:0 auto 14px;border-radius:18px;background:linear-gradient(135deg,rgba(0,80,193,0.22),rgba(198,198,42,0.16));border:1px solid rgba(198,198,42,0.32);display:flex;align-items:center;justify-content:center;';
      iconWrap.innerHTML = '<svg width="38" height="38" viewBox="0 0 40 40" fill="none" aria-hidden="true">'
        + '<path d="M6 9h4.5l2.6 13.2a2.2 2.2 0 0 0 2.16 1.8h12.2a2.2 2.2 0 0 0 2.13-1.66L32 13H12.2" stroke="#93C5FD" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>'
        + '<circle cx="16.5" cy="30" r="2.2" fill="#93C5FD"/><circle cx="26.5" cy="30" r="2.2" fill="#93C5FD"/>'
        + '<circle cx="29.5" cy="11.5" r="7.5" fill="#121721" stroke="#C6C62A" stroke-width="2"/>'
        + '<path d="M27.2 13.8l4.6-4.6M28.4 9.2h3.4v3.4" stroke="#C6C62A" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>'
        + '</svg>';

      var badge = document.createElement('div');
      badge.textContent = 'Maintenance · ALIGO';
      badge.style.cssText = 'display:inline-block;padding:4px 12px;border-radius:999px;background:rgba(198,198,42,0.14);border:1px solid rgba(198,198,42,0.34);color:#E8E85A;font-size:11px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;margin-bottom:10px;';

      var title = document.createElement('h3');
      title.id = 'aligoCheckoutMaintTitle';
      title.textContent = 'Checkout Sedang Maintenance';
      title.style.cssText = 'margin:0 0 10px;font-size:19px;font-weight:800;color:#FFFFFF;line-height:1.3;';

      var bodyText = document.createElement('p');
      bodyText.textContent = message || 'Checkout sedang dinonaktifkan sementara karena maintenance. Silakan coba beberapa saat lagi.';
      bodyText.style.cssText = 'margin:0 0 20px;font-size:14px;line-height:1.65;color:#CBD5E1;white-space:pre-line;';

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = 'Mengerti';
      btn.style.cssText = 'width:100%;background:#C6C62A;color:#10242C;border:0;border-radius:12px;padding:11px 20px;font-size:14px;font-weight:800;cursor:pointer;';

      function closeModal() {
        overlay.remove();
      }

      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        closeModal();
      });
      ['click', 'mousedown', 'pointerdown'].forEach(function (evtName) {
        overlay.addEventListener(evtName, function (e) {
          if (e.target === overlay) {
            e.preventDefault();
            e.stopPropagation();
          }
        });
      });
      overlay.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          e.preventDefault();
          e.stopPropagation();
        }
      });

      dialog.appendChild(iconWrap);
      dialog.appendChild(badge);
      dialog.appendChild(title);
      dialog.appendChild(bodyText);
      dialog.appendChild(btn);
      overlay.appendChild(dialog);
      document.body.appendChild(overlay);
      btn.focus();
    }

    // Kembali dari halaman pembayaran (bfcache) — pulihkan tombol.
    window.addEventListener('pageshow', function (e) {
      if (e.persisted) {
        // Kembali ke halaman ini = aksi baru; jangan memakai ulang kunci lama.
        state.checkoutKey = null;
        state.checkoutFingerprint = null;
        setSubmitting(false);
      }
    });

    /**
     * Pesanan dan tagihannya sudah sah terbit di titik ini (lihat
     * CheckoutController) — redirect_url selalu ada pada respons sukses,
     * menuju halaman /pembayaran/{reference} milik sendiri yang merender
     * detail bayar Tripay (VA / kode bayar / QR / tombol e-wallet).
     */
    function openPayment(data, loader) {
      if (data.redirect_url) {
        window.location.href = data.redirect_url;
        return;
      }
      var message = 'Pesanan dibuat, tapi halaman pembayaran gagal dibuka. Cek email untuk link bayarnya.';
      if (loader) loader.fail(message, { title: 'Pesanan sudah dibuat' });
      else showToast(message);
    }

    /* ------------------------------------------------- tab + responsif */

    var desktopQuery = window.matchMedia('(min-width: 1024px)');
    var reduceMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');

    // Keyboard-aware mobile checkout: saat input fokus di mobile, tandai .pp-keyboard-open
    // agar .pp-cta tidak menutupi kolom yang sedang diketik; pulih otomatis saat blur.
    root.addEventListener('focusin', function (e) {
      if (!desktopQuery.matches && e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) {
        root.classList.add('pp-keyboard-open');
      }
    });
    root.addEventListener('focusout', function () {
      setTimeout(function () {
        var active = document.activeElement;
        if (!active || !root.contains(active) || !/^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName)) {
          root.classList.remove('pp-keyboard-open');
        }
      }, 120);
    });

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