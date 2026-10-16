<?php

namespace App\Console\Commands;

use App\Models\AssistantEvent;
use Illuminate\Console\Command;

/** Hapus metrik asisten yang melewati masa simpan (assistant.metrics.retention_days). */
class AssistantPruneEventsCommand extends Command
{
    protected $signature = 'assistant:prune-events {--days= : Timpa masa simpan (hari)}';

    protected $description = 'Hapus metrik asisten ALIGO yang sudah melewati masa simpan.';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('assistant.metrics.retention_days', 30)));
        $n    = AssistantEvent::query()->where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Metrik asisten dihapus: {$n} baris (lebih lama dari {$days} hari).");

        return self::SUCCESS;
    }
}
