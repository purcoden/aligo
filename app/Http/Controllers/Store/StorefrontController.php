<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Banner;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Vipayment\VipaymentClient;
use App\Services\Vipayment\VipaymentRejectedException;
use App\Support\DataTujuanField;
use App\Support\ProductInputResolver;
use App\Support\LeaderboardBoard;
use App\Support\PaymentChannelCatalog;
use App\Support\SearchKeywords;
use App\Support\SocialProofFeed;
use App\Support\ServiceLabel;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use App\Support\CatalogGroups;
use App\Support\CustomerValidation;

class StorefrontController extends Controller
{
    public const SEARCH_INDEX_CACHE_KEY = 'storefront.search-index';
    public const HOME_DATA_CACHE_KEY    = 'storefront.home-data';

    /** Hapus cache indeks pencarian publik setelah sinkronisasi atau perubahan katalog. */
    public static function forgetSearchIndexCache(): void
    {
        Cache::forget(self::SEARCH_INDEX_CACHE_KEY);
        Cache::forget(self::HOME_DATA_CACHE_KEY);
    }

    /**
     * Jendela "populer": transaksi sukses dalam N hari terakhir. Kategori tanpa
     * penjualan tetap ikut terambil (nilai 0) supaya section ini tidak kosong
     * di instalasi baru — urutannya jatuh ke sort_order.
     */
    private const POPULAR_WINDOW_DAYS = 30;

    private const POPULAR_LIMIT = 10;

    /** Kartu yang langsung terlihat per tab; sisanya disembunyikan sampai "Tampilkan Lainnya". */
    private const CATALOG_PAGE_SIZE = 18;

    /** Berapa banyak artikel ditampilkan di beranda — sisanya ada di /informasi. */
    private const HOME_ARTICLES_LIMIT = 4;

    public function home(Request $request): View
    {
        $data = Cache::remember(self::HOME_DATA_CACHE_KEY, now()->addSeconds(120), function () {
            $popular = $this->popularCategories();

            return [
                ...$this->homeCatalog($this->catalogTabs(), $popular),
                'popularIsReal' => $this->popularIsReal($popular),
                'perPage'       => self::CATALOG_PAGE_SIZE,
                'articles'      => Article::published()->latestPublished()->limit(self::HOME_ARTICLES_LIMIT)->get(),
                'socialProof'   => $this->socialProofPool(),
            ];
        });

        return view('store.home', $data);
    }

    /**
     * Simpan pilihan negara & mata uang manual dari Country Selector Navbar.
     * Prioritas tertinggi di atas deteksi otomatis, persisten lewat session + cookie 180 hari.
     */
    public function setCountryPreference(Request $request): JsonResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Support\UserCountryResolver::supportedCodes())],
        ]);

        $code = strtoupper(trim((string) $data['country']));
        if ($request->hasSession()) {
            $request->session()->put(\App\Support\UserCountryResolver::SESSION_KEY, $code);
            $request->session()->put(\App\Support\UserCountryResolver::SESSION_MANUAL_KEY, true);
        }

        $option = \App\Support\UserCountryResolver::options()[$code];
        $currency = \App\Support\InternationalCurrency::forStorefront($code);

        $cookie = cookie(
            \App\Support\UserCountryResolver::COOKIE_NAME,
            $code,
            60 * 24 * 180, // 180 hari
            '/',
            null,
            $request->isSecure(),
            false, // terbaca JS untuk sinkronisasi navbar/client
            false,
            'Lax'
        );

        return response()->json([
            'country'   => $option,
            'currency'  => $currency,
            'persisted' => true,
        ])->withCookie($cookie);
    }

    /** Batas kartu pada section "Baru Dirilis". */
    private const NEW_RELEASE_LIMIT = 12;

    /**
     * Susunan katalog beranda: section Terlaris dan Baru Dirilis (terpisah, di atas katalog utama)
     * + filter "Top Up Langsung" (Semua, Game, E-Wallet, Pulsa, Paket Data, Voucher & Layanan).
     * Pemetaan kategori -> filter ada di App\Support\CatalogGroups (config/storefront_catalog.php),
     * berdasarkan jenis produk sebenarnya, bukan Filter Katalog admin. Filter tanpa produk
     * disembunyikan; "Semua" selalu memuat seluruh produk tersedia. Tidak ada klaim penjualan karangan.
     *
     * @param  array<string, array{label: string, categories: Collection}>  $tabs  hasil catalogTabs()
     * @return array{popular: Collection, newest: Collection, catalogFilters: array<int, array{key: string, label: string, categories: Collection}>}
     */
    protected function homeCatalog(array $tabs, Collection $popular): array
    {
        $all = collect($tabs)->flatMap(fn (array $t) => $t['categories'])->unique('id')->values();
        $assigned = app(CatalogGroups::class)->assign($all);

        $filters = [];
        foreach (CatalogGroups::filters() as $key => $label) {
            $categories = $key === CatalogGroups::SEMUA
                ? $all
                : $all->filter(fn (ServiceCategory $c) => in_array($key, $assigned[$c->id] ?? [], true))->values();

            if ($categories->isNotEmpty()) {
                $filters[] = ['key' => $key, 'label' => $label, 'categories' => $categories];
            }
        }

        return [
            'popular' => $popular->values(),
            'newest' => $all->sortByDesc('id')->take(self::NEW_RELEASE_LIMIT)->values(),
            'catalogFilters' => $filters,
        ];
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
     * TIDAK dipakai lagi di beranda (lihat home()); dipertahankan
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
        $items = Cache::remember(self::SEARCH_INDEX_CACHE_KEY, now()->addMinutes(10), function () {
            $hasCountryMappings = \App\Models\ServiceCountryMapping::tableExists();
            $with = [
                'catalogFilter', // cegah N+1 filter_label atas ratusan kategori
                // Hanya produk aktif & tersedia (displayable) sesuai scope kategori:
                // ID -> scope null/ID, GLOBAL -> scope GLOBAL, INTL regional -> via mappedServices.
                'services' => function ($q) use ($hasCountryMappings) {
                    $q->displayable();
                    if ($hasCountryMappings) {
                        $q->where(function ($w) {
                            $w->whereNull('vip_services.country_scope')
                                ->orWhere('vip_services.country_scope', VipService::SCOPE_ID)
                                ->orWhere('vip_services.country_scope', VipService::SCOPE_GLOBAL);
                        })->select(['id', 'service_category_id', 'country_scope', 'name', 'code', 'category', 'sell_price']);
                    } else {
                        $q->select(['id', 'service_category_id', 'name', 'code', 'category', 'sell_price']);
                    }
                },
            ];
            if ($hasCountryMappings) {
                $with['mappedServices'] = fn($q) => $q->displayable()->select(['vip_services.id', 'vip_services.service_category_id', 'vip_services.country_scope', 'vip_services.name', 'vip_services.code', 'vip_services.category', 'vip_services.sell_price']);
            }

            return ServiceCategory::query()
                ->storefront()
                ->ordered()
                ->with($with)
                ->get()
                ->map(function (ServiceCategory $category) use ($hasCountryMappings): array {
                    $catCountry = strtoupper(trim((string) ($category->country_code ?? '')));
                    $isGlobalCategory = $catCountry === VipService::SCOPE_GLOBAL;
                    $isIntlCategory = $hasCountryMappings
                        && $catCountry !== ''
                        && $catCountry !== VipService::SCOPE_ID
                        && ! $isGlobalCategory;
                    $indexedServices = $isIntlCategory
                        ? $category->mappedServices->filter(
                            fn (VipService $s) => strtoupper((string) ($s->pivot->country_code ?? '')) === $catCountry
                        )->values()
                        : ($isGlobalCategory
                            ? $category->services->filter(
                                fn (VipService $s) => strtoupper((string) ($s->country_scope ?? '')) === VipService::SCOPE_GLOBAL
                            )->values()
                            : $category->services->filter(
                                fn (VipService $s) => ! in_array($s->country_scope ?? VipService::SCOPE_ID, [VipService::SCOPE_INTL, VipService::SCOPE_GLOBAL], true)
                            )->values());
                    $baseHaystack = ' ' . SearchKeywords::normalize(implode(' ', array_filter([
                        $category->name,
                        $category->label,
                    ]))) . ' ';

                    $keywords = [];
                    foreach (SearchKeywords::for([$category->name, $category->label, $category->provider_brand]) as $kw) {
                        $keywords[$kw] = true;
                    }

                    $brandNorm = SearchKeywords::normalize($category->provider_brand);
                    if ($brandNorm !== '' && ! str_contains($baseHaystack, ' ' . $brandNorm . ' ')) {
                        $keywords[$brandNorm] = true;
                    }

                    // Sertakan nama produk aktif & tersedia dari Digiflazz agar produk baru
                    // langsung bisa ditemukan lewat pencarian publik berdasarkan namanya.
                    $productKeywordsAdded = 0;
                    foreach ($indexedServices as $service) {
                        $serviceNorm = SearchKeywords::normalize(ServiceLabel::clean((string) $service->name));
                        if ($serviceNorm === '' || isset($keywords[$serviceNorm]) || str_contains($baseHaystack, ' ' . $serviceNorm . ' ')) {
                            continue;
                        }
                        $keywords[$serviceNorm] = true;
                        $productKeywordsAdded++;
                        if ($productKeywordsAdded >= 60) {
                            break;
                        }
                    }

                    $minPrice = $indexedServices->min('sell_price');

                    return [
                        'name'          => $category->display_label,
                        'slug'          => $category->slug,
                        'kind'          => $category->filter_label,
                        'country_code'  => $category->country_badge['code'] ?? null,
                        'country_badge' => $category->country_badge,
                        'image'         => $category->display_image,
                        'url'           => route('storefront.product', $category->slug),
                        'min_price'     => $minPrice !== null ? (int) $minPrice : null,
                        'keywords'      => array_keys($keywords),
                    ];
                })
                ->all();
        });

        $query = SearchKeywords::normalize((string) $request->query('q', ''));
        if ($query !== '') {
            $tokens = array_values(array_filter(explode(' ', $query)));
            $items = array_values(array_filter($items, function (array $item) use ($tokens): bool {
                $haystack = SearchKeywords::normalize(implode(' ', array_merge(
                    [(string) ($item['name'] ?? ''), (string) ($item['slug'] ?? ''), (string) ($item['kind'] ?? '')],
                    (array) ($item['keywords'] ?? []),
                )));

                foreach ($tokens as $token) {
                    if (! str_contains($haystack, $token)) {
                        return false;
                    }
                }

                return true;
            }));
        }

        return response()->json($items)->header('Cache-Control', 'no-store, max-age=0');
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
        return ProductInputResolver::configuredServers($lookup);
    }

    /**
     * Cek ID / nickname ke provider sebelum pesanan dibuat.
     *
     * Kode game yang dipakai endpoint get-nickname bukan kode layanan
     * (ML14-S14), melainkan kode game milik VIP Reseller yang dipetakan di
     * config('vipayment.nickname'). Karena pemetaan itu per kategori, satu
     * layanan mana pun di kategori ini sudah cukup untuk mendapatkannya.
     */
    /**
     * Validasi nama pelanggan Token PLN via Digiflazz POST /v1/inquiry-pln (gratis).
     * Menyimpan hasil validasi server-side di PlnInquiryCache (TTL 30 menit).
     */
    private function checkPlnCustomer(Request $request): JsonResponse
    {
        $rawTarget = trim((string) $request->input('target', ''));
        $customerNo = \App\Support\PlnInquiryCache::normalize($rawTarget);

        if ($customerNo === '' || strlen($customerNo) < 11 || strlen($customerNo) > 13) {
            return response()->json([
                'found'   => false,
                'message' => 'Nomor meter atau ID pelanggan PLN tidak valid (harus 11–13 digit angka).',
            ]);
        }

        try {
            $resp = app(\App\Services\Digiflazz\DigiflazzClient::class)->inquiryPln($customerNo);
        } catch (Throwable $e) {
            Log::warning('Inquiry PLN Digiflazz gagal', [
                'customer_no_suffix' => substr($customerNo, -4),
                'message'            => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Layanan pengecekan nama PLN sedang tidak tersedia. Silakan coba beberapa saat lagi.',
            ], 422);
        }

        $status = strtolower(trim((string) ($resp['status'] ?? '')));
        $rc = trim((string) ($resp['rc'] ?? ''));
        $name = trim((string) ($resp['name'] ?? ''));

        if ($status !== 'sukses' || ($rc !== '' && $rc !== '00') || $name === '') {
            return response()->json([
                'found'   => false,
                'message' => 'Nomor meter atau ID pelanggan PLN tidak ditemukan. Periksa kembali nomor Anda.',
            ]);
        }

        $record = \App\Support\PlnInquiryCache::put($customerNo, [
            'customer_no'   => (string) ($resp['customer_no'] ?? $customerNo),
            'name'          => $name,
            'meter_no'      => isset($resp['meter_no']) ? (string) $resp['meter_no'] : null,
            'subscriber_id' => isset($resp['subscriber_id']) ? (string) $resp['subscriber_id'] : null,
            'segment_power' => isset($resp['segment_power']) ? (string) $resp['segment_power'] : null,
        ]);

        return response()->json([
            'found'    => true,
            'nickname' => $record['name'],
            'pln'      => [
                'name'          => $record['name'],
                'customer_no'   => $record['customer_no'],
                'meter_no'      => $record['meter_no'],
                'subscriber_id' => $record['subscriber_id'],
                'segment_power' => $record['segment_power'],
            ],
        ]);
    }

    /**
     * Inquiry tagihan PLN Pascabayar via Digiflazz POST /v1/transaction (commands: inq-pasca).
     * Menyimpan hasil validasi & harga server-side di PlnPostpaidInquiryCache (TTL 30 menit, tanggal WIB sama).
     */
    public function inquirePlnPostpaid(Request $request): JsonResponse
    {
        $rawTarget = trim((string) $request->input('target', ''));
        $customerNo = \App\Support\PlnPostpaidInquiryCache::normalize($rawTarget);

        if ($customerNo === '' || !preg_match('/^\d{11,12}$/', $customerNo)) {
            return response()->json([
                'found'   => false,
                'has_bill' => false,
                'message' => 'Nomor meter atau ID pelanggan PLN tidak valid (harus 11–12 digit angka).',
            ]);
        }

        // Gunakan cache server-side jika masih valid agar tidak menembak Digiflazz berulang.
        $cached = \App\Support\PlnPostpaidInquiryCache::get($customerNo);
        if ($cached !== null) {
            return response()->json([
                'found'    => true,
                'has_bill' => true,
                'cached'   => true,
                'bill'     => [
                    'customer_name' => $cached['customer_name'],
                    'customer_no'   => $cached['customer_no'],
                    'period'        => $cached['period'],
                    'segment_power' => $cached['segment_power'],
                    'bill_amount'   => (int) $cached['bill_amount'],
                    'admin_fee'     => (int) $cached['customer_admin'],
                    'total_amount'  => (int) $cached['sell_price'],
                    'inquired_at'   => $cached['inquired_at'],
                    'expires_at'    => $cached['expires_at'],
                ],
            ]);
        }

        $sku = (string) config('digiflazz.pln_postpaid_sku', 'post816850');
        $refId = 'PLNP-' . now('Asia/Jakarta')->format('YmdHis') . '-' . strtoupper(\Illuminate\Support\Str::random(6));

        try {
            $resp = app(\App\Services\Digiflazz\DigiflazzClient::class)->inquiryPostpaid($sku, $customerNo, $refId);
        } catch (Throwable $e) {
            $isTimeout = str_contains(strtolower($e->getMessage()), 'timeout')
                || str_contains(strtolower($e->getMessage()), 'koneksi');

            Log::warning('Inquiry PLN Pascabayar Digiflazz gagal', [
                'customer_no_suffix' => substr($customerNo, -4),
                'timeout'            => $isTimeout,
                'message'            => $e->getMessage(),
            ]);

            return response()->json([
                'found'      => false,
                'has_bill'   => false,
                'error_type' => $isTimeout ? 'timeout' : 'provider_unavailable',
                'message'    => $isTimeout
                    ? 'Koneksi ke layanan PLN sedang lambat (timeout). Silakan coba lagi.'
                    : 'Layanan pengecekan tagihan PLN sedang tidak tersedia. Silakan coba lagi beberapa saat lagi.',
            ], 422);
        }

        $status = strtolower(trim((string) ($resp['status'] ?? '')));
        $rc = trim((string) ($resp['rc'] ?? ''));
        $rawMsg = trim((string) ($resp['message'] ?? ''));
        $lowerMsg = strtolower($rawMsg);

        if ($status !== 'sukses' || ($rc !== '' && $rc !== '00')) {
            $noBill = str_contains($lowerMsg, 'lunas')
                || str_contains($lowerMsg, 'sudah terbayar')
                || str_contains($lowerMsg, 'tidak ada tagihan')
                || str_contains($lowerMsg, 'tagihan belum tersedia')
                || $rc === '01';

            if ($noBill) {
                return response()->json([
                    'found'      => false,
                    'has_bill'   => false,
                    'no_bill'    => true,
                    'error_type' => 'no_bill',
                    'message'    => 'Tidak ada tagihan PLN yang perlu dibayar untuk nomor ini (tagihan sudah lunas atau belum tersedia).',
                ]);
            }

            $isProviderIssue = in_array($rc, ['44', '56', '61', '62', '66', '99'], true)
                || str_contains($lowerMsg, 'deposit')
                || str_contains($lowerMsg, 'saldo')
                || str_contains($lowerMsg, 'cut off')
                || str_contains($lowerMsg, 'gangguan')
                || str_contains($lowerMsg, 'maintenance');

            if ($isProviderIssue) {
                Log::warning('Inquiry PLN Pascabayar terkendala provider', [
                    'customer_no_suffix' => substr($customerNo, -4),
                    'rc'                 => $rc,
                    'status'             => $status,
                    'provider_message'   => $rawMsg,
                ]);

                return response()->json([
                    'found'      => false,
                    'has_bill'   => false,
                    'no_bill'    => false,
                    'error_type' => 'provider_unavailable',
                    'message'    => 'Layanan pengecekan tagihan PLN sedang terkendala di sisi provider. Silakan coba beberapa saat lagi atau hubungi admin.',
                ]);
            }

            return response()->json([
                'found'      => false,
                'has_bill'   => false,
                'no_bill'    => false,
                'error_type' => 'not_found',
                'message'    => 'Nomor meter atau ID pelanggan PLN tidak ditemukan. Periksa kembali nomor Anda.',
            ]);
        }

        $costPrice = (int) ($resp['price'] ?? 0);
        $providerAdmin = (int) ($resp['admin'] ?? 0);
        $providerSelling = (int) ($resp['selling_price'] ?? 0);

        if ($costPrice <= 0) {
            return response()->json([
                'found'    => false,
                'has_bill' => false,
                'no_bill'  => true,
                'message'  => 'Tidak ada tagihan PLN yang perlu dibayar untuk nomor ini.',
            ]);
        }

        // Tagihan pokok = selling_price - admin (jika selling_price tersedia), fallback costPrice - admin.
        $baseTotal = $providerSelling > 0 ? $providerSelling : $costPrice;
        $billAmount = max(0, $baseTotal - $providerAdmin);

        // Hitung harga jual dari modal aktual Digiflazz menggunakan ProgressivePricing production.
        $sellPrice = \App\Support\ProgressivePricing::calculateSellPrice($costPrice, 'pln');
        if ($sellPrice < $costPrice) {
            $sellPrice = $costPrice;
        }
        $margin = $sellPrice - $costPrice;
        $customerAdmin = max(0, $sellPrice - $billAmount);

        $desc = is_array($resp['desc'] ?? null) ? $resp['desc'] : [];
        $tarif = trim((string) ($desc['tarif'] ?? ''));
        $daya = trim((string) ($desc['daya'] ?? ''));
        $segmentPower = trim(implode(' / ', array_filter([$tarif, $daya !== '' ? ($daya . (str_ends_with(strtoupper($daya), 'VA') ? '' : 'VA')) : ''])));

        $periods = [];
        if (is_array($desc['detail'] ?? null)) {
            foreach ($desc['detail'] as $item) {
                $p = trim((string) ($item['periode'] ?? ''));
                if ($p !== '') {
                    $periods[] = $p;
                }
            }
        }
        $period = $periods !== [] ? implode(', ', $periods) : trim((string) ($desc['lembar_tagihan'] ?? '-'));

        $record = \App\Support\PlnPostpaidInquiryCache::put($customerNo, [
            'ref_id'         => (string) ($resp['ref_id'] ?? $refId),
            'buyer_sku_code' => $sku,
            'customer_name'  => trim((string) ($resp['customer_name'] ?? 'Pelanggan PLN')),
            'period'         => $period,
            'segment_power'  => $segmentPower,
            'bill_amount'    => $billAmount,
            'admin_fee'      => $providerAdmin,
            'cost_price'     => $costPrice,
            'sell_price'     => $sellPrice,
            'margin'         => $margin,
            'customer_admin' => $customerAdmin,
        ]);

        return response()->json([
            'found'    => true,
            'has_bill' => true,
            'cached'   => false,
            'bill'     => [
                'customer_name' => $record['customer_name'],
                'customer_no'   => $record['customer_no'],
                'period'        => $record['period'],
                'segment_power' => $record['segment_power'],
                'bill_amount'   => (int) $record['bill_amount'],
                'admin_fee'     => (int) $record['customer_admin'],
                'total_amount'  => (int) $record['sell_price'],
                'inquired_at'   => $record['inquired_at'],
                'expires_at'    => $record['expires_at'],
            ],
        ]);
    }

    public function checkId(Request $request, ServiceCategory $category, \App\Services\VipReseller\VipResellerNicknameService $nicknameService): JsonResponse
    {
        abort_unless($category->is_active, 404);
        abort_if($category->is_blocked_from_sale, 404);

        if ($category->slug === 'pln') {
            return $this->checkPlnCustomer($request);
        }

        // Resolusi layanan menggunakan sellableServices() agar mendukung KEDUA
        // katalog Indonesia (services()) dan katalog internasional / shared Global SKU
        // (mappedServices() — mis. Mobile Legends/Free Fire/PUBG Mobile/Valorant MY/TH/SG/JP).
        $firstService = $this->sellableServices($category)->first();
        $candidate = \App\Services\VipReseller\VipResellerNicknameService::isEnabled()
            ? $firstService?->nicknameLookup()
            : null;
        $lookup = ($candidate !== null && \App\Services\VipReseller\VipResellerNicknameService::isGameActive($candidate['code']))
            ? $candidate
            : null;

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
            $result = $nicknameService->lookup($lookup['code'], $data['target'], $data['zone'] ?? null);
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
            // Sisanya kesalahan nyata: rate-limit 5 detik VIP Reseller, jaringan putus,
            // IP server belum di-whitelist, atau gangguan provider.
            $rawMsg = (string) $e->getMessage();
            $isRateLimit = \App\Services\VipReseller\VipResellerNicknameService::isRateLimitMessage($rawMsg);
            $retryAfter = $isRateLimit
                ? \App\Services\VipReseller\VipResellerNicknameService::extractRetryAfterSeconds($rawMsg)
                : null;

            Log::warning('Cek ID gagal', [
                'category'   => $category->slug,
                'code'       => $lookup['code'],
                'target'     => $data['target'],
                'zone'       => $data['zone'] ?? null,
                'rate_limit' => $isRateLimit,
                'message'    => $rawMsg,
            ]);

            if ($isRateLimit) {
                $wait = $retryAfter ?: 5;

                return response()->json([
                    'retryable'   => true,
                    'retry_after' => $wait,
                    'message'     => "Layanan cek username sedang sibuk. Tunggu {$wait} detik lalu klik Coba Lagi.",
                ], 429);
            }

            return response()->json([
                'retryable' => true,
                'message'   => 'Cek ID sedang tidak dapat dilakukan. Silakan klik Coba Lagi beberapa saat lagi, '
                    . 'atau pastikan ID tujuan sudah benar.',
            ], 422);
        }

        $nicknameService->rememberVerified(
            \App\Services\VipReseller\VipResellerNicknameService::ownerKeyFromRequest($request),
            $lookup['code'],
            $data['target'],
            $data['zone'] ?? null,
            $result['nickname']
        );

        return response()->json([
            'found'    => true,
            'verified' => true,
            'nickname' => $result['nickname'],
            'country'  => $result['country'] ?? null,
            'message'  => $result['country']
                ? "{$result['nickname']} ({$result['country']})"
                : $result['nickname'],
        ]);
    }

    public function product(Request $request, ServiceCategory $category): View|\Illuminate\Http\RedirectResponse
    {
        if (! $category->is_active || $category->is_blocked_from_sale) {
            $redirectSlug = \App\Support\ProductCopy::resolveRedirectTargetSlug($category->slug);
            if ($redirectSlug !== null) {
                return redirect()->route('storefront.product', ['category' => $redirectSlug], 301);
            }
        }

        $services = $this->sellableServices($category);

        return view('store.product', [
            'category' => $category,
            'detail'   => $this->purchasePayload($category, $services),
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
        // Untuk kategori internasional per negara tujuan (country_code terisi != ID),
        // daftar SKU WAJIB dibaca eksklusif dari service_country_mappings dengan kode
        // negara yang cocok dan country_scope=INTL (tanpa fallback ke services()).
        // Kategori Indonesia hanya menampilkan SKU non-INTL agar tidak pernah bocor.
        $countryCode = strtoupper(trim((string) ($category->country_code ?? '')));
        $hasIntlSchema = \App\Models\ServiceCountryMapping::tableExists();

        if ($countryCode === VipService::SCOPE_GLOBAL) {
            $services = $category->services()
                ->listable()
                ->where('vip_services.country_scope', VipService::SCOPE_GLOBAL)
                ->orderBy('sell_price')
                ->get();
        } elseif ($hasIntlSchema && $countryCode !== '' && $countryCode !== VipService::SCOPE_ID) {
            $services = $category->mappedServices()
                ->wherePivot('country_code', $countryCode)
                ->listable()
                ->orderBy('sell_price')
                ->get()
                ->unique('id')
                ->values();
        } else {
            $query = $category->services()->listable();
            if ($hasIntlSchema) {
                $query->where(function ($q) {
                    $q->whereNull('vip_services.country_scope')
                        ->orWhere('vip_services.country_scope', VipService::SCOPE_ID);
                });
            }
            $services = $query->orderBy('sell_price')->get();
        }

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

        $all = ServiceCategory::query()
            ->storefront()
            ->select('service_categories.*')
            ->selectSub($sales, 'sales_count')
            ->selectSub($this->lowestPriceSub(), 'min_price')
            ->with('catalogFilter') // cegah N+1 subtitle (filter_label) di kartu
            ->orderByDesc('sales_count')
            ->orderBy('sort_order')
            ->get();

        // Ada penjualan nyata: urut berdasarkan penjualan (data asli).
        if ($all->contains(fn (ServiceCategory $c) => (int) $c->sales_count > 0)) {
            return $all->take(self::POPULAR_LIMIT)->values();
        }

        // Belum ada data popularitas: JANGAN mengklaim "paling banyak dicari". Pakai kurasi
        // redaksi (config storefront.featured_categories) dan label "Produk Pilihan".
        $featured = array_map('mb_strtolower', (array) config('storefront.featured_categories', []));

        return $all
            ->filter(fn (ServiceCategory $c) => in_array(mb_strtolower($c->name), $featured, true))
            ->sortBy(fn (ServiceCategory $c) => array_search(mb_strtolower($c->name), $featured, true))
            ->take(self::POPULAR_LIMIT)
            ->values();
    }

    /**
     * true bila urutan populer berasal dari penjualan nyata (bukan kurasi).
     *
     * @param  SupportCollection<int, ServiceCategory>  $popular
     */
    protected function popularIsReal(SupportCollection $popular): bool
    {
        return $popular->contains(fn (ServiceCategory $c) => (int) $c->sales_count > 0);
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
     * Bahan notifikasi pembelian di beranda: transaksi nyata yang valid (lihat App\Support\SocialProofFeed).
     * Kosong bila tidak ada, sehingga notifikasi disembunyikan.
     *
     * @return array<int, array{name: string, product: string, item: string, at: string}>
     */
    private function socialProofPool(): array
    {
        return app(SocialProofFeed::class)->items();
    }

    private function lowestPriceSub()
    {
        if (! \App\Models\ServiceCountryMapping::tableExists()) {
            return VipService::query()
                ->selectRaw('MIN(vip_services.sell_price)')
                ->whereColumn('vip_services.service_category_id', 'service_categories.id')
                ->displayable();
        }

        return VipService::query()
            ->selectRaw('MIN(vip_services.sell_price)')
            ->where(function ($q) {
                $q->where(function ($idQ) {
                    $idQ->where(function ($c) {
                        $c->whereNull('service_categories.country_code')
                            ->orWhere('service_categories.country_code', '')
                            ->orWhere('service_categories.country_code', VipService::SCOPE_ID);
                    })
                        ->whereColumn('vip_services.service_category_id', 'service_categories.id')
                        ->where(function ($s) {
                            $s->whereNull('vip_services.country_scope')
                                ->orWhere('vip_services.country_scope', VipService::SCOPE_ID);
                        });
                })->orWhere(function ($globalQ) {
                    $globalQ->where('service_categories.country_code', VipService::SCOPE_GLOBAL)
                        ->whereColumn('vip_services.service_category_id', 'service_categories.id')
                        ->where('vip_services.country_scope', VipService::SCOPE_GLOBAL);
                })->orWhere(function ($intlQ) {
                    $intlQ->whereNotNull('service_categories.country_code')
                        ->where('service_categories.country_code', '!=', '')
                        ->where('service_categories.country_code', '!=', VipService::SCOPE_ID)
                        ->where('service_categories.country_code', '!=', VipService::SCOPE_GLOBAL)
                        ->where('vip_services.country_scope', VipService::SCOPE_INTL)
                        ->whereExists(function ($sub) {
                            $sub->selectRaw('1')
                                ->from('service_country_mappings')
                                ->whereColumn('service_country_mappings.vip_service_id', 'vip_services.id')
                                ->whereColumn('service_country_mappings.service_category_id', 'service_categories.id')
                                ->whereColumn('service_country_mappings.country_code', 'service_categories.country_code')
                                ->where('service_country_mappings.is_active', true);
                        });
                });
            })
            ->displayable();   // harga tampilan; tidak berarti bisa dibeli
    }

    /**
     * Payload yang dibaca purchase-panel.js. Dibangun di server supaya aturan
     * yang menentukan uang — harga jual, batas jumlah, layanan mana yang boleh
     * dipesan — tidak pernah berasal dari klien.
     *
     * @param  Collection<int, VipService> $services
     * @return array<string, mixed>
     */
    protected function purchasePayload(ServiceCategory $category, Collection $services): array
    {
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

        $countryBadge = $category->country_badge;
        $isGlobalCategory = ($countryBadge['code'] ?? '') === VipService::SCOPE_GLOBAL;
        $countryMeta = $countryBadge !== null
            ? ($isGlobalCategory
                ? config('international_catalog.global')
                : config('international_catalog.countries.' . $countryBadge['code']))
            : null;

        // Satu Mata Uang Sistem: IDR.
        // Harga katalog, nominal, promo, harga coret, dan tagihan SELALU IDR (`currency = null`).
        // Khusus produk internasional regional (MY/TH/SG/JP/KR), kirim `checkoutEstimate` informasional bila kurs segar & valid.
        $checkoutEstimate = ($countryBadge !== null && ! $isGlobalCategory)
            ? \App\Support\InternationalCurrency::forCheckoutEstimate($countryBadge['code'])
            : null;

        return array_merge($fields, [
            'slug'              => $category->slug,
            'name'              => $category->display_label,
            'kind'              => $category->kind,
            'kindLabel'         => $category->filter_label,
            'countryCode'       => $countryBadge['code'] ?? null,
            'countryBadge'      => $countryBadge,
            'currency'          => null,
            'checkoutEstimate'  => $checkoutEstimate,
            'regionAlert'       => is_array($countryMeta) ? ($countryMeta['region_alert'] ?? null) : null,
            'paymentDisclaimer' => null,
            'image'             => $category->image_url ?: $category->display_image,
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
            //
            // Cek ID memakai API nickname VIP Reseller untuk game yang aktif di
            // config('vip_reseller.active_games'), mencakup katalog Indonesia dan
            // internasional (MY/TH/SG/JP). Khusus kategori internasional, `requireCheck`
            // tetap false (advisory) agar akun sah luar negeri tetap bisa lanjut checkout
            // bila resolver sementara sibuk, sementara username tetap tampil otomatis.
            'nicknameUrl' => in_array($category->slug, ['pln', 'pln-pascabayar'], true)
                ? route('storefront.check-id', $category->slug)
                : (($lookup !== null && \App\Services\VipReseller\VipResellerNicknameService::isGameActive($lookup['code'])) ? route('storefront.check-id', $category->slug) : null),
            'requireCheck' => in_array($category->slug, ['pln', 'pln-pascabayar'], true)
                ? true
                : ($countryBadge === null && $lookup !== null && \App\Services\VipReseller\VipResellerNicknameService::isGameActive($lookup['code'])),
            'isPlnInquiry' => in_array($category->slug, ['pln', 'pln-pascabayar'], true),
            'plnPostpaid'  => $category->slug === 'pln-pascabayar'
                ? (function () use ($services) {
                    $postpaidSku = (string) config('digiflazz.pln_postpaid_sku', 'post816850');
                    $postpaidService = $services->first(fn (VipService $s) => data_get($s->meta, 'billing_type') === 'postpaid' || $s->code === $postpaidSku);
                    if ($postpaidService === null) {
                        return null;
                    }

                    return [
                        'inquiryUrl'  => route('storefront.pln-postpaid-inquiry'),
                        'serviceId'   => $postpaidService->id,
                        'serviceCode' => $postpaidService->code,
                        'serviceName' => $postpaidService->name,
                    ];
                })()
                : null,

            'quantity'   => $this->quantityRules($category, $services),
            'categories' => $category->slug === 'pln-pascabayar'
                ? []
                : $this->nominalGroups(
                    $category,
                    $category->slug === 'pln'
                        ? $services->reject(fn (VipService $s) => data_get($s->meta, 'billing_type') === 'postpaid' || $s->code === (string) config('digiflazz.pln_postpaid_sku', 'post816850'))->values()
                        : $services
                ),

            'checkoutUrl' => route('storefront.checkout'),
            'quoteUrl' => route('storefront.checkout-quote'),
            'voucherUrl' => route('storefront.voucher-check'),
            'paymentChannels' => PaymentChannelCatalog::forStorefront(),
            // Kode unik yang sudah direservasi oleh server untuk sesi checkout ini
            // sejak halaman pertama kali dibuka (tetap sama saat refresh).
            // Reservasi dibatasi per IP: GET halaman produk tidak terautentikasi, jadi tanpa batas
            // sesi baru berulang bisa menghabiskan seluruh kolam kode unik (1..999).
            'initialUniqueCodes' => \Illuminate\Support\Facades\RateLimiter::attempt(
                'unique-code-page:' . \App\Support\Registration\ClientKey::ip(request()),
                8,
                fn () => app(\App\Services\Payment\CheckoutUniqueCodeReservation::class)
                    ->reserveAllForCheckout(\App\Services\Payment\CheckoutUniqueCodeReservation::ownerIdFromRequest(request(), $customer)),
                1800
            ) ?: [],
            // Batas atas kode unik transfer manual (ditambahkan ke nominal saat pesanan dibuat); hanya untuk ringkasan checkout.
            'manualUniqueCodeMax' => max(1, (int) config('payment.manual_unique_code_max', 999)),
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
        $presetKey = $this->accountPresetKey($category, $services, $lookup);
        $spec = DataTujuanField::spec($presetKey);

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
            'accountGuide' => $this->accountGuideFor($category, $presetKey),
        ];
    }

    /**
     * Panduan dinamis pengisian data akun untuk modal "Panduan" pada halaman
     * detail produk. Mengambil dari config/product_guides.php berdasarkan nama
     * kategori (case-insensitive) atau fallback preset input.
     *
     * @return array{title: string, fields: array<int, string>, example: string, steps: array<int, string>, note: string}
     */
    private function accountGuideFor(ServiceCategory $category, string $presetKey): array
    {
        $byCategory = config('product_guides.by_category', []);
        $key = strtolower(trim((string) $category->name));

        if (isset($byCategory[$key]) && is_array($byCategory[$key])) {
            return $byCategory[$key];
        }

        $fallback = config("product_guides.fallback_by_preset.{$presetKey}");
        if (is_array($fallback)) {
            return $fallback;
        }

        return [
            'title' => 'Panduan Data Akun ' . $category->label,
            'fields' => ['ID / Nomor Tujuan (wajib)'],
            'example' => 'Masukkan ID atau nomor tujuan dengan benar',
            'steps' => [
                'Periksa ID akun atau nomor tujuan Anda terlebih dahulu.',
                'Pastikan data yang dimasukkan tidak mengandung spasi atau kesalahan ketik.',
            ],
            'note' => 'Pastikan data tujuan sudah benar sebelum melanjutkan pembayaran.',
        ];
    }

    /**
     * Kunci preset "Data Tujuan" yang berlaku untuk kategori ini.
     * Aturannya ada di App\Support\ProductInputResolver.
     *
     * @param  Collection<int, VipService>          $services
     * @param  array{code: string, zone: bool}|null $lookup
     */
    private function accountPresetKey(ServiceCategory $category, Collection $services, ?array $lookup): string
    {
        return ProductInputResolver::presetKey($category, $services, $lookup);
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
    private function nominalGroups(ServiceCategory $category, Collection $services): array
    {
        // Untuk kategori GAME yang SKU-nya sudah memiliki klasifikasi region per SKU
        // (meta.region_group = indonesia | global), kelompokkan terlebih dahulu menurut
        // region (INDONESIA lalu GLOBAL), sambil mempertahankan sub-grup jenis/nominal
        // di dalam masing-masing region dan mengecualikan SKU yang belum terverifikasi.
        if (
            $category->kind === VipService::KIND_GAME
            && $services->contains(fn (VipService $s) => \App\Support\GameRegionClassifier::forService($s) !== null)
        ) {
            $repeated = $services->countBy('name')->filter(fn (int $count) => $count > 1);
            $result = [];

            foreach ([\App\Support\GameRegionClassifier::INDONESIA, \App\Support\GameRegionClassifier::GLOBAL] as $regionKey) {
                $regionServices = $services
                    ->filter(fn (VipService $s) => \App\Support\GameRegionClassifier::forService($s) === $regionKey)
                    ->values();

                if ($regionServices->isEmpty()) {
                    continue;
                }

                $regionGroups = $regionServices
                    ->groupBy(fn (VipService $service): string => $this->resolveNominalGroupKey($category, $service))
                    ->map(fn (Collection $items, string $key) => [
                        'regionGroup' => $regionKey,
                        'regionLabel' => \App\Support\GameRegionClassifier::label($regionKey),
                        'label'       => $this->resolveNominalGroupLabel($category, $key),
                        'items'       => $items
                            ->map(fn (VipService $service) => $this->nominalItem(
                                $service,
                                $repeated->has($service->name),
                                ServiceLabel::mentionsDiamond($service->name),
                                ServiceLabel::mlbbPassIcon($category->name, $service->name),
                                ServiceLabel::showsInstantLabel($category),
                                $category->name,
                                $category->kind,
                                $category->country_code
                            ))
                            ->values()
                            ->all(),
                    ])
                    ->filter(fn (array $group) => $group['items'] !== [])
                    ->sortBy(fn ($group, string $key) => $this->nominalGroupSortWeight($key))
                    ->values()
                    ->all();

                foreach ($regionGroups as $rg) {
                    $result[] = $rg;
                }
            }

            return $result;
        }

        // Provider menjual nominal yang sama untuk beberapa region dengan nama
        // yang identik — "55 Diamonds (50 + 5 Bonus)" ada versi MLBR (Brazil),
        // MLPH, MLMY, MLSG, MLGLOBAL, dan hanya kodenya yang membedakan. Nama
        // yang berulang karena itu diberi keterangan kode, bukan dilebur:
        // memilih yang termurah otomatis berarti menjual akun Brazil ke pemain
        // Indonesia dan pesanannya akan ditolak provider.
        $repeated = $services->countBy('name')->filter(fn(int $count) => $count > 1);

        $groups = $services
            ->groupBy(fn(VipService $service): string => $this->resolveNominalGroupKey($category, $service))
            ->map(fn(Collection $items, string $key) => [
                'label' => $this->resolveNominalGroupLabel($category, $key),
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
                        $category->name,
                        $category->kind,
                        $category->country_code
                    ))
                    ->values()
                    ->all(),
            ]);

        // Urutkan grup: produk spesial/pass/membership di atas, reguler/utama
        // di bawah (sortBy stabil di PHP 8+).
        $sorted = $groups
            ->filter(fn(array $group) => $group['items'] !== [])
            ->sortBy(fn($group, string $key) => $this->nominalGroupSortWeight($key))
            ->values()
            ->all();

        return $sorted;
    }

    private function resolveNominalGroupKey(ServiceCategory $category, VipService $service): string
    {
        if (filled($service->nominal_group)) {
            return (string) $service->nominal_group;
        }

        $name = strtolower(trim((string) $service->name));
        $catName = strtolower(trim((string) $category->name));
        $metaType = strtolower(trim((string) data_get($service->meta, 'type', '')));

        if ($category->kind === VipService::KIND_GAME) {
            if (str_contains($name, 'weekly diamond pass') || str_contains($name, 'weekly pass')) {
                return 'weekly-diamond-pass';
            }
            if (str_contains($name, 'weekly card')) {
                return 'special-items';
            }
            if (str_contains($name, 'first top up') || str_contains($name, 'first recharge') || str_contains($name, 'double diamond') || str_contains($name, 'top up pertama')) {
                return 'first-top-up';
            }
            if (str_contains($name, 'weekly elite') || str_contains($name, 'monthly epic')) {
                return 'weekly-monthly-pack';
            }
            if (str_contains($name, 'twilight pass')) {
                return 'weekly-diamond-pass';
            }
            if (str_contains($name, 'starlight')) {
                return 'starlight-member';
            }
            if (str_contains($name, 'welkin moon') || str_contains($name, 'supply pass')) {
                return 'membership-pass';
            }
            if (str_contains($name, 'membership') || $metaType === 'membership') {
                return 'membership';
            }
            if (str_contains($name, 'paket populer')) {
                return 'paket-populer';
            }
            if ($catName === 'fc mobile' && str_contains($name, 'silver')) {
                return 'silver';
            }
            if ($catName === 'stumble guys') {
                if (str_contains($name, 'gems') && str_contains($name, 'token')) {
                    return 'bundle-gems-tokens';
                }
                if (str_contains($name, 'token')) {
                    return 'tokens';
                }
                return 'gems';
            }

            return 'regular-game';
        }

        if ($category->kind === VipService::KIND_PREPAID) {
            if (in_array($catName, ['dana', 'go pay', 'ovo', 'shopee pay', 'linkaja', 'tapcash bni', 'i.saku'], true)) {
                return 'saldo-ewallet';
            }
            if ($catName === 'pln') {
                return 'token-pln';
            }
            if ($catName === 'pertamina gas') {
                return 'token-pertagas';
            }
            if ($catName === 'k-vision dan gol') {
                return 'paket-tv';
            }
            if ($catName === 'vidio') {
                $fType = app(\App\Services\Fulfillment\FulfillmentMapping::class)->resolve($service)->type;
                return in_array($fType, [\App\Enums\FulfillmentResultType::ACCESS, \App\Enums\FulfillmentResultType::CODE], true)
                    ? 'akun-voucher'
                    : 'aktivasi-langsung';
            }
            if ($catName === 'wetv') {
                $fType = app(\App\Services\Fulfillment\FulfillmentMapping::class)->resolve($service)->type;
                return in_array($fType, [\App\Enums\FulfillmentResultType::ACCESS, \App\Enums\FulfillmentResultType::CODE], true)
                    ? 'membership-voucher'
                    : 'aktivasi-langsung';
            }
            if ($catName === 'telegram') {
                return str_contains($name, 'premium') ? 'telegram-premium' : 'telegram-stars';
            }
            if (
                mb_strtolower(trim((string) $service->provider_category)) === 'bundling'
                || (in_array($catName, ['tri', 'axis'], true) && str_contains($name, 'free fire'))
            ) {
                return 'bundling-free-fire';
            }
            if (in_array($catName, [
                'alfamart voucher', 'indomaret', 'google play indonesia',
                'razer gold', 'spotify', 'steam wallet (idr)',
                'unipin voucher',
            ], true)) {
                return 'voucher-digital';
            }

            // Kategori khusus Telpon & SMS: pisahkan sub-grup Paket Telpon, Paket SMS, dan Paket SMS & Telpon
            if (
                mb_strtolower(trim((string) $service->provider_category)) === 'paket sms & telpon'
                || str_contains($catName, 'telpon & sms')
            ) {
                $hasSms = str_contains($name, 'sms') || str_contains($metaType, 'sms');
                $hasTelpon = str_contains($name, 'telepon')
                    || str_contains($name, 'telpon')
                    || str_contains($name, 'nelpon')
                    || str_contains($name, 'bicara')
                    || str_contains($name, 'menit')
                    || str_contains($name, 'mnt')
                    || str_contains($name, 'mabrur')
                    || str_contains($name, 'umroh')
                    || str_contains($name, 'haji')
                    || str_contains($name, 'ibadah')
                    || str_contains($metaType, 'telepon')
                    || str_contains($metaType, 'nelpon')
                    || str_contains($metaType, 'anynet');

                if ($hasSms && $hasTelpon) {
                    return 'paket-sms-telpon';
                }
                if ($hasSms) {
                    return 'paket-sms';
                }

                return 'paket-telpon';
            }

            // Operator seluler (Telkomsel, Indosat, XL, AXIS, Tri, Smartfren, by.U)
            if (str_contains($name, 'telepon') || str_contains($metaType, 'telepon')) {
                return 'paket-telepon';
            }
            if (mb_strtolower(trim((string) $service->provider_category)) === 'masa aktif' || str_contains($name, 'masa aktif')) {
                return 'masa-aktif';
            }
            if (str_contains($name, 'aktivasi voucher') || str_contains($name, 'voucher ')) {
                return 'voucher-data';
            }
            if (str_contains($name, 'paket populer')) {
                return 'paket-populer';
            }
            if (
                preg_match('/\b\d+(?:[.,]\d+)?\s*(?:gb|mb)\b/i', $name) === 1
                || str_contains($name, 'data')
                || str_contains($name, 'unlimited')
                || str_contains($name, 'freedom')
                || str_contains($name, 'xtra combo')
                || str_contains($name, 'yellow')
                || str_contains($name, 'flash')
                || str_contains($name, 'happy')
                || str_contains($metaType, 'aigo')
                || str_contains($metaType, 'freedom')
                || str_contains($metaType, 'xtra combo')
                || str_contains($metaType, 'unlimited')
                || str_contains($metaType, 'flash')
                || str_contains($metaType, 'happy')
                || str_contains($metaType, 'yellow')
            ) {
                return 'paket-data';
            }

            return 'pulsa-reguler';
        }

        return '';
    }

    private function resolveNominalGroupLabel(ServiceCategory $category, string $key): string
    {
        $catName = strtolower(trim((string) $category->name));

        $fixedLabels = [
            'weekly-diamond-pass' => 'Weekly Diamond Pass',
            'special-items'       => 'Special Items',
            'first-top-up'        => 'First Top Up (Double Diamonds) ✨',
            'weekly-monthly-pack' => 'Weekly/Monthly Pack ✨',
            'twilight-pass'       => 'Twilight Pass',
            'starlight-member'    => 'Starlight Member',
            'membership-pass'     => 'Membership & Pass',
            'membership'          => 'Membership',
            'paket-populer'       => 'Paket Populer',
            'silver'              => 'Silver',
            'bundle-gems-tokens'  => 'Bundle Gems & Tokens',
            'tokens'              => 'Tokens',
            'gems'                => 'Gems',
            'saldo-ewallet'       => 'Saldo E-Wallet',
            'token-pln'           => 'Token Listrik PLN',
            'token-pertagas'      => 'Token Pertagas',
            'paket-tv'            => 'Paket TV K-Vision & GOL',
            'voucher-digital'     => 'Kode Voucher',
            'aktivasi-langsung'   => 'Aktivasi Langsung',
            'akun-voucher'        => 'Akun & Voucher',
            'membership-voucher'  => 'Membership & Voucher',
            'telegram-stars'      => 'Telegram Stars',
            'telegram-premium'    => 'Telegram Premium',
            'bundling-free-fire'  => 'Bundling Free Fire',
            'paket-telpon'        => 'Paket Telpon',
            'paket-sms'           => 'Paket SMS',
            'paket-sms-telpon'    => 'Paket SMS & Telpon',
            'paket-telepon'       => 'Paket Telepon & SMS',
            'masa-aktif'          => 'Masa Aktif Kartu',
            'voucher-data'        => 'Voucher Data',
            'paket-data'          => 'Paket Data',
            'pulsa-reguler'       => 'Pulsa Reguler',
        ];

        if (isset($fixedLabels[$key])) {
            return $fixedLabels[$key];
        }

        if ($key === 'regular-game') {
            $currencyByGame = [
                'mobile legends'               => 'Diamond',
                'free fire'                    => 'Diamond',
                'magic chess'                  => 'Diamonds',
                'pubg mobile'                  => 'UC',
                'genshin impact'               => 'Genesis Crystals',
                'honkai star rail'             => 'Oneiric Shard',
                'zenless zone zero'            => 'Monochrome',
                'valorant'                     => 'Valorant Points (VP)',
                'league of legends wild rift'  => 'Wild Cores',
                'call of duty mobile'          => 'CP',
                'arena of valor'               => 'Vouchers',
                'garena'                       => 'Garena Shell',
                'honor of kings'               => 'Tokens',
                'blood strike'                 => 'Gold',
                'delta force'                  => 'Delta Coins',
                'eggy party'                   => 'Eggy Coins',
                'fc mobile'                    => 'FC Points',
                'super sus'                    => 'Goldstar',
            ];

            return $currencyByGame[$catName] ?? 'Pilih Nominal';
        }

        return $key === '' ? 'Pilih Nominal' : Str::headline(str_replace('-', ' ', $key));
    }

    private function nominalGroupSortWeight(string $key): int
    {
        return match ($key) {
            'weekly-diamond-pass' => 10,
            'special-items'       => 10,
            'first-top-up'        => 12,
            'weekly-monthly-pack' => 14,
            'twilight-pass'       => 15,
            'telegram-premium'    => 15,
            'starlight-member'    => 18,
            'membership-pass'     => 20,
            'membership'          => 20,
            'telegram-stars'      => 25,
            'paket-populer'       => 25,
            'bundle-gems-tokens'  => 26,
            'silver'              => 28,
            'tokens'              => 29,
            'pulsa-reguler'       => 30,
            'paket-telpon'        => 30,
            'paket-sms'           => 35,
            'paket-sms-telpon'    => 40,
            'paket-data'          => 40,
            'bundling-free-fire'  => 42,
            'voucher-data'        => 45,
            'paket-telepon'       => 50,
            'masa-aktif'          => 55,
            'regular-game', 'gems' => 90,
            ''                    => 100,
            default               => 35,
        };
    }

    /** @return array<string, mixed> */
    private function nominalItem(VipService $service, bool $ambiguous = false, bool $diamond = false, ?string $passIcon = null, bool $instantAllowed = false, ?string $categoryName = null, ?string $categoryKind = null, ?string $countryCode = null): array
    {
        $notice = $service->accountNotice();
        $min = data_get($service->meta, 'min');
        $max = data_get($service->meta, 'max');

        // Emoji marketing dari provider dibuang dari nama; yang punya makna badge
        // (⚡ 🔥 ⛔ 💧 …) dikirim sebagai HTML <svg> siap tempel. Kolom DB utuh.
        // formatNominalName() juga merapikan pola bonus ("28 Diamonds (25 + 3
        // Bonus)" -> "28 (25+3) Diamonds") — HANYA untuk kartu storefront ini;
        // admin/email/invoice/riwayat tetap pakai ServiceLabel::clean() biasa.
        $outOfStock  = $service->is_out_of_stock;
        $orderLocked = $service->is_order_locked;
        $stockCount  = $service->provider === VipService::PROVIDER_DIGIFLAZZ
            ? ($service->unlimited_stock ? null : ($service->stock !== null ? (int) $service->stock : null))
            : ($service->stock_supported ? $service->stock : null);

        return [
            'id'          => $service->id,
            'name'        => ServiceLabel::formatNominalName($service->name, $categoryName, $categoryKind, $countryCode),
            'badgesHtml'  => ServiceLabel::badgesHtml($service->name),
            'variant'     => $ambiguous ? $service->code : null,
            'isDiamond'   => $diamond,
            'passIcon'    => $passIcon,
            'price'       => $service->sell_price,
            'promoDisplay' => \App\Support\PromotionalDiscountDisplay::forService($service),
            // Jumlah unit yang dicakup `price` (Sosial Media: per 1000 unit).
            'priceUnit'   => $service->quantityUnit(),
            // Keterangan provider yang sudah disaring jadi 1-2 kalimat baku
            // (jam layanan, proses manual, dsb); null bila tak ada yang relevan.
            // Teks mentah provider tidak pernah dikirim ke klien.
            'notice'      => $notice,
            // Pemisahan tegas antara stok habis vs transaksi terkunci (fulfillment OFF):
            // produk tersedia tidak boleh dilabeli "Habis" hanya karena fulfillment belum dibuka.
            'outOfStock'  => $outOfStock,
            'orderLocked' => $orderLocked,
            'status'      => $outOfStock ? 'out_of_stock' : ($orderLocked ? 'order_locked' : 'available'),
            // Alias lama hanya mencerminkan ketersediaan stok (bukan kunci fulfillment).
            'soldOut'     => $outOfStock,
            // Sisa unit untuk produk berstok terbatas (null = unlimited / tidak dilacak).
            'stock'       => $stockCount,
            // Produk habis/terkunci/joki/via-login tidak pernah berlabel "Pengiriman Instan".
            'instant'     => ServiceLabel::instantEligible($instantAllowed, $service),
            // Batas bawah jumlah = yang lebih besar antara meta.min provider dan
            // jumlah yang memenuhi minimum nilai pesanan (vipayment.social_min_order).
            'min'         => $min === null && $service->minQuantityForMinOrder() <= 1
                ? null
                : max((int) $min, $service->minQuantityForMinOrder()),
            'max'         => $max === null ? null : (int) $max,
        ];
    }

    /**
     * @param  array<string, mixed> $spec  hasil DataTujuanField::spec()
     * @return array<int, string>
     */
    private function purchaseSteps(array $spec): array
    {
        return DataTujuanField::steps($spec);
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

    /**
     * Landing page khusus Kemitraan H2H (Host to Host) & Integrasi API ALIGO (/h2h).
     */
    public function h2h(\App\Support\H2hPricelistResolver $resolver): View
    {
        $payload = $resolver->resolve(false);

        $activeGameCodes = (array) config('vip_reseller.active_games', []);
        $nickLiveEnabled = \App\Services\VipReseller\VipResellerNicknameService::isEnabled();
        $plnLiveEnabled = trim((string) config('digiflazz.credentials.' . config('digiflazz.mode', 'development') . '.username', '')) !== ''
            && trim((string) config('digiflazz.credentials.' . config('digiflazz.mode', 'development') . '.api_key', '')) !== '';

        $checkServices = [];
        $activeCats = ServiceCategory::query()
            ->where('is_active', true)
            ->with(['services' => fn ($q) => $q->where('is_active', true)->limit(1)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        foreach ($activeCats as $cat) {
            if ($cat->slug === 'pln') {
                $spec = \App\Support\DataTujuanField::spec('pln');
                $checkServices[] = [
                    'slug'             => $cat->slug,
                    'name'             => 'Token Listrik PLN',
                    'endpoint'         => route('storefront.check-id', $cat->slug),
                    'live'             => $plnLiveEnabled,
                    'target_label'     => $spec['label'] ?? 'Nomor Meter / ID Pelanggan',
                    'target_placeholder' => $spec['placeholder'] ?? 'contoh: 123456789012',
                    'has_zone'         => false,
                    'zone_label'       => null,
                    'zone_placeholder' => null,
                    'zone_options'     => [],
                ];
                continue;
            }

            $firstSvc = $cat->services->first();
            $lookup = $firstSvc?->nicknameLookup();
            if ($lookup !== null && in_array(strtolower($lookup['code']), $activeGameCodes, true)) {
                $inputType = $cat->input_type ?: ($lookup['zone'] ? 'game_id_zone' : 'game_id');
                $spec = \App\Support\DataTujuanField::spec($inputType);
                $serverOpts = is_array($cat->server_options) ? $cat->server_options : [];
                $checkServices[] = [
                    'slug'               => $cat->slug,
                    'name'               => $cat->label ?: $cat->name,
                    'endpoint'           => route('storefront.check-id', $cat->slug),
                    'live'               => $nickLiveEnabled,
                    'target_label'       => $spec['label'] ?? 'User ID',
                    'target_placeholder' => $spec['placeholder'] ?? 'Masukkan User ID',
                    'has_zone'           => (bool) ($lookup['zone'] || $spec['hasZone']),
                    'zone_label'         => $spec['zoneLabel'] ?? 'Zone / Server ID',
                    'zone_placeholder'   => $spec['zonePlaceholder'] ?? 'Masukkan Zone / Server',
                    'zone_options'       => $serverOpts,
                ];
            }
        }

        // Urutkan opsi layanan cek username secara alfabetis A-Z (case-insensitive)
        usort($checkServices, static function (array $a, array $b): int {
            $cmp = strcasecmp(trim((string) $a['name']), trim((string) $b['name']));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcasecmp((string) $a['slug'], (string) $b['slug']);
        });

        return view('store.h2h', [
            'page'          => 'h2h',
            'totalBrands'   => $payload['totalBrands'],
            'totalSkus'     => $payload['totalSkus'],
            'catalogBrands' => $payload['catalogBrands'],
            'regionOptions' => $payload['regionOptions'],
            'groupOptions'  => $payload['groupOptions'],
            'syncSource'    => $payload['source'],
            'fetchedAt'     => $payload['fetchedAt'],
            'apiError'      => $payload['apiError'],
            'checkServices' => $checkServices,
        ]);
    }

    /**
     * Endpoint JSON backend untuk tombol Refresh pada halaman /h2h.
     * Pengunjung publik tidak diizinkan memaksa bypass cache Digiflazz (?refresh=1)
     * untuk mencegah DoS kuota RC 83; seluruh pemanggilan publik tunduk pada cache
     * & cooldown global 5 menit. Tidak pernah mengekspos kredensial atau harga modal.
     */
    public function h2hPricelist(Request $request, \App\Support\H2hPricelistResolver $resolver): JsonResponse
    {
        $payload = $resolver->resolve(false);

        return response()->json([
            'brands'     => $payload['catalogBrands'],
            'regions'    => $payload['regionOptions'],
            'groups'     => $payload['groupOptions'],
            'source'     => $payload['source'],
            'cached'     => $payload['cached'],
            'fetched_at' => $payload['fetchedAt'],
            'api_error'  => $payload['apiError'],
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
