<?php

namespace App\Observers;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class ActivityObserver
{
    protected function log($model, $action)
    {
        // Log aktivitas hanya milik pengguna panel admin (guard web; tabel users). Guard bawaan bisa saja
        // berisi pelanggan (tabel lain), sehingga user_id menunjuk baris yang salah / melanggar FK.
        if (Auth::guard('web')->check()) {
            $description = $model::$logDescription ?? "User berhasil melakukan $action pada " . class_basename($model);

            ActivityLog::create([
                'user_id'     => Auth::guard('web')->id(),
                'activity'    => strtoupper($action),
                'description' => $description,
                'ip_address'  => Request::ip(),
            ]);

            if (isset($model::$logDescription)) {
                $model::$logDescription = null;
            }
        }
    }

    public function created($model)
    {
        $this->log($model, 'CREATE');
    }

    public function updated($model)
    {
        if ($model->wasChanged()) {
            $this->log($model, 'UPDATE');
        }
    }

    public function deleted($model)
    {
        $this->log($model, 'DELETE');
    }
}
