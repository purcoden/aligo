<?php

namespace App\Support;

/**
 * Papan peringkat "pembeli teraktif" untuk halaman /leaderboard.
 *
 * SUMBER DATA SAAT INI: dihasilkan di dalam kelas ini (bukan tabel transaksi).
 * Angkanya DETERMINISTIK per periode — setiap baris diturunkan dari hash
 * kunci periode ('today:2026-09-10', 'week:2026-W37', 'month:2026-09'),
 * bukan dari RNG global — jadi tidak berubah tiap refresh tetapi otomatis
 * bergeser saat harinya/minggunya/bulannya berganti.
 *
 * KONTRAK OUTPUT sengaja dibuat sama seperti hasil agregasi transaksi asli
 * (rank, name ter-mask, amount) supaya nanti tinggal mengganti isi
 * rows()/periods() dengan query App\Models\VipTransaction tanpa menyentuh
 * view atau controller:
 *
 *   VipTransaction::query()
 *       ->where('payment_status', VipTransaction::PAY_PAID)
 *       ->whereBetween('created_at', [$start, $end])
 *       ->selectRaw('COALESCE(customer_id, CONCAT("g:", customer_email)) as buyer,
 *                    MAX(customer_name) as customer_name, SUM(payment_amount) as total')
 *       ->groupBy('buyer')->orderByDesc('total')->limit(self::TOP_N)->get()
 *       ->map(fn ($r, $i) => ['rank' => $i + 1, 'name' => self::maskName($r->customer_name), 'amount' => (int) $r->total]);
 */
class LeaderboardBoard
{
    /** Jumlah baris per periode. */
    public const TOP_N = 10;

    /** Batas atas belanja rank #1 (rupiah). */
    private const RANK1_MAX = 3_000_000;

    private const RANK1_MIN = 2_350_000;

    /** Nama depan + belakang — dipakai untuk membentuk nama ter-mask "Rizky A.". */
    private const FIRST_NAMES = [
        'Rizky', 'Nadia', 'Bagas', 'Fajar', 'Ayu', 'Dimas', 'Putri', 'Andi',
        'Sari', 'Yoga', 'Dewi', 'Reza', 'Intan', 'Fikri', 'Wulan', 'Bayu',
        'Citra', 'Hendra', 'Melati', 'Aldi', 'Salsa', 'Doni', 'Rani', 'Iqbal',
        'Tania', 'Galih', 'Vina', 'Adit', 'Wira', 'Kirana', 'Arya', 'Lestari',
        'Rifqi', 'Naufal', 'Gita', 'Ilham', 'Syifa', 'Rendra', 'Alya', 'Bima',
        'Farhan', 'Nabila', 'Rio', 'Zahra', 'Yusuf', 'Anisa', 'Krisna', 'Maya',
    ];

    private const LAST_INITIALS = [
        'A', 'B', 'C', 'D', 'F', 'G', 'H', 'K', 'L', 'M', 'N', 'P', 'R', 'S', 'T', 'W', 'Y', 'Z',
    ];

    /**
     * @return array<int, array{key: string, label: string, rows: array<int, array{rank: int, name: string, amount: int}>}>
     */
    public function periods(): array
    {
        return [
            ['key' => 'today', 'label' => 'Hari Ini',   'rows' => $this->rows($this->seed('today'))],
            ['key' => 'week',  'label' => 'Minggu Ini', 'rows' => $this->rows($this->seed('week'))],
            ['key' => 'month', 'label' => 'Bulan Ini',  'rows' => $this->rows($this->seed('month'))],
        ];
    }

    /** Kunci periode -> integer seed. Kunci ikut berganti saat periodenya lewat. */
    private function seed(string $period): int
    {
        $key = match ($period) {
            'today' => 'today:' . date('Y-m-d'),
            'week'  => 'week:' . date('o-\WW'),   // tahun-ISO + minggu-ISO
            'month' => 'month:' . date('Y-m'),
            default => $period,
        };

        return (int) crc32($key);
    }

    /**
     * @return array<int, array{rank: int, name: string, amount: int}>
     */
    private function rows(int $seed): array
    {
        $names   = $this->pickNames($seed);
        $amounts = $this->amounts($seed);

        $rows = [];
        for ($i = 0; $i < self::TOP_N; $i++) {
            $rows[] = [
                'rank'   => $i + 1,
                'name'   => $names[$i],
                'amount' => $amounts[$i],
            ];
        }

        return $rows;
    }

    /**
     * Deret menurun yang tidak rata: tiap baris = baris sebelumnya dikali
     * faktor acak (rentangnya melebar makin ke bawah) + sedikit jitter, dengan
     * jaminan selalu lebih kecil dari baris di atasnya. Rank #1 <= RANK1_MAX.
     *
     * @return array<int, int>
     */
    private function amounts(int $seed): array
    {
        $amounts = [];
        $amounts[0] = $this->roundTo(
            $this->between($seed, 'r0', self::RANK1_MIN, self::RANK1_MAX),
            5_000
        );

        for ($i = 1; $i < self::TOP_N; $i++) {
            $factorLow  = 58 + $i;                       // makin ke bawah, penurunannya bisa makin dalam
            $factorHigh = max($factorLow + 6, 90 - $i);
            $factor     = $this->between($seed, "f{$i}", $factorLow, $factorHigh) / 100;
            $jitter     = $this->between($seed, "j{$i}", -35_000, 35_000);

            $value = (int) round($amounts[$i - 1] * $factor) + $jitter;
            $value = $this->roundTo(max($value, 15_000), 1_000);

            // Jaga urutan tetap turun meski jitter/faktor sempat menaikkannya.
            if ($value >= $amounts[$i - 1]) {
                $value = $this->roundTo(
                    $amounts[$i - 1] - $this->between($seed, "d{$i}", 6_000, 40_000),
                    1_000
                );
            }

            $amounts[$i] = max($value, 12_000);
        }

        return $amounts;
    }

    /**
     * 10 nama ter-mask unik untuk satu periode. Nama depan dipilih tanpa
     * pengulangan; inisial belakang menempel deterministik.
     *
     * @return array<int, string>
     */
    private function pickNames(int $seed): array
    {
        $pool = self::FIRST_NAMES;
        $count = count($pool);

        // Fisher-Yates dengan sumber acak deterministik.
        for ($i = $count - 1; $i > 0; $i--) {
            $j = $this->between($seed, "s{$i}", 0, $i);
            [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
        }

        $names = [];
        for ($i = 0; $i < self::TOP_N; $i++) {
            $first   = $pool[$i];
            $initial = self::LAST_INITIALS[$this->between($seed, "i{$i}", 0, count(self::LAST_INITIALS) - 1)];
            $names[] = $first . ' ' . $initial . '.';
        }

        return $names;
    }

    /**
     * Bentuk nama ter-mask "Rizky A." — sama gaya dengan
     * App\Support\StorefrontTicker::maskName(). Dipakai nanti saat sumbernya
     * pindah ke customer_name asli.
     */
    public static function maskName(?string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $name)) ?: []));

        if ($parts === []) {
            return 'Pelanggan';
        }

        $first = mb_convert_case(mb_strtolower($parts[0]), MB_CASE_TITLE, 'UTF-8');

        return count($parts) > 1
            ? $first . ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) . '.'
            : $first;
    }

    /** Integer deterministik di [min, max] dari seed + salt. */
    private function between(int $seed, string $salt, int $min, int $max): int
    {
        if ($max <= $min) {
            return $min;
        }

        $h = crc32($seed . '|' . $salt);

        return $min + (int) ($h % ($max - $min + 1));
    }

    private function roundTo(int $value, int $step): int
    {
        return (int) (round($value / $step) * $step);
    }
}
