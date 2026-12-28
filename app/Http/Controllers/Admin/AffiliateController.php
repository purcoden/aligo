<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateAuditLog;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\User;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class AffiliateController extends Controller
{
    public function __construct(private readonly AffiliateService $affiliates) {}

    public function index(Request $request): View
    {
        $this->affiliates->clearMaturedCommissions();

        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $affiliatesQuery = Affiliate::with('customer:id,name,username,email')
            ->withCount('referredCustomers')
            ->latest('id');

        if ($search !== '') {
            $affiliatesQuery->where(function ($q) use ($search): void {
                $q->where('referral_code', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search): void {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($statusFilter, [Affiliate::STATUS_ACTIVE, Affiliate::STATUS_SUSPENDED, Affiliate::STATUS_DISABLED], true)) {
            $affiliatesQuery->where('status', $statusFilter);
        }

        $affiliates = $affiliatesQuery->paginate(15)->withQueryString();

        $heldAffiliates = Affiliate::with([
            'customer:id,name,username,email',
            'deficitAdjustments' => fn ($q) => $q->with('transaction:id,reference,service_name,payment_status,status')->latest('id'),
        ])
            ->where('payout_hold', true)
            ->orderBy('payout_held_at')
            ->get();

        $neededIds = array_values(array_unique(array_merge(
            $affiliates->getCollection()->pluck('id')->all(),
            $heldAffiliates->pluck('id')->all()
        )));
        $balanceMap = $this->affiliates->balancesForMany($neededIds);

        $payouts = AffiliatePayout::with(['affiliate.customer:id,name,username,email', 'processor:id,name'])
            ->latest('id')
            ->limit(30)
            ->get();

        $commissions = AffiliateCommission::with([
            'affiliate:id,referral_code,customer_id',
            'affiliate.customer:id,name,username',
            'transaction:id,reference,service_name,payment_status,status',
        ])
            ->latest('id')
            ->limit(30)
            ->get();

        $auditLogs = AffiliateAuditLog::with('affiliate:id,referral_code')
            ->latest('id')
            ->limit(30)
            ->get();

        // Satu sumber perhitungan ledger tunggal untuk seluruh ringkasan admin
        $summary = $this->affiliates->globalSummary();

        return view('affiliates.index', [
            'settings' => $this->affiliates->settings(),
            'summary' => $summary,
            'affiliates' => $affiliates,
            'heldAffiliates' => $heldAffiliates,
            'balanceMap' => $balanceMap,
            'payouts' => $payouts,
            'commissions' => $commissions,
            'auditLogs' => $auditLogs,
            'search' => $search,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        $data = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'min_margin_rupiah' => ['required', 'integer', 'min:0'],
            'clearance_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'min_withdrawal_rupiah' => ['required', 'integer', 'min:1000'],
            'attribution_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $data['is_enabled'] = $request->boolean('is_enabled');

        $this->affiliates->updateSettings($data, $admin);

        return redirect()->route('affiliates.index')
            ->with('success', 'Pengaturan Program Affiliate berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Affiliate $affiliate): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        $data = $request->validate([
            'status' => ['required', 'in:active,suspended,disabled'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->affiliates->setAffiliateStatus($affiliate, $data['status'], $admin, $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('affiliates.index')
            ->with('success', "Status affiliate {$affiliate->referral_code} berhasil diperbarui menjadi {$data['status']}.");
    }

    public function resolveHold(Request $request, Affiliate $affiliate): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        $data = $request->validate([
            'resolution_note' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'resolution_note.required' => 'Catatan hasil tinjauan admin wajib diisi.',
            'resolution_note.min' => 'Catatan hasil tinjauan minimal 5 karakter.',
        ]);

        try {
            $this->affiliates->resolvePayoutHold($affiliate, $admin, $data['resolution_note']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('affiliates.index')
            ->with('success', "Penahanan payout affiliate {$affiliate->referral_code} telah diselesaikan dan pencairan dibuka kembali.");
    }

    public function approvePayout(Request $request, AffiliatePayout $payout): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        $data = $request->validate([
            'payment_reference' => ['required', 'string', 'max:120'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->affiliates->approvePayout($payout, $admin, $data['payment_reference'], $data['admin_note'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('affiliates.index')
            ->with('success', "Penarikan {$payout->reference} berhasil disetujui.");
    }

    public function rejectPayout(Request $request, AffiliatePayout $payout): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        $data = $request->validate([
            'admin_note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->affiliates->rejectPayout($payout, $admin, $data['admin_note']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('affiliates.index')
            ->with('success', "Penarikan {$payout->reference} telah ditolak.");
    }
}
