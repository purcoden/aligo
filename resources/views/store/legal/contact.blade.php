@extends('store.layouts.bare')

@section('title', 'Kontak & Bantuan Pelanggan 24 Jam — ALIGO')
@section('description', 'Hubungi tim ALIGO lewat formulir kontak WhatsApp resmi untuk bantuan pesanan top up, kendala transaksi, dan kemitraan H2H.')
@section('canonical', route('storefront.contact'))

@push('head')
    <link rel="stylesheet" href="{{ asset('css/aligo-contact-form.css') }}?v={{ @filemtime(public_path('css/aligo-contact-form.css')) }}">
    <script src="{{ asset('js/aligo-contact-form.js') }}?v={{ @filemtime(public_path('js/aligo-contact-form.js')) }}" defer></script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'ContactPage',
            'name' => 'Kontak & Bantuan Pelanggan ALIGO',
            'url' => route('storefront.contact'),
            'inLanguage' => 'id-ID',
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Kontak', 'item' => route('storefront.contact')],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@php
    // Opsi tipe mengikuti audit referensi + opsi khusus ALIGO 'kemitraan-h2h'.
    $contactTypes = [
        'pengaduan-chat'          => ['label' => 'Pengaduan Pelayanan Chat', 'email' => null,       'invoice' => false],
        'masalah-akun'            => ['label' => 'Masalah Akun',             'email' => null,       'invoice' => false],
        'masalah-transaksi'       => ['label' => 'Masalah Transaksi',        'email' => null,       'invoice' => true],
        'daftar-reseller'         => ['label' => 'Daftar Reseller',          'email' => null,       'invoice' => false],
        'pembuatan-website'       => ['label' => 'Pembuatan Website',        'email' => 'optional', 'invoice' => false],
        'penawaran-kerjasama'     => ['label' => 'Penawaran Kerjasama',      'email' => 'optional', 'invoice' => false],
        'masalah-aplikasi-mobile' => ['label' => 'Masalah Aplikasi Mobile',  'email' => null,       'invoice' => false],
        'masalah-integrasi-api'   => ['label' => 'Masalah Integrasi API',    'email' => 'optional', 'invoice' => false],
        'kemitraan-h2h'           => ['label' => 'Kemitraan H2H (ALIGO)',    'email' => 'optional', 'invoice' => false],
    ];
    $contactFormConfig = [
        'types'    => $contactTypes,
        'waNumber' => (string) config('storefront.whatsapp.number'),
        'brand'    => (string) config('storefront.brand', 'ALIGO'),
    ];
    $waDisplay = config('storefront.whatsapp.display');
    $waLink    = config('storefront.whatsapp.link');
    $email     = config('storefront.email');
@endphp

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-legal ag-contact-simple">
                <header class="ag-contact-hero">
                    <h1>Kontak ALIGO</h1>
                    <p class="ag-contact-hero__lead">
                        Sampaikan kendala transaksi, pertanyaan layanan, atau pengajuan kemitraan H2H melalui formulir di bawah ini.
                    </p>
                    <p class="ag-contact-hero__meta">
                        WhatsApp: <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer">{{ $waDisplay }}</a>
                        @if (filled($email))
                            &nbsp;&middot;&nbsp; Email: <a href="mailto:{{ $email }}">{{ $email }}</a>
                        @endif
                        &nbsp;&middot;&nbsp; Jam Operasional: 08:00–23:00 WIB (setiap hari)
                        &nbsp;&middot;&nbsp; Estimasi Respons: &plusmn;5–15 menit pada jam operasional
                    </p>
                </header>

                <section class="ag-cf" aria-labelledby="ag-cf-title">
                    <h2 id="ag-cf-title">Formulir Laporan / Permintaan</h2>
                    <p class="ag-cf__lead">
                        Isi data di bawah, lalu tekan <strong>Kirim via WhatsApp</strong> untuk membuka WhatsApp resmi ALIGO dengan pesan siap kirim.
                    </p>

                    <form id="ag-contact-form" novalidate data-config='@json($contactFormConfig)'>
                        <div class="ag-cf-row">
                            <label for="ag-cf-tipe">Tipe *</label>
                            <select id="ag-cf-tipe" name="tipe" required>
                                <option value="">Pilih Tipe</option>
                                @foreach ($contactTypes as $key => $t)
                                    <option value="{{ $key }}" @selected(request('tipe') === $key)>{{ $t['label'] }}</option>
                                @endforeach
                            </select>
                            <span class="ag-cf-error" role="alert"></span>
                        </div>

                        <div class="ag-cf-row">
                            <label for="ag-cf-nama">Nama Kamu *</label>
                            <input id="ag-cf-nama" type="text" name="nama" placeholder="Nama Kamu" autocomplete="name" maxlength="80">
                            <span class="ag-cf-error" role="alert"></span>
                        </div>

                        <div class="ag-cf-row">
                            <label for="ag-cf-wa">Nomor WhatsApp *</label>
                            <input id="ag-cf-wa" type="tel" name="whatsapp" placeholder="08XXXXXXXXXX" inputmode="tel" autocomplete="tel" maxlength="20">
                            <span class="ag-cf-error" role="alert"></span>
                        </div>

                        <div class="ag-cf-row" id="ag-row-email" hidden>
                            <label for="ag-cf-email">Email (opsional)</label>
                            <input id="ag-cf-email" type="email" name="email" placeholder="nama@email.com" autocomplete="email" maxlength="120">
                            <span class="ag-cf-error" role="alert"></span>
                        </div>

                        <div class="ag-cf-row" id="ag-row-invoice" hidden>
                            <label for="ag-cf-invoice">Nomor Transaksi / Invoice *</label>
                            <input id="ag-cf-invoice" type="text" name="invoice" placeholder="Nomor invoice pesanan" maxlength="60">
                            <span class="ag-cf-error" role="alert"></span>
                        </div>

                        <div class="ag-cf-row">
                            <label for="ag-cf-desc">Deskripsi *</label>
                            <textarea id="ag-cf-desc" name="deskripsi" placeholder="Tulis Pesan Kamu..." maxlength="1000"></textarea>
                            <span class="ag-cf-error" role="alert"></span>
                        </div>

                        <button type="submit" class="ag-cf__submit">Kirim via WhatsApp</button>
                        <p class="ag-cf__note">Pesan belum terkirim sampai Anda menekan tombol kirim di WhatsApp. Data formulir tidak disimpan di server.</p>
                        <p id="ag-contact-status" class="ag-cf__status" role="status" aria-live="polite"></p>
                    </form>
                </section>
            </div>
        </div>
    </main>
@endsection
