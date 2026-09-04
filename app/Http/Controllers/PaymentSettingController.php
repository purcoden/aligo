<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\PaymentSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Satu halaman edit (bukan CRUD banyak baris) untuk biaya layanan tiap
 * grup kanal pembayaran — lihat App\Models\PaymentSetting untuk kenapa
 * VA & cstore (Alfamart/Indomaret) berbagi satu pasang kolom.
 */
class PaymentSettingController extends Controller
{
    public function edit(): View
    {
        return view('payment-settings.edit', [
            'setting' => PaymentSetting::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'va_cstore_min_amount' => 'required|integer|min:0|max:100000000',
            'va_cstore_fee'        => 'required|integer|min:0|max:1000000',

            'qris_fee_type'   => ['required', Rule::in(['flat', 'percent'])],
            'qris_fee_value'  => 'required|numeric|min:0|max:100000',
            'qris_min_amount' => 'required|integer|min:0|max:100000000',

            'ewallet_fee_type'   => ['required', Rule::in(['flat', 'percent'])],
            'ewallet_fee_value'  => 'required|numeric|min:0|max:100000',
            'ewallet_min_amount' => 'required|integer|min:0|max:100000000',
        ], [
            '*.required' => 'Kolom ini wajib diisi.',
            '*_fee_value.max' => 'Nilai biaya terlalu besar — periksa kembali apakah ini flat (Rp) atau persentase (%).',
        ]);

        // Persentase di atas 50% hampir pasti salah input (tertukar dengan
        // nominal rupiah) — ditolak di sini alih-alih diam-diam disimpan dan
        // membebani pelanggan secara keliru.
        foreach (['qris', 'ewallet'] as $group) {
            if ($data["{$group}_fee_type"] === 'percent' && $data["{$group}_fee_value"] > 50) {
                return back()->withInput()->withErrors([
                    "{$group}_fee_value" => 'Biaya persentase di atas 50% sepertinya keliru. Periksa kembali nilainya.',
                ]);
            }
        }

        $setting = PaymentSetting::current();
        $setting->fill($data + ['updated_by' => auth()->id()]);
        $setting->save();

        LogHelper::storeLog('Update Payment Settings', 'Mengubah pengaturan biaya layanan pembayaran.');

        return back()->with('status', 'Pengaturan biaya layanan pembayaran berhasil disimpan.');
    }
}
