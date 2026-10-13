<?php

namespace Tests\Feature\Registration;

use App\Support\Phone\RegistrationPhone;
use App\Support\Registration\EmailPolicy;
use Illuminate\Support\Facades\Cache;
use Propaganistas\LaravelDisposableEmail\DisposableDomains;
use Tests\Concerns\BuildsRegistrationFixtures;
use Tests\TestCase;

/** Kebijakan email hybrid/allowlist/blocklist dan validasi nomor seluler Indonesia. */
class EmailAndPhoneValidationTest extends TestCase
{
    use BuildsRegistrationFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRegistration();
    }

    private function policy(): EmailPolicy
    {
        return app(EmailPolicy::class);
    }

    // ------------------------------------------------------------------ email

    public function test_trusted_providers_pass_without_dns_lookup(): void
    {
        $calls = 0;
        $policy = new EmailPolicy(function () use (&$calls) {
            $calls++;

            return [];
        });

        foreach (['a@gmail.com', 'b@outlook.com', 'c@hotmail.com', 'd@yahoo.com', 'e@icloud.com', 'f@yahoo.co.id', 'g@live.com'] as $email) {
            $this->assertNull($policy->check($email), $email);
        }

        $this->assertSame(0, $calls, 'domain tepercaya tidak memicu pemeriksaan MX');
    }

    public function test_email_is_normalized_and_syntax_checked(): void
    {
        $this->assertSame('budi@gmail.com', EmailPolicy::normalize("  Budi@Gmail.COM \n"));

        foreach (['', 'bukan-email', 'a@b', 'a@@gmail.com', 'a b@gmail.com', "a@gmail.
com", 'a@gmail', '@gmail.com',
                  'tést@gmail.com', str_repeat('a', 65) . '@gmail.com', str_repeat('a', 190) . '@gmail.com'] as $bad) {
            $this->assertNotNull($this->policy()->check($bad), 'harus ditolak: ' . json_encode($bad));
        }
    }

    public function test_disposable_domains_are_rejected_from_package_list_and_fallback(): void
    {
        // daftar bawaan paket (domains.json) dan daftar cadangan di config
        app(DisposableDomains::class)->saveToCache(['buang-sekali.example']);
        app()->forgetInstance('disposable_email.domains');

        foreach (['x@mailinator.com', 'x@YOPMAIL.com', 'x@sub.guerrillamail.com'] as $email) {
            $this->assertStringContainsString('sementara', (string) $this->policy()->check($email), $email);
        }

        // domain disposable yang bukan tepercaya dan tidak punya MX ditolak juga, tapi alasannya disposable lebih dulu
        $this->assertNotNull($this->policy()->check('x@tempmail.com'));
    }

    public function test_hybrid_requires_mx_for_unknown_domains_and_fails_open_when_resolver_is_down(): void
    {
        config(['registration.email.policy' => 'hybrid']);

        $this->assertNull($this->policy()->check('mahasiswa@kampus.ac.id'));
        $this->assertStringContainsString('tidak dapat menerima email', (string) $this->policy()->check('x@tidak-ada-mx.example'));

        // Resolver rusak (probe gmail.com pun gagal): jangan memblokir pengguna sah.
        Cache::flush();
        $down = new EmailPolicy(fn () => false);
        $this->assertNull($down->check('x@apa-saja.example'));
    }

    public function test_dns_result_is_cached_so_the_resolver_is_not_hit_every_time(): void
    {
        $calls = 0;
        $policy = new EmailPolicy(function (string $host, string $type) use (&$calls) {
            $calls++;

            return $type === 'MX' ? [['target' => 'mx', 'pri' => 10]] : [];
        });

        $policy->check('a@kantor.example');
        $first = $calls;
        $policy->check('b@kantor.example');

        $this->assertSame($first, $calls);
    }

    public function test_allowlist_blocklist_and_manual_overrides(): void
    {
        config(['registration.email.policy' => 'allowlist']);
        $this->assertNull($this->policy()->check('a@gmail.com'));
        $this->assertStringContainsString('penyedia umum', (string) $this->policy()->check('mahasiswa@kampus.ac.id'));

        config(['registration.email.policy' => 'blocklist']);
        $this->assertNull($this->policy()->check('mahasiswa@kampus.ac.id'));
        $this->assertNotNull($this->policy()->check('x@mailinator.com'));

        config(['registration.email.policy' => 'hybrid', 'registration.email.always_deny' => ['gmail.com']]);
        $this->assertStringContainsString('tidak diterima', (string) $this->policy()->check('a@gmail.com'));

        config(['registration.email.always_deny' => [], 'registration.email.always_allow' => ['mailinator.com']]);
        $this->assertNull($this->policy()->check('a@mailinator.com'));
    }

    // ----------------------------------------------------------------- telepon

    public function test_valid_indonesian_mobile_numbers_are_stored_as_62_digits_like_existing_data(): void
    {
        foreach ([
            '0812 9012 7856'      => '6281290127856',
            '+62 857-4128-9035'   => '6285741289035',
            '6281234905678'       => '6281234905678',
            '081345297016'        => '6281345297016',
            '(0831) 7788-9925'    => '6283177889925',
        ] as $input => $expected) {
            $result = RegistrationPhone::parse($input);

            $this->assertTrue($result['ok'], $input . ' ' . json_encode($result));
            $this->assertSame($expected, $result['number'], $input);
        }
    }

    public function test_invalid_foreign_landline_and_garbage_numbers_are_rejected(): void
    {
        foreach ([
            '', '0000000000', '12345', '0812abc3456', '+1 415 555 0132', '+44 7911 123456', '+65 9123 4567',
            '0211234567',               // telepon rumah Jakarta
            '08123456789012345678',     // terlalu panjang
            '<script>', "0812\n9012 7856x", str_repeat('1', 40),
        ] as $input) {
            $this->assertFalse(RegistrationPhone::parse($input)['ok'], 'harus ditolak: ' . json_encode($input));
        }
    }

    public function test_fake_number_patterns_and_documented_dummy_numbers_are_rejected(): void
    {
        foreach (['081111111111', '0812 3456 7890', '081234567890', '0812 0123 4567', '0899 9999 9999', '0878 7654 3210'] as $fake) {
            $result = RegistrationPhone::parse($fake);

            $this->assertFalse($result['ok'], $fake);
            $this->assertSame(RegistrationPhone::MESSAGE_FAKE, $result['error'], $fake);
        }
    }

    public function test_customer_normalize_phone_used_by_checkout_is_unchanged(): void
    {
        // Tidak boleh diubah: dipakai checkout/fulfillment. Perilaku lama (termasuk kelemahannya) dipertahankan.
        $this->assertSame('6281290127856', \App\Models\Customer::normalizePhone('0812 9012 7856'));
        $this->assertSame('6214155550132', \App\Models\Customer::normalizePhone('+1 415 555 0132'));
        $this->assertSame('62000000000', \App\Models\Customer::normalizePhone('0000000000'));
    }
}
