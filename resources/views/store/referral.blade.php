@extends('store.layouts.app', ['page' => 'referral', 'bodyClass' => 'tgz-page aligo-referral-page'])

@php
    $commissionPctNum = (float) $settings->commission_percent;
    $commissionPct = rtrim(rtrim(number_format($commissionPctNum, 2, ',', '.'), '0'), ',');
    $minMarginInt = (int) $settings->min_margin_rupiah;
    $minMargin = number_format($minMarginInt, 0, ',', '.');
    $minWithdrawInt = (int) $settings->min_withdrawal_rupiah;
    $minWithdraw = number_format($minWithdrawInt, 0, ',', '.');
    $clearanceHours = (int) $settings->clearance_hours;
    $attributionDays = (int) $settings->attribution_days;
    $programEnabled = (bool) $settings->is_enabled;

    // Contoh ilustrasi dinamis (margin Rp3.000, 30 transaksi)
    $exMargin = 3000;
    $exPerTx = $exMargin >= $minMarginInt ? (int) floor($exMargin * ($commissionPctNum / 100)) : 0;
    $exMonthly30 = $exPerTx * 30;
    $exDaily30Month = $exMonthly30 * 30;

    $isLoggedIn = $customer !== null;
    $isAffiliate = $affiliate !== null;

    if (! $isLoggedIn) {
        $primaryCtaHref = route('storefront.login', ['from' => 'referral']);
        $primaryCtaLabel = 'Gabung Program Referral';
        $finalCtaHref = route('storefront.register', ['from' => 'referral']);
        $finalCtaLabel = 'Mulai Jadi Affiliate ALIGO';
    } elseif (! $isAffiliate) {
        $primaryCtaHref = route('storefront.dashboard.affiliate');
        $primaryCtaLabel = 'Gabung Program Referral';
        $finalCtaHref = route('storefront.dashboard.affiliate');
        $finalCtaLabel = 'Mulai Jadi Affiliate ALIGO';
    } else {
        $primaryCtaHref = route('storefront.dashboard.affiliate');
        $primaryCtaLabel = 'Buka Dashboard Affiliate';
        $finalCtaHref = route('storefront.dashboard.affiliate');
        $finalCtaLabel = 'Buka Dashboard Affiliate';
    }

    $refCssVer = is_file(public_path('css/aligo-referral.css')) ? '?v=' . filemtime(public_path('css/aligo-referral.css')) : '';

    $faqs = [
        [
            'q' => 'Apa itu Program Referral ALIGO?',
            'a' => 'Program Referral ALIGO memungkinkan pelanggan terdaftar membagikan link referral pribadi dan memperoleh komisi dari transaksi berhasil milik pengguna baru yang mendaftar lewat link tersebut.',
        ],
        [
            'q' => 'Apakah ada biaya pendaftaran?',
            'a' => 'Gratis 100%, tanpa biaya pendaftaran atau deposit. Anda hanya perlu akun ALIGO dengan email terverifikasi.',
        ],
        [
            'q' => 'Bagaimana cara bergabung dan mendapatkan link referral?',
            'a' => 'Masuk ke akun ALIGO, buka menu Program Affiliate di dashboard pelanggan, lalu setujui Syarat & Ketentuan. Kode dan link referral unik Anda langsung aktif seketika.',
        ],
        [
            'q' => 'Kapan komisi dihitung dan bisa dicairkan?',
            'a' => "Komisi {$commissionPct}% dari margin bersih (minimal margin Rp{$minMargin}) dicatat otomatis ke Saldo Pending saat transaksi referral lunas (PAID) dan berhasil diproses (SUCCESS). Komisi menunggu masa tunggu {$clearanceHours} jam; setelah berakhir dan transaksi memenuhi syarat, saldo berpindah otomatis ke Saldo Tersedia. Hanya Saldo Tersedia yang dapat dicairkan.",
        ],
        [
            'q' => 'Apa bedanya Target Harian dan Target Bulanan di kalkulator?',
            'a' => 'Target Harian menghitung estimasi berdasarkan jumlah transaksi berhasil yang terjadi setiap hari lalu dikalikan 30 hari. Target Bulanan menghitung estimasi dari total transaksi berhasil selama satu bulan penuh.',
        ],
        [
            'q' => 'Bagaimana cara mencairkan komisi?',
            'a' => "Simpan rekening bank atau e-wallet Anda di Dashboard Affiliate. Setelah saldo tersedia mencapai minimal Rp{$minWithdraw}, ajukan pencairan dan admin ALIGO akan memverifikasi serta mentransfer dana secara manual.",
        ],
    ];
@endphp

@section('title', 'Program Referral ALIGO — Dapatkan Komisi dari Setiap Transaksi Berhasil')
@section('description', "Bergabung dengan Program Referral ALIGO gratis. Bagikan link referral unik Anda, hitung potensi komisi dengan kalkulator simulasi, dan pantau komisi {$commissionPct}% dari margin bersih secara transparan.")
@section('canonical', route('storefront.referral'))

@push('head')
    <link rel="stylesheet" href="{{ asset('css/aligo-referral.css') }}{{ $refCssVer }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Program Referral ALIGO', 'item' => route('storefront.referral')],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => collect($faqs)->map(fn ($item) => [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item['a'],
                ],
            ])->values()->all(),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
<main class="ag-main aligo-ref-main">
    <div class="tgz-shell">
        <div class="aligo-ref-wrap">

            {{-- A. HERO SECTION --}}
            <section class="aligo-ref-hero" aria-labelledby="referral-hero-title">
                <div class="aligo-ref-hero__inner">
                    @if ($programEnabled)
                        <span class="aligo-ref-badge">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6.25" cy="12" r="2.5"/><circle cx="17.75" cy="6.25" r="2.5"/><circle cx="17.75" cy="17.75" r="2.5"/><path d="M8.5 10.85 15.5 7.4M8.5 13.15 15.5 16.6"/></svg>
                            Program Referral Resmi ALIGO · Gratis Daftar
                        </span>
                    @else
                        <span class="aligo-ref-badge aligo-ref-badge--closed">
                            Pendaftaran Sementara Ditutup
                        </span>
                    @endif

                    <h1 id="referral-hero-title" class="aligo-ref-hero__title">
                        Bagikan Link ALIGO, Dapatkan <span>Komisi</span> dari Setiap Transaksi Berhasil!
                    </h1>

                    <p class="aligo-ref-hero__lead">
                        Ajak teman, rekan mabar, atau komunitas top up di ALIGO. Setiap transaksi sukses dari pengguna baru yang mendaftar lewat link Anda otomatis memberi komisi <strong>{{ $commissionPct }}% dari margin bersih</strong> — transparan di dashboard.
                    </p>

                    <div class="aligo-ref-cta-row">
                        <a href="{{ $primaryCtaHref }}" class="aligo-ref-btn aligo-ref-btn--primary" data-testid="referral-primary-cta">
                            <span>{{ $primaryCtaLabel }}</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>

                        @if (! $isLoggedIn)
                            <a href="{{ route('storefront.register', ['from' => 'referral']) }}" class="aligo-ref-btn aligo-ref-btn--secondary" data-testid="referral-register-cta">
                                Daftar Akun ALIGO
                            </a>
                        @endif

                        <a href="#simulasi-komisi" class="aligo-ref-btn aligo-ref-btn--secondary">
                            Hitung Estimasi Komisi
                        </a>
                    </div>

                    @if ($isAffiliate)
                        <p class="aligo-ref-status-note">
                            Anda sudah terdaftar sebagai Affiliate ALIGO dengan status
                            <strong>{{ strtoupper($affiliate->status) }}</strong>.
                        </p>
                    @elseif ($isLoggedIn)
                        <p class="aligo-ref-status-note">
                            Masuk sebagai <strong>{{ $customer->name }}</strong>. Lanjutkan ke Dashboard Affiliate untuk mengaktifkan link referral Anda.
                        </p>
                    @endif
                </div>

                <div class="aligo-ref-metrics" aria-label="Ringkasan kebijakan komisi">
                    <div class="aligo-ref-metric">
                        <span class="aligo-ref-metric__label">Komisi Margin Bersih</span>
                        <span class="aligo-ref-metric__val aligo-ref-metric__val--accent">{{ $commissionPct }}%</span>
                    </div>
                    <div class="aligo-ref-metric">
                        <span class="aligo-ref-metric__label">Atribusi Referral</span>
                        <span class="aligo-ref-metric__val">{{ $attributionDays }} Hari</span>
                    </div>
                    <div class="aligo-ref-metric">
                        <span class="aligo-ref-metric__label">Pending Clearance</span>
                        <span class="aligo-ref-metric__val">{{ $clearanceHours }} Jam</span>
                    </div>
                    <div class="aligo-ref-metric">
                        <span class="aligo-ref-metric__label">Minimal Pencairan</span>
                        <span class="aligo-ref-metric__val">Rp{{ $minWithdraw }}</span>
                    </div>
                </div>
            </section>

            {{-- QUICK ANCHOR NAV --}}
            <nav class="aligo-ref-quicknav" aria-label="Navigasi bagian halaman referral">
                <a href="#cara-kerja">Cara Kerja</a>
                <a href="#simulasi-komisi">Kalkulator Komisi</a>
                <a href="#keuntungan">Keuntungan</a>
                <a href="#skema-ketentuan">Skema &amp; Ketentuan</a>
                <a href="#faq-referral">FAQ</a>
            </nav>

            {{-- B. CARA KERJA REFERRAL --}}
            <section id="cara-kerja" aria-labelledby="referral-steps-title">
                <div class="aligo-ref-sec-head">
                    <span class="aligo-ref-sec-eyebrow">Cara Kerja</span>
                    <h2 id="referral-steps-title" class="aligo-ref-sec-title">Mulai dalam 4 Langkah Sederhana</h2>
                    <p class="aligo-ref-sec-desc">Tanpa biaya daftar dan tanpa proses rumit. Semua terkelola langsung dari akun pelanggan ALIGO Anda.</p>
                </div>

                <div class="aligo-ref-steps">
                    <article class="aligo-ref-step">
                        <div class="aligo-ref-step__top">
                            <span class="aligo-ref-step__ico">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 19.5a7 7 0 0 1 14 0"/></svg>
                            </span>
                            <span class="aligo-ref-step__num">01</span>
                        </div>
                        <h3>Aktifkan Akun Affiliate</h3>
                        <p>Gunakan akun ALIGO dengan email terverifikasi, lalu setujui ketentuan program di dashboard.</p>
                    </article>

                    <article class="aligo-ref-step">
                        <div class="aligo-ref-step__top">
                            <span class="aligo-ref-step__ico">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l2.5-2.5a5 5 0 0 0-7.07-7.07l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7.54-.54l-2.5 2.5a5 5 0 0 0 7.07 7.07l1.5-1.5"/></svg>
                            </span>
                            <span class="aligo-ref-step__num">02</span>
                        </div>
                        <h3>Salin Link Referral Anda</h3>
                        <p>Dapatkan kode dan link referral pribadi secara instan, siap dibagikan kapan saja.</p>
                    </article>

                    <article class="aligo-ref-step">
                        <div class="aligo-ref-step__top">
                            <span class="aligo-ref-step__ico">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6.25" cy="12" r="2.5"/><circle cx="17.75" cy="6.25" r="2.5"/><circle cx="17.75" cy="17.75" r="2.5"/><path d="M8.5 10.85 15.5 7.4M8.5 13.15 15.5 16.6"/></svg>
                            </span>
                            <span class="aligo-ref-step__num">03</span>
                        </div>
                        <h3>Bagikan ke Teman &amp; Grup</h3>
                        <p>Sebarkan ke komunitas mabar atau media sosial. Atribusi berlaku {{ $attributionDays }} hari sebelum registrasi.</p>
                    </article>

                    <article class="aligo-ref-step">
                        <div class="aligo-ref-step__top">
                            <span class="aligo-ref-step__ico">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="2.5"/><path d="M3.5 9.75h17M7.25 14.75h3.5"/></svg>
                            </span>
                            <span class="aligo-ref-step__num">04</span>
                        </div>
                        <h3>Terima &amp; Cairkan Komisi</h3>
                        <p>Transaksi referral yang lunas &amp; berhasil otomatis mencatat komisi yang bisa dicairkan ke bank/e-wallet.</p>
                    </article>
                </div>
            </section>

            {{-- C. KALKULATOR SIMULASI KOMISI (REDESIGNED UX) --}}
            <section id="simulasi-komisi" aria-labelledby="referral-sim-title">
                <div class="aligo-ref-sec-head">
                    <span class="aligo-ref-sec-eyebrow">Kalkulator Interaktif</span>
                    <h2 id="referral-sim-title" class="aligo-ref-sec-title">Simulasikan Estimasi Komisi Anda</h2>
                    <p class="aligo-ref-sec-desc">Pilih mode <strong>Target Harian</strong> atau <strong>Target Bulanan</strong>, lalu atur perkiraan transaksi berhasil dan margin produk.</p>
                </div>

                <div class="aligo-sim-card"
                     id="aligoRefSimulator"
                     data-commission-percent="{{ $commissionPctNum }}"
                     data-min-margin="{{ $minMarginInt }}"
                     data-clearance-hours="{{ $clearanceHours }}"
                     data-min-withdrawal="{{ $minWithdrawInt }}">

                    <div class="aligo-sim-controls">
                        {{-- Mode Toggle --}}
                        <div class="aligo-sim-mode-bar">
                            <span class="aligo-sim-mode-label">1. Pilih Mode Perhitungan</span>
                            <div class="aligo-sim-period" role="group" aria-label="Pilih mode target simulasi">
                                <button type="button" class="aligo-sim-period__btn" data-sim-period="daily" aria-pressed="false">Target Harian</button>
                                <button type="button" class="aligo-sim-period__btn is-active" data-sim-period="monthly" aria-pressed="true">Target Bulanan</button>
                            </div>
                        </div>

                        {{-- Input Transaksi --}}
                        <div class="aligo-sim-field">
                            <div class="aligo-sim-field__top">
                                <label for="simTxInput" id="simTxLabel">2. Target Transaksi Bulanan</label>
                                <div class="aligo-sim-input-wrap">
                                    <input type="number" id="simTxInput" class="aligo-sim-num" min="0" max="5000" step="1" value="30" aria-label="Jumlah transaksi referral berhasil">
                                    <span id="simTxUnit">trx/bulan</span>
                                </div>
                            </div>
                            <p class="aligo-sim-helper" id="simTxHelper">Berapa total transaksi referral berhasil yang ditargetkan selama satu bulan?</p>
                            <input type="range" id="simTxRange" class="aligo-sim-range" min="0" max="500" step="1" value="30" aria-label="Slider jumlah transaksi">
                            <div class="aligo-sim-presets" aria-label="Pilihan cepat jumlah transaksi">
                                <button type="button" class="aligo-sim-chip" data-sim-tx="10">10 trx</button>
                                <button type="button" class="aligo-sim-chip" data-sim-tx="30">30 trx</button>
                                <button type="button" class="aligo-sim-chip" data-sim-tx="50">50 trx</button>
                                <button type="button" class="aligo-sim-chip" data-sim-tx="100">100 trx</button>
                            </div>
                        </div>

                        {{-- Input Margin --}}
                        <div class="aligo-sim-field">
                            <div class="aligo-sim-field__top">
                                <label for="simMarginInput">3. Estimasi Margin per Transaksi</label>
                                <div class="aligo-sim-input-wrap">
                                    <span>Rp</span>
                                    <input type="number" id="simMarginInput" class="aligo-sim-num" min="0" max="1000000" step="100" value="3000" aria-label="Estimasi margin per transaksi dalam Rupiah">
                                </div>
                            </div>
                            <p class="aligo-sim-helper">Selisih harga jual dan harga modal produk setelah diskon (minimal <strong>Rp{{ $minMargin }}</strong> agar memenuhi syarat komisi).</p>
                            <input type="range" id="simMarginRange" class="aligo-sim-range" min="0" max="50000" step="100" value="3000" aria-label="Slider estimasi margin per transaksi">
                            <div class="aligo-sim-presets" aria-label="Pilihan cepat margin produk">
                                <button type="button" class="aligo-sim-chip" data-sim-margin="1500">Rp1.500</button>
                                <button type="button" class="aligo-sim-chip" data-sim-margin="3000">Rp3.000</button>
                                <button type="button" class="aligo-sim-chip" data-sim-margin="5000">Rp5.000</button>
                                <button type="button" class="aligo-sim-chip" data-sim-margin="10000">Rp10.000</button>
                            </div>
                        </div>

                        <div class="aligo-sim-rate-bar">
                            <span>Persentase komisi aktif (konfigurasi ALIGO)</span>
                            <strong>{{ $commissionPct }}%</strong>
                        </div>

                        <div class="aligo-sim-actions">
                            <button type="button" id="simResetBtn" class="aligo-sim-reset">Reset Simulasi</button>
                            <a href="{{ $primaryCtaHref }}" class="aligo-ref-btn aligo-ref-btn--primary" style="padding:10px 20px;font-size:13.5px;">
                                {{ $primaryCtaLabel }}
                            </a>
                        </div>
                    </div>

                    <div class="aligo-sim-output" aria-live="polite">
                        <div id="simIneligibleNotice" class="aligo-sim-warning" hidden>
                            Margin di bawah batas minimum <strong>Rp{{ $minMargin }}</strong>. Sesuai kebijakan ALIGO, transaksi dengan margin di bawah batas minimum tidak menghasilkan komisi (Rp0).
                        </div>

                        <div class="aligo-sim-kpis">
                            <div class="aligo-sim-kpi">
                                <span class="aligo-sim-kpi__label">Komisi per Transaksi</span>
                                <span class="aligo-sim-kpi__val" id="simPerTx">Rp{{ number_format($exPerTx, 0, ',', '.') }}</span>
                            </div>
                            <div class="aligo-sim-kpi">
                                <span class="aligo-sim-kpi__label">Total Transaksi (30 Hari)</span>
                                <span class="aligo-sim-kpi__val" id="simTotalTx">30 transaksi</span>
                            </div>
                            <div class="aligo-sim-kpi">
                                <span class="aligo-sim-kpi__label">Estimasi Komisi per Hari</span>
                                <span class="aligo-sim-kpi__val" id="simDailyVal">Rp{{ number_format((int) floor($exMonthly30 / 30), 0, ',', '.') }}</span>
                            </div>
                            <div class="aligo-sim-kpi">
                                <span class="aligo-sim-kpi__label">Ambang Pencairan (Min. Rp{{ $minWithdraw }})</span>
                                <span class="aligo-sim-kpi__val" style="font-size:14px;line-height:1.35;" id="simWithdrawStatus">Kurang Rp{{ number_format(max(0, $minWithdrawInt - $exMonthly30), 0, ',', '.') }}</span>
                                <span style="display:block;font-size:11px;color:#94A3B8;margin-top:4px;line-height:1.4;">Komisi aktual tetap melalui clearance {{ $clearanceHours }} jam &amp; validasi transaksi sebelum dapat ditarik.</span>
                            </div>
                            <div class="aligo-sim-kpi aligo-sim-kpi--highlight">
                                <span class="aligo-sim-kpi__label">Estimasi Komisi per Bulan (30 Hari)</span>
                                <span class="aligo-sim-kpi__val" id="simMonthlyVal">Rp{{ number_format($exMonthly30, 0, ',', '.') }}</span>
                            </div>
                        </div>

                        <div class="aligo-sim-formula" id="simFormulaText"></div>

                        {{-- Contoh visual perbedaan 2 mode --}}
                        <div class="aligo-sim-compare">
                            <p class="aligo-sim-compare__title">Contoh Perbedaan Mode (Margin Rp3.000 × {{ $commissionPct }}% = Rp{{ number_format($exPerTx, 0, ',', '.') }}/trx)</p>
                            <div class="aligo-sim-compare__grid">
                                <div class="aligo-sim-compare__item">
                                    <strong>Target Bulanan (30 trx/bulan)</strong>
                                    30 transaksi sebulan → <span>Rp{{ number_format($exMonthly30, 0, ',', '.') }} / bulan</span>
                                </div>
                                <div class="aligo-sim-compare__item">
                                    <strong>Target Harian (30 trx/hari)</strong>
                                    <span>Rp{{ number_format($exMonthly30, 0, ',', '.') }} / hari</span> atau <span>Rp{{ number_format($exDaily30Month, 0, ',', '.') }} / 30 hari</span>
                                </div>
                            </div>
                        </div>

                        <p class="aligo-sim-disclaimer">
                            Simulasi ini hanya perkiraan berdasarkan asumsi yang dimasukkan. Komisi aktual bergantung pada transaksi yang memenuhi ketentuan program, margin aktual, dan konfigurasi ALIGO. Hasil simulasi bukan jaminan pendapatan.
                        </p>
                    </div>
                </div>
            </section>

            {{-- D. KEUNTUNGAN MENJADI AFFILIATE --}}
            <section id="keuntungan" aria-labelledby="referral-benefits-title">
                <div class="aligo-ref-sec-head">
                    <span class="aligo-ref-sec-eyebrow">Keuntungan</span>
                    <h2 id="referral-benefits-title" class="aligo-ref-sec-title">Transparan, Praktis, dan Terintegrasi di Dashboard</h2>
                    <p class="aligo-ref-sec-desc">Semua metrik referral dan riwayat komisi bisa Anda pantau sendiri secara terbuka.</p>
                </div>

                <div class="aligo-ref-benefits">
                    <article class="aligo-ref-benefit">
                        <span class="aligo-ref-benefit__ico">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="8" rx="2"/><rect x="13.5" y="3.5" width="7" height="5" rx="2"/><rect x="13.5" y="11.5" width="7" height="9" rx="2"/><rect x="3.5" y="14.5" width="7" height="6" rx="2"/></svg>
                        </span>
                        <div>
                            <h3>Pantau Performa Real-Time</h3>
                            <p>Lihat jumlah klik link, referral mendaftar, referral bertransaksi, serta saldo pending dan tersedia di satu dashboard.</p>
                        </div>
                    </article>

                    <article class="aligo-ref-benefit">
                        <span class="aligo-ref-benefit__ico">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 4.5a1.5 1.5 0 0 1 1.5-1.5h10a1.5 1.5 0 0 1 1.5 1.5v16l-2.5-1.6-2 1.6-2-1.6-2 1.6-2-1.6-2.5 1.6v-16Z"/><path d="M9 8.5h6M9 12.25h6M9 16h3.5"/></svg>
                        </span>
                        <div>
                            <h3>Ledger Komisi Jelas &amp; Permanen</h3>
                            <p>Setiap kredit komisi maupun pembatalan akibat refund tercatat rapi beserta referensi transaksi agar mudah dicocokkan.</p>
                        </div>
                    </article>

                    <article class="aligo-ref-benefit">
                        <span class="aligo-ref-benefit__ico">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.25 19 6.2v5.3c0 4.6-2.95 7.9-7 9.25-4.05-1.35-7-4.65-7-9.25V6.2l7-2.95Z"/><path d="m9.25 12 2 2 3.75-4"/></svg>
                        </span>
                        <div>
                            <h3>Atribusi Terkunci Permanen</h3>
                            <p>Pengguna baru yang mendaftar via link Anda langsung terhubung permanen ke akun affiliate Anda selama status akun aktif.</p>
                        </div>
                    </article>

                    <article class="aligo-ref-benefit">
                        <span class="aligo-ref-benefit__ico">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 9.25 12 4l8.5 5.25M5.5 9.25v7.5M9.75 9.25v7.5M14.25 9.25v7.5M18.5 9.25v7.5M3.5 19.5h17"/></svg>
                        </span>
                        <div>
                            <h3>Pencairan ke Bank &amp; E-Wallet</h3>
                            <p>Ajukan penarikan mulai Rp{{ $minWithdraw }} langsung ke rekening bank atau e-wallet pilihan Anda setelah saldo tersedia.</p>
                        </div>
                    </article>
                </div>
            </section>

            {{-- E. SKEMA KOMISI & KETENTUAN --}}
            <section id="skema-ketentuan" class="aligo-ref-split" aria-label="Skema Komisi dan Ketentuan Program">
                <div class="aligo-ref-panel">
                    <h2>Skema Komisi Aktual</h2>
                    <p class="aligo-ref-panel__sub">Parameter resmi yang aktif di sistem Program Affiliate ALIGO saat ini.</p>

                    <dl class="aligo-ref-dl">
                        <div class="aligo-ref-dl__row">
                            <dt>Persentase Komisi</dt>
                            <dd class="is-accent">{{ $commissionPct }}% dari margin bersih</dd>
                        </div>
                        <div class="aligo-ref-dl__row">
                            <dt>Minimal Margin Produk</dt>
                            <dd>Rp{{ $minMargin }}</dd>
                        </div>
                        <div class="aligo-ref-dl__row">
                            <dt>Syarat Transaksi Valid</dt>
                            <dd>Lunas (PAID) &amp; Berhasil (SUCCESS)</dd>
                        </div>
                        <div class="aligo-ref-dl__row">
                            <dt>Masa Pending Clearance</dt>
                            <dd>{{ $clearanceHours }} Jam</dd>
                        </div>
                        <div class="aligo-ref-dl__row">
                            <dt>Minimal Pencairan</dt>
                            <dd>Rp{{ $minWithdraw }} (transfer manual admin)</dd>
                        </div>
                        <div class="aligo-ref-dl__row">
                            <dt>Masa Berlaku Cookie</dt>
                            <dd>{{ $attributionDays }} Hari (Last-Click)</dd>
                        </div>
                    </dl>
                </div>

                <div class="aligo-ref-panel">
                    <h2>Ketentuan &amp; Status Affiliate</h2>
                    <p class="aligo-ref-panel__sub">Aturan ringkas yang ditegakkan otomatis oleh sistem demi keadilan bersama.</p>

                    <ul class="aligo-ref-list">
                        <li>Komisi baru masuk ke <strong>Saldo Pending</strong> selama <strong>{{ $clearanceHours }} jam</strong>, lalu berpindah otomatis ke <strong>Saldo Tersedia</strong> apabila transaksi memenuhi syarat. Hanya Saldo Tersedia yang dapat dicairkan.</li>
                        <li>Transaksi gagal, dibatalkan, atau di-refund tidak menghasilkan komisi (refund otomatis memicu reversal di ledger).</li>
                        <li>Transaksi sendiri (<em>self-referral</em>) tidak memenuhi syarat komisi.</li>
                        <li>Perubahan persentase komisi di masa depan tidak mengubah histori komisi yang sudah tercatat.</li>
                    </ul>

                    <div class="aligo-ref-status-grid" aria-label="Status keanggotaan affiliate">
                        <div class="aligo-ref-status-card">
                            <span class="aligo-ref-status-pill aligo-ref-status-pill--active">ACTIVE</span>
                            <p>Link aktif, menerima referral baru, komisi baru, dan pengajuan pencairan.</p>
                        </div>
                        <div class="aligo-ref-status-card">
                            <span class="aligo-ref-status-pill aligo-ref-status-pill--suspended">SUSPENDED</span>
                            <p>Referral &amp; komisi baru ditangguhkan sementara. Saldo &amp; histori tetap aman.</p>
                        </div>
                        <div class="aligo-ref-status-card">
                            <span class="aligo-ref-status-pill aligo-ref-status-pill--disabled">DISABLED</span>
                            <p>Keikutsertaan dinonaktifkan. Data historis tersimpan; aktivasi ulang oleh admin.</p>
                        </div>
                    </div>

                    <div class="aligo-ref-legal-links">
                        <a href="{{ route('storefront.terms') }}">Syarat &amp; Ketentuan</a>
                        <a href="{{ route('storefront.privacy') }}">Kebijakan Privasi</a>
                        <a href="{{ route('storefront.refund') }}">Kebijakan Refund</a>
                    </div>
                </div>
            </section>

            {{-- F. FAQ --}}
            <section id="faq-referral" aria-labelledby="referral-faq-title">
                <div class="aligo-ref-sec-head">
                    <span class="aligo-ref-sec-eyebrow">Pertanyaan Umum</span>
                    <h2 id="referral-faq-title" class="aligo-ref-sec-title">FAQ Program Referral ALIGO</h2>
                    <p class="aligo-ref-sec-desc">Jawaban singkat atas pertanyaan yang paling sering diajukan calon affiliate.</p>
                </div>

                <div class="aligo-ref-faq-list">
                    @foreach ($faqs as $idx => $faq)
                        <details class="aligo-ref-faq" @if ($idx === 0) open @endif>
                            <summary>
                                <span>{{ $faq['q'] }}</span>
                                <svg class="aligo-ref-faq__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6.5 9.5 5.5 5.5 5.5-5.5"/></svg>
                            </summary>
                            <div class="aligo-ref-faq__body">{{ $faq['a'] }}</div>
                        </details>
                    @endforeach
                </div>
            </section>

            {{-- G. FINAL CTA --}}
            <section class="aligo-ref-final" aria-labelledby="referral-final-cta-title">
                <div>
                    <h2 id="referral-final-cta-title">Siap Mendapatkan Penghasilan Tambahan Bersama ALIGO?</h2>
                    <p>Aktifkan akun affiliate Anda secara gratis sekarang, bagikan link referral Anda, dan pantau setiap komisi secara transparan di dashboard.</p>
                </div>
                <div class="aligo-ref-cta-row">
                    <a href="{{ $finalCtaHref }}" class="aligo-ref-btn aligo-ref-btn--primary" data-testid="referral-final-cta">
                        <span>{{ $finalCtaLabel }}</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </div>
            </section>

        </div>
    </div>
</main>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    var root = document.getElementById('aligoRefSimulator');
    if (!root) return;

    var commissionPercent = parseFloat(root.getAttribute('data-commission-percent') || '0');
    var minMargin = parseInt(root.getAttribute('data-min-margin') || '200', 10);
    var clearanceHours = parseInt(root.getAttribute('data-clearance-hours') || '24', 10);
    var minWithdrawal = parseInt(root.getAttribute('data-min-withdrawal') || '25000', 10);

    var txLabel = document.getElementById('simTxLabel');
    var txHelper = document.getElementById('simTxHelper');
    var txUnit = document.getElementById('simTxUnit');
    var txInput = document.getElementById('simTxInput');
    var txRange = document.getElementById('simTxRange');
    var marginInput = document.getElementById('simMarginInput');
    var marginRange = document.getElementById('simMarginRange');
    var resetBtn = document.getElementById('simResetBtn');
    var periodBtns = root.querySelectorAll('[data-sim-period]');

    var noticeEl = document.getElementById('simIneligibleNotice');
    var perTxEl = document.getElementById('simPerTx');
    var totalTxEl = document.getElementById('simTotalTx');
    var dailyValEl = document.getElementById('simDailyVal');
    var monthlyValEl = document.getElementById('simMonthlyVal');
    var withdrawStatusEl = document.getElementById('simWithdrawStatus');
    var formulaEl = document.getElementById('simFormulaText');

    var period = 'monthly';

    function fmtRp(n) {
        return 'Rp' + Math.max(0, Math.floor(Number(n) || 0)).toLocaleString('id-ID');
    }

    function fmtNum(n) {
        return Math.max(0, Math.floor(Number(n) || 0)).toLocaleString('id-ID');
    }

    function fmtPct(p) {
        return Number(p).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%';
    }

    function syncPeriodCopy() {
        if (period === 'daily') {
            txLabel.textContent = '2. Target Transaksi Harian';
            txHelper.textContent = 'Berapa transaksi referral berhasil yang ditargetkan setiap hari?';
            txUnit.textContent = 'trx/hari';
        } else {
            txLabel.textContent = '2. Target Transaksi Bulanan';
            txHelper.textContent = 'Berapa total transaksi referral berhasil yang ditargetkan selama satu bulan?';
            txUnit.textContent = 'trx/bulan';
        }
    }

    function recalculate() {
        var txCount = Math.max(0, parseInt(txInput.value, 10) || 0);
        var margin = Math.max(0, parseInt(marginInput.value, 10) || 0);

        // Formula identik dengan AffiliateService::processCommissionForTransaction()
        var isEligible = margin >= minMargin;
        var perTx = isEligible ? Math.floor(margin * (commissionPercent / 100)) : 0;

        var totalTx30 = period === 'daily' ? txCount * 30 : txCount;
        var dailyVal = period === 'daily' ? perTx * txCount : Math.floor((perTx * txCount) / 30);
        var monthlyVal = period === 'daily' ? dailyVal * 30 : perTx * txCount;

        perTxEl.textContent = fmtRp(perTx);
        totalTxEl.textContent = fmtNum(totalTx30) + ' transaksi';
        dailyValEl.textContent = fmtRp(dailyVal);
        monthlyValEl.textContent = fmtRp(monthlyVal);
        noticeEl.hidden = isEligible;

        if (!isEligible) {
            withdrawStatusEl.textContent = 'Kurang ' + fmtRp(minWithdrawal) + ' dari min. ' + fmtRp(minWithdrawal);
            formulaEl.innerHTML = 'Margin <strong>' + fmtRp(margin) + '</strong> berada di bawah batas minimum <strong>' + fmtRp(minMargin) + '</strong>, sehingga estimasi komisi adalah <strong>Rp0</strong>. Transaksi gagal, dibatalkan, atau refund juga tidak menghasilkan komisi.';
            return;
        }

        if (monthlyVal >= minWithdrawal) {
            withdrawStatusEl.textContent = 'Estimasi melewati minimum penarikan';
        } else {
            withdrawStatusEl.textContent = 'Kurang ' + fmtRp(minWithdrawal - monthlyVal) + ' dari min. ' + fmtRp(minWithdrawal);
        }

        if (period === 'daily') {
            formulaEl.innerHTML = '<strong>Cara hitung:</strong> Margin ' + fmtRp(margin) + ' × ' + fmtPct(commissionPercent) + ' = <strong>' + fmtRp(perTx) + ' per transaksi</strong> (dibulatkan ke bawah ke rupiah penuh). Dengan target <strong>' + fmtNum(txCount) + ' transaksi/hari</strong>, estimasi komisi harian Anda <strong>' + fmtRp(dailyVal) + '</strong> atau <strong>' + fmtRp(monthlyVal) + '</strong> selama 30 hari (total ' + fmtNum(totalTx30) + ' transaksi). Clearance ' + clearanceHours + ' jam.';
        } else {
            formulaEl.innerHTML = '<strong>Cara hitung:</strong> Margin ' + fmtRp(margin) + ' × ' + fmtPct(commissionPercent) + ' = <strong>' + fmtRp(perTx) + ' per transaksi</strong> (dibulatkan ke bawah ke rupiah penuh). Dengan target <strong>' + fmtNum(txCount) + ' transaksi/bulan</strong>, estimasi komisi bulanan Anda <strong>' + fmtRp(monthlyVal) + '</strong> (rata-rata ' + fmtRp(dailyVal) + '/hari). Clearance ' + clearanceHours + ' jam.';
        }
    }

    txRange.addEventListener('input', function () {
        txInput.value = txRange.value;
        recalculate();
    });
    txInput.addEventListener('input', function () {
        var v = Math.max(0, parseInt(txInput.value, 10) || 0);
        txRange.value = Math.min(500, v);
        recalculate();
    });

    marginRange.addEventListener('input', function () {
        marginInput.value = marginRange.value;
        recalculate();
    });
    marginInput.addEventListener('input', function () {
        var v = Math.max(0, parseInt(marginInput.value, 10) || 0);
        marginRange.value = Math.min(50000, v);
        recalculate();
    });

    root.querySelectorAll('[data-sim-tx]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var v = parseInt(chip.getAttribute('data-sim-tx') || '30', 10);
            txInput.value = String(v);
            txRange.value = String(Math.min(500, v));
            recalculate();
        });
    });

    root.querySelectorAll('[data-sim-margin]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var v = parseInt(chip.getAttribute('data-sim-margin') || '3000', 10);
            marginInput.value = String(v);
            marginRange.value = String(Math.min(50000, v));
            recalculate();
        });
    });

    periodBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            period = btn.getAttribute('data-sim-period') || 'monthly';
            periodBtns.forEach(function (b) {
                var active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            syncPeriodCopy();
            recalculate();
        });
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            period = 'monthly';
            txInput.value = '30';
            txRange.value = '30';
            marginInput.value = '3000';
            marginRange.value = '3000';
            periodBtns.forEach(function (b) {
                var active = b.getAttribute('data-sim-period') === 'monthly';
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            syncPeriodCopy();
            recalculate();
        });
    }

    syncPeriodCopy();
    recalculate();
})();
</script>
@endpush
