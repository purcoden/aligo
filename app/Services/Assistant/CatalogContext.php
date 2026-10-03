<?php

namespace App\Services\Assistant;

use App\Models\FlashSaleItem;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\FlashSale\FlashSalePricing;
use App\Support\ServiceLabel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Konteks katalog untuk ALIGO: HANYA data katalog publik (nama produk, nominal,
 * harga, Flash Sale). Tidak ada data pelanggan, pesanan, atau pembayaran.
 *
 * Sumber harga SAMA dengan storefront:
 *  - harga normal  = VipService::sell_price (kolom yang dibaca halaman produk);
 *  - harga promo   = FlashSalePricing (itemsFor / homepageItems), aturan yang sama
 *                    dengan yang ditagih checkout.
 * Hanya daftar NAMA produk yang di-cache; harga dan Flash Sale dihitung ulang
 * di setiap request.
 */
class CatalogContext
{
    private const STOPWORDS = [
        'harga', 'berapa', 'top', 'up', 'topup', 'diamond', 'diamonds', 'dm', 'voucher', 'game', 'beli', 'apa',
        'ada', 'yang', 'dan', 'di', 'ke', 'untuk', 'aja', 'saja', 'mau', 'tolong', 'minta', 'cek', 'dong',
        'kak', 'min', 'admin', 'promo', 'flash', 'sale', 'murah', 'pakai', 'cara', 'nya', 'nih', 'ya', 'gak',
        'tidak', 'bisa', 'itu', 'ini', 'dari', 'sama', 'atau', 'kalau', 'kalo', 'dengan', 'list', 'daftar',
        'nominal', 'produk', 'aligo', 'halo', 'hai', 'sekarang', 'lagi', 'tersedia', 'stok', 'pulsa',
    ];

    public function __construct(private readonly FlashSalePricing $pricing)
    {
    }

    /**
     * @param  array<int, string> $texts pesan user (paling baru terakhir)
     * @return string teks konteks siap ditempel ke prompt
     */
    public function build(array $texts, ?string $ipHash = null): string
    {
        $cfg   = config('assistant.catalog');
        $lines = [];

        $flash   = $this->flashLines($ipHash, (int) $cfg['flash_items']);
        $lines[] = 'FLASH SALE AKTIF SAAT INI:';
        $lines[] = $flash === [] ? '(tidak ada Flash Sale aktif)' : implode("\n", $flash);

        $matched = $this->match($texts, (int) $cfg['matched']);
        if ($matched->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'RINCIAN PRODUK YANG DITANYAKAN (harga dalam Rupiah, sama dengan website):';
            foreach ($matched as $category) {
                $lines[] = $this->categoryBlock($category, $ipHash, (int) $cfg['nominals']);
            }
        }

        $groups  = $this->groupedNames((int) $cfg['category_names']);
        $lines[] = '';
        $lines[] = 'DAFTAR PRODUK AKTIF PER KATEGORI/JENIS (hanya nama; rincian nominal tersedia bila pengguna menyebut nama produknya):';
        if ($groups === []) {
            $lines[] = '(kosong)';
        }
        foreach ($groups as $label => $names) {
            $lines[] = $label . ' (' . count($names) . ' produk): ' . implode('; ', $names);
        }

        return implode("\n", $lines);
    }

    /** @return array<int, string> */
    private function flashLines(?string $ipHash, int $limit): array
    {
        return $this->pricing->homepageItems(false, $ipHash)
            ->take($limit)
            ->map(function (FlashSaleItem $item) {
                $service  = $item->service;
                $category = $service->serviceCategory;

                return sprintf(
                    '- %s | %s | harga normal %s | harga Flash Sale %s | sisa kuota %d | berakhir %s',
                    $category->label ?: $category->name,
                    ServiceLabel::formatNominalName($service->name),
                    $this->rp($service->sellPriceFor(1)),
                    $this->rp($item->promo_price),
                    max(0, $item->quota - $item->sold_count),
                    optional($item->flashSale?->ends_at)->timezone('Asia/Jakarta')->format('d-m-Y H:i') . ' WIB'
                );
            })
            ->all();
    }

    private function categoryBlock(ServiceCategory $category, ?string $ipHash, int $limit): string
    {
        $services = $category->services()->listable()
            ->orderByRaw("CASE WHEN status = 'available' THEN 0 ELSE 1 END")
            ->orderBy('sell_price')
            ->limit($limit)
            ->get();

        $flash = $this->pricing->itemsFor($services, $ipHash);

        $rows = $services->map(function (VipService $service) use ($flash) {
            $name = ServiceLabel::formatNominalName($service->name);

            if ($service->status !== 'available') {
                return "- {$name} | STOK HABIS (tidak bisa dipesan sekarang)";
            }

            $normal = $this->rp($service->sellPriceFor(1));
            $unit   = $service->quantityUnit() > 1 ? ' per ' . number_format($service->quantityUnit(), 0, ',', '.') . ' unit' : '';
            $promo  = $flash->get($service->id);

            return $promo !== null
                ? "- {$name} | harga normal {$normal}{$unit} | harga Flash Sale {$this->rp($promo->promo_price)}"
                : "- {$name} | {$normal}{$unit}";
        });

        return 'Produk: ' . ($category->label ?: $category->name) . " ({$category->filter_label})\n" . $rows->implode("\n");
    }

    /**
     * Cocokkan produk yang disebut pengguna (pesan terakhir diprioritaskan, riwayat
     * dipakai untuk pertanyaan lanjutan seperti "kalau yang 86 berapa?").
     *
     * @param  array<int, string> $texts
     * @return Collection<int, ServiceCategory>
     */
    private function match(array $texts, int $limit): Collection
    {
        $index = $this->index();
        if ($index === [] || $texts === []) {
            return collect();
        }

        $scores = [];
        $texts  = array_values($texts);
        foreach ($texts as $i => $text) {
            $weight = $i === count($texts) - 1 ? 3 : 1;
            $tokens = $this->tokens($text);
            $phrase = ' ' . implode(' ', $this->words($text)) . ' ';

            foreach ($index as $row) {
                $hit = 0;
                if ($row['norm'] !== '' && str_contains($phrase, ' ' . $row['norm'] . ' ')) {
                    $hit += 3;
                }
                foreach ($tokens as $token) {
                    if (in_array($token, $row['tokens'], true) || ($row['alias'] !== '' && $token === $row['alias'])) {
                        $hit += 1;
                    }
                }
                if ($hit > 0) {
                    $scores[$row['id']] = ($scores[$row['id']] ?? 0) + $hit * $weight;
                }
            }
        }

        if ($scores === []) {
            return collect();
        }

        arsort($scores);
        $ids = array_slice(array_keys($scores), 0, $limit);

        $categories = ServiceCategory::query()->storefront()->whereIn('service_categories.id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn($id) => $categories->get($id))->filter()->values();
    }

    /** @return array<int, array{id:int, norm:string, tokens:array<int,string>, alias:string}> */
    private function index(): array
    {
        return Cache::remember('assistant.catalog-index', (int) config('assistant.catalog.index_ttl'), function () {
            return ServiceCategory::query()
                ->storefront()
                ->get(['service_categories.id', 'service_categories.name', 'service_categories.label'])
                ->map(function (ServiceCategory $c) {
                    $words = $this->words($c->label ?: $c->name);

                    return [
                        'id'     => (int) $c->id,
                        'norm'   => implode(' ', $words),
                        'tokens' => array_values(array_filter($words, fn($w) => strlen($w) >= 3 && !in_array($w, self::STOPWORDS, true))),
                        // Singkatan huruf awal ("Mobile Legends" -> "ml"), hanya untuk 2+ kata.
                        'alias'  => count($words) >= 2 ? implode('', array_map(fn($w) => $w[0], $words)) : '',
                    ];
                })
                ->all();
        });
    }

    /**
     * Nama produk aktif dikelompokkan menurut Filter Katalog (sumber yang sama dengan tab storefront).
     * Hanya nama yang di-cache; harga tidak pernah masuk cache ini.
     *
     * @return array<string, array<int, string>> label kategori => nama produk
     */
    private function groupedNames(int $limit): array
    {
        return Cache::remember('assistant.catalog-groups.' . $limit, (int) config('assistant.catalog.index_ttl'), function () use ($limit) {
            return ServiceCategory::query()
                ->storefront()
                ->with('catalogFilter')
                ->ordered()
                ->limit($limit)
                ->get()
                ->groupBy(fn(ServiceCategory $c) => $c->filter_label)
                ->map(fn(Collection $rows) => $rows->map(fn(ServiceCategory $c) => $c->label ?: $c->name)->values()->all())
                ->all();
        });
    }

    /**
     * Jawaban daftar katalog umum, 100% dari database (produk aktif saja, dikelompokkan seperti
     * tab storefront). Null bila pesan menyebut produk tertentu, jenis yang diminta tidak ada di
     * katalog, atau katalog kosong: pemanggil lalu menyerahkannya ke model.
     */
    public function listingReply(string $message, CatalogIntent $intent): ?string
    {
        $words = $this->words($message);
        $found = $intent->detect($words);
        if ($found === null || $this->match([$message], 1)->isNotEmpty()) {
            return null;
        }

        $typed  = $found['types'] !== [];
        $groups = $typed ? $this->groupsForTypes($found['groups'], $found['types']) : $this->groupedNames(1000);
        if ($groups === []) {
            return null; // jenis tidak ada di katalog aktif: jangan mengarang / mengganti jenis lain
        }

        $perGroup = $typed ? 15 : 6;
        $blocks   = [];
        foreach ($groups as $label => $names) {
            $shown   = array_slice($names, 0, $perGroup);
            $lines   = array_map(fn($n) => '- ' . $n, $shown);
            $rest    = count($names) - count($shown);
            if ($rest > 0) {
                $lines[] = "- dan {$rest} lainnya";
            }
            $blocks[] = $label . ' (' . count($names) . " produk):\n" . implode("\n", $lines);
        }

        $count = array_sum(array_map('count', $groups));
        $open  = $typed ? "Berikut produk yang tersedia di ALIGO saat ini ({$count} produk):" : "ALIGO menyediakan {$count} produk aktif saat ini:";

        return $open . "\n\n" . implode("\n\n", $blocks)
            . "\n\nDaftar lengkap ada di halaman katalog ALIGO atau kolom pencarian. Sebut nama produknya bila ingin rincian harga.";
    }

    /**
     * Kategori aktif untuk jenis yang ditanya, dari klasifikasi yang sudah dipakai aplikasi:
     *  1. grup fungsional katalog (config/catalog_groups.php via ServiceCategory::resolveGroupKey:
     *     id/nama kategori, input_type, kind) — TIDAK mencocokkan nama produk;
     *  2. bila kosong, label Filter Katalog (tab storefront) yang memuat kata jenis itu.
     * Kosong berarti jenis itu memang tidak ada saat ini.
     *
     * @param  array<int, string> $groupKeys
     * @param  array<int, string> $types
     * @return array<string, array<int, string>> label grup => nama produk
     */
    private function groupsForTypes(array $groupKeys, array $types): array
    {
        $labels = config('catalog_groups.groups', []);
        $valid  = array_values(array_filter($groupKeys, fn($k) => isset($labels[$k])));

        $categories = ServiceCategory::query()->storefront()->with('catalogFilter')->ordered()->get();

        $byGroup = [];
        foreach ($categories as $c) {
            $key = ServiceCategory::resolveGroupKey($c);
            if (in_array($key, $valid, true)) {
                $byGroup[$labels[$key]][] = $c->label ?: $c->name;
            }
        }
        if ($byGroup !== []) {
            return $byGroup;
        }

        $stems = array_map(fn($t) => rtrim($t, 's'), $types);
        foreach ($categories as $c) {
            $label = $c->filter_label;
            $hit   = array_filter($this->words($label), fn($w) => in_array(rtrim($w, 's'), $stems, true)) !== [];
            if ($hit) {
                $byGroup[$label][] = $c->label ?: $c->name;
            }
        }

        return $byGroup;
    }

    /** @return array<int, string> */
    private function words(string $text): array
    {
        $clean = Str::of($text)->lower()->replaceMatches('/[^a-z0-9]+/u', ' ')->trim()->toString();

        return $clean === '' ? [] : explode(' ', $clean);
    }

    /** @return array<int, string> */
    private function tokens(string $text): array
    {
        return array_values(array_unique(array_filter(
            $this->words($text),
            fn($w) => strlen($w) >= 2 && !in_array($w, self::STOPWORDS, true)
        )));
    }

    private function rp(int $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }
}
