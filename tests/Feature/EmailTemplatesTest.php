<?php

namespace Tests\Feature;

use App\Mail\ManualTransferProofReceivedMail;
use App\Mail\ManualTransferProofSubmittedMail;
use App\Mail\ManualTransferRejectedMail;
use App\Mail\NewOrderAdminMail;
use App\Mail\OrderFulfilledMail;
use App\Mail\OrderInvoiceMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Mail\PaymentRejectedByProviderMail;
use App\Mail\PaymentSettledAdminMail;
use App\Mail\ProviderBalanceShortageMail;
use App\Models\ManualTransferAccount;
use App\Models\VipTransaction;
use App\Notifications\CustomerResetPassword;
use Illuminate\Mail\Mailable;
use Tests\TestCase;

/**
 * Semua email Aligo sekarang full HTML (view:), bukan Markdown Mailable —
 * dites dengan me-render tiap Mailable/Notification apa adanya dan
 * memeriksa isinya, TANPA database (model dibuat in-memory, tidak
 * disimpan) karena 'vip_transactions' tidak dibuat migration manapun di
 * repo ini (lihat catatan yang sama di
 * tests/Feature/Auth/SanctumGuardResolutionTest.php).
 *
 * Fokus verifikasi:
 *  - render berhasil tanpa exception (Blade valid, bukan sisa sintaks
 *    Markdown @component yang lupa dibuang);
 *  - tombol WhatsApp SELALU memakai nomor baru (085123607821 -> 6285123607821)
 *    dan HANYA muncul di email yang dibaca pelanggan, bukan di notifikasi
 *    internal admin;
 *  - pesan WhatsApp yang sudah terisi (wa.me ?text=) relevan dengan
 *    konteks email (menyebut nomor referensi transaksi).
 */
class EmailTemplatesTest extends TestCase
{
    private function transaction(array $attrs = []): VipTransaction
    {
        $t = new VipTransaction(array_merge([
            'reference'      => 'ALG' . '250101120000ABCD',
            'kind'           => 'game',
            'service_code'   => 'ML100',
            'service_name'   => '100 Diamonds Mobile Legends',
            'target'         => '1963757683',
            'zone'           => '19257',
            'quantity'       => 1,
            'cost_price'     => 15000,
            'sell_price'     => 16500,
            'status'         => 'pending',
            'payment_status' => 'unpaid',
            'payment_amount' => 16500,
            'payment_fee'    => 0,
            'customer_name'  => 'Budi Santoso',
            'customer_email' => 'budi@example.test',
            'customer_phone' => '6281234567890',
        ], $attrs));

        $t->id = $attrs['id'] ?? 1;

        return $t;
    }

    private function assertRendersFullHtml(Mailable $mail): string
    {
        $html = $mail->render();

        $this->assertStringContainsString('<!DOCTYPE html', $html);
        $this->assertStringContainsString('ALG250101120000ABCD', $html);
        // Bukan sisa markdown mail::message yang lupa dikonversi.
        $this->assertStringNotContainsString('@component', $html);

        return $html;
    }

    private function assertHasWhatsAppCta(string $html, string $mustContainInMessage): void
    {
        $this->assertStringContainsString('wa.me/6285123607821', $html);
        $this->assertStringContainsString(rawurlencode($mustContainInMessage), $html);
    }

    private function assertHasNoWhatsAppCta(string $html): void
    {
        $this->assertStringNotContainsString('wa.me/', $html);
        $this->assertStringNotContainsString('Chat via WhatsApp', $html);
    }

    public function test_order_invoice_gateway_flow_renders_and_has_whatsapp_cta(): void
    {
        $transaction = $this->transaction();
        $html = $this->assertRendersFullHtml(new OrderInvoiceMail($transaction));

        $this->assertStringContainsString('Petunjuk Pembayaran', $html);
        $this->assertHasWhatsAppCta($html, 'ALG250101120000ABCD');
    }

    public function test_order_invoice_manual_transfer_flow_shows_bank_details(): void
    {
        $account = new ManualTransferAccount([
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT Aligo Digital',
        ]);
        $account->id = 1;

        $transaction = $this->transaction(['payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER]);
        $transaction->setRelation('manualTransferAccount', $account);

        $html = $this->assertRendersFullHtml(new OrderInvoiceMail($transaction));

        $this->assertStringContainsString('Konfirmasi Pembayaran', $html);
        $this->assertStringContainsString('1234567890', $html);
        $this->assertStringContainsString('BCA', $html);
    }

    public function test_order_fulfilled_renders_and_has_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(new OrderFulfilledMail($this->transaction(['status' => 'pending'])));

        $this->assertHasWhatsAppCta($html, 'ALG250101120000ABCD');
    }

    public function test_order_status_updated_failed_has_whatsapp_cta_mentioning_failure(): void
    {
        $transaction = $this->transaction(['status' => 'error']);
        $html = $this->assertRendersFullHtml(new OrderStatusUpdatedMail($transaction));

        $this->assertStringContainsString('GAGAL', $html);
        $this->assertHasWhatsAppCta($html, 'gagal diproses');
    }

    public function test_order_status_updated_success_has_whatsapp_cta(): void
    {
        $transaction = $this->transaction(['status' => VipTransaction::STATUS_SUCCESS]);
        $html = $this->assertRendersFullHtml(new OrderStatusUpdatedMail($transaction));

        $this->assertStringContainsString('BERHASIL', $html);
        $this->assertHasWhatsAppCta($html, 'ALG250101120000ABCD');
    }

    public function test_manual_transfer_proof_received_has_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(
            new ManualTransferProofReceivedMail($this->transaction([
                'payment_group'  => VipTransaction::GROUP_MANUAL_TRANSFER,
                'transfer_amount' => 16500,
            ]))
        );

        $this->assertStringContainsString('Menunggu Verifikasi', $html);
        $this->assertHasWhatsAppCta($html, 'ALG250101120000ABCD');
    }

    public function test_manual_transfer_rejected_has_whatsapp_cta_mentioning_reason(): void
    {
        $html = $this->assertRendersFullHtml(
            new ManualTransferRejectedMail($this->transaction(), 'Nominal tidak sesuai dengan tagihan')
        );

        $this->assertStringContainsString('Nominal tidak sesuai dengan tagihan', $html);
        $this->assertHasWhatsAppCta($html, 'Nominal tidak sesuai dengan tagihan');
    }

    public function test_new_order_admin_has_no_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(new NewOrderAdminMail($this->transaction()));

        $this->assertHasNoWhatsAppCta($html);
    }

    public function test_manual_transfer_proof_submitted_admin_has_no_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(
            new ManualTransferProofSubmittedMail($this->transaction(['payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER]))
        );

        $this->assertHasNoWhatsAppCta($html);
    }

    public function test_payment_rejected_admin_has_no_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(
            new PaymentRejectedByProviderMail($this->transaction(), 'Saldo tidak mencukupi')
        );

        $this->assertHasNoWhatsAppCta($html);
    }

    public function test_payment_settled_admin_has_no_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(new PaymentSettledAdminMail($this->transaction()));

        $this->assertHasNoWhatsAppCta($html);
    }

    public function test_provider_balance_shortage_admin_has_no_whatsapp_cta(): void
    {
        $html = $this->assertRendersFullHtml(
            new ProviderBalanceShortageMail($this->transaction(), 'Saldo reseller habis')
        );

        $this->assertHasNoWhatsAppCta($html);
    }

    public function test_customer_reset_password_notification_renders_full_html_with_whatsapp_cta(): void
    {
        $notification = new CustomerResetPassword('sample-token');
        $customer = new \App\Models\Customer(['name' => 'Budi Santoso', 'email' => 'budi@example.test']);

        $mailMessage = $notification->toMail($customer);
        $html = $mailMessage->render();

        $this->assertStringContainsString('<!DOCTYPE html', $html);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $html);
        $this->assertStringContainsString('wa.me/6285123607821', $html);
    }
}
