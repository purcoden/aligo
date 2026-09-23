<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\VipTransaction;
use App\Support\CustomerOrderStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\CustomerValidation;

/**
 * Dashboard pelanggan storefront.
 *
 * Menu Mutasi dan Afiliasi yang ada di desain statis TIDAK dibuat: keduanya
 * mengandaikan modul saldo/komisi yang tidak ada di database ini. Sebagai
 * gantinya ada Profil dan Ubah Kata Sandi, yang datanya memang sudah ada di
 * tabel customers.
 *
 * Semua query DIKUNCI ke customer yang sedang login lewat
 * ->where('customer_id', $customer->id). Tidak ada satu pun jalur di sini
 * yang menerima id transaksi dari request — pelanggan hanya bisa melihat
 * miliknya sendiri.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        $customer = $this->customer();
        $today    = Carbon::today();

        $todayQuery = VipTransaction::where('customer_id', $customer->id)
            ->whereDate('created_at', $today);

        // Satu query agregat, bukan lima count() terpisah.
        //
        // Pengelompokan di sini mengikuti bahasa yang dilihat pelanggan
        // (CustomerOrderStatus), bukan status internal apa adanya:
        // "unpaid" = belum bayar sama sekali; "pending" + "waiting" sama-sama
        // tampil sebagai "diproses" karena keduanya berarti pembayaran SUDAH
        // diterima, cuma beda tahap internal (baru lunas vs sudah di tangan
        // provider) — bedanya tidak relevan bagi pelanggan.
        $stats = (clone $todayQuery)
            ->selectRaw('COUNT(*) as total')
            // Hanya yang benar-benar lunas yang dihitung sebagai penjualan —
            // transaksi yang belum dibayar bukan uang masuk.
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_status IN (?, ?) THEN sell_price ELSE 0 END), 0) as revenue', [
                VipTransaction::PAY_PAID,
                VipTransaction::PAY_MANUAL,
            ])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as unpaid', [
                VipTransaction::STATUS_UNPAID,
            ])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as processing', [
                VipTransaction::STATUS_PENDING,
                VipTransaction::STATUS_WAITING,
            ])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as working', [
                VipTransaction::STATUS_PROCESSING,
            ])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as success', [
                VipTransaction::STATUS_SUCCESS,
            ])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as failed', [
                VipTransaction::STATUS_ERROR,
                VipTransaction::STATUS_CANCELED,
            ])
            ->first();

        return view('store.dashboard.index', [
            'page'         => 'akun',
            'customer'     => $customer,
            'stats'        => $stats,
            'transactions' => (clone $todayQuery)->latest('id')->limit(10)->get(),
        ]);
    }

    public function history(Request $request): View
    {
        $customer = $this->customer();

        $filters = $request->validate([
            'status'         => ['nullable', Rule::in(array_keys(CustomerOrderStatus::filterGroups()))],
            'payment_status' => ['nullable', Rule::in([VipTransaction::PAY_PAID, VipTransaction::PAY_REFUND])],
            'from'           => ['nullable', 'date'],
            'to'             => ['nullable', 'date', 'after_or_equal:from'],
            'q'              => ['nullable', 'string', 'max:100'],
            'per_page'       => ['nullable', 'integer', 'in:10,25,50,100'],
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        $perPage = (int) ($filters['per_page'] ?? 10);

        // Grup filter pelanggan ('processing') bisa mewakili lebih dari satu
        // status internal sekaligus — whereIn, bukan where, dan groups-nya
        // ditolak lebih dulu (bukan hanya diabaikan) kalau kuncinya tidak
        // valid, karena sudah dijamin oleh Rule::in di atas.
        $statusGroup = isset($filters['status']) ? CustomerOrderStatus::filterGroups()[$filters['status']] : null;

        $transactions = VipTransaction::where('customer_id', $customer->id)
            ->when($statusGroup, fn($q) => $q->whereIn('status', $statusGroup['statuses']))
            ->when($filters['payment_status'] ?? null, fn($q, $v) => $q->where('payment_status', $v))
            ->when($filters['from'] ?? null, fn($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                // Escape wildcard supaya "%" yang diketik pelanggan tidak
                // berubah jadi pencarian seluruh tabel.
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $v) . '%';

                $q->where(fn($sub) => $sub
                    ->where('reference', 'like', $term)
                    ->orWhere('service_name', 'like', $term)
                    ->orWhere('target', 'like', $term));
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('store.dashboard.history', [
            'page'         => 'akun',
            'customer'     => $customer,
            'transactions' => $transactions,
            'filters'      => $filters,
        ]);
    }

    public function report(Request $request): View
    {
        $customer = $this->customer();

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        // Default 30 hari terakhir: tanpa batas, laporan pelanggan lama akan
        // memindai seluruh riwayatnya setiap kali halaman dibuka.
        $from = isset($filters['from']) ? Carbon::parse($filters['from']) : Carbon::today()->subDays(29);
        $to   = isset($filters['to']) ? Carbon::parse($filters['to']) : Carbon::today();

        $rows = VipTransaction::where('customer_id', $customer->id)
            ->whereIn('payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL])
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->groupBy('date')
            ->orderByDesc('date')
            ->get([
                DB::raw('DATE(created_at) as date'),
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(sell_price) as amount'),
            ]);

        return view('store.dashboard.report', [
            'page'     => 'akun',
            'customer' => $customer,
            'rows'     => $rows,
            'from'     => $from->toDateString(),
            'to'       => $to->toDateString(),
        ]);
    }

    public function profile(): View
    {
        return view('store.dashboard.profile', [
            'page'     => 'akun',
            'customer' => $this->customer(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $customer = $this->customer();

        // Aturan disamakan dengan AuthController::register supaya akun yang
        // sama tidak bisa lolos lewat satu jalur tapi ditolak di jalur lain.
        // validateWithBag('profile'): halaman profil punya DUA form. Tanpa
        // bag terpisah, gagal validasi di form sandi ikut memunculkan pesan
        // error di form profil, dan sebaliknya.
        $data = Validator::make($request->all(), [
            'name'     => ['required', 'string', 'max:120'],
            'username' => [
                'required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/',
                Rule::unique('customers', 'username')->ignore($customer->id),
            ],
            'email'    => [
                'required', 'email', 'max:190',
                Rule::unique('customers', 'email')->ignore($customer->id),
            ],
            'phone'    => ['required', 'string', 'max:24'],
        ], CustomerValidation::messages([
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, dan garis bawah.',
        ]), CustomerValidation::attributes())->validateWithBag('profile');

        $phone = Customer::normalizePhone($data['phone']);

        if ($phone === null || strlen($phone) < 10) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp tidak valid.'])
                ->errorBag('profile');
        }

        // withTrashed: nomor milik akun yang di-soft-delete masih memblokir,
        // sama seperti saat pendaftaran.
        $phoneTaken = Customer::withTrashed()
            ->where('phone', $phone)
            ->whereKeyNot($customer->id)
            ->exists();

        if ($phoneTaken) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp sudah dipakai akun lain.'])
                ->errorBag('profile');
        }

        // Mengganti email = mengganti tujuan reset sandi, jadi wajib membuktikan
        // sandi saat ini (sesi yang dicuri tidak cukup untuk mengambil alih akun).
        if (mb_strtolower($data['email']) !== mb_strtolower((string) $customer->email)) {
            $given = (string) $request->input('current_password_profile', '');

            if ($given === '' || !Hash::check($given, $customer->password)) {
                throw ValidationException::withMessages([
                    'current_password_profile' => 'Masukkan kata sandi saat ini yang benar untuk mengganti email.',
                ])->errorBag('profile');
            }
        }

        $customer->update([
            'name'     => $data['name'],
            'username' => $data['username'],
            'email'    => $data['email'],
            'phone'    => $phone,
        ]);

        return back()->with('status', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $customer = $this->customer();

        $data = Validator::make($request->all(), [
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], CustomerValidation::messages([
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.different' => 'Kata sandi baru harus berbeda dari yang sekarang.',
        ]), CustomerValidation::attributes())->validateWithBag('password');

        if (!Hash::check($data['current_password'], $customer->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Kata sandi saat ini salah.',
            ])->errorBag('password');
        }

        $customer->update(['password' => $data['password']]);

        // Sesi lain milik akun ini ikut tidak berlaku lewat middleware
        // AuthenticateCustomerSession (middleware web global): sidik jari sandi di
        // sesi mereka tidak lagi cocok. Sesi perangkat ini diputar ulang di bawah.
        $request->session()->regenerate();

        return back()->with('status', 'Kata sandi berhasil diubah.');
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return $customer;
    }
}
