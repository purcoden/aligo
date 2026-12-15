<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Memindahkan bukti transfer LEGACY dari disk 'public' (storage/app/public,
 * terjangkau publik lewat /storage/...) ke disk bukti privat. Aman diulang:
 * berkas yang sudah ada di tujuan tidak ditimpa, dan berkas sumber dihapus
 * HANYA dengan --delete-source setelah salinan terverifikasi (ukuran sama).
 * Path di DB tidak berubah ('payment-proofs/...').
 */
class MigratePaymentProofsCommand extends Command
{
    protected $signature = 'payments:migrate-proofs {--dry-run : Hanya laporkan, jangan menyalin} {--delete-source : Hapus berkas di disk public setelah salinan terverifikasi}';

    protected $description = 'Pindahkan bukti transfer lama dari disk public ke disk bukti privat';

    public function handle(): int
    {
        $dry    = (bool) $this->option('dry-run');
        $delete = (bool) $this->option('delete-source') && !$dry;
        $src    = Storage::disk('public');
        $dst    = Storage::disk(PaymentService::proofDisk());
        $stats  = ['copied' => 0, 'already' => 0, 'missing' => 0, 'mismatch' => 0, 'removed' => 0];

        VipTransaction::query()->whereNotNull('payment_proof_path')->select(['id', 'payment_proof_path'])
            ->chunkById(200, function ($rows) use ($src, $dst, $dry, $delete, &$stats) {
                foreach ($rows as $row) {
                    $path = (string) $row->payment_proof_path;

                    if ($dst->exists($path)) {
                        $stats['already']++;
                    } elseif (!$src->exists($path)) {
                        $stats['missing']++;
                        $this->warn("Sumber tidak ada: #{$row->id} {$path}");

                        continue;
                    } elseif ($dry) {
                        $stats['copied']++;

                        continue;
                    } else {
                        $dst->put($path, $src->get($path));
                        $stats['copied']++;
                    }

                    if (!$dry && $src->exists($path)) {
                        if ($dst->exists($path) && $dst->size($path) === $src->size($path)) {
                            if ($delete) {
                                $src->delete($path);
                                $stats['removed']++;
                            }
                        } else {
                            $stats['mismatch']++;
                            $this->error("Ukuran tidak cocok: #{$row->id} {$path}");
                        }
                    }
                }
            });

        $this->table(array_keys($stats), [array_values($stats)]);
        $this->line($dry ? 'DRY RUN — tidak ada yang berubah.' : 'Selesai.');

        return $stats['mismatch'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
