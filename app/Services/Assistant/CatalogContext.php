<?php

namespace App\Services\Assistant;

use App\Models\FlashSaleItem;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\FlashSale\FlashSalePricing;
use App\Support\DataTujuanField;
use App\Support\ProductInputResolver;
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

    /** Kata basa-basi/satuan yang lazim ada pada pertanyaan tetapi bukan bagian nama produk (hanya untuk catatan pencarian). */
    private const FILLER = [
        'bang', 'bro', 'gan', 'sis', 'mas', 'mbak', 'kak', 'min', 'admin', 'dong', 'donk', 'nih', 'sih', 'deh', 'tolong', 'tlg', 'plis', 'pls', 'mohon', 'minta',
        'brp', 'brapa', 'berapa', 'gmn', 'gmna', 'kpn', 'dmn', 'udh', 'sdh', 'blm', 'bgt', 'yg', 'utk', 'dgn', 'tp', 'trs', 'jg', 'krn', 'sm',
        'info', 'cek', 'lihat', 'tanya', 'nanya', 'mau', 'pengen', 'ingin', 'butuh', 'berapaan', 'gimana', 'bagaimana', 'cara',
        'beli', 'order', 'pesan', 'topup', 'harga', 'nominal', 'paket', 'promo', 'termurah', 'murah', 'terbaru', 'diamond',
        'diamonds', 'coin', 'poin', 'point', 'gem', 'crystal', 'token', 'weekly', 'pass', 'bonus', 'ada', 'aja', 'saja', 'dulu',
        'yaa', 'banget', 'sekarang', 'hari', 'tadi', 'kemarin', 'besok', 'untuk', 'buat', 'lagi', 'cuma', 'hanya', 'enggak',
        'nggak', 'ngga', 'tidak', 'bukan', 'kalo', 'kalau', 'apa', 'apakah', 'yang', 'dan', 'atau', 'dengan', 'game', 'voucher',
        'pulsa', 'produk', 'tersedia', 'stok', 'daftar', 'list', 'semua', 'seluruh', 'data', 'wajib', 'isi', 'diisi',
    ];

    /** Singkatan/nama pendek/variasi tulis populer => nama lengkap, supaya pengguna tak perlu menyebut nama produk utuh. */
    private const SHORTHAND = [
        'ml' => 'mobile legends', 'mlbb' => 'mobile legends', 'mobilelegends' => 'mobile legends', 'mobilelegend' => 'mobile legends',
        'ff' => 'free fire', 'freefire' => 'free fire',
        'pubgm' => 'pubg mobile',
        'gi' => 'genshin impact',
        'hsr' => 'honkai star rail', 'hok' => 'honor of kings',
        'cod' => 'call of duty mobile', 'codm' => 'call of duty mobile',
        'valo' => 'valorant', 'tsel' => 'telkomsel', 'isat' => 'indosat',
        'listrik' => 'pln',
    ];

    public function __construct(private readonly FlashSalePricing $pricing)
    {
    }

    /**
     * Konteks tetap untuk prompt: hanya Flash Sale aktif (data dinamis, bukan hasil tebakan maksud).
     * Daftar produk dan rincian nominal/harga TIDAK ditempel di sini; model mengambilnya lewat tool
     * list_catalog / lookup_product sesuai maksud pengguna.
     *
     * @return string teks konteks siap ditempel ke prompt
     */
    public function build(?string $ipHash = null): string
    {
        $flash = $this->flashLines($ipHash, (int) config('assistant.catalog.flash_items'));

        return implode("\n", [
            'FLASH SALE AKTIF SAAT INI:',
            $flash === [] ? '(tidak ada Flash Sale aktif)' : implode("\n", $flash),
            '',
            'Daftar produk dan rincian nominal/harga produk diambil lewat alat (list_catalog, lookup_product), bukan dari bagian ini.',
        ]);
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

    /**
     * @param array<int, string> $hints kata pada permintaan di luar nama produk (mis. "pulsa", "10000", "86") untuk
     *                                  memilih nominal yang dimaksud dari produk dengan ratusan nominal
     */
    private function categoryBlock(ServiceCategory $category, ?string $ipHash, int $limit, array $hints = []): string
    {
        $all = $category->services()->listable()
            ->orderByRaw("CASE WHEN status = 'available' THEN 0 ELSE 1 END")
            ->orderBy('sell_price')
            ->limit(3000)
            ->get();

        // Tanpa pemilihan, hanya nominal termurah yang tampil; padahal pelanggan bisa menanyakan nominal lain
        // (mis. pulsa 10.000 pada produk dengan ratusan paket data). Nominal yang cocok dengan permintaan didahulukan.
        $services = $all->take($limit);
        $header   = '';
        if ($hints !== [] && $all->count() > 0) {
            $scored = $all->map(fn(VipService $s) => ['s' => $s, 'score' => $this->hintScore($s, $hints)]);
            $best   = (int) $scored->max('score');
            if ($best > 0) {
                $picked   = $scored->filter(fn($r) => $r['score'] === $best)->pluck('s')->values();
                $services = $picked->take($limit);
                $header   = ' - menampilkan ' . $services->count() . ' nominal yang cocok dengan permintaan' . ($picked->count() > $limit ? ' (dari ' . $picked->count() . ')' : '');
            }
        }
        if ($header === '' && $all->count() > $limit) {
            $header = ' - contoh ' . $limit . ' dari ' . $all->count() . ' nominal (termurah dulu); jangan tampilkan semuanya, arahkan ke halaman produk untuk daftar lengkap';
        }

        $flash = $this->pricing->itemsFor($services, $ipHash);

        // Status nyata dari data aktif: berapa nominal tersedia vs habis/gangguan, dan tautan daftar lengkap.
        $total     = $all->count();
        $available = $all->filter(fn(VipService $s) => !$s->is_sold_out)->count();
        $status    = $total === 0
            ? 'tidak ada nominal aktif'
            : ($available === 0
                ? "SEMUA {$total} nominal sedang kosong/gangguan (tidak bisa dipesan sekarang)"
                : "{$available} dari {$total} nominal tersedia" . ($available < $total ? ', sisanya stok habis/gangguan' : ''));
        $page      = route('storefront.product', ['category' => $category->slug]);

        $rows = $services->map(function (VipService $service) use ($flash) {
            $name = ServiceLabel::formatNominalName($service->name);

            if ($service->is_sold_out) {
                return "- {$name} | STOK HABIS (tidak bisa dipesan sekarang)";
            }

            $normal = $this->rp($service->sellPriceFor(1));
            $unit   = $service->quantityUnit() > 1 ? ' per ' . number_format($service->quantityUnit(), 0, ',', '.') . ' unit' : '';
            $promo  = $flash->get($service->id);

            return $promo !== null
                ? "- {$name} | harga normal {$normal}{$unit} | harga Flash Sale {$this->rp($promo->promo_price)}"
                : "- {$name} | {$normal}{$unit}";
        });

        return 'Produk: ' . ($category->label ?: $category->name) . " ({$category->filter_label}){$header}\n"
            . 'Status: ' . $status . '. Halaman produk (daftar lengkap): ' . $page . "\n"
            . $rows->implode("\n");
    }

    /** Berapa kata/angka permintaan yang ada pada nama, kategori, atau tipe nominal ini. */
    private function hintScore(VipService $service, array $hints): int
    {
        $hay = mb_strtolower(trim($service->name . ' ' . $service->category . ' ' . (string) data_get($service->meta, 'type', '') . ' ' . (string) ($service->nominal_group ?? '')));
        $hay = preg_replace('/(?<=\d)[.](?=\d{3}\b)/', '', $hay) ?? $hay;                     // 10.000 -> 10000
        $hay = preg_replace_callback('/(?<![\d.])(\d{1,3})\s?(?:k|rb|ribu)\b/u', fn($m) => $m[0] . ' ' . ((int) $m[1] * 1000), $hay) ?? $hay;   // 10K -> 10K 10000
        $tokens = preg_split('/[^a-z0-9]+/u', $hay, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $score = 0;
        foreach ($hints as $h) {
            if (ctype_digit($h)) {
                $score += in_array($h, $tokens, true) ? 2 : 0;
            } else {
                foreach ($tokens as $t) {
                    if ($t === $h || (strlen($h) >= 4 && (str_starts_with($t, $h) || str_starts_with($h, $t) && strlen($t) >= 4))) {
                        $score++;
                        break;
                    }
                }
            }
        }

        return $score;
    }

    /**
     * Kata permintaan yang bukan bagian nama produk dan bukan basa-basi: dipakai memilih nominal. "10k"/"10rb"
     * menjadi 10000.
     *
     * @param  array<int, int> $categoryIds
     * @return array<int, string>
     */
    private function nominalHints(string $query, array $categoryWords): array
    {
        $ignore = array_merge(self::FILLER, self::STOPWORDS, ['harga', 'berapa', 'brp', 'ada', 'apa', 'yang', 'aligo', 'beli', 'cek', 'info', 'nominal', 'produk', 'sekarang', 'tersedia', 'stok', 'ya', 'nih', 'dong', 'kak', 'bang', 'min']);
        $ignore = array_diff($ignore, ['pulsa', 'diamond', 'diamonds', 'poin', 'point', 'coin', 'token', 'weekly', 'pass', 'paket', 'data', 'gem', 'crystal']);

        $text = preg_replace('/(?<=\d)[.](?=\d{3}\b)/', '', mb_strtolower($query)) ?? $query;
        $text = preg_replace_callback('/(?<![\d.])(\d{1,3})\s?(?:k|rb|ribu)\b/u', fn($m) => (string) ((int) $m[1] * 1000), $text) ?? $text;

        $out = [];
        foreach ($this->words($text) as $w) {
            if (in_array($w, $categoryWords, true) || in_array($w, $ignore, true)) {
                continue;
            }
            if (ctype_digit($w) || strlen($w) >= 3) {
                $out[] = $w;
            }
        }

        return array_slice(array_values(array_unique($out)), 0, 6);
    }

    /**
     * Cari produk berdasarkan nama yang diberikan model, dan nilai SEBERAPA PERSIS kecocokannya.
     *
     *  - persis : nama produk utuh (kata per kata) ada pada permintaan. Bila ada beberapa yang persis dan satu namanya
     *             memuat nama lain ("Mobile Legends" di dalam "Mobile Legends Adventure"), yang lebih panjang menang;
     *             kandidat lain yang kecocokannya sudah dijelaskan oleh yang persis dibuang.
     *  - mirip  : hanya sebagian kata/singkatan yang cocok. TIDAK boleh dianggap sama dengan produk yang diminta.
     *
     * $note berisi catatan untuk model bila hasilnya tidak sepenuhnya pasti (mirip saja, ada kata permintaan yang tidak
     * ada pada nama produk, atau beberapa kandidat sama kuat). null = cocok jelas. Catatan hanya berupa fakta pencarian;
     * model diperintahkan menjelaskan perbedaan dan meminta konfirmasi sebelum menyebut harga/data.
     *
     * @return array{categories: Collection<int, ServiceCategory>, note: string|null}
     */
    private function resolve(string $text, int $limit): array
    {
        $none  = ['categories' => collect(), 'note' => null];
        $index = $this->index();
        if ($index === [] || $text === '') {
            return $none;
        }

        $text       = $this->expandShorthand($text);
        $tokens     = $this->tokens($text);
        $meaningful = array_values(array_filter($tokens, fn($t) => strlen($t) >= 3 && !ctype_digit($t) && !in_array($t, self::FILLER, true)));
        $phrase     = ' ' . implode(' ', $this->words($text)) . ' ';

        $rows = [];
        foreach ($index as $row) {
            $words = $row['words'] ?? explode(' ', $row['norm']);   // indeks lama di cache belum punya 'words'
            $exact = $row['norm'] !== '' && str_contains($phrase, ' ' . $row['norm'] . ' ');
            $hit   = $exact ? 3 : 0;
            $alias = false;
            foreach ($tokens as $token) {
                if (in_array($token, $row['tokens'], true)) {
                    $hit++;
                } elseif ($row['alias'] !== '' && $token === $row['alias']) {
                    $hit++;
                    $alias = true;
                }
            }
            if ($hit > 0) {
                $rows[] = ['id' => $row['id'], 'norm' => $row['norm'], 'words' => $words, 'exact' => $exact, 'alias' => $alias, 'hit' => $hit];
            }
        }
        if ($rows === []) {
            return $none;
        }

        usort($rows, fn($x, $y) => [$y['hit'], strlen($y['norm'])] <=> [$x['hit'], strlen($x['norm'])]);

        $exact = array_values(array_filter($rows, fn($r) => $r['exact']));
        // Nama persis yang termuat di nama persis lain yang lebih panjang tidak berdiri sendiri.
        $exact = array_values(array_filter($exact, function ($r) use ($exact) {
            foreach ($exact as $other) {
                if ($other['id'] !== $r['id'] && str_contains(' ' . $other['norm'] . ' ', ' ' . $r['norm'] . ' ')) {
                    return false;
                }
            }

            return true;
        }));

        $chosen = [];
        $note   = null;

        if ($exact !== []) {
            $exactIds = array_column($exact, 'id');
            $covered  = [];
            foreach ($exact as $r) {
                $covered = array_merge($covered, $r['words']);
            }
            // Kandidat lain dipertahankan hanya bila ia mencocokkan kata yang BELUM dijelaskan oleh nama persis.
            $others = array_values(array_filter($rows, fn($r) => !in_array($r['id'], $exactIds, true)
                && array_diff(array_intersect($meaningful, $r['words']), $covered) !== []));
            $chosen = array_merge($exact, $others);

            $explained = $covered;
            foreach ($others as $r) {
                $explained = array_merge($explained, $r['words']);
            }
            $unmatched = array_values(array_diff($meaningful, $explained));

            $parts = [];
            if ($others !== []) {
                $parts[] = 'Produk berikut hanya MIRIP namanya, bukan nama persis yang diminta: ' . implode('; ', $this->labels(array_column($others, 'id'))) . '.';
            }
            if ($unmatched !== []) {
                $parts[] = 'Kata "' . implode('", "', $unmatched) . '" pada permintaan tidak ada pada nama produk yang ditemukan (' . implode('; ', $this->labels($exactIds)) . '); bisa jadi pelanggan memaksudkan varian atau produk lain.';
            }
            $note = $parts === [] ? null : implode(' ', $parts);
        } else {
            $chosen = $rows;
            $top    = $rows[0];
            // Satu kandidat yang menjelaskan SEMUA kata permintaan (lewat kata nama, atau singkatan) dianggap jelas.
            $topCovered = $top['alias'] || array_diff($meaningful, $top['words']) === [];
            $ambiguous  = count($rows) > 1 && $rows[1]['hit'] === $top['hit'];
            if (!$topCovered || $ambiguous) {
                $note = 'Nama yang dicari TIDAK persis sama dengan satu produk di katalog; yang paling mendekati: '
                    . implode('; ', $this->labels(array_column(array_slice($rows, 0, $limit), 'id'))) . '.'
                    . ($ambiguous ? ' Ada beberapa kandidat yang sama kuat.' : '');
            }
        }

        if ($note !== null) {
            $note = 'CATATAN PENCARIAN: ' . $note . ' JANGAN menganggap produk-produk ini identik dengan yang diminta: jelaskan perbedaannya kepada pelanggan dan minta konfirmasi produk mana yang dimaksud sebelum menyebut harga atau data pemesanan.';
        }

        $ids        = array_slice(array_column($chosen, 'id'), 0, $limit);
        $categories = ServiceCategory::query()->storefront()->whereIn('service_categories.id', $ids)->get()->keyBy('id');

        return [
            'categories' => collect($ids)->map(fn($id) => $categories->get($id))->filter()->values(),
            'note'       => $note,
        ];
    }

    /**
     * @param  array<int, int>    $ids
     * @return array<int, string>
     */
    private function labels(array $ids): array
    {
        $names = ServiceCategory::query()->whereIn('id', $ids)->get(['id', 'name', 'label'])->keyBy('id');

        return array_values(array_filter(array_map(fn($id) => ($c = $names->get($id)) ? ($c->label ?: $c->name) : null, $ids)));
    }

    /** Sidik jari murni-baca dari tabel katalog (dua agregat ringan); berubah bila produk/nominal diubah admin atau sync. */
    private function fingerprint(): string
    {
        $cat = ServiceCategory::query()->toBase()->selectRaw('count(*) as c, max(updated_at) as m, sum(is_active) as a')->first();
        $svc = VipService::query()->toBase()->selectRaw('count(*) as c, max(updated_at) as m, sum(is_active) as a')->first();

        return md5(json_encode([$cat, $svc]) ?: '');
    }

    /** @return array<int, array{id:int, norm:string, tokens:array<int,string>, alias:string}> */
    private function index(): array
    {
        // Kunci memuat sidik jari katalog (jumlah + perubahan terakhir kategori dan layanan): produk baru yang
        // diaktifkan admin, atau yang dinonaktifkan/diganti nama, langsung dikenali tanpa menunggu TTL.
        return Cache::remember('assistant.catalog-index.' . $this->fingerprint(), (int) config('assistant.catalog.index_ttl'), function () {
            return ServiceCategory::query()
                ->storefront()
                ->get(['service_categories.id', 'service_categories.name', 'service_categories.label'])
                ->map(function (ServiceCategory $c) {
                    $words = $this->words($c->label ?: $c->name);

                    return [
                        'id'     => (int) $c->id,
                        'norm'   => implode(' ', $words),
                        'words'  => $words,
                        'tokens' => array_values(array_filter($words, fn($w) => strlen($w) >= 3 && !in_array($w, self::STOPWORDS, true))),
                        // Singkatan huruf awal ("Mobile Legends" -> "ml"), hanya untuk 2+ kata.
                        'alias'  => count($words) >= 2 ? implode('', array_map(fn($w) => $w[0], $words)) : '',
                    ];
                })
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
        ['categories' => $matched, 'note' => $note] = $this->resolve($query, (int) config('assistant.catalog.matched'));
        if ($matched->isEmpty()) {
            return 'Produk tidak ditemukan di katalog aktif ALIGO.';
        }

        $expanded = $this->expandShorthand($query);

        return ($note !== null ? $note . "

" : '') . $matched->map(function (ServiceCategory $c) use ($ipHash, $expanded) {
            $hints = $this->nominalHints($expanded, $this->words($c->label ?: $c->name));

            return $this->categoryBlock($c, $ipHash, (int) config('assistant.catalog.nominals'), $hints);
        })->implode("

");
    }

    /**
     * Data yang WAJIB diisi pelanggan saat memesan produk yang namanya disebut ($query), untuk tool
     * `order_requirements`. Bentuk isian (User ID, Zone/Server ID, email, nomor, link, dst.) memakai aturan yang
     * SAMA dengan halaman produk dan checkout: ProductInputResolver + DataTujuanField (preset resmi di
     * config('vipayment.account_fields')). Tidak ada tebakan: bila jenis isian belum dipetakan, dikatakan terus terang.
     */
    public function requirements(string $query): string
    {
        ['categories' => $matched, 'note' => $note] = $this->resolve($query, (int) config('assistant.catalog.matched'));
        if ($matched->isEmpty()) {
            return 'Produk tidak ditemukan di katalog aktif ALIGO.';
        }

        return ($note !== null ? $note . "\n\n" : '') . $matched->map(fn(ServiceCategory $c) => $this->requirementsBlock($c))->implode("\n\n");
    }

    private function requirementsBlock(ServiceCategory $category): string
    {
        $name     = $category->label ?: $category->name;
        $services = $category->services()->listable()->limit(500)->get();

        if ($services->isEmpty()) {
            return "PERSYARATAN PEMESANAN {$name}: tidak ada nominal aktif saat ini, jadi data pemesanan tidak dapat dipastikan. Jangan menebak; arahkan ke halaman produk atau WhatsApp CS.";
        }

        $lookup  = $services->first()->nicknameLookup();
        $spec    = DataTujuanField::spec(ProductInputResolver::presetKey($category, $services, $lookup));
        $choices = $spec['zoneDropdown'] ? ($category->server_choices ?: ProductInputResolver::configuredServers($lookup)) : [];
        $notice  = $services->first()->accountNotice();
        $first   = $services->first();

        $lines = ["PERSYARATAN PEMESANAN {$name} ({$category->filter_label}) - data resmi sistem, jangan menambah kolom lain:"];

        if ($spec['noTarget']) {
            $lines[] = '- Data tujuan: TIDAK perlu diisi. ' . $this->plain((string) $spec['hint']);
        } else {
            $lines[] = '- ' . $this->plain((string) $spec['label']) . ' (wajib). Petunjuk resmi: ' . $this->plain((string) $spec['hint']);
        }

        if ($spec['hasZone']) {
            $kind = match (true) {
                $choices !== []             => 'pilih dari daftar: ' . implode(', ', array_slice(array_column($choices, 'label'), 0, 15)) . (count($choices) > 15 ? ', dan lainnya' : ''),
                (bool) $spec['zoneNumeric'] => 'isi dengan angka',
                default                     => 'ketik persis seperti tertera di dalam game/aplikasi',
            };
            $lines[] = '- ' . $this->plain((string) $spec['zoneLabel']) . ($spec['zoneRequired'] ? ' (wajib)' : ' (kolom tambahan di halaman produk)') . ': ' . $kind . '.';
        }

        if ($spec['key'] === DataTujuanField::FALLBACK_KEY) {
            $lines[] = '- Format data tujuan produk ini belum dipetakan secara spesifik. Jangan menebak: arahkan pelanggan membaca keterangan di halaman produk atau bertanya ke WhatsApp CS.';
        }

        $lines[] = '- Email dan nomor WhatsApp aktif: wajib bagi pelanggan tanpa akun (pelanggan yang login terisi dari akun).';

        if ($lookup !== null) {
            $lines[] = '- Cek ID otomatis tersedia: daftar nominal baru muncul setelah ID' . ($lookup['zone'] ? ' dan Server' : '') . ' terverifikasi.';
        }
        if ((bool) config("vipayment.storefront.{$category->kind}.quantity")) {
            $unit    = $first->quantityUnit();
            $lines[] = '- Jumlah bisa diatur pelanggan; harga berlaku per ' . number_format($unit, 0, ',', '.') . ' unit.';
        }
        if ($notice !== null) {
            $lines[] = '- Catatan resmi produk: ' . $this->plain($notice);
        }

        $lines[] = 'Langkah memesan: ' . implode('; ', array_map(fn(string $s, int $i) => ($i + 1) . ') ' . $s, DataTujuanField::steps($spec), array_keys(DataTujuanField::steps($spec)))) . '.';
        $lines[] = '- Periksa ulang data sebelum membayar: pesanan yang sudah diproses tidak bisa dibatalkan.';

        return implode("\n", $lines);
    }

    /** Teks dari konfigurasi/admin dijadikan satu baris polos dan dipotong. */
    private function plain(string $text): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? ''), 400, '');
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

    /** Ganti singkatan utuh (per kata) dengan nama lengkapnya; kata lain tidak diubah. */
    private function expandShorthand(string $text): string
    {
        $out = [];
        foreach ($this->words($text) as $w) {
            $out[] = self::SHORTHAND[$w] ?? $w;
        }

        return implode(' ', $out);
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
