<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\ActivityLog; // Import Model Log
use App\Services\Security\TurnstileVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RealRashid\SweetAlert\Facades\Alert; // Import SweetAlert

class AuthenticatedSessionController extends Controller
{
    /**
     * Menampilkan halaman login.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Menangani proses login.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        app(TurnstileVerifier::class)->verify($request, 'admin_login', 'email');

        $request->authenticate();
        $request->session()->regenerate();

        // Hapus baris Alert::success(...) milik RealRashid
        // Catat Log Activity tetap ada...
        ActivityLog::create([
            'user_id' => Auth::id(),
            'activity' => 'LOGIN',
            'description' => 'User berhasil masuk ke sistem.',
            'ip_address' => $request->ip(),
        ]);

        // Tambahkan ->with('success', ...) di sini
        return redirect()->intended(route('dashboard', absolute: false))
            ->with('success', 'Selamat datang kembali, ' . Auth::user()->name);
    }

    /**
     * Menangani proses logout.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Catat Log sebelum logout (Opsional)
        ActivityLog::create([
            'user_id' => Auth::id(),
            'activity' => 'LOGOUT',
            'description' => 'User keluar dari sistem.',
            'ip_address' => $request->ip(),
        ]);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Tampilkan SweetAlert Logout (Jika diinginkan)
        Alert::info('Logout Berhasil', 'Sampai jumpa lagi!');

        return redirect('/');
    }
}
