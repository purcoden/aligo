<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Api\TransactionController;
use App\Models\Customer;
use App\Models\VipTransaction;
use App\Services\Fulfillment\OrderAccess;
use App\Services\Vipayment\TransactionUpdater;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\BuildsFulfillmentFixtures;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Endpoint status pembayaran + kontrol kepemilikan hasil pesanan.
 * Nomor referensi hanya membuka STATUS; token/kode/akun butuh bukti pemilik.
 */
class FulfillmentAccessTest extends TestCase
{
    use BuildsPaymentFixtures;
    use BuildsFulfillmentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        if (!Schema::hasTable('service_categories')) {
            Schema::create('service_categories', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 16)->default('game');
                $table->string('name', 120);
                $table->string('slug', 120)->unique();
                $table->string('label', 120)->nullable();
                $table->string('input_type', 40)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $this->makeService(10, 27, 'PLN100', 'prepaid', ['type' => 'token-pln'], 'PLN 100.000');
        $this->makeService(20, 1, 'ML5_0-S1A', 'game', [], '5 Diamonds');
    }

    /** Pesanan PLN sukses dengan token. */
    private function plnSuccess(array $overrides = []): VipTransaction
    {
        $t = $this->openOrderFor(10, 'PLN100', array_merge(['kind' => 'prepaid'], $overrides));
        app(TransactionUpdater::class)->apply($t, ['status' => 'success', 'note' => self::PLN_NOTE]);

        return $t->fresh();
    }

    private function statusUrl(VipTransaction $t): string
    {
        return route('storefront.payment.status', $t->reference);
    }

    private function grantedSession(VipTransaction $t): array
    {
        return ['fulfillment.granted' => [$t->reference => time()]];
    }

    // ---- kontrak status endpoint ----------------------------------------------------

    public function test_status_endpoint_keeps_the_existing_keys_and_adds_fulfillment(): void
    {
        $t = $this->paidTransaction(['status' => VipTransaction::STATUS_PENDING]);

        $json = $this->getJson($this->statusUrl($t))->assertOk()->json('data');

        $this->assertSame('paid', $json['payment_status']);
        $this->assertTrue($json['is_settled']);
        $this->assertFalse($json['expired']);
        $this->assertSame('processing', $json['fulfillment']['status']);
    }

    public function test_unpaid_order_reports_pending_fulfillment(): void
    {
        $t = $this->paidTransaction(['payment_status' => VipTransaction::PAY_UNPAID, 'status' => VipTransaction::STATUS_UNPAID]);

        $json = $this->getJson($this->statusUrl($t))->assertOk()->json('data.fulfillment');

        $this->assertSame('pending', $json['status']);
        $this->assertNull($json['result']);
    }

    public function test_every_status_response_is_no_store(): void
    {
        $t = $this->plnSuccess();

        $this->getJson($this->statusUrl($t))->assertHeader('Cache-Control', 'no-store, private');
        $this->withSession($this->grantedSession($t))->getJson($this->statusUrl($t))->assertHeader('Cache-Control', 'no-store, private');
    }

    // ---- reference saja TIDAK cukup ------------------------------------------------------

    public function test_reference_alone_never_reveals_the_token(): void
    {
        $t = $this->plnSuccess();

        $res  = $this->getJson($this->statusUrl($t))->assertOk();
        $data = $res->json('data.fulfillment');

        $this->assertSame('success', $data['status']);
        $this->assertSame('TOKEN', $data['type']);
        $this->assertTrue($data['locked']);
        $this->assertNull($data['result']);
        $this->assertStringNotContainsString('1234-5678-9012', $res->getContent());
        $this->assertStringNotContainsString('BUDI CONTOH', $res->getContent());
    }

    public function test_the_checkout_session_grant_unlocks_the_result(): void
    {
        $t = $this->plnSuccess();

        $data = $this->withSession($this->grantedSession($t))->getJson($this->statusUrl($t))->json('data.fulfillment');

        $this->assertFalse($data['locked']);
        $this->assertTrue($data['available']);
        $this->assertSame(self::PLN_TOKEN, $data['result']['value']);
        $this->assertSame('12345678901234567890', $data['result']['copy']);
    }

    public function test_a_grant_for_another_reference_does_not_unlock(): void
    {
        $t     = $this->plnSuccess();
        $other = $this->plnSuccess();

        $data = $this->withSession($this->grantedSession($other))->getJson($this->statusUrl($t))->json('data.fulfillment');

        $this->assertTrue($data['locked']);
        $this->assertNull($data['result']);
    }

    public function test_the_logged_in_owner_sees_the_result_but_another_customer_does_not(): void
    {
        $t = $this->plnSuccess(['customer_id' => 77]);

        $access  = app(OrderAccess::class);
        $request = Request::create('/');

        auth('customer')->setUser((new Customer())->forceFill(['id' => 77]));
        $this->assertTrue($access->allows($request, $t));

        auth('customer')->setUser((new Customer())->forceFill(['id' => 78]));
        $this->assertFalse($access->allows($request, $t));

        // Pesanan tamu (tanpa customer_id) tidak pernah cocok dengan akun mana pun.
        $guestOrder = $this->plnSuccess();
        auth('customer')->setUser((new Customer())->forceFill(['id' => 77]));
        $this->assertFalse($access->allows($request, $guestOrder));
    }

    public function test_order_access_records_and_checks_the_session_grant(): void
    {
        $t       = $this->plnSuccess();
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);

        $access = app(OrderAccess::class);
        $this->assertFalse($access->allows($request, $t));

        $access->grant($request, $t);

        $this->assertTrue($access->allows($request, $t));
    }

    // ---- verifikasi email / WhatsApp ----------------------------------------------------------

    public function test_verifying_with_the_checkout_email_unlocks_the_result(): void
    {
        $t = $this->plnSuccess();

        $this->post(route('storefront.payment.verify', $t->reference), ['contact' => 'BUDI@example.test'])
            ->assertRedirect(route('storefront.payment.show', $t->reference))
            ->assertSessionHas('fulfillment_verify', 'ok');

        $this->getJson($this->statusUrl($t))->assertJsonPath('data.fulfillment.available', true);
    }

    public function test_verifying_with_the_checkout_phone_in_another_format_unlocks_the_result(): void
    {
        $t = $this->plnSuccess();

        $this->post(route('storefront.payment.verify', $t->reference), ['contact' => '081234567890'])
            ->assertSessionHas('fulfillment_verify', 'ok');
    }

    public function test_wrong_email_and_wrong_phone_get_the_same_uniform_failure(): void
    {
        $t = $this->plnSuccess();

        $this->post(route('storefront.payment.verify', $t->reference), ['contact' => 'orang@lain.test'])
            ->assertSessionHas('fulfillment_verify', 'failed');
        $this->post(route('storefront.payment.verify', $t->reference), ['contact' => '081200000000'])
            ->assertSessionHas('fulfillment_verify', 'failed');

        $this->getJson($this->statusUrl($t))->assertJsonPath('data.fulfillment.locked', true);
    }

    public function test_empty_contact_is_rejected_and_grants_nothing(): void
    {
        $t = $this->plnSuccess();

        $this->post(route('storefront.payment.verify', $t->reference), ['contact' => ''])
            ->assertSessionHasErrors('contact');

        $this->getJson($this->statusUrl($t))->assertJsonPath('data.fulfillment.locked', true);
    }

    public function test_verification_is_rate_limited_per_reference_and_ip(): void
    {
        $t = $this->plnSuccess();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('storefront.payment.verify', $t->reference), ['contact' => "salah{$i}@lain.test"]);
        }

        // Setelah batas, bahkan email yang BENAR pun ditolak sementara.
        $this->post(route('storefront.payment.verify', $t->reference), ['contact' => 'budi@example.test'])
            ->assertSessionHas('fulfillment_verify', 'throttled');

        $this->getJson($this->statusUrl($t))->assertJsonPath('data.fulfillment.locked', true);

        RateLimiter::clear('fulfillment-verify:' . $t->reference . '|127.0.0.1');
    }

    public function test_verify_and_status_return_404_for_unknown_references(): void
    {
        $this->post('/pembayaran/ALGTIDAKADA/verifikasi', ['contact' => 'x@y.test'])->assertNotFound();
        $this->getJson('/pembayaran/ALGTIDAKADA/status')->assertNotFound();
    }

    // ---- tautan bertanda tangan dari email ----------------------------------------------------------

    public function test_signed_email_link_grants_ownership_and_redirects_to_the_order_page(): void
    {
        $t   = $this->plnSuccess();
        $url = app(OrderAccess::class)->signedUrl($t);

        $this->get($url)->assertRedirect(route('storefront.payment.show', $t->reference));

        $this->getJson($this->statusUrl($t))->assertJsonPath('data.fulfillment.available', true);
    }

    public function test_tampered_or_expired_signed_links_are_rejected(): void
    {
        $t   = $this->plnSuccess();
        $url = app(OrderAccess::class)->signedUrl($t);

        $this->get($url . 'x')->assertForbidden();
        $this->get(str_replace($t->reference, 'ALGLAINNYA', $url))->assertStatus(404);

        $expired = URL::temporarySignedRoute('storefront.order.access', now()->subMinute(), ['transaction' => $t->reference]);
        $this->get($expired)->assertForbidden();

        $this->getJson($this->statusUrl($t))->assertJsonPath('data.fulfillment.locked', true);
    }

    // ---- API transaksi (Api\TransactionController) ----------------------------------------------------

    public function test_transaction_api_never_returns_the_raw_note_but_gives_the_result_to_an_authorised_caller(): void
    {
        $t = $this->plnSuccess();

        $controller = app(TransactionController::class);

        $denied = $controller->show(Request::create('/', 'GET'), $t->reference);
        $this->assertSame(403, $denied->getStatusCode());

        $res  = $controller->show(Request::create('/', 'GET', ['contact' => 'budi@example.test']), $t->reference);
        $body = $res->getData(true)['data'];

        $this->assertSame(200, $res->getStatusCode());
        $this->assertNull($body['note'], 'note mentah provider tidak pernah dikirim');
        $this->assertSame(self::PLN_TOKEN, $body['fulfillment']['result']['value']);
        $this->assertStringNotContainsString('BUDI CONTOH/R1', json_encode($body));
    }

    public function test_transaction_api_with_a_wrong_contact_reveals_nothing(): void
    {
        $t = $this->plnSuccess();

        $res = app(TransactionController::class)->show(Request::create('/', 'GET', ['contact' => 'orang@lain.test']), $t->reference);

        $this->assertSame(403, $res->getStatusCode());
        $this->assertStringNotContainsString('1234-5678-9012', $res->getContent());
    }

    // ---- halaman pembayaran (server-render) ------------------------------------------------------------

    public function test_payment_page_hides_the_token_from_non_owners_and_shows_it_to_owners(): void
    {
        $t = $this->plnSuccess();

        $guest = $this->get(route('storefront.payment.show', $t->reference))->assertOk();
        $guest->assertHeader('Cache-Control', 'no-store, private');
        $guest->assertDontSee(self::PLN_TOKEN);
        $guest->assertSee('Lihat Detail Pesanan');

        $owner = $this->withSession($this->grantedSession($t))->get(route('storefront.payment.show', $t->reference))->assertOk();
        $owner->assertHeader('Cache-Control', 'no-store, private');
        $owner->assertSee(self::PLN_TOKEN);
        $owner->assertSee('Salin Token');
        $owner->assertSee('data-copy="12345678901234567890"', false);
    }
}
