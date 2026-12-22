<?php

namespace Tests\Feature;

use App\Mail\CustomerEmailOtpMail;
use App\Mail\Transport\BrevoApiTransport;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class EmailAuditFixesTest extends TestCase
{
    public function test_brevo_transport_uses_configured_sender_and_strips_internal_idempotency_header(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<brevo-123@aligo.id>'], 201),
        ]);

        $transport = new BrevoApiTransport(
            apiKey: 'xkeysib-test-fake-key',
            endpoint: BrevoApiTransport::DEFAULT_ENDPOINT,
            timeout: 10,
            enforceRateLimit: false,
            defaultFromEmail: 'fallback@aligo.id',
            defaultFromName: 'ALIGO Fallback',
        );

        $email = (new Email)
            ->from(new Address('fallback@aligo.id', 'ALIGO <Fallback>'))
            ->to(new Address('buyer@example.com', 'Pembeli <Test>'))
            ->subject('Uji Brevo Sender & Header')
            ->html('<p>Halo</p>');
        $email->getHeaders()->addTextHeader('X-Mail-Idempotency-Key', 'internal-secret-key-123');
        $email->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');

        $envelope = new Envelope(
            new Address('fallback@aligo.id'),
            [new Address('buyer@example.com')]
        );

        $transport->send($email, $envelope);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $headers = $data['headers'] ?? [];

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && ($data['sender']['email'] ?? null) === 'fallback@aligo.id'
                && ($data['sender']['name'] ?? null) === 'ALIGO  Fallback'
                && ($data['to'][0]['name'] ?? null) === 'Pembeli  Test'
                && ! array_key_exists('X-Mail-Idempotency-Key', $headers)
                && ($headers['X-Auto-Response-Suppress'] ?? null) === 'OOF, AutoReply';
        });
    }

    public function test_otp_mailable_falls_back_brand_and_sets_idempotency_key_header(): void
    {
        config([
            'registration.mail.from_address' => '',
            'registration.mail.from_name' => '',
            'mail.from.address' => 'noreply@aligo.id',
            'mail.from.name' => 'ALIGO',
        ]);

        $mailable = new CustomerEmailOtpMail(
            code: '123456',
            ttlMinutes: 10,
            recipientName: 'Budi',
            purpose: 'register',
            idempotencyKey: 'otp-999',
        );

        $content = $mailable->content();
        $headers = $mailable->headers();

        $this->assertSame('ALIGO', $content->with['brand']);
        $this->assertSame('otp-999', $headers->text['X-Mail-Idempotency-Key'] ?? null);
        $this->assertSame('OOF, AutoReply', $headers->text['X-Auto-Response-Suppress'] ?? null);
    }

    public function test_resend_primary_and_brevo_fallback_work_safely_with_otp_mailable(): void
    {
        Http::fake([
            'https://api.resend.com/emails' => Http::response([
                'name' => 'rate_limit_exceeded',
                'message' => 'Too many requests',
            ], 429),
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<brevo-otp-fallback@aligo.id>',
            ], 201),
        ]);

        config([
            'mail.default' => 'failover',
            'mail.from.address' => 'noreply@aligo.id',
            'mail.from.name' => 'ALIGO',
            'mail.security.rate_limit_enabled' => false,
            'services.resend.key' => 're_test_fake_key',
            'services.brevo.api_key' => 'xkeysib_test_fake_key',
            'services.brevo.sender_email' => 'noreply@aligo.id',
            'services.brevo.sender_name' => 'ALIGO',
        ]);

        Mail::purge('failover');
        Mail::to('user@example.com')->send(new CustomerEmailOtpMail(
            code: '654321',
            ttlMinutes: 10,
            recipientName: 'Ani',
            purpose: 'register',
            idempotencyKey: 'otp-failover-101',
        ));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.resend.com/emails'
            && $r->hasHeader('Idempotency-Key', 'otp-failover-101'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.brevo.com/v3/smtp/email'
            && ! array_key_exists('X-Mail-Idempotency-Key', $r->data()['headers'] ?? []));
    }
}
