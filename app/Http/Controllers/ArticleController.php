<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\Article;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CRUD "Informasi & Berita" — pengganti config('storefront.news') yang
 * sebelumnya statis. Struktur controller ini sengaja disamakan persis
 * dengan BannerController (pola priority/is_active/image sudah teruji di
 * sana), ditambah field khusus artikel: slug otomatis, isi lengkap, dan SEO.
 */
class ArticleController extends Controller
{
    public const MAX_BODY_WORDS = 2000;

    public function __construct(private readonly ImageUploadService $images) {}

    public function index(Request $request)
    {
        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('articles.index', [
            'spec'    => config('media.article'),
            'ogSpec'  => config('media.article_og'),
            'mimes'   => config('media.mimes'),
        ]);
    }

    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'   => 'nullable|integer',
            'start'  => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:200',
            'q'      => 'nullable|string|max:100',
            'active' => 'nullable|boolean',
        ]);

        $total    = Article::count();
        $query    = Article::filter($params);
        $filtered = (clone $query)->count();

        $rows = $query->ordered()
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(Article $article) => $this->row($article));

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $rows,
        ]);
    }

    public function show(Article $article): JsonResponse
    {
        return response()->json(['data' => $this->row($article, full: true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true), $this->messages());

        $stored = $this->images->store(
            $request->file('image'),
            config('media.article.folder'),
            config('media.article.thumb_width'),
            config('media.article.thumb_folder')
        );

        $ogStored = $request->hasFile('og_image')
            ? $this->images->store($request->file('og_image'), config('media.article_og.folder'))
            : null;

        $article = new Article([
            'title'             => $data['title'],
            'category'          => $data['category'],
            'excerpt'           => $data['excerpt'],
            'body'              => \App\Support\HtmlSanitizer::clean($data['body']),
            'image_path'        => $stored['path'],
            'image_thumb'       => $stored['thumb'],
            'meta_title'        => $data['meta_title'] ?? null,
            'meta_description'  => $data['meta_description'] ?? null,
            'og_image_path'     => $ogStored['path'] ?? null,
            'is_active'         => (bool) $data['is_active'],
            'published_at'      => $data['published_at'] ?? now(),
            'created_by'        => auth()->id(),
        ]);

        $article->placeAt((int) ($data['priority'] ?? (Article::max('priority') + 1)));

        LogHelper::storeLog('Create Article', "Menambah artikel \"{$article->title}\".");

        return response()->json(['message' => 'Artikel berhasil ditambahkan.'], 201);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        $data = $request->validate($this->rules(false), $this->messages());

        if ($request->hasFile('image')) {
            $previous = [$article->image_path, $article->image_thumb];

            $stored = $this->images->store(
                $request->file('image'),
                config('media.article.folder'),
                config('media.article.thumb_width'),
                config('media.article.thumb_folder')
            );

            $article->fill(['image_path' => $stored['path'], 'image_thumb' => $stored['thumb']]);

            $this->images->delete(...$previous);
        }

        if ($request->hasFile('og_image')) {
            $this->images->delete($article->og_image_path);

            $ogStored = $this->images->store($request->file('og_image'), config('media.article_og.folder'));
            $article->fill(['og_image_path' => $ogStored['path']]);
        }

        $article->fill([
            'title'            => $data['title'],
            'category'         => $data['category'],
            'excerpt'          => $data['excerpt'],
            'body'             => \App\Support\HtmlSanitizer::clean($data['body']),
            'meta_title'       => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'is_active'        => (bool) $data['is_active'],
            'published_at'     => $data['published_at'] ?? $article->published_at,
        ])->save();

        $target = (int) ($data['priority'] ?? $article->priority);

        if ($target !== $article->priority) {
            $article->placeAt($target);
        }

        LogHelper::storeLog('Update Article', "Mengubah artikel \"{$article->title}\".");

        return response()->json(['message' => 'Artikel berhasil diperbarui.']);
    }

    public function destroy(Article $article): JsonResponse
    {
        $title = $article->title;
        $files = [$article->image_path, $article->image_thumb, $article->og_image_path];

        $article->delete();
        $this->images->delete(...$files);

        Article::resequence();

        LogHelper::storeLog('Delete Article', "Menghapus artikel \"{$title}\".");

        return response()->json(['message' => 'Artikel berhasil dihapus.']);
    }

    public function toggle(Article $article): JsonResponse
    {
        $article->update(['is_active' => !$article->is_active]);

        return response()->json([
            'message'   => $article->is_active
                ? "Artikel \"{$article->title}\" diaktifkan."
                : "Artikel \"{$article->title}\" dinonaktifkan.",
            'is_active' => $article->is_active,
        ]);
    }

    public function move(Request $request, Article $article): JsonResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        if (!$article->move($direction)) {
            return response()->json([
                'message' => $direction === 'up'
                    ? 'Artikel sudah berada di urutan teratas.'
                    : 'Artikel sudah berada di urutan terbawah.',
            ], 422);
        }

        $priority = $article->fresh()->priority;

        return response()->json([
            'message'  => "Artikel \"{$article->title}\" dipindah ke urutan {$priority}.",
            'priority' => $priority,
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $spec   = config('media.article');
        $ogSpec = config('media.article_og');

        return [
            'title'             => 'required|string|max:180',
            'category'          => 'required|string|max:60',
            'excerpt'           => 'required|string|max:300',
            'body'              => [
                'required',
                'string',
                'max:200000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $plain = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
                    $words = $plain === '' ? 0 : count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: []);
                    if ($words > self::MAX_BODY_WORDS) {
                        $fail("Isi artikel maksimal " . number_format(self::MAX_BODY_WORDS, 0, ',', '.') . " kata (saat ini {$words} kata).");
                    }
                },
            ],
            'meta_title'        => 'nullable|string|max:70',
            'meta_description'  => 'nullable|string|max:160',
            'published_at'      => 'nullable|date',
            'priority'          => 'nullable|integer|min:1|max:9999',
            'is_active'         => 'required|boolean',
            'image'             => [
                $creating ? 'required' : 'nullable',
                'image',
                'mimes:' . implode(',', config('media.mimes')),
                'max:' . $spec['max_kb'],
                "dimensions:width={$spec['width']},height={$spec['height']}",
            ],
            'og_image' => [
                'nullable',
                'image',
                'mimes:' . implode(',', config('media.mimes')),
                'max:' . $ogSpec['max_kb'],
                "dimensions:width={$ogSpec['width']},height={$ogSpec['height']}",
            ],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        $spec   = config('media.article');
        $ogSpec = config('media.article_og');

        return [
            'image.dimensions'    => "Ukuran gambar utama wajib tepat {$spec['width']}px × {$spec['height']}px.",
            'image.max'           => 'Ukuran berkas gambar utama maksimal ' . round($spec['max_kb'] / 1024, 1) . ' MB.',
            'og_image.dimensions' => "Ukuran gambar Open Graph wajib tepat {$ogSpec['width']}px × {$ogSpec['height']}px.",
            'og_image.max'        => 'Ukuran berkas gambar Open Graph maksimal ' . round($ogSpec['max_kb'] / 1024, 1) . ' MB.',
        ];
    }

    /** @return array<string, mixed> */
    private function row(Article $article, bool $full = false): array
    {
        $row = [
            'id'         => $article->id,
            'title'      => $article->title,
            'slug'       => $article->slug,
            'category'   => $article->category,
            'excerpt'    => $article->excerpt,
            'image'      => $article->image_url,
            'thumb'      => $article->thumb_url,
            'og_image'   => $article->og_image_url,
            'priority'   => $article->priority,
            'is_active'  => $article->is_active,
            'published_at' => optional($article->published_at)->format('Y-m-d'),
            'created_at' => optional($article->created_at)->format('d/m/Y H:i'),
        ];

        if ($full) {
            $row['body']              = $article->body;
            $row['meta_title']        = $article->meta_title;
            $row['meta_description']  = $article->meta_description;
            $row['detail_url']        = route('storefront.articles.show', $article->slug);
        }

        return $row;
    }
}
