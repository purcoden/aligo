{{--
    Gaya form konfirmasi transfer manual.

    SEMUA kelas di sini diawali .ag-cfm. Versi sebelumnya memakai .ag-field
    dan .ag-field__label yang ternyata SUDAH dipakai ALIGO-ui.css untuk
    seluruh form storefront (lihat store/auth/login.blade.php) — menimpanya
    membuat warna teks input ikut tertimpa dan tulisan jadi tak terbaca di
    tema gelap.

    Input memakai kelas .ag-input milik ALIGO-ui.css apa adanya, tidak
    didefinisikan ulang: background, border, warna teks, dan focus ring-nya
    sudah benar untuk tema gelap. Yang ditambahkan di sini hanya yang memang
    belum ada — grid dua kolom, dropdown bank, dropzone berkas.
--}}
<style>
    .ag-cfm { margin-top: 18px; }

    .ag-cfm__title { font-size: 15px; font-weight: 700; margin: 0 0 4px; }

    .ag-cfm__hint {
        font-size: 13px;
        line-height: 1.5;
        opacity: .72;
        margin: 0 0 16px;
    }

    .ag-cfm__grid {
        display: grid;
        gap: 14px;
        grid-template-columns: 1fr;
    }

    @media (min-width: 560px) {
        .ag-cfm__grid { grid-template-columns: 1fr 1fr; }
        .ag-cfm__grid > .ag-cfm__col--full { grid-column: 1 / -1; }
    }

    /* Pembungkus satu field. Tidak memakai .ag-field supaya tidak bentrok. */
    .ag-cfm__col { display: flex; flex-direction: column; gap: 6px; min-width: 0; }

    .ag-cfm__label { font-size: 12.5px; font-weight: 600; }
    .ag-cfm__label i { color: #ec008c; font-style: normal; }

    .ag-cfm__note { font-size: 12px; opacity: .65; }
    .ag-cfm__err  { font-size: 12px; color: #ff6b81; }

    /* Tagihan resmi di bawah kolom nominal: dulu teks abu-abu kecil yang gampang
       terlewat, padahal ini konteks penting sebelum orang mengetik ulang angka.
       Diberi sedikit warna dan latar supaya berhenti terlihat seperti footnote. */
    .ag-cfm__note--bill {
        display: block;
        opacity: 1;
        margin-top: 2px;
        padding: 7px 10px;
        border-radius: 8px;
        background: rgba(241, 183, 21, .1);
        border: 1px solid rgba(241, 183, 21, .22);
        color: inherit;
    }
    .ag-cfm__note--bill strong { color: #f1b715; }

    /* Kalender bawaan browser pada tema gelap tampil hitam-di-hitam. */
    .ag-cfm input[type="date"] { color-scheme: dark; }

    /* --- Nominal: prefiks Rp di dalam kotak --- */
    .ag-cfm__money { position: relative; display: block; }
    .ag-cfm__money > b {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 14px;
        opacity: .6;
        pointer-events: none;
    }
    .ag-cfm__money > .ag-input { padding-left: 40px; }

    /* --- Dropdown bank: DI BAWAH input, bukan popup native browser --- */
    .ag-cfm__combo { position: relative; }

    .ag-cfm__caret {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        width: 18px;
        height: 18px;
        opacity: .55;
        pointer-events: none;
        transition: transform .15s ease;
    }

    .ag-cfm__combo.is-open .ag-cfm__caret { transform: translateY(-50%) rotate(180deg); }

    /*
        Panel TIDAK memakai .ag-input. Percobaan sebelumnya mewariskan gaya
        dari kelas itu supaya warnanya otomatis ikut tema — tapi background
        .ag-input semi-transparan (wajar untuk sebuah field di atas kartu),
        sehingga daftar bank tembus pandang dan label di belakangnya ikut
        terbaca. Panel melayang di atas konten lain, jadi ia butuh warna
        SOLID; tidak ada cara mewarisi itu dari field.

        Warnanya dicari lewat rantai variabel tema dulu, baru jatuh ke hex
        gelap yang cocok dengan kartu storefront bila tak satu pun terdefinisi.
        Selektor sengaja dibuat lebih spesifik (.ag-cfm__combo > ...) agar
        menang atas aturan mana pun di ALIGO-ui.css tanpa !important.
    */
    .ag-cfm__combo > .ag-cfm__menu {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        right: 0;
        z-index: 60;
        display: none;
        max-height: 236px;
        overflow-y: auto;
        overscroll-behavior: contain;
        padding: 6px;
        height: auto;
        border-radius: 12px;
        border: 1px solid var(--ag-border, rgba(255, 255, 255, .14));
        background-color: var(--ag-surface-2, var(--ag-card, var(--ag-bg-soft, #131b2e)));
        color: inherit;
        box-shadow: 0 18px 40px rgba(0, 0, 0, .55);
    }

    .ag-cfm__combo.is-open > .ag-cfm__menu { display: block; }

    /* Scrollbar tipis standar (Baseline) + fallback WebKit untuk browser lama. */
    .ag-cfm__combo > .ag-cfm__menu {
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, .18) transparent;
    }
    @supports not (scrollbar-color: auto) {
        .ag-cfm__combo > .ag-cfm__menu::-webkit-scrollbar { width: 8px; }
        .ag-cfm__combo > .ag-cfm__menu::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, .18);
            border-radius: 8px;
        }
    }

    .ag-cfm__option {
        display: block;
        width: 100%;
        text-align: left;
        background: none;
        border: 0;
        border-radius: 9px;
        padding: 9px 12px;
        font: inherit;
        font-size: 14px;
        color: inherit;
        cursor: pointer;
    }

    .ag-cfm__option:hover,
    .ag-cfm__option.is-active {
        background: rgba(236, 0, 140, .16);
    }

    .ag-cfm__empty { padding: 10px 12px; font-size: 13px; opacity: .6; }

    /* --- Unggah bukti --- */
    .ag-cfm__file {
        position: absolute;
        width: 1px; height: 1px;
        padding: 0; margin: -1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
        border: 0;
    }

    .ag-cfm__drop {
        display: flex;
        align-items: center;
        gap: 12px;
        height: auto;
        padding: 14px;
        border-style: dashed;
        cursor: pointer;
    }

    .ag-cfm__drop svg { flex: 0 0 auto; width: 22px; height: 22px; opacity: .7; }

    .ag-cfm__droptext { font-size: 13px; line-height: 1.45; min-width: 0; }
    .ag-cfm__droptext strong { display: block; font-size: 13.5px; }
    .ag-cfm__droptext span { opacity: .65; }

    .ag-cfm__preview {
        margin-top: 12px;
        display: none;
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, .14);
    }
    .ag-cfm__preview img { display: block; width: 100%; height: auto; }
    .ag-cfm__preview.is-visible { display: block; }

    .ag-cfm__submit { margin-top: 18px; }

    .ag-cfm__resend {
        margin-top: 16px;
        padding-top: 4px;
    }

    /* <summary> polos tidak terlihat seperti sesuatu yang bisa diklik. Diberi
       bentuk pill + chevron supaya jelas ini kontrol interaktif untuk membuka
       form, bukan sekadar judul seksi. Target sentuh dijaga >=44px untuk mobile. */
    .ag-cfm__resend > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        min-height: 44px;
        padding: 10px 14px;
        border-radius: 10px;
        background: rgba(255, 255, 255, .05);
        border: 1px solid rgba(255, 255, 255, .12);
        list-style: none;
        cursor: pointer;
        font-size: 13.5px;
        font-weight: 600;
    }
    .ag-cfm__resend > summary::-webkit-details-marker { display: none; }
    .ag-cfm__resend > summary::after {
        content: "";
        flex: 0 0 auto;
        width: 8px;
        height: 8px;
        border-right: 2px solid currentColor;
        border-bottom: 2px solid currentColor;
        opacity: .6;
        transform: rotate(45deg);
        transition: transform .15s ease;
    }
    .ag-cfm__resend[open] > summary::after { transform: rotate(-135deg); }
    .ag-cfm__resend > summary:hover,
    .ag-cfm__resend > summary:focus-visible {
        background: rgba(241, 183, 21, .1);
        border-color: rgba(241, 183, 21, .3);
    }

    /* Ringkasan "Data yang kamu kirim" pada status Menunggu Verifikasi —
       menggantikan <ul style="..."> inline di show.blade.php supaya konsisten
       dengan komponen lain dan mudah dipelihara. */
    .ag-cfm__recap { list-style: none; padding: 0; margin: 0; font-size: 13.5px; }
    .ag-cfm__recap li {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 0;
        line-height: 1.5;
    }
    .ag-cfm__recap .ag-cfm__recap-label { opacity: .65; flex: 0 0 auto; }
    .ag-cfm__recap .ag-cfm__recap-value { text-align: right; font-weight: 600; overflow-wrap: anywhere; }

    /* Peringatan selisih nominal untuk PELANGGAN — padanan yang sudah ada di
       panel admin (lihat transactions/partials/modals.blade.php), sekarang
       ditampilkan juga di halaman status supaya pelanggan tidak hanya tahu
       lewat email. */
    .ag-cfm__diff {
        display: flex;
        gap: 8px;
        align-items: flex-start;
        margin-top: 12px;
        padding: 10px 12px;
        border-radius: 10px;
        background: rgba(255, 176, 32, .12);
        border: 1px solid rgba(255, 176, 32, .3);
        font-size: 12.5px;
        line-height: 1.5;
    }

    /* Halaman pencarian referensi */
    .ag-lookup { max-width: 460px; margin: 0 auto; }
    .ag-lookup__form { display: flex; flex-direction: column; gap: 12px; margin-top: 18px; }
    .ag-lookup__steps { margin: 22px 0 0; padding-left: 18px; font-size: 13.5px; line-height: 1.7; opacity: .7; }
</style>
