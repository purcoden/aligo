{{--
    Perbaikan responsif kartu hasil pada halaman Cek Transaksi / Konfirmasi
    Pembayaran.

    Masalahnya bukan sekadar "kurang lebar". .ag-invoice-result dipakai untuk
    DUA bentuk yang berbeda:

      1. Kartu "invoice tidak ditemukan" — ikon di kiri, teks di kanan.
         Untuk ini .ag-invoice-result memang display:flex (row).
      2. Kartu detail transaksi — __head di atas, __grid di bawah.
         Kartu ini mewarisi display:flex yang sama, sehingga __head dan
         __grid berjajar sebagai dua kolom. Di layar ponsel keduanya jadi
         sempit dan nilai seperti "5 Diamonds (5 + 0 Bonus)" terpotong-potong.

    Diperbaiki dengan :has() agar berlaku tanpa menyunting Blade — berguna
    karena halaman ini sudah Anda ubah sendiri (judulnya kini "Cek Status &
    Konfirmasi Pembayaran"). Kelas .ag-invoice-result--detail tetap
    disediakan sebagai cadangan bila suatu saat :has() perlu dihindari.

    Ditulis untuk disertakan lewat @push('head') pada halaman terkait.
--}}
<style>
    /* --- Kartu detail: blok, bukan dua kolom --- */
    .ag-invoice-result:has(.ag-invoice-result__head),
    .ag-invoice-result--detail {
        display: block;
    }

    /* --- Kop kartu: nomor invoice + badge status --- */
    .ag-invoice-result__head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding-bottom: 14px;
        margin-bottom: 14px;
        border-bottom: 1px solid var(--ag-border, rgba(255, 255, 255, .12));
    }

    /* Nomor invoice panjang (18-20 karakter) tidak boleh memaksa kartu
       melebar melewati layar; dipatahkan di tengah kalau perlu. */
    .ag-invoice-result__ref {
        margin: 2px 0 0;
        font-size: 15px;
        font-weight: 700;
        line-height: 1.35;
        overflow-wrap: anywhere;
    }

    .ag-invoice-result__label {
        margin: 0;
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: .04em;
        text-transform: uppercase;
        opacity: .6;
    }

    /*
        Satu kolom sampai 520px. Dua kolom di atasnya — bukan tiga: nilai
        terpanjang di kartu ini adalah nama layanan, dan tiga kolom
        membuatnya kembali terpotong pada tablet.
    */
    .ag-invoice-result__grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 14px 20px;
    }

    @media (min-width: 520px) {
        .ag-invoice-result__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (min-width: 860px) {
        .ag-invoice-result__grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    .ag-invoice-result__grid > div { min-width: 0; }

    .ag-invoice-result__grid p:not(.ag-invoice-result__label) {
        margin: 3px 0 0;
        font-size: 14px;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    /* --- Form pencarian: tombol turun ke bawah input di layar sempit --- */
    .ag-invoice-form__row {
        display: flex;
        gap: 10px;
    }

    .ag-invoice-form__row .ag-input { flex: 1; min-width: 0; }

    @media (max-width: 560px) {
        .ag-invoice-form__row {
            flex-direction: column;
            align-items: stretch;
        }

        .ag-invoice-form__row .ag-btn {
            width: 100%;
            justify-content: center;
        }
    }

    /* --- Kartu "tidak ditemukan": ikon tetap kecil --- */
    .ag-invoice-result:not(:has(.ag-invoice-result__head)) > svg {
        flex: 0 0 auto;
        width: 22px;
        height: 22px;
        margin-top: 2px;
    }

    @media (max-width: 420px) {
        .ag-invoice-result { padding: 16px; }
    }
</style>
