<?php

namespace Tests\Feature;

use App\Mail\Transport\BrevoApiTransport;
use App\Models\Customer;
use App\Notifications\CustomerResetPassword;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class BrevoApiMailTransportTest extends TestCase
{
    private const FAKE_API_KEY = 'xkeysib-test-only-never-real-secret-value';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'mail.default' => 'brevo',
            'mail.from.address' => 'noreply@favordigital.id',
            'mail.from.name' => 'FAVOR Digital',
            'services.brevo.api_key' => self::FAKE_API_KEY,
            'services.brevo.endpoint' => BrevoApiTransport::DEFAULT_ENDPOINT,
            'services.brevo.timeout' => 10,
        ]);

        Mail::purge('brevo');
    }

    public function test_brevo_mailer_resolves_to_brevo_api_transport(): void
    {
        $mailer = Mail::mailer('brevo');

        $this->assertInstanceOf(BrevoApiTransport::class, $mailer->getSymfonyTransport());
        $this->assertSame('brevo', (string) $mailer->getSymfonyTransport());
    }

    public function test_sends_sender_recipient_subject_html_and_text_payload_to_brevo_api(): void
    {
        Http::fake([
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response([
                'messageId' => '<20261215.test@smtp-relay.mailin.fr>',
            ], 201),
        ]);

        $sent = Mail::mailer('brevo')->send(
            ['html' => 'emails.customer-reset-password', 'text' => 'emails.customer-reset-password'],
            ['name' => 'Budi', 'url' => 'https://favordigital.id/reset/token', 'expire' => 60],
            function (Message $message) {
                $message->to('budi@example.com', 'Budi Santoso')
                    ->subject('Uji Kirim Brevo');
            }
        );

        $this->assertNotNull($sent);
        $this->assertSame('<20261215.test@smtp-relay.mailin.fr>', $sent->getMessageId());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->method() === 'POST'
                && $request->url() === BrevoApiTransport::DEFAULT_ENDPOINT
                && $request->header('api-key') === [self::FAKE_API_KEY]
                && ($data['sender'] ?? null) === [
                    'email' => 'noreply@favordigital.id',
                    'name' => 'FAVOR Digital',
                ]
                && ($data['to'] ?? null) === [
                    ['email' => 'budi@example.com', 'name' => 'Budi Santoso'],
                ]
                && ($data['subject'] ?? null) === 'Uji Kirim Brevo'
                && is_string($data['htmlContent'] ?? null)
                && str_contains($data['htmlContent'], 'Budi')
                && is_string($data['textContent'] ?? null)
                && $data['textContent'] !== '';
        });
    }

    public function test_sends_cc_bcc_and_reply_to_without_leaking_cc_or_bcc_into_to(): void
    {
        Http::fake([
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<cc-bcc@brevo.test>'], 201),
        ]);

        Mail::mailer('brevo')->raw('Isi teks biasa untuk pengujian.', function (Message $message) {
            $message->to('buyer@example.com', 'Pembeli')
                ->cc('finance@example.com', 'Tim Keuangan')
                ->bcc('audit@example.com')
                ->replyTo('support@favordigital.id', 'CS FAVOR')
                ->subject('Pengujian CC BCC Reply-To');
        });

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return ($data['to'] ?? null) === [
                ['email' => 'buyer@example.com', 'name' => 'Pembeli'],
            ]
                && ($data['cc'] ?? null) === [
                    ['email' => 'finance@example.com', 'name' => 'Tim Keuangan'],
                ]
                && ($data['bcc'] ?? null) === [
                    ['email' => 'audit@example.com'],
                ]
                && ($data['replyTo'] ?? null) === [
                    'email' => 'support@favordigital.id',
                    'name' => 'CS FAVOR',
                ]
                && ($data['textContent'] ?? null) === 'Isi teks biasa untuk pengujian.'
                && ! array_key_exists('htmlContent', $data);
        });
    }

    public function test_customer_reset_password_notification_uses_favor_subject(): void
    {
        $customer = new Customer([
            'name' => 'Siti',
            'email' => 'siti@example.com',
        ]);

        $mailMessage = (new CustomerResetPassword('token-123'))->toMail($customer);

        $this->assertSame('Reset Kata Sandi — ALIGO', $mailMessage->subject);
    }

    public function test_http_error_throws_transport_exception_and_never_leaks_api_key(): void
    {
        Http::fake([
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response([
                'code' => 'unauthorized',
                'message' => 'Key rejected: '.self::FAKE_API_KEY,
            ], 401),
        ]);

        try {
            Mail::mailer('brevo')->raw('Test error', function (Message $message) {
                $message->to('buyer@example.com')->subject('Test HTTP Error');
            });

            $this->fail('Seharusnya melempar TransportException saat Brevo mengembalikan HTTP 401.');
        } catch (TransportException $exception) {
            $this->assertSame(401, $exception->getCode());
            $this->assertStringContainsString('HTTP 401', $exception->getMessage());
            $this->assertStringNotContainsString(self::FAKE_API_KEY, $exception->getMessage());
            $this->assertStringContainsString('[REDACTED]', $exception->getMessage());
        }
    }

    public function test_timeout_throws_transport_exception_without_leaking_api_key(): void
    {
        Http::fake([
            BrevoApiTransport::DEFAULT_ENDPOINT => function () {
                throw new ConnectionException('cURL error 28: Operation timed out with '.self::FAKE_API_KEY);
            },
        ]);

        try {
            Mail::mailer('brevo')->raw('Test timeout', function (Message $message) {
                $message->to('buyer@example.com')->subject('Test Timeout');
            });

            $this->fail('Seharusnya melempar TransportException saat koneksi ke Brevo timeout.');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('timeout', mb_strtolower($exception->getMessage()));
            $this->assertStringNotContainsString(self::FAKE_API_KEY, $exception->getMessage());
            $this->assertStringContainsString('[REDACTED]', $exception->getMessage());
        }
    }

    public function test_empty_api_key_fails_closed_without_sending_http_request(): void
    {
        config(['services.brevo.api_key' => '   ']);
        Mail::purge('brevo');

        Http::fake();

        try {
            Mail::mailer('brevo')->raw('Fail closed', function (Message $message) {
                $message->to('buyer@example.com')->subject('Test Empty Key');
            });

            $this->fail('Seharusnya gagal (fail closed) ketika BREVO_API_KEY kosong.');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('Brevo API key', $exception->getMessage());
        }

        Http::assertNothingSent();
    }
}
