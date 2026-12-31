<?php

namespace App\Services\Fulfillment;

use App\Models\Affiliate;
use App\Models\AffiliateSetting;
use App\Models\Customer;
use App\Models\PaymentSetting;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use App\Services\Digiflazz\DigiflazzClient;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Universal Dynamic Seller Price Protection (ALIGO).
 *
 * Berlaku untuk SELURUH produk Digiflazz (ID, INTL, Game, Voucher, Pulsa, Data,
 * E-Wallet, Token PLN, TV, dll.) tanpa mengubah rumus ProgressivePricing.
 *
 * Rumus keuntungan bersih:
 *   Keuntungan bersih = Pendapatan bersih ALIGO - biaya modal aktual seller - biaya variabel transaksi lainnya
 *
 * Aturan keputusan:
 *   - Modal turun                              : penghematan penuh jadi tambahan profit ALIGO -> auto_proceed
 *   - Modal naik & keuntungan bersih >= Rp50   : lanjut otomatis dengan max_price = safe_auto_max_price -> auto_proceed
 *   - Modal naik & keuntungan bersih < Rp50    : tahan di Antrean Keputusan Admin (termasuk Rp0 / negatif) -> admin_decision_required
 */
class DynamicPriceProtectionService
{
    public const MIN_AUTO_NET_PROFIT = 50;

    public const DECISION_AUTO_PROCEED = 'auto_proceed';
    public const DECISION_ADMIN_REQUIRED = 'admin_decision_required';

    public function __construct(
        private readonly DigiflazzClient $digiflazz,
    ) {}

    /**
     * Evaluasi profitabilitas aktual satu transaksi terhadap biaya modal seller aktual.
     *
     * @return array{
     *   sell_price: int,
     *   payment_amount: int,
     *   customer_payment_fee: int,
     *   gateway_fee: int,
     *   gateway_fee_source: string,
     *   net_revenue: int,
     *   original_cost_price: int,
     *   actual_cost_price: int,
     *   cost_delta: int,
     *   affiliate_commission: int,
     *   extra_variable_cost: int,
     *   other_variable_costs: int,
     *   net_profit: int,
     *   threshold: int,
     *   safe_auto_max_price: int,
     *   decision: string,
     *   price_direction: string,
     *   is_loss: bool,
     *   is_zero_profit: bool,
     *   requires_loss_confirmation: bool
     * }
     */
    public function evaluate(
        VipTransaction $transaction,
        int $actualCostPrice,
        ?int $gatewayFeeOverride = null
    ): array {
        $sellPrice = max(0, (int) $transaction->sell_price);
        $originalCost = max(0, (int) $transaction->cost_price);
        $actualCost = max(0, $actualCostPrice);
        $costDelta = $actualCost - $originalCost;
        $customerFee = max(0, (int) $transaction->payment_fee);

        $revenue = $this->resolveNetRevenue($transaction, $gatewayFeeOverride);
        $netRevenue = $revenue['net_revenue'];
        $gatewayFee = $revenue['gateway_fee'];
        $gatewayFeeSource = $revenue['gateway_fee_source'];
        $paymentAmount = $revenue['payment_amount'];

        $variable = $this->resolveVariableCosts($transaction, $actualCost);
        $otherVariableCosts = $variable['total'];

        $netProfit = $netRevenue - $actualCost - $otherVariableCosts;
        $safeAutoMaxPrice = $this->computeSafeAutoMaxPrice($transaction, $netRevenue);

        $decision = $netProfit >= self::MIN_AUTO_NET_PROFIT
            ? self::DECISION_AUTO_PROCEED
            : self::DECISION_ADMIN_REQUIRED;

        $direction = $costDelta < 0
            ? 'decreased'
            : ($costDelta > 0 ? 'increased' : 'unchanged');

        return [
            'sell_price'                 => $sellPrice,
            'payment_amount'             => $paymentAmount,
            'customer_payment_fee'       => $customerFee,
            'gateway_fee'                => $gatewayFee,
            'gateway_fee_source'         => $gatewayFeeSource,
            'net_revenue'                => $netRevenue,
            'original_cost_price'        => $originalCost,
            'actual_cost_price'          => $actualCost,
            'cost_delta'                 => $costDelta,
            'affiliate_commission'       => $variable['affiliate_commission'],
            'extra_variable_cost'        => $variable['extra_variable_cost'],
            'other_variable_costs'       => $otherVariableCosts,
            'net_profit'                 => $netProfit,
            'threshold'                  => self::MIN_AUTO_NET_PROFIT,
            'safe_auto_max_price'        => $safeAutoMaxPrice,
            'decision'                   => $decision,
            'price_direction'            => $direction,
            'is_loss'                    => $netProfit < 0,
            'is_zero_profit'             => $netProfit === 0,
            'requires_loss_confirmation' => $netProfit < 0,
        ];
    }

    /**
     * Ambil biaya modal aktual seller dari sumber paling mutakhir:
     *   1. Live/cached Digiflazz price-list (bila $allowLiveFetch = true, tetap menghormati cache/cooldown 5 menit)
     *   2. Cached Digiflazz price-list lokal (tanpa request HTTP tambahan)
     *   3. Database katalog terbaru (vip_services.price_basic)
     *   4. Fallback snapshot transaksi (vip_transactions.cost_price)
     *
     * @return array{
     *   cost_price: int,
     *   source: string,
     *   seller_name: ?string,
     *   seller_active: ?bool,
     *   buyer_active: ?bool,
     *   cached_at: ?int
     * }
     */
    public function resolveActualCostPrice(VipTransaction $transaction, bool $allowLiveFetch = false): array
    {
        $sku = trim((string) $transaction->service_code);

        if ($sku !== '' && $allowLiveFetch && $this->digiflazz->isConfigured()) {
            try {
                $pl = $this->digiflazz->priceList([], false);
                foreach ((array) ($pl['items'] ?? []) as $item) {
                    if (is_array($item) && trim((string) ($item['buyer_sku_code'] ?? '')) === $sku) {
                        $livePrice = (int) ($item['price'] ?? 0);
                        if ($livePrice > 0) {
                            return [
                                'cost_price'    => $livePrice,
                                'source'        => !empty($pl['cached']) ? 'digiflazz_pricelist_cache' : 'digiflazz_pricelist_live',
                                'seller_name'   => isset($item['seller_name']) ? (string) $item['seller_name'] : null,
                                'seller_active' => array_key_exists('seller_product_status', $item) ? (bool) $item['seller_product_status'] : null,
                                'buyer_active'  => array_key_exists('buyer_product_status', $item) ? (bool) $item['buyer_product_status'] : null,
                                'cached_at'     => $pl['fetched_at'] ?? null,
                            ];
                        }
                    }
                }
            } catch (Throwable) {
                // Fallback aman ke cache lokal / DB katalog bila price-list cooldown (RC 83) atau gangguan jaringan.
            }
        }

        if ($sku !== '') {
            try {
                $cached = $this->digiflazz->cachedPriceListItem($sku);
            } catch (Throwable) {
                $cached = null;
            }
            if ($cached !== null && (int) ($cached['price'] ?? 0) > 0) {
                return [
                    'cost_price'    => (int) $cached['price'],
                    'source'        => 'digiflazz_pricelist_cache',
                    'seller_name'   => isset($cached['seller_name']) ? (string) $cached['seller_name'] : null,
                    'seller_active' => array_key_exists('seller_product_status', $cached) ? (bool) $cached['seller_product_status'] : null,
                    'buyer_active'  => array_key_exists('buyer_product_status', $cached) ? (bool) $cached['buyer_product_status'] : null,
                    'cached_at'     => isset($cached['_cached_at']) ? (int) $cached['_cached_at'] : null,
                ];
            }
        }

        $service = $transaction->vip_service_id
            ? VipService::find($transaction->vip_service_id)
            : ($sku !== '' ? VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->where('code', $sku)->first() : null);

        if ($service !== null && (int) $service->price_basic > 0) {
            return [
                'cost_price'    => (int) $service->price_basic,
                'source'        => 'catalog_db',
                'seller_name'   => $service->seller_name ? (string) $service->seller_name : null,
                'seller_active' => $service->seller_product_status,
                'buyer_active'  => $service->buyer_product_status,
                'cached_at'     => $service->last_synced_at?->timestamp,
            ];
        }

        return [
            'cost_price'    => max(0, (int) $transaction->cost_price),
            'source'        => 'transaction_snapshot',
            'seller_name'   => $service?->seller_name ? (string) $service->seller_name : null,
            'seller_active' => $service?->seller_product_status,
            'buyer_active'  => $service?->buyer_product_status,
            'cached_at'     => null,
        ];
    }

    /**
     * Hitung pendapatan bersih ALIGO setelah biaya payment gateway aktual,
     * TANPA menghitung biaya yang sudah dibayar pelanggan dua kali.
     *
     * Konfigurasi Duitku Project 25083 (terverifikasi):
     * - Seluruh 18 channel aktif membebankan biaya ke Merchant (dipotong dari paymentAmount).
     * - Pelanggan membayar payment_amount = sell_price + payment_fee (gross-up).
     * - Pendapatan bersih ALIGO = payment_amount - actual_merchant_gateway_fee.
     *
     * @return array{payment_amount: int, gateway_fee: int, gateway_fee_source: string, net_revenue: int}
     */
    public function resolveNetRevenue(VipTransaction $transaction, ?int $gatewayFeeOverride = null): array
    {
        $sellPrice = max(0, (int) $transaction->sell_price);
        $customerFee = max(0, (int) $transaction->payment_fee);
        $paymentAmount = (int) $transaction->payment_amount;

        if ($gatewayFeeOverride !== null) {
            $fee = max(0, $gatewayFeeOverride);
            $gross = $paymentAmount > 0 ? $paymentAmount : ($sellPrice + $customerFee);

            return [
                'payment_amount'     => $gross,
                'gateway_fee'        => $fee,
                'gateway_fee_source' => 'override',
                'net_revenue'        => max(0, $gross - $fee),
            ];
        }

        $gateway = strtolower(trim((string) $transaction->payment_gateway));
        $group = strtolower(trim((string) $transaction->payment_group));

        if ($gateway === VipTransaction::GATEWAY_DUITKU) {
            $gross = $paymentAmount > 0 ? $paymentAmount : ($sellPrice + $customerFee);

            // Prioritas 1: nominal potongan fee aktual dari respons resmi Duitku transactionStatus().
            $actualFeeRaw = data_get($transaction->meta, 'duitku_actual_fee');
            if ($actualFeeRaw !== null && is_numeric($actualFeeRaw)) {
                $fee = max(0, (int) ceil((float) $actualFeeRaw));

                return [
                    'payment_amount'     => $gross,
                    'gateway_fee'        => $fee,
                    'gateway_fee_source' => 'duitku_settlement_api',
                    'net_revenue'        => max(0, $gross - $fee),
                ];
            }

            // Prioritas 2: aturan fee per channel merchant dari PaymentSetting (100% sinkron dengan Duitku Project 25083).
            $fee = $this->estimateDuitkuMerchantFee($transaction, $gross);

            return [
                'payment_amount'     => $gross,
                'gateway_fee'        => $fee,
                'gateway_fee_source' => 'payment_settings_duitku_rule',
                'net_revenue'        => max(0, $gross - $fee),
            ];
        }

        if ($group === VipTransaction::GROUP_QRIS_MANUAL) {
            // Tidak memasukkan kode unik (1..999) sebagai buffer profit.
            $grossBase = $sellPrice + $customerFee;
            $fee = $this->applyMerchantFeeRule(
                PaymentSetting::current()->feeRuleFor('qris_manual'),
                $grossBase
            );

            return [
                'payment_amount'     => $paymentAmount > 0 ? $paymentAmount : $grossBase,
                'gateway_fee'        => $fee,
                'gateway_fee_source' => 'qris_manual_rule',
                'net_revenue'        => max(0, $grossBase - $fee),
            ];
        }

        // Transfer manual, order manual admin, atau transaksi non-gateway: biaya gateway Rp0.
        return [
            'payment_amount'     => $paymentAmount > 0 ? $paymentAmount : $sellPrice,
            'gateway_fee'        => 0,
            'gateway_fee_source' => 'no_gateway',
            'net_revenue'        => $sellPrice,
        ];
    }

    /**
     * Hitung biaya merchant Duitku untuk satu transaksi berdasarkan kanal pembayaran aktual.
     */
    private function estimateDuitkuMerchantFee(VipTransaction $transaction, int $grossAmount): int
    {
        if ($grossAmount <= 0) {
            return 0;
        }

        [$settingsKey, $methodCode] = $this->resolvePaymentSettingChannel($transaction);
        if ($settingsKey === null) {
            // Fallback konservatif bila kanal lama tidak dikenal: gunakan customer payment_fee.
            return max(0, (int) $transaction->payment_fee);
        }

        $rule = PaymentSetting::current()->feeRuleFor($settingsKey, $methodCode);

        return $this->applyMerchantFeeRule($rule, $grossAmount);
    }

    /**
     * Terapkan aturan fee merchant Duitku (flat + round(gross * percent / 100)).
     * Terverifikasi terhadap settlement aktual Duitku Project 25083:
     *   - QRIS SP 0.70%  : 93.153 -> 652, 29.406 -> 206, 62.035 -> 434
     *   - DANA DA 1.67%  : 6.528  -> 109
     *   - LinkAja LA     : Rp1 + 1.67%
     *   - VA / Retail    : flat persis (Rp1.500 - Rp4.000)
     *
     * @param  array{flat: int, percent: float}  $rule
     */
    public function applyMerchantFeeRule(array $rule, int $grossAmount): int
    {
        $flat = max(0, (int) ($rule['flat'] ?? 0));
        $percent = max(0.0, (float) ($rule['percent'] ?? 0.0));

        if ($percent <= 0.0 || $grossAmount <= 0) {
            return $flat;
        }

        $percentFee = (int) round($grossAmount * ($percent / 100.0));

        return max(0, $flat + $percentFee);
    }

    /**
     * Petakan payment_group / payment_channel_code / payment_method (kode Duitku)
     * menjadi [settingsKey, methodCode] untuk PaymentSetting::feeRuleFor().
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolvePaymentSettingChannel(VipTransaction $transaction): array
    {
        $groups = (array) config('payment_channels.groups', []);
        $group = trim((string) $transaction->payment_group);
        $channelCode = trim((string) $transaction->payment_channel_code);

        if ($group !== '' && isset($groups[$group])) {
            $settingsKey = $groups[$group]['settings_key'] ?? null;

            return [is_string($settingsKey) ? $settingsKey : null, $channelCode !== '' ? $channelCode : null];
        }

        // Reverse lookup dari kode Duitku (mis. 'SP', 'DA', 'I1', 'M2', 'FT', 'OV', 'SA', 'LA').
        $duitkuCode = strtoupper(trim((string) $transaction->payment_method));
        if ($duitkuCode !== '') {
            foreach ($groups as $cfg) {
                $settingsKey = $cfg['settings_key'] ?? null;
                if (!is_string($settingsKey)) {
                    continue;
                }

                foreach ((array) ($cfg['methods'] ?? []) as $mCode => $mCfg) {
                    $codes = array_map('strtoupper', (array) ($mCfg['duitku'] ?? []));
                    if (in_array($duitkuCode, $codes, true)) {
                        return [$settingsKey, (string) $mCode];
                    }
                }
            }
        }

        return [null, null];
    }

    /**
     * Biaya variabel transaksi lainnya (komisi affiliate bila memenuhi syarat + biaya variabel tambahan bila ada).
     *
     * @return array{affiliate_commission: int, extra_variable_cost: int, total: int}
     */
    private function resolveVariableCosts(VipTransaction $transaction, int $actualCostPrice): array
    {
        $affiliateCommission = $this->estimateAffiliateCommission($transaction, $actualCostPrice);
        $extra = max(0, (int) data_get($transaction->meta, 'extra_variable_cost', 0));

        return [
            'affiliate_commission' => $affiliateCommission,
            'extra_variable_cost'  => $extra,
            'total'                => $affiliateCommission + $extra,
        ];
    }

    private function estimateAffiliateCommission(VipTransaction $transaction, int $actualCostPrice): int
    {
        if ($transaction->affiliate_id === null) {
            return 0;
        }

        if (! Schema::hasTable('affiliate_settings') || ! Schema::hasTable('affiliates')) {
            return 0;
        }

        $settings = AffiliateSetting::current();
        if (! $settings->is_enabled) {
            return 0;
        }

        $affiliate = Affiliate::with('customer')->find($transaction->affiliate_id);
        if ($affiliate === null || ! $affiliate->isActive()) {
            return 0;
        }

        // Cek self-referral (sama persis dengan AffiliateService::processCommissionForTransaction).
        $affiliateService = app(AffiliateService::class);
        if ($transaction->customer_id !== null) {
            $buyer = Customer::find($transaction->customer_id);
            if ($buyer !== null && $affiliateService->isSelfReferral($affiliate, $buyer)) {
                return 0;
            }
        }
        if ($transaction->customer_email && $affiliate->customer
            && strtolower($transaction->customer_email) === strtolower((string) $affiliate->customer->email)) {
            return 0;
        }
        $txPhone = Customer::normalizePhone($transaction->customer_phone);
        $ownerPhone = $affiliate->customer ? Customer::normalizePhone($affiliate->customer->phone) : null;
        if ($txPhone !== null && $ownerPhone !== null && $txPhone === $ownerPhone) {
            return 0;
        }

        $margin = (int) $transaction->sell_price - $actualCostPrice;
        if ($margin < (int) $settings->min_margin_rupiah) {
            return 0;
        }

        return AffiliateService::calculateCommissionAmount($margin, (float) $settings->commission_percent);
    }

    /**
     * Hitung batas atas `max_price` terbesar yang tetap menjamin
     * `Keuntungan bersih >= MIN_AUTO_NET_PROFIT (Rp50)` secara atomik di sisi Digiflazz.
     */
    private function computeSafeAutoMaxPrice(VipTransaction $transaction, int $netRevenue): int
    {
        $extra = max(0, (int) data_get($transaction->meta, 'extra_variable_cost', 0));
        $candidate = max(0, $netRevenue - $extra - self::MIN_AUTO_NET_PROFIT);

        if ($candidate <= 0) {
            return 0;
        }

        // Penyesuaian iteratif (maks 3 langkah) bila komisi affiliate masih aktif di dekat ambang Rp50.
        for ($i = 0; $i < 3; $i++) {
            $commission = $this->estimateAffiliateCommission($transaction, $candidate);
            $profit = $netRevenue - $candidate - $extra - $commission;
            if ($profit >= self::MIN_AUTO_NET_PROFIT) {
                return $candidate;
            }
            $candidate = max(0, $candidate - (self::MIN_AUTO_NET_PROFIT - $profit));
            if ($candidate === 0) {
                return 0;
            }
        }

        return max(0, $candidate);
    }
}
