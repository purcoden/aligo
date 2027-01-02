<x-app-layout>
    <div class="container-fluid">
        <div class="row">
            @if (($stats['can_view_transactions'] ?? false) || ($stats['can_view_customers'] ?? false))
                <div class="col-lg-12 col-xxl-3 eshop-cards-container">
                    <div class="row">
                        @if ($stats['can_view_transactions'] ?? false)
                            <div class="col-3 col-md-3 col-lg-3">
                                <div class="card">
                                    <span class="bg-pink h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                        <i class="ph ph-receipt f-s-24"></i>
                                    </span>
                                    <div class="card-body eshop-cards text-center">
                                        <span class="ripple-effect"></span>
                                        <div class="overflow-hidden">
                                            <h3 class="text-pink mb-0 font-weight-bold" style="color: #d63384 !important;">
                                                {{ number_format((int) $stats['total_transaksi'], 0, ',', '.') }}
                                            </h3>
                                            <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Transaksi</p>
                                            <a href="{{ route('transactions.index') }}" class="badge bg-light-pink text-pink">Lihat Semua</a>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-3 col-md-3 col-lg-3">
                                <div class="card">
                                    <span class="bg-blue h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                        <i class="ph-duotone ph-currency-circle-dollar f-s-24"></i>
                                    </span>
                                    <div class="card-body eshop-cards text-center">
                                        <span class="ripple-effect"></span>
                                        <h3 class="text-blue mb-0 font-weight-bold" style="color: #0d6efd !important;">
                                            Rp{{ number_format((int) $stats['total_pendapatan'], 0, ',', '.') }}
                                        </h3>
                                        <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Pendapatan</p>
                                        @if (($stats['order_manual_admin'] ?? 0) > 0)
                                            <small class="d-block text-muted mb-2">Di luar {{ $stats['order_manual_admin'] }} order manual admin (Rp{{ number_format((int) $stats['nilai_manual_admin'], 0, ',', '.') }})</small>
                                        @endif
                                        <a href="{{ route('transactions.index') }}" class="badge bg-light-blue text-blue">Lihat Semua</a>
                                    </div>
                                </div>
                            </div>

                            <div class="col-3 col-md-3 col-lg-3">
                                <div class="card">
                                    <span class="bg-orange h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                        <i class="ph-duotone ph-clock-countdown f-s-24"></i>
                                    </span>
                                    <div class="card-body eshop-cards text-center">
                                        <span class="ripple-effect"></span>
                                        <h3 class="text-orange mb-0 font-weight-bold" style="color: #fd7e14 !important;">
                                            {{ number_format((int) $stats['perlu_verifikasi'], 0, ',', '.') }}
                                        </h3>
                                        <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Perlu Verifikasi</p>
                                        <a href="{{ route('transactions.index') }}" class="badge bg-light-orange text-orange">Lihat Semua</a>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if ($stats['can_view_customers'] ?? false)
                            <div class="col-3 col-md-3 col-lg-3">
                                <div class="card">
                                    <span class="bg-green h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                        <i class="ph ph-users-four f-s-24"></i>
                                    </span>
                                    <div class="card-body eshop-cards text-center">
                                        <span class="ripple-effect"></span>
                                        <h3 class="text-green mb-0 font-weight-bold" style="color: #198754 !important;">
                                            {{ number_format((int) $stats['total_customer'], 0, ',', '.') }}
                                        </h3>
                                        <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Customer</p>
                                        <a href="{{ route('customers.index') }}" class="badge bg-light-green text-green">Lihat Semua</a>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- ANTREAN KEPUTUSAN HARGA SELLER (< Rp50 NET PROFIT) --}}
            @if (($stats['can_view_transactions'] ?? false) && isset($priceDecisionQueue) && $priceDecisionQueue->isNotEmpty())
                <div class="col-12 mb-3">
                    <div class="card border-danger shadow-sm">
                        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="mb-0 text-white">
                                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                                Antrean Keputusan Harga Seller ({{ $priceDecisionQueue->count() }} Transaksi)
                            </h5>
                            <a href="{{ route('transactions.index') }}" class="btn btn-sm btn-light fw-semibold">
                                Buka Manajemen Transaksi
                            </a>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Order / Pelanggan</th>
                                            <th>Produk &amp; SKU</th>
                                            <th class="text-end">Harga Jual</th>
                                            <th class="text-end">Modal Lama → Aktual</th>
                                            <th class="text-end">Biaya Gateway &amp; Lain</th>
                                            <th class="text-end">Profit Bersih</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($priceDecisionQueue as $pq)
                                            @php
                                                $pd = $pq->priceDecisionSummary() ?? [];
                                                $netProfit = (int) ($pd['net_profit'] ?? 0);
                                                $totalFees = (int) ($pd['gateway_fee'] ?? 0) + (int) ($pd['other_variable_costs'] ?? 0);
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="fw-bold text-primary">{{ $pq->reference }}</div>
                                                    <small class="text-muted">{{ $pq->buyer_name }}</small>
                                                </td>
                                                <td>
                                                    <div>{{ \App\Support\ServiceLabel::clean($pq->service_name) }}</div>
                                                    <small class="text-muted font-monospace">{{ $pq->service_code }}</small>
                                                </td>
                                                <td class="text-end fw-semibold">Rp{{ number_format((int) $pq->sell_price, 0, ',', '.') }}</td>
                                                <td class="text-end">
                                                    <span class="text-muted">Rp{{ number_format((int) ($pd['original_cost_price'] ?? $pq->cost_price), 0, ',', '.') }}</span>
                                                    → <strong>Rp{{ number_format((int) ($pd['actual_cost_price'] ?? $pq->cost_price), 0, ',', '.') }}</strong>
                                                </td>
                                                <td class="text-end">Rp{{ number_format($totalFees, 0, ',', '.') }}</td>
                                                <td class="text-end">
                                                    @if ($netProfit < 0)
                                                        <span class="badge bg-danger">RUGI -Rp{{ number_format(abs($netProfit), 0, ',', '.') }}</span>
                                                    @elseif ($netProfit === 0)
                                                        <span class="badge bg-danger">Rp0</span>
                                                    @else
                                                        <span class="badge bg-warning text-dark">Rp{{ number_format($netProfit, 0, ',', '.') }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-center">
                                                    <a href="{{ route('transactions.index', ['open' => $pq->id]) }}" class="btn btn-sm btn-danger fw-semibold">
                                                        Putuskan
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- ACTIVITY LOG (Tampil untuk semua user sesuai permintaan) --}}
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5>Aktivitas Terbaru</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="app-datatable-default overflow-auto">
                            <table id="example" class="display app-data-table default-data-table">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 10px !important;">No</th>
                                        <th class="text-center">Date</th>

                                        {{-- Header kolom hanya tampil untuk Administrator --}}
                                        @if (auth()->user()?->isAdministrator())
                                            <th class="text-center">Name</th>
                                            <th class="text-center">Email</th>
                                        @endif

                                        <th class="text-center">IP Address</th>
                                        <th class="text-center">Activity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($logs as $index => $log)
                                        <tr>
                                            <td class="text-center">{{ $index + 1 }}</td>
                                            {{-- data-order pakai timestamp mentah: teks "31/08/2026 16:24" kalau
                                                 diurutkan sebagai STRING oleh DataTables salah total (mis. "05/09"
                                                 dianggap lebih kecil dari "31/08" karena '0' < '3'), dan itu yang
                                                 sebelumnya membuat nomor "No" tampil melompat (52, 53, 54, ...)
                                                 begitu baris ditata ulang mengikuti urutan string yang keliru. --}}
                                            <td data-order="{{ $log->created_at->timestamp }}">{{ $log->created_at->format('d/m/Y H:i') }}</td>

                                            {{-- Data kolom hanya tampil untuk Administrator --}}
                                            @if (auth()->user()?->isAdministrator())
                                                <td>{{ $log->user->name ?? 'System' }}</td>
                                                <td>{{ $log->user->email ?? '-' }}</td>
                                            @endif

                                            <td>{{ $log->ip_address ?? '-' }}</td>
                                            <td>
                                                <span
                                                    class="badge {{ $log->activity == 'LOGIN' ? 'bg-light-blue text-blue' : 'bg-light-orange text-orange' }}">
                                                    {{ $log->activity }}
                                                </span>
                                                <small class="d-block text-secondary">{{ $log->description }}</small>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            document.addEventListener('DOMContentLoaded', function() {
                @if (session('success') || session('sweet_alert'))
                    setTimeout(function() {
                        let message = @json(session('success') ?? '');
                        @if (session('sweet_alert'))
                            const rawSweet = @json(session('sweet_alert'));
                            try {
                                const sweetData = typeof rawSweet === 'string' ? JSON.parse(rawSweet) : rawSweet;
                                if (sweetData && typeof sweetData === 'object') {
                                    message = sweetData.text || sweetData.title || message;
                                }
                            } catch (e) {}
                        @endif
                        if (message && typeof toastSuccess === 'function') {
                            toastSuccess(String(message));
                        }
                    }, 500);
                @endif
            });

            $(function() {
                $('#example').DataTable({
                    autoWidth: false,
                    // Data sudah datang terurut dari server (created_at desc).
                    // TIDAK diberi 'order' awal supaya DataTables tidak menata
                    // ulang baris saat render pertama — sebelumnya
                    // `order: [[1, 'desc']]` di sini justru memicu DataTables
                    // mengurutkan ulang kolom Date sebagai STRING (bukan
                    // tanggal), yang berantakan lintas bulan dan membuat
                    // nomor "No" pada kolom pertama (angka statis dari Blade)
                    // tidak lagi cocok dengan urutan baris yang tampil.
                    order: [],
                    columnDefs: [
                        { orderable: false, targets: 0 } // "No" cuma nomor urut tampilan, bukan data untuk diurutkan
                    ],
                    dom: 'Blfrtip',
                    buttons: ['copy', 'csv', 'excel', 'pdf', 'print']
                });
            });
        </script>
    @endpush
</x-app-layout>
