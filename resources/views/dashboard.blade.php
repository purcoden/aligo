<x-app-layout>
    <div class="container-fluid">
        <div class="row">
            <div class="col-lg-12 col-xxl-3 eshop-cards-container">
                <div class="row">
                    {{-- 
                        STATISTIK KAIN (SPK, Kain Keluar, Roll Kain)
                        Hanya tampil jika user punya akses 'view' pada modul 'kain'
                    --}}

                    <div class="col-3 col-md-3 col-lg-3">
                        <div class="card">
                            <span class="bg-pink h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                <i class="ph ph-currency-circle-dollar f-s-24"></i>
                            </span>
                            <div class="card-body eshop-cards text-center">
                                <span class="ripple-effect"></span>
                                <div class="overflow-hidden">
                                    <h3 class="text-pink mb-0 font-weight-bold" style="color: #d63384 !important;">
                                        10
                                    </h3>
                                    <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total SPK</p>
                                    <a href="#" class="badge bg-light-pink text-pink">View Report</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-3 col-md-3 col-lg-3">
                        <div class="card">
                            <span class="bg-blue h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                <i class="ph-duotone ph-arrow-fat-lines-right f-s-24"></i>
                            </span>
                            <div class="card-body eshop-cards text-center">
                                <span class="ripple-effect"></span>
                                <h3 class="text-blue mb-0 font-weight-bold" style="color: #0d6efd !important;">
                                    10
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Kain Keluar</p>
                                <a href="#" class="badge bg-light-blue text-blue">View Report</a>
                            </div>
                        </div>
                    </div>

                    <div class="col-3 col-md-3 col-lg-3">
                        <div class="card">
                            <span class="bg-orange h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                <i class="ph-duotone ph-scroll f-s-24"></i>
                            </span>
                            <div class="card-body eshop-cards text-center">
                                <span class="ripple-effect"></span>
                                <h3 class="text-orange mb-0 font-weight-bold" style="color: #fd7e14 !important;">
                                    10
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Roll Kain</p>
                                <a href="#" class="badge bg-light-orange text-orange">View
                                    Report</a>
                            </div>
                        </div>
                    </div>

                    <div class="col-3 col-md-3 col-lg-3">
                        <div class="card">
                            <span class="bg-green h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                                <i class="ph ph-users-four f-s-24"></i>
                            </span>
                            <div class="card-body eshop-cards text-center">
                                <span class="ripple-effect"></span>
                                <h3 class="text-green mb-0 font-weight-bold" style="color: #198754 !important;">
                                    10
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Customer</p>
                                <a href="#" class="badge bg-light-green text-green">View Report</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ACTIVITY LOG (Tampil untuk semua user sesuai permintaan) --}}
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5>Last Activity</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="app-datatable-default overflow-auto">
                            <table id="example" class="display app-data-table default-data-table">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 10px !important;">No</th>
                                        <th class="text-center">Date</th>

                                        {{-- Header kolom hanya tampil untuk Administrator --}}
                                        @if (auth()->user()->role->name === 'Administrator')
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
                                            <td>{{ $log->created_at->format('d/m/Y H:i') }}</td>

                                            {{-- Data kolom hanya tampil untuk Administrator --}}
                                            @if (auth()->user()->role->name === 'Administrator')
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
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                @if (session('success') || session('sweet_alert'))
                    setTimeout(function() {
                        let message = "{{ session('success') }}";
                        @if (session('sweet_alert'))
                            const sweetData = {!! session('sweet_alert') !!};
                            message = sweetData.text || sweetData.title;
                        @endif
                        toastSuccess(message);
                    }, 500);
                @endif
            });

            $(function() {
                $('#example').DataTable({
                    autoWidth: false,
                    order: [
                        [1, 'desc']
                    ],
                    dom: 'Blfrtip',
                    buttons: ['copy', 'csv', 'excel', 'pdf', 'print']
                });
            });
        </script>
    @endpush
</x-app-layout>
