<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CheckAccess
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, $moduleSlug, $permission)
    {
        $user = Auth::user();

        // Mapping permission dari route ke kolom database
        $permissionColumn = [
            'view'   => 'can_view',
            'create' => 'can_create',
            'edit'   => 'can_edit',
            'delete' => 'can_delete',
        ];

        $hasAccess = $user !== null
            && $user->role_id !== null
            && isset($permissionColumn[$permission])
            && DB::table('role_permissions')
                ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
                ->where('role_id', $user->role_id)
                ->where('modules.slug', $moduleSlug)
                ->where($permissionColumn[$permission], 1)
                ->exists();

        if (!$hasAccess) {
            if ($request->ajax()) {
                return response()->json([
                    'error'   => 'Akses Ditolak',
                    'message' => "Anda tidak memiliki izin {$permission} pada modul {$moduleSlug}.",
                ], 403);
            }
            return redirect()->route('dashboard')->with('error', 'Anda tidak memiliki akses ke fitur tersebut.');
        }

        return $next($request);
    }
}
