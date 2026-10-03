<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use App\Support\StorefrontTicker;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Ticker header menyensor nama pembeli hanya di layer tampilan: data order
 * tetap utuh, dan nama kosong/null tidak membuat ticker error.
 */
class StorefrontTickerMaskingTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        Cache::flush();
    }

    public function test_ticker_shows_masked_names_and_keeps_stored_name_intact(): void
    {
        $this->paidTransaction(['customer_name' => 'Andika', 'status' => VipTransaction::STATUS_SUCCESS]);
        $this->paidTransaction(['customer_name' => 'Rio', 'status' => VipTransaction::STATUS_SUCCESS]);
        $this->paidTransaction(['customer_name' => null, 'status' => VipTransaction::STATUS_SUCCESS]);

        $users = array_column((new StorefrontTicker())->items(), 'user');

        $this->assertEqualsCanonicalizing(['An***ka', 'Ri***', 'Pelanggan'], $users);
        $this->assertNotContains('Andika', $users);
        $this->assertSame('Andika', VipTransaction::where('customer_name', 'Andika')->value('customer_name'));
    }
}
