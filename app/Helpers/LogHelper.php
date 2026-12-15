<?php

namespace App\Helpers;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class LogHelper
{
    /**
     * Simpan log aktivitas ke database
     *
     * @param string
     * @param string
     * @return void
     */
    public static function storeLog($activity, $description)
    {
        ActivityLog::create([
            'user_id'     => Auth::guard('web')->id(),   // hanya pengguna panel admin (FK ke users)
            'activity'    => $activity,
            'description' => $description,
            'ip_address'  => Request::ip(),
        ]);
    }
}