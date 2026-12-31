{{--
    Hasil pesanan setelah pembayaran lunas. Dirender server-side dari
    App\Services\Fulfillment\CustomerFulfillmentPresenter — TIDAK PERNAH dari
    catatan mentah provider (vip_transactions.note).

    Variabel:
      $transaction  VipTransaction
      $fulfillment  view-model presenter (present())
      $verifyStatus null|ok|failed|throttled (hasil form verifikasi terakhir)

    Kontrak DOM untuk payment-page.js:
      [data-role="fulfillment"][data-status][data-type]
      [data-copy="<nilai>"]                      tombol salin (handler bersama)
      [data-role="secret-toggle"] + [data-role="secret-mask|secret-value"]
      [data-role="fulfillment-poll-stopped"]     pesan saat polling berhenti
--}}
@php
    $f      = $fulfillment;
    $status = $f['status'];
    $type   = $f['type'];
    $wa     = config('storefront.whatsapp.link');
    $waText = rawurlencode('Halo ALIGO, saya ingin menanyakan pesanan dengan Nomor Pesanan ' . $transaction->reference . '.');
    $waHref = $wa ? $wa . (str_contains($wa, '?') ? '&' : '?') . 'text=' . $waText : null;
    $isDelivery = in_array($type, ['TOKEN', 'CODE', 'LINK', 'ACCESS'], true);
    $icon = match (true) {
        $status === 'failed' => 'info',
        $status === 'processing' || $status === 'pending' => 'clock',
        default => 'shield',
    };
    $iconColor = match (true) {
        $status === 'failed' => 'var(--ag-pink)',
        $status === 'processing' || $status === 'pending' => 'var(--ag-amber)',
        default => 'var(--ag-lime)',
    };
@endphp

<div class="ag-result" data-role="fulfillment" data-status="{{ $status }}" data-type="{{ $type }}">
    <x-ag-icon :name="$icon" class="ag-pay-status-icon" style="color:{{ $iconColor }}" />

    <h2 class="ag-result__title" tabindex="-1">{{ $f['title'] }}</h2>
    <p class="ag-result__message">{{ $f['message'] }}</p>

    {{-- ============ SEDANG DIPROSES ============ --}}
    @if ($status === 'processing')
        <ol class="ag-result__tracker" aria-label="Tahap pesanan">
            <li class="is-done"><span>Dibayar</span></li>
            <li class="is-current"><span>Diproses</span></li>
            <li><span>Selesai</span></li>
        </ol>

        <p class="ag-result__hint" aria-live="polite">
            @if ($transaction->masked_email)
                Anda boleh menutup halaman ini. Hasil juga dikirim ke <strong>{{ $transaction->masked_email }}</strong>.
            @else
                Halaman ini diperbarui otomatis begitu pesanan selesai.
            @endif
        </p>

        <p class="ag-result__hint" data-role="fulfillment-poll-stopped" hidden>
            Kami berhenti memeriksa otomatis. Muat ulang halaman ini untuk melihat status terbaru.
        </p>

    {{-- ============ GAGAL ============ --}}
    @elseif ($status === 'failed')
        @if ($waHref)
            <a href="{{ $waHref }}" class="ag-btn ag-btn--primary ag-btn--block" rel="noopener">Hubungi kami via WhatsApp</a>
        @endif

    {{-- ============ BERHASIL ============ --}}
    @elseif ($status === 'success')

        {{-- Hasil ada tetapi pemanggil belum terbukti pemilik: gerbang verifikasi. --}}
        @if ($f['locked'])
            <form method="POST" action="{{ route('storefront.payment.verify', $transaction->reference) }}" class="ag-result__gate">
                @csrf
                <label for="fulfillmentContact" class="ag-result__label">Email atau nomor WhatsApp saat memesan</label>
                <input id="fulfillmentContact" name="contact" type="text" class="ag-input" autocomplete="off"
                       inputmode="email" maxlength="190" required>

                @if ($verifyStatus === 'failed')
                    <p class="ag-result__error" role="alert">Data tidak cocok. Periksa email atau nomor yang Anda pakai saat memesan.</p>
                @elseif ($verifyStatus === 'throttled')
                    <p class="ag-result__error" role="alert">Terlalu banyak percobaan. Coba lagi beberapa menit lagi.</p>
                @elseif (isset($errors) && $errors->has('contact'))
                    <p class="ag-result__error" role="alert">{{ $errors->first('contact') }}</p>
                @endif

                <button type="submit" class="ag-btn ag-btn--primary ag-btn--block" style="margin-top:12px">Lihat Detail Pesanan</button>
                <p class="ag-result__hint">Atau buka tombol "Lihat Detail Pesanan" di email konfirmasi Anda.</p>
            </form>

        {{-- TOKEN --}}
        @elseif ($f['available'] && $type === 'TOKEN')
            <div class="ag-result__box">
                <p class="ag-result__value ag-mono" data-role="result-value">{{ $f['value'] }}</p>
                <button type="button" class="ag-btn ag-btn--primary ag-btn--block" data-copy="{{ $f['copy'] }}" aria-label="Salin Token Listrik PLN 20 digit">Salin Token</button>
            </div>
            @include('store.payment.partials.fulfillment-items', ['items' => $f['items']])

        {{-- CODE --}}
        @elseif ($f['available'] && $type === 'CODE')
            @foreach ($f['items'] as $item)
                <div class="ag-result__box">
                    @if (count($f['items']) > 1 || ($item['label'] ?? '') !== $f['title'])
                        <p class="ag-result__label">{{ $item['label'] }}</p>
                    @endif
                    <p class="ag-result__value ag-mono">{{ $item['value'] }}</p>
                    <button type="button" class="ag-btn ag-btn--primary ag-btn--block" data-copy="{{ $item['value'] }}" aria-label="Salin {{ $item['label'] }}">Salin Kode</button>
                </div>
            @endforeach

        {{-- LINK --}}
        @elseif ($f['available'] && $type === 'LINK')
            <div class="ag-result__box">
                @if ($f['title'] !== 'Link Aktivasi')
                    <p class="ag-result__label">Link Aktivasi</p>
                @endif
                <p class="ag-result__value ag-result__value--link ag-mono">{{ $f['value'] }}</p>
                <div class="ag-result__actions">
                    <button type="button" class="ag-btn ag-btn--ghost" data-copy="{{ $f['copy'] }}" aria-label="Salin Link Aktivasi">Salin Link</button>
                    <a href="{{ $f['link']['url'] }}" class="ag-btn ag-btn--primary" target="_blank" rel="noopener noreferrer">Buka Link</a>
                </div>
            </div>
            @include('store.payment.partials.fulfillment-items', ['items' => $f['items']])

        {{-- ACCESS --}}
        @elseif ($f['available'] && $type === 'ACCESS')
            <div class="ag-result__box">
                @include('store.payment.partials.fulfillment-items', ['items' => $f['items'], 'bare' => true])
            </div>

        {{-- ASSISTED --}}
        @elseif ($type === 'ASSISTED')
            @include('store.payment.partials.fulfillment-items', ['items' => $f['items']])
            @if (!empty($f['link']['url']))
                <a href="{{ $f['link']['url'] }}" class="ag-btn ag-btn--primary ag-btn--block" target="_blank" rel="noopener noreferrer" style="margin-bottom:10px">{{ $f['link']['label'] }}</a>
            @endif

        {{-- STATUS_ONLY --}}
        @elseif ($type === 'STATUS_ONLY')
            <dl class="ag-result__summary">
                <div><dt>Produk</dt><dd>{{ $f['summary']['product'] }}</dd></div>
                <div><dt>Tujuan</dt><dd class="ag-mono">{{ $f['summary']['target'] }}</dd></div>
                <div><dt>Status</dt><dd>Berhasil</dd></div>
                @if (!empty($f['summary']['sn']))
                    <div><dt>Serial Number (SN)</dt><dd class="ag-mono">{{ $f['summary']['sn'] }}</dd></div>
                @endif
                @if ($f['summary']['finished_at'])
                    <div><dt>Selesai</dt><dd>{{ $f['summary']['finished_at']->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB</dd></div>
                @endif
            </dl>
        @endif

        {{-- Langkah cara pakai (milik ALIGO) --}}
        @if (!empty($f['steps']) && ($f['available'] || $type === 'ASSISTED'))
            <ol class="ag-result__steps">
                @foreach ($f['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        @endif

        @if ($f['available'] && $transaction->masked_email)
            <p class="ag-result__hint">Hasil ini juga dikirim ke <strong>{{ $transaction->masked_email }}</strong>.</p>
        @endif

        @if ($type === 'ASSISTED' && $waHref)
            <a href="{{ $waHref }}" class="ag-btn ag-btn--ghost ag-btn--block" rel="noopener">Chat admin via WhatsApp</a>
        @endif
    @endif

    <p class="ag-result__ref">Nomor Pesanan: <span class="ag-mono">{{ $transaction->reference }}</span></p>

    {{-- Member sudah login -> riwayat pesanan di dashboard-nya. Tamu -> Cek Transaksi
         dengan nomor referensi ini terisi (storefront.invoices.search). --}}
    <a href="{{ auth('customer')->check() ? route('storefront.dashboard.history') : route('storefront.invoices.search', ['reference' => $transaction->reference]) }}"
       class="ag-btn {{ in_array($status, ['success', 'failed'], true) ? 'ag-btn--ghost' : 'ag-btn--primary' }} ag-btn--block" style="margin-top:14px">
        Lihat Status Pesanan
    </a>
</div>
