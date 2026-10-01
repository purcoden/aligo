@section('title', 'Flash Sale')
<x-app-layout>

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'flash-sales')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Flash Sale</h5>
                <span class="text-muted small">
                    Marquee di beranda storefront. Harga promo benar-benar ditagihkan saat checkout; kuota dihitung per pesanan.
                </span>
            </div>
            @if ($perms->can_create ?? false)
                <a href="{{ route('flash-sales.create') }}" class="btn btn-ios-pink-shadow shadow-sm px-3 mt-3 mt-md-0" style="border-radius:10px;">
                    <i class="fa-solid fa-plus me-2"></i> Tambah Flash Sale
                </a>
            @endif
        </div>

        <div class="card border-0 shadow-sm" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="table-responsive p-3">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Judul</th>
                                <th>Periode</th>
                                <th class="text-center">Item</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($sales as $sale)
                                <tr>
                                    <td class="fw-semibold">{{ $sale->title }}</td>
                                    <td class="small">
                                        {{ $sale->starts_at->format('d M Y H:i') }}<br>
                                        s/d {{ $sale->ends_at->format('d M Y H:i') }}
                                    </td>
                                    <td class="text-center">{{ $sale->items_count }}</td>
                                    <td class="text-center">
                                        <span class="stage-pill {{ $sale->status_label === 'Berjalan' ? 'available' : 'empty' }}">{{ $sale->status_label }}</span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('flash-sales.edit', $sale) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="fa-solid fa-pen"></i> Kelola
                                        </a>
                                        @if ($perms->can_edit ?? false)
                                            <form method="POST" action="{{ route('flash-sales.toggle', $sale) }}" class="d-inline">
                                                @csrf @method('PATCH')
                                                <button class="btn btn-sm btn-outline-secondary">{{ $sale->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                            </form>
                                        @endif
                                        @if ($perms->can_delete ?? false)
                                            <form method="POST" action="{{ route('flash-sales.destroy', $sale) }}" class="d-inline"
                                                  onsubmit="return confirm('Hapus Flash Sale ini beserta semua itemnya?')">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada Flash Sale.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="mt-3">{{ $sales->links() }}</div>
    </div>
</x-app-layout>
