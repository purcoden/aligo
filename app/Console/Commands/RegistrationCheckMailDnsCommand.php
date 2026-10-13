<?php

namespace App\Console\Commands;

use Closure;
use Illuminate\Console\Command;

/**
 * Pemeriksaan DNS pengirim email (SPF, DKIM, DMARC, MX) — BACA SAJA, tidak mengubah DNS.
 * Dijalankan sebelum mengaktifkan OTP di production (reputasi domain pengirim baru).
 *
 *   php artisan registration:check-mail-dns [--domain=aligo.id] [--selector=mail --selector=default]
 *
 * Kode keluar 1 bila ada pemeriksaan GAGAL (SPF/DMARC tidak ada, tidak ada DKIM yang ditemukan).
 * PERINGATAN tidak menggagalkan. Yang TIDAK bisa diperiksa dari sini (ditandai jelas):
 * apakah server pengirim benar-benar menandatangani DKIM dengan selector itu, reputasi
 * IP/daftar blokir, dan alamat IP pengirim sebenarnya bila memakai penyedia pihak ketiga.
 */
class RegistrationCheckMailDnsCommand extends Command
{
    protected $signature = 'registration:check-mail-dns
                            {--domain= : Domain pengirim (bawaan: config registration.mail.domain)}
                            {--selector=* : Selector DKIM yang diperiksa (bawaan: config registration.mail.dkim_selectors)}';

    protected $description = 'Periksa SPF, DKIM, DMARC, dan MX domain pengirim email OTP (baca saja).';

    /** @var (Closure(string, string): array<int, array<string, mixed>>|false)|null */
    public static ?Closure $resolver = null;

    public function handle(): int
    {
        $domain    = strtolower(trim((string) ($this->option('domain') ?: config('registration.mail.domain'))));
        $selectors = array_values(array_filter((array) ($this->option('selector') ?: config('registration.mail.dkim_selectors'))));

        $rows = [];
        $fail = false;

        // SPF
        $spf = $this->txt($domain, fn (string $t) => str_starts_with(strtolower($t), 'v=spf1'));
        if ($spf === []) {
            $rows[] = ['SPF', 'GAGAL', 'Tidak ada record TXT "v=spf1" pada ' . $domain];
            $fail = true;
        } elseif (count($spf) > 1) {
            $rows[] = ['SPF', 'GAGAL', 'Lebih dari satu record SPF (tidak valid): ' . count($spf)];
            $fail = true;
        } else {
            $record = $spf[0];
            $policy = preg_match('/\s([~\-+?])all\b/i', $record, $m) ? $m[1] : null;
            $note   = match ($policy) {
                '-'     => 'OK (hardfail -all)',
                '~'     => 'OK (softfail ~all; wajar selama masa pemanasan)',
                default => 'PERINGATAN: kebijakan "all" tidak ada/longgar (' . ($policy ?? 'tidak ada') . ')',
            };
            $rows[] = ['SPF', in_array($policy, ['-', '~'], true) ? 'LULUS' : 'PERINGATAN', $note . ' — ' . $record];
            $rows[] = ['SPF (catatan)', 'INFO', 'Pastikan IP/penyedia yang MENGIRIM OTP tercantum (ip4:/include:). Tidak dapat dipastikan dari DNS saja.'];
        }

        // DMARC
        $dmarc = $this->txt('_dmarc.' . $domain, fn (string $t) => str_starts_with(strtolower($t), 'v=dmarc1'));
        if ($dmarc === []) {
            $rows[] = ['DMARC', 'GAGAL', 'Tidak ada record _dmarc.' . $domain];
            $fail = true;
        } else {
            $p = preg_match('/;\s*p=(\w+)/i', $dmarc[0], $m) ? strtolower($m[1]) : 'tidak diketahui';
            $rows[] = ['DMARC', $p === 'none' ? 'PERINGATAN' : 'LULUS',
                'Kebijakan p=' . $p . ($p === 'none' ? ' (hanya memantau; naikkan ke quarantine/reject bertahap setelah laporan bersih)' : '') . ' — ' . $dmarc[0]];
            $rows[] = ['DMARC (catatan)', 'INFO', 'Laporan agregat (rua=) harus dibaca berkala untuk memantau penolakan/keluhan.'];
        }

        // DKIM
        $foundDkim = false;
        foreach ($selectors as $selector) {
            $host = $selector . '._domainkey.' . $domain;
            $dkim = $this->txt($host, fn (string $t) => stripos($t, 'v=DKIM1') !== false || stripos($t, 'p=') !== false);

            if ($dkim !== []) {
                $foundDkim = true;
                $rows[] = ['DKIM ' . $selector, 'LULUS', 'Kunci publik ada pada ' . $host];
            } else {
                $rows[] = ['DKIM ' . $selector, 'TIDAK ADA', 'Tidak ada record pada ' . $host];
            }
        }

        if (! $foundDkim) {
            $rows[] = ['DKIM', 'GAGAL', 'Tidak ada selector yang ditemukan (' . implode(', ', $selectors) . '). Isi REGISTRATION_DKIM_SELECTORS sesuai penyedia.'];
            $fail = true;
        } else {
            $rows[] = ['DKIM (catatan)', 'INFO', 'Keberadaan kunci publik BUKAN bukti server menandatangani email; kirim email uji dan periksa header "Authentication-Results".'];
        }

        // MX
        $mx = $this->records($domain, 'MX');
        $rows[] = ['MX', $mx !== [] ? 'LULUS' : 'PERINGATAN', $mx !== []
            ? implode(', ', array_map(fn ($r) => ($r['pri'] ?? '?') . ' ' . ($r['target'] ?? '?'), $mx))
            : 'Tidak ada MX; balasan/bounce ke domain ini tidak akan diterima.'];

        $rows[] = ['Reputasi', 'BELUM DIVERIFIKASI', 'Daftar blokir IP, PTR/reverse DNS, dan reputasi domain tidak dapat diperiksa dari perintah ini.'];

        $this->table(['Pemeriksaan', 'Hasil', 'Keterangan'], $rows);
        $this->line($fail ? '<error>Ada pemeriksaan GAGAL. Jangan aktifkan OTP di production sebelum diperbaiki.</error>' : '<info>Tidak ada pemeriksaan GAGAL (peringatan tetap perlu ditinjau).</info>');

        return $fail ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<int, string> isi TXT (gabungan potongan) yang lolos filter */
    private function txt(string $host, Closure $filter): array
    {
        $out = [];

        foreach ($this->records($host, 'TXT') as $record) {
            $text = (string) ($record['txt'] ?? (isset($record['entries']) ? implode('', $record['entries']) : ''));

            if ($text !== '' && $filter($text)) {
                $out[] = $text;
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function records(string $host, string $type): array
    {
        if (self::$resolver !== null) {
            $result = (self::$resolver)($host, $type);
        } else {
            $result = @dns_get_record($host . '.', ['MX' => DNS_MX, 'TXT' => DNS_TXT][$type]);
        }

        return is_array($result) ? $result : [];
    }
}
