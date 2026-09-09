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
            'role_id'  => 'required',
            'password' => 'required|min:8|confirmed'
        ], [
            'password.confirmed' => 'Konfirmasi password tidak cocok.'
        ]);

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
            'role_id'  => 'required',
        ]);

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

            $user->update($data);

            // Catat Log
            LogHelper::storeLog('Update User', "Memperbarui data user: {$user->name} ({$user->email})");

            return back()->with('success', 'Data user berhasil diperbarui.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Perubahan data user gagal disimpan. Coba lagi beberapa saat lagi.');
        }
    }

    public function destroy(User $user)
    {
        try {
            $userName = $user->name;
            $userEmail = $user->email;

            $user->delete();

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
