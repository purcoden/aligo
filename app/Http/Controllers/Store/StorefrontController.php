<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Banner;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Vipayment\VipaymentClient;
use App\Services\Vipayment\VipaymentRejectedException;
use App\Support\LeaderboardBoard;
use App\Support\PaymentChannelCatalog;
use App\Support\ServiceLabel;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class StorefrontController extends Controller
{
    /**
     * Jendela "populer": transaksi sukses dalam N hari terakhir. Kategori tanpa
     * penjualan tetap ikut terambil (nilai 0) supaya section ini tidak kosong
     * di instalasi baru — urutannya jatuh ke sort_order.
     */
    private const POPULAR_WINDOW_DAYS = 30;

    private const POPULAR_LIMIT = 8;

    /** Kartu yang langsung terlihat per tab; sisanya disembunyikan sampai "Tampilkan Lainnya". */
    private const CATALOG_PAGE_SIZE = 18;

    /** Berapa banyak artikel ditampilkan di beranda — sisanya ada di /informasi. */
    private const HOME_ARTICLES_LIMIT = 4;

    public function home(): View
    {
        return view('store.home', [
            'banners'     => Banner::where('is_active', true)->orderBy('priority')->get(),
            'popular'     => $this->popularCategories(),
            'quickLinks'  => $this->quickLinks(),
            'tabs'        => $this->catalogTabs(),
            'perPage'     => self::CATALOG_PAGE_SIZE,
            'articles'    => Article::published()->ordered()->limit(self::HOME_ARTICLES_LIMIT)->get(),
            'socialProof' => $this->socialProofPool(),
        ]);
    }

    /**
     * Daftar lengkap "Informasi & Berita" (/informasi). Beranda hanya
     * menampilkan beberapa artikel teratas (lihat home()); halaman ini
     * menampilkan semuanya, dipaginasi.
     */
    public function articles(): View
    {
        return view('store.articles.index', [
            'page'     => 'articles',
            'articles' => Article::published()->ordered()->paginate(12),
        ]);
    }

    /**
     * Halaman detail artikel — SEO-friendly: meta title/description dari
     * Article::seo_title/seo_description (fallback ke title/excerpt bila
     * admin tidak mengisi field SEO), Open Graph, dan JSON-LD Article
     * schema. Lihat resources/views/store/articles/show.blade.php.
     */
    public function articleShow(Article $article): View
    {
        // Artikel yang dinonaktifkan atau dijadwalkan ke masa depan tidak
        // boleh bisa dibuka langsung lewat URL, meski slug-nya diketahui —
        // draft.
        abort_unless($article->is_active && $article->published_at <= now(), 404);

        $related = Article::published()
            ->whereKeyNot($article->id)
            ->ordered()
            ->limit(3)
            ->get();

        return view('store.articles.show', [
            'page'    => 'articles',
            'article' => $article,
            'related' => $related,
        ]);
    }

    /**
     * Chip "Layanan Digital Terfavorit" di beranda — daftar TETAP, sama
     * dengan aligo-statuc-new/index.php (assets/data/quicklinks.json), bukan
     * query kategori terlaris atau kategori prepaid teratas.
     *
     * Urutan dan label datang dari config('storefront.quicklinks'); di sini
     * tiap 'slug' dicocokkan ke ServiceCategory yang sungguhan supaya link-nya
     * tidak pernah 404 dan kartu untuk kategori yang belum aktif/belum dibuat
     * tidak ikut tampil. Entri tanpa 'slug' (belum ada kategorinya di
     * database — lihat config) dilewati juga.
     *
     * @return array<int, array{label: string, icon: string, category: ServiceCategory}>
     */
    private function quickLinks(): array
    {
        $configured = collect(config('storefront.quicklinks', []))
            ->filter(fn(array $item) => filled($item['slug'] ?? null));

        if ($configured->isEmpty()) {
            return [];
        }

        $categories = ServiceCategory::query()
            ->storefront()
            ->whereIn('slug', $configured->pluck('slug'))
            ->get()
            ->keyBy('slug');

        return $configured
            ->map(fn(array $item) => isset($categories[$item['slug']]) ? [
                'label'    => $item['label'],
                'icon'     => $item['icon'],
                'category' => $categories[$item['slug']],
            ] : null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Indeks pencarian header. Sebelumnya main.js membaca
     * /assets/data/games.json dan vouchers.json — data contoh bawaan template
     * yang slug-nya tidak sama dengan katalog ini ("free-fire" vs
     * "game-free-fire"), sehingga setiap hasil pencarian selain Mobile Legends
     * mengarah ke URL yang tidak ada.
     *
     * Dikembalikan sebagai endpoint, bukan ditanam di setiap halaman: 200-an
     * kategori berarti puluhan KB yang akan ikut terkirim di seluruh halaman
     * padahal hanya dipakai saat orang mengetik di kotak cari.
     */
    public function search(): JsonResponse
    {
        $items = Cache::remember('storefront.search-index', now()->addMinutes(10), function () {
            return ServiceCategory::query()
                ->storefront()
                ->ordered()
                ->get()
                ->map(fn(ServiceCategory $category) => [
                    'name'  => $category->label,
                    'slug'  => $category->slug,
                    'kind'  => $category->group_label,
                    'image' => $category->display_image,
                    'url'   => route('storefront.product', $category->slug),
                ])
                ->all();
        });

        return response()->json($items);
    }

    /**
     * Daftar server dari config, dinormalkan ke bentuk yang sama dengan
     * kolom server_options: entri lama bisa berupa string polos.
     *
     * @param  array<string, mixed> $lookup
     * @return array<int, array{label: string, value: string}>
     */
    private function configuredServers(array $lookup): array
    {
        return collect(data_get($lookup, 'servers', []))
            ->map(fn($server) => is_array($server)
                ? ['label' => (string) $server['label'], 'value' => (string) $server['value']]
                : ['label' => (string) $server, 'value' => (string) $server])
            ->values()
            ->all();
    }

    /**
     * Cek ID / nickname ke provider sebelum pesanan dibuat.
     *
     * Kode game yang dipakai endpoint get-nickname bukan kode layanan
     * (ML14-S14), melainkan kode game milik VIP Reseller yang dipetakan di
     * config('vipayment.nickname'). Karena pemetaan itu per kategori, satu
     * layanan mana pun di kategori ini sudah cukup untuk mendapatkannya.
     */
    public function checkId(Request $request, ServiceCategory $category, VipaymentClient $client): JsonResponse
    {
        abort_unless($category->is_active, 404);

        $lookup = $category->services()->sellable()->first()?->nicknameLookup();

        if ($lookup === null) {
            return response()->json([
                'message' => "Provider tidak menyediakan cek ID untuk {$category->label}.",
            ], 422);
        }

        $data = $request->validate([
            'target' => 'required|string|max:64',
            'zone'   => [$lookup['zone'] ? 'required' : 'nullable', 'string', 'max:64'],
        ], [
            'target.required' => 'ID wajib diisi sebelum dicek.',
            'zone.required'   => "Server / Zone ID wajib diisi untuk {$category->label}.",
        ]);

        try {
            $result = $client->gameNickname($lookup['code'], $data['target'], $data['zone'] ?? null);
        } catch (VipaymentRejectedException $e) {
            // Provider menjawab dan bilang ID-nya tidak ada. Ini hasil pencarian
            // yang sah, bukan kegagalan, jadi dikirim sebagai 200 — memakai 422
            // membuat setiap salah ketik pelanggan muncul sebagai error merah di
            // console dan tidak bisa dibedakan dari gangguan yang sebenarnya.
            // Pesan mentah provider (sering Bahasa Inggris) diganti kalimat baku.
            return response()->json([
                'found'   => false,
                'message' => 'ID tujuan tidak ditemukan. Periksa kembali ID'
                    . ($lookup['zone'] ? ' dan Server/Zone.' : '.'),
            ]);
        } catch (Throwable $e) {
            // Sisanya kesalahan nyata: jaringan putus, IP server belum
            // di-whitelist, API masih berstatus Development. Dicatat karena
            // pesan aslinya tidak akan terlihat lagi setelah sampai di browser.
            Log::warning('Cek ID gagal', [
                'category' => $category->slug,
                'code'     => $lookup['code'],
                'target'   => $data['target'],
                'zone'     => $data['zone'] ?? null,
                'message'  => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Cek ID sedang tidak dapat dilakukan. Silakan coba lagi beberapa saat lagi, '
                    . 'atau lanjutkan pesanan dan pastikan ID tujuan sudah benar.',
            ], 422);
        }

        return response()->json([
            'found'    => true,
            'nickname' => $result['nickname'],
            'country'  => $result['country'] ?? null,
            'message'  => $result['country']
                ? "{$result['nickname']} ({$result['country']})"
                : $result['nickname'],
        ]);
    }

    public function product(ServiceCategory $category): View
    {
        abort_unless($category->is_active, 404);

        $services = $category->services()->sellable()->orderBy('sell_price')->get();

        // Kategori aktif yang kehabisan stok di sisi provider tidak punya apa pun
        // untuk ditawarkan; 404 lebih jujur daripada halaman pesan tanpa nominal.
        abort_if($services->isEmpty(), 404);

        return view('store.product', [
            'category' => $category,
            'detail'   => $this->purchasePayload($category, $services),
        ]);
    }

    /**
     * Peringkat berdasarkan jumlah transaksi sukses, bukan jumlah unit: satu
     * pesanan 10.000 followers Instagram tidak boleh mengalahkan ratusan topup
     * diamond hanya karena kolom quantity-nya besar.
     */
    private function popularCategories(): Collection
    {
        $sales = VipTransaction::query()
            ->selectRaw('COUNT(*)')
            ->join('vip_services', 'vip_services.id', '=', 'vip_transactions.vip_service_id')
            ->whereColumn('vip_services.service_category_id', 'service_categories.id')
            ->where('vip_transactions.status', VipTransaction::STATUS_SUCCESS)
            ->where('vip_transactions.created_at', '>=', now()->subDays(self::POPULAR_WINDOW_DAYS));

        return ServiceCategory::query()
            ->storefront()
            ->select('service_categories.*')
            ->selectSub($sales, 'sales_count')
            ->selectSub($this->lowestPriceSub(), 'min_price')
            ->orderByDesc('sales_count')
            ->orderBy('sort_order')
            ->limit(self::POPULAR_LIMIT)
            ->get();
    }

    /**
     * Satu tab per GRUP fungsional (config/catalog_groups.php), bukan per kind
     * VIPayment. Pemetaan kategori -> grup lewat ServiceCategory::resolveGroupKey():
     * config-driven, tidak menebak dari substring nama, dan aman dijalankan
     * ulang setelah Admin sync. Grup tanpa kategori tidak menghasilkan tab.
     *
     * @return array<string, array{label: string, categories: Collection}>
     */
    private function catalogTabs(): array
    {
        $categories = ServiceCategory::query()
            ->storefront()
            ->select('service_categories.*')
            ->selectSub($this->lowestPriceSub(), 'min_price')
            ->ordered()
            ->get();

        $dominantType = $this->dominantMetaTypes($categories->where('kind', 'prepaid')->pluck('id'));

        $tabs = [];
        foreach (config('catalog_groups.groups', []) as $key => $label) {
            $tabs[$key] = ['label' => $label, 'categories' => collect()];
        }

        $fallback = config('catalog_groups.fallback', 'lainnya');

        foreach ($categories as $category) {
            $key = ServiceCategory::resolveGroupKey($category, $dominantType[$category->id] ?? null);

            if (!isset($tabs[$key])) {
                $key = $fallback;
            }

            $tabs[$key]['categories']->push($category);
        }

        return array_filter($tabs, fn(array $tab) => $tab['categories']->isNotEmpty());
    }

    /**
     * meta.type provider yang paling sering muncul di antara layanan sellable
     * tiap kategori prepaid. Dipakai resolveGroupKey() sebagai kunci grup untuk
     * kategori prepaid yang belum terdaftar eksplisit — data provider, bukan
     * tebakan dari nama.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $categoryIds
     * @return array<int, string|null>
     */
    private function dominantMetaTypes(\Illuminate\Support\Collection $categoryIds): array
    {
        if ($categoryIds->isEmpty()) {
            return [];
        }

        return VipService::query()
            ->sellable()
            ->whereIn('service_category_id', $categoryIds)
            ->selectRaw("service_category_id, JSON_UNQUOTE(JSON_EXTRACT(meta, '$.type')) as meta_type, COUNT(*) as total")
            ->groupBy('service_category_id', 'meta_type')
            ->get()
            ->groupBy('service_category_id')
            ->map(fn(Collection $rows) => optional($rows->sortByDesc('total')->first())->meta_type)
            ->all();
    }

    /**
     * Bahan notifikasi "social proof" di beranda (social-proof.js).
     *
     * SENGAJA bukan data transaksi: hanya pasangan (nama kategori, contoh nama
     * layanan) dari katalog yang benar-benar bisa dijual, supaya notifikasinya
     * tidak pernah menyebut produk/nominal yang sudah tidak ada. Nama pembeli,
     * angka, dan waktu dikarang di sisi klien; tidak ada satu pun field
     * pelanggan/transaksi yang ikut. Di-cache karena header + beranda dirender
     * di tiap kunjungan.
     *
     * @return array<int, array{product: string, item: string}>
     */
    private function socialProofPool(): array
    {
        return Cache::remember('storefront.social_proof_pool', 900, function () {
            return VipService::query()
                ->sellable()
                ->whereHas('serviceCategory', fn($query) => $query->where('is_active', true))
                ->with('serviceCategory:id,label,name')
                ->inRandomOrder()
                ->limit(80)
                ->get(['id', 'service_category_id', 'name'])
                ->map(fn(VipService $service) => [
                    'product' => (string) ($service->serviceCategory->label ?? $service->serviceCategory->name ?? ''),
                    'item'    => ServiceLabel::short($service->name, 40),
                ])
                ->filter(fn(array $row) => $row['product'] !== '' && $row['item'] !== '')
                ->unique(fn(array $row) => $row['product'] . '|' . $row['item'])
                ->take(40)
                ->values()
                ->all();
        });
    }

    private function lowestPriceSub()
    {
        return VipService::query()
            ->selectRaw('MIN(sell_price)')
            ->whereColumn('vip_services.service_category_id', 'service_categories.id')
            ->sellable();
    }

    /**
     * Payload yang dibaca purchase-panel.js. Dibangun di server supaya aturan
     * yang menentukan uang — harga jual, batas jumlah, layanan mana yang boleh
     * dipesan — tidak pernah berasal dari klien.
     *
     * @param  Collection<int, VipService> $services
     * @return array<string, mixed>
     */
    private function purchasePayload(ServiceCategory $category, Collection $services): array
    {
        $customer = auth('customer')->user();

        // Kolom `server` pada vip_services adalah indeks server milik VIP
        // Reseller (nilainya 1..54 untuk Mobile Legends), BUKAN server tempat
        // pemain bermain. Karena itu ia tidak pernah ditampilkan ke pelanggan.
        //
        // Yang benar-benar perlu diisi pemain adalah zone/server ID akun, dan
        // game mana saja yang mewajibkannya ditentukan config('vipayment.nickname')
        // — sumber yang sama dengan yang dipakai endpoint cek ID provider.
        $lookup  = $services->first()?->nicknameLookup();

        // Kunci preset: override per-layanan -> input_type kategori -> resolver
        // lama (nickname game / meta.type prepaid / kata kunci social). Selama
        // input_type belum diisi, hasilnya identik dengan perilaku sebelumnya.
        $key    = $this->accountPresetKey($category, $services, $lookup);
        $preset = $this->presetByKey($key);

        // Field kedua muncul bila presetnya memang mendefinisikannya (punya
        // `zone_label`) — bukan lagi ditentukan oleh nicknameLookup(). Dropdown
        // Server hanya untuk game_id_server; sisanya kolom teks.
        $hasZone     = isset($preset['zone_label']);
        $noTarget    = $key === 'voucher_no_target';
        $zoneOptions = $key === 'game_id_server'
            ? ($category->server_choices ?: $this->configuredServers($lookup))
            : [];

        return [
            'slug'       => $category->slug,
            'name'       => $category->label,
            'kind'       => $category->kind,
            'kindLabel'  => $category->group_label,
            'image'      => $category->display_image,

            // Label/placeholder/heading dipilih dari preset berbasis metadata
            // yang sudah ada (nickname game / meta.type prepaid / nama kategori
            // social) — lihat config('vipayment.account_fields').
            'accountHeading' => $preset['heading'] ?? 'Masukkan data akun',
            'idLabel'        => $preset['label'] ?? 'Data Akun',
            'idPlaceholder'  => $preset['placeholder'] ?? null,
            'idTooltip'      => $preset['hint'] ?? null,

            // voucher/kode: tidak ada field data tujuan; backend mengisi data_no
            // ke provider dari nomor HP pelanggan (lihat OrderService::draft).
            'noTarget'       => $noTarget,

            // Ringkasan keterangan provider yang benar-benar perlu diketahui
            // pembeli (jam layanan, proses manual, dsb) — sudah disaring jadi
            // 1-2 kalimat oleh VipService::accountNotice(). null = tidak ada
            // kotak "Informasi". Nominal yang dipilih bisa menimpanya (lihat
            // 'notice' di nominalItem) karena note melekat per layanan.
            'accountNotice'  => $services->first()?->accountNotice(),

            // Kolom Server hanya muncul untuk game yang provider memang
            // mewajibkannya. Bentuknya dropdown bila daftar pilihannya ada,
            // selain itu kolom teks bebas — dan teks memang yang benar untuk
            // Mobile Legends, yang zone-nya nomor unik milik tiap akun.
            //
            // Daftar per kategori (kolom server_options) menang atas daftar di
            // config bila diisi; nilai region Genshin/Honkai TIDAK ditebak —
            // tetap teks bebas sampai daftarnya benar-benar tersedia.
            'zoneLabel'       => $hasZone ? ($preset['zone_label'] ?? 'Server') : null,
            'zonePlaceholder' => $hasZone ? ($preset['zone_placeholder'] ?? null) : null,
            'zoneNumeric'     => $hasZone ? (bool) ($preset['zone_numeric'] ?? true) : null,
            'zoneOptions'     => $zoneOptions,

            // Selama provider mendukung cek ID, daftar nominal ditahan sampai
            // ID terverifikasi — mencegah pesanan dibayar untuk ID yang salah
            // ketik, yang tidak bisa dibatalkan setelah diteruskan.
            'nicknameUrl' => $lookup !== null ? route('storefront.check-id', $category->slug) : null,
            'requireCheck' => $lookup !== null,

            'quantity'   => $this->quantityRules($category, $services),
            'categories' => $this->nominalGroups($category, $services),

            'checkoutUrl' => route('storefront.checkout'),
            'paymentChannels' => PaymentChannelCatalog::forStorefront(),
            'customer'    => $customer ? [
                'name'  => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ] : null,

            'description' => [
                'title' => 'Deskripsi ' . $category->label,
                'steps' => $this->purchaseSteps($preset, $hasZone, $noTarget),
            ],
        ];
    }

    /**
     * Preset isian "Data Akun / Tujuan" untuk sebuah kategori, dipilih dari
     * config('vipayment.account_fields') berdasarkan metadata yang sudah ada.
     * Tidak pernah menebak: kategori yang provider-nya belum jelas jatuh ke
     * preset generik + instruksi dari vip_services.note.
     *
     * @param  Collection<int, VipService>       $services
     * @param  array{code: string, zone: bool}|null $lookup
     * @return array<string, string>
     */
    private function accountFieldPreset(ServiceCategory $category, Collection $services, ?array $lookup): array
    {
        return $this->presetByKey($this->accountPresetKey($category, $services, $lookup));
    }

    /**
     * Definisi preset dari config, dengan fallback aman bila kunci tak dikenal.
     *
     * @return array<string, mixed>
     */
    private function presetByKey(string $key): array
    {
        $presets = config('vipayment.account_fields.presets', []);

        return $presets[$key]
            ?? $presets['game_generic']
            ?? ['heading' => 'Masukkan data akun', 'label' => 'Data Akun', 'placeholder' => '', 'hint' => null];
    }

    /**
     * Kunci preset "Data Tujuan" yang berlaku untuk kategori ini:
     *   1. override per-layanan (vip_services.input_type) — hanya bila SEMUA
     *      layanan sepakat pada satu nilai, supaya kategori campur tidak salah;
     *   2. default kategori (service_categories.input_type);
     *   3. resolver lama (nickname game / meta.type prepaid / kata kunci social).
     *
     * @param  Collection<int, VipService>          $services
     * @param  array{code: string, zone: bool}|null $lookup
     */
    private function accountPresetKey(ServiceCategory $category, Collection $services, ?array $lookup): string
    {
        return $this->resolvedInputType($category, $services)
            ?? $this->legacyPresetKey($category, $services, $lookup);
    }

    /** @param Collection<int, VipService> $services */
    private function resolvedInputType(ServiceCategory $category, Collection $services): ?string
    {
        if (
            $services->isNotEmpty()
            && $services->every(fn(VipService $service): bool => $service->input_type !== null && $service->input_type !== '')
            && $services->pluck('input_type')->unique()->count() === 1
        ) {
            return (string) $services->first()->input_type;
        }

        $type = $category->input_type;

        return $type !== null && $type !== '' ? $type : null;
    }

    /**
     * Perilaku pemilihan preset sebelum kolom input_type ada. Dipertahankan
     * sebagai fallback selama input_type belum diisi.
     *
     * @param  Collection<int, VipService>          $services
     * @param  array{code: string, zone: bool}|null $lookup
     */
    private function legacyPresetKey(ServiceCategory $category, Collection $services, ?array $lookup): string
    {
        return match ($category->kind) {
            VipService::KIND_GAME    => $this->gamePresetKey($lookup),
            VipService::KIND_PREPAID => $this->prepaidPresetKey($category, $services),
            VipService::KIND_SOCIAL  => $this->socialPresetKey($category, $services),
            default                  => 'game_generic',
        };
    }

    /** @param array{code: string, zone: bool}|null $lookup */
    private function gamePresetKey(?array $lookup): string
    {
        if ($lookup === null) {
            return 'game_generic';
        }

        if (!$lookup['zone']) {
            return 'game_id';
        }

        return str_contains($lookup['code'], 'genshin') || str_contains($lookup['code'], 'honkai')
            ? 'game_uid_region'
            : 'game_id_zone';
    }

    /** @param Collection<int, VipService> $services */
    private function prepaidPresetKey(ServiceCategory $category, Collection $services): string
    {
        $bySlug = config('vipayment.account_fields.category_presets', []);

        if (isset($bySlug[$category->slug])) {
            return (string) $bySlug[$category->slug];
        }

        $type = (string) data_get($services->first()?->meta, 'type');

        return (string) config("vipayment.account_fields.prepaid_types.{$type}", 'prepaid_generic');
    }

    /** @param Collection<int, VipService> $services */
    private function socialPresetKey(ServiceCategory $category, Collection $services): string
    {
        $haystack = mb_strtolower($category->name . ' ' . (string) $services->first()?->category);

        foreach (config('vipayment.account_fields.social_keywords', []) as $needle => $preset) {
            if (str_contains($haystack, (string) $needle)) {
                return (string) $preset;
            }
        }

        return 'social_generic';
    }

    /**
     * Jumlah hanya boleh diubah untuk katalog yang memang mengirimkannya ke
     * provider. Lihat catatan di config('vipayment.storefront').
     *
     * @param  Collection<int, VipService> $services
     * @return array{enabled: bool, min: int, max: int|null}
     */
    private function quantityRules(ServiceCategory $category, Collection $services): array
    {
        $editable = (bool) config("vipayment.storefront.{$category->kind}.quantity")
            || $services->contains(fn(VipService $service) => (bool) data_get($service->meta, 'joki'));

        return [
            'enabled' => $editable,
            'min'     => 1,
            'max'     => null,
        ];
    }

    /**
     * Nominal dikelompokkan bila datanya memang punya pengelompokan yang
     * berarti (prepaid: meta.type). Selain itu satu grup saja — grup buatan
     * hanya menambah tinggi halaman tanpa membantu memilih.
     *
     * @param  Collection<int, VipService> $services
     * @return array<int, array{label: string, items: array<int, array<string, mixed>>}>
     */
    private function nominalGroups(ServiceCategory $category, Collection $services): array
    {
        // Provider menjual nominal yang sama untuk beberapa region dengan nama
        // yang identik — "55 Diamonds (50 + 5 Bonus)" ada versi MLBR (Brazil),
        // MLPH, MLMY, MLSG, MLGLOBAL, dan hanya kodenya yang membedakan. Nama
        // yang berulang karena itu diberi keterangan kode, bukan dilebur:
        // memilih yang termurah otomatis berarti menjual akun Brazil ke pemain
        // Indonesia dan pesanannya akan ditolak provider.
        $repeated = $services->countBy('name')->filter(fn(int $count) => $count > 1);

        $groups = $services
            ->groupBy(fn(VipService $service) => $category->kind === VipService::KIND_PREPAID
                ? (string) (data_get($service->meta, 'type') ?: 'lainnya')
                : '')
            ->map(fn(Collection $items, string $key) => [
                'label' => $key === '' ? 'Pilih Nominal' : Str::headline(str_replace('-', ' ', $key)),
                'items' => $items
                    ->map(fn(VipService $service) => $this->nominalItem(
                        $service,
                        $repeated->has($service->name)
                    ))
                    ->values()
                    ->all(),
            ]);

        return $groups->values()->all();
    }

    /** @return array<string, mixed> */
    private function nominalItem(VipService $service, bool $ambiguous = false): array
    {
        $min = data_get($service->meta, 'min');
        $max = data_get($service->meta, 'max');

        // Emoji marketing dari provider dibuang dari nama; yang punya makna badge
        // (⚡ 🔥 ⛔ 💧 …) dikirim sebagai HTML <svg> siap tempel. Kolom DB utuh.
        return [
            'id'         => $service->id,
            'name'       => ServiceLabel::clean($service->name),
            'badgesHtml' => ServiceLabel::badgesHtml($service->name),
            'variant'    => $ambiguous ? $service->code : null,
            'price'      => $service->sell_price,
            // Keterangan provider yang sudah disaring jadi 1-2 kalimat baku
            // (jam layanan, proses manual, dsb); null bila tak ada yang relevan.
            // Teks mentah provider tidak pernah dikirim ke klien.
            'notice'     => $service->accountNotice(),
            'min'        => $min === null ? null : (int) $min,
            'max'        => $max === null ? null : (int) $max,
        ];
    }

    /**
     * @param  array<string, mixed> $preset
     * @return array<int, string>
     */
    private function purchaseSteps(array $preset, bool $hasZone, bool $noTarget = false): array
    {
        return array_values(array_filter([
            $noTarget ? null : 'Masukkan ' . mb_strtolower($preset['label'] ?? 'data akun'),
            $hasZone ? 'Isi ' . ($preset['zone_label'] ?? 'Server') . ' sesuai akun' : null,
            'Pilih nominal yang diinginkan',
            'Isi email dan nomor WhatsApp aktif',
            'Klik Pesan Sekarang, lalu selesaikan pembayaran',
            'Pesanan diproses otomatis setelah pembayaran dikonfirmasi',
        ]));
    }

    /**
     * Halaman placeholder "segera hadir".
     *
     * Sebagian tautan di header/footer/bottom-bar (lihat config('storefront'))
     * menunjuk ke fitur yang layout-nya sudah ada di desain aligo-statuc-new
     * tapi backend-nya belum dibangun: cek transaksi, leaderboard, kalkulator,
     * dashboard pelanggan, halaman legal. Daripada menyembunyikan link-nya
     * (yang membuat header/footer terpotong dan tidak sesuai desain), semua
     * mengarah ke sini — halaman nyata, bukan 404, yang jujur bilang fiturnya
     * belum tersedia.
     *
     * $title dan $description dikirim per-route lewat parameter closure di
     * routes/web.php supaya satu view ini terasa spesifik untuk tiap halaman,
     * bukan pesan generik yang sama di mana-mana.
     */
    public function comingSoon(string $title, string $description, string $page = ''): View
    {
        return view('store.coming-soon', [
            'title'       => $title,
            'description' => $description,
            'page'        => $page,
        ]);
    }

    /**
     * Papan peringkat pembeli teraktif.
     *
     * Data untuk sekarang berasal dari App\Support\LeaderboardBoard (deterministik
     * per periode), BUKAN dari tabel transaksi. Kontrak outputnya (rank / name /
     * amount) sengaja dibuat sama dengan hasil agregasi VipTransaction supaya
     * penggantiannya nanti tidak menyentuh view.
     */
    public function leaderboard(LeaderboardBoard $board): View
    {
        return view('store.leaderboard', [
            'page'    => 'leaderboard',
            'periods' => $board->periods(),
        ]);
    }

    public function winrateCalculator(): View
    {
        return view('store.calculator.winrate', [
            'page'    => 'calculator',
            'jokiUrl' => $this->whatsappLink('Halo ALIGO, saya ingin memesan jasa joki Mobile Legends.'),
        ]);
    }

    public function magicWheelCalculator(): View
    {
        return view('store.calculator.magic-wheel', [
            'page'     => 'calculator',
            'topupUrl' => $this->mobileLegendsTopupUrl(),
        ]);
    }

    public function zodiacCalculator(): View
    {
        return view('store.calculator.zodiac', [
            'page'     => 'calculator',
            'topupUrl' => $this->mobileLegendsTopupUrl(),
        ]);
    }

    /**
     * Tautan halaman produk Mobile Legends untuk CTA kalkulator. Slug tidak
     * di-hardcode di view/JS: dicari dari katalog (slug config -> nama), dan
     * bila kategorinya belum ada jatuh ke beranda supaya tautannya tidak mati.
     */
    private function mobileLegendsTopupUrl(): string
    {
        $slug = (string) config('storefront.calculator_topup_slug', 'mobile-legends');

        $category = ServiceCategory::query()
            ->where('is_active', true)
            ->where(fn($query) => $query->where('slug', $slug)->orWhere('name', 'Mobile Legends'))
            ->first();

        return $category
            ? route('storefront.product', $category->slug)
            : route('storefront.home');
    }

    private function whatsappLink(string $message): string
    {
        $base = (string) config('storefront.whatsapp.link');

        if ($base === '') {
            return '#';
        }

        return $base . (str_contains($base, '?') ? '&' : '?') . 'text=' . rawurlencode($message);
    }
}
