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
     * Jenis katalog (grup fungsional config/catalog_groups.php, dipetakan lewat ServiceCategory::resolveGroupKey)
     * yang SAAT INI punya produk aktif. Dipakai sebagai pilihan tool untuk model, jadi model hanya bisa
     * meminta jenis yang memang ada.
     *
     * @return array<string, string> kunci grup => label
     */
    public function groupOptions(): array
    {
        return array_map(fn($names) => $names['label'], $this->groupedByType());
    }

    /**
     * Daftar produk aktif untuk tool `list_catalog` (data untuk model, bukan balasan ke pelanggan).
     * Tanpa $groupKeys = seluruh katalog. Jenis yang tidak ada TIDAK diganti jenis lain.
     *
     * @param array<int, string> $groupKeys
     */
    public function listing(array $groupKeys = []): string
    {
        $groups = $this->groupedByType();
        if ($groupKeys !== []) {
            $groups = array_intersect_key($groups, array_flip($groupKeys));
        }
        if ($groups === []) {
            return 'Tidak ada produk aktif untuk jenis tersebut di katalog ALIGO saat ini.';
        }

        $perGroup = $groupKeys === [] ? 8 : 25;
        $lines    = ['PRODUK AKTIF (' . array_sum(array_map(fn($g) => count($g['names']), $groups)) . ' produk):'];
        foreach ($groups as $group) {
            $shown   = array_slice($group['names'], 0, $perGroup);
            $rest    = count($group['names']) - count($shown);
            $lines[] = $group['label'] . ' (' . count($group['names']) . ' produk): ' . implode('; ', $shown) . ($rest > 0 ? "; dan {$rest} lainnya" : '');
        }

        return implode("
", $lines);
    }

    /** Rincian nominal & harga aktual produk yang namanya disebut ($query), untuk tool `lookup_product`. */
    public function lookup(string $query, ?string $ipHash = null): string
    {
        $matched = $this->match([$query], (int) config('assistant.catalog.matched'));
        if ($matched->isEmpty()) {
            return 'Produk tidak ditemukan di katalog aktif ALIGO.';
        }

        return $matched->map(fn(ServiceCategory $c) => $this->categoryBlock($c, $ipHash, (int) config('assistant.catalog.nominals')))->implode("

");
    }

    /** @return array<string, array{label: string, names: array<int, string>}> */
    private function groupedByType(): array
    {
        $labels = config('catalog_groups.groups', []);
        $out    = [];

        foreach (ServiceCategory::query()->storefront()->ordered()->get() as $c) {
            $key = ServiceCategory::resolveGroupKey($c);
            if (!isset($labels[$key])) {
                continue;
            }
            $out[$key]['label']   = $labels[$key];
            $out[$key]['names'][] = $c->label ?: $c->name;
        }

        // Urutan sama dengan config (urutan tab).
        return array_replace(array_intersect_key(array_flip(array_keys($labels)), $out), $out);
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
