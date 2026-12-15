<?php

namespace Tests\Feature;

use App\Mail\OrderInvoiceMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Mail\Transport\BrevoApiTransport;
use App\Mail\Transport\MailProviderException;
use App\Mail\Transport\ResendApiTransport;
use App\Mail\Transport\ResendBrevoFailoverTransport;
use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Notifications\CustomerResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ResendBrevoFailoverMailTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_RESEND_KEY = 're_test_only_never_real_resend_secret';

    private const FAKE_BREVO_KEY = 'xkeysib-test-only-never-real-brevo-secret';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();

        config([
            'mail.default' => 'failover',
            'mail.from.address' => 'noreply@favordigital.id',
            'mail.from.name' => 'FAVOR Digital',
            'services.resend.key' => self::FAKE_RESEND_KEY,
            'services.resend.endpoint' => ResendApiTransport::DEFAULT_ENDPOINT,
            'services.resend.timeout' => 10,
            'services.resend.from_email' => 'noreply@favordigital.id',
            'services.resend.from_name' => 'FAVOR Digital',
            'services.brevo.api_key' => self::FAKE_BREVO_KEY,
            'services.brevo.endpoint' => BrevoApiTransport::DEFAULT_ENDPOINT,
            'services.brevo.timeout' => 10,
        ]);

        Mail::purge('failover');
        Mail::purge('resend');
        Mail::purge('brevo');
    }

    public function test_1_resend_primary_sends_email_successfully_without_calling_brevo(): void
    {
        $this->assertInstanceOf(ResendBrevoFailoverTransport::class, Mail::mailer('failover')->getSymfonyTransport());

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_msg_1001'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<should-not-be-called>'], 201),
        ]);

        $sent = Mail::mailer('failover')->raw('Halo dari Resend primary', function (Message $message) {
            $message->to('user@example.com', 'Budi')->subject('Uji Resend Primary');
        });

        $this->assertNotNull($sent);
        $this->assertSame('re_msg_1001', $sent->getMessageId());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === ResendApiTransport::DEFAULT_ENDPOINT
                && $request->header('Authorization') === ['Bearer '.self::FAKE_RESEND_KEY]
                && $request->hasHeader('Idempotency-Key')
                && ($data['from'] ?? null) === 'FAVOR Digital <noreply@favordigital.id>'
                && ($data['to'] ?? null) === ['Budi <user@example.com>']
                && ($data['subject'] ?? null) === 'Uji Resend Primary'
                && ($data['text'] ?? null) === 'Halo dari Resend primary';
        });
    }

    public function test_2_resend_5xx_failure_automatically_fails_over_to_brevo(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['name' => 'application_error', 'message' => 'Internal server error'], 503),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-fallback-503>'], 201),
        ]);

        $sent = Mail::mailer('failover')->raw('Failover 503', function (Message $message) {
            $message->to('user@example.com')->subject('Uji Failover 503');
        });

        $this->assertNotNull($sent);
        $this->assertSame('<brevo-fallback-503>', $sent->getMessageId());
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === ResendApiTransport::DEFAULT_ENDPOINT);
        Http::assertSent(fn (Request $r) => $r->url() === BrevoApiTransport::DEFAULT_ENDPOINT);
    }

    public function test_3_resend_rate_limit_429_automatically_fails_over_to_brevo(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'rate_limit_exceeded',
                'message' => 'Too many requests',
            ], 429),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-429>'], 201),
        ]);

        $sent = Mail::mailer('failover')->raw('Rate limit test', function (Message $message) {
            $message->to('user@example.com')->subject('Uji Rate Limit');
        });

        $this->assertSame('<brevo-429>', $sent->getMessageId());
        Http::assertSentCount(2);
    }

    public function test_4_resend_quota_exceeded_automatically_fails_over_to_brevo(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'daily_quota_exceeded',
                'message' => 'You have reached your daily email sending quota.',
            ], 429),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-quota>'], 201),
        ]);

        $sent = Mail::mailer('failover')->raw('Quota test', function (Message $message) {
            $message->to('user@example.com')->subject('Uji Quota');
        });

        $this->assertSame('<brevo-quota>', $sent->getMessageId());
        Http::assertSentCount(2);
    }

    public function test_5_resend_timeout_is_ambiguous_and_does_not_blindly_fallback_to_brevo(): void
    {
        $resendAttempts = 0;
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => function () use (&$resendAttempts) {
                $resendAttempts++;
                throw new ConnectionException('cURL error 28: Operation timed out with '.self::FAKE_RESEND_KEY);
            },
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<must-not-send>'], 201),
        ]);

        try {
            Mail::mailer('failover')->raw('Timeout test', function (Message $message) {
                $message->to('user@example.com')->subject('Uji Timeout');
            });
            $this->fail('Seharusnya melempar MailProviderException saat Resend timeout.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_AMBIGUOUS_TIMEOUT, $e->category);
            $this->assertFalse($e->shouldFallback());
            $this->assertStringNotContainsString(self::FAKE_RESEND_KEY, $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }

        // Resend dicoba tepat 1x; Brevo TIDAK boleh dipanggil pada ambiguous timeout.
        $this->assertSame(1, $resendAttempts);
        Http::assertNotSent(fn (Request $r) => $r->url() === BrevoApiTransport::DEFAULT_ENDPOINT);
    }

    public function test_invalid_recipient_or_content_error_does_not_fallback_to_brevo(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'validation_error',
                'message' => 'Invalid `to` field. The email address needs to follow the `email@example.com` format.',
            ], 422),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<must-not-send>'], 201),
        ]);

        try {
            Mail::mailer('failover')->raw('Invalid content', function (Message $message) {
                $message->to('user@example.com')->subject('Uji Validation Error');
            });
            $this->fail('Seharusnya melempar MailProviderException untuk validation_error.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT, $e->category);
            $this->assertFalse($e->shouldFallback());
        }

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $r) => $r->url() === BrevoApiTransport::DEFAULT_ENDPOINT);
    }

    public function test_6_and_7_both_resend_and_brevo_failing_throws_safe_exception_without_leaking_keys(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'invalid_api_key',
                'message' => 'Unauthorized key '.self::FAKE_RESEND_KEY,
            ], 401),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response([
                'code' => 'unauthorized',
                'message' => 'Bad key '.self::FAKE_BREVO_KEY,
            ], 401),
        ]);

        try {
            Mail::mailer('failover')->raw('Both fail', function (Message $message) {
                $message->to('user@example.com')->subject('Uji Kedua Provider Gagal');
            });
            $this->fail('Seharusnya melempar TransportException saat Resend dan Brevo sama-sama gagal.');
        } catch (TransportException $e) {
            $this->assertStringNotContainsString(self::FAKE_RESEND_KEY, $e->getMessage());
            $this->assertStringNotContainsString(self::FAKE_BREVO_KEY, $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_8_idempotency_key_prevents_duplicate_email_delivery(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_dedup_1'], 200),
        ]);

        $sendOnce = function (): void {
            Mail::mailer('failover')->raw('Pesan idempoten', function (Message $message) {
                $message->to('user@example.com')->subject('Uji Dedup');
                $message->getHeaders()->addTextHeader('X-Mail-Idempotency-Key', 'order-invoice-FAV-DEDUP-1');
            });
        };

        $sendOnce();
        $sendOnce(); // Replay dengan idempotency key sama harus di-skip.

        Http::assertSentCount(1);
    }

    public function test_9_and_10_registration_otp_and_verification_work_through_failover_mailer(): void
    {
        config(['registration.otp_enabled' => true]);

        $capturedOtp = null;
        Http::fake([
            // Simulasikan Resend 429 agar sekaligus menguji OTP jatuh ke Brevo dengan mulus.
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['name' => 'rate_limit_exceeded', 'message' => 'limit'], 429),
            BrevoApiTransport::DEFAULT_ENDPOINT => function (Request $request) use (&$capturedOtp) {
                $text = (string) ($request->data()['textContent'] ?? '');
                if (preg_match('/\b(\d{6})\b/', $text, $m) === 1) {
                    $capturedOtp = $m[1];
                }

                return Http::response(['messageId' => '<otp-failover@brevo>'], 201);
            },
        ]);

        $this->post(route('storefront.register.submit'), [
            'name' => 'Raka Pratama',
            'username' => 'rakapratama',
            'email' => 'raka@gmail.com',
            'phone' => '081374928188',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('storefront.verify-email'));

        $this->assertNotNull($capturedOtp);

        $this->post(route('storefront.verify-email.submit'), ['code' => $capturedOtp])
            ->assertRedirect(route('storefront.dashboard.index'));

        $customer = Customer::where('email', 'raka@gmail.com')->firstOrFail();
        $this->assertTrue($customer->hasVerifiedEmail());
    }

    public function test_11_reset_password_notification_works_through_failover_mailer(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_reset_1'], 200),
        ]);

        $customer = Customer::create([
            'name' => 'Sari',
            'username' => 'sarireset',
            'email' => 'sari@gmail.com',
            'phone' => '081374928177',
            'password' => 'Password123!',
            'is_active' => true,
        ]);

        $customer->notify(new CustomerResetPassword('reset-token-abc'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r): bool {
            return $r->url() === ResendApiTransport::DEFAULT_ENDPOINT
                && ($r->data()['subject'] ?? null) === 'Reset Kata Sandi — FAVOR';
        });
    }

    public function test_12_invoice_and_transaction_status_emails_work_through_failover_mailer(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_trx_1'], 200),
        ]);

        $cat = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-failover-mail',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $svc = VipService::create([
            'service_category_id' => $cat->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-FO',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ]);

        $acc = ManualTransferAccount::create([
            'bank_code' => 'bca',
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'priority' => 1,
        ]);

        $trx = VipTransaction::create([
            'reference' => 'FAV-FO-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $svc->id,
            'service_code' => $svc->code,
            'service_name' => $svc->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20123,
            'payment_unique_code' => 123,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'manual_transfer_account_id' => $acc->id,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'status' => VipTransaction::STATUS_UNPAID,
            'customer_name' => 'Budi',
            'customer_email' => 'budi@gmail.com',
            'customer_phone' => '6281374928154',
        ]);

        Mail::to('budi@gmail.com')->send(new OrderInvoiceMail($trx));

        $trx->update(['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_SUCCESS]);
        Mail::to('budi@gmail.com')->send(new OrderStatusUpdatedMail($trx));

        Http::assertSentCount(2);
    }

    public function test_13_queued_mail_and_retry_work_through_failover_mailer(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_queued_1'], 200),
        ]);

        $cat = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-queued-mail',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $svc = VipService::create([
            'service_category_id' => $cat->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-Q',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ]);

        $trx = VipTransaction::create([
            'reference' => 'FAV-Q-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $svc->id,
            'service_code' => $svc->code,
            'service_name' => $svc->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_name' => 'Queue Buyer',
            'customer_email' => 'queue@example.com',
            'customer_phone' => '6281374928154',
        ]);

        Mail::to('queue@example.com')->queue(new OrderStatusUpdatedMail($trx));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === ResendApiTransport::DEFAULT_ENDPOINT
            && ($r->data()['to'] ?? null) === ['queue@example.com']);
    }

    public function test_http_422_with_quota_error_code_fails_over_to_brevo(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'monthly_quota_exceeded',
                'message' => 'You have reached your monthly email sending quota.',
            ], 422),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-422-quota>'], 201),
        ]);

        $sent = Mail::mailer('failover')->raw('Quota 422 test', function (Message $message) {
            $message->to('user@example.com')->subject('Uji 422 Quota');
        });

        $this->assertNotNull($sent);
        $this->assertSame('<brevo-422-quota>', $sent->getMessageId());
        Http::assertSentCount(2);
    }

    public function test_http_422_with_invalid_payload_error_code_does_not_fail_over(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'invalid_attachment',
                'message' => 'Attachment must have either a content or path.',
            ], 422),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<must-not-send>'], 201),
        ]);

        try {
            Mail::mailer('failover')->raw('Invalid payload 422 test', function (Message $message) {
                $message->to('user@example.com')->subject('Uji 422 Invalid Payload');
            });
            $this->fail('Seharusnya melempar MailProviderException untuk 422 invalid_attachment.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT, $e->category);
            $this->assertFalse($e->shouldFallback());
        }

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $r) => $r->url() === BrevoApiTransport::DEFAULT_ENDPOINT);
    }

    public function test_http_401_auth_error_fails_over_to_brevo(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'invalid_api_key',
                'message' => 'API key is invalid.',
            ], 401),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-401-fallback>'], 201),
        ]);

        $sent = Mail::mailer('failover')->raw('Auth 401 test', function (Message $message) {
            $message->to('user@example.com')->subject('Uji 401 Auth');
        });

        $this->assertNotNull($sent);
        $this->assertSame('<brevo-401-fallback>', $sent->getMessageId());
        Http::assertSentCount(2);
    }

    public function test_http_403_domain_not_verified_does_not_blindly_fail_over(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response([
                'name' => 'validation_error',
                'message' => 'The favordigital.id domain is not verified.',
            ], 403),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<must-not-send>'], 201),
        ]);

        try {
            Mail::mailer('failover')->raw('Unverified domain 403', function (Message $message) {
                $message->to('user@example.com')->subject('Uji 403 Domain');
            });
            $this->fail('Seharusnya melempar MailProviderException untuk 403 domain not verified.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_INVALID_SENDER_OR_DOMAIN, $e->category);
            $this->assertFalse($e->shouldFallback());
        }

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $r) => $r->url() === BrevoApiTransport::DEFAULT_ENDPOINT);
    }

    public function test_queue_retry_after_ambiguous_timeout_never_switches_to_brevo_and_succeeds_on_resend_retry(): void
    {
        $resendAttempt = 0;
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => function () use (&$resendAttempt) {
                $resendAttempt++;
                if ($resendAttempt === 1) {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }
                if ($resendAttempt === 2) {
                    return Http::response(['name' => 'application_error', 'message' => 'Temporary 503'], 503);
                }

                return Http::response(['id' => 're_retry_recovered'], 200);
            },
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<must-not-send>'], 201),
        ]);

        $sendWithFixedKey = function () {
            return Mail::mailer('failover')->raw('Retry after timeout', function (Message $message) {
                $message->to('user@example.com')->subject('Uji Retry Timeout');
                $message->getHeaders()->addTextHeader('X-Mail-Idempotency-Key', 'retry-timeout-key-001');
            });
        };

        // Percobaan 1: Timeout ambigu -> tidak fallback ke Brevo, menandai mail:ambiguous.
        try {
            $sendWithFixedKey();
            $this->fail('Percobaan 1 seharusnya melempar MailProviderException (ambiguous_timeout).');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_AMBIGUOUS_TIMEOUT, $e->category);
        }

        // Percobaan 2 (retry queue): Resend balas 503, namun karena kunci pernah ambiguous timeout,
        // tetap DILARANG pindah ke Brevo agar tidak berisiko kirim ganda lintas provider.
        try {
            $sendWithFixedKey();
            $this->fail('Percobaan 2 seharusnya tetap melempar MailProviderException tanpa fallback ke Brevo.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_PROVIDER_UNAVAILABLE, $e->category);
        }

        // Percobaan 3 (retry queue): Resend pulih dengan Idempotency-Key sama -> sukses.
        $sent = $sendWithFixedKey();
        $this->assertNotNull($sent);
        $this->assertSame('re_retry_recovered', $sent->getMessageId());

        $this->assertSame(3, $resendAttempt);
        Http::assertNotSent(fn (Request $r) => $r->url() === BrevoApiTransport::DEFAULT_ENDPOINT);
    }

    public function test_cache_dedup_allows_two_distinct_emails_and_legitimate_resend(): void
    {
        $seenIdempotencyKeys = [];
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => function (Request $request) use (&$seenIdempotencyKeys) {
                $seenIdempotencyKeys[] = $request->header('Idempotency-Key')[0] ?? null;

                return Http::response(['id' => 're_distinct_'.count($seenIdempotencyKeys)], 200);
            },
        ]);

        // Email 1 (misal OTP pertama)
        Mail::mailer('failover')->raw('Kode OTP Anda: 111222', function (Message $message) {
            $message->to('user@example.com')->subject('Kode Verifikasi FAVOR');
        });

        // Email 2 (misal kirim ulang OTP sah dengan kode berbeda ke penerima & subjek sama)
        Mail::mailer('failover')->raw('Kode OTP Anda: 333444', function (Message $message) {
            $message->to('user@example.com')->subject('Kode Verifikasi FAVOR');
        });

        // Email 3 (pengiriman ulang sah yang identik body namun Message-ID baru)
        Mail::mailer('failover')->raw('Kode OTP Anda: 333444', function (Message $message) {
            $message->to('user@example.com')->subject('Kode Verifikasi FAVOR');
        });

        Http::assertSentCount(3);
        $this->assertCount(3, array_unique(array_filter($seenIdempotencyKeys)));
    }
}
