@extends('store.dashboard.layout')

@section('title', 'Program Affiliate — ALIGO')

@section('dashboard')
<div class="ag-aff">
    <div class="ag-aff__header">
        <div>
            <h1 class="ag-aff__title">Program Affiliate</h1>
            <p class="ag-aff__subtitle">
                Bagikan link referral Anda dan dapatkan komisi
                <strong>{{ rtrim(rtrim(number_format($settings->commission_percent, 2, ',', '.'), '0'), ',') }}%</strong>
                dari margin bersih setiap transaksi sukses.
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="ag-alert ag-alert--err" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    @if (! $affiliate)
        <section class="ag-aff__card ag-aff__join-card">
            <h2 class="ag-aff__card-title" style="font-size:20px;">Bergabung ke Program Affiliate ALIGO</h2>
            <p class="ag-aff__card-desc" style="font-size:14px;margin-bottom:0;">
                Dapatkan penghasilan tambahan dari setiap pelanggan yang mendaftar melalui link referral unik Anda dan melakukan transaksi sukses di ALIGO.
            </p>

            <div class="ag-aff__benefits">
                <div class="ag-aff__benefit">
                    <strong>Komisi {{ rtrim(rtrim(number_format($settings->commission_percent, 2, ',', '.'), '0'), ',') }}% dari Margin Bersih</strong>
                    <p>Berlaku untuk seluruh produk dengan minimum margin Rp{{ number_format($settings->min_margin_rupiah, 0, ',', '.') }} setelah diskon.</p>
                </div>
                <div class="ag-aff__benefit">
                    <strong>Atribusi {{ $settings->attribution_days }} Hari &amp; Terkunci Permanen</strong>
                    <p>Last-click cookie berlaku {{ $settings->attribution_days }} hari sebelum registrasi dan terkunci selamanya setelah akun dibuat.</p>
                </div>
                <div class="ag-aff__benefit">
                    <strong>Clearance {{ $settings->clearance_hours }} Jam</strong>
                    <p>Komisi transaksi sukses masuk pending clearance {{ $settings->clearance_hours }} jam sebelum tersedia untuk dicairkan.</p>
                </div>
                <div class="ag-aff__benefit">
                    <strong>Penarikan Mulai Rp{{ number_format($settings->min_withdrawal_rupiah, 0, ',', '.') }}</strong>
                    <p>Cairkan langsung ke rekening bank atau e-wallet Anda (BCA, BRI, BNI, Mandiri, DANA, OVO, GoPay).</p>
                </div>
            </div>

            @if (! $customer->hasVerifiedEmail())
                <div class="ag-alert ag-alert--err">
                    Verifikasi email akun Anda terlebih dahulu di halaman
                    <a href="{{ route('storefront.dashboard.profile') }}" style="text-decoration:underline;">Profil &amp; Keamanan</a>
                    sebelum bergabung ke Program Affiliate.
                </div>
            @elseif (! $settings->is_enabled)
                <div class="ag-alert ag-alert--err">
                    Pendaftaran Program Affiliate sedang ditutup sementara oleh admin.
                </div>
            @else
                <form method="POST" action="{{ route('storefront.dashboard.affiliate.join') }}">
                    @csrf
                    <label style="display:flex;align-items:flex-start;gap:10px;margin-bottom:18px;cursor:pointer;font-size:13.5px;line-height:1.5;">
                        <input type="checkbox" name="accept_terms" value="1" required style="margin-top:3px;">
                        <span>Saya menyetujui Syarat &amp; Ketentuan Program Affiliate ALIGO, termasuk larangan self-referral, ketentuan clearance {{ $settings->clearance_hours }} jam, dan pembatalan komisi apabila transaksi di-refund.</span>
                    </label>
                    <button type="submit" class="ag-btn ag-btn--primary">Gabung &amp; Aktifkan Sekarang</button>
                </form>
            @endif
        </section>
    @else
        {{-- 1. Status & Referral Link Hero --}}
        <section class="ag-aff__card ag-aff__hero">
            <div class="ag-aff__hero-top">
                <div>
                    <span class="ag-aff__meta-label">Status Keanggotaan</span>
                    <span class="ag-aff__pill {{ $affiliate->isActive() ? 'ag-aff__pill--active' : 'ag-aff__pill--inactive' }}">
                        {{ strtoupper($affiliate->status) }}
                    </span>
                    @if ($affiliate->disabled_reason)
                        <small style="display:block;color:#ff4d8d;margin-top:6px;">Alasan: {{ $affiliate->disabled_reason }}</small>
                    @endif
                </div>
                <div>
                    <span class="ag-aff__meta-label">Kode Referral</span>
                    <span class="ag-aff__code">{{ $affiliate->referral_code }}</span>
                </div>
            </div>

            @if (! $affiliate->isActive())
                <div class="ag-alert ag-alert--err" role="alert" style="margin-bottom:14px;">
                    @if ($affiliate->status === \App\Models\Affiliate::STATUS_SUSPENDED)
                        <strong>Akun Affiliate Anda sedang ditangguhkan (SUSPENDED).</strong>
                        Link referral sementara tidak dapat menerima atribusi maupun komisi baru. Seluruh saldo, referral lama, dan histori ledger Anda tetap tersimpan. Hubungi admin untuk aktivasi kembali.
                    @else
                        <strong>Keikutsertaan Program Affiliate Anda dinonaktifkan (DISABLED).</strong>
                        Link referral tidak berlaku untuk atribusi maupun komisi baru. Seluruh data historis tetap dipertahankan dan aktivasi kembali hanya dapat dilakukan oleh admin.
                    @endif
                    @if ($affiliate->disabled_reason)
                        <div style="margin-top:6px;"><strong>Alasan:</strong> {{ $affiliate->disabled_reason }}</div>
                    @endif
                </div>
            @endif

            <div>
                <label for="ag-ref-link" class="ag-aff__meta-label">Link Referral Anda</label>
                <div class="ag-aff__link-row">
                    <input type="text" id="ag-ref-link" readonly value="{{ $affiliate->referralUrl() }}"
                           class="ag-aff__link-input" aria-label="Link referral Anda" @disabled(! $affiliate->isActive())>
                    <div class="ag-aff__link-actions">
                        <button type="button" class="ag-btn ag-btn--primary" id="ag-copy-ref" @disabled(! $affiliate->isActive())>Salin Link</button>
                        @if ($affiliate->isActive())
                            <a href="https://wa.me/?text={{ urlencode('Top up game & produk digital cepat di ALIGO: ' . $affiliate->referralUrl()) }}"
                               target="_blank" rel="noopener noreferrer" class="ag-btn ag-btn--ghost">Bagikan WA</a>
                        @else
                            <button type="button" class="ag-btn ag-btn--ghost" disabled>Bagikan WA</button>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. Statistik Performa (4 Kolom) --}}
        <div class="ag-aff__stats-4">
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Total Klik</span>
                <span class="ag-aff__stat-val">{{ number_format($stats['clicks'], 0, ',', '.') }}</span>
            </div>
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Referral Mendaftar</span>
                <span class="ag-aff__stat-val">{{ number_format($stats['registered_count'], 0, ',', '.') }}</span>
            </div>
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Referral Bertransaksi</span>
                <span class="ag-aff__stat-val">{{ number_format($stats['transacting_count'], 0, ',', '.') }}</span>
            </div>
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Total Komisi</span>
                <span class="ag-aff__stat-val">Rp{{ number_format($balances['total_earned'], 0, ',', '.') }}</span>
            </div>
        </div>

        {{-- 3. Ringkasan Saldo Komisi (3 Kolom Proporsional) --}}
        <div class="ag-aff__stats-3">
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Pending Clearance ({{ $settings->clearance_hours }} Jam)</span>
                <span class="ag-aff__stat-val ag-aff__stat-val--amber">Rp{{ number_format($balances['pending_clearance'], 0, ',', '.') }}</span>
            </div>
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Komisi Tersedia</span>
                <span class="ag-aff__stat-val ag-aff__stat-val--lime">Rp{{ number_format($balances['available_balance'], 0, ',', '.') }}</span>
            </div>
            <div class="ag-aff__stat">
                <span class="ag-aff__stat-label">Dibatalkan / Reversal</span>
                <span class="ag-aff__stat-val ag-aff__stat-val--pink">Rp{{ number_format($balances['reversed_total'], 0, ',', '.') }}</span>
            </div>
        </div>

        {{-- 4. Form Rekening & Pengajuan Penarikan (Seimbang 2 Kolom) --}}
        <div class="ag-aff__forms">
            <section class="ag-aff__card ag-aff__form-card">
                <div>
                    <h2 class="ag-aff__card-title">Rekening / E-Wallet Pencairan</h2>
                    <p class="ag-aff__card-desc">Pastikan data rekening atau nomor e-wallet benar agar pencairan oleh admin berjalan lancar.</p>
                    <form id="ag-payout-info-form" method="POST" action="{{ route('storefront.dashboard.affiliate.payout-info') }}">
                        @csrf
                        @method('PUT')
                        <div class="ag-aff__field">
                            <label for="payout_channel">Bank / E-Wallet</label>
                            <input type="text" id="payout_channel" name="payout_channel" class="ag-input" required
                                   placeholder="Contoh: BCA, BRI, DANA, OVO, GoPay"
                                   value="{{ old('payout_channel', $affiliate->payout_channel) }}"
                                   @disabled(! $affiliate->isActive())>
                        </div>
                        <div class="ag-aff__field">
                            <label for="payout_account_number">Nomor Rekening / HP</label>
                            <input type="text" id="payout_account_number" name="payout_account_number" class="ag-input" required
                                   value="{{ old('payout_account_number', $affiliate->payout_account_number) }}"
                                   @disabled(! $affiliate->isActive())>
                        </div>
                        <div class="ag-aff__field" style="margin-bottom:0;">
                            <label for="payout_account_name">Nama Pemilik Rekening</label>
                            <input type="text" id="payout_account_name" name="payout_account_name" class="ag-input" required
                                   value="{{ old('payout_account_name', $affiliate->payout_account_name) }}"
                                   @disabled(! $affiliate->isActive())>
                        </div>
                    </form>
                </div>
                <div>
                    <button type="submit" form="ag-payout-info-form" class="ag-btn ag-btn--ghost" style="width:100%;"
                            @disabled(! $affiliate->isActive())>Simpan Rekening</button>
                </div>
            </section>

            <section class="ag-aff__card ag-aff__form-card">
                <div>
                    <h2 class="ag-aff__card-title">Ajukan Penarikan Komisi</h2>
                    <p class="ag-aff__card-desc">Penarikan diproses manual oleh admin ke rekening/e-wallet yang tersimpan.</p>

                    <div class="ag-aff__balance-box">
                        <div>
                            <span class="ag-aff__meta-label" style="margin-bottom:2px;">Saldo Tersedia</span>
                            <strong style="font-size:18px;color:#7fdb4d;">Rp{{ number_format($balances['available_balance'], 0, ',', '.') }}</strong>
                        </div>
                        <div style="text-align:right;">
                            <span class="ag-aff__meta-label" style="margin-bottom:2px;">Min. Penarikan</span>
                            <strong style="font-size:14px;">Rp{{ number_format($settings->min_withdrawal_rupiah, 0, ',', '.') }}</strong>
                        </div>
                    </div>

                    <form id="ag-withdraw-form" method="POST" action="{{ route('storefront.dashboard.affiliate.payout') }}">
                        @csrf
                        <div class="ag-aff__field" style="margin-bottom:0;">
                            <label for="withdraw_amount">Nominal Penarikan (Rp)</label>
                            <input type="number" id="withdraw_amount" name="amount" class="ag-input" required
                                   min="{{ $settings->min_withdrawal_rupiah }}"
                                   max="{{ max($settings->min_withdrawal_rupiah, $balances['available_balance']) }}"
                                   value="{{ old('amount', $balances['available_balance'] >= $settings->min_withdrawal_rupiah ? $balances['available_balance'] : $settings->min_withdrawal_rupiah) }}">
                        </div>
                    </form>
                </div>
                <div>
                    <button type="submit" form="ag-withdraw-form" class="ag-btn ag-btn--primary" style="width:100%;"
                            @disabled(! $affiliate->isActive() || ! $affiliate->hasPayoutAccount() || $balances['available_balance'] < $settings->min_withdrawal_rupiah)>
                        Ajukan Pencairan
                    </button>
                </div>
            </section>
        </div>

        {{-- 5. Riwayat Komisi & Transaksi Referral --}}
        <section class="ag-aff__card">
            <h2 class="ag-aff__card-title">Riwayat Komisi &amp; Transaksi Referral</h2>
            @if ($commissions->isEmpty())
                <p class="ag-aff__card-desc" style="margin-bottom:0;">Belum ada komisi tercatat. Bagikan link referral Anda untuk mulai mendapatkan komisi.</p>
            @else
                <div class="ag-aff__table-wrap">
                    <table class="ag-aff__table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Referensi</th>
                                <th>Produk</th>
                                <th class="is-num">Margin</th>
                                <th class="is-num">Komisi</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($commissions as $c)
                                <tr>
                                    <td>{{ $c->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $c->transaction?->reference ?? '-' }}</td>
                                    <td>{{ $c->transaction?->service_name ?? '-' }}</td>
                                    <td class="is-num">Rp{{ number_format($c->margin_snapshot, 0, ',', '.') }}</td>
                                    <td class="is-num" style="font-weight:700;color:{{ $c->amount >= 0 ? '#7fdb4d' : '#ff4d8d' }};">
                                        {{ $c->amount >= 0 ? '+' : '' }}Rp{{ number_format($c->amount, 0, ',', '.') }}
                                    </td>
                                    <td>{{ $c->entry_type === 'reversal' ? 'Reversal' : str_replace('_', ' ', ucfirst($c->status)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- 6. Riwayat Pencairan --}}
        <section class="ag-aff__card">
            <h2 class="ag-aff__card-title">Riwayat Pencairan</h2>
            @if ($payouts->isEmpty())
                <p class="ag-aff__card-desc" style="margin-bottom:0;">Belum ada pengajuan pencairan.</p>
            @else
                <div class="ag-aff__table-wrap">
                    <table class="ag-aff__table">
                        <thead>
                            <tr>
                                <th>Referensi</th>
                                <th>Rekening Tujuan</th>
                                <th class="is-num">Nominal</th>
                                <th>Status</th>
                                <th>Ref Pembayaran / Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($payouts as $p)
                                <tr>
                                    <td>{{ $p->reference }}</td>
                                    <td>{{ $p->payout_channel }} — {{ $p->payout_account_number }} ({{ $p->payout_account_name }})</td>
                                    <td class="is-num" style="font-weight:700;">Rp{{ number_format($p->amount, 0, ',', '.') }}</td>
                                    <td>{{ ucfirst($p->status) }}</td>
                                    <td>{{ $p->payment_reference ?: ($p->admin_note ?: '-') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    var btn = document.getElementById('ag-copy-ref');
    var input = document.getElementById('ag-ref-link');
    if (!btn || !input) return;
    btn.addEventListener('click', function () {
        input.select();
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value);
        } else {
            document.execCommand('copy');
        }
        var old = btn.textContent;
        btn.textContent = 'Tersalin!';
        setTimeout(function () { btn.textContent = old; }, 1600);
    });
})();
</script>
@endpush
