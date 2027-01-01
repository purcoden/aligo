<?php

namespace App\Services;

use App\Jobs\OptimizeImageJob;
use App\Services\ImageOptimization\ImageOptimizer;
use App\Support\DevSimulator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Penyimpan gambar berukuran tetap (banner, ikon kategori, artikel).
 *
 * Berkas asli disimpan apa adanya (ukuran sudah dikunci validasi `dimensions:`),
 * thumbnail selalu di-encode ke WebP bila GD mendukung — lebih kecil dari
 * JPG/PNG dengan transparansi tetap terjaga.
 *
 * Nama berkas UUID dan tidak pernah ditimpa, jadi aman diberi Cache-Control
 * immutable 1 tahun di R2/Cloudflare.
 */
class ImageUploadService
{
    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';
    private const WEBP_QUALITY = 80;

    public function __construct(private readonly ?ImageOptimizer $optimizer = null)
    {
    }

    /**
     * @return array{path: string, thumb: string|null}
     */
    public function store(
        UploadedFile $file,
        string $folder,
        ?int $thumbWidth = null,
        ?string $thumbFolder = null,
        ?string $disk = null
    ): array {
        $folder      = trim($folder, '/');
        $thumbFolder = $thumbFolder !== null ? trim($thumbFolder, '/') : "{$folder}/thumb";
        $name        = Str::uuid()->toString();
        $disk        = $this->resolveDisk($disk);

        // Untuk unggahan artikel (gambar utama & OG), otomatis konversi ke WebP terkompresi
        // tanpa metadata (EXIF/IPTC/XMP dihapus oleh GD) dan tanpa pembesaran paksa.
        $isArticleFolder = str_starts_with($folder, 'articles/');
        $optimizedBinary = $isArticleFolder ? $this->encodeArticleWebp($file) : null;

        if ($optimizedBinary !== null) {
            $path = "{$folder}/{$name}.webp";
            Storage::disk($disk)->put($path, $optimizedBinary, [
                'visibility'   => 'public',
                'ContentType'  => 'image/webp',
                'CacheControl' => self::CACHE_CONTROL,
            ]);
        } else {
            $path = $file->storeAs($folder, "{$name}.{$this->extension($file)}", [
                'disk'         => $disk,
                'CacheControl' => self::CACHE_CONTROL,
            ]);

            // Derivatif WebP dibuat SEKALI di sini (bukan tiap request). Gagal => berkas asli tetap dipakai.
            $this->optimizeOriginal($disk, $path, $folder);
        }

        $thumb = $thumbWidth
            ? $this->makeThumb($optimizedBinary ?? (string) file_get_contents($file->getRealPath()), "{$thumbFolder}/{$name}", $thumbWidth, $disk)
            : null;

        return ['path' => $path, 'thumb' => $thumb];
    }

    /**
     * Normalisasi & kompresi otomatis gambar artikel ke WebP (quality 82, max 1280px, tanpa upscale,
     * metadata dihapus otomatis oleh GD). Return null jika GD/WebP tidak tersedia agar fallback aman.
     */
    private function encodeArticleWebp(UploadedFile $file): ?string
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            return null;
        }

        $raw = @file_get_contents($file->getRealPath());
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $image = @imagecreatefromstring($raw);
        if (!$image) {
            return null;
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $maxSide = 1280;
        if ($w > $maxSide || $h > $maxSide) {
            $ratio = min($maxSide / $w, $maxSide / $h);
            $tw = max(1, (int) round($w * $ratio));
            $th = max(1, (int) round($h * $ratio));
        } else {
            $tw = $w;
            $th = $h;
        }

        $canvas = imagecreatetruecolor($tw, $th);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($image);

        ob_start();
        imagewebp($canvas, null, 82);
        $output = ob_get_clean();
        imagedestroy($canvas);

        return is_string($output) && $output !== '' ? $output : null;
    }

    /**
     * Buat thumbnail dari isi biner gambar. $target tanpa ekstensi — ekstensi
     * ditentukan format hasil (webp, atau format asli bila GD tanpa WebP).
     * Gagal membuat thumbnail tidak boleh membatalkan unggahan: return null.
     */
    public function makeThumb(string $binary, string $target, int $width, ?string $disk = null): ?string
    {
        if ($binary === '' || !extension_loaded('gd')) {
            return null;
        }

        $info  = @getimagesizefromstring($binary);
        $image = $info ? @imagecreatefromstring($binary) : false;

        if (!$image) {
            return null;
        }

        $sourceWidth  = imagesx($image);
        $sourceHeight = imagesy($image);
        $thumbWidth   = min($width, $sourceWidth);
        $thumbHeight  = max(1, (int) round($sourceHeight * ($thumbWidth / $sourceWidth)));

        $canvas = imagecreatetruecolor($thumbWidth, $thumbHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $sourceWidth, $sourceHeight);
        imagedestroy($image);

        [$extension, $encode] = match (true) {
            function_exists('imagewebp')  => ['webp', fn() => imagewebp($canvas, null, self::WEBP_QUALITY)],
            $info[2] === IMAGETYPE_PNG    => ['png', fn() => imagepng($canvas, null, 6)],
            default                       => ['jpg', fn() => imagejpeg($canvas, null, 82)],
        };

        ob_start();
        $encode();
        $output = ob_get_clean();
        imagedestroy($canvas);

        if (!$output) {
            return null;
        }

        $path = "{$target}.{$extension}";

        Storage::disk($this->resolveDisk($disk))->put($path, $output, ['CacheControl' => self::CACHE_CONTROL]);

        return $path;
    }

    /**
     * Disk aset publik default = config('media.disk') (bawaan 'public': storage/app/public di VPS).
     * Disk lama 'r2_public' tanpa bucket (R2 tidak dipakai) dialihkan ke disk media agar tidak error.
     */
    private function resolveDisk(?string $disk): string
    {
        $default = (string) config('media.disk', 'public');

        if ($disk === null || $disk === '') {
            return $default;
        }

        if ($disk === 'r2_public' && blank(config('filesystems.disks.r2_public.bucket'))) {
            return $default;
        }

        return $disk;
    }

    /**
     * Optimasi tidak boleh memperlambat atau menggagalkan unggahan. Default: job antrean setelah
     * original tersimpan (frontend memakai original sampai derivatif 'ready'). Apa pun yang gagal
     * di sini (termasuk dispatch) hanya dicatat; original tetap valid dan backfill bisa menyusul.
     */
    private function optimizeOriginal(string $disk, string $path, string $folder = ''): void
    {
        try {
            // Varian responsif (mis. banner 1280w) menurut folder original; kosong untuk folder lain.
            $variants = array_values(array_map('intval', (array) (config('media.optimize.variant_folders', [])[trim($folder, '/')] ?? [])));
            $mode      = (string) config('media.optimize.mode', 'queue');
            $optimizer = $this->optimizer ?? app(ImageOptimizer::class);

            if ($mode === 'off' || !config('media.optimize.enabled', true) || $disk === config('payment.proof_disk') || $optimizer->isExcluded($path)) {
                return;
            }

            if ($mode === 'inline') {
                $optimizer->optimize($disk, $path);
                foreach ($variants as $width) {
                    $optimizer->optimizeVariant($disk, $path, $width);
                }

                return;
            }

            // Dispatch EKSPLISIT di dalam try (bukan OptimizeImageJob::dispatch(): PendingDispatch baru
            // mengirim di destruktor, di luar try/catch ini, sehingga error antrean bisa lolos).
            // Driver sync menjalankan job saat dispatch: tunda sampai respons terkirim agar Admin tidak menunggu.
            config('queue.default') === 'sync'
                ? Bus::dispatchAfterResponse(new OptimizeImageJob($disk, $path, $variants))
                : Bus::dispatch(new OptimizeImageJob($disk, $path, $variants));
        } catch (Throwable $e) {
            Log::warning('ImageUploadService: optimasi dilewati (' . $e::class . ').', ['path' => $path]);
        }
    }

    public function delete(?string ...$paths): void
    {
        $this->deleteFromDisk($this->resolveDisk(null), ...$paths);
    }

    public function deleteFromDisk(string $disk, ?string ...$paths): void
    {
        $storage   = Storage::disk($disk);
        $optimizer = $this->optimizer ?? app(ImageOptimizer::class);

        foreach (array_filter($paths) as $path) {
            // Gambar asli dihapus oleh Admin => derivatif + catatannya ikut dibersihkan
            // (bucket privat/bukti transfer tidak pernah punya derivatif).
            if ($disk !== config('payment.proof_disk')) {
                $optimizer->forget($disk, $path);
            }

            if ($storage->exists($path)) {
                $storage->delete($path);
            }
        }
    }

    private function extension(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'jpg';
    }
}
