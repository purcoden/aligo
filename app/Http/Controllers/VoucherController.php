<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\Voucher;
use App\Services\Voucher\VoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin Voucher (/admin/vouchers). Otorisasi lewat checkAccess:vouchers,<aksi> di routes/web.php.
 * Hapus = soft delete: riwayat pemakaian tetap tersimpan dan kode tidak bisa dipakai ulang.
 */
class VoucherController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $vouchers = Voucher::query()
            ->withCount([
                'redemptions as active_uses' => fn ($r) => $r->whereNull('released_at'),
                'redemptions as released_uses' => fn ($r) => $r->whereNotNull('released_at'),
            ])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('code', 'like', '%' . addcslashes(VoucherService::normalizeCode($q), '%_\\') . '%')
                ->orWhere('name', 'like', '%' . addcslashes($q, '%_\\') . '%')))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('vouchers.index', ['vouchers' => $vouchers, 'q' => $q]);
    }

    public function create()
    {
        return view('vouchers.form', ['voucher' => new Voucher(['type' => Voucher::TYPE_PERCENT, 'is_active' => true, 'min_purchase' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $data['created_by'] = auth()->id();

        $voucher = Voucher::create($data);

        LogHelper::storeLog('Create Voucher', "Membuat voucher {$voucher->code}.");

        return redirect()->route('vouchers.index')->with('success', "Voucher {$voucher->code} dibuat.");
    }

    public function edit(Voucher $voucher)
    {
        return view('vouchers.form', ['voucher' => $voucher]);
    }

    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        $data = $this->validated($request, $voucher);
        $voucher->update($data);

        LogHelper::storeLog('Update Voucher', "Mengubah voucher {$voucher->code}.");

        return redirect()->route('vouchers.index')->with('success', "Voucher {$voucher->code} diperbarui.");
    }

    public function toggle(Voucher $voucher): RedirectResponse
    {
        $voucher->update(['is_active' => !$voucher->is_active]);

        return back()->with('success', "Voucher {$voucher->code} " . ($voucher->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    public function show(Voucher $voucher)
    {
        $redemptions = $voucher->redemptions()->with(['transaction:id,reference,customer_name,status,payment_status', 'customer:id,name'])
            ->orderByDesc('redeemed_at')->paginate(25);

        return view('vouchers.show', [
            'voucher' => $voucher,
            'redemptions' => $redemptions,
            'activeUses' => $voucher->activeRedemptions()->count(),
            'releasedUses' => $voucher->redemptions()->whereNotNull('released_at')->count(),
            'totalDiscount' => (int) $voucher->activeRedemptions()->sum('discount_amount'),
        ]);
    }

    public function destroy(Voucher $voucher): RedirectResponse
    {
        $code = $voucher->code;
        $voucher->delete();   // soft delete: riwayat pemakaian tetap ada

        LogHelper::storeLog('Delete Voucher', "Menghapus voucher {$code}.");

        return redirect()->route('vouchers.index')->with('success', "Voucher {$code} dihapus (riwayat pemakaian tetap tersimpan).");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Voucher $voucher): array
    {
        // Kode kosong = dibuat otomatis; kode manual dinormalkan (huruf besar, tanpa spasi).
        $request->merge(['code' => VoucherService::normalizeCode((string) $request->input('code', ''))]);

        $data = $request->validate([
            'code' => ['nullable', 'string', 'min:4', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('vouchers', 'code')->ignore($voucher?->id)],
            'name' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in([Voucher::TYPE_PERCENT, Voucher::TYPE_FIXED])],
            'value' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'min_purchase' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'max_discount' => ['nullable', 'integer', 'min:1', 'max:2000000000'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.regex' => 'Kode hanya boleh huruf besar, angka, strip (-), dan garis bawah (_).',
            'code.unique' => 'Kode voucher sudah dipakai (termasuk voucher yang sudah dihapus).',
            'expires_at.after' => 'Tanggal kedaluwarsa harus setelah tanggal mulai.',
        ]);

        if ($data['type'] === Voucher::TYPE_PERCENT && (int) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'Persentase diskon maksimal 100.']);
        }

        // Kuota tidak boleh di bawah pemakaian aktif.
        if ($voucher && isset($data['quota']) && $data['quota'] !== null && (int) $data['quota'] < $voucher->activeRedemptions()->count()) {
            throw ValidationException::withMessages(['quota' => 'Kuota tidak boleh lebih kecil dari jumlah pemakaian aktif (' . $voucher->activeRedemptions()->count() . ').']);
        }

        $data['code'] = $data['code'] !== '' && $data['code'] !== null ? $data['code'] : $this->generateCode();
        $data['min_purchase'] = (int) ($data['min_purchase'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }

    private function generateCode(): string
    {
        do {
            $code = 'FAV' . strtoupper(Str::random(6));
            $code = preg_replace('/[^A-Z0-9]/', 'X', $code);
        } while (Voucher::withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
