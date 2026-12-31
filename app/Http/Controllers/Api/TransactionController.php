<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Support\CustomerOrderStatus;
use App\Support\ServiceLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    /** Riwayat milik pelanggan yang sedang login. */
    public function index(Request $request): JsonResponse
    {
        $transactions = VipTransaction::where('customer_id', $request->user()->id)
            ->excludeOwnerReplacements()
            ->latest('id')
            ->paginate(min(50, (int) $request->integer('per_page', 15)));

        return response()->json([
            'data' => collect($transactions->items())->map(fn(VipTransaction $t) => $this->row($t)),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page'    => $transactions->lastPage(),
                'total'        => $transactions->total(),
            ],
        ]);
    }

    /**
     * Lacak satu transaksi.
     *
     * Pesanan tamu tidak punya sesi, jadi nomor invoice saja tidak cukup —
     * penelusuran wajib disertai email atau nomor WhatsApp yang dipakai saat
     * checkout. Tanpa itu, siapa pun yang menebak nomor invoice bisa membaca
     * data pembeli lain.
     */
    public function show(Request $request, string $reference): JsonResponse
    {
        $transaction = VipTransaction::where('reference', $reference)->first();

        if ($transaction === null) {
            return response()->json(['message' => 'Transaksi tidak ditemukan.'], 404);
        }

        if (!$this->authorizedFor($request, $transaction)) {
            return response()->json([
                'message' => 'Sertakan email atau nomor WhatsApp yang dipakai saat checkout.',
            ], 403);
        }

        if ($transaction->isOwnerReplacement()) {
            $original = $transaction->replacesOriginalTransaction();
            if ($original !== null) {
                $transaction = $original;
            }
        }

        // Detail memuat hasil pesanan (token/kode/akun): jangan pernah di-cache.
        return response()->json(['data' => $this->row($transaction, true)])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache']);
    }

    private function authorizedFor(Request $request, VipTransaction $transaction): bool
    {
        $customer = auth('sanctum')->user();

        if ($customer !== null && $transaction->customer_id !== null && (int) $transaction->customer_id === (int) $customer->id) {
            return true;
        }

        $contact = trim((string) $request->query('contact'));

        return app(\App\Services\Fulfillment\OrderAccess::class)->verifyContact($transaction, $contact);
    }

    /** @return array<string, mixed> */
    private function row(VipTransaction $t, bool $detailed = false): array
    {
        $row = [
            'reference'      => $t->reference,
            'service_name'   => ServiceLabel::clean($t->service_name),
            'target'         => $t->target,
            'zone'           => $t->zone,
            'quantity'       => $t->quantity,
            'amount'             => $t->sell_price,
            'status'             => $t->display_status,
            'fulfillment_status' => $t->status,
            'status_label'       => CustomerOrderStatus::resolve($t)['label'],
            'payment_status'     => $t->payment_status,
            'refund_status'      => $t->isRefunded() ? VipTransaction::REFUND_REFUNDED : VipTransaction::REFUND_NONE,
            'payment_method' => $t->payment_method,
            'created_at'     => $t->created_at?->toIso8601String(),
        ];

        if (!$detailed) {
            return $row;
        }

        // Pemanggil sudah lolos authorizedFor() (pemilik login atau kontak cocok),
        // jadi hasil boleh ikut. `note` mentah provider TIDAK PERNAH dikirim.
        $t->loadMissing('fulfillmentResult', 'service');

        return $row + [
            // Dipertahankan demi kompatibilitas klien lama; selalu null.
            'note'         => null,
            'fulfillment'  => app(CustomerFulfillmentPresenter::class)->forApi($t, true),
            'paid_at'      => $t->paid_at?->toIso8601String(),
            'expired_at'   => $t->payment_expired_at?->toIso8601String(),
            // Hanya berguna selama tagihan masih hidup; membiarkannya muncul
            // setelah lunas hanya membuka pintu bayar dua kali.
            'payment_page_url' => $t->is_awaiting_payment ? route('storefront.payment.show', $t->reference) : null,
        ];
    }
}
