<?php

namespace App\Services\Fulfillment;

use App\Enums\FulfillmentResultType;
use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use App\Support\ServiceLabel;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Satu-satunya pintu keluar hasil pesanan ke pelanggan (halaman pembayaran,
 * API status, API transaksi, email). Membaca CustomerFulfillmentResult dan
 * data transaksi yang aman; TIDAK PERNAH membaca vip_transactions.note, meta,
 * trx_id, cost_price, atau saldo provider.
 *
 * Bentuk keluaran (semua nilai string/array polos, di-escape saat dirender):
 *
 *   status    pending | processing | success | failed
 *   type      TOKEN | CODE | ACCESS | LINK | ASSISTED | STATUS_ONLY
 *   escalated true bila pesanan sedang ditangani tim (tanpa penyebab internal)
 *   locked    hasil ada tetapi pemanggil belum terbukti pemiliknya
 *   available hasil delivery siap dan boleh dibaca pemanggil
 *   title, message, value, copy, items[], link, steps[], summary{}
 */
class CustomerFulfillmentPresenter
{
    public const STATUS_PENDING    = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUCCESS    = 'success';
    public const STATUS_FAILED     = 'failed';

    private const TITLES = [
        'TOKEN'  => 'Token PLN',
        'CODE'   => 'Kode Voucher',
        'LINK'   => 'Link Aktivasi',
        'ACCESS' => 'Akun',
    ];

    public function __construct(private readonly FulfillmentMapping $mapping) {}

    /** @return array<string, mixed> */
    public function present(VipTransaction $transaction, bool $authorized): array
    {
        $status    = $this->status($transaction);
        $row       = $this->row($transaction);
        $type      = $this->type($transaction, $row);
        // Status internal operasional (tertahan saldo supplier / menunggu keputusan harga admin)
        // HANYA untuk admin dan tidak boleh bocor sebagai status eskalasi ke pelanggan.
        $internalAdminHold = in_array($transaction->dispatch_state, [
            VipTransaction::DISPATCH_PRICE_HOLD,
            VipTransaction::DISPATCH_BALANCE,
        ], true)
            || in_array($transaction->recovery_status, [
                VipTransaction::RECOVERY_WAITING_BALANCE,
                VipTransaction::RECOVERY_RECOVERING,
            ], true)
            || in_array($transaction->attention_reason, OrderAttention::INTERNAL_ADMIN_ONLY_REASONS, true);

        $escalated = $transaction->needs_attention
            && !$internalAdminHold
            && !$transaction->isEffectivelySuccess()
            && $transaction->status !== VipTransaction::STATUS_CANCELED;

        $view = [
            'status'    => $status,
            'type'      => $type->value,
            'escalated' => $escalated,
            'locked'    => false,
            'available' => false,
            'title'     => '',
            'message'   => '',
            'value'     => null,
            'copy'      => null,
            'items'     => [],
            'link'      => null,
            'steps'     => [],
            'summary'   => $this->summary($transaction),
        ];

        return match ($status) {
            self::STATUS_PENDING    => $this->waiting($view),
            self::STATUS_PROCESSING => $this->processing($view, $type, $escalated),
            self::STATUS_FAILED     => $this->failed($view, $transaction),
            default                 => $this->success($view, $transaction, $type, $row, $authorized),
        };
    }

    /**
     * Bentuk ringkas untuk endpoint polling/API. Nilai hasil hanya ikut bila
     * tersedia DAN pemanggil berhak; selain itu `result` = null.
     *
     * @return array<string, mixed>
     */
    public function forApi(VipTransaction $transaction, bool $authorized): array
    {
        $view = $this->present($transaction, $authorized);

        return [
            'status'    => $view['status'],
            'type'      => $view['type'],
            'escalated' => $view['escalated'],
            'locked'    => $view['locked'],
            'available' => $view['available'],
            'title'     => $view['title'],
            'message'   => $view['message'],
            'result'    => $view['available'] && !$view['locked']
                ? Arr::only($view, ['value', 'copy', 'items', 'link', 'steps'])
                : null,
        ];
    }

    /**
     * Baris hasil; gagal baca (mis. tabel belum ada) dianggap "belum ada hasil"
     * sehingga pelanggan mendapat status aman, bukan halaman/email yang rusak.
     */
    private function row(VipTransaction $transaction): ?CustomerFulfillmentResult
    {
        try {
            if ($transaction->fulfillmentResult !== null) {
                return $transaction->fulfillmentResult;
            }

            if ($transaction->hasCompletedReplacement()) {
                return $transaction->completedReplacementTransaction()?->fulfillmentResult;
            }

            return null;
        } catch (Throwable $e) {
            Log::error('Hasil pesanan tidak terbaca untuk ' . $transaction->reference . ': ' . class_basename($e));

            return null;
        }
    }

    public function status(VipTransaction $transaction): string
    {
        if ($transaction->isEffectivelySuccess()) {
            return self::STATUS_SUCCESS;
        }

        if (in_array($transaction->status, [VipTransaction::STATUS_ERROR, VipTransaction::STATUS_CANCELED], true)) {
            return self::STATUS_FAILED;
        }

        return $transaction->is_settled ? self::STATUS_PROCESSING : self::STATUS_PENDING;
    }

    private function type(VipTransaction $transaction, ?CustomerFulfillmentResult $row): FulfillmentResultType
    {
        return $row?->type() ?? $this->mapping->resolve($transaction->service)->type;
    }

    /** @param array<string, mixed> $view @return array<string, mixed> */
    private function waiting(array $view): array
    {
        $view['title']   = 'Menunggu pembayaran';
        $view['message'] = 'Pesanan diproses setelah pembayaran diterima.';

        return $view;
    }

    /** @param array<string, mixed> $view @return array<string, mixed> */
    private function processing(array $view, FulfillmentResultType $type, bool $escalated): array
    {
        $view['title'] = 'Pesanan sedang diproses';

        if ($escalated) {
            $view['title']   = 'Pesanan sedang kami tangani';
            $view['message'] = 'Pembayaran sudah diterima. Kami sedang menyelesaikan pesanan Anda, tidak perlu membayar lagi.';

            return $view;
        }

        $view['message'] = match ($type) {
            FulfillmentResultType::TOKEN  => 'Hasil pesanan sedang disiapkan.',
            FulfillmentResultType::CODE   => 'Hasil pesanan sedang disiapkan.',
            FulfillmentResultType::LINK   => 'Hasil pesanan sedang disiapkan.',
            FulfillmentResultType::ACCESS => 'Hasil pesanan sedang disiapkan.',
            default                       => 'Mohon tunggu.',
        };

        return $view;
    }

    /** @param array<string, mixed> $view @return array<string, mixed> */
    private function failed(array $view, VipTransaction $transaction): array
    {
        $canceled        = $transaction->status === VipTransaction::STATUS_CANCELED;
        $view['title']   = $canceled ? 'Pesanan dibatalkan' : 'Pesanan belum berhasil diproses';
        $view['message'] = $canceled
            ? 'Pesanan dibatalkan. Bila sudah membayar, hubungi kami dengan Nomor Pesanan.'
            : 'Kami akan menanganinya. Hubungi kami dengan Nomor Pesanan agar lebih cepat.';

        return $view;
    }

    /** @param array<string, mixed> $view @return array<string, mixed> */
    private function success(array $view, VipTransaction $transaction, FulfillmentResultType $type, ?CustomerFulfillmentResult $row, bool $authorized): array
    {
        $view['title'] = 'Pesanan berhasil';

        if ($type === FulfillmentResultType::STATUS_ONLY) {
            $view['message'] = 'Produk sudah dikirim ke tujuan Anda.';

            return $view;
        }

        $decision = $this->mapping->resolve($transaction->service);

        if ($type === FulfillmentResultType::ASSISTED) {
            $view['message'] = 'Ikuti langkah berikutnya untuk menyelesaikan akses.';
            $view['steps']   = $this->steps($decision, $type);

            if ($row?->isReady() && $authorized) {
                $payload = (array) $row->result_payload;

                if (!empty($payload['username'])) {
                    $view['items'][] = $this->item('Username', $payload['username'], copy: true);
                }

                if (!empty($payload['login_url']) && ($loginUrl = ResultText::safeUrl($payload['login_url'])) !== null) {
                    $view['link'] = ['url' => $loginUrl, 'label' => 'Buka Link Login'];
                }
            }

            return $view;
        }

        // Delivery: tanpa baris hasil yang siap, TIDAK ada fallback ke note.
        if ($row === null) {
            // Pesanan lama (sebelum fitur ini) atau baris gagal ditulis: detailnya
            // sudah dikirim lewat email konfirmasi.
            $view['message'] = 'Detail pesanan ada di email konfirmasi. Belum menerimanya? Hubungi kami dengan Nomor Pesanan.';

            return $view;
        }

        if (!$row->isReady()) {
            return $this->unavailable($view);
        }

        $view['title'] = self::TITLES[$type->value] ?? 'Hasil Pesanan';

        if (!$authorized) {
            $view['locked']  = true;
            $view['message'] = 'Pesanan berhasil. Verifikasi dulu untuk melihat hasilnya.';

            return $view;
        }

        $view['available'] = true;
        $view['message']   = 'Simpan hasil ini. Juga kami kirim ke email Anda.';
        $view['steps']     = $this->steps($decision, $type);

        $view = $this->fill($view, $type, (array) $row->result_payload);

        // Payload yang ternyata kosong/rusak tidak boleh dirender sebagai kartu.
        $empty = ($view['value'] ?? null) === null && $view['items'] === [] && empty($view['link']['url']);

        if ($empty || ($type === FulfillmentResultType::LINK && empty($view['link']['url']))) {
            return $this->unavailable($view);
        }

        return $view;
    }

    /** Sukses di provider tetapi hasil belum bisa ditampilkan (tanpa isi note). @param array<string, mixed> $view @return array<string, mixed> */
    private function unavailable(array $view): array
    {
        $view['available'] = false;
        $view['locked']    = false;
        $view['value']     = null;
        $view['copy']      = null;
        $view['items']     = [];
        $view['link']      = null;
        $view['steps']     = [];
        $view['message']   = 'Detail pesanan sedang disiapkan. Hubungi kami bila belum diterima.';

        return $view;
    }

    /**
     * Langkah cara pakai. Bila mapping hidup sudah berubah tipe sejak pesanan
     * selesai, jatuh ke guide bawaan tipe yang tersimpan (bukan tipe baru).
     *
     * @return array<int, string>
     */
    private function steps(MappingDecision $decision, FulfillmentResultType $type): array
    {
        if ($decision->type === $type) {
            return $decision->steps();
        }

        return (new MappingDecision($type, 'SNAPSHOT'))->steps();
    }

    /**
     * @param  array<string, mixed> $view
     * @param  array<string, mixed> $p
     * @return array<string, mixed>
     */
    private function fill(array $view, FulfillmentResultType $type, array $p): array
    {
        switch ($type) {
            case FulfillmentResultType::TOKEN:
                $view['value'] = $p['token'] ?? null;
                $view['copy']  = $p['digits'] ?? null;

                if (!empty($p['name'])) {
                    $view['items'][] = $this->item('Nama Pelanggan', $p['name']);
                }

                if (!empty($p['tariff']) || !empty($p['power'])) {
                    $view['items'][] = $this->item('Tarif / Daya', trim(($p['tariff'] ?? '') . ' / ' . ($p['power'] ?? ''), ' /'));
                }

                if (!empty($p['kwh'])) {
                    $view['items'][] = $this->item('Jumlah kWh', $p['kwh'] . ' kWh');
                }
                break;

            case FulfillmentResultType::CODE:
                $codes         = (array) ($p['items'] ?? []);
                $view['value'] = $codes[0]['code'] ?? null;
                $view['copy']  = $view['value'];

                foreach ($codes as $i => $code) {
                    $view['items'][] = $this->item($code['label'] ?? (count($codes) > 1 ? 'Kode ' . ($i + 1) : 'Kode'), $code['code'], copy: true);
                }
                break;

            case FulfillmentResultType::LINK:
                $url           = ResultText::safeUrl($p['url'] ?? null);
                $view['value'] = $url;
                $view['copy']  = $url;
                $view['link']  = $url === null ? null : ['url' => $url, 'label' => 'Buka Link'];

                if (!empty($p['label'])) {
                    $view['items'][] = $this->item('Tim', $p['label']);
                }
                break;

            case FulfillmentResultType::ACCESS:
                $view['items'][] = $this->item('Akun', $p['account'] ?? null, copy: true);

                if (!empty($p['password'])) {
                    $view['items'][] = $this->item('Kata sandi', $p['password'], secret: true, copy: true);
                }

                if (!empty($p['pin'])) {
                    $view['items'][] = $this->item('PIN', $p['pin'], secret: true, copy: true);
                }

                if (!empty($p['profile'])) {
                    $view['items'][] = $this->item('Profil', $p['profile'], copy: true);
                }

                if (!empty($p['login_url']) && ($loginUrl = ResultText::safeUrl($p['login_url'])) !== null) {
                    $view['items'][] = $this->item('Link login', $loginUrl, url: $loginUrl, copy: true);
                }

                foreach ((array) ($p['notes'] ?? []) as $note) {
                    $noteUrl = ResultText::safeUrl($note['url'] ?? null);
                    $value   = $noteUrl ?? ($note['text'] ?? null);

                    if ($value !== null) {
                        $view['items'][] = $this->item($note['label'] ?? 'Catatan', $value, url: $noteUrl);
                    }
                }
                break;

            default:
                break;
        }

        return $view;
    }

    /** @return array{label: string, value: ?string, secret: bool, copy: bool, url: ?string} */
    private function item(string $label, ?string $value, bool $secret = false, bool $copy = false, ?string $url = null): array
    {
        return ['label' => $label, 'value' => $value, 'secret' => $secret, 'copy' => $copy, 'url' => $url];
    }

    /** @return array<string, mixed> */
    private function summary(VipTransaction $transaction): array
    {
        $target = $this->maskTarget($transaction->target);

        if (filled($transaction->display_zone)) {
            $target .= ' (' . $transaction->display_zone . ')';
        }

        return [
            'reference'   => $transaction->reference,
            'product'     => ServiceLabel::clean($transaction->service_name),
            'target'      => $target,
            'sn'          => $transaction->isEffectivelySuccess() ? $transaction->effectiveProviderSn() : null,
            'finished_at' => $transaction->isEffectivelySuccess() ? $transaction->effectiveFinishedAt() : null,
        ];
    }

    public function maskTarget(?string $target): string
    {
        $target = trim((string) $target);

        if ($target === '') {
            return '-';
        }

        if (str_contains($target, '@')) {
            [$local, $domain] = explode('@', $target, 2);

            return mb_substr($local, 0, 2) . '***@' . $domain;
        }

        if (preg_match('#^https?://#i', $target)) {
            return 'Link pembayaran';
        }

        $length = mb_strlen($target);

        return $length <= 4 ? str_repeat('*', $length) : '****' . mb_substr($target, -4);
    }
}
