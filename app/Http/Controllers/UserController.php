<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use App\Helpers\LogHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use RealRashid\SweetAlert\Facades\Alert;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $users = User::with('role')
            ->when($search, function ($query) use ($search) {
                $query->where('name', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%")
                    ->orWhere('phone', 'like', "%$search%");
            })
            ->latest()
            ->get();

        $roles = Role::all();
        return view('users.index', compact('users', 'roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'phone'    => 'nullable|string|unique:users,phone|max:15',
            'role_id'  => ['required', 'integer', Rule::exists('roles', 'id')],
            'password' => 'required|min:8|confirmed'
        ], [
            'password.confirmed' => 'Konfirmasi password tidak cocok.'
        ]);

        if ($denied = $this->denyRoleAssignment((int) $request->role_id)) {
            return $denied;
        }

        try {
            $user = User::create([
                'name'     => $request->name,
                'email'    => $request->email,
                'phone'    => $request->phone,
                'role_id'  => $request->role_id,
                'password' => Hash::make($request->password),
            ]);

            // Catat Log
            LogHelper::storeLog('Create User', "Menambah user baru: {$user->name} ({$user->email})");

            return back()->with('success', 'User berhasil ditambahkan.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'User gagal disimpan. Periksa kembali data yang diisi lalu coba lagi.');
        }
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name'  => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'phone' => 'nullable|string|max:15',
            'role_id'  => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);

        if ($denied = $this->denyAdministratorTarget($user)) {
            return $denied;
        }

        // Tidak boleh mengubah role akun sendiri (mencegah eskalasi diri sendiri).
        if ($user->id === auth()->id() && (int) $request->role_id !== (int) $user->role_id) {
            return back()->with('error', 'Anda tidak dapat mengubah role akun Anda sendiri.');
        }

        if ((int) $request->role_id !== (int) $user->role_id
            && ($denied = $this->denyRoleAssignment((int) $request->role_id))) {
            return $denied;
        }

        try {
            $data = $request->only('name', 'email', 'phone', 'role_id');

            if ($request->filled('password')) {
                $request->validate([
                    'password' => 'min:8|confirmed'
                ], [
                    'password.confirmed' => 'Konfirmasi password baru tidak cocok.'
                ]);
                $data['password'] = Hash::make($request->password);
            }

            $oldEmail = $user->email;

            $user->update($data);

            // Token reset yang masih beredar tidak boleh lolos setelah email/sandi berubah.
            \App\Support\Auth\ResetTokens::forgetAdmin($oldEmail);
            \App\Support\Auth\ResetTokens::forgetAdmin($user->email);

            // Catat Log
            LogHelper::storeLog('Update User', "Memperbarui data user: {$user->name} ({$user->email})");

            return back()->with('success', 'Data user berhasil diperbarui.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Perubahan data user gagal disimpan. Coba lagi beberapa saat lagi.');
        }
    }

    /**
     * Hanya Administrator yang boleh memberikan role Administrator. Tanpa ini,
     * pemegang izin users:create/edit bisa mengangkat dirinya atau orang lain
     * menjadi Administrator.
     */
    private function denyRoleAssignment(int $roleId)
    {
        $target = Role::find($roleId);
        $actor  = auth()->user();

        if ($target?->isAdministrator() && !$actor?->isAdministrator()) {
            return back()->with('error', 'Hanya Administrator yang dapat memberikan role Administrator.');
        }

        // Role yang izinnya melebihi milik pelaku = eskalasi hak akses.
        if (!$actor?->canManageRole($target)) {
            return back()->with('error', 'Anda tidak dapat memberikan role dengan hak akses yang lebih besar dari hak akses Anda sendiri.');
        }

        return null;
    }

    /**
     * Akun ber-role Administrator hanya boleh diubah/dihapus oleh Administrator.
     * Tanpa ini, pemegang users:edit bisa mengganti password Administrator
     * lalu masuk sebagai dia (pengambilalihan akun).
     */
    private function denyAdministratorTarget(User $target)
    {
        $actor = auth()->user();

        if ($target->role?->isAdministrator() && !$actor?->isAdministrator()) {
            return back()->with('error', 'Hanya Administrator yang dapat mengubah atau menghapus akun Administrator.');
        }

        // Ubah data / reset password akun ber-role lebih kuat sama dengan
        // mengambil alih akun itu.
        if (!$actor?->canManageRole($target->role)) {
            return back()->with('error', 'Anda tidak dapat mengelola akun dengan hak akses yang lebih besar dari hak akses Anda sendiri.');
        }

        return null;
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            Alert::error('Gagal', 'Anda tidak dapat menghapus akun Anda sendiri.');

            return back();
        }

        if ($this->denyAdministratorTarget($user)) {
            Alert::error('Gagal', 'Hanya Administrator yang dapat menghapus akun Administrator.');

            return back();
        }

        try {
            $userName = $user->name;
            $userEmail = $user->email;

            $user->delete();
            \App\Support\Auth\ResetTokens::forgetAdmin($userEmail);

            // Catat Log
            LogHelper::storeLog('Delete User', "Menghapus user permanen: {$userName} ({$userEmail})");

            Alert::success('Terhapus', 'User berhasil dihapus!');
            return back();
        } catch (\Exception $e) {
            Alert::error('Gagal', 'User tidak dapat dihapus.');
            return back();
        }
    }
}
