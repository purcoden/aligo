{{--
    Penataan logo pada halaman MASUK dan DAFTAR customer saja.

    Layout bare juga dipakai halaman legal dan reset kata sandi, jadi aturan di sini hanya aktif
    bila <body> membawa kelas .ag-auth-page (diberikan lewat @extends('store.layouts.bare',
    ['bodyClass' => 'ag-auth-page']) di login/register). Halaman lain tidak berubah.

    Masalah sebelumnya: <main> mengisi sisa tinggi layar dan meng-center card secara vertikal,
    sementara logo menempel di atas, jadi di layar tinggi jaraknya jauh. Sekarang logo + card
    dikelompokkan dan dipusatkan bersama, logo sedikit lebih besar (64px -> 84/96px).

    Dimuat lewat @push('head') (bukan aligo-ui.css) karena produksi memakai bundle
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
</style>
