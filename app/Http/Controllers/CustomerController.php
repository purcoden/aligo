<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\Customer;
use App\Services\CustomerDirectory;
use App\Services\Customers\GuestHistoryLinker;
use InvalidArgumentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    private const SORTABLE = ['name', 'username', 'email', 'phone', 'created_at', 'last_login_at', 'transactions_count', 'paid_total'];

    public function index(Request $request)
    {
        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('customers.index');
    }

    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'   => 'nullable|integer',
            'start'  => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:500',
            'q'      => 'nullable|string|max:100',
            'active' => 'nullable|boolean',
            'status' => 'nullable|in:registered,guest,deleted,review',
        ]);

        $index  = $request->input('order.0.column');
        $column = $index === null ? null : $request->input("columns.{$index}.data");
        $dir    = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';

        $result = app(CustomerDirectory::class)->paginate(
            $params,
            in_array($column, self::SORTABLE, true) ? $column : null,
            $dir,
            (int) ($params['start'] ?? 0),
            (int) ($params['length'] ?? 25),
        );

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data'            => $result['rows'],
        ]);
    }

    /** Dipakai pemilih pelanggan pada modal pemesanan manual. */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));

        $customers = Customer::active()
            ->when($term !== '', fn($q) => $q->filter(['q' => $term]))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'username', 'email', 'phone']);

        return response()->json(['data' => $customers]);
    }

    /** Profil lengkap satu identitas (akun: ?customer_id=, tamu: ?email=&phone=). */
    public function profile(Request $request): JsonResponse
    {
        $params = $request->validate([
            'customer_id' => 'nullable|integer',
            'email'       => 'nullable|string|max:190',
            'phone'       => 'nullable|string|max:32',
        ]);

        $profile = app(CustomerDirectory::class)->profile(
            isset($params['customer_id']) ? (int) $params['customer_id'] : null,
            $params['email'] ?? null,
            $params['phone'] ?? null,
        );

        abort_if($profile === null, 404, 'Identitas tidak ditemukan.');

        return response()->json(['data' => $profile]);
    }

    /** Tautkan satu identitas tamu ke akun (wajib berbagi email/nomor; tidak ada transaksi dihapus). */
    public function linkGuest(Request $request, Customer $customer, GuestHistoryLinker $linker): JsonResponse
    {
        $data = $request->validate(['email' => 'nullable|string|max:190', 'phone' => 'nullable|string|max:32']);

        try {
            $moved = $linker->linkGuest($customer, $data['email'] ?? null, $data['phone'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        LogHelper::storeLog('Link Guest Customer', "Menautkan {$moved} transaksi tamu ke pelanggan {$customer->name} (#{$customer->id}).");

        return response()->json(['message' => "{$moved} transaksi tamu ditautkan ke {$customer->name}."]);
    }

    /** Gabungkan akun sumber ke akun ini: transaksi dipindah, akun sumber di-soft-delete. */
    public function merge(Request $request, Customer $customer, GuestHistoryLinker $linker): JsonResponse
    {
        $data   = $request->validate(['source_id' => 'required|integer']);
        $source = Customer::withTrashed()->find($data['source_id']);

        if ($source === null) {
            return response()->json(['message' => 'Akun sumber tidak ditemukan.'], 422);
        }

        try {
            $moved = $linker->merge($customer, $source);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        LogHelper::storeLog('Merge Customer', "Menggabungkan pelanggan #{$source->id} ke #{$customer->id} ({$moved} transaksi dipindah).");

        return response()->json(['message' => "{$moved} transaksi dipindahkan; akun sumber dinonaktifkan (soft delete)."]);
    }

    public function show(Customer $customer): JsonResponse
    {
        return response()->json(['data' => $this->row($customer->loadCount('transactions'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(), $this->messages());

        $customer = Customer::create([
            'name'      => $data['name'],
            'username'  => $data['username'],
            'email'     => $data['email'],
            'phone'     => Customer::normalizePhone($data['phone']),
            'password'  => $data['password'],
            'is_active' => (bool) $data['is_active'],
        ]);

        // Dibuat langsung oleh admin = tepercaya; tidak perlu OTP.
        $customer->markEmailAsVerified();

        LogHelper::storeLog('Create Customer', "Menambah pelanggan {$customer->name} ({$customer->username}).");

        return response()->json(['message' => 'Pelanggan berhasil ditambahkan.'], 201);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate($this->rules($customer), $this->messages());

        $previousEmail = $customer->email;

        $customer->fill([
            'name'      => $data['name'],
            'username'  => $data['username'],
            'email'     => $data['email'],
            'phone'     => Customer::normalizePhone($data['phone']),
            'is_active' => (bool) $data['is_active'],
        ]);

        if (!empty($data['password'])) {
            $customer->password = $data['password'];
            // Sandi diganti admin: semua sesi pelanggan diputus.
            $customer->tokens()->delete();
        }

        if (! $customer->is_active) {
            // Cookie remember-me pra-penonaktifan tidak boleh hidup lagi saat akun diaktifkan kembali.
            $customer->remember_token = \Illuminate\Support\Str::random(60);
        }

        $customer->save();

        if ($previousEmail !== $customer->email || ! empty($data['password'])) {
            \App\Support\Auth\ResetTokens::forgetCustomer($previousEmail);
            \App\Support\Auth\ResetTokens::forgetCustomer($customer->email);
        }

        LogHelper::storeLog('Update Customer', "Mengubah pelanggan {$customer->name}.");

        return response()->json(['message' => 'Data pelanggan berhasil diperbarui.']);
    }

    public function toggle(Customer $customer): JsonResponse
    {
        $customer->update(['is_active' => !$customer->is_active]);

        if (!$customer->is_active) {
            $customer->tokens()->delete();
            $customer->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();
        }

        return response()->json([
            'message'   => $customer->is_active
                ? "Akun {$customer->name} diaktifkan."
                : "Akun {$customer->name} dinonaktifkan dan sesinya diputus.",
            'is_active' => $customer->is_active,
        ]);
    }

    /**
     * Soft delete: riwayat transaksi tetap utuh karena kontak pembeli sudah
     * disalin ke baris transaksi saat checkout.
     */
    public function destroy(Customer $customer): JsonResponse
    {
        $name = $customer->name;

        $customer->tokens()->delete();
        $customer->delete();

        LogHelper::storeLog('Delete Customer', "Menghapus pelanggan {$name}.");

        return response()->json(['message' => "Pelanggan {$name} dihapus. Riwayat transaksinya tetap tersimpan."]);
    }

    /** @return array<string, mixed> */
    private function rules(?Customer $customer = null): array
    {
        $id = $customer?->id;

        return [
            'name'      => 'required|string|max:120',
            'username'  => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/', Rule::unique('customers', 'username')->ignore($id)],
            'email'     => ['required', 'email', 'max:190', Rule::unique('customers', 'email')->ignore($id)],
            'phone'     => ['required', 'string', 'max:24', Rule::unique('customers', 'phone')->ignore($id)],
            'password'  => [$id ? 'nullable' : 'required', 'string', 'min:8'],
            'is_active' => 'required|boolean',
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'username.regex'  => 'Username hanya boleh berisi huruf, angka, titik, dan garis bawah.',
            'username.unique' => 'Username sudah dipakai.',
            'email.unique'    => 'Email sudah terdaftar.',
            'phone.unique'    => 'Nomor WhatsApp sudah terdaftar.',
        ];
    }

    /** @return array<string, mixed> */
    private function row(Customer $customer): array
    {
        return [
            'id'                 => $customer->id,
            'status'             => CustomerDirectory::STATUS_REGISTERED,
            'name'               => $customer->name,
            'username'           => $customer->username,
            'email'              => $customer->email,
            'phone'              => $customer->phone,
            'is_active'          => $customer->is_active,
            'transactions_count' => $customer->transactions_count ?? 0,
            'last_login_at'      => optional($customer->last_login_at)->format('d/m/Y H:i'),
            'created_at'         => optional($customer->created_at)->format('d/m/Y'),
        ];
    }
}
