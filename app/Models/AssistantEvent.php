<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Metrik per pesan asisten (tanpa isi percakapan). Lihat migrasi create_assistant_events_table. */
class AssistantEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['outcome', 'intent', 'tools', 'latency_ms', 'provider_status', 'redactions', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
