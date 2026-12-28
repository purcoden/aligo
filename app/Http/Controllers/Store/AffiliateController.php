<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\AffiliateCommission;
use App\Models\Customer;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class AffiliateController extends Controller
{
    public function __construct(private readonly AffiliateService $affiliates) {}

    /**
     * Halaman publik Program Referral ALIGO (dapat diakses guest, customer biasa,
     * maupun affiliate terdaftar). Membaca konfigurasi dinamis aktual dari DB.
     */
    public function landing(): View
    {
        /** @var Customer|null $customer */
        $customer = Auth::guard('customer')->user();
        $affiliate = $customer?->affiliate()->first();
        $settings = $this->affiliates->settings();

        return view('store.referral', [
            'customer' => $customer,
            'affiliate' => $affiliate,
            'settings' => $settings,
        ]);
    }

    public function index(): View
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();
        $settings = $this->affiliates->settings();
        $affiliate = $customer->affiliate()->first();

        $balances = null;
        $nextAvailableAt = null;
        $stats = [
            'clicks' => 0,
            'registered_count' => 0,
            'transacting_count' => 0,
        ];
        $commissions = collect();
        $payouts = collect();
        $deficitAdjustments = collect();

        if ($affiliate !== null) {
            $balances = $this->affiliates->balances($affiliate);
            $nextAvailableAt = $this->affiliates->nextPendingAvailableAt($affiliate);

            $registeredIds = $affiliate->referredCustomers()->pluck('id');
            $transactingCount = $registeredIds->isEmpty()
                ? 0
                : AffiliateCommission::where('affiliate_id', $affiliate->getKey())
                    ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
                    ->whereNotNull('referred_customer_id')
                    ->distinct('referred_customer_id')
                    ->count('referred_customer_id');

            $stats = [
                'clicks' => (int) $affiliate->clicks_count,
                'registered_count' => $registeredIds->count(),
                'transacting_count' => $transactingCount,
            ];

            $commissions = $affiliate->commissions()
                ->with('transaction:id,reference,service_name,payment_status,status,created_at')
                ->latest('id')
                ->limit(50)
                ->get();

            $payouts = $affiliate->payouts()
                ->latest('id')
                ->limit(30)
                ->get();

            $deficitAdjustments = $affiliate->deficitAdjustments()
                ->with('transaction:id,reference,service_name,payment_status,status')
                ->latest('id')
                ->limit(20)
                ->get();
        }

        return view('store.dashboard.affiliate', [
            'customer' => $customer,
            'settings' => $settings,
            'affiliate' => $affiliate,
            'balances' => $balances,
            'nextAvailableAt' => $nextAvailableAt,
            'stats' => $stats,
            'commissions' => $commissions,
            'payouts' => $payouts,
            'deficitAdjustments' => $deficitAdjustments,
        ]);
    }

    public function join(Request $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $data = $request->validate([
            'accept_terms' => ['accepted'],
        ], [
            'accept_terms.accepted' => 'Anda wajib menyetujui Syarat & Ketentuan Program Affiliate.',
        ]);

        try {
            $this->affiliates->join($customer, (bool) ($data['accept_terms'] ?? false));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('storefront.dashboard.affiliate')
            ->with('status', 'Selamat! Akun Program Affiliate Anda telah aktif.');
    }

    public function updatePayoutInfo(Request $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();
        $affiliate = $customer->affiliate()->first();

        if ($affiliate === null) {
            return redirect()->route('storefront.dashboard.affiliate')
                ->with('error', 'Anda belum terdaftar pada Program Affiliate.');
        }

        $data = $request->validate([
            'payout_channel' => ['required', 'string', 'max:60'],
            'payout_account_number' => ['required', 'string', 'max:60'],
            'payout_account_name' => ['required', 'string', 'max:120'],
        ]);

        try {
            $this->affiliates->updatePayoutInfo($affiliate, $data);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('storefront.dashboard.affiliate')
            ->with('status', 'Informasi rekening/e-wallet pencairan berhasil disimpan.');
    }

    public function requestPayout(Request $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();
        $affiliate = $customer->affiliate()->first();

        if ($affiliate === null) {
            return redirect()->route('storefront.dashboard.affiliate')
                ->with('error', 'Anda belum terdaftar pada Program Affiliate.');
        }

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $payout = $this->affiliates->requestPayout($affiliate, (int) $data['amount']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('storefront.dashboard.affiliate')
            ->with('status', "Pengajuan penarikan {$payout->reference} berhasil dikirim dan menunggu verifikasi admin.");
    }
}
