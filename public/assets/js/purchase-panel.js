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

  var DEFAULT_NOMINAL_ICON = '/assets/images/general/diamond-icon.png';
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
      submitting: false,
      activeTab: 'transaksi',
      priceFilterKey: null,
      paymentGroup: null,
      paymentMethod: null,
      manualAccountId: null,
    };

    var hasZoneField = Boolean(detail.zoneLabel);
    var zoneOptions = Array.isArray(detail.zoneOptions) ? detail.zoneOptions : [];
    var canCheckId = Boolean(detail.nicknameUrl);
    var requireCheck = Boolean(detail.requireCheck) && canCheckId;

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
      return !state.target.trim() || (hasZoneField && !state.zone.trim());
    }

    /** Nominal terkunci sampai ID terverifikasi bila provider mendukung cek ID:
     *  pesanan yang sudah diteruskan ke provider tidak bisa dibatalkan. */
    function nominalLocked() {
      return accountMissing() || (requireCheck && !state.idVerified);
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

    function zoneFieldHtml() {
      if (!hasZoneField) return '';

      var label = '<label for="ppZone" class="pp-field__label">' + escapeHtml(detail.zoneLabel) + '</label>';

      if (zoneOptions.length) {
        var options = '<option value="">Pilih ' + escapeHtml(detail.zoneLabel) + '</option>';
        zoneOptions.forEach(function (opt) {
          options += '<option value="' + escapeHtml(opt.value) + '">' + escapeHtml(opt.label) + '</option>';
        });
        return '<div>' + label + '<select id="ppZone" data-role="pp-zone" class="pp-input">' + options + '</select></div>';
      }

      // Mobile Legends dkk: zone-nya nomor unik tiap akun, bukan daftar tetap.
      return '<div>' + label +
        '<input id="ppZone" type="text" data-role="pp-zone" class="pp-input" placeholder="Masukkan ' +
        escapeHtml(detail.zoneLabel) + '" inputmode="numeric" autocomplete="off"></div>';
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

      accountStepEl.innerHTML =
        stepHeaderHtml(STEP_ACCOUNT, 'Masukkan data akun') +
        '<div class="pp-step__body">' +
        '<div class="pp-field-grid">' +
        '<div>' +
        '<label for="ppTarget" class="pp-field__label">' + escapeHtml(detail.idLabel) +
        (detail.idTooltip ? ' <span class="pp-field__hint" title="' + escapeHtml(detail.idTooltip) + '">&#9432;</span>' : '') +
        '</label>' +
        '<input id="ppTarget" type="text" data-role="pp-target" class="pp-input" autocomplete="off" placeholder="' +
        escapeHtml(detail.idPlaceholder || 'Masukkan ' + detail.idLabel) + '">' +
        '</div>' +
        zoneFieldHtml() +
        '</div>' +
        statusHtml +
        '</div>';

      var targetInput = accountStepEl.querySelector('[data-role="pp-target"]');
      targetInput.value = state.target;
      targetInput.addEventListener('input', function (e) {
        state.target = e.target.value;
        onAccountFieldChanged();
      });

      var zoneInput = accountStepEl.querySelector('[data-role="pp-zone"]');
      if (zoneInput) {
        zoneInput.value = state.zone;
        zoneInput.addEventListener('change', function (e) {
          state.zone = e.target.value;
          onAccountFieldChanged();
        });
        if (zoneInput.tagName === 'INPUT') {
          zoneInput.addEventListener('input', function (e) {
            state.zone = e.target.value;
            onAccountFieldChanged();
          });
        }
      }
    }

    var checkIdTimer = null;

    /** Dipanggil tiap ID/Server berubah. Membatalkan verifikasi sebelumnya —
     *  kalau tidak, pelanggan bisa cek ID A lalu mengganti ke ID B dan tetap
     *  lolos — lalu menjadwalkan cek ulang otomatis bila datanya sudah
     *  lengkap. */
    function onAccountFieldChanged() {
      if (checkIdTimer) clearTimeout(checkIdTimer);

      if (state.idVerified || state.nickname) {
        state.idVerified = false;
        state.nickname = null;
      }

      // Nominal disembunyikan/ditampilkan berdasarkan accountMissing() dan
      // idVerified, dan keduanya baru saja bisa berubah di atas — render
      // ulang SELALU di sini, bukan hanya saat verifikasi dibatalkan.
      // Sebelumnya nominal tidak pernah terbuka untuk layanan yang tidak
      // punya cek ID (prepaid/social): early return di bawah membuat
      // render ulang tidak pernah tercapai begitu ID selesai diisi.
      renderNominalStep();

      if (!canCheckId || accountMissing()) {
        renderCheckStatus(null);
        return;
      }

      renderCheckStatus(null);
      checkIdTimer = setTimeout(checkId, DEBOUNCE_CHECK_MS);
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

    function checkId() {
      if (state.checking || accountMissing()) return;

      // ID/Server yang dikirim ke server pada saat permintaan ini dibuat —
      // dicocokkan lagi begitu respons datang (lihat di bawah), supaya hasil
      // cek yang sudah basi (pelanggan sempat mengetik ID lain) tidak
      // menimpa status yang lebih baru.
      var requestedTarget = state.target;
      var requestedZone = state.zone;

      state.checking = true;
      renderCheckStatus({ type: 'loading', message: 'Mengecek ID...' });

      postJSON(detail.nicknameUrl, { target: requestedTarget, zone: requestedZone || null })
        .then(function (body) {
          if (requestedTarget !== state.target || requestedZone !== state.zone) return;

          if (body.found === false) {
            state.idVerified = false;
            state.nickname = null;
            // Pesan mentah dari provider sering berbunyi teknis ("Failed",
            // kode internal) — diseragamkan jadi satu kalimat yang jelas bagi
            // pelanggan, bukan diteruskan apa adanya.
            renderCheckStatus({ type: 'error', message: 'ID Anda tidak ditemukan.' });
          } else {
            state.idVerified = true;
            state.nickname = body.nickname || null;
            renderCheckStatus({ type: 'ok', message: body.message || body.nickname });
          }
        })
        .catch(function () {
          if (requestedTarget !== state.target || requestedZone !== state.zone) return;
          state.idVerified = false;
          state.nickname = null;
          renderCheckStatus({ type: 'error', message: 'ID Anda tidak ditemukan.' });
        })
        .then(function () {
          if (requestedTarget !== state.target || requestedZone !== state.zone) return;
          state.checking = false;
          renderNominalStep();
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
            '" data-nominal-id="' + escapeHtml(item.id) + '">' +
            (item.note ? '<span class="pp-nominal-btn__note" title="' + escapeHtml(item.note) + '">&#9432;</span>' : '') +
            '<div class="pp-nominal-btn__body">' +
            '<p class="pp-nominal-btn__name">' + escapeHtml(item.name) +
            // Nominal dengan nama identik antar-region hanya dibedakan kodenya.
            // Menyembunyikan kode berarti menjual layanan region lain ke pemain
            // Indonesia, dan pesanannya ditolak provider.
            (item.variant ? '<span class="pp-nominal-btn__variant">' + escapeHtml(item.variant) + '</span>' : '') +
            '</p>' +
            '<p class="pp-nominal-btn__price">' +
            '<img src="' + DEFAULT_NOMINAL_ICON + '" alt="" class="pp-nominal-btn__icon"> Rp ' + formatIDR(item.price) +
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

    function selectNominal(id) {
      if (accountMissing()) {
        showToast('Isi data akun terlebih dahulu.');
        return;
      }
      if (requireCheck && !state.idVerified) {
        showToast('ID belum terverifikasi. Periksa kembali data akun.');
        return;
      }

      state.selectedNominal = findNominal(id);
      state.quantity = clampQuantity(state.quantity);

      // Nominal baru bisa mengubah kelayakan grup kanal (minimal transaksi) —
      // pilihan sebelumnya dilepas alih-alih diam-diam dipertahankan padahal
      // mungkin sudah tidak lagi memenuhi syarat.
      state.paymentGroup = null;
      state.paymentMethod = null;
      state.manualAccountId = null;

      renderNominalStep();
      renderQuantityStep();
      renderPaymentStep();
      renderOrderSummary();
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
    var PAYMENT_GROUP_ORDER = ['virtual_account', 'cstore', 'qris', 'ewallet', 'manual_transfer'];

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

    function selectPaymentGroup(group) {
      if (!groupEligible(group) || state.paymentGroup === group) return;

      state.paymentGroup = group;
      state.paymentMethod = null;
      state.manualAccountId = null;

      // Satu-satunya pilihan dalam grup langsung terpilih — satu klik lebih
      // sedikit untuk QRIS/manual transfer bila cuma ada satu opsi.
      var rule = paymentChannels[group] || {};
      if (group === 'manual_transfer') {
        if ((rule.accounts || []).length === 1) state.manualAccountId = rule.accounts[0].id;
      } else if ((rule.methods || []).length === 1) {
        state.paymentMethod = rule.methods[0].code;
      }

      renderPaymentStep();
      renderOrderSummary();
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

      var methodsHtml = '';

      if (state.paymentGroup === 'manual_transfer') {
        var accounts = (paymentChannels.manual_transfer && paymentChannels.manual_transfer.accounts) || [];
        methodsHtml = '<div class="pp-pay-methods">' + accounts.map(function (acc) {
          var selected = state.manualAccountId === acc.id;
          return (
            '<button type="button" class="pp-pay-method' + (selected ? ' is-selected' : '') +
            '" data-manual-account="' + acc.id + '">' +
            '<img src="' + escapeHtml(acc.logo) + '" alt="" class="pp-pay-method__logo">' +
            '<span>' + escapeHtml(acc.bank_name) + '<br><small>' + escapeHtml(acc.account_number) + '</small></span>' +
            '</button>'
          );
        }).join('') + '</div>';
      } else if (state.paymentGroup) {
        var methods = (paymentChannels[state.paymentGroup] || {}).methods || [];
        if (methods.length > 1) {
          methodsHtml = '<div class="pp-pay-methods">' + methods.map(function (m) {
            var selected = state.paymentMethod === m.code;
            return (
              '<button type="button" class="pp-pay-method' + (selected ? ' is-selected' : '') +
              '" data-pay-method="' + m.code + '">' +
              '<img src="' + escapeHtml(m.logo) + '" alt="" class="pp-pay-method__logo">' +
              '<span>' + escapeHtml(m.label) + '</span>' +
              '</button>'
            );
          }).join('') + '</div>';
        }
      }

      paymentStepEl.innerHTML =
        stepHeaderHtml(STEP_PAYMENT, 'Metode pembayaran') +
        '<div class="pp-step__body">' +
        '<div class="pp-pay-groups">' + groupsHtml + '</div>' +
        methodsHtml +
        '</div>';

      paymentStepEl.querySelectorAll('[data-pay-group]').forEach(function (btn) {
        btn.addEventListener('click', function () { selectPaymentGroup(btn.getAttribute('data-pay-group')); });
      });
      paymentStepEl.querySelectorAll('[data-pay-method]').forEach(function (btn) {
        btn.addEventListener('click', function () { selectPaymentMethod(btn.getAttribute('data-pay-method')); });
      });
      paymentStepEl.querySelectorAll('[data-manual-account]').forEach(function (btn) {
        btn.addEventListener('click', function () { selectManualAccount(Number(btn.getAttribute('data-manual-account'))); });
      });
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

    function renderOrderSummary() {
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

      if (!customer) {
        if (!state.name.trim()) return 'Nama wajib diisi.';
        if (!state.email.trim()) return 'Email wajib diisi untuk pengiriman bukti pembayaran.';
        if (!state.phone.trim()) return 'Nomor WhatsApp wajib diisi.';
      }
      return null;
    }

    function handleOrder() {
      if (state.submitting) return;

      var error = validateBeforeOrder();
      if (error) {
        showToast(error);
        return;
      }

      setSubmitting(true);

      var payload = {
        service_id: state.selectedNominal.id,
        target: state.target.trim(),
        zone: state.zone.trim() || null,
        quantity: quantityRules.enabled ? state.quantity : 1,
        payment_group: state.paymentGroup,
        payment_channel: state.paymentGroup === 'manual_transfer' ? 'manual' : state.paymentMethod,
        manual_transfer_account_id: state.paymentGroup === 'manual_transfer' ? state.manualAccountId : null,
      };

      if (!customer) {
        payload.name = state.name.trim();
        payload.email = state.email.trim();
        payload.phone = state.phone.trim();
      }

      postJSON(detail.checkoutUrl, payload)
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

    /**
     * Pesanan dan tagihannya sudah sah terbit di titik ini (lihat
     * CheckoutController) — redirect_url selalu ada pada respons sukses,
     * menuju halaman /pembayaran/{reference} milik sendiri (bukan Midtrans
     * Snap — lihat App\Http\Controllers\Store\PaymentController).
     */
    function openPayment(data) {
      if (data.redirect_url) {
        window.location.href = data.redirect_url;
        return;
      }
      showToast('Pesanan dibuat, tapi halaman pembayaran gagal dibuka. Cek email untuk link bayarnya.');
    }

    /* ------------------------------------------------- tab + responsif */

    var desktopQuery = window.matchMedia('(min-width: 1024px)');

    function applyTabUI() {
      var isDesktop = desktopQuery.matches;
      var showTransaksi = isDesktop || state.activeTab === 'transaksi';

      if (transaksiCol) transaksiCol.hidden = !showTransaksi;
      if (sidebarEl) sidebarEl.hidden = !showTransaksi;
      if (keteranganCol) keteranganCol.hidden = isDesktop || state.activeTab !== 'keterangan';
      if (tabTransaksiBtn) tabTransaksiBtn.classList.toggle('is-active', state.activeTab === 'transaksi');
      if (tabKeteranganBtn) tabKeteranganBtn.classList.toggle('is-active', state.activeTab === 'keterangan');
    }

    if (tabTransaksiBtn) {
      tabTransaksiBtn.addEventListener('click', function () { state.activeTab = 'transaksi'; applyTabUI(); });
    }
    if (tabKeteranganBtn) {
      tabKeteranganBtn.addEventListener('click', function () { state.activeTab = 'keterangan'; applyTabUI(); });
    }
    if (desktopQuery.addEventListener) desktopQuery.addEventListener('change', applyTabUI);
    else if (desktopQuery.addListener) desktopQuery.addListener(applyTabUI); // Safari < 14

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
