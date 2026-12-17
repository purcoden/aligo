<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Module;
use App\Models\RolePermission;
use App\Helpers\LogHelper; // Import Helper
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    public function index()
    {
        Module::syncFromRoutes();
        $roles = Role::withCount('users')->get();
        $modules = Module::all();
        return view('roles.index', compact('roles', 'modules'));
    }

    /**
     * Penjaga eskalasi hak akses. Pengenal super-admin adalah NAMA role, jadi
     * nama itu dikunci: tidak boleh dipakai role lain, tidak boleh diubah,
     * dan role Administrator hanya boleh disentuh oleh Administrator.
     * Non-Administrator juga hanya boleh mengubah/menghapus role yang
     * izinnya subset dari izinnya sendiri.
     */
    private function denyRoleChange(?Role $role, ?string $newName = null)
    {
        $actor = auth()->user();

        if ($newName !== null && Role::isAdministratorName($newName) && !($role?->isAdministrator())) {
            return back()->with('error', 'Nama "Administrator" dicadangkan dan tidak dapat dipakai role lain.');
        }

        if ($role?->isAdministrator()) {
            if (!$actor?->isAdministrator()) {
                return back()->with('error', 'Hanya Administrator yang dapat mengubah role Administrator.');
            }

            if ($newName !== null && !Role::isAdministratorName($newName)) {
                return back()->with('error', 'Role Administrator tidak dapat diganti namanya.');
            }
        }

        if ($role !== null && !$actor?->canManageRole($role)) {
            return back()->with('error', 'Anda tidak dapat mengelola role dengan hak akses yang lebih besar dari hak akses Anda sendiri.');
        }

        return null;
    }

    public function store(Request $request)
    {
        try {
            $request->validate(['name' => 'required|unique:roles,name']);

            if ($denied = $this->denyRoleChange(null, (string) $request->name)) {
                return $denied;
            }

            DB::transaction(function () use ($request) {
                $role = Role::create(['name' => $request->name]);
                $this->syncPermissions($role, $request->permissions);

                // Catat Log di dalam transaksi
                LogHelper::storeLog('Create Role', "Membuat role baru: {$role->name} beserta hak aksesnya");
            });

            return back()->with('success', 'Role dan hak akses berhasil dibuat.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Role gagal disimpan. Periksa kembali data yang diisi lalu coba lagi.');
        }
    }

    public function update(Request $request, $id)
    {
        $role = Role::findOrFail($id);
        $oldName = $role->name;
        
        $request->validate(['name' => 'required|unique:roles,name,' . $id]);

        if ($denied = $this->denyRoleChange($role, (string) $request->name)) {
            return $denied;
        }

        try {
            DB::transaction(function () use ($request, $role, $oldName) {
                $role->update(['name' => $request->name]);
                RolePermission::where('role_id', $role->id)->delete();
                $this->syncPermissions($role, $request->permissions);

                // Catat Log
                LogHelper::storeLog('Update Role', "Memperbarui role: {$oldName} menjadi {$role->name} (Hak akses diperbarui)");
            });

            return back()->with('success', 'Role berhasil diperbarui.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Perubahan role gagal disimpan. Coba lagi beberapa saat lagi.');
        }
    }

    public function destroy($id)
    {
        try {
            $role = Role::findOrFail($id);
            $roleName = $role->name; // Variabel ini ada di luar closure

            if ($role->isAdministrator()) {
                return back()->with('error', 'Role Administrator tidak dapat dihapus.');
            }

            if ($denied = $this->denyRoleChange($role)) {
                return $denied;
            }

            if ($role->users()->exists()) {
                return back()->with('error', 'Role masih dipakai oleh user. Pindahkan user ke role lain terlebih dahulu.');
            }

            // Tambahkan $roleName ke dalam array use()
            DB::transaction(function () use ($role, $roleName) {
                RolePermission::where('role_id', $role->id)->delete();
                $role->delete();

                // Sekarang $roleName sudah bisa diakses di sini
                LogHelper::storeLog('Delete Role', "Menghapus role: {$roleName}");
            });

            return back()->with('success', 'Role berhasil dihapus.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Role gagal dihapus. Coba lagi beberapa saat lagi.');
        }
    }

    public function bulkDestroy(Request $request)
    {
        try {
            $ids = array_filter(array_map('intval', explode(',', (string) $request->ids)));

            if (Role::whereIn('id', $ids)->whereHas('users')->exists()) {
                return back()->with('error', 'Sebagian role masih dipakai oleh user. Pindahkan user ke role lain terlebih dahulu.');
            }

            $roles = Role::whereIn('id', $ids)->get();

            foreach ($roles as $candidate) {
                if ($candidate->isAdministrator()) {
                    return back()->with('error', 'Role Administrator tidak dapat dihapus.');
                }

                if ($denied = $this->denyRoleChange($candidate)) {
                    return $denied;
                }
            }
            $roleNames = $roles->pluck('name')->implode(', ');
            $count = $roles->count();

            DB::transaction(function () use ($ids, $roleNames, $count) {
                RolePermission::whereIn('role_id', $ids)->delete();
                Role::whereIn('id', $ids)->delete();

                // Catat Log
                LogHelper::storeLog('Bulk Delete Role', "Menghapus {$count} role: ({$roleNames})");
            });

            return back()->with('success', $count . ' role berhasil dihapus.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Sebagian atau seluruh role gagal dihapus. Coba lagi beberapa saat lagi.');
        }
    }

    public function editJson($id)
    {
        $role  = Role::findOrFail($id);
        $actor = auth()->user();

        if (!$actor?->canManageRole($role)) {
            return response()->json([
                'error'   => 'Akses Ditolak',
                'message' => 'Anda tidak dapat mengelola role dengan hak akses yang lebih besar dari hak akses Anda sendiri.',
            ], 403);
        }

        return response()->json([
            'role' => $role,
            'permissions' => RolePermission::where('role_id', $role->id)->get()
        ]);
    }

    private function syncPermissions($role, $permissions)
    {
        $actor   = auth()->user();
        $isAdmin = (bool) $actor?->isAdministrator();

        if ($permissions) {
            foreach ($permissions as $modId => $acts) {
                $module = Module::find($modId);
                if ($module === null) {
                    continue;
                }

                // Non-Administrator hanya boleh memberi izin yang dia sendiri
                // punya — mencegah eskalasi lewat modul Roles.
                if (!$isAdmin) {
                    $slug = $module->slug;
                    $acts = array_filter(
                        (array) $acts,
                        fn($v, $act) => $slug !== null
                            && in_array($act, ['view', 'create', 'edit', 'delete'], true)
                            && $actor->hasAccess($slug, $act),
                        ARRAY_FILTER_USE_BOTH
                    );
                }

                RolePermission::create([
                    'role_id' => $role->id,
                    'module_id' => $module->id,
                    'can_view' => isset($acts['view']),
                    'can_create' => isset($acts['create']),
                    'can_edit' => isset($acts['edit']),
                    'can_delete' => isset($acts['delete']),
                ]);
            }
        }
    }
}