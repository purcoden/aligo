<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Banner;
use App\Models\CatalogFilter;
use App\Models\FlashSaleItem;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\FlashSale\FlashSalePricing;
use App\Services\Vipayment\VipaymentClient;
use App\Services\Vipayment\VipaymentRejectedException;
use App\Support\DataTujuanField;
use App\Support\FlashSaleIp;
use App\Support\LeaderboardBoard;
use App\Support\PaymentChannelCatalog;
use App\Support\SearchKeywords;
use App\Support\ServiceLabel;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use App\Support\CustomerValidation;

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

    public function home(Request $request): View
    {
        // Satu kali ambil: marquee DAN lencana di kartu katalog/populer memakai
        // himpunan yang sama, jadi tidak mungkin saling berbeda dalam satu halaman.
        $pricing    = app(FlashSalePricing::class);
        $flashAll   = $pricing->homepageItems(includeSoldOut: true, ipHash: FlashSaleIp::hashFor($request->ip()))
            ->sortBy(fn(FlashSaleItem $item) => $item->is_flash_sold_out ? 1 : 0)
            ->values();
        $flashItems = $flashAll->reject(fn(FlashSaleItem $item) => $item->is_flash_sold_out)->values();

        return view('store.home', [
            'banners'     => Banner::where('is_active', true)->orderBy('priority')->get(),
            'popular'     => $this->popularCategories(),
            // Menggantikan section "Layanan Digital Terfavorit" (quickLinks() di bawah
            // sengaja dibiarkan, datanya di config/storefront.php juga utuh). Kosong
            // = Flash Sale tidak aktif/habis/berakhir -> section tidak dirender.
            // Marquee: item yang kuotanya habis ikut tampil dengan state "Habis" (selama periode
            // berjalan) tetapi hanya bila masih ada yang tersedia; kartu katalog/populer dan
            // halaman produk hanya memakai yang tersedia ($flashItems).
            'flashMarquee' => $flashItems->isEmpty() ? collect() : $flashAll,
            'flashItems'  => $flashItems,
            // id kategori => item Flash Sale terbaik; kartu katalog/populer menampilkan
            // harga promo + coret + diskon dari item ini.
            'flashByCategory' => $pricing->bestByCategory($flashItems),
            'tabs'        => $this->catalogTabs(),
            'perPage'     => self::CATALOG_PAGE_SIZE,
            'articles'    => Article::published()->latestPublished()->limit(self::HOME_ARTICLES_LIMIT)->get(),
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
            'articles' => Article::published()->latestPublished()->paginate(12),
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

        // Terkait: kategori sama dulu, lalu dilengkapi artikel terbaru lainnya.
        $related = Article::published()
            ->whereKeyNot($article->id)
            ->where('category', $article->category)
            ->latestPublished()
            ->limit(4)
            ->get();

        if ($related->count() < 4) {
            $related = $related->concat(
                Article::published()
                    ->whereKeyNot($article->id)
                    ->whereNotIn('id', $related->pluck('id'))
                    ->latestPublished()
                    ->limit(4 - $related->count())
                    ->get()
            );
        }

        $latest = Article::published()
            ->whereKeyNot($article->id)
            ->latestPublished()
            ->limit(4)
            ->get(['id', 'title', 'slug', 'category', 'published_at', 'image_path', 'image_thumb']);

        return view('store.articles.show', [
            'page'    => 'articles',
            'article' => $article,
            'related' => $related,
            'latest'  => $latest,
            'topup'   => $this->articleTopupGames(),
        ]);
    }

    /**
     * TIDAK dipakai lagi di beranda (diganti Flash Sale, lihat home()); dipertahankan
     * bersama config('storefront.quicklinks') supaya bisa dihidupkan kembali.
     *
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
            ->with('catalogFilter') // cegah N+1 subtitle (filter_label) di kartu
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
    public function search(Request $request): JsonResponse
    {
        $items = Cache::remember('storefront.search-index', now()->addMinutes(10), function () {
            return ServiceCategory::query()
                ->storefront()
                ->ordered()
                ->with('catalogFilter') // cegah N+1 filter_label atas ratusan kategori
                ->get()
                ->map(fn(ServiceCategory $category) => [
                    'name'  => $category->label,
                    'slug'  => $category->slug,
                    'kind'  => $category->filter_label,
                    'image' => $category->display_image,
                    'url'   => route('storefront.product', $category->slug),
                    // Alias pencarian (singkatan, typo, mata uang in-game); lihat config/search_keywords.php.
                    'keywords' => SearchKeywords::for([$category->name, $category->label]),
                ])
                ->all();
        });

        // Lencana Flash Sale ditempel DI LUAR cache (indeks di atas disimpan 10 menit):
        // promo bisa berakhir/habis kapan saja, dan hasil cache basi akan menampilkan
        // promo yang sudah tidak berlaku.
        $pricing = app(FlashSalePricing::class);
        $flash   = $pricing->bestByCategory($pricing->homepageItems(ipHash: FlashSaleIp::hashFor($request->ip())))
            ->mapWithKeys(fn(FlashSaleItem $item) => [
                $item->service->serviceCategory->slug => [
                    'price'    => $item->promo_price,
                    'original' => $item->compare_at_price,
                    'percent'  => $item->discount_percent,
                ],
            ]);

        return response()->json(array_map(
            fn(array $row) => $row + ['flash' => $flash->get($row['slug'])],
            $items
        ));
    }

    /**
     * Daftar server dari config, dinormalkan ke bentuk yang sama dengan
     * kolom server_options: entri lama bisa berupa string polos.
     *
     * @param  array<string, mixed> $lookup
     * @return array<int, array{label: string, value: string}>
     */
    private function configuredServers(?array $lookup): array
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
        abort_if($category->is_blocked_from_sale, 404);

        $lookup = $category->services()->listable()->first()?->nicknameLookup();

        if ($lookup === null) {
            return response()->json([
                'message' => "Cek ID belum tersedia untuk {$category->label}. Lanjutkan pesanan dan pastikan ID tujuan sudah benar.",
            ], 422);
        }

        $data = $request->validate([
            'target' => 'required|string|max:64',
            'zone'   => [$lookup['zone'] ? 'required' : 'nullable', 'string', 'max:64'],
        ], CustomerValidation::messages([
            'target.required' => 'ID wajib diisi sebelum dicek.',
            'zone.required'   => "Server wajib diisi untuk {$category->label}.",
        ]), CustomerValidation::attributes());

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
                    . ($lookup['zone'] ? ' dan Server.' : '.'),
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

    public function product(Request $request, ServiceCategory $category): View
    {
        $services = $this->sellableServices($category);

        return view('store.product', [
            'category' => $category,
            'detail'   => $this->purchasePayload($category, $services, FlashSaleIp::hashFor($request->ip())),
        ]);
    }

    /**
     * Aturan "boleh dijual" satu kategori: 404 bila nonaktif, diblokir dari
     * penjualan, atau tak punya layanan listable. Dipakai halaman produk publik
     * dan halaman order di dashboard (App\Http\Controllers\Store\DashboardOrderController)
     * supaya keduanya TIDAK PERNAH berbeda soal produk mana yang tampil.
     *
     * @return Collection<int, VipService>
     */
    protected function sellableServices(ServiceCategory $category): Collection
    {
        abort_unless($category->is_active, 404);

        // Topup via login / kategori uji — belum dibuka untuk dijual. Deteksi
        // "Vilog" otomatis, plus daftar id manual untuk kasus yang tidak
        // punya penanda nama (lihat ServiceCategory::getIsBlockedFromSaleAttribute()).
        abort_if($category->is_blocked_from_sale, 404);

        // Nominal berstatus empty ikut dimuat (tampil "Habis", tidak bisa dipilih);
        // urutan: yang tersedia dulu, baru yang habis, masing-masing termurah dulu.
        $services = $category->services()->listable()
            ->orderByRaw("CASE WHEN status = 'available' THEN 0 ELSE 1 END")
            ->orderBy('sell_price')
            ->get();

        // Kategori aktif yang kehabisan stok di sisi provider tidak punya apa pun
        // untuk ditawarkan; 404 lebih jujur daripada halaman pesan tanpa nominal.
        abort_if($services->isEmpty(), 404);

        return $services;
    }

    /**
     * Peringkat berdasarkan jumlah transaksi sukses, bukan jumlah unit: satu
     * pesanan 10.000 followers Instagram tidak boleh mengalahkan ratusan topup
     * diamond hanya karena kolom quantity-nya besar.
     */
    /**
     * Lima game untuk widget "Top Up Game" di sidebar artikel. Memakai slug kategori
     * katalog yang nyata (scope storefront: aktif & punya layanan), jadi game yang
     * tidak tersedia otomatis tidak ditampilkan dan tidak ada tautan palsu.
     */
    private const ARTICLE_TOPUP_SLUGS = [
        'mobile-legends-b',
        'game-pubg-mobile-id',
        'game-free-fire',
        'game-honor-of-kings-global',
        'game-valorant',
    ];

    private function articleTopupGames(): Collection
    {
        return ServiceCategory::query()
            ->storefront()
            ->whereIn('service_categories.slug', self::ARTICLE_TOPUP_SLUGS)
            ->get()
            ->sortBy(fn (ServiceCategory $c) => array_search($c->slug, self::ARTICLE_TOPUP_SLUGS, true))
            ->values();
    }

    protected function popularCategories(): Collection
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
            ->with('catalogFilter') // cegah N+1 subtitle (filter_label) di kartu
            ->orderByDesc('sales_count')
            ->orderBy('sort_order')
            ->limit(self::POPULAR_LIMIT)
            ->get();
    }

    /**
     * Satu tab per CatalogFilter aktif (App\Models\CatalogFilter, dikelola
     * Admin lewat /admin/catalog-filters) — menggantikan config/catalog_groups.php
     * yang sebelumnya jadi sumber tab. config/catalog_groups.php TETAP ADA
     * untuk sementara, dipakai HANYA oleh command
     * `catalog-filters:backfill` untuk mengisi catalog_filter_id kategori lama
     * (lihat App\Console\Commands\BackfillCatalogFiltersCommand) — tidak lagi
     * dibaca di jalur storefront ini.
     *
     * Kategori yang belum di-assign (catalog_filter_id null) ATAU assigned ke
     * filter yang sedang nonaktif/terhapus SELALU jatuh ke tab fallback
     * "Lainnya" (CatalogFilter::FALLBACK_KEY) — fallback ini dirender
     * TANPA MELIHAT status is_active-nya sendiri, supaya kategori yang
     * sellable tidak pernah hilang total dari beranda semata karena belum
     * sempat di-assign atau karena Admin menonaktifkan filter tujuannya.
     * (Menonaktifkan/menghapus fallback itu sendiri sudah diblokir terpisah
     * di CatalogFilterController.)
     *
     * @return array<string, array{label: string, categories: Collection}>
     */
    protected function catalogTabs(): array
    {
        CatalogFilter::ensureDefaults();

        $categories = ServiceCategory::query()
            ->storefront()
            ->select('service_categories.*')
            ->selectSub($this->lowestPriceSub(), 'min_price')
            ->with('catalogFilter') // cegah N+1 subtitle (filter_label) di kartu katalog
            ->ordered()
            ->get();

        $filters = CatalogFilter::query()->ordered()->get()->keyBy('id');
        $fallback = $filters->first(fn(CatalogFilter $f) => $f->is_fallback) ?? CatalogFilter::fallback();

        $tabs = [];
        foreach ($filters->where('is_active', true) as $filter) {
            $tabs[$filter->key] = ['label' => $filter->label, 'categories' => collect()];
        }

        // Fallback selalu tersedia sebagai bucket, terlepas dari is_active-nya
        // sendiri — lihat penjelasan di atas.
        $tabs[$fallback->key] ??= ['label' => $fallback->label, 'categories' => collect()];

        foreach ($categories as $category) {
            $filter = $filters->get($category->catalog_filter_id);
            $key = ($filter && $filter->is_active) ? $filter->key : $fallback->key;

            $tabs[$key]['categories']->push($category);
        }

        return array_filter($tabs, fn(array $tab) => $tab['categories']->isNotEmpty());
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
    protected function purchasePayload(ServiceCategory $category, Collection $services, ?string $flashIpHash = null): array
    {
        $pricing = app(FlashSalePricing::class);

        $customer = auth('customer')->user();

        // Kolom `server` pada vip_services adalah indeks server milik VIP
        // Reseller (nilainya 1..54 untuk Mobile Legends), BUKAN server tempat
        // pemain bermain. Karena itu ia tidak pernah ditampilkan ke pelanggan.
        //
        // Yang benar-benar perlu diisi pemain adalah zone/server ID akun, dan
        // game mana saja yang mewajibkannya ditentukan config('vipayment.nickname')
        // — sumber yang sama dengan yang dipakai endpoint cek ID provider.
        $lookup = $services->first()?->nicknameLookup();
        $fields = $this->accountFieldsPayload($category, $services, $lookup);

        return array_merge($fields, [
            'slug'       => $category->slug,
            'name'       => $category->label,
            'kind'       => $category->kind,
            'kindLabel'  => $category->filter_label,
            'image'      => $category->display_image,
            'instantIconHtml' => ServiceLabel::iconHtml('bolt', 'pp-nominal-btn__instant-icon'),

            // Ringkasan keterangan provider yang benar-benar perlu diketahui
            // pembeli (jam layanan, proses manual, dsb) — sudah disaring jadi
            // 1-2 kalimat oleh VipService::accountNotice(). null = tidak ada
            // kotak "Informasi". Nominal yang dipilih bisa menimpanya (lihat
            // 'notice' di nominalItem) karena note melekat per layanan.
            'accountNotice'  => $services->first()?->accountNotice(),

            // Selama provider mendukung cek ID, daftar nominal ditahan sampai
            // ID terverifikasi — mencegah pesanan dibayar untuk ID yang salah
            // ketik, yang tidak bisa dibatalkan setelah diteruskan.
            'nicknameUrl' => $lookup !== null ? route('storefront.check-id', $category->slug) : null,
            'requireCheck' => $lookup !== null,

            'quantity'   => $this->quantityRules($category, $services),
            'categories' => $this->nominalGroups($category, $services, $pricing->itemsFor($services, $flashIpHash)),

            // Ada Flash Sale yang sah untuk produk ini, tetapi jatah "1 IP = 1 pembelian"
            // pembeli ini sudah terpakai: harga normal berlaku (sama dengan yang ditagih
            // checkout), dan alasannya dijelaskan di sini. Tanpa detail internal.
            'flashNotice' => $pricing->isBlockedByIp($services, $flashIpHash)
                ? 'Jatah Flash Sale untuk koneksi internet Anda pada periode ini sudah terpakai, jadi harga normal berlaku.'
                : null,

            'checkoutUrl' => route('storefront.checkout'),
            'paymentChannels' => PaymentChannelCatalog::forStorefront(),
            'customer'    => $customer ? [
                'name'  => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ] : null,
        ]);
    }

    /**
     * Bagian "Data Tujuan" dari payload: label, placeholder, helper, field
     * kedua (Zone/Server), dan langkah-langkah — semuanya mengikuti JENIS
     * TARGET produk (input_type) lewat App\Support\DataTujuanField, sumber yang
     * sama dengan validasi CheckoutController. Dipisah supaya bisa diuji sendiri.
     *
     * @param  Collection<int, VipService>          $services
     * @param  array{code: string, zone: bool}|null $lookup
     * @return array<string, mixed>
     */
    private function accountFieldsPayload(ServiceCategory $category, Collection $services, ?array $lookup): array
    {
        $spec = DataTujuanField::spec($this->accountPresetKey($category, $services, $lookup));

        // Dropdown readable (custom listbox di purchase-panel.js) untuk preset
        // yang menandai 'zone_options' => true di config (lihat DataTujuanField
        // ::spec() -> 'zoneDropdown') bila server_options terisi; selain itu
        // jatuh ke kolom teks. Ditentukan oleh FLAG PRESET, bukan nama key —
        // preset baru (mis. 'device_type') otomatis dapat dropdown yang sama
        // tanpa menyentuh baris ini.
        $zoneOptions = $spec['zoneDropdown']
            ? ($category->server_choices ?: $this->configuredServers($lookup))
            : [];

        return [
            'accountHeading' => $spec['heading'],
            'idLabel'        => $spec['label'],
            'idPlaceholder'  => $spec['placeholder'],
            'idTooltip'      => $spec['hint'],
            // voucher/kode: field data tujuan disembunyikan; backend mengisi
            // data_no ke provider dari nomor HP pelanggan (OrderService::draft).
            'noTarget'       => $spec['noTarget'],
            'zoneLabel'       => $spec['zoneLabel'],
            'zonePlaceholder' => $spec['zonePlaceholder'],
            'zoneNumeric'     => $spec['zoneNumeric'],
            'zoneMinLength'   => $spec['zoneMinLength'],
            'zoneOptions'     => $zoneOptions,
            'description' => [
                'title' => 'Deskripsi ' . $category->label,
                'steps' => $this->purchaseSteps($spec),
            ],
        ];
    }

    /**
     * Kunci preset "Data Tujuan" yang berlaku untuk kategori ini:
     *   1. override per-layanan (vip_services.input_type) — hanya bila SEMUA
     *      layanan sepakat pada satu nilai, supaya kategori campur tidak salah;
     *   2. default kategori (service_categories.input_type);
     *   3. resolver turunan dari data provider (daftar nickname game /
     *      meta.type prepaid / kata kunci nama layanan social);
     *   4. `generic` — netral, untuk kategori yang belum bisa dipastikan.
     *
     * Bentuk field-nya sendiri diambil DataTujuanField::spec($key).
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
     * Fallback bila input_type kategori belum diisi. Bukan tebakan nama:
     * hanya memakai data yang MEMANG dari provider (daftar nickname game,
     * meta.type prepaid, nama layanan social). Tidak cocok -> `generic`.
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
            default                  => DataTujuanField::FALLBACK_KEY,
        };
    }

    /** @param array{code: string, zone: bool}|null $lookup */
    private function gamePresetKey(?array $lookup): string
    {
        if ($lookup === null) {
            return DataTujuanField::FALLBACK_KEY;
        }

        if (!$lookup['zone']) {
            return 'game_id';
        }

        // Genshin/Honkai: server = daftar region (dropdown bila server_options
        // terisi, teks bebas bila belum). Sisanya Zone ID numerik (MLBB).
        return str_contains($lookup['code'], 'genshin') || str_contains($lookup['code'], 'honkai')
            ? 'game_id_server'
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

        return (string) config(
            "vipayment.account_fields.prepaid_types.{$type}",
            DataTujuanField::FALLBACK_KEY,
        );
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

        // Semua produk sosmed butuh target; default paling aman = profil/username.
        return 'social_profile';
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
     * berarti (prepaid: meta.type; game: nominal_group — override admin,
     * default diisi heuristik nama saat sync, lihat ServiceCatalogSync).
     * Selain itu satu grup saja — grup buatan hanya menambah tinggi halaman
     * tanpa membantu memilih.
     *
     * @param  Collection<int, VipService> $services
     * @return array<int, array{label: string, items: array<int, array<string, mixed>>}>
     */
    private function nominalGroups(ServiceCategory $category, Collection $services, ?\Illuminate\Support\Collection $flashItems = null): array
    {
        // Provider menjual nominal yang sama untuk beberapa region dengan nama
        // yang identik — "55 Diamonds (50 + 5 Bonus)" ada versi MLBR (Brazil),
        // MLPH, MLMY, MLSG, MLGLOBAL, dan hanya kodenya yang membedakan. Nama
        // yang berulang karena itu diberi keterangan kode, bukan dilebur:
        // memilih yang termurah otomatis berarti menjual akun Brazil ke pemain
        // Indonesia dan pesanannya akan ditolak provider.
        $repeated = $services->countBy('name')->filter(fn(int $count) => $count > 1);

        $groups = $services
            ->groupBy(function (VipService $service) use ($category): string {
                if ($category->kind === VipService::KIND_PREPAID) {
                    return (string) (data_get($service->meta, 'type') ?: 'lainnya');
                }

                if ($category->kind === VipService::KIND_GAME) {
                    return (string) ($service->nominal_group ?: '');
                }

                return '';
            })
            ->map(fn(Collection $items, string $key) => [
                'label' => $key === '' ? 'Pilih Nominal' : Str::headline(str_replace('-', ' ', $key)),
                'items' => $items
                    ->map(fn(VipService $service) => $this->nominalItem(
                        $service,
                        $repeated->has($service->name),
                        $category->kind === VipService::KIND_GAME
                            && ServiceLabel::mentionsDiamond($service->name),
                        $category->kind === VipService::KIND_GAME
                            ? ServiceLabel::mlbbPassIcon($category->name, $service->name)
                            : null,
                        ServiceLabel::showsInstantLabel($category),
                        $flashItems?->get($service->id)
                    ))
                    ->values()
                    ->all(),
            ]);

        // Nominal yang sedang berharga Flash Sale dipindah ke grup khusus PALING ATAS
        // (bukan digandakan, supaya satu nominal tidak punya dua tombol). Yang tidak
        // lolos aturan Flash Sale (expired/kuota habis/dsb.) tidak punya `flash`
        // sehingga tetap di grup aslinya dengan harga normal.
        $flashRows = [];
        $groups = $groups->map(function (array $group) use (&$flashRows) {
            $group['items'] = array_values(array_filter($group['items'], function (array $item) use (&$flashRows) {
                if ($item['flash'] === null) {
                    return true;
                }
                $flashRows[] = $item;

                return false;
            }));

            return $group;
        })->filter(fn(array $group) => $group['items'] !== []);

        // Grup reguler (key kosong) selalu tampil PALING BAWAH — grup musiman
        // (Weekly Pass, Monthly Bundle, dll) lebih menarik untuk disorot lebih
        // dulu. sortBy stabil (PHP 8+), jadi urutan antar grup musiman sendiri
        // tetap mengikuti urutan kemunculan aslinya.
        $sorted = $groups->sortBy(fn($group, string $key) => $key === '' ? 1 : 0)->values()->all();

        if ($flashRows !== []) {
            usort($flashRows, fn(array $a, array $b) => $a['price'] <=> $b['price']);
            array_unshift($sorted, ['label' => 'Flash Sale', 'flash' => true, 'items' => $flashRows]);
        }

        return $sorted;
    }

    /** @return array<string, mixed> */
    private function nominalItem(VipService $service, bool $ambiguous = false, bool $diamond = false, ?string $passIcon = null, bool $instantAllowed = false, ?FlashSaleItem $flash = null): array
    {
        $notice = $service->accountNotice();
        $min = data_get($service->meta, 'min');
        $max = data_get($service->meta, 'max');

        // Emoji marketing dari provider dibuang dari nama; yang punya makna badge
        // (⚡ 🔥 ⛔ 💧 …) dikirim sebagai HTML <svg> siap tempel. Kolom DB utuh.
        // formatNominalName() juga merapikan pola bonus ("28 Diamonds (25 + 3
        // Bonus)" -> "28 (25+3) Diamonds") — HANYA untuk kartu storefront ini;
        // admin/email/invoice/riwayat tetap pakai ServiceLabel::clean() biasa.
        return [
            'id'         => $service->id,
            'name'       => ServiceLabel::formatNominalName($service->name),
            'badgesHtml' => ServiceLabel::badgesHtml($service->name),
            'variant'    => $ambiguous ? $service->code : null,
            'isDiamond'  => $diamond,
            'passIcon'   => $passIcon,
            // Harga Flash Sale (bila ada) = harga yang akan ditagih OrderService::draft()
            // — keduanya diputuskan FlashSalePricing. `price` selalu angka yang berlaku;
            // `flash` hanya tambahan tampilan (harga coret) dan penanda pagar harga.
            'price'      => $flash?->promo_price ?? $service->sell_price,
            'flash'      => $flash === null ? null : [
                'originalPrice' => $flash->compare_at_price,
                'remaining'     => $flash->remaining($flash->sold_count),
                'percent'       => $flash->discount_percent,
                'sold'          => $flash->sold_count,
                'quota'         => $flash->quota,
            ],
            // Jumlah unit yang dicakup `price` (Sosial Media: per 1000 unit).
            'priceUnit'  => $service->quantityUnit(),
            // Keterangan provider yang sudah disaring jadi 1-2 kalimat baku
            // (jam layanan, proses manual, dsb); null bila tak ada yang relevan.
            // Teks mentah provider tidak pernah dikirim ke klien.
            'notice'     => $notice,
            // Label "Pengiriman Instan" di band bawah kartu: game/topup/prepaid/
            // voucher/streaming, kecuali sosmed/habis/joki/via-login (lihat
            // 'instant' di bawah). Lihat ServiceLabel::showsInstantLabel().
            'soldOut'    => $service->is_sold_out,
            // Sisa unit dari putaran rotasi terakhir (App\Services\Vipayment\StockSync).
            // null untuk layanan yang provider tidak melacak stoknya — mayoritas
            // topup — dan itu BEDA dari nol. Kartu hanya memunculkan label bila
            // angkanya ada; jumlah yang mengikat tetap diperiksa ulang ke provider
            // saat checkout (OrderService::assertStock()).
            'stock'      => $service->stock_supported ? $service->stock : null,
            // Produk habis/joki/via-login tidak pernah berlabel "Pengiriman
            // Instan". Deteksi joki/via-login sama dengan guard yang sudah
            // dipakai App\Services\Fulfillment\FulfillmentMapping::resolve()
            // ("Joki dan via-login tidak pernah menjadi hasil untuk pelanggan.") —
            // bukan sistem klasifikasi baru.
            'instant'    => ServiceLabel::instantEligible($instantAllowed, $service),
            // Batas bawah jumlah = yang lebih besar antara meta.min provider dan
            // jumlah yang memenuhi minimum nilai pesanan (vipayment.social_min_order).
            'min'        => $min === null && $service->minQuantityForMinOrder() <= 1
                ? null
                : max((int) $min, $service->minQuantityForMinOrder()),
            'max'        => $max === null ? null : (int) $max,
        ];
    }

    /**
     * @param  array<string, mixed> $spec  hasil DataTujuanField::spec()
     * @return array<int, string>
     */
    private function purchaseSteps(array $spec): array
    {
        return array_values(array_filter([
            $spec['noTarget'] ? null : 'Isi ' . mb_strtolower($spec['label'] ?? 'data tujuan'),
            $spec['hasZone'] ? 'Isi ' . ($spec['zoneLabel'] ?? 'Server') . ' sesuai akun' : null,
            'Pilih nominal yang diinginkan',
            'Isi email dan nomor WhatsApp aktif',
            'Klik Pesan Sekarang, lalu selesaikan pembayaran',
            'Pesanan diproses otomatis setelah pembayaran dikonfirmasi',
        ]));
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
            'page' => 'calculator',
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
}
