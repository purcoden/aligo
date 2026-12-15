<?php

namespace App\Support;

use App\Models\VipTransaction;
use Illuminate\Support\Carbon;

/**
 * Papan peringkat "pembeli teraktif" untuk halaman /leaderboard.
 *
 * Sumber data 100% dari database transaksi asli (`vip_transactions`), tanpa data dummy:
 * - Hanya menghitung transaksi yang benar-benar lunas (`payment_status = paid`)
 *   DAN berhasil diproses (`status = success`).
 * - Transaksi unpaid, pending, processing, awaiting_verification, failed, error,
 *   expired, maupun cancelled TIDAK dihitung.
 * - Nama pengguna selalu disensor melalui StorefrontTicker::maskName() agar tidak
 *   membocorkan data pribadi sensitif (nama lengkap, email, nomor HP, atau ID akun).
 * - Urutan deterministik & konsisten: total pembelian DESC, jumlah transaksi DESC,
 *   waktu transaksi pertama ASC.
 */
class LeaderboardBoard
{
    /** Jumlah baris teratas per periode. */
    public const TOP_N = 10;

    /**
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     rows: array<int, array{rank: int, name: string, transactions_count: int, amount: int}>
     * }>
     */
    public function periods(int $limit = self::TOP_N): array
    {
        $now = Carbon::now();

        return [
            [
                'key' => 'today',
                'label' => 'Hari Ini',
                'rows' => $this->rowsForRange($now->copy()->startOfDay(), $now->copy()->endOfDay(), $limit),
            ],
            [
                'key' => 'week',
                'label' => 'Minggu Ini',
                'rows' => $this->rowsForRange($now->copy()->startOfWeek(), $now->copy()->endOfWeek(), $limit),
            ],
            [
                'key' => 'month',
                'label' => 'Bulan Ini',
                'rows' => $this->rowsForRange($now->copy()->startOfMonth(), $now->copy()->endOfMonth(), $limit),
            ],
        ];
    }

    /**
     * Agregasi ranking pembeli berdasarkan transaksi lunas & sukses dalam rentang waktu.
     *
     * @return array<int, array{rank: int, name: string, transactions_count: int, amount: int}>
     */
    public function rowsForRange(Carbon $start, Carbon $end, int $limit = self::TOP_N): array
    {
        $limit = max(1, min(50, $limit));

        $aggregated = VipTransaction::query()
            ->leftJoin('customers', 'customers.id', '=', 'vip_transactions.customer_id')
            ->where('vip_transactions.payment_status', VipTransaction::PAY_PAID)
            ->where('vip_transactions.status', VipTransaction::STATUS_SUCCESS)
            ->whereBetween('vip_transactions.created_at', [$start, $end])
            ->selectRaw("
                vip_transactions.customer_id as customer_id,
                LOWER(TRIM(COALESCE(vip_transactions.customer_email, ''))) as norm_email,
                TRIM(COALESCE(vip_transactions.customer_phone, '')) as norm_phone,
                MAX(COALESCE(NULLIF(TRIM(customers.name), ''), NULLIF(TRIM(vip_transactions.customer_name), ''), 'Pelanggan')) as buyer_name,
                COUNT(vip_transactions.id) as transactions_count,
                SUM(vip_transactions.sell_price) as total_amount,
                MIN(vip_transactions.created_at) as first_trx_at
            ")
            ->groupByRaw("
                vip_transactions.customer_id,
                LOWER(TRIM(COALESCE(vip_transactions.customer_email, ''))),
                TRIM(COALESCE(vip_transactions.customer_phone, ''))
            ")
            ->orderByDesc('total_amount')
            ->orderByDesc('transactions_count')
            ->orderBy('first_trx_at')
            ->limit($limit * 3)
            ->get();

        // Gabungkan baris yang berasal dari member sama (mis. pernah ganti email/nomor)
        // atau guest dengan email sama, tetap tanpa menampilkan data pribadi mentah.
        $merged = [];
        foreach ($aggregated as $row) {
            $customerId = $row->customer_id !== null ? (int) $row->customer_id : null;
            $normEmail = (string) ($row->norm_email ?? '');
            $normPhone = (string) ($row->norm_phone ?? '');

            if ($customerId !== null) {
                $buyerKey = 'c:'.$customerId;
            } elseif ($normEmail !== '') {
                $buyerKey = 'e:'.$normEmail;
            } elseif ($normPhone !== '') {
                $buyerKey = 'p:'.$normPhone;
            } else {
                $buyerKey = 'n:'.strtolower((string) $row->buyer_name);
            }

            if (! isset($merged[$buyerKey])) {
                $merged[$buyerKey] = [
                    'raw_name' => (string) ($row->buyer_name ?: 'Pelanggan'),
                    'transactions_count' => 0,
                    'amount' => 0,
                    'first_trx_at' => (string) ($row->first_trx_at ?? ''),
                ];
            }

            $merged[$buyerKey]['transactions_count'] += (int) $row->transactions_count;
            $merged[$buyerKey]['amount'] += (int) $row->total_amount;

            $candidateTime = (string) ($row->first_trx_at ?? '');
            if ($candidateTime !== '' && ($merged[$buyerKey]['first_trx_at'] === '' || $candidateTime < $merged[$buyerKey]['first_trx_at'])) {
                $merged[$buyerKey]['first_trx_at'] = $candidateTime;
            }
        }

        usort($merged, static function (array $a, array $b): int {
            return ($b['amount'] <=> $a['amount'])
                ?: ($b['transactions_count'] <=> $a['transactions_count'])
                ?: strcmp($a['first_trx_at'], $b['first_trx_at']);
        });

        $top = array_slice($merged, 0, $limit);
        $rows = [];

        foreach ($top as $index => $entry) {
            $rows[] = [
                'rank' => $index + 1,
                'name' => StorefrontTicker::maskName($entry['raw_name']),
                'transactions_count' => $entry['transactions_count'],
                'amount' => $entry['amount'],
            ];
        }

        return $rows;
    }
}
