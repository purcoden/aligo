<?php

namespace App\Console\Commands;

use App\Models\CustomerEmailVerification;
use Illuminate\Console\Command;

/**
 * Ringkasan keterkiriman OTP dari riwayat kirim sendiri (TANPA kode): jumlah terkirim,
 * gagal kirim, dan yang berhasil diverifikasi per kelompok penyedia email. Konversi
 * rendah pada satu penyedia = tanda email OTP masuk Spam / ditolak di sana. Aplikasi
 * tidak menerima bounce/keluhan spam dari penyedia: pantau juga dashboard penyedia
 * email dan laporan DMARC (rua).
 */
class RegistrationOtpStatsCommand extends Command
{
    protected $signature = 'registration:otp-stats {--hours=24 : Jendela waktu (jam)}';

    protected $description = 'Ringkasan pengiriman & konversi OTP per penyedia email (tanpa kode).';

    private const GROUPS = [
        'Gmail'   => ['gmail.com', 'googlemail.com'],
        'Outlook' => ['outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'outlook.co.id'],
        'Yahoo'   => ['yahoo.com', 'yahoo.co.id', 'ymail.com'],
        'iCloud'  => ['icloud.com', 'me.com', 'mac.com'],
    ];

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $rows  = CustomerEmailVerification::query()->where('sent_at', '>=', now()->subHours($hours))->get();

        $stats = [];
        foreach ($rows as $row) {
            $domain = substr(strrchr((string) $row->email, '@') ?: '@unknown', 1);
            $group  = 'Lainnya';

            foreach (self::GROUPS as $name => $domains) {
                if (in_array($domain, $domains, true)) {
                    $group = $name;
                }
            }

            $stats[$group] ??= ['sent' => 0, 'failed' => 0, 'verified' => 0];

            if ($row->delivery_status === CustomerEmailVerification::DELIVERY_FAILED) {
                $stats[$group]['failed']++;

                continue;
            }

            $stats[$group]['sent']++;
            $stats[$group]['verified'] += $row->consumed_at ? 1 : 0;
        }

        ksort($stats);

        $table = [];
        foreach ($stats as $group => $s) {
            $table[] = [$group, $s['sent'], $s['failed'], $s['verified'], $s['sent'] > 0 ? round($s['verified'] / $s['sent'] * 100) . '%' : '-'];
        }

        $this->table(["Penyedia (≤ {$hours} jam)", 'Terkirim', 'Gagal kirim', 'Terverifikasi', 'Konversi'], $table);

        $cfg  = config('registration.otp');
        $hour = CustomerEmailVerification::query()->where('delivery_status', 'sent')->where('sent_at', '>=', now()->subHour())->count();
        $day  = CustomerEmailVerification::query()->where('delivery_status', 'sent')->where('sent_at', '>=', now()->subDay())->count();

        $this->line("Pemakaian batas global: {$hour}/{$cfg['global_hourly']} per jam, {$day}/{$cfg['global_daily']} per hari.");
        $this->line('Catatan: konversi rendah pada satu penyedia (dibanding lainnya) menandakan email tidak sampai/masuk Spam di sana.');

        return self::SUCCESS;
    }
}
