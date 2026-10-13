<?php

namespace App\Console\Commands;

use App\Mail\CustomerEmailOtpMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Kirim email uji (template OTP, kode palsu 000000) ke alamat yang DIKETIK operator,
 * untuk menguji keterkiriman ke beberapa penyedia (Gmail, Outlook, Yahoo, iCloud, dst.)
 * sebelum production. Tidak membuat akun, tidak menulis ke basis data. Tidak menjanjikan
 * email pasti masuk Inbox: periksa sendiri Inbox/Spam dan header "Authentication-Results".
 *
 *   php artisan registration:send-test-mail a@gmail.com b@outlook.com
 *
 * Maksimal 6 penerima per perintah; di APP_ENV=production wajib --force.
 */
class RegistrationSendTestMailCommand extends Command
{
    protected $signature = 'registration:send-test-mail
                            {to* : Satu atau lebih alamat email penerima uji}
                            {--force : Wajib bila APP_ENV=production}';

    protected $description = 'Kirim email OTP uji (kode palsu) ke beberapa penyedia untuk uji keterkiriman.';

    public function handle(): int
    {
        $to = array_values(array_unique(array_map('strtolower', (array) $this->argument('to'))));

        if (count($to) > 6) {
            $this->error('Maksimal 6 penerima per perintah (jaga volume wajar selama pemanasan domain).');

            return self::FAILURE;
        }

        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('APP_ENV=production: tambahkan --force bila memang ingin mengirim email uji.');

            return self::FAILURE;
        }

        $status = self::SUCCESS;

        foreach ($to as $address) {
            if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $this->warn("Dilewati (format tidak valid): {$address}");
                $status = self::FAILURE;

                continue;
            }

            try {
                Mail::to($address)->send(new CustomerEmailOtpMail('000000', (int) config('registration.otp.ttl_minutes'), 'Penguji', 'register'));
                $this->info("Terkirim ke {$address} (periksa Inbox, Spam/Junk, dan Promotions).");
            } catch (Throwable $e) {
                $this->error("Gagal ke {$address}: " . class_basename($e));
                $status = self::FAILURE;
            }
        }

        $this->line('Mailer: ' . config('mail.default') . ' | dari: ' . config('registration.mail.from_address') . ' | balas ke: ' . config('registration.mail.reply_to'));

        return $status;
    }
}
