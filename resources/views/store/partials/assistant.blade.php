{{--
    Chat melayang asisten "ALIGO" — satu-satunya widget kanan-bawah storefront (tombol WhatsApp
    melayang sudah dihapus; nomor CS tetap dijawab asisten dan ada di footer/halaman Kontak).
    Hanya dipasang di layouts/app (storefront penuh), bukan layout bare (login/legal).
    Pola: FAB bulat -> jendela di sudut kanan-bawah, FAB berubah jadi tombol tutup.
    Tanpa skrip inline (CSP): perilaku di assets/js/assistant.js, konfigurasi lewat data-attr.
--}}
@if (config('assistant.enabled'))
    @php $logo = asset('assets/images/general/aligo-chat-logo.png'); @endphp

    <button type="button" class="ag-as-fab" id="ag-as-launcher" aria-label="Buka chat ALIGO" aria-haspopup="dialog"
        aria-controls="ag-as-win" aria-expanded="false">
        <img class="ag-as-fab__logo" src="{{ $logo }}" alt="" width="40" height="40" decoding="async">
        <svg class="ag-as-fab__x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"
            stroke-linecap="round" aria-hidden="true">
            <path d="M6 6l12 12M18 6 6 18" />
        </svg>
    </button>

    <section class="ag-as-win" id="ag-as-win" role="dialog" aria-modal="false" aria-label="Chat ALIGO"
        data-endpoint="{{ route('storefront.assistant.chat', [], false) }}" data-max="{{ config('assistant.limits.message_chars') }}"
        data-wa="{{ config('assistant.whatsapp.display') }}" data-logo="{{ $logo }}">
        <header class="ag-as-head">
            <span class="ag-as-head__avatar"><img src="{{ $logo }}" alt="" width="30" height="30"></span>
            <div class="ag-as-head__text">
                <h2 class="ag-as-head__name">ALIGO <span class="ag-as-beta">BETA</span></h2>
                <p class="ag-as-head__status">Siap membantu</p>
            </div>
            <button type="button" class="ag-as-close" id="ag-as-close" aria-label="Tutup chat">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"
                    aria-hidden="true">
                    <path d="M6 6l12 12M18 6 6 18" />
                </svg>
            </button>
        </header>

        <div class="ag-as-log" id="ag-as-log" role="log" aria-live="polite" aria-relevant="additions"></div>

        <form class="ag-as-form" id="ag-as-form" autocomplete="off">
            <label for="ag-as-input" class="ag-as-sr">Tulis pesan</label>
            <div class="ag-as-field">
                <textarea class="ag-as-input" id="ag-as-input" rows="1"
                    maxlength="{{ config('assistant.limits.message_chars') }}" placeholder="Tanya ALIGO..."
                    enterkeyhint="send"></textarea>
                <button type="submit" class="ag-as-send" id="ag-as-send" aria-label="Kirim pesan">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M3.4 20.4 21 12 3.4 3.6 3.4 10.1 15 12 3.4 13.9z" />
                    </svg>
                </button>
            </div>
        </form>
        <p class="ag-as-foot"><span>Asisten virtual ALIGO (BETA)</span></p>
    </section>
@endif
