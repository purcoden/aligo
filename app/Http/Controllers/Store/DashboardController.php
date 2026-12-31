<?php

namespace App\Http\Controllers\Store;

use App\Services\Auth\EmailOtpService;
use App\Support\Phone\RegistrationPhone;
use App\Support\Registration\EmailPolicy;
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
class DashboardController extends StorefrontController
{
    /**
     * Beranda dashboard: banner, ringkasan pesanan, akses cepat, transaksi
     * terbaru, dan informasi/notifikasi. TIDAK memuat katalog produk — itu
     * tugas halaman Order; riwayat lengkap, laporan, dan profil juga punya
     * halaman sendiri.
     */
    public function index(Request $request): View
    {
        $customer = $this->customer();

        $base = VipTransaction::where('customer_id', $customer->id)->excludeOwnerReplacements();

        $kpi = [
            'total_transactions' => (clone $base)->count(),
            'success_count'      => (clone $base)->whereEffectivelySuccess()->count(),
            'processing_count'   => (clone $base)->whereIn('status', VipTransaction::OPEN_STATUSES)->count(),
            'total_spend'        => (int) (clone $base)->where('payment_status', VipTransaction::PAY_PAID)->sum('sell_price'),
        ];

        $recentTransactions = (clone $base)->latest('id')->limit(3)->get();

        try {
            $affiliate = $customer->affiliate()->first();
        } catch (\Illuminate\Database\QueryException) {
            $affiliate = null;
        }
        $affiliateAvailable = $affiliate
            ? app(\App\Services\Affiliate\AffiliateService::class)->balances($affiliate)['available_balance']
            : 0;

        return view('store.dashboard.index', [
            'page'               => 'akun',
            'customer'           => $customer,
            'kpi'                => $kpi,
            'transactions'       => $recentTransactions,
            'affiliate'          => $affiliate,
            'affiliateAvailable' => $affiliateAvailable,
        ]);
    }

    public function history(Request $request): View
    {
        $customer = $this->customer();

        $filters = $request->validate([
            'category'       => ['nullable', Rule::in([\App\Models\VipService::KIND_GAME, \App\Models\VipService::KIND_PREPAID])],
            'status'         => ['nullable', Rule::in(array_keys(CustomerOrderStatus::filterGroups()))],
            'payment_status' => ['nullable', Rule::in([VipTransaction::PAY_PAID, VipTransaction::PAY_REFUND])],
            'from'           => ['nullable', 'date'],
            'to'             => ['nullable', 'date', 'after_or_equal:from'],
            'q'              => ['nullable', 'string', 'max:100'],
            'per_page'       => ['nullable', 'integer', 'in:10,25,50,100'],
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        $perPage = (int) ($filters['per_page'] ?? 10);

        $transactions = VipTransaction::where('customer_id', $customer->id)
            ->excludeOwnerReplacements()
            ->when($filters['category'] ?? null, fn ($q, string $cat) => $q->where('kind', $cat))
            ->when($filters['status'] ?? null, fn ($q, string $s) => $q->filterStatus($s))
            ->when($filters['payment_status'] ?? null, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($filters['from'] ?? null, fn($q, $v) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($v)->startOfDay()))
            ->when($filters['to'] ?? null, fn($q, $v) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($v)->endOfDay()))
            ->when($filters['q'] ?? null, function ($q, $v) {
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

    public function historyPulsaPpob(): RedirectResponse
    {
        return redirect()->route('storefront.dashboard.history', ['category' => \App\Models\VipService::KIND_PREPAID]);
    }

    public function historyGameFeature(): RedirectResponse
    {
        return redirect()->route('storefront.dashboard.history', ['category' => \App\Models\VipService::KIND_GAME]);
    }

    /**
     * Mutasi Pembayaran (read-only) dari data aktual vip_transactions.
     * Hanya payment_status = paid (Keluar) dan refund (Masuk).
     * Bukan sistem saldo/deposit; tidak membuat ledger baru.
     */
    public function mutations(Request $request): View
    {
        $customer = $this->customer();

        $filters = $request->validate([
            'type'     => ['nullable', Rule::in(['out', 'in'])],
            'from'     => ['nullable', 'date'],
            'to'       => ['nullable', 'date', 'after_or_equal:from'],
            'q'        => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        $perPage = (int) ($filters['per_page'] ?? 10);

        $effectiveTimeSql = "CASE WHEN refund_status = '" . VipTransaction::REFUND_REFUNDED . "' OR payment_status = '" . VipTransaction::PAY_REFUND . "' "
            . "THEN COALESCE(refunded_at, last_status_at, updated_at) "
            . "ELSE COALESCE(paid_at, updated_at) END";

        $baseQuery = VipTransaction::where('customer_id', $customer->id)
            ->where(function ($q): void {
                $q->whereIn('payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_REFUND])
                    ->orWhere('refund_status', VipTransaction::REFUND_REFUNDED);
            })
            ->when(($filters['type'] ?? null) === 'out', fn ($q) => $q->where('payment_status', VipTransaction::PAY_PAID)->whereNotRefunded())
            ->when(($filters['type'] ?? null) === 'in', fn ($q) => $q->whereRefunded())
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereRaw("DATE({$effectiveTimeSql}) >= ?", [$v]))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereRaw("DATE({$effectiveTimeSql}) <= ?", [$v]))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $v) . '%';

                $q->where(fn ($sub) => $sub
                    ->where('reference', 'like', $term)
                    ->orWhere('service_name', 'like', $term)
                    ->orWhere('payment_method', 'like', $term));
            });

        $summary = [
            'total_count' => (clone $baseQuery)->count(),
            'total_out'   => (int) (clone $baseQuery)->where('payment_status', VipTransaction::PAY_PAID)->whereNotRefunded()->sum('sell_price'),
            'total_in'    => (int) (clone $baseQuery)->whereRefunded()->sum('sell_price'),
        ];

        $mutations = (clone $baseQuery)
            ->select('*')
            ->selectRaw("{$effectiveTimeSql} as mutation_at")
            ->orderByRaw("{$effectiveTimeSql} DESC")
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('store.dashboard.mutations', [
            'page'      => 'akun',
            'customer'  => $customer,
            'mutations' => $mutations,
            'summary'   => $summary,
            'filters'   => $filters,
        ]);
    }

    public function report(Request $request): View
    {
        $customer = $this->customer();

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        // Default 30 hari terakhir agar query tetap ringan dan fokus pada periode aktif.
        $from = isset($filters['from']) ? Carbon::parse($filters['from']) : Carbon::today()->subDays(29);
        $to   = isset($filters['to']) ? Carbon::parse($filters['to']) : Carbon::today();

        $baseQuery = VipTransaction::where('customer_id', $customer->id)
            ->excludeOwnerReplacements()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        $summary = [
            'total'       => (clone $baseQuery)->count(),
            'success'     => (clone $baseQuery)->whereEffectivelySuccess()->count(),
            'failed'      => (clone $baseQuery)->whereNotRefunded()->whereNotCompletedReplacement()->whereIn('status', [VipTransaction::STATUS_ERROR, VipTransaction::STATUS_CANCELED])->count(),
            'refund'      => (clone $baseQuery)->whereRefunded()->count(),
            'processing'  => (clone $baseQuery)->whereNotRefunded()->whereIn('status', VipTransaction::OPEN_STATUSES)->count(),
            'total_spend' => (int) (clone $baseQuery)->where('payment_status', VipTransaction::PAY_PAID)->whereNotRefunded()->sum('sell_price'),
        ];

        $notRefundedSql = "COALESCE(refund_status, 'none') <> '" . VipTransaction::REFUND_REFUNDED . "' AND COALESCE(payment_status, '') <> '" . VipTransaction::PAY_REFUND . "'";

        $rows = (clone $baseQuery)
            ->groupBy('date')
            ->orderByDesc('date')
            ->get([
                DB::raw('DATE(created_at) as date'),
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = '" . VipTransaction::STATUS_SUCCESS . "' AND ({$notRefundedSql}) THEN 1 ELSE 0 END) as success_count"),
                DB::raw("SUM(CASE WHEN status IN ('" . VipTransaction::STATUS_ERROR . "', '" . VipTransaction::STATUS_CANCELED . "') AND ({$notRefundedSql}) THEN 1 ELSE 0 END) as failed_count"),
                DB::raw("SUM(CASE WHEN refund_status = '" . VipTransaction::REFUND_REFUNDED . "' OR payment_status = '" . VipTransaction::PAY_REFUND . "' THEN 1 ELSE 0 END) as refund_count"),
                DB::raw("SUM(CASE WHEN payment_status = '" . VipTransaction::PAY_PAID . "' AND ({$notRefundedSql}) THEN sell_price ELSE 0 END) as amount"),
            ]);

        return view('store.dashboard.report', [
            'page'     => 'akun',
            'customer' => $customer,
            'summary'  => $summary,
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

        $request->merge(['email' => EmailPolicy::normalize(is_string($request->input('email')) ? $request->input('email') : '')]);

        $emailChanged = $request->input('email') !== EmailPolicy::normalize((string) $customer->email);

        // Aturan disamakan dengan AuthController::register supaya akun yang
        // sama tidak bisa lolos lewat satu jalur tapi ditolak di jalur lain.
        // validateWithBag('profile'): halaman profil punya DUA form. Tanpa
        // bag terpisah, gagal validasi di form sandi ikut memunculkan pesan
        // error di form profil, dan sebaliknya.
        // Kebijakan email (disposable/MX) hanya diterapkan bila email DIGANTI: email
        // lama yang sudah ada tidak diperiksa ulang.
        $data = Validator::make($request->all(), [
            'name'     => ['required', 'string', 'max:120', 'regex:/^[^\x00-\x1F\x7F<>]+$/u'],
            'username' => [
                'required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/',
                Rule::unique('customers', 'username')->ignore($customer->id),
            ],
            'email'    => [
                'required', 'string', 'max:190',
                Rule::unique('customers', 'email')->ignore($customer->id),
            ],
            'phone'    => ['required', 'string', 'max:32'],
        ], CustomerValidation::messages([
            'name.regex'     => 'Nama mengandung karakter yang tidak diizinkan.',
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, dan garis bawah.',
        ]), CustomerValidation::attributes())->validateWithBag('profile');

        // Kebijakan email hanya untuk email yang DIGANTI (lihat catatan di AuthController::register).
        if ($emailChanged && ($emailError = app(EmailPolicy::class)->check($data['email'])) !== null) {
            throw ValidationException::withMessages(['email' => $emailError])->errorBag('profile');
        }

        // Nomor: bila TIDAK berubah dari yang tersimpan, dibiarkan apa adanya (akun lama
        // mungkin punya format lama); bila berubah wajib seluler Indonesia yang valid.
        $unchangedPhone = Customer::normalizePhone($data['phone']) === (string) $customer->phone;

        if ($unchangedPhone) {
            $phone = (string) $customer->phone;
        } else {
            $parsed = RegistrationPhone::parse($data['phone']);

            if (! $parsed['ok']) {
                throw ValidationException::withMessages(['phone' => $parsed['error']])->errorBag('profile');
            }

            $phone = $parsed['number'];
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
        if ($emailChanged) {
            $given = is_string($request->input('current_password_profile')) ? $request->input('current_password_profile') : '';

            if ($given === '' || !Hash::check($given, $customer->password)) {
                throw ValidationException::withMessages([
                    'current_password_profile' => 'Masukkan kata sandi saat ini yang benar untuk mengganti email.',
                ])->errorBag('profile');
            }
        }

        // OTP aktif: email baru TIDAK langsung berlaku. Data lain disimpan; email lama tetap
        // dipakai sampai kode yang dikirim ke email BARU dibuktikan benar.
        if ($emailChanged && config('registration.otp_enabled')) {
            $customer->update([
                'name'     => $data['name'],
                'username' => $data['username'],
                'phone'    => $phone,
            ]);

            $result = app(EmailOtpService::class)->issue($customer, 'email_change', $data['email'], $request);

            $redirect = redirect()->route('storefront.dashboard.profile.email');

            return $result->ok()
                ? $redirect->with('otp_notice', 'Kami mengirim kode ke email barumu. Email baru berlaku setelah diverifikasi.')
                : $redirect->withErrors(['resend' => $result->message()]);
        }

        $previousEmail = $customer->email;

        $customer->update([
            'name'     => $data['name'],
            'username' => $data['username'],
            'email'    => $data['email'],
            'phone'    => $phone,
        ]);

        if ($previousEmail !== $customer->email) {
            \App\Support\Auth\ResetTokens::forgetCustomer($previousEmail);
        }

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
        \App\Support\Auth\ResetTokens::revokeApiTokens($customer);
        \App\Support\Auth\ResetTokens::forgetCustomer($customer->email);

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
