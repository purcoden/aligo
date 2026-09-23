<?php

namespace App\Support;

/**
 * Pesan validasi berbahasa Indonesia KHUSUS alur pelanggan (storefront + API
 * pelanggan). Sengaja tidak mengubah APP_LOCALE / berkas lang global, supaya
 * panel admin tidak ikut berubah.
 *
 * Pemakaian:
 *   $request->validate($rules,
 *       CustomerValidation::messages(['username.regex' => '...']),
 *       CustomerValidation::attributes());
 *
 * Pesan spesifik per-field ($specific) selalu menang atas pesan umum per-aturan.
 * Nama field teknis (mis. "transferred_at") diganti label yang wajar lewat
 * attributes().
 */
class CustomerValidation
{
    /**
     * @param  array<string, string>  $specific
     * @return array<string, string>
     */
    public static function messages(array $specific = []): array
    {
        return $specific + [
            'required'        => ':attribute wajib diisi.',
            'required_if'     => ':attribute wajib diisi.',
            'string'          => ':attribute tidak valid.',
            'email'           => 'Format :attribute tidak valid.',
            'regex'           => 'Format :attribute tidak valid.',
            'date'            => 'Format :attribute tidak valid.',
            'before_or_equal' => ':attribute tidak valid.',
            'after_or_equal'  => ':attribute tidak valid.',
            'unique'          => ':attribute sudah dipakai.',
            'confirmed'       => 'Konfirmasi :attribute tidak cocok.',
            'different'       => ':attribute harus berbeda dari :other.',
            'integer'         => ':attribute harus berupa angka.',
            'numeric'         => ':attribute harus berupa angka.',
            'in'              => 'Pilihan :attribute tidak valid.',
            'exists'          => 'Pilihan :attribute tidak valid.',
            'image'           => ':attribute harus berupa gambar.',
            'mimes'           => 'Format :attribute tidak didukung.',
            'uploaded'        => 'Unggahan gagal. Pastikan berkas tidak terlalu besar, lalu coba lagi.',
            'min'             => ':attribute minimal :min karakter.',
            'max'             => ':attribute terlalu panjang atau terlalu besar.',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'name'                       => 'Nama',
            'username'                   => 'Username',
            'email'                      => 'Email',
            'phone'                      => 'Nomor WhatsApp',
            'login'                      => 'Akun',
            'password'                   => 'Kata sandi',
            'current_password'           => 'Kata sandi saat ini',
            'current_password_profile'   => 'Kata sandi saat ini',
            'token'                      => 'Tautan reset',
            'reference'                  => 'Nomor referensi',
            'sender_name'                => 'Nama pengirim',
            'sender_bank'                => 'Bank / e-wallet pengirim',
            'amount'                     => 'Nominal',
            'transferred_at'             => 'Tanggal transfer',
            'note'                       => 'Catatan',
            'proof'                      => 'Bukti transfer',
            'from'                       => 'Tanggal awal',
            'to'                         => 'Tanggal akhir',
            'q'                          => 'Kata kunci',
            'status'                     => 'Status',
            'payment_status'             => 'Status pembayaran',
            'per_page'                   => 'Jumlah per halaman',
            'target'                     => 'Data tujuan',
            'zone'                       => 'Server',
            'service_id'                 => 'Layanan',
            'quantity'                   => 'Jumlah',
            'additional_data'            => 'Data tambahan',
            'payment_group'              => 'Metode pembayaran',
            'payment_channel'            => 'Metode pembayaran',
            'manual_transfer_account_id' => 'Rekening tujuan',
        ];
    }

    /**
     * Pesan untuk status broker reset kata sandi (Password::*). Status
     * "token"/"user" digabung supaya tidak membedakan email terdaftar atau
     * tidak.
     */
    public static function passwordResetStatus(string $status): string
    {
        return $status === 'passwords.throttled'
            ? 'Terlalu banyak percobaan. Silakan coba lagi beberapa saat lagi.'
            : 'Tautan reset kata sandi tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.';
    }
}
