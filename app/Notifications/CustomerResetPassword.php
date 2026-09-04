<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pengganti Illuminate\Auth\Notifications\ResetPassword bawaan.
 *
 * Dipicu dari Customer::sendPasswordResetNotification(). Dua alasan tidak
 * memakai notifikasi bawaan: (1) linknya menunjuk ke route('password.reset')
 * yang tidak ada untuk pelanggan — 404; (2) isinya default Laravel berbahasa
 * Inggris dan tidak bermerek, beda dari email transaksi lain di app/Mail
 * yang semuanya "Halo ..., ALIGO".
 */
class CustomerResetPassword extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = route('storefront.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $expire = (int) config('auth.passwords.customers.expire', 60);

        return (new MailMessage)
            ->subject('Reset Kata Sandi — ALIGO')
            ->markdown('emails.customer-reset-password', [
                'name'   => $notifiable->name,
                'url'    => $url,
                'expire' => $expire,
            ]);
    }
}
