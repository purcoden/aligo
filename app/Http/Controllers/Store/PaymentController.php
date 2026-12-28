<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\OrderAccess;
use App\Services\Payment\PaymentService;
use App\Services\Payment\QrisQrGenerator;
use App\Support\CustomerOrderStatus;
use App\Support\SafeMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;
use App\Support\CustomerValidation;

/**
 * Halaman pembayaran PUBLIK berdasar nomor referensi — pola yang sama
 * persis dengan App\Http\Controllers\Store\InvoiceController (nomor
 * referensi acak 14+ karakter sudah cukup sulit ditebak jadi kunci akses,
 * lihat catatan lengkap di sana). Pelanggan mendarat di sini tepat setelah
 * checkout (lihat purchase-panel.js openPayment()), jadi TIDAK ada langkah
 * "cari nomor invoice" seperti InvoiceController — reference sudah pasti
 * diketahui dari respons checkout.
 */
class PaymentController extends Controller
{
    public function show(
        Request $request,
        VipTransaction $transaction,
        CustomerFulfillmentPresenter $presenter,
        OrderAccess $access,
        QrisQrGenerator $qris,
    ): View|Response {
        $transaction->load('manualTransferAccount', 'fulfillmentResult', 'service');

        $hasOrderAccess = $access->allows($request, $transaction);
        $localExpired = $transaction->payment_status === VipTransaction::PAY_UNPAID
            && $transaction->payment_expired_at !== null
            && $transaction->payment_expired_at->isPast();

        // Hasil pesanan (token/kode/akun/link) hanya dirender untuk pemilik
        // (OrderAccess); selain itu layar gerbang. Nomor referensi saja tidak cukup.
        $fulfillment = $transaction->is_settled
            ? $presenter->present($transaction, $hasOrderAccess)
            : null;

        $isDuitkuQris = $transaction->payment_group === VipTransaction::GROUP_QRIS
            && $transaction->payment_gateway === VipTransaction::GATEWAY_DUITKU;
        $qrString = is_string(data_get($transaction->meta, 'qr_string'))
            ? (string) data_get($transaction->meta, 'qr_string')
            : null;
        $duitkuQrisValid = $isDuitkuQris && $qris->isValidPayload($qrString);
        $duitkuQrisMerchant = $duitkuQrisValid ? $qris->extractMerchantName($qrString) : null;

        $view = view('store.payment.show', [
            'transaction'        => $transaction,
            'promoDisplay'       => \App\Support\PromotionalDiscountDisplay::forService($transaction->service),
            'orderStatus'        => CustomerOrderStatus::resolve($transaction),
            'localExpired'       => $localExpired,
            'fulfillment'        => $fulfillment,
            'verifyStatus'       => session('fulfillment_verify'),
            'hasOrderAccess'     => $hasOrderAccess,
            'isDuitkuQris'       => $isDuitkuQris,
            'duitkuQrisValid'    => $duitkuQrisValid,
            'duitkuQrisMerchant' => $duitkuQrisMerchant,
        ]);

        if ($fulfillment === null && ! ($isDuitkuQris && $hasOrderAccess)) {
            return $view;
        }

        // Halaman yang memuat hasil pesanan atau QRIS Duitku tidak boleh masuk cache bersama.
        return response($view)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Pragma'        => 'no-cache',
            'X-Robots-Tag'  => 'noindex, nofollow',
        ]);
    }

    /**
     * Verifikasi kepemilikan untuk melihat hasil pesanan (pelanggan yang
     * membuka dari perangkat/sesi lain). Balasan gagal seragam supaya tidak
     * bisa dipakai menebak email/nomor; dibatasi per IP + referensi.
     */
    public function verify(Request $request, VipTransaction $transaction, OrderAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'contact' => 'required|string|max:190',
        ], [
            'contact.required' => 'Isi email atau nomor WhatsApp yang Anda pakai saat memesan.',
        ]);

        $key = 'fulfillment-verify:' . $transaction->reference . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return redirect()->route('storefront.payment.show', $transaction->reference)
                ->with('fulfillment_verify', 'throttled');
        }

        // Batas kedua per referensi (lintas IP): tanpa ini penyerang yang merotasi IP
        // bisa menebak kontak tanpa batas terhadap satu pesanan.
        $refKey = 'fulfillment-verify-ref:' . sha1((string) $transaction->reference);

        if (RateLimiter::tooManyAttempts($refKey, 15)) {
            return redirect()->route('storefront.payment.show', $transaction->reference)
                ->with('fulfillment_verify', 'throttled');
        }

        RateLimiter::hit($key, 600);
        RateLimiter::hit($refKey, 900);

        if ($access->verifyContact($transaction, $data['contact'])) {
            RateLimiter::clear($key);
            $access->grant($request, $transaction);

            return redirect()->route('storefront.payment.show', $transaction->reference)
                ->with('fulfillment_verify', 'ok');
        }

        return redirect()->route('storefront.payment.show', $transaction->reference)
            ->with('fulfillment_verify', 'failed');
    }

    /** Tujuan tautan bertanda tangan di email: catat kepemilikan lalu buka halaman pesanan. */
    public function access(Request $request, VipTransaction $transaction, OrderAccess $access): RedirectResponse
    {
        $access->grant($request, $transaction);

        return redirect()->route('storefront.payment.show', $transaction->reference);
    }

    /**
     * Render gambar PNG QRIS Duitku secara lokal (in-memory) untuk <img> same-origin.
     * Wajib melewati pemeriksaan kepemilikan OrderAccess agar QR transaksi milik
     * pengguna lain tidak dapat diakses hanya bermodal nomor referensi.
     */
    public function qrisImage(
        Request $request,
        VipTransaction $transaction,
        OrderAccess $access,
        QrisQrGenerator $qris,
    ): Response|JsonResponse {
        if (! $access->allows($request, $transaction)) {
            return response()->json(
                ['message' => 'Verifikasi kepemilikan pesanan diperlukan untuk menampilkan kode QRIS.'],
                403,
                ['Cache-Control' => 'private, no-store']
            );
        }

        $localExpired = $transaction->payment_expired_at !== null
            && $transaction->payment_expired_at->isPast();

        if ($transaction->payment_group !== VipTransaction::GROUP_QRIS
            || $transaction->payment_gateway !== VipTransaction::GATEWAY_DUITKU
            || $transaction->payment_status !== VipTransaction::PAY_UNPAID
            || $localExpired) {
            return response()->json(
                ['message' => 'Kode QRIS tidak tersedia untuk transaksi ini.'],
                404,
                ['Cache-Control' => 'private, no-store']
            );
        }

        $qrString = data_get($transaction->meta, 'qr_string');
        if (! is_string($qrString) || ! $qris->isValidPayload($qrString)) {
            return response()->json(
                ['message' => 'Kode QRIS belum tersedia saat ini.'],
                404,
                ['Cache-Control' => 'private, no-store']
            );
        }

        try {
            $png = $qris->renderPng($qrString, scale: 8);
        } catch (Throwable $e) {
            Log::warning('QRIS image render failed', [
                'reference' => $transaction->reference,
                'error'     => class_basename($e),
            ]);

            return response()->json(
                ['message' => 'Kode QRIS gagal disiapkan.'],
                500,
                ['Cache-Control' => 'private, no-store']
            );
        }

        return response($png, 200, [
            'Content-Type'           => 'image/png',
            'Content-Length'         => (string) strlen($png),
            'Content-Disposition'    => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
            'Pragma'                 => 'no-cache',
        ]);
    }

    /**
     * Unduh gambar QRIS (Duitku native dari qr_string, legacy qr_code_url, maupun
     * QRIS statis manual) sebagai berkas PNG/gambar attachment same-origin.
     */
    public function qrisDownload(
        Request $request,
        VipTransaction $transaction,
        OrderAccess $access,
        QrisQrGenerator $qris,
    ): Response|JsonResponse {
        $fail = fn (int $status = 404, ?string $message = null) => response()->json(
            ['message' => $message ?? 'QRIS belum bisa diunduh saat ini. Silakan coba lagi atau tangkap layar kode QR.'],
            $status,
            ['Cache-Control' => 'private, no-store']
        );

        $meta = $transaction->meta ?? [];

        // Native Duitku QRIS: selalu hasilkan PNG dari meta.qr_string dan wajib
        // lolos pemeriksaan kepemilikan OrderAccess.
        $isDuitkuQris = $transaction->payment_group === VipTransaction::GROUP_QRIS
            && ($transaction->payment_gateway === VipTransaction::GATEWAY_DUITKU
                || (isset($meta['qr_string']) && empty($meta['qr_code_url'])));

        if ($isDuitkuQris) {
            if (! $access->allows($request, $transaction)) {
                return $fail(403, 'Verifikasi kepemilikan pesanan diperlukan untuk mengunduh QRIS.');
            }

            $localExpired = $transaction->payment_expired_at !== null
                && $transaction->payment_expired_at->isPast();

            if ($transaction->payment_status !== VipTransaction::PAY_UNPAID || $localExpired) {
                return $fail(404);
            }

            $qrString = $meta['qr_string'] ?? null;
            if (! is_string($qrString) || ! $qris->isValidPayload($qrString)) {
                return $fail(404);
            }

            try {
                $png = $qris->renderPng($qrString, scale: 10);
            } catch (Throwable $e) {
                Log::warning('QRIS download render failed', [
                    'reference' => $transaction->reference,
                    'error'     => class_basename($e),
                ]);

                return $fail(500);
            }

            return response($png, 200, [
                'Content-Type'           => 'image/png',
                'Content-Length'         => (string) strlen($png),
                'Content-Disposition'    => 'attachment; filename="QRIS-' . preg_replace('/[^A-Za-z0-9_-]/', '', $transaction->reference) . '.png"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control'          => 'private, no-store',
                'Pragma'                 => 'no-cache',
            ]);
        }

        $url = match ($transaction->payment_group) {
            VipTransaction::GROUP_QRIS        => $meta['qr_code_url'] ?? null,
            VipTransaction::GROUP_QRIS_MANUAL => $meta['qris_manual_image_url'] ?? null,
            default                           => null,
        };

        if (!is_string($url) || !$this->isSafeRemoteUrl($url)) {
            return $fail();
        }

        try {
            $res = Http::timeout(8)->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable $e) {
            Log::warning('QRIS download: gagal mengambil gambar', ['reference' => $transaction->reference, 'error' => $e->getMessage()]);

            return $fail(502);
        }

        $body = $res->successful() ? $res->body() : '';
        $mime = $body !== '' && strlen($body) <= 5 * 1024 * 1024
            ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($body)
            : null;
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;

        // Bukan gambar raster yang valid (mis. HTML error, kosong, SVG) -> tolak.
        if ($ext === null || @getimagesizefromstring($body) === false) {
            Log::warning('QRIS download: respons bukan gambar', ['reference' => $transaction->reference, 'status' => $res->status(), 'mime' => $mime]);

            return $fail(502);
        }

        return response($body, 200, [
            'Content-Type'           => $mime,
            'Content-Length'         => (string) strlen($body),
            'Content-Disposition'    => 'attachment; filename="QRIS-' . preg_replace('/[^A-Za-z0-9_-]/', '', $transaction->reference) . '.' . $ext . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    /** http(s) saja, dan bukan host lokal/IP privat (termasuk IPv6 bracket & resolusi DNS). */
    private function isSafeRemoteUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (!in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || $host === ''
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        // Bila DNS berhasil meresolve hostname, pastikan tidak ada satupun IP private/reserved.
        // Fail-closed: A + AAAA harus teresolusi dan seluruhnya publik.
        $ips = [];
        foreach ((array) (@gethostbynamel($host) ?: []) as $ip) {
            $ips[] = $ip;
        }
        foreach ((array) (@dns_get_record($host, DNS_AAAA) ?: []) as $rec) {
            if (!empty($rec['ipv6'])) {
                $ips[] = $rec['ipv6'];
            }
        }

        if ($ips === []) {
            // Host tak teresolusi = tidak bisa divalidasi. Dimatikan hanya di lingkungan
            // uji tanpa DNS (phpunit.xml), tidak pernah di production.
            return ! (bool) config('payment.qris_dns_fail_closed', true);
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /** Dipoll dari halaman pembayaran tiap beberapa detik supaya pelanggan
     *  tidak perlu me-refresh manual saat menunggu webhook/verifikasi admin. */
    public function status(
        Request $request,
        VipTransaction $transaction,
        CustomerFulfillmentPresenter $presenter,
        OrderAccess $access,
    ): JsonResponse {
        $transaction->loadMissing('fulfillmentResult', 'service');

        return response()->json([
            'data' => [
                'payment_status' => $transaction->payment_status,
                'is_settled'     => $transaction->is_settled,
                'expired'        => $transaction->payment_status === VipTransaction::PAY_UNPAID
                    && $transaction->payment_expired_at !== null
                    && $transaction->payment_expired_at->isPast(),
                // Nilai hasil hanya ikut untuk pemilik; selain itu result = null.
                'fulfillment'    => $presenter->forApi($transaction, $access->allows($request, $transaction)),
            ],
        ])->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Pragma'        => 'no-cache',
        ]);
    }

    /**
     * Konfirmasi pembayaran transfer manual — dipakai pelanggan yang sudah
     * login maupun tamu (rute ini publik, kuncinya nomor referensi).
     *
     * Nominal diminta ulang ke pelanggan meski sistem sudah tahu tagihannya:
     * yang dicocokkan admin dengan mutasi rekening adalah angka yang BENAR-
     * BENAR masuk, dan selisihnya justru sinyal paling berguna (salah ketik
     * nominal, transfer dari bank lain yang kena potongan, dst).
     */
    public function confirm(Request $request, VipTransaction $transaction, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'sender_name'    => 'required|string|max:120',
            'sender_bank'    => 'required|string|max:60',
            'amount'         => 'required|integer|min:1|max:100000000',
            'transferred_at' => 'required|date|before_or_equal:today|after_or_equal:' . $transaction->created_at->subDay()->toDateString(),
            'note'           => 'nullable|string|max:500',
            'proof'          => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:4096',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!$value instanceof UploadedFile) {
                        return;
                    }

                    $path = $value->getRealPath();
                    if (!is_string($path) || $path === '' || !is_readable($path)) {
                        $fail('Berkas harus berupa gambar (JPG/PNG/WebP).');
                        return;
                    }

                    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
                    if (function_exists('finfo_open')) {
                        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                        $detected = false;

                        if ($finfo !== false) {
                            $detected = @finfo_file($finfo, $path);
                            if (!is_string($detected) || $detected === '') {
                                $contents = @file_get_contents($path);
                                if (is_string($contents) && $contents !== '') {
                                    $detected = @finfo_buffer($finfo, $contents);
                                }
                            }
                        }

                        if (!is_string($detected) || !in_array($detected, $allowedMimes, true)) {
                            $fail('Berkas harus berupa gambar (JPG/PNG/WebP).');
                            return;
                        }
                    }

                    $imageInfo = @getimagesize($path);
                    $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
                    if ($imageInfo === false || !in_array($imageInfo[2] ?? null, $allowedTypes, true)) {
                        $fail('Berkas harus berupa gambar (JPG/PNG/WebP).');
                    }
                },
            ],
        ], CustomerValidation::messages([
            'sender_name.required'    => 'Nama pemilik rekening pengirim wajib diisi.',
            'sender_bank.required'    => 'Bank / e-wallet pengirim wajib diisi.',
            'amount.required'         => 'Nominal yang Anda transfer wajib diisi.',
            'amount.integer'          => 'Nominal hanya boleh berisi angka, tanpa titik atau koma.',
            'transferred_at.required' => 'Tanggal transfer wajib diisi.',
            'transferred_at.before_or_equal'=> 'Tanggal transfer tidak boleh di masa depan.',
            'transferred_at.after_or_equal' => 'Tanggal transfer tidak mungkin lebih awal dari tanggal pesanan.',
            'proof.required'          => 'Unggah bukti transfer terlebih dahulu.',
            'proof.image'             => 'Berkas harus berupa gambar (JPG/PNG/WebP).',
            'proof.max'               => 'Ukuran gambar maksimal 4 MB.',
            'proof.mimes'             => 'Berkas harus berupa gambar (JPG/PNG/WebP).',
            'amount.max'              => 'Nominal terlalu besar. Periksa kembali jumlah transfer.',
            'amount.min'              => 'Nominal transfer tidak valid.',
        ]), CustomerValidation::attributes());

        try {
            $payments->submitManualTransferProof($transaction, $data['proof'], [
                'sender_name'    => $data['sender_name'],
                'sender_bank'    => $data['sender_bank'],
                'amount'         => (int) $data['amount'],
                'transferred_at' => $data['transferred_at'],
                'note'           => $data['note'] ?? null,
            ]);
        } catch (Throwable $e) {
            report($e);

            // Baris ringkas & mudah di-grep, di samping stack trace dari
            // report(): pesan yang dilihat pelanggan sengaja generik (lihat
            // App\Support\SafeMessage), jadi tanpa ini penyebab aslinya
            // tenggelam di antara jejak panjang.
            Log::error(sprintf(
                'Konfirmasi transfer %s gagal [%s]: %s',
                $transaction->reference,
                $e::class,
                $e->getMessage()
            ));

            return back()->withInput()->withErrors(['proof' => SafeMessage::forCustomer(
                $e,
                'Konfirmasi gagal dikirim. Silakan coba lagi beberapa saat lagi.'
            )]);
        }

        return redirect()
            ->route('storefront.payment.show', $transaction->reference)
            ->with('status', 'Konfirmasi pembayaran terkirim. Pesanan diproses begitu admin memverifikasi.');
    }

    public function finish(): View
    {
        return view('store.payment.finish');
    }

    public function failed(): View
    {
        return view('store.payment.failed');
    }
}
