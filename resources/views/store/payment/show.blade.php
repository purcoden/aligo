@extends('store.layouts.app', ['page' => 'payment'])

@section('title', 'Pembayaran ' . $transaction->reference . ' — ALIGO')
@section('robots', 'noindex,nofollow')
@section('description', 'Selesaikan pembayaran pesanan ' . $transaction->reference . ' di ALIGO.')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}?v={{ @filemtime(public_path('assets/css/payment.css')) }}">
    @include('store.partials.payment-confirm-styles')
@endpush

@php
    use App\Models\VipTransaction;

    // Kanal manual = transfer bank & QRIS statis merchant: keduanya tanpa
    // gateway, dibuktikan pelanggan lewat unggah bukti (VipTransaction::
    // MANUAL_GROUPS), jadi keduanya masuk cabang yang sama di bawah.
    $isManualGroup = in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true);

    $isGatewayUnpaid = $transaction->payment_status === VipTransaction::PAY_UNPAID
        && !$isManualGroup
        && !$localExpired;

    $isManualUnpaid = $transaction->payment_status === VipTransaction::PAY_UNPAID
        && $isManualGroup
        && !$localExpired;

    $isQrisManual = $transaction->payment_group === VipTransaction::GROUP_QRIS_MANUAL;

    // Kode unik hanya ada di kanal manual yang aktif; null = tidak dipakai (mis.
    // pool habis atau kanal lain), jadi tidak ada informasi tambahan yang tampil.
    $uniqueCode = $isManualUnpaid ? (int) $transaction->payment_unique_code : 0;

    $isPaid = $transaction->is_settled;
    $isAwaitingVerification = $transaction->is_awaiting_verification;
    $isRejected = $transaction->payment_status === VipTransaction::PAY_FAILED && $transaction->payment_reject_reason;
    // Manual yang baru kedaluwarsa masih boleh mengirim bukti dalam masa tenggang
    // (config payment.manual_late_proof_grace_minutes) — diperiksa manual admin.
    $lateProofOpen = !$isPaid && $transaction->is_late_proof_window_open;
    $isDeadEnd = !$isGatewayUnpaid && !$isManualUnpaid && !$isPaid && !$isAwaitingVerification && !$lateProofOpen;

    $badge = match (true) {
        $localExpired, $transaction->payment_status === VipTransaction::PAY_EXPIRED => ['Kedaluwarsa', 'danger'],
        $isRejected => ['Bukti Ditolak', 'danger'],
        $transaction->payment_status === VipTransaction::PAY_FAILED => ['Gagal', 'danger'],
        $transaction->payment_status === VipTransaction::PAY_REFUND => $transaction->needs_attention
            ? ['Pesanan memerlukan penanganan', 'warning']
            : ['Refund', 'info'],
        $isAwaitingVerification => ['Menunggu Verifikasi', 'info'],
        $isPaid => ['Lunas', 'success'],
        default => ['Menunggu Pembayaran', 'warning'],
    };

    $meta = $transaction->meta ?? [];
    $fmtPay = static fn (int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');
@endphp

@section('content')
    @if ($transaction->payment_status === 'paid')
        @php
            $ga4PurchasePayload = [
                'transaction_id' => substr(hash('sha256', (string) $transaction->reference), 0, 16),
                'currency'       => 'IDR',
                'value'          => (int) $transaction->payment_amount,
                'items'          => [[
                    'item_id'   => (string) ($transaction->service_code ?? 'digital_item'),
                    'item_name' => (string) ($transaction->service_name ?? 'Produk Digital'),
                    'price'     => (int) $transaction->payment_amount,
                    'quantity'  => 1,
                ]],
            ];
        @endphp
        <div hidden data-ga4-purchase="{{ json_encode($ga4PurchasePayload) }}"></div>
    @endif
    <main class="ag-main">
        <section class="ag-section ag-section--tight">
            <div class="ag-shell" style="max-width:600px">
                <div class="ag-card">

                    @if (session('status'))
                        <p class="ag-form-success" role="status">
                            <x-ag-icon name="shield" />
                            {{ session('status') }}
                        </p>
                    @endif

                    <div class="ag-pay-head">
                        <div>
                            <h1><x-service-name :value="$transaction->service_name" /></h1>
                            <p class="ag-pay-ref">No. Referensi <span class="ag-mono">{{ $transaction->reference }}</span></p>
                            @if (!empty($transaction->meta['pln_postpaid']) && is_array($transaction->meta['pln_postpaid']))
                                @php $pp = $transaction->meta['pln_postpaid']; @endphp
                                <p class="ag-pay-ref">
                                    Pelanggan PLN: <strong>{{ $pp['customer_name'] ?? '-' }}</strong>
                                    @if (!empty($pp['segment_power']))
                                        <span>({{ $pp['segment_power'] }})</span>
                                    @endif
                                    @if (!empty($pp['period']))
                                        — Periode <strong>{{ $pp['period'] }}</strong>
                                    @endif
                                </p>
                            @elseif (!empty($transaction->meta['pln_customer_name']))
                                <p class="ag-pay-ref">
                                    Pelanggan PLN: <strong>{{ $transaction->meta['pln_customer_name'] }}</strong>
                                    @if (!empty($transaction->meta['pln_segment_power']))
                                        <span>({{ $transaction->meta['pln_segment_power'] }})</span>
                                    @endif
                                </p>
                            @endif
                        </div>
                        <span class="ag-badge ag-badge--{{ $badge[1] }}">{{ $badge[0] }}</span>
                    </div>

                    <div class="ag-pay-total">
                        @php
                            $qtyPay = max(1, (int) ($transaction->quantity ?? 1));
                            $sellTotalPay = (int) $transaction->sell_price;
                            $hasPromoPay = !empty($promoDisplay['hasValidReference']) && !empty($promoDisplay['referencePrice']);
                            $refTotalPay = $hasPromoPay ? ((int) $promoDisplay['referencePrice'] * $qtyPay) : $sellTotalPay;
                            $discountTotalPay = max(0, $refTotalPay - $sellTotalPay);
                            $adminFeePay = (int) ($transaction->payment_fee ?? 0);
                            $fxSnap = (!empty($meta['currency_snapshot']) && is_array($meta['currency_snapshot']) && empty($meta['currency_snapshot']['rate_is_stale']))
                                ? $meta['currency_snapshot']
                                : null;
                            // Satu Mata Uang Sistem: IDR. Seluruh rincian & tagihan resmi SELALU IDR.
                            $breakdown = \App\Support\InternationalCurrency::buildBreakdown(
                                $refTotalPay,
                                $sellTotalPay,
                                $adminFeePay,
                                (int) $transaction->payment_amount,
                                null,
                                null,
                                0,
                                (int) ($uniqueCode ?? 0)
                            );
                            $payTotalDisplay = $breakdown['total_label'];
                        @endphp

                        <dl class="ag-pay-breakdown">
                            <div class="ag-pay-breakdown__row">
                                <dt>Harga Produk</dt>
                                <dd>{{ $breakdown['ref_label'] }}</dd>
                            </div>
                            @if ($discountTotalPay > 0 && $breakdown['discount'] > 0)
                                <div class="ag-pay-breakdown__row ag-pay-breakdown__row--discount">
                                    <dt>Diskon Produk</dt>
                                    <dd>-{{ $breakdown['discount_label'] }}</dd>
                                </div>
                            @endif
                            @if ($adminFeePay > 0 && $breakdown['fee'] > 0)
                                <div class="ag-pay-breakdown__row">
                                    <dt>Biaya Admin</dt>
                                    <dd>{{ $breakdown['fee_label'] }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if ($uniqueCode > 0)
                            <div class="ag-pay-unique" role="group" aria-label="Rincian nominal pembayaran">
                                <div class="ag-pay-unique__row ag-pay-unique__row--code">
                                    <span>Kode unik</span>
                                    <strong>+ {{ $breakdown['unique_label'] }}</strong>
                                </div>
                                <div class="ag-pay-unique__total">
                                    <span>Total yang harus {{ $isQrisManual ? 'dibayar' : 'ditransfer' }}</span>
                                    <strong>{{ $payTotalDisplay }}</strong>
                                </div>
                                <p class="ag-pay-unique__note">
                                    Silakan {{ $isQrisManual ? 'bayar' : 'transfer' }} tepat sesuai total di atas.
                                    Kode unik digunakan untuk membantu proses pencocokan pembayaran.
                                </p>
                            </div>
                        @else
                            <p class="ag-pay-total__label">Total Pembayaran (IDR)</p>
                            <p class="ag-pay-total__value" data-role="pay-total-display" data-currency-code="IDR">{{ $payTotalDisplay }}</p>
                        @endif

                        @if ($fxSnap && (!empty($fxSnap['estimate_total_label']) || !empty($fxSnap['display_total_label'])) && !empty($fxSnap['currency_code']))
                            @php
                                $fxAmountLabel = $fxSnap['estimate_total_label']
                                    ?? (isset($fxSnap['display_total_amount'], $fxSnap['country_code'])
                                        ? \App\Support\InternationalCurrency::formatEstimateAmount((float) $fxSnap['display_total_amount'], (string) $fxSnap['country_code'])
                                        : (string) $fxSnap['display_total_label']);
                                $fxUpdatedLabel = $fxSnap['rate_effective_label']
                                    ?? \App\Support\InternationalCurrency::formatEffectiveAtId($fxSnap['rate_effective_at'] ?? null);
                            @endphp
                            <div class="ag-pay-fx-card" data-role="pay-fx-estimate" data-estimate-currency="{{ $fxSnap['currency_code'] }}" style="margin-top:12px;padding:12px 14px;border-radius:12px;background:linear-gradient(135deg,rgba(59,130,246,0.10),rgba(14,165,233,0.05));border:1px solid rgba(59,130,246,0.28);text-align:left;">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                                    <span style="font-size:12px;font-weight:700;">Estimasi dalam {{ $fxSnap['currency_code'] }}</span>
                                    <span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:700;background:rgba(59,130,246,0.14);border:1px solid rgba(59,130,246,0.32);">Pembayaran tetap dalam IDR</span>
                                </div>
                                <div style="margin-top:6px;font-size:22px;font-weight:800;line-height:1.2;letter-spacing:-0.02em;">{{ $fxAmountLabel }}</div>
                                <div style="margin-top:6px;font-size:11.5px;line-height:1.45;opacity:0.82;">Estimasi berdasarkan kurs referensi terakhir. Nilai aktual dapat berbeda.</div>
                                @if ($fxUpdatedLabel)
                                    <div style="margin-top:4px;font-size:11px;opacity:0.72;">Diperbarui: {{ $fxUpdatedLabel }}</div>
                                @endif
                            </div>
                        @endif

                        @if ($isGatewayUnpaid || $isManualUnpaid)
                            @if ($uniqueCode <= 0)
                                <p class="ag-pay-total__note">Silakan lakukan pembayaran sesuai nominal yang tertera.</p>
                            @endif
                            <p class="ag-pay-countdown" data-role="pay-countdown"></p>
                        @endif
                    </div>

                    {{-- ================= LUNAS ================= --}}
                    @if ($isPaid)
                        {{-- Hasil pesanan (status/token/kode/link/akses) dari presenter.
                             Member login -> tautan riwayat di dashboard; tamu -> Cek
                             Transaksi dengan nomor referensi terisi (lihat partial). --}}
                        @include('store.payment.partials.fulfillment', [
                            'transaction'  => $transaction,
                            'fulfillment'  => $fulfillment,
                            'verifyStatus' => $verifyStatus ?? null,
                        ])

                    {{-- ============ MENUNGGU VERIFIKASI ADMIN ============ --}}
                    @elseif ($isAwaitingVerification)
                        <div class="ag-verify">

                            <div class="ag-verify__status">
                                <x-ag-icon name="clock" class="ag-verify__status-icon" />
                                <p class="ag-verify__status-text">Konfirmasi pembayaran sudah kami terima dan sedang diperiksa admin. Verifikasi dilakukan manual dan lama prosesnya tidak dapat dipastikan; status diperbarui di halaman ini dan lewat email.</p>
                            </div>

                            @if ($transaction->is_late_payment)
                                <p class="ag-verify__note">
                                    Buktimu masuk setelah batas waktu pembayaran, jadi admin memeriksanya secara manual.
                                    Pesanan diproses setelah dana dipastikan masuk.
                                </p>
                            @endif

                            @if ($transaction->masked_email)
                                <p class="ag-verify__note">
                                    Update status dikirim ke <strong>{{ $transaction->masked_email }}</strong>.
                                    Belum masuk? Cek juga folder <strong>Spam / Junk / Promosi</strong>.
                                </p>
                            @endif

                            <div class="ag-verify__amounts">
                                <div class="ag-verify__amount">
                                    <span>Tagihan</span>
                                    <strong>{{ $payTotalDisplay }}</strong>
                                </div>
                                <div class="ag-verify__amount">
                                    <span>Anda kirim</span>
                                    <strong>{{ $fmtPay((int) $transaction->transfer_amount) }}</strong>
                                </div>
                            </div>

                            @if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
                                <div class="ag-verify__warning">
                                    <x-ag-icon name="info" />
                                    <span>
                                        Nominal yang Anda tulis
                                        {{ $transaction->transfer_difference > 0 ? 'lebih' : 'kurang' }}
                                        {{ $fmtPay(abs($transaction->transfer_difference)) }}
                                        dari tagihan. Tidak masalah — admin akan mengecek mutasi rekening sebelum
                                        memutuskan, Anda tidak perlu mengirim ulang kecuali memang ada yang keliru.
                                    </span>
                                </div>
                            @endif

                            <div class="ag-verify__detail">
                                <p class="ag-verify__detail-title">Detail konfirmasi</p>
                                <dl class="ag-verify__list">
                                    <div><dt>Pengirim</dt><dd>{{ $transaction->transfer_sender_name ?: '-' }}</dd></div>
                                    <div><dt>Bank / e-wallet</dt><dd>{{ $transaction->transfer_sender_bank ?: '-' }}</dd></div>
                                    <div><dt>Tanggal transfer</dt><dd>{{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }}</dd></div>
                                    @if (filled($transaction->transfer_note))
                                        <div><dt>Catatan</dt><dd>{{ $transaction->transfer_note }}</dd></div>
                                    @endif
                                    <div><dt>Dikirim</dt><dd>{{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB</dd></div>
                                </dl>

                                {{-- Gambar bukti transfer SENGAJA tidak ditampilkan di halaman
                                     publik ini: siapa pun yang memegang nomor referensi bisa
                                     membukanya, dan bukti transfer memuat data rekening.
                                     Admin melihatnya di panel (URL presigned). --}}
                                @if ($transaction->payment_proof_path)
                                    <p class="ag-verify__note">Bukti transfer sudah kami terima.</p>
                                @endif
                            </div>

                            <details class="ag-cfm__resend ag-verify__resend">
                                <summary>Ada data yang salah? Kirim ulang konfirmasi</summary>
                                @include('store.payment.partials.confirm-form', ['transaction' => $transaction, 'compact' => true, 'isQris' => $isQrisManual])
                            </details>

                        </div>

                    {{-- ============ BUKTI TRANSFER DITOLAK ============ --}}
                    @elseif ($isRejected)
                        <div class="ag-pay-center">
                            <x-ag-icon name="info" class="ag-pay-status-icon" style="color:var(--ag-pink)" />
                            <p><strong>Bukti transfer ditolak.</strong></p>
                            <p class="ag-note">{{ $transaction->payment_reject_reason }}</p>
                            <p class="ag-muted" style="font-size:13px">Pesanan ini dibatalkan. Silakan lakukan pemesanan baru dari halaman produk.</p>
                        </div>

                    {{-- ============ KANAL GATEWAY (VA/CSTORE/QRIS/E-WALLET) ============ --}}
                    @elseif ($isGatewayUnpaid)
                        @if ($transaction->payment_group === VipTransaction::GROUP_VIRTUAL_ACCOUNT)
                            <div class="ag-pay-box">
                                <div>
                                    <p class="ag-pay-box__label">{{ strtoupper($meta['va_bank'] ?? $transaction->payment_channel_code) }} Virtual Account</p>
                                    <p class="ag-pay-box__value ag-mono">{{ $meta['va_number'] ?? '-' }}</p>
                                </div>
                                @if (!empty($meta['va_number']))
                                    <button type="button" class="ag-btn ag-btn--ghost ag-pay-copy" data-copy="{{ $meta['va_number'] }}">Salin</button>
                                @endif
                            </div>

                            @if (!empty($meta['instructions']))
                                @include('store.payment.partials.gateway-instructions', ['instructions' => $meta['instructions']])
                            @else
                                <ol class="ag-pay-steps">
                                    <li>Buka aplikasi m-banking, internet banking, atau ATM {{ strtoupper($meta['va_bank'] ?? '') }}.</li>
                                    <li>Pilih menu Transfer &rarr; Virtual Account.</li>
                                    <li>Masukkan nomor Virtual Account di atas.</li>
                                    <li>Pastikan nominal sesuai {{ $payTotalDisplay }}, lalu selesaikan pembayaran.</li>
                                </ol>
                            @endif

                        @elseif ($transaction->payment_group === VipTransaction::GROUP_CSTORE)
                            @php
                                $storeCode = strtolower((string) ($meta['store'] ?? $transaction->payment_channel_code ?? ''));
                                $isDuitkuRetail = $transaction->payment_gateway === VipTransaction::GATEWAY_DUITKU && $storeCode === 'alfamart';
                                $storeDisplayLabel = $isDuitkuRetail
                                    ? 'Alfamart / Pegadaian / Pos Indonesia'
                                    : ucfirst($meta['store'] ?? $transaction->payment_channel_code);
                            @endphp
                            <div class="ag-pay-box">
                                <div>
                                    <p class="ag-pay-box__label">Kode Bayar {{ $storeDisplayLabel }}</p>
                                    <p class="ag-pay-box__value ag-mono">{{ $meta['payment_code'] ?? '-' }}</p>
                                </div>
                                @if (!empty($meta['payment_code']))
                                    <button type="button" class="ag-btn ag-btn--ghost ag-pay-copy" data-copy="{{ $meta['payment_code'] }}">Salin</button>
                                @endif
                            </div>

                            @if (!empty($meta['instructions']))
                                @include('store.payment.partials.gateway-instructions', ['instructions' => $meta['instructions']])
                            @elseif ($isDuitkuRetail)
                                <ol class="ag-pay-steps">
                                    <li>Datangi gerai <strong>Alfamart, Pegadaian, atau Kantor Pos (Pos Indonesia)</strong> terdekat.</li>
                                    <li>Beri tahu kasir bahwa Anda ingin melakukan pembayaran <strong>Finpay / Duitku</strong> dengan kode pembayaran di atas.</li>
                                    <li>Bayar sejumlah {{ $payTotalDisplay }}, lalu simpan struk sebagai bukti pembayaran.</li>
                                </ol>
                            @else
                                <ol class="ag-pay-steps">
                                    <li>Datangi gerai {{ ucfirst($meta['store'] ?? '') }} terdekat.</li>
                                    <li>Beri tahu kasir bahwa Anda ingin membayar dengan kode pembayaran di atas.</li>
                                    <li>Bayar sejumlah {{ $payTotalDisplay }}, lalu simpan struk.</li>
                                </ol>
                            @endif

                        @elseif ($transaction->payment_group === VipTransaction::GROUP_QRIS)
                            @if (!empty($meta['qr_code_url']))
                                <div class="ag-pay-qr">
                                    <img src="{{ $meta['qr_code_url'] }}" alt="QRIS">
                                    {{-- Diunduh lewat rute same-origin (attachment) — lihat PaymentController::qrisDownload. --}}
                                    <a class="ag-btn ag-btn--ghost ag-pay-qr__download" href="{{ route('storefront.payment.qris-download', $transaction->reference) }}"
                                        download="QRIS-{{ $transaction->reference }}" data-role="qr-download" rel="noopener">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
                                        <span data-role="qr-download-label">Unduh QRIS</span>
                                    </a>
                                </div>
                            @elseif (!empty($meta['checkout_url']))
                                <a href="{{ $meta['checkout_url'] }}" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg" style="margin-bottom:16px" rel="noopener">
                                    Tampilkan Kode QR
                                </a>
                            @endif

                            <ol class="ag-pay-steps">
                                <li>Buka aplikasi e-wallet atau m-banking yang mendukung QRIS.</li>
                                <li>Pilih menu Scan QR / Bayar.</li>
                                <li>Arahkan kamera ke kode QR di atas.</li>
                                <li>Pastikan nominal sesuai {{ $payTotalDisplay }}, lalu selesaikan pembayaran.</li>
                            </ol>

                            @if (!empty($meta['catalog_country_code']) && strtoupper((string) $meta['catalog_country_code']) !== 'ID')
                                @php
                                    $xborderNetwork = \App\Support\InternationalCurrency::verifiedCrossBorderNetwork((string) $meta['catalog_country_code']);
                                @endphp
                                @if ($xborderNetwork !== null)
                                    <div class="ag-pay-xborder-network" data-role="qris-xborder-network" data-country-code="{{ $xborderNetwork['country_code'] }}">
                                        <p class="ag-pay-xborder-network__title">Jaringan QRIS Cross-Border Terverifikasi ({{ $xborderNetwork['network_name'] }})</p>
                                        <div class="ag-pay-xborder-network__logos">
                                            @foreach ($xborderNetwork['logos'] as $logoUrl)
                                                <img src="{{ $logoUrl }}" alt="{{ $xborderNetwork['network_name'] }}" loading="lazy" decoding="async">
                                            @endforeach
                                        </div>
                                        <p class="ag-pay-xborder-network__note">
                                            Pindai kode QRIS asli di atas menggunakan aplikasi pembayaran yang terhubung dengan {{ $xborderNetwork['network_name'] }}.
                                        </p>
                                    </div>
                                @else
                                    <div class="ag-pay-qris-idr-note" data-role="qris-standard-note">
                                        Pindai kode QRIS asli di atas menggunakan aplikasi pembayaran yang mendukung QRIS sesuai nominal yang tertera.
                                    </div>
                                @endif
                            @endif

                        @elseif ($transaction->payment_group === VipTransaction::GROUP_EWALLET)
                            {{-- E-wallet Tripay bertipe REDIRECT: pembayaran diselesaikan di
                                 halaman/aplikasi penyedia, status lunas datang lewat callback. --}}
                            @php
                                $payLink = $meta['pay_url'] ?? $meta['checkout_url'] ?? null;
                            @endphp
                            @if ($payLink)
                                <a href="{{ $payLink }}" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg" style="margin-bottom:16px" rel="noopener">
                                    Bayar dengan {{ strtoupper($transaction->payment_channel_code) }}
                                </a>
                            @endif

                            @if (!empty($meta['instructions']))
                                @include('store.payment.partials.gateway-instructions', ['instructions' => $meta['instructions']])
                            @else
                                <p class="ag-note">Setelah pembayaran selesai, halaman ini diperbarui otomatis.</p>
                            @endif
                        @endif

                    {{-- ============ QRIS MANUAL (QR statis merchant) ============ --}}
                    @elseif ($isManualUnpaid && $isQrisManual)
                        @if (!empty($meta['qris_manual_image_url']))
							<div class="ag-pay-qr ag-pay-qr--manual">
								{{-- Dibuka di tab baru supaya pelanggan yang membayar dari HP lain
									 (atau perlu memperbesar poster) tidak perlu zoom seluruh halaman. --}}
								<a href="{{ $meta['qris_manual_image_url'] }}" target="_blank" rel="noopener">
									<img src="{{ $meta['qris_manual_image_url'] }}" alt="QRIS {{ $meta['qris_manual_merchant_name'] ?? 'ALIGO' }}">
								</a>
								{{-- Mengunduh gambar QR yang SAMA dengan yang tampil di atas (src dibaca
									 dari <img> saat diklik). Tanpa JS, atribut download/href tetap jalan. --}}
								<a class="ag-btn ag-btn--ghost ag-pay-qr__download" href="{{ route('storefront.payment.qris-download', $transaction->reference) }}"
									download="QRIS-{{ $transaction->reference }}" data-role="qr-download" rel="noopener">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
									<span data-role="qr-download-label">Unduh QRIS</span>
								</a>
								<span class="ag-pay-qr__zoom">Ketuk QR untuk memperbesar</span>
							</div>
						@endif

                        @if (!empty($meta['qris_manual_merchant_name']) || !empty($meta['qris_manual_nmid']))
                            <div class="ag-pay-box">
                                <div>
                                    <p class="ag-pay-box__label">Merchant</p>
                                    <p class="ag-pay-box__value">{{ $meta['qris_manual_merchant_name'] ?? 'ALIGO' }}</p>
                                    @if (!empty($meta['qris_manual_nmid']))
                                        <p class="ag-pay-account__meta ag-mono">NMID {{ $meta['qris_manual_nmid'] }}</p>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <ol class="ag-pay-steps">
                            <li>Buka aplikasi e-wallet atau m-banking yang mendukung QRIS, lalu pilih menu Scan QR.</li>
                            <li>Pindai kode QR di atas{{ !empty($meta['qris_manual_merchant_name']) ? ' dan pastikan nama merchant ' . $meta['qris_manual_merchant_name'] : '' }}.</li>
                            <li>Masukkan nominal tepat <strong>{{ $payTotalDisplay }}</strong>@if ($uniqueCode > 0) <span class="ag-pay-hl">(sudah termasuk kode unik)</span>@endif, lalu selesaikan pembayaran.</li>
                            <li>Simpan bukti bayar, isi form konfirmasi di bawah, dan unggah buktinya.</li>
                        </ol>

                        @if (!empty($meta['qris_manual_note']))
                            <p class="ag-note">{{ $meta['qris_manual_note'] }}</p>
                        @endif

                        <p class="ag-note">
                            Setelah pembayaran dilakukan dan bukti pembayaran dikirim, admin memverifikasinya secara manual. Lama prosesnya tidak dapat dipastikan; status diperbarui di halaman ini.
                        </p>

                        @include('store.payment.partials.confirm-form', ['transaction' => $transaction, 'compact' => false, 'isQris' => true])

                    {{-- ============ TRANSFER MANUAL ============ --}}
                    @elseif ($isManualUnpaid)
                        @if ($transaction->manualTransferAccount)
                            <div class="ag-pay-accounts">
                                <div class="ag-pay-account">
                                    <img src="{{ $transaction->manualTransferAccount->logo_url }}" alt="{{ $transaction->manualTransferAccount->bank_name }}">
                                    <div style="flex:1">
                                        <p class="ag-pay-account__name">{{ $transaction->manualTransferAccount->bank_name }}</p>
                                        <p class="ag-pay-account__meta ag-mono">{{ $transaction->manualTransferAccount->account_number }}</p>
                                        <p class="ag-pay-account__meta">a.n. {{ $transaction->manualTransferAccount->account_holder }}</p>
                                    </div>
                                    <button type="button" class="ag-btn ag-btn--ghost ag-pay-copy" data-copy="{{ $transaction->manualTransferAccount->account_number }}">Salin</button>
                                </div>
                            </div>
                        @endif

                        <ol class="ag-pay-steps">
                            <li>Transfer tepat <strong>{{ $payTotalDisplay }}</strong>@if ($uniqueCode > 0) <span class="ag-pay-hl">(sudah termasuk kode unik)</span>@endif ke rekening di atas.</li>
                            <li>Simpan bukti transfer (screenshot/foto struk).</li>
                            <li>Isi form konfirmasi di bawah dan unggah bukti transfernya.</li>
                        </ol>

                        <p class="ag-note">
                            Setelah melakukan transfer dan mengirim bukti pembayaran, admin memverifikasinya secara manual. Lama prosesnya tidak dapat dipastikan; status diperbarui di halaman ini.
                        </p>

                        @include('store.payment.partials.confirm-form', ['transaction' => $transaction, 'compact' => false])

                    {{-- ============ KEDALUWARSA, MASIH DALAM MASA TENGGANG (MANUAL) ============ --}}
                    @elseif ($lateProofOpen)
                        <div class="ag-pay-center">
                            <x-ag-icon name="clock" class="ag-pay-status-icon" style="color:var(--ag-amber)" />
                            <p>Waktu pembayaran untuk pesanan ini sudah habis.</p>
                            <p class="ag-muted" style="font-size:13px">
                                Sudah terlanjur {{ $isQrisManual ? 'membayar' : 'transfer' }}
                                <strong>{{ $payTotalDisplay }}</strong>?
                                Kirim bukti pembayaran Anda sebelum
                                <strong>{{ $transaction->late_proof_deadline->translatedFormat('d F Y, H:i') }} WIB</strong>.
                                Karena sudah melewati batas waktu, pembayaran Anda akan dicek manual oleh admin
                                dan pesanan belum diproses otomatis.
                            </p>
                        </div>

                        @include('store.payment.partials.confirm-form', ['transaction' => $transaction, 'compact' => false, 'isQris' => $isQrisManual])

                    {{-- ============ KEDALUWARSA / GAGAL LAIN ============ --}}
                    @elseif ($isDeadEnd)
                        <div class="ag-pay-center">
                            <x-ag-icon name="info" class="ag-pay-status-icon" style="color:var(--ag-pink)" />
                            <p>
                                @if ($localExpired || $transaction->payment_status === VipTransaction::PAY_EXPIRED)
                                    Waktu pembayaran untuk pesanan ini sudah habis.
                                @else
                                    Pembayaran untuk pesanan ini tidak berhasil diselesaikan.
                                @endif
                            </p>
                            @php
                                $expiredManual = $isManualGroup && ($localExpired || $transaction->payment_status === VipTransaction::PAY_EXPIRED);
                            @endphp

                            @unless ($expiredManual)
                                <p class="ag-muted" style="font-size:13px">Silakan lakukan pemesanan baru dari halaman produk.</p>
                            @endunless

                            @if ($expiredManual)
                                {{-- Masa tenggang unggah bukti sudah habis: jalur penyelesaiannya lewat
                                     WhatsApp, dengan referensi + nominal terisi supaya admin bisa langsung
                                     mencocokkan mutasi. --}}
                                @php
                                    $lateHelpText = 'Halo ALIGO, saya sudah ' . ($isQrisManual ? 'membayar' : 'transfer')
                                        . " untuk pesanan {$transaction->reference} sebesar Rp"
                                        . number_format($transaction->payment_amount, 0, ',', '.')
                                        . ', tetapi pesanannya sudah kedaluwarsa. Mohon bantuannya untuk mengecek pembayaran saya.';
                                @endphp
                                <p class="ag-muted" style="font-size:13px;margin-top:14px">
                                    Sudah terlanjur {{ $isQrisManual ? 'membayar' : 'transfer' }}? Jangan bayar ulang.
                                    Hubungi kami dengan menyebutkan nomor referensi
                                    <span class="ag-mono">{{ $transaction->reference }}</span>
                                    dan nominal <strong>{{ $payTotalDisplay }}</strong>,
                                    supaya pembayaran Anda bisa segera kami cek.
                                </p>
                                <a class="ag-btn ag-btn--ghost ag-btn--block" style="margin-top:8px"
                                   href="{{ config('storefront.whatsapp.link') }}?text={{ rawurlencode($lateHelpText) }}"
                                   target="_blank" rel="noopener">Chat via WhatsApp</a>

                                <p class="ag-muted" style="font-size:12.5px;margin-top:14px">
                                    Belum membayar? Silakan buat pesanan baru dari halaman produk.
                                </p>
                            @endif
                        </div>
                    @endif

                </div>

                <p class="ag-muted" style="text-align:center;font-size:12.5px;margin-top:16px">
                    Butuh bantuan? <a href="{{ config('storefront.whatsapp.link') }}" class="ag-mono">Hubungi kami via WhatsApp</a>.
                </p>
            </div>
        </section>

        <script type="application/json" id="payment-data">
            {!! json_encode([
                'expiresAt'     => ($isGatewayUnpaid || $isManualUnpaid) ? optional($transaction->payment_expired_at)->toIso8601String() : null,
                'statusUrl'     => route('storefront.payment.status', $transaction->reference),
                'currentStatus' => $transaction->payment_status,
                // Status fulfillment saat ini (hanya bila sudah lunas): polling terus
                // berjalan selama pending/processing dan memuat ulang begitu berubah.
                'fulfillmentStatus' => $fulfillment['status'] ?? null,
                'pollMaxMinutes'    => (int) config('fulfillment_results.poll_max_minutes', 30),
            ], JSON_UNESCAPED_SLASHES) !!}
        </script>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payment-page.js') }}?v={{ @filemtime(public_path('assets/js/payment-page.js')) }}"></script>
@endpush
