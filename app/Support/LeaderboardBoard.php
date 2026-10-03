<?php

namespace App\Support;

/**
 * Papan peringkat "pembeli teraktif" untuk halaman /leaderboard.
 *
 * SUMBER DATA SAAT INI: dihasilkan di dalam kelas ini (bukan tabel transaksi),
 * dan MEMANG disepakati tetap dummy — tidak membaca atau mengubah data
 * customer asli. Nama diambil dari NAMES (nama depan umum + alias/nick yang
 * aman, tanpa data pribadi nyata) dan DISENSOR di layer tampilan lewat
 * StorefrontTicker::maskName() — aturan sama dengan ticker order.
 *
 * Angka DETERMINISTIK per periode — setiap baris diturunkan dari hash kunci
 * periode ('today:2026-09-10', 'week:2026-W37', 'month:2026-09'), bukan dari
 * RNG global — jadi tidak berubah tiap refresh. NAMA lebih sering berganti:
 * dipilih dari hash tanggal HARI INI (+ kunci periode, supaya tiga tab tidak
 * identik), jadi berganti otomatis tiap hari tetapi stabil sepanjang hari.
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
     * Nama tampilan dummy: campuran nama depan umum dan alias/nick non-manusia
     * yang aman (casing divariasikan di varyCase()). SENGAJA hanya satu kata dan tanpa nama belakang, supaya tidak
     * pernah menyerupai identitas nyata. Disensor oleh maskName() saat tampil.
     */
    private const NAMES = [
        'Raka', 'Naya', 'Kuro', 'Pixel', 'Nova', 'Rin', 'Arka', 'Luna',
        'Zeno', 'Kai', 'Mika', 'Rafa', 'Nara', 'Sora', 'Vero', 'Dika', 'Alea',
        'Bimo', 'Cleo', 'Dara', 'Ezra', 'Fino', 'Gaia', 'Hana', 'Ivan',
        'Juno', 'Kayla', 'Lio', 'Mira', 'Nino', 'Oren', 'Pia', 'Qira', 'Rexa',
        'Sena', 'Tora', 'Uno', 'Vika', 'Wira', 'Xena', 'Yuki', 'Zara',
        'Astra', 'Blaze', 'Comet', 'Dusk', 'Echo', 'Fable', 'Glitch', 'Haze',
        'Ion', 'Jet', 'Koda', 'Lumi', 'Mochi', 'Neo', 'Orbit', 'Pico',
        'Quark', 'Ryo', 'Saga', 'Taro', 'Umbra', 'Vex', 'Wisp', 'Xeno',
        'Yoru', 'Zephyr', 'Ayu', 'Bayu', 'Citra', 'Dimas', 'Eka', 'Fajar',
        'Gita', 'Hafiz', 'Intan', 'Joko', 'Kirana', 'Lala', 'Maya', 'Nabil',
        'Oki', 'Putri', 'Reza', 'Salsa', 'Tari', 'Udin', 'Vina', 'Wulan',
        'Yoga', 'Zaki', 'Alvin', 'Bella', 'Chandra', 'Dewi', 'Elang', 'Farel',
    ];

    /**
     * @return array<int, array{key: string, label: string, rows: array<int, array{rank: int, name: string, amount: int}>}>
     */
    public function periods(): array
    {
        return [
            ['key' => 'today', 'label' => 'Hari Ini',   'rows' => $this->rows($this->seed('today'), 'today')],
            ['key' => 'week',  'label' => 'Minggu Ini', 'rows' => $this->rows($this->seed('week'), 'week')],
            ['key' => 'month', 'label' => 'Bulan Ini',  'rows' => $this->rows($this->seed('month'), 'month')],
        ];
    }

    /** Kunci periode -> integer seed. Kunci ikut berganti saat periodenya lewat. */
    private function seed(string $period): int
    {
        $key = match ($period) {
            'today' => 'today:' . now()->format('Y-m-d'),
            'week'  => 'week:' . now()->format('o-\WW'),   // tahun-ISO + minggu-ISO
            'month' => 'month:' . now()->format('Y-m'),
            default => $period,
        };

        return (int) crc32($key);
    }

    /**
     * @return array<int, array{rank: int, name: string, amount: int}>
     */
    private function rows(int $seed, string $period): array
    {
        $nameSeed = (int) crc32('names:' . $period . ':' . now()->format('Y-m-d'));
        $names    = $this->pickNames($nameSeed);
        $amounts = $this->amounts($seed);

        $rows = [];
        for ($i = 0; $i < self::TOP_N; $i++) {
            $rows[] = [
                'rank'   => $i + 1,
                'name'   => StorefrontTicker::maskName($this->varyCase($names[$i], $nameSeed)),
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
     * 10 nama unik, diambil dari NAMES apa adanya; sensor dilakukan di rows().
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
     * Variasi casing deterministik per (nama, hari) supaya tidak semuanya
     * Title Case: ~45% apa adanya (Raka), ~30% huruf kecil (naya), ~13%
     * KAPITAL (NOVA), ~12% campuran (aLEx: huruf pertama kecil, sisanya
     * kapital). Dipanggil SEBELUM sensor, jadi casing yang tampil ikut
     * terjaga oleh maskName().
     */
    private function varyCase(string $name, int $seed): string
    {
        $roll = $this->between($seed, 'case:' . $name, 0, 99);

        return match (true) {
            $roll < 45 => $name,
            $roll < 75 => mb_strtolower($name),
            $roll < 88 => mb_strtoupper($name),
            default    => mb_strtolower(mb_substr($name, 0, 1)) . mb_strtoupper(mb_substr($name, 1)),
        };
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
