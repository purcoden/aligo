<?php

namespace App\Http\Controllers;

use App\Models\CatalogSyncRun;
use App\Services\Digiflazz\DigiflazzSyncRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Endpoint sinkron Digiflazz: Pratinjau (dry-run) dan Sync Sekarang.
 * Otorisasi: view = services,view; pratinjau dan sync = services,create (sama dengan tombol sinkron lama).
 */
class DigiflazzSyncController extends Controller
{
    /**
     * Halaman terpisah sudah dihapus: sinkronisasi kini dijalankan dari tombol "Sinkronisasi"
     * di halaman Layanan (Game & Streaming, Prepaid, Sosial Media). Rute dipertahankan agar
     * bookmark lama tidak 404. Riwayat tetap tersimpan di tabel catalog_sync_runs & activity_logs.
     */
    public function index(): RedirectResponse
    {
        return redirect()->route('services.index', 'game');
    }

    public function preview(Request $request, DigiflazzSyncRunner $runner): JsonResponse
    {
        return $this->respond($runner->run(dryRun: true, userId: auth()->id(), fresh: $request->boolean('fresh')), $runner);
    }

    public function run(Request $request, DigiflazzSyncRunner $runner): JsonResponse
    {
        return $this->respond($runner->run(dryRun: false, userId: auth()->id(), fresh: $request->boolean('fresh')), $runner);
    }

    private function respond(CatalogSyncRun $run, DigiflazzSyncRunner $runner): JsonResponse
    {
        $ok = $run->status === 'success';
        $s = (array) $run->summary;

        $message = match (true) {
            $run->status === 'skipped' => (string) $run->error,
            !$ok => (string) $run->error,
            $run->mode === 'dry_run' => "Pratinjau: {$run->created} produk baru, {$run->updated} diperbarui, {$run->failed_rows} gagal. Belum ada yang disimpan.",
            default => "Sinkronisasi selesai: {$run->created} produk baru, {$run->updated} diperbarui, {$run->failed_rows} gagal.",
        };

        return response()->json([
            'ok' => $ok,
            'status' => $run->status,
            'message' => $message,
            'run' => [
                'id' => $run->id,
                'mode' => $run->mode,
                'status' => $run->status,
                'source' => $run->source,
                'finished_at' => optional($run->finished_at)->format('d/m/Y H:i:s'),
                'summary' => $s,
            ],
            'cooldown' => $runner->cooldown(),
        ], $ok || $run->status === 'skipped' ? 200 : 422);
    }
}
