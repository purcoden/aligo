<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Customers\CheckoutIdentityResolver;
use App\Services\Customers\GuestHistoryLinker;
use App\Services\CustomerDirectory;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Identitas pelanggan: normalisasi, pencocokan saat checkout tamu, penautan riwayat setelah
 * verifikasi kepemilikan, dan penggabungan. Transaksi tidak pernah dihapus/diubah selain customer_id.
 */
class CustomerIdentityTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildDashboardSchema();
        config(['registration.otp_enabled' => true]);
        \Schema::dropIfExists('personal_access_tokens');
        (include base_path('database/migrations/2026_10_15_000100_create_personal_access_tokens_table.php'))->up();
    }

    private function make(string $n, ?string $email = null, ?string $phone = null): Customer
    {
        return Customer::create([
            'name' => "Cust {$n}", 'username' => "cust{$n}", 'email' => $email ?? "cust{$n}@mail.test",
            'phone' => $phone ?? '62812000000' . $n, 'password' => 'password-123', 'is_active' => true,
        ]);
    }

    private function trx(string $ref, ?string $email, ?string $phone, ?int $customerId = null, string $pay = 'paid', int $price = 10000): int
    {
        return DB::table('vip_transactions')->insertGetId([
            'reference' => $ref, 'customer_id' => $customerId, 'customer_name' => 'Pembeli',
            'customer_email' => $email, 'customer_phone' => $phone, 'kind' => 'game', 'status' => 'success',
            'payment_status' => $pay, 'sell_price' => $price,
        ]);
    }

    private function directory(): array
    {
        return app(CustomerDirectory::class)->paginate([], null, 'desc', 0, 100)['rows']->all();
    }

    public function test_email_is_stored_lowercase_and_trimmed(): void
    {
        $c = $this->make('1', '  MiXed@Mail.TEST ');

        $this->assertSame('mixed@mail.test', $c->fresh()->email);
        $this->assertSame('mixed@mail.test', Customer::normalizeEmail(' MIXED@mail.test'));
        $this->assertNull(Customer::normalizeEmail('   '));
    }

    public function test_repeated_guest_checkouts_form_one_guest_profile_with_separate_transactions(): void
    {
        $this->trx('T-1', 'Budi@Mail.test', '081377770000');
        $this->trx('T-2', 'budi@mail.test ', '+6281377770000');
        $this->trx('T-3', 'budi@mail.test', '6281377770000', pay: 'unpaid');

        $rows = $this->directory();

        $this->assertCount(1, $rows, 'tidak ada profil ganda dari checkout berulang');
        $this->assertSame('guest', $rows[0]['status']);
        $this->assertSame(3, $rows[0]['transactions_count']);
        $this->assertSame(20000, $rows[0]['paid_total'], 'hanya transaksi lunas yang dihitung');
        $this->assertSame(2, $rows[0]['paid_count']);
        $this->assertFalse($rows[0]['needs_review']);
        $this->assertSame(3, DB::table('vip_transactions')->count());
    }

    public function test_different_contacts_make_separate_guest_profiles_flagged_for_review_when_sharing_one(): void
    {
        $this->trx('T-1', 'a@mail.test', '081311110000');
        $this->trx('T-2', 'a@mail.test', '081322220000'); // email sama, nomor beda
        $this->trx('T-3', 'z@mail.test', '081333330000'); // tidak ada hubungan

        $rows = collect($this->directory());

        $this->assertCount(3, $rows);
        $this->assertSame(2, $rows->where('needs_review', true)->count());
        $this->assertFalse($rows->firstWhere('email', 'z@mail.test')['needs_review']);
    }

    public function test_resolver_leaves_unknown_and_exact_repeat_contacts_unflagged(): void
    {
        $resolver = app(CheckoutIdentityResolver::class);
        $this->trx('T-1', 'budi@mail.test', '6281377770000');

        $this->assertSame(['identity_flag' => null, 'matched_customer_id' => null], $resolver->resolve('baru@mail.test', '081399990000'));
        $this->assertSame(['identity_flag' => null, 'matched_customer_id' => null], $resolver->resolve('BUDI@mail.test', '081377770000'));
    }

    public function test_resolver_flags_registered_match_without_linking_history(): void
    {
        $reg = $this->make('1', 'ada@mail.test', '6281211110000');
        $resolver = app(CheckoutIdentityResolver::class);

        $byEmail = $resolver->resolve('ADA@mail.test', '081355550000');
        $byPhone = $resolver->resolve('lain@mail.test', '081211110000');

        foreach ([$byEmail, $byPhone] as $r) {
            $this->assertSame(CheckoutIdentityResolver::MATCHED_REGISTERED, $r['identity_flag']);
            $this->assertSame($reg->id, $r['matched_customer_id']);
        }
        $this->assertSame(0, DB::table('vip_transactions')->whereNotNull('customer_id')->count());
    }

    public function test_resolver_flags_conflict_when_email_and_phone_point_to_different_profiles(): void
    {
        $a = $this->make('1', 'a@mail.test', '6281211110000');
        $b = $this->make('2', 'b@mail.test', '6281222220000');
        $resolver = app(CheckoutIdentityResolver::class);

        $r = $resolver->resolve('a@mail.test', '081222220000');
        $this->assertSame(CheckoutIdentityResolver::CONFLICT, $r['identity_flag']);
        $this->assertNull($r['matched_customer_id']);

        // dua profil tamu berbeda
        $this->trx('T-1', 'g1@mail.test', '6281333330000');
        $this->trx('T-2', 'g2@mail.test', '6281344440000');
        $this->assertSame(CheckoutIdentityResolver::CONFLICT, $resolver->resolve('g1@mail.test', '081344440000')['identity_flag']);
    }

    public function test_verifying_email_links_only_guest_orders_with_that_exact_email(): void
    {
        $same   = $this->trx('T-1', 'Sama@Mail.test', '081311110000');
        $samePh = $this->trx('T-2', 'sama@mail.test', '081322220000');
        $phoneOnly = $this->trx('T-3', 'orang-lain@mail.test', '6281200000001');
        $other  = $this->make('9');
        $owned  = $this->trx('T-4', 'sama@mail.test', '081311110000', $other->id);

        $c = $this->make('1', 'sama@mail.test', '6281200000001');

        $this->assertSame(0, DB::table('vip_transactions')->where('customer_id', $c->id)->count(), 'belum verifikasi: tidak ada tautan');

        $c->markEmailAsVerified();

        $linked = DB::table('vip_transactions')->where('customer_id', $c->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$same, $samePh], $linked);
        $this->assertNull(DB::table('vip_transactions')->find($phoneOnly)->customer_id, 'nomor saja tidak cukup');
        $this->assertSame($other->id, (int) DB::table('vip_transactions')->find($owned)->customer_id, 'milik akun lain tidak ditimpa');
        $this->assertSame(4, DB::table('vip_transactions')->count());
    }

    public function test_admin_link_guest_requires_shared_contact_and_never_overwrites(): void
    {
        $c = $this->make('1', 'ada@mail.test', '6281211110000');
        $a = $this->trx('T-1', 'x@mail.test', '081211110000'); // nomor sama
        $b = $this->trx('T-2', 'y@mail.test', '081388880000'); // tidak berhubungan
        $linker = app(GuestHistoryLinker::class);

        $this->assertSame(1, $linker->linkGuest($c, 'x@mail.test', '081211110000'));
        $this->assertSame($c->id, (int) DB::table('vip_transactions')->find($a)->customer_id);

        $this->expectException(InvalidArgumentException::class);
        $linker->linkGuest($c, 'y@mail.test', '081388880000');
    }

    public function test_merge_moves_transactions_soft_deletes_source_and_requires_shared_contact(): void
    {
        $target = $this->make('1', 'sama@mail.test', '6281211110000');
        $source = $this->make('2', 'beda@mail.test', '081211110000'); // nomor sama (format lain)
        Customer::query()->whereKey($source->id)->update(['phone' => '6281211110000']);
        DB::statement('UPDATE customers SET phone = ? WHERE id = ?', ['0881211110000', $source->id]); // lalu bukan kontak sama
        $stranger = $this->make('3');

        $t1 = $this->trx('T-1', 'beda@mail.test', '081211110000', $source->id);
        $linker = app(GuestHistoryLinker::class);

        try {
            $linker->merge($target, $stranger);
            $this->fail('penggabungan tanpa kontak sama harus ditolak');
        } catch (InvalidArgumentException) {
            $this->assertNull(Customer::withTrashed()->find($stranger->id)->deleted_at);
        }

        DB::statement('UPDATE customers SET phone = ? WHERE id = ?', ['6281211110000', $source->id]);
        $this->assertSame(1, $linker->merge($target->fresh(), $source->fresh()));

        $this->assertSame($target->id, (int) DB::table('vip_transactions')->find($t1)->customer_id);
        $this->assertTrue(Customer::withTrashed()->find($source->id)->trashed());
        $this->assertSame(1, DB::table('vip_transactions')->count());
    }

    public function test_paid_total_uses_settled_orders_only_for_registered_accounts(): void
    {
        $c = $this->make('1');
        $this->trx('T-1', $c->email, $c->phone, $c->id, 'paid', 5000);
        $this->trx('T-2', $c->email, $c->phone, $c->id, 'manual', 7000);
        $this->trx('T-3', $c->email, $c->phone, $c->id, 'unpaid', 9000);
        $this->trx('T-4', $c->email, $c->phone, $c->id, 'refund', 11000);

        $row = collect($this->directory())->firstWhere('id', $c->id);

        $this->assertSame(4, $row['transactions_count']);
        // Order manual admin ('manual') dikecualikan dari total belanja pelanggan.
        $this->assertSame(5000, $row['paid_total']);
    }

    public function test_migration_adds_columns_and_indexes_and_rolls_back_cleanly(): void
    {
        $this->assertTrue(\Schema::hasColumn('vip_transactions', 'identity_flag'));
        $this->assertTrue(\Schema::hasIndex('vip_transactions', 'vip_transactions_customer_email_index'));

        $migration = include base_path('database/migrations/2026_10_16_000100_add_identity_matching_to_vip_transactions_table.php');
        $migration->up(); // idempoten
        $migration->down();

        $this->assertFalse(\Schema::hasColumn('vip_transactions', 'identity_flag'));
        $this->assertFalse(\Schema::hasIndex('vip_transactions', 'vip_transactions_customer_email_index'));
    }

    public function test_deactivated_customer_loses_web_session_and_cannot_checkout(): void
    {
        $c = $this->make("1");
        $c->forceFill(["is_active" => false])->save();

        $this->actingAs($c, "customer")
            ->postJson(route("storefront.checkout"), ["service_id" => 1])
            ->assertRedirect(route("storefront.login")); // middleware global memutus sesi

        $this->actingAs($c, "customer")
            ->get(route("storefront.dashboard.index"))
            ->assertRedirect(route("storefront.login"));
    }
}
