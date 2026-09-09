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
            'banners'    => Banner::where('is_active', true)->orderBy('priority')->get(),
            'popular'    => $this->popularCategories(),
            'quickLinks' => $this->quickLinks(),
            'tabs'       => $this->catalogTabs(),
            'perPage'    => self::CATALOG_PAGE_SIZE,
            'articles'   => Article::published()->ordered()->limit(self::HOME_ARTICLES_LIMIT)->get(),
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
                    'kind'  => $category->kind_label,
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
     * Satu tab per kind, urutannya mengikuti config('vipayment.storefront').
     * Kind tanpa kategori yang bisa dijual tidak menghasilkan tab kosong.
     *
     * @return array<string, array{label: string, categories: Collection}>
     */
    private function catalogTabs(): array
    {
        $tabs = [];

        foreach (config('vipayment.storefront') as $kind => $meta) {
            $categories = ServiceCategory::query()
                ->storefront()
                ->kind($kind)
                ->select('service_categories.*')
                ->selectSub($this->lowestPriceSub(), 'min_price')
                ->ordered()
                ->get();

            if ($categories->isEmpty()) {
                continue;
            }

            $tabs[$kind] = [
                'label'      => $meta['label'],
                'categories' => $categories,
            ];
        }

        return $tabs;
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
        $meta = config("vipayment.storefront.{$category->kind}");
        $customer = auth('customer')->user();

        // Kolom `server` pada vip_services adalah indeks server milik VIP
        // Reseller (nilainya 1..54 untuk Mobile Legends), BUKAN server tempat
        // pemain bermain. Karena itu ia tidak pernah ditampilkan ke pelanggan.
        //
        // Yang benar-benar perlu diisi pemain adalah zone/server ID akun, dan
        // game mana saja yang mewajibkannya ditentukan config('vipayment.nickname')
        // — sumber yang sama dengan yang dipakai endpoint cek ID provider.
        $lookup = $services->first()?->nicknameLookup();

        return [
            'slug'       => $category->slug,
            'name'       => $category->label,
            'kind'       => $category->kind,
            'kindLabel'  => $category->kind_label,
            'image'      => $category->display_image,

            'idLabel'       => $meta['target_label'],
            'idPlaceholder' => $meta['target_placeholder'],
            'idTooltip'     => $meta['target_hint'],

            // Kolom Server hanya muncul untuk game yang provider memang
            // mewajibkannya. Bentuknya dropdown bila daftar pilihannya ada,
            // selain itu kolom teks bebas — dan teks memang yang benar untuk
            // Mobile Legends, yang zone-nya nomor unik milik tiap akun.
            //
            // Daftar per kategori (kolom server_options, diisi admin) menang
            // atas daftar di config: config butuh deploy untuk diubah,
            // sedangkan katalog provider berubah kapan saja.
            'zoneLabel'   => $lookup !== null && $lookup['zone'] ? 'Server' : null,
            'zoneOptions' => $lookup !== null && $lookup['zone']
                ? ($category->server_choices ?: $this->configuredServers($lookup))
                : [],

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
                'steps' => $this->purchaseSteps($category),
            ],
        ];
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
            'note'       => Str::limit(ServiceLabel::clean(implode(' ', $service->note_lines)), 300) ?: null,
            'min'        => $min === null ? null : (int) $min,
            'max'        => $max === null ? null : (int) $max,
        ];
    }

    /** @return array<int, string> */
    private function purchaseSteps(ServiceCategory $category): array
    {
        $target = strtolower(config("vipayment.storefront.{$category->kind}.target_label"));

        return array_values(array_filter([
            'Masukkan ' . $target,
            $category->kind === VipService::KIND_GAME ? 'Isi Server bila diminta, ID dicek otomatis' : null,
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
}
