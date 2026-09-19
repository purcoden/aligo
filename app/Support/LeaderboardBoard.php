<?php

namespace App\Support;

/**
 * Papan peringkat "pembeli teraktif" untuk halaman /leaderboard.
 *
 * SUMBER DATA SAAT INI: dihasilkan di dalam kelas ini (bukan tabel transaksi),
 * dan MEMANG disepakati tetap dummy — bukan bukti sosial dari transaksi nyata
 * seperti App\Support\StorefrontTicker, jadi nama di sini TIDAK disensor.
 * Angkanya DETERMINISTIK per periode — setiap baris diturunkan dari hash
 * kunci periode ('today:2026-09-10', 'week:2026-W37', 'month:2026-09'),
 * bukan dari RNG global — jadi tidak berubah tiap refresh tetapi otomatis
 * bergeser (dan tampak acak) begitu harinya/minggunya/bulannya berganti.
 *
 * KONTRAK OUTPUT sengaja dibuat sama seperti hasil agregasi transaksi asli
 * (rank, name, amount) supaya nanti tinggal mengganti isi rows()/periods()
 * dengan query App\Models\VipTransaction tanpa menyentuh view atau controller:
 *
 *   VipTransaction::query()
 *       ->where('payment_status', VipTransaction::PAY_PAID)
 *       ->whereBetween('created_at', [$start, $end])
 *       ->selectRaw('COALESCE(customer_id, CONCAT("g:", customer_email)) as buyer,
 *                    MAX(customer_name) as customer_name, SUM(payment_amount) as total')
 *       ->groupBy('buyer')->orderByDesc('total')->limit(self::TOP_N)->get()
 *       ->map(fn ($r, $i) => ['rank' => $i + 1, 'name' => $r->customer_name, 'amount' => (int) $r->total]);
 */
class LeaderboardBoard
{
    /** Jumlah baris per periode. */
    public const TOP_N = 10;

    /**
     * Batas nominal rank #1. Atasnya sengaja dipatok Rp2.500.000 — harga
     * produk ALIGO yang tersedia (bukan yang "custom"/kosong) jarang
     * menembus itu, jadi di atasnya sudah tidak masuk akal untuk satu
     * pembeli. Bawahnya dilonggarkan (bukan selalu dekat batas atas)
     * supaya "pembeli teratas hari ini" tidak selalu terasa sama besar.
     */
    private const RANK1_MAX = 2_500_000;

    private const RANK1_MIN = 350_000;

    /**
     * Nama tampilan siap-pakai — SENGAJA sudah dalam kapitalisasi apa
     * adanya (huruf kecil semua, Title Case, campuran, satu atau dua kata)
     * alih-alih dibentuk dari template "Depan I." yang seragam. Ini meniru
     * bagaimana orang benar-benar mengetik nama mereka sendiri di form.
     */
    private const NAMES = [
        'andi', 'Rina', 'fahmi', 'siti nur', 'Dewi Lestari', 'bagas', 'Putri',
        'M. Ridho', 'kiki', 'Ayu Wulandari', 'dimas prasetyo', 'Nadia', 'reza',
        'Sari Indah', 'yoga', 'Bayu Saputra', 'citra', 'Hendra', 'melati',
        'Aldi', 'salsa bila', 'doni', 'Rani', 'iqbal ramadhan', 'Tania',
        'galih', 'vina', 'Adit', 'wira kusuma', 'Kirana', 'arya', 'Lestari',
        'rifqi', 'Naufal Hakim', 'gita', 'ilham', 'Syifa', 'rendra', 'alya',
        'Bima Aditya', 'farhan', 'Nabila', 'rio', 'zahra amelia', 'Yusuf',
        'anisa', 'krisna', 'Maya', 'toni', 'Wahyu Nugroho', 'lia', 'Fikri',
        'santi', 'Agus P', 'nita', 'Eko Purnomo', 'dian', 'Ratna', 'ucup',
        'Gilang', 'sri wahyuni', 'Hafiz', 'meli', 'Rendi', 'dedi kurniawan',
        'ika', 'Faisal', 'nining', 'T. Firmansyah', 'oki', 'Devi Anggraini',
        'panji', 'Wulan', 'yudha', 'Fitriani', 'candra', 'Erlangga', 'novi',
        'Sandi', 'ita', 'Rahmat Hidayat', 'wawan', 'Indri', 'jefri', 'Mega',
        'lutfi', 'Cahya', 'bella', 'Firman', 'susi handayani', 'Okta',
        'nanda aulia', 'Yudi', 'tari', 'Bram', 'sinta', 'Adam Maulana',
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
     * jaminan selalu lebih kecil dari baris di atasnya. Rank #1 <= RANK1_MAX
     * secara konstruksi (di-clamp, bukan cuma diandalkan dari batas atas
     * `between()`) karena naturalAmount() bisa menambah jitter yang
     * mendorongnya sedikit melewati batas. Pembulatan lewat naturalAmount()
     * supaya tidak semua baris berakhiran "000" seperti kelipatan ribuan
     * yang kaku.
     *
     * @return array<int, int>
     */
    private function amounts(int $seed): array
    {
        $amounts = [];
        $amounts[0] = min(
            $this->naturalAmount(
                $this->between($seed, 'r0', self::RANK1_MIN, self::RANK1_MAX),
                $seed,
                'r0'
            ),
            self::RANK1_MAX
        );

        for ($i = 1; $i < self::TOP_N; $i++) {
            $prev = $amounts[$i - 1];

            $factorLow  = 55 + $i;                       // makin ke bawah, penurunannya bisa makin dalam
            $factorHigh = max($factorLow + 8, 92 - $i);
            $factor     = $this->between($seed, "f{$i}", $factorLow, $factorHigh) / 100;
            $jitter     = $this->between($seed, "j{$i}", -30_000, 30_000);

            $value = (int) round($prev * $factor) + $jitter;
            $value = $this->naturalAmount(max($value, 12_000), $seed, "v{$i}");

            // Jaga urutan tetap turun meski jitter/faktor sempat menaikkannya.
            if ($value >= $prev) {
                $value = $this->naturalAmount(
                    max($prev - $this->between($seed, "d{$i}", 8_000, 45_000), 10_000),
                    $seed,
                    "d{$i}"
                );
            }

            // Jaring pengaman terakhir, di luar jalur di atas: naturalAmount()
            // menambah jitter independen yang — dekat batas bawah, saat baris
            // ini dan baris sebelumnya sama-sama mepet floor — bisa membalik
            // urutan atau membuat nominalnya persis sama. Clamp ke
            // "maksimal prev-1" ini yang benar-benar menjamin strictly
            // descending & tanpa duplikat, bukan sekadar probabilitas kecil.
            $amounts[$i] = max(min($value, $prev - 1), 1);
        }

        return $amounts;
    }

    /**
     * 10 nama unik untuk satu periode, diambil langsung dari NAMES apa
     * adanya (tanpa disensor/diseragamkan kapitalisasinya).
     *
     * @return array<int, string>
     */
    private function pickNames(int $seed): array
    {
        $pool  = self::NAMES;
        $count = count($pool);

        // Fisher-Yates dengan sumber acak deterministik.
        for ($i = $count - 1; $i > 0; $i--) {
            $j = $this->between($seed, "s{$i}", 0, $i);
            [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
        }

        return array_slice($pool, 0, self::TOP_N);
    }

    /**
     * Bentuk nama ter-mask "Rizky A." — dipakai App\Support\StorefrontTicker
     * dan disiapkan di sini untuk saat sumber leaderboard pindah ke
     * customer_name asli (beda dari nama dummy di NAMES yang sengaja utuh).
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

    /**
     * Bulatkan ke ratusan terdekat, lalu ~40% baris diberi sisa tak-bulat
     * (mis. Rp54.013) supaya nominalnya tidak selalu rapi kelipatan ratus/
     * ribu seperti angka karangan — meniru variasi nominal transaksi asli
     * (biaya layanan, pembulatan kurs, dll ikut menggeser digit terakhir).
     */
    private function naturalAmount(int $value, int $seed, string $salt): int
    {
        $value  = max($value, 0);
        $coarse = (int) round($value / 100) * 100;

        if ($this->between($seed, $salt . '-fine', 0, 99) >= 40) {
            return $coarse;
        }

        $fine = $this->between($seed, $salt . '-cents', 1, 87);
        $sign = $this->between($seed, $salt . '-sign', 0, 1) === 1 ? 1 : -1;

        return max($coarse + ($fine * $sign), 100);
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
}
