<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\VipTransaction;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $logsQuery = ActivityLog::with('user');

        if (! $user->isAdministrator()) {
            $logsQuery->where('user_id', $user->id);
        }

        $logs = $logsQuery->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();

        $canViewTransactions = $user->isAdministrator() || $user->hasAccess('transactions', 'view');
        $canViewCustomers = $user->isAdministrator() || $user->hasAccess('customers', 'view');

        $priceDecisionQueue = $canViewTransactions
            ? VipTransaction::awaitingPriceDecision()->orderBy('created_at')->limit(25)->get()
            : collect();

        // Kartu ringkasan hanya dihitung & ditampilkan jika user memiliki izin modul terkait
        // (least privilege: staf non-keuangan/non-transaksi tidak melihat omzet global).
        $stats = [
            'can_view_transactions' => $canViewTransactions,
            'can_view_customers' => $canViewCustomers,
            'total_transaksi' => $canViewTransactions ? VipTransaction::excludeOwnerReplacements()->count() : null,
            'total_pendapatan' => $canViewTransactions
                ? (int) VipTransaction::where('payment_status', VipTransaction::PAY_PAID)->whereNotRefunded()->sum('sell_price')
                : null,
            'total_refund' => $canViewTransactions
                ? VipTransaction::whereRefunded()->count()
                : null,
            'order_manual_admin' => $canViewTransactions
                ? VipTransaction::where('payment_status', VipTransaction::PAY_MANUAL)->count()
                : null,
            'nilai_manual_admin' => $canViewTransactions
                ? (int) VipTransaction::where('payment_status', VipTransaction::PAY_MANUAL)->sum('sell_price')
                : null,
            'perlu_verifikasi' => $canViewTransactions
                ? VipTransaction::where('payment_status', VipTransaction::PAY_AWAITING_VERIFICATION)->count()
                : null,
            'menunggu_keputusan_harga' => $canViewTransactions ? $priceDecisionQueue->count() : 0,
            'total_customer' => $canViewCustomers ? Customer::count() : null,
        ];

        return view('dashboard', compact('logs', 'stats', 'priceDecisionQueue'));
    }
}
