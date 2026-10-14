<?php

namespace Tests\Feature\Registration;

use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsRegistrationFixtures;
use Tests\TestCase;

/**
 * Kebijakan A: customer yang di-soft-delete (hapus lewat admin) tetap memegang email, username,
 * dan nomornya — tidak bisa didaftarkan ulang. Kebijakan C: hanya `customers:purge` yang
 * melepasnya, dan hanya untuk akun tanpa riwayat transaksi.
 */
class SoftDeletedCustomerPolicyTest extends TestCase
{
    use BuildsRegistrationFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRegistration();

        Schema::dropIfExists('personal_access_tokens');
        (include base_path('database/migrations/2026_10_15_000100_create_personal_access_tokens_table.php'))->up();
    }

    private function deletedCustomer(array $attrs = []): Customer
    {
        $c = $this->unverified(array_merge([
            'name' => 'Demo Test', 'username' => 'demotest', 'email' => 'demotest101112@gmail.com', 'phone' => '6281290127856',
        ], $attrs));
        $c->delete();

        return $c;
    }

    private function registerPayload(array $over = []): array
    {
        return array_merge([
            'name' => 'Orang Baru', 'username' => 'orangbaru', 'email' => 'baru@gmail.com',
            'phone' => '081345297016', 'password' => 'password-123', 'password_confirmation' => 'password-123',
        ], $over);
    }

    // ---------- A ----------

    public function test_soft_deleted_email_username_and_phone_cannot_be_registered_again(): void
    {
        $old = $this->deletedCustomer();

        $this->post(route('storefront.register.submit'), $this->registerPayload(['email' => $old->email]))
            ->assertSessionHasErrors(['email' => 'Email sudah dipakai.']);

        $this->post(route('storefront.register.submit'), $this->registerPayload(['username' => $old->username]))
            ->assertSessionHasErrors(['username' => 'Username sudah dipakai.']);

        $this->post(route('storefront.register.submit'), $this->registerPayload(['phone' => $old->phone]))
            ->assertSessionHasErrors(['phone' => 'Nomor WhatsApp sudah terdaftar.']);

        $this->assertSame(1, Customer::withTrashed()->count());
        $this->assertSame(0, Customer::count());
    }

    public function test_email_casing_does_not_bypass_the_soft_deleted_hold(): void
    {
        $old = $this->deletedCustomer();

        $this->post(route('storefront.register.submit'), $this->registerPayload(['email' => strtoupper($old->email)]))
            ->assertSessionHasErrors('email');

        $this->assertSame(1, Customer::withTrashed()->count());
    }

    public function test_email_change_to_a_soft_deleted_accounts_email_is_refused_by_the_profile_form(): void
    {
        $old  = $this->deletedCustomer();
        $live = $this->unverified(['username' => 'hidup', 'email' => 'hidup@gmail.com', 'phone' => '6281234905678']);
        $live->markEmailAsVerified();

        $this->actingAs($live, 'customer')
            ->put(route('storefront.dashboard.profile.update'), [
                'name' => $live->name, 'email' => $old->email, 'phone' => $live->phone,
                'current_password_profile' => 'password-123',
            ])
            ->assertSessionHasErrors();

        $this->assertSame('hidup@gmail.com', $live->fresh()->email);
    }

    // ---------- C ----------

    private function purge(array $args): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('customers:purge', $args);
    }

    public function test_dry_run_previews_and_deletes_nothing(): void
    {
        $old = $this->deletedCustomer();

        $this->purge(['--email' => $old->email, '--dry-run' => true])
            ->expectsOutputToContain('[dry-run]')
            ->assertSuccessful();

        $this->assertNotNull(Customer::withTrashed()->find($old->id));
    }

    public function test_safe_account_is_purged_with_its_tokens_and_otp_and_email_becomes_reusable(): void
    {
        $old = $this->deletedCustomer();
        $keep = $this->unverified(['username' => 'lain', 'email' => 'lain@gmail.com', 'phone' => '6281111111111']);
        $old->createToken('t');
        $keep->createToken('keep');
        CustomerEmailVerification::query()->forceCreate([
            'customer_id' => $old->id, 'purpose' => 'register', 'email' => $old->email,
            'code_hash' => 'x', 'expires_at' => now()->addMinutes(5), 'sent_at' => now(),
        ]);

        $this->purge(['--email' => $old->email, '--confirm' => $old->email])->assertSuccessful();

        $this->assertNull(Customer::withTrashed()->find($old->id));
        $this->assertSame(0, CustomerEmailVerification::where('customer_id', $old->id)->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $old->id)->count());
        // akun lain tidak tersentuh
        $this->assertNotNull(Customer::find($keep->id));
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $keep->id)->count());

        $this->post(route('storefront.register.submit'), $this->registerPayload(['email' => $old->email]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Customer::where('email', $old->email)->count());
    }

    public function test_purge_by_id_works(): void
    {
        $old = $this->deletedCustomer();

        $this->purge(['--id' => $old->id, '--confirm' => $old->email])->assertSuccessful();

        $this->assertNull(Customer::withTrashed()->find($old->id));
    }

    public function test_account_with_transactions_is_refused_and_nothing_is_deleted(): void
    {
        $old = $this->deletedCustomer();
        DB::table('vip_transactions')->insert([
            'reference' => 'TRX-HIST', 'customer_id' => $old->id, 'kind' => 'game', 'status' => 'success',
        ]);
        $old->createToken('t');

        $this->purge(['--email' => $old->email, '--confirm' => $old->email])
            ->expectsOutputToContain('DITOLAK')
            ->assertFailed();

        $this->assertNotNull(Customer::withTrashed()->find($old->id));
        $this->assertSame(1, DB::table('vip_transactions')->where('customer_id', $old->id)->count());
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
    }

    public function test_guest_transactions_with_the_same_contact_also_block_the_purge(): void
    {
        $old = $this->deletedCustomer();
        DB::table('vip_transactions')->insert([
            'reference' => 'TRX-GUEST', 'customer_id' => null, 'customer_email' => $old->email,
            'kind' => 'game', 'status' => 'success',
        ]);

        $this->purge(['--email' => $old->email, '--confirm' => $old->email])->assertFailed();

        $this->assertNotNull(Customer::withTrashed()->find($old->id));
    }

    public function test_unknown_account_fails_without_changes(): void
    {
        $old = $this->deletedCustomer();

        $this->purge(['--email' => 'tidakada@gmail.com', '--confirm' => 'tidakada@gmail.com'])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertFailed();
        $this->purge(['--id' => '99999', '--confirm' => 'x'])->assertFailed();
        $this->purge(['--id' => 'abc'])->assertFailed();

        $this->assertNotNull(Customer::withTrashed()->find($old->id));
    }

    public function test_exactly_one_identifier_is_required(): void
    {
        $old = $this->deletedCustomer();

        $this->purge([])->assertExitCode(2);
        $this->purge(['--id' => $old->id, '--email' => $old->email, '--confirm' => $old->email])->assertExitCode(2);

        $this->assertNotNull(Customer::withTrashed()->find($old->id));
    }

    public function test_wrong_or_missing_confirmation_deletes_nothing(): void
    {
        $old = $this->deletedCustomer();

        $this->purge(['--email' => $old->email, '--confirm' => 'salah@gmail.com'])->assertFailed();
        // Tanpa --confirm: prompt interaktif; jawaban salah juga ditolak.
        $this->purge(['--email' => $old->email])
            ->expectsQuestion('Ketik ulang email akun (' . $old->email . ') untuk menghapus PERMANEN', 'bukan-emailnya')
            ->assertFailed();

        $this->assertNotNull(Customer::withTrashed()->find($old->id));
    }

    public function test_an_active_account_can_also_be_purged_when_it_has_no_history(): void
    {
        $c = $this->unverified(['username' => 'aktif', 'email' => 'aktif@gmail.com', 'phone' => '6281234567890']);

        $this->purge(['--id' => $c->id, '--confirm' => 'AKTIF@gmail.com'])->assertSuccessful();

        $this->assertNull(Customer::withTrashed()->find($c->id));
    }
}
