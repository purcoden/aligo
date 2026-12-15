<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipService;
use App\Services\Voucher\VoucherException;
use App\Services\Voucher\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pratinjau voucher di checkout: validasi, potongan, dan harga akhir SEBELUM pelanggan
 * mengonfirmasi. Tidak menyimpan apa pun; checkout tetap memvalidasi ulang di server
 * (VoucherService::redeem) di dalam transaksi pembuatan pesanan.
 */
class VoucherCheckController extends Controller
{
    public function __invoke(Request $request, VoucherService $vouchers): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_\-\s]+$/'],
            'service_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'email' => ['nullable', 'email', 'max:190'],
        ], [
            'code.required' => 'Masukkan kode voucher.',
            'code.regex' => 'Kode voucher tidak valid.',
        ]);

        $service = VipService::with('serviceCategory')->listable()->find($data['service_id']);

        if ($service === null || !$service->serviceCategory?->is_active) {
            return response()->json(['valid' => false, 'message' => 'Pilih produk terlebih dahulu.']);
        }

        $quantity = (int) ($data['quantity'] ?? 1);
        $price = $service->sellPriceFor($quantity);

        $email = $data['email'] ?? auth('customer')->user()?->email;

        try {
            $result = $vouchers->preview($data['code'], $price, $service->costPriceFor($quantity), $email, $request->ip());
        } catch (VoucherException $e) {
            return response()->json(['valid' => false, 'message' => $e->getMessage()]);
        }

        return response()->json(['valid' => true] + $result);
    }
}
