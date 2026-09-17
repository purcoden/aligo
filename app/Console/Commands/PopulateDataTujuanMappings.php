<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi service_categories.input_type + server_options dari mapping audit
 * "Data Tujuan" (database/data/data_tujuan_category_mappings.php).
 *
 * Aman dijalankan berulang: hanya mengisi kolom yang masih kosong. Nilai manual
 * yang sudah berbeda TIDAK ditimpa — dilaporkan saja. Kategori di luar mapping
 * (termasuk semua kategori REVIEW) tidak pernah disentuh.
 *
 * --overwrite : untuk kategori yang MEMANG ada di mapping tapi nilai di DB berbeda
 *   (mis. server_options hasil audit lama yang kini diperbaiki), timpa dengan nilai
 *   mapping. Tetap tidak pernah menyentuh kategori di luar mapping. Dipakai saat
 *   deploy hasil audit ulang.
 */
class PopulateDataTujuanMappings extends Command
{
    protected $signature = 'data-tujuan:populate
        {--dry-run : Tampilkan rencana perubahan tanpa menulis ke database}
        {--overwrite : Timpa input_type/server_options kategori mapping yang nilainya berbeda di DB}';

    protected $description = 'Populate service_categories.input_type & server_options dari mapping audit Data Tujuan';

    /** Preset yang boleh diisi command ini (config('vipayment.account_fields.presets')). */
    private const ALLOWED_INPUT_TYPES = [
        'game_id', 'game_id_zone', 'game_id_server', 'game_id_server_text', 'device_type',
        'email', 'email_profile', 'phone', 'pln', 'customer_id',
        'social_profile', 'social_content', 'social_live',
        'voucher_no_target', 'payment_link',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $overwrite = (bool) $this->option('overwrite');
        $mapping = $this->loadMapping();

        if ($mapping === null) {
            return self::FAILURE;
        }

        $plan = [
            'input_type_fill'        => [],
            'input_type_ok'          => [],
            'input_type_manual_diff' => [],
            'server_fill'            => [],
            'server_ok'             => [],
            'server_manual_diff'     => [],
            'not_found'             => [],
            'ambiguous'             => [],
        ];

        foreach ($mapping as $id => $row) {
            $category = ServiceCategory::find($id);

            if ($category === null) {
                $plan['not_found'][] = [$id, $row['name'], $row['input_type']];
                continue;
            }

            if (trim((string) $category->name) !== trim((string) $row['name'])) {
                $plan['ambiguous'][] = [$id, $category->name, $row['name']];
                continue;
            }

            // ---- input_type
            $currentType = $category->input_type !== null && $category->input_type !== ''
                ? $category->input_type
                : null;

            if ($currentType === null) {
                $plan['input_type_fill'][] = [$id, $category->name, '(null)', $row['input_type'], (bool) $category->is_active];
            } elseif ($currentType === $row['input_type']) {
                $plan['input_type_ok'][] = $id;
            } else {
                $plan['input_type_manual_diff'][] = [$id, $category->name, $currentType, $row['input_type']];
            }

            // ---- server_options
            if (isset($row['server_options'])) {
                $target = implode("\n", $row['server_options']);
                $current = trim((string) $category->server_options);

                if ($current === '') {
                    $plan['server_fill'][] = [$id, $category->name, str_replace("\n", ' | ', $target)];
                } elseif ($current === $target) {
                    $plan['server_ok'][] = $id;
                } else {
                    $plan['server_manual_diff'][] = [$id, $category->name, str_replace("\n", ' | ', $current)];
                }
            }
        }

        $this->renderPlan($plan, $mapping, $overwrite);

        if ($dryRun) {
            $this->newLine();
            $this->comment($overwrite
                ? 'DRY-RUN (--overwrite) — nilai "DILEWATI" di atas akan DITIMPA saat dijalankan tanpa --dry-run.'
                : 'DRY-RUN — tidak ada perubahan ditulis ke database.');

            return self::SUCCESS;
        }

        $typeOverwrite   = $overwrite ? $plan['input_type_manual_diff'] : [];
        $serverOverwrite = $overwrite ? $plan['server_manual_diff'] : [];

        if (
            $plan['input_type_fill'] === [] && $plan['server_fill'] === []
            && $typeOverwrite === [] && $serverOverwrite === []
        ) {
            $this->newLine();
            $this->info('Tidak ada yang perlu diisi — semua sudah sesuai.');

            return self::SUCCESS;
        }

        $applied = ['input_type' => 0, 'server_options' => 0, 'input_type_overwrite' => 0, 'server_overwrite' => 0];

        DB::transaction(function () use ($plan, $mapping, &$applied, $typeOverwrite, $serverOverwrite) {
            foreach ($plan['input_type_fill'] as [$id]) {
                ServiceCategory::whereKey($id)->update(['input_type' => $mapping[$id]['input_type']]);
                $applied['input_type']++;
            }

            foreach ($plan['server_fill'] as [$id]) {
                ServiceCategory::whereKey($id)->update([
                    'server_options' => implode("\n", $mapping[$id]['server_options']),
                ]);
                $applied['server_options']++;
            }

            foreach ($typeOverwrite as [$id]) {
                ServiceCategory::whereKey($id)->update(['input_type' => $mapping[$id]['input_type']]);
                $applied['input_type_overwrite']++;
            }

            foreach ($serverOverwrite as [$id]) {
                ServiceCategory::whereKey($id)->update([
                    'server_options' => implode("\n", $mapping[$id]['server_options']),
                ]);
                $applied['server_overwrite']++;
            }
        });

        $this->newLine();
        $this->info(sprintf(
            'Selesai. input_type diisi: %d | server_options diisi: %d | ditimpa (--overwrite): %d input_type + %d server_options | dilewati: %d',
            $applied['input_type'],
            $applied['server_options'],
            $applied['input_type_overwrite'],
            $applied['server_overwrite'],
            ($overwrite ? 0 : count($plan['input_type_manual_diff']) + count($plan['server_manual_diff'])),
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{name: string, input_type: string, server_options?: array<int, string>}>|null
     */
    private function loadMapping(): ?array
    {
        $path = database_path('data/data_tujuan_category_mappings.php');

        if (!is_file($path)) {
            $this->error("Berkas mapping tidak ditemukan: {$path}");

            return null;
        }

        $mapping = require $path;

        foreach ($mapping as $id => $row) {
            if (!is_int($id) || !isset($row['name'], $row['input_type'])) {
                $this->error("Baris mapping tidak valid pada kunci: " . var_export($id, true));

                return null;
            }

            if (!in_array($row['input_type'], self::ALLOWED_INPUT_TYPES, true)) {
                $this->error("input_type tidak diizinkan pada id {$id}: {$row['input_type']}");

                return null;
            }
        }

        return $mapping;
    }

    /**
     * @param array<string, array<int, mixed>> $plan
     * @param array<int, array<string, mixed>> $mapping
     */
    private function renderPlan(array $plan, array $mapping, bool $overwrite = false): void
    {
        if ($plan['input_type_fill'] !== []) {
            $this->newLine();
            $this->line('<info>input_type — akan diisi (lama → baru):</info>');
            $this->table(
                ['id', 'kategori', 'lama', 'baru', 'aktif'],
                array_map(
                    fn(array $r) => [$r[0], $r[1], $r[2], $r[3], $r[4] ? 'ya' : 'tidak'],
                    $plan['input_type_fill'],
                ),
            );
        }

        if ($plan['server_fill'] !== []) {
            $this->newLine();
            $this->line('<info>server_options — akan diisi:</info>');
            $this->table(['id', 'kategori', 'server_options (baru)'], $plan['server_fill']);
        }

        if ($plan['input_type_manual_diff'] !== []) {
            $this->newLine();
            $this->line($overwrite
                ? '<info>input_type — AKAN DITIMPA (--overwrite):</info>'
                : '<comment>input_type — DILEWATI (sudah ada nilai manual berbeda):</comment>');
            $this->table(['id', 'kategori', 'di DB', 'di mapping'], $plan['input_type_manual_diff']);
        }

        if ($plan['server_manual_diff'] !== []) {
            $this->newLine();
            $this->line($overwrite
                ? '<info>server_options — AKAN DITIMPA (--overwrite):</info>'
                : '<comment>server_options — DILEWATI (sudah ada nilai manual berbeda):</comment>');
            $this->table(['id', 'kategori', 'di DB'], $plan['server_manual_diff']);
        }

        if ($plan['ambiguous'] !== []) {
            $this->newLine();
            $this->line('<comment>AMBIGUOUS — DILEWATI (nama di DB tidak cocok mapping):</comment>');
            $this->table(['id', 'nama di DB', 'nama di mapping'], $plan['ambiguous']);
        }

        if ($plan['not_found'] !== []) {
            $this->newLine();
            $this->line('<comment>TIDAK DITEMUKAN di database (dilewati):</comment>');
            $this->table(['id', 'kategori', 'input_type'], $plan['not_found']);
        }

        $activeTotal = ServiceCategory::where('is_active', true)->count();
        $mappedActive = ServiceCategory::whereKey(array_keys($mapping))->where('is_active', true)->count();

        $this->newLine();
        $this->line('<info>Ringkasan:</info>');
        $this->table(['metrik', 'jumlah'], [
            ['mapping entries (non-REVIEW)', count($mapping)],
            ['input_type akan diisi', count($plan['input_type_fill'])],
            ['input_type sudah sesuai', count($plan['input_type_ok'])],
            ['input_type dilewati (nilai manual berbeda)', count($plan['input_type_manual_diff'])],
            ['server_options akan diisi', count($plan['server_fill'])],
            ['server_options sudah sesuai', count($plan['server_ok'])],
            ['server_options dilewati (nilai manual berbeda)', count($plan['server_manual_diff'])],
            ['kategori tidak ditemukan', count($plan['not_found'])],
            ['kategori ambiguous (nama beda)', count($plan['ambiguous'])],
            ['kategori aktif total (DB)', $activeTotal],
            ['kategori aktif TANPA mapping (tetap REVIEW/NULL)', max(0, $activeTotal - $mappedActive)],
        ]);
    }
}
