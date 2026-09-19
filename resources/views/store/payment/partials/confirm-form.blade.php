{{--
    Form konfirmasi transfer manual. Satu partial dipakai dua kali di
    store/payment/show.blade.php: sebagai form utama saat status masih
    unpaid, dan di dalam <details> "kirim ulang" saat sudah menunggu
    verifikasi. $compact hanya mengatur judul/keterangan — validasinya,
    rutenya, dan nama fieldnya identik supaya hanya ada satu kontrak dengan
    Store\PaymentController::confirm().

    Input memakai kelas .ag-input milik aligo-ui.css, sama seperti form
    login/daftar, supaya warna teks dan fokusnya ikut tema gelap storefront.
--}}
@php
    $compact ??= false;

    // QRIS manual memakai form yang sama persis (satu kontrak dengan
    // Store\PaymentController::confirm); yang berubah hanya sebutannya —
    // "transfer" tidak tepat untuk pembayaran yang dipindai dari QR.
    $isQris ??= false;
    $today    = now()->format('Y-m-d');
    $minDate  = $transaction->created_at->copy()->subDay()->format('Y-m-d');

    $banks = ['BCA', 'Mandiri', 'BNI', 'BRI', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon',
              'BTN', 'OCBC NISP', 'Panin', 'Maybank', 'Jago', 'SeaBank', 'Blu BCA Digital',
              'Neo Commerce', 'Allo Bank', 'DANA', 'OVO', 'GoPay', 'ShopeePay', 'LinkAja'];

    // Suffix unik: partial ini dirender dua kali dalam satu halaman, jadi
    // id yang di-hardcode akan duplikat dan <label for> menunjuk ke elemen
    // yang salah.
    $uid = $compact ? 'r' : 'm';
@endphp

<div class="ag-cfm">
    @unless ($compact)
        <p class="ag-cfm__title">Konfirmasi Pembayaran</p>
        <p class="ag-cfm__hint">
            Isi sesuai bukti {{ $isQris ? 'pembayaran' : 'transfer' }} yang kamu miliki. Data ini yang dicocokkan
            admin dengan mutasi rekening, jadi tulis nominal yang <strong>benar-benar</strong>
            kamu {{ $isQris ? 'bayar' : 'transfer' }} meski berbeda dengan tagihan.
        </p>
    @endunless

    {{-- Ringkasan error dihapus dari sini dengan sengaja: setiap aturan validasi di
         Store\PaymentController::confirm() sudah punya @error() sendiri persis di
         bawah field yang salah (lihat di bawah). Menampilkan ulang pesan yang sama
         di atas form membuatnya terbaca dua kali untuk satu kesalahan. --}}

    <form method="POST"
          enctype="multipart/form-data"
          action="{{ route('storefront.payment.confirm', $transaction->reference) }}"
          data-role="confirm-form"
          novalidate>
        @csrf

        <div class="ag-cfm__grid">
            <div class="ag-cfm__col">
                <label for="sender_name_{{ $uid }}" class="ag-cfm__label">Nama {{ $isQris ? 'Pembayar' : 'Pemilik Rekening Pengirim' }} <i>*</i></label>
                <input id="sender_name_{{ $uid }}"
                       name="sender_name"
                       class="ag-input"
                       value="{{ old('sender_name', $transaction->transfer_sender_name ?: $transaction->buyer_name) }}"
                       placeholder="Sesuai buku tabungan / aplikasi"
                       autocomplete="name"
                       maxlength="120"
                       required>
                @error('sender_name') <span class="ag-cfm__err">{{ $message }}</span> @enderror
            </div>

            <div class="ag-cfm__col">
                <label for="sender_bank_{{ $uid }}" class="ag-cfm__label">{{ $isQris ? 'Aplikasi Pembayaran yang Dipakai' : 'Bank / E-Wallet Pengirim' }} <i>*</i></label>

                {{-- Dropdown sendiri, bukan <datalist>: popup datalist
                     diposisikan browser dan pada layar lebar Chrome
                     melemparnya ke sisi kanan viewport, jauh dari inputnya. --}}
                <div class="ag-cfm__combo" data-role="bank-combo">
                    <input id="sender_bank_{{ $uid }}"
                           name="sender_bank"
                           class="ag-input"
                           value="{{ old('sender_bank', $transaction->transfer_sender_bank) }}"
                           placeholder="Ketik atau pilih, mis. BCA"
                           autocomplete="off"
                           spellcheck="false"
                           maxlength="60"
                           role="combobox"
                           aria-expanded="false"
                           aria-autocomplete="list"
                           aria-controls="bank_menu_{{ $uid }}"
                           data-role="bank-input"
                           required>

                    <svg class="ag-cfm__caret" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m6 9 6 6 6-6" />
                    </svg>

                    <div id="bank_menu_{{ $uid }}" class="ag-cfm__menu" role="listbox" data-role="bank-menu">
                        @foreach ($banks as $bank)
                            <button type="button" class="ag-cfm__option" role="option" data-value="{{ $bank }}">{{ $bank }}</button>
                        @endforeach
                        <p class="ag-cfm__empty" data-role="bank-empty" hidden>
                            Tidak ada di daftar — ketik saja nama banknya.
                        </p>
                    </div>
                </div>

                @error('sender_bank') <span class="ag-cfm__err">{{ $message }}</span> @enderror
            </div>

            <div class="ag-cfm__col">
                <label for="amount_{{ $uid }}" class="ag-cfm__label">Nominal yang Benar-Benar {{ $isQris ? 'Dibayar' : 'Ditransfer' }} <i>*</i></label>
                <span class="ag-cfm__money">
                    <b>Rp</b>
                    <input id="amount_{{ $uid }}"
                           name="amount"
                           class="ag-input"
                           type="text"
                           inputmode="numeric"
                           value="{{ old('amount', $transaction->transfer_amount ?: $transaction->payment_amount) }}"
                           data-role="amount-input"
                           required>
                </span>
                <span class="ag-cfm__note ag-cfm__note--bill">
                    Tagihan pesanan ini: <strong>Rp {{ number_format($transaction->payment_amount, 0, ',', '.') }}</strong>
                    @if ($transaction->payment_unique_code)
                        (sudah termasuk kode unik +Rp {{ number_format($transaction->payment_unique_code, 0, ',', '.') }})
                    @endif
                    —
                    tulis nominal yang tertera di bukti bayarmu, meski beda.
                </span>
                @error('amount') <span class="ag-cfm__err">{{ $message }}</span> @enderror
            </div>

            <div class="ag-cfm__col">
                <label for="transferred_at_{{ $uid }}" class="ag-cfm__label">Tanggal {{ $isQris ? 'Pembayaran' : 'Transfer' }} <i>*</i></label>
                <input id="transferred_at_{{ $uid }}"
                       name="transferred_at"
                       class="ag-input"
                       type="date"
                       min="{{ $minDate }}"
                       max="{{ $today }}"
                       value="{{ old('transferred_at', optional($transaction->transferred_at)->format('Y-m-d') ?: $today) }}"
                       required>
                @error('transferred_at') <span class="ag-cfm__err">{{ $message }}</span> @enderror
            </div>

            <div class="ag-cfm__col ag-cfm__col--full">
                <label for="proof_{{ $uid }}" class="ag-cfm__label">Bukti {{ $isQris ? 'Pembayaran' : 'Transfer' }} <i>*</i></label>
                <input id="proof_{{ $uid }}"
                       class="ag-cfm__file"
                       type="file"
                       name="proof"
                       accept="image/jpeg,image/png,image/webp"
                       data-role="proof-input"
                       required>
                <label for="proof_{{ $uid }}" class="ag-input ag-cfm__drop">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 2.5h12v19l-2.2-1.5-2 1.5-2-1.5-2 1.5L6 21.5z" />
                        <path d="M9.5 8.5h5M9.5 12.5h5M9.5 16.5h3" />
                    </svg>
                    <span class="ag-cfm__droptext">
                        <strong data-role="proof-name">Pilih gambar bukti {{ $isQris ? 'pembayaran' : 'transfer' }}</strong>
                        <span>Screenshot aplikasi pembayaran atau foto struk. JPG/PNG/WebP, maks 4 MB.</span>
                    </span>
                </label>
                <div class="ag-cfm__preview" data-role="proof-preview">
                    <img alt="Pratinjau bukti pembayaran">
                </div>
                @error('proof') <span class="ag-cfm__err">{{ $message }}</span> @enderror
            </div>

            <div class="ag-cfm__col ag-cfm__col--full">
                <label for="note_{{ $uid }}" class="ag-cfm__label">Catatan (opsional)</label>
                <textarea id="note_{{ $uid }}"
                          name="note"
                          class="ag-input"
                          rows="2"
                          style="height:auto;resize:vertical"
                          maxlength="500"
                          placeholder="Mis. transfer dari rekening istri, nominal dibulatkan, dst.">{{ old('note', $transaction->transfer_note) }}</textarea>
            </div>
        </div>

        <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg ag-cfm__submit" data-role="confirm-submit">
            Kirim Konfirmasi
        </button>
    </form>
</div>

@once
    @push('scripts')
        <script>
            // Progressive enhancement: form tetap berfungsi penuh tanpa JS.
            // Yang ditangani di sini hanya yang memang butuh klien — dropdown
            // bank, pemisah ribuan, pratinjau berkas, dan penguncian tombol
            // agar konfirmasi tidak terkirim dua kali.
            (function () {
                function digits(value) {
                    return String(value).replace(/\D+/g, '');
                }

                function group(value) {
                    return value ? Number(value).toLocaleString('id-ID') : '';
                }

                document.querySelectorAll('[data-role="bank-combo"]').forEach(function (combo) {
                    var input   = combo.querySelector('[data-role="bank-input"]');
                    var menu    = combo.querySelector('[data-role="bank-menu"]');
                    var empty   = combo.querySelector('[data-role="bank-empty"]');
                    var options = Array.prototype.slice.call(combo.querySelectorAll('.ag-cfm__option'));

                    function open(state) {
                        combo.classList.toggle('is-open', state);
                        input.setAttribute('aria-expanded', state ? 'true' : 'false');
                        if (!state) clearActive();
                    }

                    function clearActive() {
                        options.forEach(function (o) { o.classList.remove('is-active'); });
                    }

                    function visible() {
                        return options.filter(function (o) { return !o.hidden; });
                    }

                    function filter() {
                        var term  = input.value.trim().toLowerCase();
                        var shown = 0;

                        options.forEach(function (option) {
                            var hit = !term || option.dataset.value.toLowerCase().indexOf(term) !== -1;
                            option.hidden = !hit;
                            if (hit) shown++;
                        });

                        empty.hidden = shown > 0;
                    }

                    function choose(option) {
                        input.value = option.dataset.value;
                        filter();
                        open(false);
                        input.focus();
                    }

                    input.addEventListener('focus', function () { filter(); open(true); });
                    input.addEventListener('click', function () { filter(); open(true); });

                    input.addEventListener('input', function () { filter(); open(true); });

                    input.addEventListener('keydown', function (event) {
                        var list = visible();

                        if (event.key === 'Escape') {
                            open(false);
                            return;
                        }

                        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                            event.preventDefault();
                            if (!combo.classList.contains('is-open')) { filter(); open(true); }
                            if (!list.length) return;

                            var index = list.findIndex(function (o) { return o.classList.contains('is-active'); });
                            index = event.key === 'ArrowDown'
                                ? (index + 1) % list.length
                                : (index <= 0 ? list.length - 1 : index - 1);

                            clearActive();
                            list[index].classList.add('is-active');
                            list[index].scrollIntoView({ block: 'nearest' });
                            return;
                        }

                        if (event.key === 'Enter') {
                            var active = list.find(function (o) { return o.classList.contains('is-active'); });
                            if (active) {
                                // Hanya cegat Enter saat ada pilihan tersorot;
                                // kalau tidak, biarkan form ter-submit normal.
                                event.preventDefault();
                                choose(active);
                            }
                        }
                    });

                    // mousedown, bukan click: blur pada input tidak boleh
                    // menutup menu sebelum klik terproses.
                    menu.addEventListener('mousedown', function (event) {
                        var option = event.target.closest('.ag-cfm__option');
                        if (!option) return;
                        event.preventDefault();
                        choose(option);
                    });

                    document.addEventListener('click', function (event) {
                        if (!combo.contains(event.target)) open(false);
                    });
                });

                document.querySelectorAll('[data-role="confirm-form"]').forEach(function (form) {
                    var amount  = form.querySelector('[data-role="amount-input"]');
                    var file    = form.querySelector('[data-role="proof-input"]');
                    var name    = form.querySelector('[data-role="proof-name"]');
                    var preview = form.querySelector('[data-role="proof-preview"]');
                    var submit  = form.querySelector('[data-role="confirm-submit"]');

                    if (amount) {
                        amount.value = group(digits(amount.value));
                        amount.addEventListener('input', function () {
                            amount.value = group(digits(amount.value));
                        });
                    }

                    if (file) {
                        file.addEventListener('change', function () {
                            var picked = file.files && file.files[0];

                            if (!picked) {
                                name.textContent = 'Pilih gambar bukti transfer';
                                preview.classList.remove('is-visible');
                                return;
                            }

                            name.textContent = picked.name;
                            preview.querySelector('img').src = URL.createObjectURL(picked);
                            preview.classList.add('is-visible');
                        });
                    }

                    form.addEventListener('submit', function (event) {
                        // Server mengharapkan integer murni, tanpa pemisah ribuan.
                        if (amount) amount.value = digits(amount.value);

                        if (!form.checkValidity()) {
                            event.preventDefault();
                            form.reportValidity();
                            if (amount) amount.value = group(amount.value);
                            return;
                        }

                        submit.disabled = true;
                        submit.textContent = 'Mengirim...';
                    });
                });
            })();
        </script>
    @endpush
@endonce
