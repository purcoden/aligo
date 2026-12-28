@section('title', 'Program Affiliate')
<x-app-layout>

    @include('vipayment.partials.table-styles')

    <div class="container-fluid">
        {{-- ================= HEADER ================= --}}
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
            <div>
                <h5 class="mb-1 fw-bold">Manajemen Program Affiliate</h5>
                <span class="text-muted small">Kelola kebijakan komisi, daftar affiliate, pencairan dana, dan audit trail</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge {{ $settings->is_enabled ? 'bg-success' : 'bg-secondary' }} px-3 py-2" style="border-radius:8px;">
                    <i class="fa-solid {{ $settings->is_enabled ? 'fa-circle-check' : 'fa-circle-pause' }} me-1"></i>
                    {{ $settings->is_enabled ? 'Program Aktif' : 'Program Nonaktif' }}
                </span>
                <span class="badge bg-light text-dark border px-3 py-2" style="border-radius:8px;">
                    Komisi {{ rtrim(rtrim(number_format((float) $settings->commission_percent, 2, ',', '.'), '0'), ',') }}%
                </span>
                <span class="badge bg-light text-dark border px-3 py-2" style="border-radius:8px;">
                    Min. Withdraw Rp{{ number_format((int) $settings->min_withdrawal_rupiah, 0, ',', '.') }}
                </span>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success shadow-sm mb-4" style="border-radius:12px;">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger shadow-sm mb-4" style="border-radius:12px;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ session('error') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger shadow-sm mb-4" style="border-radius:12px;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ $errors->first() }}
            </div>
        @endif

        {{-- ================= RINGKASAN STATISTIK AFFILIATE ================= --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body p-3">
                        <div class="small text-muted fw-semibold mb-1">Total Affiliate</div>
                        <div class="h4 fw-bold mb-1">{{ number_format($summary['total_affiliates'], 0, ',', '.') }}</div>
                        <div class="small text-muted">
                            <span class="text-success fw-semibold">{{ $summary['active_affiliates'] }} aktif</span>
                            @if ($summary['restricted_affiliates'] > 0)
                                · <span class="text-danger">{{ $summary['restricted_affiliates'] }} nonaktif/suspend</span>
                            @endif
                            @if (($summary['held_affiliates'] ?? 0) > 0)
                                · <span class="text-warning fw-semibold">{{ $summary['held_affiliates'] }} ditahan</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body p-3">
                        <div class="small text-muted fw-semibold mb-1">Pending / Tersedia</div>
                        <div class="h5 fw-bold mb-1 text-success">Rp{{ number_format($summary['available_commission_amount'] ?? 0, 0, ',', '.') }}</div>
                        <div class="small text-muted">Pending {{ $settings->clearance_hours }}j: Rp{{ number_format($summary['pending_commission_amount'], 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body p-3">
                        <div class="small text-muted fw-semibold mb-1">Reversal &amp; Defisit</div>
                        <div class="h5 fw-bold mb-1 {{ ($summary['deficit_remaining_total'] ?? 0) > 0 ? 'text-danger' : '' }}">
                            Rp{{ number_format($summary['reversed_commission_amount'] ?? 0, 0, ',', '.') }}
                        </div>
                        <div class="small text-muted">
                            Sisa defisit: Rp{{ number_format($summary['deficit_remaining_total'] ?? 0, 0, ',', '.') }}
                            · Offset: Rp{{ number_format($summary['deficit_offset_total'] ?? 0, 0, ',', '.') }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body p-3">
                        <div class="small text-muted fw-semibold mb-1">Pencairan (Pending / Disetujui)</div>
                        <div class="h5 fw-bold mb-1 text-success">Rp{{ number_format($summary['approved_payouts_amount'], 0, ',', '.') }}</div>
                        <div class="small text-muted">
                            Menunggu ({{ number_format($summary['pending_payouts_count'], 0, ',', '.') }}): Rp{{ number_format($summary['pending_payouts_amount'], 0, ',', '.') }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ================= KASUS HOLD & REVIEW DEFISIT AFFILIATE ================= --}}
        @if (isset($heldAffiliates) && $heldAffiliates->isNotEmpty())
            <div class="card border-warning shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h6 class="mb-0 fw-bold text-warning-emphasis">Affiliate Ditahan (Hold &amp; Review Defisit Pasca-Pencairan)</h6>
                            <span class="text-muted small">Penarikan baru ditahan otomatis hingga admin meninjau bukti transaksi dan membuka kembali pencairan. Pembukaan hold tidak menghapus defisit.</span>
                        </div>
                        <span class="badge bg-warning text-dark px-3 py-2">{{ $heldAffiliates->count() }} akun ditahan</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr class="small text-muted">
                                    <th>Affiliate</th>
                                    <th>Waktu &amp; Alasan Hold</th>
                                    <th>Transaksi Sumber Defisit</th>
                                    <th class="text-end">Defisit / Offset / Sisa</th>
                                    <th class="text-end">Saldo Tersedia</th>
                                    <th style="min-width:270px;">Tindakan Admin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($heldAffiliates as $hAff)
                                    @php
                                        $hBal = $balanceMap[$hAff->id] ?? [
                                            'deficit_recorded_total' => 0,
                                            'deficit_offset_total' => 0,
                                            'deficit_remaining' => 0,
                                            'available_balance' => 0,
                                        ];
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-bold font-monospace">{{ $hAff->referral_code }}</div>
                                            <div class="small text-muted">{{ $hAff->customer?->name ?? '-' }}</div>
                                        </td>
                                        <td class="small">
                                            <div class="fw-semibold">{{ $hAff->payout_held_at?->format('d/m/Y H:i') ?? '-' }}</div>
                                            <div class="text-muted">{{ $hAff->payout_hold_reason ?? '-' }}</div>
                                        </td>
                                        <td class="small">
                                            @forelse ($hAff->deficitAdjustments as $adj)
                                                <div class="mb-1">
                                                    <span class="font-monospace fw-semibold">{{ $adj->transaction?->reference ?? '-' }}</span>
                                                    — <span class="text-danger">Rp{{ number_format($adj->deficit_amount, 0, ',', '.') }}</span>
                                                    <span class="text-muted">({{ $adj->created_at?->format('d/m H:i') }})</span>
                                                </div>
                                            @empty
                                                <span class="text-muted">-</span>
                                            @endforelse
                                        </td>
                                        <td class="text-end small text-nowrap">
                                            <div>Tercatat: <strong>Rp{{ number_format($hBal['deficit_recorded_total'], 0, ',', '.') }}</strong></div>
                                            <div class="text-primary">Offset: Rp{{ number_format($hBal['deficit_offset_total'], 0, ',', '.') }}</div>
                                            <div class="{{ $hBal['deficit_remaining'] > 0 ? 'text-danger fw-bold' : 'text-success fw-bold' }}">
                                                Sisa: Rp{{ number_format($hBal['deficit_remaining'], 0, ',', '.') }}
                                            </div>
                                        </td>
                                        <td class="text-end fw-bold text-nowrap">Rp{{ number_format($hBal['available_balance'], 0, ',', '.') }}</td>
                                        <td>
                                            <form method="POST" action="{{ route('affiliates.resolve-hold', $hAff) }}" class="d-flex flex-column gap-1">
                                                @csrf
                                                <input type="text" name="resolution_note" class="form-control form-control-sm"
                                                       placeholder="Catatan hasil tinjauan admin (wajib)" minlength="5" required>
                                                <button type="submit" class="btn btn-success btn-sm text-nowrap">
                                                    Selesaikan &amp; Buka Pencairan
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        {{-- ================= 1. PENGATURAN KOMISI & KEBIJAKAN ================= --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h6 class="mb-0 fw-bold">Pengaturan Komisi &amp; Kebijakan Affiliate</h6>
                        <span class="text-muted small">Berlaku global untuk seluruh affiliate dan transaksi referral baru</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('affiliates.settings.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="row g-3 align-items-end">
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="commission_percent" class="form-label small fw-semibold text-muted mb-1">Komisi (%)</label>
                            <input id="commission_percent" type="number" step="0.01" min="0" max="100" name="commission_percent"
                                   class="form-control" value="{{ $settings->commission_percent }}" required>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="min_margin_rupiah" class="form-label small fw-semibold text-muted mb-1">Min. Margin (Rp)</label>
                            <input id="min_margin_rupiah" type="number" min="0" name="min_margin_rupiah"
                                   class="form-control" value="{{ $settings->min_margin_rupiah }}" required>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="clearance_hours" class="form-label small fw-semibold text-muted mb-1">Clearance (Jam)</label>
                            <input id="clearance_hours" type="number" min="0" max="720" name="clearance_hours"
                                   class="form-control" value="{{ $settings->clearance_hours }}" required>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="min_withdrawal_rupiah" class="form-label small fw-semibold text-muted mb-1">Min. Withdraw (Rp)</label>
                            <input id="min_withdrawal_rupiah" type="number" min="1000" name="min_withdrawal_rupiah"
                                   class="form-control" value="{{ $settings->min_withdrawal_rupiah }}" required>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="attribution_days" class="form-label small fw-semibold text-muted mb-1">Atribusi (Hari)</label>
                            <input id="attribution_days" type="number" min="1" max="365" name="attribution_days"
                                   class="form-control" value="{{ $settings->attribution_days }}" required>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 d-flex flex-column gap-2">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="aff_enabled" name="is_enabled" value="1" @checked($settings->is_enabled)>
                                <label class="form-check-label small fw-semibold" for="aff_enabled">Program Aktif</label>
                            </div>
                            <button type="submit" class="btn btn-ios-pink-shadow btn-sm w-100" style="border-radius:10px;">
                                <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- ================= 2. DAFTAR AFFILIATE ================= --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-3">
                    <div>
                        <h6 class="mb-0 fw-bold">Daftar Affiliate</h6>
                        <span class="text-muted small">Pantau performa klik, jumlah referral, saldo komisi, dan status keanggotaan</span>
                    </div>
                    <form method="GET" action="{{ route('affiliates.index') }}" class="d-flex flex-wrap gap-2">
                        <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm"
                               style="min-width:210px;" placeholder="Cari kode / nama / email...">
                        <select name="status" class="form-select form-select-sm" style="width:145px;">
                            <option value="">Semua Status</option>
                            <option value="active" @selected($statusFilter === 'active')>Active</option>
                            <option value="suspended" @selected($statusFilter === 'suspended')>Suspended</option>
                            <option value="disabled" @selected($statusFilter === 'disabled')>Disabled</option>
                        </select>
                        <button type="submit" class="btn btn-ios-secondary btn-sm px-3" style="border-radius:8px;">
                            <i class="fa-solid fa-filter me-1"></i> Filter
                        </button>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr class="small text-muted">
                                <th>Kode</th>
                                <th>Pelanggan</th>
                                <th class="text-center">Status</th>
                                <th class="text-end">Klik</th>
                                <th class="text-end">Referral</th>
                                <th class="text-end">Pending</th>
                                <th class="text-end">Tersedia</th>
                                <th class="text-end">Defisit / Offset</th>
                                <th style="min-width:300px;">Kelola Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($affiliates as $aff)
                                @php $bal = $balanceMap[$aff->id] ?? ['pending_clearance' => 0, 'available_balance' => 0, 'deficit_remaining' => 0, 'deficit_offset_total' => 0]; @endphp
                                <tr>
                                    <td class="fw-bold font-monospace text-nowrap">{{ $aff->referral_code }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $aff->customer?->name ?? '-' }}</div>
                                        <div class="small text-muted">{{ $aff->customer?->email ?? '-' }}</div>
                                    </td>
                                    <td class="text-center">
                                        @php
                                            $badgeClass = $aff->status === 'active'
                                                ? 'bg-success'
                                                : ($aff->status === 'suspended' ? 'bg-warning text-dark' : 'bg-danger');
                                        @endphp
                                        <span class="badge {{ $badgeClass }} text-uppercase" style="font-size:.7rem;">{{ $aff->status }}</span>
                                        @if ($aff->isPayoutHeld())
                                            <span class="badge bg-warning text-dark d-block mt-1" style="font-size:.65rem;">HOLD PAYOUT</span>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">{{ number_format($aff->clicks_count, 0, ',', '.') }}</td>
                                    <td class="text-end text-nowrap">{{ number_format($aff->referred_customers_count, 0, ',', '.') }}</td>
                                    <td class="text-end text-nowrap">Rp{{ number_format($bal['pending_clearance'], 0, ',', '.') }}</td>
                                    <td class="text-end fw-bold text-nowrap">Rp{{ number_format($bal['available_balance'], 0, ',', '.') }}</td>
                                    <td class="text-end small text-nowrap">
                                        @if (($bal['deficit_remaining'] ?? 0) > 0 || ($bal['deficit_offset_total'] ?? 0) > 0)
                                            <div class="{{ ($bal['deficit_remaining'] ?? 0) > 0 ? 'text-danger fw-semibold' : 'text-success' }}">
                                                Sisa: Rp{{ number_format($bal['deficit_remaining'] ?? 0, 0, ',', '.') }}
                                            </div>
                                            <div class="text-muted">Offset: Rp{{ number_format($bal['deficit_offset_total'] ?? 0, 0, ',', '.') }}</div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('affiliates.status', $aff) }}" class="d-flex flex-wrap gap-1 align-items-center">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" class="form-select form-select-sm" style="width:108px;">
                                                <option value="active" @selected($aff->status === 'active')>active</option>
                                                <option value="suspended" @selected($aff->status === 'suspended')>suspended</option>
                                                <option value="disabled" @selected($aff->status === 'disabled')>disabled</option>
                                            </select>
                                            <input type="text" name="reason" class="form-control form-control-sm"
                                                   placeholder="Alasan (opsional)" value="{{ $aff->disabled_reason }}" style="width:130px;">
                                            <button type="submit" class="btn btn-outline-primary btn-sm px-2">Simpan</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">Belum ada affiliate terdaftar.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($affiliates->hasPages())
                    <div class="mt-3">
                        {{ $affiliates->links() }}
                    </div>
                @endif
            </div>
        </div>

        {{-- ================= 3. PENGAJUAN PENARIKAN KOMISI ================= --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-body p-4">
                <div class="mb-3">
                    <h6 class="mb-0 fw-bold">Pengajuan Penarikan Komisi</h6>
                    <span class="text-muted small">Verifikasi transfer manual dan persetujuan pencairan saldo komisi affiliate</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr class="small text-muted">
                                <th>Referensi</th>
                                <th>Affiliate</th>
                                <th>Rekening Tujuan</th>
                                <th class="text-end">Nominal</th>
                                <th class="text-center">Status</th>
                                <th style="min-width:260px;">Proses Admin</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payouts as $p)
                                <tr>
                                    <td class="fw-bold font-monospace text-nowrap">{{ $p->reference }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $p->affiliate?->referral_code }}</div>
                                        <div class="small text-muted">{{ $p->affiliate?->customer?->name ?? '-' }}</div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ $p->payout_channel }} — {{ $p->payout_account_number }}</div>
                                        <div class="small text-muted">a.n. {{ $p->payout_account_name }}</div>
                                    </td>
                                    <td class="text-end fw-bold text-nowrap">Rp{{ number_format($p->amount, 0, ',', '.') }}</td>
                                    <td class="text-center">
                                        @php
                                            $payoutBadge = $p->status === 'approved'
                                                ? 'bg-success'
                                                : ($p->status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark');
                                        @endphp
                                        <span class="badge {{ $payoutBadge }} text-uppercase" style="font-size:.7rem;">{{ $p->status }}</span>
                                    </td>
                                    <td>
                                        @if ($p->status === 'pending')
                                            <div class="d-flex flex-column gap-1">
                                                <form method="POST" action="{{ route('affiliates.payouts.approve', $p) }}" class="d-flex gap-1">
                                                    @csrf
                                                    <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="No. Ref Transfer" required>
                                                    <input type="text" name="admin_note" class="form-control form-control-sm" placeholder="Catatan">
                                                    <button type="submit" class="btn btn-success btn-sm text-nowrap">Setujui</button>
                                                </form>
                                                <form method="POST" action="{{ route('affiliates.payouts.reject', $p) }}" class="d-flex gap-1">
                                                    @csrf
                                                    <input type="text" name="admin_note" class="form-control form-control-sm" placeholder="Alasan penolakan" required>
                                                    <button type="submit" class="btn btn-danger btn-sm text-nowrap">Tolak</button>
                                                </form>
                                            </div>
                                        @else
                                            <div class="small text-muted">
                                                Ref: <span class="fw-semibold text-body">{{ $p->payment_reference ?: '-' }}</span><br>
                                                {{ $p->admin_note ?: '-' }} ({{ $p->processor?->name ?? '-' }})
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">Belum ada pengajuan penarikan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= 4. LEDGER KOMISI & AUDIT TRAIL ================= --}}
        <div class="row g-4 align-items-stretch">
            <div class="col-xl-7">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="mb-3">
                            <h6 class="mb-0 fw-bold">Ledger Komisi Terbaru (Immutable)</h6>
                            <span class="text-muted small">Catatan komisi dan reversal dari transaksi referral yang selesai</span>
                        </div>
                        <div class="table-responsive flex-grow-1">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr class="small text-muted">
                                        <th>Tanggal</th>
                                        <th>Affiliate</th>
                                        <th>Transaksi</th>
                                        <th class="text-end">Margin</th>
                                        <th class="text-end">Komisi</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($commissions as $c)
                                        <tr>
                                            <td class="small text-nowrap text-muted">{{ $c->created_at?->format('d/m H:i') }}</td>
                                            <td class="font-monospace small fw-semibold">{{ $c->affiliate?->referral_code }}</td>
                                            <td class="font-monospace small">{{ $c->transaction?->reference }}</td>
                                            <td class="text-end small text-nowrap">Rp{{ number_format($c->margin_snapshot, 0, ',', '.') }}</td>
                                            <td class="text-end small fw-bold text-nowrap {{ $c->amount >= 0 ? 'text-success' : 'text-danger' }}">
                                                {{ $c->amount >= 0 ? '+' : '' }}Rp{{ number_format($c->amount, 0, ',', '.') }}
                                            </td>
                                            <td><span class="badge bg-light text-dark border small">{{ $c->entry_type }} / {{ $c->status }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">Belum ada komisi.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="mb-3">
                            <h6 class="mb-0 fw-bold">Audit Trail Affiliate</h6>
                            <span class="text-muted small">Riwayat perubahan kebijakan, status, dan aktivitas sistem affiliate</span>
                        </div>
                        <div class="table-responsive flex-grow-1">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr class="small text-muted">
                                        <th style="width:76px;">Waktu</th>
                                        <th>Aksi</th>
                                        <th>Deskripsi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($auditLogs as $log)
                                        <tr>
                                            <td class="small text-nowrap text-muted">{{ $log->created_at?->format('d/m H:i') }}</td>
                                            <td><code class="small">{{ $log->action }}</code></td>
                                            <td class="small">{{ $log->description }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center text-muted py-4">Belum ada log.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
