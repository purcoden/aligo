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

    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     rows: array<int, array{rank: int, name: string, transactions_count: int, amount: int}>
     * }>
     */
    public function periods(int $limit = self::TOP_N): array
    {
        return [
            [
                'key' => 'top_amount',
                'label' => 'Top 10 Pembelian Terbanyak',
                'rows' => $this->rowsForRange(null, null, $limit, 'amount'),
            ],
            [
                'key' => 'top_transactions',
                'label' => 'Top 10 Customer Teratas',
                'rows' => $this->rowsForRange(null, null, $limit, 'transactions'),
            ],
            [
                'key' => 'highest_single',
                'label' => 'Top 10 Pembelian Tertinggi',
                'rows' => $this->rowsForRange(null, null, $limit, 'highest'),
            ],
        ];
    }

    /**
     * Agregasi ranking pembeli berdasarkan transaksi lunas & sukses (ALL-TIME bila $start/$end null).
     *
     * @param  'amount'|'transactions'|'highest'  $sortBy
     * @return array<int, array{rank: int, name: string, transactions_count: int, amount: int}>
     */
    public function rowsForRange(?Carbon $start = null, ?Carbon $end = null, int $limit = self::TOP_N, string $sortBy = 'amount'): array
    {
        $limit = max(1, min(50, $limit));

        $query = VipTransaction::query()
            ->leftJoin('customers', 'customers.id', '=', \Illuminate\Support\Facades\DB::raw('COALESCE(vip_transactions.customer_id, vip_transactions.matched_customer_id)'))
            ->whereIn('vip_transactions.payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL])
            ->where('vip_transactions.status', VipTransaction::STATUS_SUCCESS);

        if ($start !== null && $end !== null) {
            $query->whereBetween('vip_transactions.created_at', [$start, $end]);
        }

        $aggregated = $query
            ->selectRaw("
                COALESCE(vip_transactions.customer_id, vip_transactions.matched_customer_id) as customer_id,
                LOWER(TRIM(COALESCE(vip_transactions.customer_email, ''))) as norm_email,
                TRIM(COALESCE(vip_transactions.customer_phone, '')) as norm_phone,
                MAX(COALESCE(NULLIF(TRIM(customers.name), ''), NULLIF(TRIM(vip_transactions.customer_name), ''), 'Pelanggan')) as resolved_buyer_name,
                COUNT(vip_transactions.id) as transactions_count,
                SUM(vip_transactions.sell_price) as total_amount,
                MAX(vip_transactions.sell_price) as max_amount,
                MIN(vip_transactions.id) as first_trx_id,
                MIN(vip_transactions.created_at) as first_trx_at
            ")
            ->groupByRaw("
                COALESCE(vip_transactions.customer_id, vip_transactions.matched_customer_id),
                LOWER(TRIM(COALESCE(vip_transactions.customer_email, ''))),
                TRIM(COALESCE(vip_transactions.customer_phone, ''))
            ")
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
                // Jangan gunakan nama sebagai identifier customer: gunakan ID transaksi anonim.
                $buyerKey = 't:'.(int) ($row->first_trx_id ?? 0);
            }

            if (! isset($merged[$buyerKey])) {
                $merged[$buyerKey] = [
                    'buyer_key' => $buyerKey,
                    'raw_name' => (string) ($row->resolved_buyer_name ?: 'Pelanggan'),
                    'transactions_count' => 0,
                    'amount' => 0,
                    'max_amount' => 0,
                    'first_trx_at' => (string) ($row->first_trx_at ?? ''),
                ];
            }

            $merged[$buyerKey]['transactions_count'] += (int) $row->transactions_count;
            $merged[$buyerKey]['amount'] += (int) $row->total_amount;
            $merged[$buyerKey]['max_amount'] = max($merged[$buyerKey]['max_amount'], (int) ($row->max_amount ?? 0));

            $candidateTime = (string) ($row->first_trx_at ?? '');
            if ($candidateTime !== '' && ($merged[$buyerKey]['first_trx_at'] === '' || $candidateTime < $merged[$buyerKey]['first_trx_at'])) {
                $merged[$buyerKey]['first_trx_at'] = $candidateTime;
            }
        }

        usort($merged, static function (array $a, array $b) use ($sortBy): int {
            if ($sortBy === 'transactions') {
                return ($b['transactions_count'] <=> $a['transactions_count'])
                    ?: ($b['amount'] <=> $a['amount'])
                    ?: strcmp($a['first_trx_at'], $b['first_trx_at']);
            }

            if ($sortBy === 'highest') {
                return ($b['max_amount'] <=> $a['max_amount'])
                    ?: ($b['amount'] <=> $a['amount'])
                    ?: strcmp($a['first_trx_at'], $b['first_trx_at']);
            }

            return ($b['amount'] <=> $a['amount'])
                ?: ($b['transactions_count'] <=> $a['transactions_count'])
                ?: strcmp($a['first_trx_at'], $b['first_trx_at']);
        });

        $top = array_slice($merged, 0, $limit);
        $rows = [];

        foreach ($top as $index => $entry) {
            $rows[] = [
                'rank' => $index + 1,
                'name' => self::lightMaskName($entry['raw_name']),
                'transactions_count' => $entry['transactions_count'],
                'amount' => $sortBy === 'highest' ? $entry['max_amount'] : $entry['amount'],
            ];
        }

        return $rows;
    }

    /**
     * Masking ringan nama customer leaderboard:
     * - Multi-kata: maks. 3 karakter awal diganti "***", bagian belakang dipertahankan
     *   (mis. "Achmad Gozali" -> "***mad Gozali", "Ade Setiawan" -> "*** Setiawan").
     * - Satu kata: tampilkan 3 karakter awal + "***" (mis. "julaiha" -> "jul***").
     */
    public static function lightMaskName(string $name): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($clean === '') {
            return 'Pel***';
        }

        $parts = explode(' ', $clean);
        if (count($parts) === 1) {
            $len = mb_strlen($clean);
            $keep = $len > 3 ? 3 : max(1, $len - 1);

            return mb_substr($clean, 0, $keep) . '***';
        }

        $first = $parts[0];
        $rest = implode(' ', array_slice($parts, 1));
        $firstLen = mb_strlen($first);
        $maskedFirst = $firstLen > 3 ? '***' . mb_substr($first, 3) : '***';

        return $maskedFirst . ' ' . $rest;
    }
}
