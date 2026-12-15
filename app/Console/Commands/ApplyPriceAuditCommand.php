<?php

namespace App\Console\Commands;

use App\Models\VipService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Terapkan hasil audit harga (folder docs/audit-harga-TANGGAL, berkas rekomendasi_harga_produk.csv dan _sosmed.csv) ke
 * tabel vip_services: nonaktifkan produk kosong dan set harga jual.
 *
 * Aturan:
 *  - Default DRY-RUN. Tulis ke DB hanya dengan --apply.
 *  - Harga modal (price_basic/premium/special) TIDAK pernah disentuh.
 *  - Kolom yang diubah: is_active, sell_price, dan margin_type/margin_value.
 *    sell_price diturunkan dari margin (VipService::calculateSellPrice() dan
 *    ServiceCatalogSync::recalculateSellPrices() menimpanya tiap simpan/sync),
 *    jadi agar harga tidak kembali sendiri, margin dipindah ke `flat` sebesar
 *    (harga jual - modal). Konsekuensi: bila modal provider berubah, harga jual
 *    ikut bergeser dengan selisih rupiah tetap.
 *  - Produk yang harga rekomendasinya di bawah modal saat ini TIDAK diubah
 *    harganya (hanya ditandai di laporan).
 *  - Produk yang tidak ada di CSV tidak disentuh (dicatat di laporan).
 *  - Sosmed: harga yang diterapkan adalah harga PER 1000 (jual_per1000_normal).
 *  - Backup penuh tabel (CSV) dibuat sebelum penulisan; semua perubahan dalam
 *    satu transaksi dan diverifikasi ulang sebelum commit.
 */
class ApplyPriceAuditCommand extends Command
{
    protected $signature = 'prices:apply-audit
        {--apply : Tulis perubahan ke database (default: dry-run)}
        {--kind=all : game | prepaid | social | all}
        {--dir=docs/audit-harga-2026-09-24 : Folder berisi rekomendasi_harga_produk.csv & rekomendasi_harga_sosmed.csv}
        {--samples=5 : Jumlah contoh sebelum -> sesudah per katalog}
        {--report= : Berkas laporan markdown (default: <dir>/laporan-<mode>-<kind>.md)}
        {--backup-dir= : Folder backup (default: storage/app/backups)}
        {--activate-available : Aktifkan juga produk berstatus Tersedia yang sedang nonaktif}
        {--include-unlisted : Untuk game & prepaid, beri juga harga produk yang tidak ada di CSV (rumus skenario Normal dari modal saat ini; aktif maupun nonaktif, status tidak diubah)}';

    protected $description = 'Terapkan rekomendasi harga & status dari CSV audit ke vip_services (dry-run default)';

    private const KINDS = ['game', 'prepaid', 'social'];
    private const STREAMING_RE = '/netflix|spotify|prime video|bstation|canva|capcut|gemini|iqiyi|vidio|vision plus|viu|wetv|youtube|alight motion|streaming/i';
    private const PPOB_KNOWN_RE = '/pulsa|paket|telepon|sms|token|pln|e-?money|saldo|internasional|data|listrik/i';
    private const MAX_MARGIN = 10000000; // sama dengan validasi VipServiceController::update()

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $kindOpt = (string) $this->option('kind');
        $kinds = $kindOpt === 'all' ? self::KINDS : [$kindOpt];

        foreach ($kinds as $kind) {
            if (!in_array($kind, self::KINDS, true)) {
                $this->error("Katalog tidak dikenal: {$kind}");

                return self::FAILURE;
            }
        }

        $dir = $this->path((string) $this->option('dir'));

        try {
            $csv = $this->loadCsv($dir);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $baseCol = VipService::baseColumn();
        $step = (int) config('vipayment.price_rounding', 0);
        $this->line(sprintf('Mode: <options=bold>%s</> | katalog: %s | basis modal: %s | pembulatan: %s',
            $apply ? 'APPLY' : 'DRY-RUN', implode(', ', $kinds), $baseCol, $step > 1 ? "Rp{$step}" : 'tanpa'));

        $plans = [];

        foreach ($kinds as $kind) {
            $plans[$kind] = $this->plan($kind, $csv[$kind] ?? [], $baseCol, $step);
            $this->summarize($kind, $plans[$kind]);
        }

        $reportPath = $this->option('report')
            ? $this->path((string) $this->option('report'))
            : $dir . DIRECTORY_SEPARATOR . 'laporan-' . ($apply ? 'apply' : 'dry-run') . '-' . $kindOpt . '.md';

        if ($apply) {
            $backup = $this->backup($kinds);
            $this->info("Backup tersimpan: {$backup}");

            try {
                $this->write($plans);
            } catch (\Throwable $e) {
                $this->error('GAGAL, semua perubahan di-rollback: ' . $e->getMessage());

                return self::FAILURE;
            }

            $this->info('Selesai. Perubahan tersimpan.');
            $plans['_backup'] = $backup;
        } else {
            $this->newLine();
            $this->warn('DRY-RUN: tidak ada yang ditulis. Jalankan ulang dengan --apply setelah ditinjau.');
        }

        File::put($reportPath, $this->report($plans, $apply, $baseCol, $step));
        $this->line("Laporan: {$reportPath}");

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------
    // Rencana perubahan
    // ------------------------------------------------------------------

    /**
     * @param  array<int, array{code: string, price: int, status: string}> $rows
     * @return array<string, mixed>
     */
    private function plan(string $kind, array $rows, string $baseCol, int $step): array
    {
        $db = DB::table('vip_services')->where('provider', 'vipayment')->where('kind', $kind)->get()->keyBy('code');
        $seen = [];

        $p = [
            'csv' => count($rows), 'matched' => 0, 'not_found' => [], 'below_hpp' => [], 'skipped' => [],
            'changes' => [], 'deactivate' => 0, 'activate' => 0, 'price_changed' => 0, 'unchanged' => 0,
            'available_but_inactive' => 0, 'not_in_csv' => [], 'db_total' => $db->count(), 'min_le_10' => [],
            'unlisted' => ['total' => 0, 'applied' => 0, 'skipped' => [], 'ambiguous' => [], 'by_group' => [], 'samples' => []],
        ];

        foreach ($rows as $r) {
            $seen[$r['code']] = true;
            $row = $db->get($r['code']);

            if ($row === null) {
                $p['not_found'][] = $r['code'];

                continue;
            }

            $p['matched']++;
            $base = (int) $row->{$baseCol};
            $target = $r['price'];
            $margin = $target - $base;
            $change = ['id' => $row->id, 'code' => $row->code, 'category' => $row->category, 'name' => $row->name,
                'old_price' => (int) $row->sell_price, 'new_price' => (int) $row->sell_price, 'base' => $base,
                'old_active' => (bool) $row->is_active, 'new_active' => (bool) $row->is_active,
                'margin_type' => $row->margin_type, 'margin_value' => (float) $row->margin_value,
                'new_margin_type' => $row->margin_type, 'new_margin_value' => (float) $row->margin_value, 'price_applied' => false];

            $min = data_get(json_decode((string) $row->meta, true), 'min');
            if ($kind === 'social' && $min !== null && (int) $min <= 10) {
                $p['min_le_10'][] = [$row->code, $row->name, (int) $min];
            }

            // Status: hanya produk kosong di CSV yang dinonaktifkan.
            if ($r['status'] !== 'Tersedia') {
                if ($row->is_active) {
                    $change['new_active'] = false;
                    $p['deactivate']++;
                }
            } elseif (!$row->is_active) {
                $p['available_but_inactive']++;

                if ($this->option('activate-available')) {
                    $change['new_active'] = true;
                    $p['activate']++;
                }
            }

            // Harga.
            if ($base <= 0) {
                $p['skipped'][] = [$row->code, 'modal 0 / belum tersinkron'];
            } elseif ($target < $base) {
                $p['below_hpp'][] = [$row->code, $row->name, $base, $target];
            } elseif ($margin > self::MAX_MARGIN) {
                $p['skipped'][] = [$row->code, 'margin melebihi batas ' . self::MAX_MARGIN];
            } elseif ($step > 1 && $target % $step !== 0) {
                $p['skipped'][] = [$row->code, "harga {$target} bukan kelipatan pembulatan Rp{$step}"];
            } else {
                $change['new_price'] = $target;
                $change['new_margin_type'] = 'flat';
                $change['new_margin_value'] = (float) $margin;
                $change['price_applied'] = true;

                if ($change['old_price'] !== $target) {
                    $p['price_changed']++;
                }
            }

            $dirty = $change['new_price'] !== $change['old_price']
                || $change['new_active'] !== $change['old_active']
                || $change['new_margin_type'] !== $change['margin_type']
                || abs($change['new_margin_value'] - $change['margin_value']) > 0.001;

            if ($dirty) {
                $p['changes'][] = $change;
            } else {
                $p['unchanged']++;
            }
        }

        foreach ($db as $code => $row) {
            if (!isset($seen[$code])) {
                $p['not_in_csv'][] = [$code, $row->status, (bool) $row->is_active];

                if ($this->option('include-unlisted') && $kind !== 'social') {
                    $this->planUnlisted($p, $kind, $row, $baseCol);
                }
            }
        }

        return $p;
    }

    /**
     * Harga rekomendasi untuk produk di luar CSV: rumus skenario Normal audit
     * dari modal saat ini. Status aktif & modal tidak diubah.
     *
     * @param array<string, mixed> $p
     */
    private function planUnlisted(array &$p, string $kind, object $row, string $baseCol): void
    {
        $u = &$p['unlisted'];
        $u['total']++;
        $base = (int) $row->{$baseCol};
        $category = (string) $row->category;

        if ($base <= 0) {
            $u['skipped'][] = [$row->code, 'modal 0 / belum tersinkron'];

            return;
        }

        if (preg_match(self::STREAMING_RE, $category) === 1) {
            $group = 'streaming';
            $target = $base + max(1500, (int) ceil($base * 0.06));
        } elseif ($kind === 'game') {
            $group = 'game/voucher';
            $target = $this->ceil100($base + max(500, (int) ceil($base * 0.03)));
        } else {
            $group = 'pulsa/ppob';
            $target = $this->ceil100($base + max(500, (int) ceil($base * 0.01)));

            if (preg_match(self::PPOB_KNOWN_RE, $category . ' ' . $row->name) !== 1) {
                $u['ambiguous'][] = [$row->code, $category, $row->name];
            }
        }

        $margin = $target - $base;

        if ($margin > self::MAX_MARGIN) {
            $u['skipped'][] = [$row->code, 'margin melebihi batas ' . self::MAX_MARGIN];

            return;
        }

        $u['by_group'][$group] = ($u['by_group'][$group] ?? 0) + 1;
        $u['applied']++;

        $change = ['id' => $row->id, 'code' => $row->code, 'category' => $category, 'name' => $row->name,
            'old_price' => (int) $row->sell_price, 'new_price' => $target, 'base' => $base,
            'old_active' => (bool) $row->is_active, 'new_active' => (bool) $row->is_active,
            'margin_type' => $row->margin_type, 'margin_value' => (float) $row->margin_value,
            'new_margin_type' => 'flat', 'new_margin_value' => (float) $margin, 'price_applied' => true];

        $dirty = $change['new_price'] !== $change['old_price']
            || $change['margin_type'] !== 'flat'
            || abs($change['new_margin_value'] - $change['margin_value']) > 0.001;

        if (!$dirty) {
            $p['unchanged']++;

            return;
        }

        $p['changes'][] = $change;

        if (count($u['samples']) < 10) {
            $u['samples'][] = $change + ['group' => $group];
        }
    }

    private function ceil100(int $v): int
    {
        return (int) (ceil($v / 100) * 100);
    }

    /** @param array<string, mixed> $p */
    private function summarize(string $kind, array $p): void
    {
        $this->newLine();
        $this->line("<options=bold>== {$kind} ==</>");
        $this->table(['Item', 'Jumlah'], [
            ['Baris CSV', $p['csv']],
            ['Cocok dengan DB', $p['matched']],
            ['CSV tidak ditemukan di DB', count($p['not_found'])],
            ['Produk DB tidak ada di CSV (tidak diubah)', count($p['not_in_csv'])],
            ['Dinonaktifkan', $p['deactivate']],
            ['Diaktifkan', $p['activate']],
            ['Tersedia tapi nonaktif' . ($this->option('activate-available') ? '' : ' (dibiarkan)'), $p['available_but_inactive']],
            ['Harga jual berubah', $p['price_changed']],
            ['Harga rekomendasi < modal (tidak diterapkan)', count($p['below_hpp'])],
            ['Dilewati (alasan lain)', count($p['skipped'])],
            ['Baris yang ditulis (harga/status/margin)', count($p['changes'])],
            ['Tanpa perubahan', $p['unchanged']],
            ...($kind === 'social' ? [['Layanan minimum order <= 10 unit', count($p['min_le_10'])]] : []),
        ]);

        if ($this->option('include-unlisted') && $kind !== 'social') {
            $u = $p['unlisted'];
            $this->line("Produk di luar CSV (--include-unlisted): {$u['total']} | diterapkan: {$u['applied']} | dilewati: " . count($u['skipped'])
                . ' | ambigu (pakai rumus PPOB): ' . count($u['ambiguous']));
            $this->line('Per kelompok: ' . (collect($u['by_group'])->map(fn($n, $g) => "{$g}={$n}")->implode(', ') ?: '-'));

            if ($u['samples']) {
                $this->table(['Kode', 'Kelompok', 'Nama', 'Modal', 'Harga'], collect($u['samples'])->map(fn($c) => [
                    $c['code'], $c['group'], mb_substr((string) $c['name'], 0, 28), number_format($c['base'], 0, ',', '.'),
                    number_format($c['old_price'], 0, ',', '.') . ' -> ' . number_format($c['new_price'], 0, ',', '.'),
                ])->all());
            }
        }

        $samples = collect($p['changes'])->filter(fn($c) => $c['price_applied'] || $c['new_active'] !== $c['old_active'])
            ->take((int) $this->option('samples'));

        if ($samples->isNotEmpty()) {
            $this->table(['Kode', 'Nama', 'Harga', 'Aktif'], $samples->map(fn($c) => [
                $c['code'], mb_substr((string) $c['name'], 0, 28),
                number_format($c['old_price'], 0, ',', '.') . ' -> ' . number_format($c['new_price'], 0, ',', '.'),
                ($c['old_active'] ? 'on' : 'off') . ' -> ' . ($c['new_active'] ? 'on' : 'off'),
            ])->all());
        }
    }

    // ------------------------------------------------------------------
    // Backup, tulis, laporan
    // ------------------------------------------------------------------

    /** @param array<int, string> $kinds */
    private function backup(array $kinds): string
    {
        $dir = $this->option('backup-dir') ? $this->path((string) $this->option('backup-dir')) : storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $file = $dir . DIRECTORY_SEPARATOR . 'vip_services_before_price_audit_' . date('Ymd_His') . '.csv';

        $fh = fopen($file, 'w');
        $count = 0;
        $header = false;

        DB::table('vip_services')->whereIn('kind', $kinds)->orderBy('id')->chunk(500, function ($rows) use ($fh, &$count, &$header) {
            foreach ($rows as $row) {
                $arr = (array) $row;

                if (!$header) {
                    fputcsv($fh, array_keys($arr));
                    $header = true;
                }

                fputcsv($fh, $arr);
                $count++;
            }
        });

        fclose($fh);

        $expected = DB::table('vip_services')->whereIn('kind', $kinds)->count();

        if ($count !== $expected || $count === 0) {
            throw new RuntimeException("Backup tidak lengkap ({$count}/{$expected}); proses dihentikan sebelum menulis apa pun.");
        }

        return $file;
    }

    /** @param array<string, array<string, mixed>> $plans */
    private function write(array $plans): void
    {
        DB::transaction(function () use ($plans) {
            foreach ($plans as $kind => $p) {
                foreach ($p['changes'] as $c) {
                    $update = ['is_active' => $c['new_active']];

                    if ($c['price_applied']) {
                        $update += [
                            'margin_type' => $c['new_margin_type'],
                            'margin_value' => $c['new_margin_value'],
                            'sell_price' => $c['new_price'],
                        ];
                    }

                    // Query builder (bukan Eloquent): hook saving() milik VipService
                    // akan menghitung ulang sell_price dari margin dan bisa
                    // menimpa nilai yang dimaksud.
                    DB::table('vip_services')->where('id', $c['id'])->update($update);
                }

                // Verifikasi ulang sebelum commit.
                foreach (array_chunk($p['changes'], 500) as $chunk) {
                    $rows = DB::table('vip_services')->whereIn('id', array_column($chunk, 'id'))->get()->keyBy('id');

                    foreach ($chunk as $c) {
                        $row = $rows[$c['id']];

                        if ((int) $row->sell_price !== $c['new_price'] || (bool) $row->is_active !== $c['new_active']) {
                            throw new RuntimeException("Verifikasi gagal untuk {$kind}/{$c['code']}.");
                        }
                    }
                }
            }
        });
    }

    /** @param array<string, mixed> $plans */
    private function report(array $plans, bool $apply, string $baseCol, int $step): string
    {
        $o = ['# Laporan penerapan audit harga (' . ($apply ? 'APPLY' : 'DRY-RUN') . ')', '',
            'Dibuat: ' . date('Y-m-d H:i:s') . " | basis modal: `{$baseCol}` | pembulatan: {$step}", ''];

        if (isset($plans['_backup'])) {
            $o[] = 'Backup: `' . $plans['_backup'] . '`';
            $o[] = '';
        }

        foreach ($plans as $kind => $p) {
            if ($kind === '_backup') {
                continue;
            }

            $o[] = "## {$kind}";
            $o[] = '';
            $o[] = "- Baris CSV: {$p['csv']} | cocok: {$p['matched']} | dinonaktifkan: {$p['deactivate']} | diaktifkan: {$p['activate']} | harga berubah: {$p['price_changed']} | tanpa perubahan: {$p['unchanged']}";
            $o[] = "- Produk DB tidak ada di CSV (tidak diubah): " . count($p['not_in_csv']) . " dari {$p['db_total']}";
            $o[] = '';
            $o[] = '### CSV tidak ditemukan di DB (' . count($p['not_found']) . ')';
            $o[] = $p['not_found'] ? '`' . implode('`, `', $p['not_found']) . '`' : '_tidak ada_';
            $o[] = '';
            $o[] = '### Harga rekomendasi di bawah modal saat ini - TIDAK diterapkan (' . count($p['below_hpp']) . ')';
            $o[] = '| Kode | Nama | Modal | Rekomendasi |';
            $o[] = '|---|---|---|---|';
            foreach ($p['below_hpp'] as [$code, $name, $base, $target]) {
                $o[] = "| {$code} | {$name} | {$base} | {$target} |";
            }
            $o[] = '';
            $o[] = '### Dilewati (' . count($p['skipped']) . ')';
            foreach ($p['skipped'] as [$code, $why]) {
                $o[] = "- {$code}: {$why}";
            }
            $o[] = '';

            if ($kind === 'social') {
                $o[] = '### Layanan dengan minimum order <= 10 unit (perlu minimum order) (' . count($p['min_le_10']) . ')';
                foreach ($p['min_le_10'] as [$code, $name, $min]) {
                    $o[] = "- {$code} - {$name} (min {$min})";
                }
                $o[] = '';
            }

            if ($this->option('include-unlisted') && $kind !== 'social') {
                $u = $p['unlisted'];
                $o[] = "### Produk di luar CSV yang diberi harga rumus Normal (--include-unlisted): {$u['applied']} dari {$u['total']}";
                $o[] = 'Per kelompok: ' . (collect($u['by_group'])->map(fn($n, $g) => "{$g}={$n}")->implode(', ') ?: '-');
                $o[] = '';
                $o[] = 'Dilewati: ' . ($u['skipped'] ? collect($u['skipped'])->map(fn($x) => "{$x[0]} ({$x[1]})")->implode(', ') : '_tidak ada_');
                $o[] = '';
                $o[] = 'Ambigu (kelompok tidak jelas, dipakai rumus PPOB) (' . count($u['ambiguous']) . '):';
                foreach ($u['ambiguous'] as [$code, $cat, $name]) {
                    $o[] = "- {$code} | {$cat} | {$name}";
                }
                $o[] = '';
            }

            $o[] = '### Produk DB tidak ada di CSV (kode, status provider, aktif)';
            $o[] = 'Total ' . count($p['not_in_csv']) . '. Ringkasan: ' . collect($p['not_in_csv'])
                ->groupBy(fn($x) => $x[1] . '/' . ($x[2] ? 'aktif' : 'nonaktif'))->map->count()->map(fn($n, $k) => "{$k}={$n}")->implode(', ');
            $o[] = '';
        }

        return implode("\n", $o) . "\n";
    }

    // ------------------------------------------------------------------
    // CSV
    // ------------------------------------------------------------------

    /** @return array<string, array<int, array{code: string, price: int, status: string}>> */
    private function loadCsv(string $dir): array
    {
        $out = ['game' => [], 'prepaid' => [], 'social' => []];

        foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'rekomendasi_harga_produk.csv') as $r) {
            $kind = $r['kelompok'] === 'Game & Streaming' ? 'game' : 'prepaid';
            $out[$kind][] = ['code' => $r['kode'], 'price' => (int) $r['harga_jual_rekomendasi'], 'status' => $r['status']];
        }

        foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'rekomendasi_harga_sosmed.csv') as $r) {
            $out['social'][] = ['code' => $r['id'], 'price' => (int) $r['jual_per1000_normal'], 'status' => $r['status']];
        }

        return $out;
    }

    /** @return \Generator<int, array<string, string>> */
    private function readCsv(string $file): \Generator
    {
        if (!is_file($file)) {
            throw new RuntimeException("Berkas tidak ditemukan: {$file}");
        }

        $fh = fopen($file, 'r');
        $header = fgetcsv($fh, 0, ',', '"', '');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if (count($row) < count($header)) {
                continue;
            }

            yield array_combine($header, array_slice($row, 0, count($header)));
        }

        fclose($fh);
    }

    private function path(string $p): string
    {
        return preg_match('~^([a-zA-Z]:[\\\\/]|/)~', $p) ? $p : base_path($p);
    }
}
