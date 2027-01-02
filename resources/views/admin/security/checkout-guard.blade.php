@section('title', 'Checkout Velocity Guard')
<x-app-layout>

    @include('produksi.partials.stage-page-styles')
    @include('produksi.partials.stage-modal-styles')

    <div class="container-fluid">
        {{-- Breadcrumb --}}
        <nav aria-label="breadcrumb" class="mb-2">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none">Dashboard</a></li>
                <li class="breadcrumb-item text-muted">Keamanan</li>
                <li class="breadcrumb-item active" aria-current="page">Checkout Velocity Guard</li>
            </ol>
        </nav>

        {{-- Header Box (100% konsisten tema admin ALIGO) --}}
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Checkout Velocity Guard</h5>
                <span class="text-muted small">
                    Monitoring real-time Redis (read-only) &amp; histori pembatasan checkout untuk melindungi pelanggan asli dari false positive
                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                <a href="{{ route('security.checkout-guard.index', request()->query()) }}"
                   class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </a>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success border-0 shadow-sm mb-3" role="alert">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
            </div>
        @endif

        {{-- Indikator Lonjakan Pembatasan (Informasional — tanpa auto-block/whitelist/ubah limit) --}}
        <div class="alert alert-{{ $spikeAlert['severity'] }} border-0 shadow-sm d-flex align-items-start gap-2 mb-4" role="status">
            <i class="fa-solid {{ $spikeAlert['is_spike'] ? 'fa-triangle-exclamation' : 'fa-shield-halved' }} mt-1"></i>
            <div class="small">
                <div class="fw-bold mb-1">
                    {{ $spikeAlert['is_spike'] ? 'Peringatan Lonjakan Pembatasan Checkout' : 'Status Pembatasan Checkout Normal' }}
                </div>
                <div>{{ $spikeAlert['message'] }}</div>
            </div>
        </div>

        {{-- PANEL 1: STATUS REAL-TIME REDIS (READ-ONLY, TERPISAH DARI HISTORI DB) --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-header bg-white border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 px-4" style="border-radius:12px 12px 0 0;">
                <div>
                    <h6 class="mb-0 fw-bold">
                        <i class="fa-solid fa-bolt text-pink-brand me-2"></i>Counter Real-Time Redis (Read-Only)
                    </h6>
                    <span class="text-muted small">Mekanisme utama pembatasan kecepatan checkout — dashboard tidak mengubah, mereset, atau memanipulasi counter Redis</span>
                </div>
                <span class="stage-pill {{ $redisRealtime['enabled'] ? 'available' : 'empty' }}">
                    {{ $redisRealtime['enabled'] ? 'Guard Aktif' : 'Guard Nonaktif' }}
                </span>
            </div>
            <div class="card-body px-4 py-3">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light h-100">
                            <div class="text-muted small">Limit per IP</div>
                            <div class="fw-bold fs-5">{{ $redisRealtime['ip_max'] }} <small class="text-muted fw-normal">/ {{ (int) ($redisRealtime['ttl_seconds'] / 60) }} mnt</small></div>
                            <div class="text-muted" style="font-size:11px;">Key aktif Redis: {{ $redisRealtime['active_keys_count'] !== null ? $redisRealtime['ip_keys'] : '-' }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light h-100">
                            <div class="text-muted small">Limit per Perangkat</div>
                            <div class="fw-bold fs-5">{{ $redisRealtime['device_max'] }} <small class="text-muted fw-normal">/ {{ (int) ($redisRealtime['ttl_seconds'] / 60) }} mnt</small></div>
                            <div class="text-muted" style="font-size:11px;">Key aktif Redis: {{ $redisRealtime['active_keys_count'] !== null ? $redisRealtime['device_keys'] : '-' }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light h-100">
                            <div class="text-muted small">Limit Target + IP</div>
                            <div class="fw-bold fs-5">{{ $redisRealtime['target_ip_max'] }} <small class="text-muted fw-normal">/ {{ (int) ($redisRealtime['ttl_seconds'] / 60) }} mnt</small></div>
                            <div class="text-muted" style="font-size:11px;">Key aktif Redis: {{ $redisRealtime['active_keys_count'] !== null ? $redisRealtime['target_ip_keys'] : '-' }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light h-100">
                            <div class="text-muted small">Total Counter Aktif</div>
                            <div class="fw-bold fs-5">
                                {{ $redisRealtime['active_keys_count'] !== null ? number_format($redisRealtime['active_keys_count'], 0, ',', '.') : 'N/A' }}
                            </div>
                            <div class="text-muted" style="font-size:11px;">Driver: {{ strtoupper($redisRealtime['cache_driver']) }} &middot; TTL {{ $redisRealtime['ttl_seconds'] }} dtk</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- FILTER HISTORI DATABASE --}}
        <div class="accordion border-0 mb-4" id="accordionFilter">
            <div class="accordion-item border-0 shadow-sm" style="border-radius:12px; overflow:hidden;">
                <h2 class="accordion-header">
                    <button class="accordion-button bg-white fw-bold px-4" type="button" data-bs-toggle="collapse"
                        data-bs-target="#collapseFilter" aria-expanded="true" style="color:#ec008c !important;">
                        <i class="fa-solid fa-filter me-2"></i> Filter Histori Database
                    </button>
                </h2>
                <div id="collapseFilter" class="accordion-collapse collapse show" data-bs-parent="#accordionFilter">
                    <div class="accordion-body bg-white pt-2 px-4">
                        <form method="GET" action="{{ route('security.checkout-guard.index') }}" class="row g-3 align-items-end">
                            <div class="col-6 col-md-3">
                                <label for="filterPeriod" class="form-label small fw-bold text-secondary">Periode</label>
                                <select id="filterPeriod" name="period" class="form-select ios-input">
                                    <option value="24h" @selected($period === '24h')>24 Jam Terakhir</option>
                                    <option value="7d" @selected($period === '7d')>7 Hari Terakhir</option>
                                    <option value="30d" @selected($period === '30d')>30 Hari Terakhir</option>
                                    <option value="all" @selected($period === 'all')>Semua Histori</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label for="filterLimiter" class="form-label small fw-bold text-secondary">Alasan Pembatasan</label>
                                <select id="filterLimiter" name="limiter" class="form-select ios-input">
                                    <option value="all" @selected($limiter === 'all')>- Semua Alasan -</option>
                                    <option value="ip" @selected($limiter === 'ip')>Batas per IP</option>
                                    <option value="device" @selected($limiter === 'device')>Batas per Perangkat</option>
                                    <option value="target_ip" @selected($limiter === 'target_ip')>Batas Target + IP</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label for="filterType" class="form-label small fw-bold text-secondary">Tipe Kejadian</label>
                                <select id="filterType" name="event_type" class="form-select ios-input">
                                    <option value="all" @selected($eventType === 'all')>- Semua Tipe -</option>
                                    <option value="blocked" @selected($eventType === 'blocked')>Dibatasi (429)</option>
                                    <option value="allowed" @selected($eventType === 'allowed')>Checkout Berhasil</option>
                                    <option value="idempotent_replay" @selected($eventType === 'idempotent_replay')>Retry Idempotent</option>
                                    <option value="checkout_failed" @selected($eventType === 'checkout_failed')>Checkout Gagal</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" value="1" id="filterFpOnly" name="fp_only" @checked($fpOnly)>
                                    <label class="form-check-label small" for="filterFpOnly">Hanya Indikasi False Positive</label>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-ios-pink-shadow px-3 flex-fill" style="border-radius:10px;">
                                        Terapkan
                                    </button>
                                    <a href="{{ route('security.checkout-guard.index') }}" class="btn btn-ios-secondary px-3" style="border-radius:10px;">
                                        Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- KPI CARDS (HISTORI PERMANEN DATABASE) --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body">
                        <div class="text-muted small">Total Checkout Tercatat</div>
                        <div class="fw-bold fs-4 text-primary">{{ number_format($summary['total_events'], 0, ',', '.') }}</div>
                        <div class="text-muted" style="font-size:11px;">
                            Sukses: {{ number_format($summary['total_allowed'], 0, ',', '.') }} &middot;
                            Replay: {{ number_format($summary['total_replay'], 0, ',', '.') }} &middot;
                            Gagal: {{ number_format($summary['total_failed'], 0, ',', '.') }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body">
                        <div class="text-muted small">Request Dibatasi (429)</div>
                        <div class="fw-bold fs-4 text-danger">{{ number_format($summary['total_blocked'], 0, ',', '.') }}</div>
                        <div class="text-muted" style="font-size:11px;">
                            IP: {{ $reasonBreakdown['ip'] }} &middot;
                            Device: {{ $reasonBreakdown['device'] }} &middot;
                            Target+IP: {{ $reasonBreakdown['target_ip'] }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body">
                        <div class="text-muted small">IP / Device Unik Terdampak</div>
                        <div class="fw-bold fs-4 text-dark">
                            {{ number_format($summary['unique_blocked_ips'], 0, ',', '.') }}
                            <span class="text-muted fs-6 fw-normal">/ {{ number_format($summary['unique_blocked_devices'], 0, ',', '.') }}</span>
                        </div>
                        <div class="text-muted" style="font-size:11px;">Identifier ter-pseudonim (tanpa token mentah)</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-body">
                        <div class="text-muted small">Indikasi False Positive</div>
                        <div class="fw-bold fs-4 text-warning">{{ number_format($summary['suspected_fp_count'], 0, ',', '.') }}</div>
                        <div class="text-muted" style="font-size:11px;">IP bersama / multi-target / gagal berulang</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- GRAFIK AKTIVITAS & BREAKDOWN ALASAN --}}
        <div class="row g-3 mb-4">
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-header bg-white border-bottom py-3 px-4" style="border-radius:12px 12px 0 0;">
                        <h6 class="mb-0 fw-bold">Aktivitas Checkout Guard — {{ $chartSeries['granularity'] }}</h6>
                    </div>
                    <div class="card-body px-3 py-3">
                        <div id="checkoutGuardChart" style="min-height: 260px;"></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                    <div class="card-header bg-white border-bottom py-3 px-4" style="border-radius:12px 12px 0 0;">
                        <h6 class="mb-0 fw-bold">Alasan Pembatasan</h6>
                    </div>
                    <div class="card-body px-4 py-3">
                        @php
                            $blockedDenom = max(1, (int) $summary['total_blocked']);
                            $reasons = [
                                ['label' => 'Batas per IP', 'key' => 'ip', 'count' => $reasonBreakdown['ip'], 'color' => '#ec008c'],
                                ['label' => 'Batas per Perangkat', 'key' => 'device', 'count' => $reasonBreakdown['device'], 'color' => '#0d6efd'],
                                ['label' => 'Batas Target + IP', 'key' => 'target_ip', 'count' => $reasonBreakdown['target_ip'], 'color' => '#fd7e14'],
                            ];
                        @endphp
                        @foreach ($reasons as $r)
                            @php $pct = $summary['total_blocked'] > 0 ? round(($r['count'] / $blockedDenom) * 100, 1) : 0; @endphp
                            <div class="mb-3">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-semibold">{{ $r['label'] }}</span>
                                    <span>{{ number_format($r['count'], 0, ',', '.') }} ({{ $pct }}%)</span>
                                </div>
                                <div class="progress" style="height: 8px; border-radius: 999px;">
                                    <div class="progress-bar" role="progressbar" style="width: {{ $pct }}%; background-color: {{ $r['color'] }};" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </div>
                        @endforeach

                        <hr class="my-3">
                        <div class="small text-muted">
                            <strong>Catatan Privasi:</strong> Seluruh alamat IP, perangkat, dan target disimpan dalam bentuk masked/pseudonim HMAC-SHA256 (16 karakter). Tidak ada token mentah, secret, atau PII pelanggan yang disimpan.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- RINGKASAN FALSE POSITIVE YANG DAPAT DITELUSURI --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2" style="border-radius:12px 12px 0 0;">
                <div>
                    <h6 class="mb-0 fw-bold">Ringkasan Indikasi False Positive (Dapat Ditelusuri)</h6>
                    <span class="text-muted small">Kejadian pembatasan pada IP/perangkat yang juga memiliki transaksi berhasil, multi-target, atau gagal validasi</span>
                </div>
                <span class="badge text-bg-warning">{{ $falsePositiveCases->count() }} temuan</span>
            </div>
            <div class="card-body p-0">
                @if ($falsePositiveCases->isEmpty())
                    <div class="text-center text-muted py-4 small">
                        Belum ada indikasi false positive tercatat pada periode ini.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Waktu</th>
                                    <th>Alasan</th>
                                    <th>IP (Masked / Hash)</th>
                                    <th>Device Hash</th>
                                    <th>Target (Masked)</th>
                                    <th>Catatan Tinjauan</th>
                                    @if ($canReview)
                                        <th class="text-center pe-3">Aksi</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($falsePositiveCases as $fp)
                                    <tr>
                                        <td class="ps-3 text-nowrap small">{{ $fp->occurred_at?->format('d/m/Y H:i:s') }}</td>
                                        <td><span class="stage-pill waiting">{{ $fp->limiterLabel() }}</span></td>
                                        <td class="small"><code>{{ $fp->ip_masked }}</code> <span class="text-muted">({{ $fp->ip_hash }})</span></td>
                                        <td class="small"><code>{{ $fp->device_hash ?? '-' }}</code></td>
                                        <td class="small">{{ $fp->target_masked ?? '-' }}</td>
                                        <td class="small">
                                            @if ($fp->false_positive_note)
                                                {{ $fp->false_positive_note }}
                                                <div class="text-muted" style="font-size:11px;">oleh {{ $fp->reviewer?->name ?? 'Admin' }}</div>
                                            @else
                                                <span class="text-muted">Belum ditinjau</span>
                                            @endif
                                        </td>
                                        @if ($canReview)
                                            <td class="text-center pe-3">
                                                <button type="button" class="btn btn-sm btn-ios-secondary"
                                                    data-action="open-review-modal"
                                                    data-id="{{ $fp->id }}"
                                                    data-url="{{ route('security.checkout-guard.review', $fp) }}"
                                                    data-ip="{{ $fp->ip_masked }}"
                                                    data-limiter="{{ $fp->limiterLabel() }}"
                                                    data-suspected="{{ $fp->false_positive_suspected ? '1' : '0' }}"
                                                    data-note="{{ $fp->false_positive_note ?? '' }}">
                                                    Tinjau
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- RIWAYAT KEJADIAN (DESKTOP TABLE + MOBILE CARDS + PAGINATION) --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2" style="border-radius:12px 12px 0 0;">
                <h6 class="mb-0 fw-bold">Riwayat Kejadian Checkout Guard</h6>
                <span class="text-muted small">Menampilkan {{ $events->firstItem() ?? 0 }}–{{ $events->lastItem() ?? 0 }} dari {{ number_format($events->total(), 0, ',', '.') }} kejadian</span>
            </div>

            {{-- Desktop Table --}}
            <div class="card-body p-0 d-none d-md-block">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 stage-table">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Waktu</th>
                                <th>Tipe</th>
                                <th>Alasan</th>
                                <th>IP (Masked)</th>
                                <th>Device Pseudonim</th>
                                <th>Target (Masked)</th>
                                <th class="text-center">Retry-After</th>
                                <th class="text-center">False Positive</th>
                                @if ($canReview)
                                    <th class="text-center pe-3">Tinjau</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($events as $ev)
                                @php
                                    $pillClass = match ($ev->event_type) {
                                        'allowed' => 'available',
                                        'blocked' => 'failed',
                                        'idempotent_replay' => 'processing',
                                        default => 'waiting',
                                    };
                                @endphp
                                <tr>
                                    <td class="ps-3 text-nowrap small">{{ $ev->occurred_at?->format('d/m/Y H:i:s') }}</td>
                                    <td><span class="stage-pill {{ $pillClass }}">{{ $ev->eventLabel() }}</span></td>
                                    <td class="small">{{ $ev->limiterLabel() }}</td>
                                    <td class="small">
                                        <code>{{ $ev->ip_masked }}</code>
                                        <div class="text-muted" style="font-size:10px;">#{{ $ev->ip_hash }}</div>
                                    </td>
                                    <td class="small"><code>{{ $ev->device_hash ?? '-' }}</code></td>
                                    <td class="small">{{ $ev->target_masked ?? '-' }}</td>
                                    <td class="text-center small">{{ $ev->retry_after > 0 ? $ev->retry_after . ' dtk' : '-' }}</td>
                                    <td class="text-center">
                                        @if ($ev->false_positive_suspected)
                                            <span class="badge text-bg-warning">Terindikasi</span>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                    @if ($canReview)
                                        <td class="text-center pe-3">
                                            <button type="button" class="icon-action text-primary" title="Catat Tinjauan"
                                                data-action="open-review-modal"
                                                data-id="{{ $ev->id }}"
                                                data-url="{{ route('security.checkout-guard.review', $ev) }}"
                                                data-ip="{{ $ev->ip_masked }}"
                                                data-limiter="{{ $ev->limiterLabel() }}"
                                                data-suspected="{{ $ev->false_positive_suspected ? '1' : '0' }}"
                                                data-note="{{ $ev->false_positive_note ?? '' }}">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canReview ? 9 : 8 }}" class="text-center text-muted py-5">
                                        Belum ada kejadian Checkout Guard tercatat pada periode ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Mobile Cards --}}
            <div class="card-body p-3 d-md-none">
                @forelse ($events as $ev)
                    @php
                        $pillClass = match ($ev->event_type) {
                            'allowed' => 'available',
                            'blocked' => 'failed',
                            'idempotent_replay' => 'processing',
                            default => 'waiting',
                        };
                    @endphp
                    <div class="card mobile-task-card mb-2">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                <span class="small fw-semibold">{{ $ev->occurred_at?->format('d/m/Y H:i') }}</span>
                                <span class="stage-pill {{ $pillClass }}">{{ $ev->eventLabel() }}</span>
                            </div>
                            <div class="mtc-row"><span class="mtc-key">Alasan</span><span class="mtc-val">{{ $ev->limiterLabel() }}</span></div>
                            <div class="mtc-row"><span class="mtc-key">IP</span><span class="mtc-val"><code>{{ $ev->ip_masked }}</code></span></div>
                            <div class="mtc-row"><span class="mtc-key">Device</span><span class="mtc-val"><code>{{ $ev->device_hash ?? '-' }}</code></span></div>
                            <div class="mtc-row"><span class="mtc-key">Target</span><span class="mtc-val">{{ $ev->target_masked ?? '-' }}</span></div>
                            @if ($canReview)
                                <div class="mtc-actions">
                                    <button type="button" class="btn btn-ios-secondary w-100"
                                        data-action="open-review-modal"
                                        data-id="{{ $ev->id }}"
                                        data-url="{{ route('security.checkout-guard.review', $ev) }}"
                                        data-ip="{{ $ev->ip_masked }}"
                                        data-limiter="{{ $ev->limiterLabel() }}"
                                        data-suspected="{{ $ev->false_positive_suspected ? '1' : '0' }}"
                                        data-note="{{ $ev->false_positive_note ?? '' }}">
                                        <i class="fa-solid fa-pen-to-square me-1"></i> Tinjau Kejadian
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-4 small">Belum ada kejadian Checkout Guard tercatat pada periode ini.</div>
                @endforelse
            </div>

            @if ($events->hasPages())
                <div class="card-footer bg-white border-top px-4 py-3">
                    {{ $events->links() }}
                </div>
            @endif
        </div>

        {{-- AUDIT LOG TINDAKAN ADMIN --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-header bg-white border-bottom py-3 px-4" style="border-radius:12px 12px 0 0;">
                <h6 class="mb-0 fw-bold">Audit Log Tindakan Admin (Checkout Guard)</h6>
            </div>
            <div class="card-body p-0">
                @if ($auditLogs->isEmpty())
                    <div class="text-center text-muted py-4 small">Belum ada tindakan admin tercatat.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Waktu</th>
                                    <th>Admin</th>
                                    <th>Aktivitas</th>
                                    <th class="pe-3">Deskripsi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($auditLogs as $log)
                                    <tr>
                                        <td class="ps-3 text-nowrap small">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                                        <td class="small fw-semibold">{{ $log->user?->name ?? 'System' }}</td>
                                        <td class="small"><code>{{ $log->activity }}</code></td>
                                        <td class="small pe-3">{{ $log->description }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- MODAL TINJAUAN FALSE POSITIVE (READ-ONLY ANNOTATION, TIDAK MENGUBAH REDIS) --}}
    @if ($canReview)
        <div class="modal fade modal-ios" id="guardReviewModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form id="guardReviewForm" method="POST">
                        @csrf
                        <div class="modal-header">
                            <h6 class="modal-title w-100 text-center">Tinjau Kejadian Checkout Guard</h6>
                            <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body">
                            <div class="form-card mb-3">
                                <div class="small text-muted">Kejadian <strong id="rvEventId">#-</strong> &middot; IP <code id="rvEventIp">-</code> &middot; <span id="rvEventLimiter">-</span></div>
                            </div>
                            <div class="form-card mb-3">
                                <label class="field-label" for="rvSuspected">Status Indikasi False Positive</label>
                                <select id="rvSuspected" name="false_positive_suspected" class="form-select">
                                    <option value="1">Ya — Terindikasi False Positive</option>
                                    <option value="0">Tidak — Pembatasan Valid</option>
                                </select>
                            </div>
                            <div class="form-card">
                                <label class="field-label" for="rvNote">Catatan Investigasi Admin</label>
                                <textarea id="rvNote" name="false_positive_note" rows="3" maxlength="255" class="form-control" placeholder="Contoh: IP Wi-Fi bersama kampus, pelanggan asli terkonfirmasi..."></textarea>
                            </div>
                            <div class="small text-muted mt-2">
                                <i class="fa-solid fa-circle-info me-1"></i>Tindakan ini hanya menyimpan anotasi investigasi &amp; audit log. Counter dan limit Redis tidak diubah.
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-ios-pink-shadow">Simpan Tinjauan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            (function () {
                const chartData = @json($chartSeries);
                const chartEl = document.getElementById('checkoutGuardChart');

                if (chartEl && typeof ApexCharts !== 'undefined') {
                    const chart = new ApexCharts(chartEl, {
                        chart: {
                            type: 'bar',
                            height: 260,
                            stacked: false,
                            toolbar: { show: false },
                            fontFamily: 'inherit',
                        },
                        series: [
                            { name: 'Checkout Berhasil', data: chartData.allowed || [] },
                            { name: 'Dibatasi (429)', data: chartData.blocked || [] },
                            { name: 'Retry Idempotent', data: chartData.replay || [] },
                        ],
                        colors: ['#198754', '#dc3545', '#0d6efd'],
                        xaxis: {
                            categories: chartData.labels || [],
                            labels: { rotate: -30, style: { fontSize: '11px' } },
                        },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true,
                            labels: {
                                formatter: function (val) {
                                    return Math.round(val);
                                }
                            }
                        },
                        plotOptions: {
                            bar: { borderRadius: 4, columnWidth: '55%' }
                        },
                        dataLabels: { enabled: false },
                        legend: { position: 'top', horizontalAlign: 'left' },
                        noData: { text: 'Belum ada data kejadian pada periode ini.' }
                    });
                    chart.render();
                }

                document.addEventListener('click', function (e) {
                    const btn = e.target.closest('[data-action="open-review-modal"]');
                    if (!btn) return;
                    const form = document.getElementById('guardReviewForm');
                    if (!form) return;

                    form.action = btn.dataset.url || '';
                    document.getElementById('rvEventId').textContent = '#' + (btn.dataset.id || '-');
                    document.getElementById('rvEventIp').textContent = btn.dataset.ip || '-';
                    document.getElementById('rvEventLimiter').textContent = btn.dataset.limiter || '-';
                    document.getElementById('rvSuspected').value = btn.dataset.suspected === '1' ? '1' : '0';
                    document.getElementById('rvNote').value = btn.dataset.note || '';

                    const modalEl = document.getElementById('guardReviewModal');
                    if (modalEl && typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                });
            })();
        </script>
    @endpush
</x-app-layout>
