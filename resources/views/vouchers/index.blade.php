@section('title', 'Voucher')
<x-app-layout>

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'vouchers')
            ->first();
        $rp = fn ($n) => 'Rp' . number_format((int) $n, 0, ',', '.');
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Voucher</h5>
                <span class="text-muted small">Kode potongan harga di checkout. Satu voucher hanya sekali pakai per email dan per IP.</span>
            </div>
            @if ($perms->can_create ?? false)
                <a href="{{ route('vouchers.create') }}" class="btn btn-ios-pink-shadow shadow-sm px-3 mt-3 mt-md-0" style="border-radius:10px;">
                    <i class="fa-solid fa-plus me-2"></i> Tambah Voucher
                </a>
            @endif
        </div>

        <form method="GET" class="mb-3 d-flex gap-2" style="max-width:420px;">
            <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Cari kode atau nama voucher">
            <button class="btn btn-outline-secondary">Cari</button>
        </form>

        <div class="card border-0 shadow-sm" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="table-responsive p-3">
                    <table class="table align-middle mb-0" data-role="voucher-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Diskon</th>
                                <th>Syarat</th>
                                <th class="text-center">Dipakai / Kuota</th>
                                <th>Periode</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($vouchers as $v)
                                <tr data-voucher="{{ $v->code }}">
                                    <td>
                                        <div class="fw-bold text-pink-brand">{{ $v->code }}</div>
                                        <div class="text-muted small">{{ $v->name ?: '-' }}</div>
                                    </td>
                                    <td class="small">
                                        {{ $v->type === 'percent' ? $v->value . '%' : $rp($v->value) }}
                                        @if ($v->max_discount) <div class="text-muted">maks. {{ $rp($v->max_discount) }}</div> @endif
                                    </td>
                                    <td class="small">Min. {{ $rp($v->min_purchase) }}</td>
                                    <td class="text-center">
                                        <a href="{{ route('vouchers.show', $v) }}" title="Lihat daftar pemakai">{{ $v->active_uses }} / {{ $v->quota ?? '&infin;' }}</a>
                                        @if ($v->released_uses) <div class="text-muted small">{{ $v->released_uses }} dilepas</div> @endif
                                    </td>
                                    <td class="small">
                                        {{ $v->starts_at ? $v->starts_at->format('d M Y H:i') : 'Langsung' }}<br>
                                        s/d {{ $v->expires_at ? $v->expires_at->format('d M Y H:i') : 'Tanpa batas' }}
                                    </td>
                                    <td class="text-center">
                                        <span class="stage-pill {{ $v->status_label === 'Aktif' ? 'available' : 'empty' }}">{{ $v->status_label }}</span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('vouchers.show', $v) }}" class="btn btn-sm btn-outline-secondary" title="Pemakaian"><i class="fa-solid fa-users"></i></a>
                                        @if ($perms->can_edit ?? false)
                                            <a href="{{ route('vouchers.edit', $v) }}" class="btn btn-sm btn-outline-primary" title="Ubah"><i class="fa-solid fa-pen"></i></a>
                                            <form method="POST" action="{{ route('vouchers.toggle', $v) }}" class="d-inline">
                                                @csrf @method('PATCH')
                                                <button class="btn btn-sm btn-outline-secondary">{{ $v->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                            </form>
                                        @endif
                                        @if ($perms->can_delete ?? false)
                                            <form method="POST" action="{{ route('vouchers.destroy', $v) }}" class="d-inline"
                                                  data-confirm="Hapus voucher {{ $v->code }}? Riwayat pemakaian tetap tersimpan.">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada voucher.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="mt-3">{{ $vouchers->links() }}</div>
    </div>

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            document.addEventListener('submit', function (e) {
                const form = e.target.closest('form[data-confirm]');
                if (!form) return;
                if (!window.confirm(form.dataset.confirm)) {
                    e.preventDefault();
                }
            });
        </script>
    @endpush
</x-app-layout>
