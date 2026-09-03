<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\NewOrderAdminMail;
use App\Mail\OrderInvoiceMail;
use App\Models\Customer;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Midtrans\MidtransClient;
use App\Services\Midtrans\PaymentService;
use App\Services\Vipayment\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly MidtransClient $midtrans,
    ) {}

    /**
     * Buat pesanan lalu terbitkan tagihan Snap.
     *
     * Pesanan TIDAK diteruskan ke VIP Reseller di sini. Saldo baru dipotong
     * setelah webhook Midtrans mengonfirmasi pembayaran — lihat PaymentService.
     */
    public function store(Request $request): JsonResponse
    {
        // Rute ini tanpa middleware auth supaya tamu bisa checkout. Dua jalur
        // yang sah memakainya: API (Bearer token, guard sanctum) dan storefront
        // Blade (session, guard customer). Tanpa cabang kedua, pesanan dari
        // pelanggan yang sudah login di web tetap tercatat sebagai pesanan tamu
        // dan tidak pernah muncul di riwayat akunnya.
        /** @var Customer|null $customer */
        $customer = auth('sanctum')->user() ?? auth('customer')->user();

        $data = $request->validate([
            'service_id'      => ['required', Rule::exists('vip_services', 'id')],
            'target'          => 'required|string|max:190',
            'zone'            => 'nullable|string|max:64',
            'additional_data' => 'nullable|string|max:500',
            'quantity'        => 'nullable|integer|min:1|max:1000000',

            // Guest checkout: kontak wajib bila belum login.
            'name'  => [$customer ? 'nullable' : 'required', 'string', 'max:120'],
            'email' => [$customer ? 'nullable' : 'required', 'email', 'max:190'],
            'phone' => [$customer ? 'nullable' : 'required', 'string', 'max:24'],
        ], [
            'name.required'  => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi untuk pengiriman bukti pembayaran.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
        ]);

        $contact = [
            'customer_id'    => $customer?->id,
            'customer_name'  => $customer?->name ?? $data['name'],
            'customer_email' => $customer?->email ?? $data['email'],
            'customer_phone' => Customer::normalizePhone($customer?->phone ?? $data['phone']),
        ];

        /** @var VipService $service */
        $service = VipService::findOrFail($data['service_id']);

        // Klik ganda pada tombol bayar adalah cara termudah membuat tagihan kembar.
        $lock = Cache::lock(
            'checkout:' . sha1(($contact['customer_phone'] ?? $request->ip()) . '|' . $service->id . '|' . $data['target']),
            15
        );

        if (!$lock->get()) {
            return response()->json(['message' => 'Pesanan yang sama sedang diproses. Tunggu sebentar.'], 429);
        }

        try {
            $transaction = $this->orders->draft($service, $data, $contact + [
                'channel'        => VipTransaction::CHANNEL_WEB,
                'status'         => VipTransaction::STATUS_UNPAID,
                'payment_status' => VipTransaction::PAY_UNPAID,
            ]);

            $snap = $this->payments->issue($transaction);

            // Email adalah efek samping, bukan bagian dari keberhasilan checkout:
            // pesanan dan tagihan Snap sudah sah terbit di titik ini. Kegagalan
            // kirim email dicatat ke log tapi tidak membatalkan response sukses,
            // karena pelanggan tetap punya snap_token untuk membayar langsung
            // dari respons API meski emailnya tidak terkirim.
            $this->notify($transaction, $snap['redirect_url']);
        } catch (Throwable $e) {
            // Draft yang gagal diterbitkan tagihannya tidak boleh menggantung
            // sebagai pesanan tak berbayar di riwayat pelanggan.
            if (isset($transaction) && $transaction->trx_id === null) {
                $transaction->delete();
            }

            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            $lock->release();
        }

        return response()->json([
            'message' => 'Pesanan dibuat. Selesaikan pembayaran untuk memproses pesanan.',
            'data'    => [
                'reference'    => $transaction->reference,
                'amount'       => $transaction->sell_price,
                'snap_token'   => $snap['token'],
                'redirect_url' => $snap['redirect_url'],
                'expired_at'   => $snap['expired_at'],
                'client_key'   => $this->midtrans->clientKey(),
                'is_production'=> $this->midtrans->isProduction(),
            ],
        ], 201);
    }

    /**
     * Kirim tagihan ke pelanggan dan notifikasi ke admin. Dipanggil sesaat
     * setelah checkout dibuat — sebelum pembayaran dikonfirmasi — sehingga
     * isi email adalah tagihan/link bayar, bukan bukti lunas.
     */
    private function notify(VipTransaction $transaction, ?string $snapRedirectUrl): void
    {
        try {
            if ($transaction->customer_email) {
                Mail::to($transaction->customer_email)
                    ->send(new OrderInvoiceMail($transaction, $snapRedirectUrl));
            }
        } catch (Throwable $e) {
            Log::error("Gagal mengirim invoice ke pelanggan untuk {$transaction->reference}: {$e->getMessage()}");
        }

        try {
            Mail::to(config('mail-notifications.admin_email'), config('mail-notifications.admin_name'))
                ->send(new NewOrderAdminMail($transaction));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim notifikasi admin untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }
}
