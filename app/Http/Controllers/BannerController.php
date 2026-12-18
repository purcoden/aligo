<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\Banner;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BannerController extends Controller
{
    public function __construct(private readonly ImageUploadService $images) {}

    public function index(Request $request)
    {
        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('banners.index', [
            'spec'  => config('media.banner'),
            'mimes' => config('media.mimes'),
        ]);
    }

    /**
     * Urutan tabel dikunci ke kolom priority — kalau kolom lain bisa
     * di-sort, tombol naik/turun jadi tidak punya makna yang jelas.
     */
    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'   => 'nullable|integer',
            'start'  => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:200',
            'q'      => 'nullable|string|max:100',
            'active' => 'nullable|boolean',
        ]);

        $total    = Banner::count();
        $query    = Banner::filter($params);
        $filtered = (clone $query)->count();

        $rows = $query->ordered()
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(Banner $banner) => $this->row($banner));

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $rows,
        ]);
    }

    public function show(Banner $banner): JsonResponse
    {
        return response()->json(['data' => $this->row($banner)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true), $this->messages());

        $stored = $this->images->store(
            $request->file('image'),
            config('media.banner.folder'),
            config('media.banner.thumb_width'),
            config('media.banner.thumb_folder')
        );

        $banner = new Banner([
            'title'       => $data['title'],
            'link'        => $data['link'] ?? null,
            'image_path'  => $stored['path'],
            'image_thumb' => $stored['thumb'],
            'is_active'   => (bool) $data['is_active'],
            'created_by'  => auth()->id(),
        ]);

        $banner->placeAt((int) ($data['priority'] ?? (Banner::max('priority') + 1)));

        LogHelper::storeLog('Create Banner', "Menambah banner \"{$banner->title}\" pada prioritas {$banner->priority}.");

        return response()->json(['message' => 'Banner berhasil ditambahkan.'], 201);
    }

    public function update(Request $request, Banner $banner): JsonResponse
    {
        $data = $request->validate($this->rules(false), $this->messages());

        if ($request->hasFile('image')) {
            $previous = [$banner->image_path, $banner->image_thumb];

            $stored = $this->images->store(
                $request->file('image'),
                config('media.banner.folder'),
                config('media.banner.thumb_width'),
                config('media.banner.thumb_folder')
            );

            $banner->fill(['image_path' => $stored['path'], 'image_thumb' => $stored['thumb']]);

            $this->images->delete(...$previous);
        }

        $banner->fill([
            'title'     => $data['title'],
            'link'      => $data['link'] ?? null,
            'is_active' => (bool) $data['is_active'],
        ])->save();

        $target = (int) ($data['priority'] ?? $banner->priority);

        if ($target !== $banner->priority) {
            $banner->placeAt($target);
        }

        LogHelper::storeLog('Update Banner', "Mengubah banner \"{$banner->title}\".");

        return response()->json(['message' => 'Banner berhasil diperbarui.']);
    }

    public function destroy(Banner $banner): JsonResponse
    {
        $title = $banner->title;
        $files = [$banner->image_path, $banner->image_thumb];

        $banner->delete();
        $this->images->delete(...$files);

        Banner::resequence();

        LogHelper::storeLog('Delete Banner', "Menghapus banner \"{$title}\".");

        return response()->json(['message' => 'Banner berhasil dihapus.']);
    }

    public function toggle(Banner $banner): JsonResponse
    {
        $banner->update(['is_active' => !$banner->is_active]);

        return response()->json([
            'message'   => $banner->is_active
                ? "Banner \"{$banner->title}\" diaktifkan."
                : "Banner \"{$banner->title}\" dinonaktifkan.",
            'is_active' => $banner->is_active,
        ]);
    }

    public function move(Request $request, Banner $banner): JsonResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        if (!$banner->move($direction)) {
            return response()->json([
                'message' => $direction === 'up'
                    ? 'Banner sudah berada di urutan teratas.'
                    : 'Banner sudah berada di urutan terbawah.',
            ], 422);
        }

        $priority = $banner->fresh()->priority;

        return response()->json([
            'message'  => "Banner \"{$banner->title}\" dipindah ke urutan {$priority}.",
            'priority' => $priority,
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $spec = config('media.banner');

        return [
            'title'     => 'required|string|max:150',
            'link'      => 'nullable|url:http,https|max:2048',
            'priority'  => 'nullable|integer|min:1|max:9999',
            'is_active' => 'required|boolean',
            'image'     => [
                $creating ? 'required' : 'nullable',
                'image',
                'mimes:' . implode(',', config('media.mimes')),
                'max:' . $spec['max_kb'],
                "dimensions:width={$spec['width']},height={$spec['height']}",
            ],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        $spec = config('media.banner');

        return [
            'image.dimensions' => "Ukuran gambar banner wajib tepat {$spec['width']}px × {$spec['height']}px.",
            'image.max'        => 'Ukuran berkas maksimal ' . round($spec['max_kb'] / 1024, 1) . ' MB.',
            'link.url'         => 'Link harus berupa URL lengkap, contoh: https://aligo.id/promo.',
        ];
    }

    /** @return array<string, mixed> */
    private function row(Banner $banner): array
    {
        return [
            'id'        => $banner->id,
            'title'     => $banner->title,
            'link'      => $banner->link,
            'image'     => $banner->image_url,
            'thumb'     => $banner->thumb_url,
            'priority'  => $banner->priority,
            'is_active' => $banner->is_active,
            'created_at' => optional($banner->created_at)->format('d/m/Y H:i'),
        ];
    }
}
