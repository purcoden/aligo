<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Uji beban voucher: banyak PROSES PHP berjalan serentak melawan voucher yang sama.
 * HANYA untuk database staging terisolasi (nama database harus mengandung "staging" atau "test");
 * ditolak di production. Data uji dibuat dengan awalan RACE dan dibersihkan dengan --cleanup.
 */
class VoucherRaceTestCommand extends Command
{
    protected $signature = 'vouchers:race-test
        {--confirm-staging : Wajib: konfirmasi bahwa ini database staging}
        {--workers=12 : Jumlah proses serentak per skenario}
        {--hold-ms=150 : Jeda sengaja antara pemeriksaan dan insert (memperlebar jendela balapan)}
        {--snapshot-first : Tiru pembacaan konsisten (snapshot) tabel lain sebelum voucher dikunci}
        {--scenario=* : Batasi skenario (A,B,C,D,E)}
        {--cleanup : Hapus data uji RACE sesudahnya}';

    protected $description = 'Uji paralel voucher (kuota, unique email/IP, kunci baris) pada database staging';

    public function handle(): int
    {
        $db = (string) DB::connection()->getDatabaseName();

        if (app()->isProduction() || !$this->option('confirm-staging') || !preg_match('/staging|test/i', $db) || DB::connection()->getDriverName() === 'sqlite') {
            $this->error("Ditolak: butuh --confirm-staging, bukan production, bukan SQLite, dan nama database mengandung 'staging'/'test' (sekarang: {$db}).");

            return self::FAILURE;
        }

        $n = max(2, (int) $this->option('workers'));
        $service = $this->fixture();
        $all = ['A', 'B', 'C', 'D', 'E'];
        $run = array_values(array_intersect($all, array_map('strtoupper', (array) $this->option('scenario')) ?: $all));
        $failed = 0;
        $rows = [];

        foreach ($run as $sc) {
            [$label, $quota, $args, $expect] = $this->scenario($sc, $n);
            $voucher = Voucher::create(['code' => 'RACE' . $sc . strtoupper(Str::random(5)), 'name' => 'race ' . $sc, 'type' => 'percent', 'value' => 10, 'min_purchase' => 0, 'quota' => $quota, 'is_active' => true]);

            $results = $this->fire($voucher->code, $service->id, $args);
            $ok = count(array_filter($results, fn ($r) => $r['ok']));
            $voucherFail = count(array_filter($results, fn ($r) => !$r['ok'] && ($r['kind'] ?? '') === 'voucher'));
            $errors = array_filter($results, fn ($r) => !$r['ok'] && ($r['kind'] ?? '') !== 'voucher');
            $active = VoucherRedemption::where('voucher_id', $voucher->id)->whereNull('released_at')->count();
            $dupEmail = DB::table('voucher_redemptions')->where('voucher_id', $voucher->id)->whereNotNull('active_email_key')->select('active_email_key')->groupBy('active_email_key')->havingRaw('count(*) > 1')->get()->count();
            $dupIp = DB::table('voucher_redemptions')->where('voucher_id', $voucher->id)->whereNotNull('active_ip_key')->select('active_ip_key')->groupBy('active_ip_key')->havingRaw('count(*) > 1')->get()->count();
            $orphanTrx = VipTransaction::where('reference', 'like', 'RACE-%')->where('vip_service_id', $service->id)->count();

            $pass = $ok === $expect && $active === $expect && $dupEmail === 0 && $dupIp === 0 && ($quota === null || $active <= $quota) && $errors === [];
            $failed += $pass ? 0 : 1;
            $rows[] = [$sc, $label, count($args), $quota ?? '-', $expect, $ok, $voucherFail, count($errors), $active, $dupEmail + $dupIp, $pass ? 'LULUS' : 'GAGAL'];

            foreach (array_slice($errors, 0, 2) as $e) {
                $this->warn("  [{$sc}] error non-voucher: " . ($e['message'] ?? '?'));
            }
        }

        $this->table(['#', 'Skenario', 'Proses', 'Kuota', 'Harus sukses', 'Sukses', 'Ditolak voucher', 'Error DB', 'Aktif di DB', 'Duplikat', 'Hasil'], $rows);
        $this->line('Mode: hold=' . (int) $this->option('hold-ms') . 'ms, snapshot-first=' . ($this->option('snapshot-first') ? 'ya' : 'tidak') . ", database={$db}");

        if ($this->option('cleanup')) {
            $this->cleanup($service);
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{0: string, 1: ?int, 2: array<int, array{0: string, 1: string}>, 3: int} */
    private function scenario(string $sc, int $n): array
    {
        $ip = fn (int $i) => '203.0.113.' . (($i % 250) + 1);
        $range = fn (callable $f) => array_map($f, range(0, $n - 1));

        return match ($sc) {
            'A' => ['Kuota 3, email & IP semuanya berbeda (hanya kunci baris yang melindungi kuota)', 3, $range(fn ($i) => ["a{$i}@race.test", $ip($i)]), 3],
            'B' => ['Email SAMA, IP berbeda', null, $range(fn ($i) => ['sama@race.test', $ip($i)]), 1],
            'C' => ['IP SAMA, email berbeda', null, $range(fn ($i) => ["c{$i}@race.test", '203.0.113.200']), 1],
            'D' => ['Email dan IP identik', null, $range(fn ($i) => ['identik@race.test', '203.0.113.201']), 1],
            'E' => ['Kuota 5, 10 email berbeda masing-masing 2 permintaan', 5, array_merge(
                array_map(fn ($i) => ["e{$i}@race.test", $ip($i)], range(0, 9)),
                array_map(fn ($i) => ["e{$i}+dup@race.test", $ip($i + 100)], range(0, 9)),
            ), 5],
        };
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $args
     * @return array<int, array<string, mixed>>
     */
    private function fire(string $code, int $serviceId, array $args): array
    {
        $startAt = microtime(true) + 5.0 + count($args) * 0.15;
        $procs = [];
        $php = PHP_BINARY;

        foreach ($args as $i => [$email, $ip]) {
            $cmd = [$php, base_path('artisan'), 'vouchers:race-worker', $code, $email, $ip, "--service={$serviceId}", '--start-at=' . $startAt, '--hold-ms=' . (int) $this->option('hold-ms')];

            if ($this->option('snapshot-first')) {
                $cmd[] = '--snapshot-first';
            }

            $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path());
        }

        $out = [];

        foreach ($procs as $i => $proc) {
            $stdout = stream_get_contents($pipes[$i][1]);
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            proc_close($proc);

            $line = collect(preg_split('/\R/', (string) $stdout))->first(fn ($l) => str_starts_with(trim((string) $l), '{'));
            $out[] = $line ? (json_decode($line, true) ?: ['ok' => false, 'kind' => 'error', 'message' => 'output tidak terbaca']) : ['ok' => false, 'kind' => 'error', 'message' => 'worker tanpa output'];
        }

        return $out;
    }

    private function fixture(): VipService
    {
        $cat = ServiceCategory::firstOrCreate(['kind' => 'game', 'name' => 'RACE-TEST'], ['label' => 'RACE-TEST', 'slug' => 'race-test', 'is_active' => false, 'sort_order' => 999]);

        return VipService::firstOrCreate(['provider' => 'digiflazz', 'code' => 'RACE-SKU'], [
            'kind' => 'game', 'service_category_id' => $cat->id, 'category' => 'RACE-TEST', 'name' => 'Race SKU', 'price_basic' => 10000, 'price_premium' => 10000, 'price_special' => 10000,
            'margin_type' => 'percent', 'margin_value' => 20, 'status' => 'available', 'is_active' => false,
        ]);
    }

    private function cleanup(VipService $service): void
    {
        $ids = Voucher::withTrashed()->where('code', 'like', 'RACE%')->pluck('id');
        VoucherRedemption::whereIn('voucher_id', $ids)->delete();
        Voucher::withTrashed()->whereIn('id', $ids)->forceDelete();
        VipTransaction::where('reference', 'like', 'RACE-%')->delete();
        $service->delete();
        ServiceCategory::where('name', 'RACE-TEST')->delete();
        $this->line('Data uji RACE dibersihkan.');
    }
}
