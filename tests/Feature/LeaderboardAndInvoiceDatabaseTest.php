<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\CustomerOrderStatus;
use App\Support\LeaderboardBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LeaderboardAndInvoiceDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private VipService $service;

    private ManualTransferAccount $bankAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $cat = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends',
            'slug' => 'ml-lb-inv-test',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $cat->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML-LB-100',
            'name' => 'Mobile Legends 100 Diamonds',
            'category' => 'MOBILE LEGENDS',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 20000,
            'price_premium' => 20000,
            'price_special' => 20000,
            'margin_type' => 'percent',
            'margin_value' => 10,
            'sell_price' => 22000,
        ]);

        $this->bankAccount = ManualTransferAccount::create([
            'bank_code' => 'bca',
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'priority' => 1,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function makeTrx(array $overrides = []): VipTransaction
    {
        return VipTransaction::create(array_merge([
            'reference' => 'FAV-'.strtoupper(substr(md5(uniqid('', true)), 0, 10)),
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $this->service->id,
            'service_code' => $this->service->code,
            'service_name' => $this->service->name,
            'target' => '987654321',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 20000,
            'sell_price' => 50000,
            'payment_amount' => 50123,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'manual_transfer_account_id' => $this->bankAccount->id,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_name' => 'Andi Wijaya',
            'customer_email' => 'andi@gmail.com',
            'customer_phone' => '6281374928154',
        ], $overrides));
    }

    public function test_leaderboard_shows_empty_state_with_no_dummy_data_when_database_is_empty(): void
    {
        $periods = app(LeaderboardBoard::class)->periods();

        foreach ($periods as $period) {
            $this->assertSame([], $period['rows']);
        }

        $this->get(route('storefront.leaderboard'))
            ->assertOk()
            ->assertSee('Belum ada data peringkat untuk periode ini.');
    }

    public function test_leaderboard_ranks_only_paid_and_successful_transactions_and_masks_sensitive_data(): void
    {
        $alice = Customer::create([
            'name' => 'Alice Rahmawati',
            'username' => 'alicerahma',
            'email' => 'alice.secret@gmail.com',
            'phone' => '081374928111',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Alice: 2 transaksi lunas & sukses (total 150.000) -> Rank 1
        $this->makeTrx([
            'customer_id' => $alice->id,
            'customer_name' => $alice->name,
            'customer_email' => $alice->email,
            'sell_price' => 100000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);
        $this->makeTrx([
            'customer_id' => $alice->id,
            'customer_name' => $alice->name,
            'customer_email' => $alice->email,
            'sell_price' => 50000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        // Budi (guest): 1 transaksi lunas & sukses (total 120.000) -> Rank 2
        $this->makeTrx([
            'customer_id' => null,
            'customer_name' => 'Budi Santoso',
            'customer_email' => 'budi.guest@gmail.com',
            'sell_price' => 120000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        // Transaksi gagal, unpaid, pending, cancelled, awaiting_verification TIDAK boleh dihitung
        foreach ([
            ['payment_status' => VipTransaction::PAY_UNPAID, 'status' => VipTransaction::STATUS_UNPAID],
            ['payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION, 'status' => VipTransaction::STATUS_PENDING],
            ['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING],
            ['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_ERROR],
            ['payment_status' => VipTransaction::PAY_FAILED, 'status' => VipTransaction::STATUS_ERROR],
            ['payment_status' => VipTransaction::PAY_EXPIRED, 'status' => 'expired'],
        ] as $excluded) {
            $this->makeTrx(array_merge([
                'customer_name' => 'Citra Tidak Dihitung',
                'customer_email' => 'citra@gmail.com',
                'sell_price' => 999000,
            ], $excluded));
        }

        $today = app(LeaderboardBoard::class)->periods()[0]['rows'];

        $this->assertCount(2, $today);
        $this->assertSame(1, $today[0]['rank']);
        $this->assertSame(2, $today[0]['transactions_count']);
        $this->assertSame(150000, $today[0]['amount']);

        $this->assertSame(2, $today[1]['rank']);
        $this->assertSame(1, $today[1]['transactions_count']);
        $this->assertSame(120000, $today[1]['amount']);

        // Pastikan tidak membocorkan data pribadi sensitif di halaman publik
        $html = $this->get(route('storefront.leaderboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('alice.secret@gmail.com', $html);
        $this->assertStringNotContainsString('081374928111', $html);
        $this->assertStringNotContainsString('Alice Rahmawati', $html);
        $this->assertStringContainsString('A***e R*******i', $html);
        $this->assertStringNotContainsString('Citra', $html);
        $this->assertStringContainsString('2 transaksi', $html);
        $this->assertStringContainsString('150.000', $html);
    }

    public function test_leaderboard_name_masking_rules_handle_all_cases(): void
    {
        $this->assertSame('A****d G****i', LeaderboardBoard::lightMaskName('Achmad Gozali'));
        $this->assertSame('J*****i', LeaderboardBoard::lightMaskName('Junaedi'));
        $this->assertSame('H******o', LeaderboardBoard::lightMaskName('Haryanto'));
        $this->assertSame('P*****a', LeaderboardBoard::lightMaskName('Pratama'));
        $this->assertSame('M**h N*r H******o', LeaderboardBoard::lightMaskName('Moch Nur Hartanto'));
        $this->assertSame('A*i', LeaderboardBoard::lightMaskName('Ali'));
        $this->assertSame('Li', LeaderboardBoard::lightMaskName('Li'));
        $this->assertSame('A', LeaderboardBoard::lightMaskName('A'));
        $this->assertSame('P*******n', LeaderboardBoard::lightMaskName('   '));
        $this->assertSame("\u{C9}*****d \u{D1}**o", LeaderboardBoard::lightMaskName("\u{C9}douard \u{D1}o\u{F1}o"));
        // Idempoten: tidak ada masking ganda
        $this->assertSame('A****d G****i', LeaderboardBoard::lightMaskName(LeaderboardBoard::lightMaskName('Achmad Gozali')));

    }

    public function test_invoice_page_does_not_leak_other_users_transactions_to_guests(): void
    {
        $trx = $this->makeTrx([
            'reference' => 'FAV-PRIVATE-9991',
            'service_name' => 'Produk Rahasia Pelanggan',
            'customer_email' => 'owner@gmail.com',
        ]);

        $this->get(route('storefront.invoices'))
            ->assertOk()
            ->assertDontSee($trx->reference)
            ->assertDontSee('Produk Rahasia Pelanggan')
            ->assertDontSee('owner@gmail.com');
    }

    public function test_invoice_search_verifies_reference_and_optional_email_and_displays_real_details(): void
    {
        $trx = $this->makeTrx([
            'reference' => 'FAV-REAL-202601',
            'service_name' => 'Valorant 1000 Points',
            'target' => 'PlayerSecret99',
            'sell_price' => 110700,
            'payment_amount' => 110945,
            'customer_email' => 'pemilik@gmail.com',
            'customer_phone' => '6281374928154',
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        // 1. Cari tanpa email (tamu): ketemu, tampil detail aktual, target & HP dimasking
        $this->get(route('storefront.invoices.search', ['reference' => $trx->reference]))
            ->assertOk()
            ->assertSee('FAV-REAL-202601')
            ->assertSee('Valorant 1000 Points')
            ->assertSee('Transfer Manual (BCA)')
            ->assertSee('Rp 110.945')
            ->assertDontSee('PlayerSecret99')
            ->assertDontSee('6281374928154');

        // 2. Cari dengan email SALAH -> dianggap tidak ditemukan (anti-kebocoran)
        $this->get(route('storefront.invoices.search', [
            'reference' => $trx->reference,
            'email' => 'penyusup@gmail.com',
        ]))
            ->assertOk()
            ->assertSee('Invoice Tidak Ditemukan')
            ->assertDontSee('Valorant 1000 Points');

        // 3. Cari dengan email BENAR -> pemilik terverifikasi, target tampil penuh
        $this->get(route('storefront.invoices.search', [
            'reference' => $trx->reference,
            'email' => 'pemilik@gmail.com',
        ]))
            ->assertOk()
            ->assertSee('FAV-REAL-202601')
            ->assertSee('PlayerSecret99');
    }

    public function test_logged_in_customer_sees_only_own_transactions_on_invoices_page(): void
    {
        $owner = Customer::create([
            'name' => 'Owner Satu',
            'username' => 'ownersatu',
            'email' => 'owner1@gmail.com',
            'phone' => '081374928101',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $other = Customer::create([
            'name' => 'Other Dua',
            'username' => 'otherdua',
            'email' => 'other2@gmail.com',
            'phone' => '081374928102',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $ownTrx = $this->makeTrx(['reference' => 'FAV-OWN-1001', 'customer_id' => $owner->id, 'customer_email' => $owner->email]);
        $otherTrx = $this->makeTrx(['reference' => 'FAV-OTHER-2002', 'customer_id' => $other->id, 'customer_email' => $other->email]);

        $this->actingAs($owner, 'customer')
            ->get(route('storefront.invoices'))
            ->assertOk()
            ->assertSee($ownTrx->reference)
            ->assertDontSee($otherTrx->reference);
    }

    public function test_invoice_search_enforces_input_validation_and_rate_limiting(): void
    {
        // Input format tidak valid ditolak
        $this->get(route('storefront.invoices.search', ['reference' => 'INVALID REF <>!']))
            ->assertSessionHasErrors('reference');

        // Rate limiting: setelah 20 percobaan dari IP sama, percobaan ke-21 ditolak
        RateLimiter::clear('invoice-search:127.0.0.1');
        for ($i = 1; $i <= 20; $i++) {
            $this->get(route('storefront.invoices.search', ['reference' => "FAV-NONE-{$i}"]))->assertOk();
        }

        $this->get(route('storefront.invoices.search', ['reference' => 'FAV-NONE-21']))
            ->assertSessionHasErrors('reference');
    }

    public function test_all_order_and_payment_statuses_translate_to_indonesian_including_unknown_status_fallback(): void
    {
        $expected = [
            'unpaid'                => ['Menunggu Pembayaran', CustomerOrderStatus::TONE_WARNING],
            'awaiting_verification' => ['Menunggu Konfirmasi', CustomerOrderStatus::TONE_WARNING],
            'pending'               => ['Menunggu Konfirmasi', CustomerOrderStatus::TONE_WARNING],
            'waiting'               => ['Antri', CustomerOrderStatus::TONE_INFO],
            'processing'            => ['Diproses', CustomerOrderStatus::TONE_INFO],
            'paid'                  => ['Diproses', CustomerOrderStatus::TONE_INFO],
            'manual'                => ['Diproses', CustomerOrderStatus::TONE_INFO],
            'success'               => ['Berhasil', CustomerOrderStatus::TONE_SUCCESS],
            'completed'             => ['Berhasil', CustomerOrderStatus::TONE_SUCCESS],
            'failed'                => ['Gagal', CustomerOrderStatus::TONE_DANGER],
            'error'                 => ['Gagal', CustomerOrderStatus::TONE_DANGER],
            'canceled'              => ['Batal', CustomerOrderStatus::TONE_DANGER],
            'cancelled'             => ['Batal', CustomerOrderStatus::TONE_DANGER],
            'expired'               => ['Batal', CustomerOrderStatus::TONE_DANGER],
            'refund'                => ['Refund', CustomerOrderStatus::TONE_INFO],
            'refunded'              => ['Refund', CustomerOrderStatus::TONE_INFO],
            'partial'               => ['Diproses', CustomerOrderStatus::TONE_INFO],
            'mystery_english_status'=> ['Gagal', CustomerOrderStatus::TONE_DANGER],
            ''                      => ['Gagal', CustomerOrderStatus::TONE_DANGER],
        ];

        foreach ($expected as $raw => [$label, $tone]) {
            $res = CustomerOrderStatus::translate($raw);
            $this->assertSame($label, $res['label'], "Status '{$raw}' harus diterjemahkan ke '{$label}'");
            $this->assertSame($tone, $res['tone'], "Tone untuk status '{$raw}' harus '{$tone}'");
        }

        // Verifikasi resolve() untuk kombinasi VipTransaction nyata (paid + pending -> Diproses)
        $paidPending = new VipTransaction(['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING]);
        $this->assertSame('Diproses', CustomerOrderStatus::resolve($paidPending)['label']);

        $expiredLocal = new VipTransaction([
            'payment_status' => VipTransaction::PAY_UNPAID,
            'status' => VipTransaction::STATUS_UNPAID,
            'payment_expired_at' => now()->subMinute(),
        ]);
        $this->assertSame('Batal', CustomerOrderStatus::resolve($expiredLocal)['label']);

        $refunded = new VipTransaction(['payment_status' => VipTransaction::PAY_REFUND, 'status' => VipTransaction::STATUS_CANCELED]);
        $this->assertSame('Refund', CustomerOrderStatus::resolve($refunded)['label']);
    }

    public function test_invoice_search_and_customer_history_never_leak_english_status_labels(): void
    {
        $owner = Customer::create([
            'name' => 'Siti Bahasa',
            'username' => 'sitibahasa',
            'email' => 'siti.bahasa@gmail.com',
            'phone' => '081374928155',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $processing = $this->makeTrx([
            'reference' => 'FAV-ID-PROC',
            'customer_id' => $owner->id,
            'customer_email' => $owner->email,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
        ]);

        $this->makeTrx([
            'reference' => 'FAV-ID-CANC',
            'customer_id' => $owner->id,
            'customer_email' => $owner->email,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'status' => VipTransaction::STATUS_CANCELED,
        ]);

        $this->makeTrx([
            'reference' => 'FAV-ID-REF',
            'customer_id' => $owner->id,
            'customer_email' => $owner->email,
            'payment_status' => VipTransaction::PAY_REFUND,
            'status' => VipTransaction::STATUS_CANCELED,
        ]);

        $historyHtml = $this->actingAs($owner, 'customer')
            ->get(route('storefront.invoices'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Diproses', $historyHtml);
        $this->assertStringContainsString('Batal', $historyHtml);
        $this->assertStringContainsString('Refund', $historyHtml);
        $this->assertStringNotContainsString('>Processing<', $historyHtml);
        $this->assertStringNotContainsString('>Canceled<', $historyHtml);
        $this->assertStringNotContainsString('>Pending<', $historyHtml);

        $searchHtml = $this->get(route('storefront.invoices.search', ['reference' => $processing->reference]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Diproses', $searchHtml);
        $this->assertStringNotContainsString('>Processing<', $searchHtml);
    }
}
