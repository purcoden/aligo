{{--
    Penataan logo pada halaman MASUK dan DAFTAR customer saja.

    Layout bare juga dipakai halaman legal dan reset kata sandi, jadi aturan di sini hanya aktif
    bila <body> membawa kelas .ag-auth-page (diberikan lewat @extends('store.layouts.bare',
    ['bodyClass' => 'ag-auth-page']) di login/register). Halaman lain tidak berubah.

    Masalah sebelumnya: <main> mengisi sisa tinggi layar dan meng-center card secara vertikal,
    sementara logo menempel di atas, jadi di layar tinggi jaraknya jauh. Sekarang logo + card
    dikelompokkan dan dipusatkan bersama, logo sedikit lebih besar (64px -> 84/96px).

    Dimuat lewat @push('head') (bukan ALIGO-ui.css) karena produksi memakai bundle
    assets/dist/storefront.min.css yang baru berubah setelah scripts/build-storefront-assets.sh.
--}}
<style>
    body.ag-body--bare.ag-auth-page { justify-content: center; }

    body.ag-body--bare.ag-auth-page .ag-bare-brand { padding: 20px 16px 0; }

    body.ag-body--bare.ag-auth-page .ag-bare-brand__link img { height: 84px; width: auto; max-width: 100%; }

    /* main tidak lagi memenuhi sisa tinggi; jarak logo -> card dirapatkan (tetap lega) */
    body.ag-body--bare.ag-auth-page > main { flex: 0 0 auto; }

    body.ag-body--bare.ag-auth-page .ag-auth { padding: 8px 16px 40px; }

    @media (min-width: 640px) {
        body.ag-body--bare.ag-auth-page .ag-bare-brand__link img { height: 96px; }
    }

    /* ALIGO TopupGamez-Calibrated Slate & Gold Auth Theme (scoped to .ag-auth-page) */
    body.ag-body--bare.ag-auth-page {
        background: #13161C;
        color: #F8FAFC;
    }

    body.ag-body--bare.ag-auth-page .ag-auth__card {
        background: #1A222C;
        border: 1px solid rgba(49, 60, 76, 0.58);
        border-radius: 12px;
        box-shadow: 0 20px 56px rgba(0, 0, 0, 0.45);
    }

    body.ag-body--bare.ag-auth-page .ag-input {
        background: #232D3B;
        border-color: rgba(49, 60, 76, 0.78);
        border-radius: 10px;
        color: #F8FAFC;
    }

    body.ag-body--bare.ag-auth-page .ag-input:focus {
        border-color: #E5B038;
        box-shadow: 0 0 0 3px rgba(229, 176, 56, 0.22);
    }

    body.ag-body--bare.ag-auth-page .ag-btn--primary {
        background: #E5B038;
        border: 1px solid transparent;
        border-radius: 10px;
        color: #13161C;
        font-weight: 800;
        box-shadow: 0 6px 20px rgba(229, 176, 56, 0.20);
    }

    body.ag-body--bare.ag-auth-page .ag-btn--primary:hover {
        background: #F0C14B;
        color: #13161C;
    }

    body.ag-body--bare.ag-auth-page .ag-btn--primary:active {
        background: #D19B24;
        color: #13161C;
    }

    body.ag-body--bare.ag-auth-page .ag-auth__footer a,
    body.ag-body--bare.ag-auth-page .ag-field__aside-link {
        color: #E5B038;
    }
</style>
