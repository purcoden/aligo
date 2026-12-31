<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\OrderAccess;
use App\Services\Payment\PaymentService;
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
    ): View|Response|RedirectResponse {
        if ($transaction->isOwnerReplacement()) {
            $original = $transaction->replacesOriginalTransaction();
            if ($original !== null) {
                return redirect()->route('storefront.payment.show', $original->reference);
            }
        }

        $transaction->load('manualTransferAccount', 'fulfillmentResult', 'service');

        // Hasil pesanan (token/kode/akun/link) hanya dirender untuk pemilik
        // (OrderAccess); selain itu layar gerbang. Nomor referensi saja tidak cukup.
        $fulfillment = $transaction->is_settled
            ? $presenter->present($transaction, $access->allows($request, $transaction))
            : null;

        $view = view('store.payment.show', [
            'transaction' => $transaction,
            'promoDisplay' => \App\Support\PromotionalDiscountDisplay::forService($transaction->service, allowOutOfStock: true),
            'orderStatus' => CustomerOrderStatus::resolve($transaction),
            'localExpired' => $transaction->payment_status === VipTransaction::PAY_UNPAID
                && $transaction->payment_expired_at !== null
                && $transaction->payment_expired_at->isPast(),
            'fulfillment' => $fulfillment,
            'verifyStatus' => session('fulfillment_verify'),
        ]);

        if ($fulfillment === null) {
            return $view;
        }

        // Halaman yang bisa memuat hasil tidak boleh masuk cache/riwayat bersama.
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
        $target = $transaction;
        if ($transaction->isOwnerReplacement()) {
            $original = $transaction->replacesOriginalTransaction();
            if ($original !== null) {
                $target = $original;
            }
        }

        $access->grant($request, $target);

        return redirect()->route('storefront.payment.show', $target->reference);
    }

    /**
     * Unduh gambar QRIS (gateway maupun QRIS statis manual) sebagai berkas.
     *
     * Kenapa lewat server: gambar QR ada di origin lain (CDN R2 / Tripay), dan
     * CSP `connect-src 'self'` melarang fetch() lintas-origin dari browser, jadi
     * tombol unduh tidak bisa mengambil blob langsung. Di sini gambar diambil
     * server-side, DIVALIDASI benar-benar gambar (bukan HTML/halaman error/kosong),
     * lalu dikirim same-origin dengan Content-Disposition: attachment — browser
     * menyimpan berkas, tidak berpindah halaman. Read-only: tidak menyentuh
     * status/harga/pembayaran.
     */
    public function qrisDownload(VipTransaction $transaction): Response|JsonResponse
    {
        $fail = fn (int $status = 404) => response()->json(
            ['message' => 'QRIS belum bisa diunduh saat ini. Silakan coba lagi atau tangkap layar kode QR.'],
            $status,
            ['Cache-Control' => 'no-store']
        );

        $meta = $transaction->meta ?? [];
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
