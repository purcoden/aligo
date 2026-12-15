<?php

namespace Tests\Unit;

use App\Support\CustomerValidation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CustomerValidationTest extends TestCase
{
    private function errors(array $data, array $rules, array $messages = []): array
    {
        return Validator::make($data, $rules, CustomerValidation::messages($messages), CustomerValidation::attributes())
            ->errors()
            ->all();
    }

    public function test_pesan_validasi_berbahasa_indonesia_tanpa_nama_field_teknis(): void
    {
        $errors = $this->errors(
            ['email' => 'bukan-email', 'password' => 'pendek', 'amount' => 'abc'],
            [
                'name'           => 'required|string',
                'email'          => 'required|email',
                'password'       => 'required|min:8|confirmed',
                'amount'         => 'required|integer',
                'transferred_at' => 'required|date',
            ]
        );

        $this->assertContains('Nama wajib diisi.', $errors);
        $this->assertContains('Format Email tidak valid.', $errors);
        $this->assertContains('Kata sandi minimal 8 karakter.', $errors);
        $this->assertContains('Nominal harus berupa angka.', $errors);
        $this->assertContains('Tanggal transfer wajib diisi.', $errors);

        foreach ($errors as $message) {
            $this->assertDoesNotMatchRegularExpression('/\b(the|field|must|be|is|transferred_at|sender_name)\b/i', $message);
        }
    }

    public function test_pesan_spesifik_menang_atas_pesan_umum(): void
    {
        $errors = $this->errors([], ['reference' => 'required'], ['reference.required' => 'Masukkan nomor invoice terlebih dahulu.']);

        $this->assertSame(['Masukkan nomor invoice terlebih dahulu.'], $errors);
    }

    public function test_berkas_bukan_gambar_memakai_bahasa_indonesia(): void
    {
        $file = UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf');

        $errors = $this->errors(['proof' => $file], ['proof' => 'required|image|mimes:jpg,png']);

        $this->assertContains('Bukti transfer harus berupa gambar.', $errors);
    }

    public function test_status_reset_password_tidak_membocorkan_bahasa_inggris_atau_akun(): void
    {
        $invalid = 'Tautan reset kata sandi tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.';

        $this->assertSame($invalid, CustomerValidation::passwordResetStatus('passwords.token'));
        $this->assertSame($invalid, CustomerValidation::passwordResetStatus('passwords.user'));
        $this->assertStringContainsString('Terlalu banyak percobaan', CustomerValidation::passwordResetStatus('passwords.throttled'));
    }

    public function test_locale_global_dan_pesan_admin_tidak_berubah(): void
    {
        $localeBefore = app()->getLocale();

        $this->assertSame(config('app.locale'), $localeBefore);
        $this->errors([], ['name' => 'required']);
        $this->assertSame($localeBefore, app()->getLocale());
        $this->assertNotEmpty(Validator::make([], ['name' => 'required'])->errors()->first('name'));
    }
}
