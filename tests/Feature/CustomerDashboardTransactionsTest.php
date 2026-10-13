<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\VipTransaction;
use App\Support\CustomerOrderStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Tahap 2: kartu/tabel transaksi dashboard. Tautan ke halaman pembayaran yang
 * sudah ada, tombol Bayar hanya untuk pesanan yang memang perlu dibayar, tanpa
 * aksen garis kiri, dan data hanya milik pelanggan yang login.
 */
class CustomerDashboardTransactionsTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDashboardSchema();
    }

    private function customer(string $username = 'achmad.g'): Customer
    {
        return Customer::create([
            'name' => 'Achmad Gozali', 'username' => $username, 'email' => $username . '@example.test',
            'phone' => '081234567890', 'password' => 'secret-password', 'is_active' => true,
        ]);
    }

    private function trx(Customer $c, string $ref, array $overrides = []): VipTransaction
    {
        $t = new VipTransaction();
        $t->forceFill(array_merge([
            'reference' => $ref, 'customer_id' => $c->id, 'service_name' => 'Mobile Legends 86 Diamonds',
            'target' => '123456789', 'zone' => '2001', 'sell_price' => 22500, 'status' => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID, 'kind' => 'game',
        ], $overrides))->save();

        return $t;
    }

    public function test_needs_payment_rules(): void
    {
        $unpaid = new VipTransaction(['status' => VipTransaction::STATUS_UNPAID, 'payment_status' => VipTransaction::PAY_UNPAID]);
        $this->assertTrue(CustomerOrderStatus::needsPayment($unpaid));

        $future = clone $unpaid;
        $future->payment_expired_at = now()->addHour();
        $this->assertTrue(CustomerOrderStatus::needsPayment($future));

        $expired = clone $unpaid;
        $expired->payment_expired_at = now()->subMinute();
        $this->assertFalse(CustomerOrderStatus::needsPayment($expired));

        $awaiting = new VipTransaction(['status' => VipTransaction::STATUS_UNPAID, 'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]);
        $this->assertFalse(CustomerOrderStatus::needsPayment($awaiting));

        $paid = new VipTransaction(['status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID]);
        $this->assertFalse(CustomerOrderStatus::needsPayment($paid));

        $canceled = new VipTransaction(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_UNPAID]);
        $this->assertFalse(CustomerOrderStatus::needsPayment($canceled));
    }

    public function test_history_renders_reference_style_table_cards_detail_buttons_and_payment_links(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');

        $this->trx($me, 'ALGUNPAID0001');
        $this->trx($me, 'ALGDONE00001', [
            'status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID,
        ]);

        $html = preg_replace('/\s+/', ' ', $this->get('/dashboard/history')->assertOk()->getContent());

        // Struktur seperti referensi: legenda, toolbar, tabel, info + pagination, dialog detail.
        foreach (['data-role="status-legend"', 'Tampilkan', 'data-role="history-per-page"', 'Cari:', 'ag-trx-table', 'ag-trx-list',
                  'Menampilkan 1 sampai 2 dari 2 data', 'data-role="trx-dialog"', 'dashboard-history.js'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        // Kolom: Tanggal · Layanan · Tujuan · Detail (th ber-scope).
        foreach (['Tanggal', 'Layanan', 'Tujuan', 'Detail'] as $col) {
            $this->assertMatchesRegularExpression('/<th scope="col"[^>]*>\s*' . $col . '\s*<\/th>/', $html);
        }

        // Tombol Detail untuk SETIAP baris (ikon), menaut ke halaman pesanan sebagai fallback tanpa JS.
        $this->assertStringContainsString('aria-label="Detail pesanan ALGUNPAID0001"', $html);
        $this->assertStringContainsString('aria-label="Detail pesanan ALGDONE00001"', $html);
        $this->assertStringContainsString('href="' . route('storefront.payment.show', 'ALGUNPAID0001') . '"', $html);

        // "Bayar" hanya untuk pesanan yang memang perlu dibayar.
        $this->assertStringContainsString('aria-label="Bayar pesanan ALGUNPAID0001"', $html);
        $this->assertStringNotContainsString('Bayar pesanan ALGDONE00001', $html);

        // Tombol salin tujuan + kotak baca-saja.
        $this->assertStringContainsString('data-role="copy-target"', $html);
        $this->assertStringContainsString('readonly value="123456789 (2001)"', $html);
        $this->assertStringContainsString('Menunggu Pembayaran', $html);
    }

    public function test_detail_payload_has_real_fields_only_and_leaks_nothing_internal(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');

        $t = $this->trx($me, 'ALGDETAIL001', [
            'status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID,
            'trx_id' => 'VP-SECRET-PROVIDER-ID', 'service_code' => 'ML5-SECRET', 'cost_price' => 7777,
            'note' => 'catatan-internal-provider', 'quantity' => 2, 'payment_method' => 'QRIS', 'paid_at' => now(),
        ]);

        $rows = \App\Support\CustomerTransactionDetail::rows($t->refresh());
        $labels = array_column($rows, 0);

        foreach (['Nomor Invoice', 'Layanan', 'Tujuan', 'Jumlah Pemesanan', 'Harga', 'Status', 'Metode Pembayaran', 'Tanggal Transaksi', 'Terakhir Diperbarui', 'Dibayar Pada'] as $label) {
            $this->assertContains($label, $labels);
        }
        $this->assertSame('2', collect($rows)->firstWhere(0, 'Jumlah Pemesanan')[1]);
        $this->assertSame('Rp 22.500', collect($rows)->firstWhere(0, 'Harga')[1]);

        $html = $this->get('/dashboard/history')->assertOk()->getContent();
        foreach (['VP-SECRET-PROVIDER-ID', 'ML5-SECRET', '7777', 'catatan-internal-provider'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_detail_json_in_the_page_cannot_break_out_of_its_attribute(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');

        $this->trx($me, 'ALGXSS000001', ['service_name' => "Evil '\"><script>alert(1)</script>"]);

        $html = $this->get('/dashboard/history')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertMatchesRegularExpression("/data-detail='[^']*'/", $html);
    }

    public function test_history_pagination_shows_numbered_pages_and_per_page_option(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');

        foreach (range(1, 23) as $i) {
            $this->trx($me, 'ALGPAGE' . str_pad((string) $i, 5, '0', STR_PAD_LEFT));
        }

        $flat = fn (string $h) => preg_replace('/\s+/', ' ', $h);
        $html = $flat($this->get('/dashboard/history')->assertOk()->getContent());

        $this->assertStringContainsString('Menampilkan 1 sampai 10 dari 23 data', $html);
        $this->assertStringContainsString('class="ag-pager"', $html);
        $this->assertStringContainsString('aria-current="page">1</span>', $html);
        $this->assertStringContainsString('aria-label="Halaman 3"', $html);

        $page3 = $flat($this->get('/dashboard/history?page=3')->assertOk()->getContent());
        $this->assertStringContainsString('Menampilkan 21 sampai 23 dari 23 data', $page3);

        $all = $flat($this->get('/dashboard/history?per_page=25')->assertOk()->getContent());
        $this->assertStringContainsString('Menampilkan 1 sampai 23 dari 23 data', $all);
        $this->assertStringNotContainsString('class="ag-pager"', $all);
    }

    public function test_history_only_lists_the_logged_in_customers_transactions(): void
    {
        $me    = $this->customer();
        $other = $this->customer('orang.lain');
        $this->actingAs($me, 'customer');

        $this->trx($me, 'ALGMINE000001');
        $this->trx($other, 'ALGOTHER00001');

        $html = $this->get('/dashboard/history')->assertOk()->getContent();

        $this->assertStringContainsString('ALGMINE000001', $html);
        $this->assertStringNotContainsString('ALGOTHER00001', $html);
    }

    public function test_history_empty_state_and_filter_chips(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');

        $html = $this->get('/dashboard/history')->assertOk()->getContent();
        $this->assertStringContainsString('Kamu belum punya transaksi.', $html);
        $this->assertStringContainsString('ag-empty', $html);
        $this->assertStringNotContainsString('ag-filter-chips', $html);

        $filtered = $this->get('/dashboard/history?q=zzz&status=unpaid')->assertOk()->getContent();
        $this->assertStringContainsString('ag-filter-chips', $filtered);
        $this->assertStringContainsString('Tidak ada transaksi yang cocok dengan filter ini.', $filtered);
        $this->assertStringContainsString('Cari: zzz', $filtered);
        $this->assertStringContainsString('Status: Menunggu Pembayaran', $filtered);
    }

    public function test_dashboard_stats_use_neutral_cards_without_left_accent_variants(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');
        $this->trx($me, 'ALGTODAY00001');

        $html = $this->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('ag-summary', $html);
        $this->assertStringNotContainsString('ag-stat-card--', $html);
        $this->assertStringNotContainsString('ag-profile-card', $html);

        $css = file_get_contents(public_path('assets/css/dashboard.css'));
        $this->assertDoesNotMatchRegularExpression('/border-left\s*:\s*[2-9]px/', $css);
    }

    public function test_report_page_renders_neutral_stats(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $html = $this->get('/dashboard/report')->assertOk()->getContent();

        $this->assertStringContainsString('ag-stat-row', $html);
        $this->assertStringNotContainsString('ag-stat-card', $html);
        $this->assertStringContainsString('Belum ada transaksi berbayar pada periode ini.', $html);
    }
}
