<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Kain;
use App\Models\Customer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $logsQuery = ActivityLog::with('user');

        if ($user->role->name != 'Administrator') {
            $logsQuery->where('user_id', $user->id);
        }

        $logs = $logsQuery->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();

        return view('dashboard', compact('logs'));
    }
}
