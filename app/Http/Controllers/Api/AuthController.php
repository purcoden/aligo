<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\CustomerValidation;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'     => 'required|string|max:120',
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/', 'unique:customers,username'],
            'email'    => 'required|email|max:190|unique:customers,email',
            'phone'    => 'required|string|max:24',
            'password' => 'required|string|min:8|confirmed',
        ], CustomerValidation::messages([
            'username.regex'      => 'Username hanya boleh berisi huruf, angka, titik, dan garis bawah.',
            'password.confirmed'  => 'Konfirmasi kata sandi tidak cocok.',
        ]), CustomerValidation::attributes());

        $phone = Customer::normalizePhone($data['phone']);

        if ($phone === null || strlen($phone) < 10) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp tidak valid.']);
        }

        if (Customer::withTrashed()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp sudah terdaftar.']);
        }

        $customer = Customer::create([
            'name'     => $data['name'],
            'username' => $data['username'],
            'email'    => $data['email'],
            'phone'    => $phone,
            'password' => $data['password'],
        ]);

        return response()->json([
            'message' => 'Pendaftaran berhasil.',
            'data'    => $this->payload($customer, $customer->createToken('storefront')->plainTextToken),
        ], 201);
    }

    /** Login menerima username, email, atau nomor WhatsApp pada field yang sama. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login'    => 'required|string|max:190',
            'password' => 'required|string',
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        $key = 'login:' . sha1(mb_strtolower($data['login']) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }

        $customer = Customer::query()
            ->where('username', $data['login'])
            ->orWhere('email', $data['login'])
            ->orWhere('phone', Customer::normalizePhone($data['login']) ?? '-')
            ->first();

        if (!$customer || !Hash::check($data['password'], $customer->password)) {
            RateLimiter::hit($key, 300);

            // Pesan sengaja tidak membedakan akun tidak ada dan sandi salah,
            // supaya tidak bisa dipakai memetakan akun yang terdaftar.
            throw ValidationException::withMessages(['login' => 'Akun atau kata sandi salah.']);
        }

        if (!$customer->is_active) {
            throw ValidationException::withMessages(['login' => 'Akun Anda dinonaktifkan. Hubungi admin.']);
        }

        RateLimiter::clear($key);

        $customer->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        return response()->json([
            'message' => 'Login berhasil.',
            'data'    => $this->payload($customer, $customer->createToken('storefront')->plainTextToken),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        $data = $request->validate([
            'name'     => 'required|string|max:120',
            'email'    => ['required', 'email', 'max:190', Rule::unique('customers', 'email')->ignore($customer->id)],
            'phone'    => 'required|string|max:24',
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/', Rule::unique('customers', 'username')->ignore($customer->id)],
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        $phone = Customer::normalizePhone($data['phone']);

        if (Customer::where('phone', $phone)->whereKeyNot($customer->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp sudah dipakai akun lain.']);
        }

        $customer->update($data + ['phone' => $phone]);

        return response()->json(['message' => 'Profil diperbarui.', 'data' => $this->payload($customer)]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password'         => 'required|string|min:8|confirmed',
        ], CustomerValidation::messages(['password.confirmed' => 'Konfirmasi kata sandi tidak cocok.']), CustomerValidation::attributes());

        /** @var Customer $customer */
        $customer = $request->user();

        if (!Hash::check($data['current_password'], $customer->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini salah.']);
        }

        $customer->update(['password' => $data['password']]);

        // Ganti sandi membatalkan seluruh sesi lain — termasuk perangkat yang
        // mungkin sedang dipakai orang lain.
        $customer->tokens()->delete();

        return response()->json([
            'message' => 'Kata sandi diperbarui.',
            'data'    => ['token' => $customer->createToken('storefront')->plainTextToken],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Anda telah keluar.']);
    }

    /** @return array<string, mixed> */
    private function payload(Customer $customer, ?string $token = null): array
    {
        return array_filter([
            'id'       => $customer->id,
            'name'     => $customer->name,
            'username' => $customer->username,
            'email'    => $customer->email,
            'phone'    => $customer->phone,
            'token'    => $token,
        ], fn($v) => $v !== null);
    }
}
