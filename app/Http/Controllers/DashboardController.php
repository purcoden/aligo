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

        if ($user->role?->name !== 'Administrator') {
            $logsQuery->where('user_id', $user->id);
        }

        $logs = $logsQuery->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();

        // Kartu ringkasan disesuaikan ke bisnis ALIGO (voucher game) —
        // sebelumnya menampilkan statistik kain/produksi (SPK, Kain Keluar,
        // Roll Kain) yang tidak relevan sama sekali. Pendapatan dihitung dari
        // sell_price (harga produk), BUKAN payment_amount, karena
        // payment_amount ikut memuat biaya layanan gateway yang cuma lewat
        // (pass-through), bukan pendapatan ALIGO — lihat catatan yang sama
        // di migration vip_transactions.
        $stats = [
            'total_transaksi' => VipTransaction::count(),
            // Omzet = pembayaran pelanggan yang diverifikasi. Order manual admin (PAY_MANUAL) tidak dibayar
            // pelanggan lewat sistem, jadi dihitung terpisah di bawah.
            'total_pendapatan' => VipTransaction::where('payment_status', VipTransaction::PAY_PAID)->sum('sell_price'),
            'order_manual_admin' => VipTransaction::where('payment_status', VipTransaction::PAY_MANUAL)->count(),
            'nilai_manual_admin' => VipTransaction::where('payment_status', VipTransaction::PAY_MANUAL)->sum('sell_price'),
            'perlu_verifikasi' => VipTransaction::where('payment_status', VipTransaction::PAY_AWAITING_VERIFICATION)->count(),
            'total_customer' => Customer::count(),
        ];

        return view('dashboard', compact('logs', 'stats'));
    }
}
