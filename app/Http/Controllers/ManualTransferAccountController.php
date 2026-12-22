<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ManualTransferAccountController extends Controller
{
    public function index(Request $request)
    {
        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('manual-transfer.index', [
            'bankCodes' => array_keys(config('payment_channels.bank_logos')),
            'setting'   => PaymentSetting::current(),
        ]);
    }

    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'   => 'nullable|integer',
            'start'  => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:200',
            'q'      => 'nullable|string|max:100',
            'active' => 'nullable|boolean',
        ]);

        $total    = ManualTransferAccount::count();
        $query    = ManualTransferAccount::filter($params);
        $filtered = (clone $query)->count();

        $rows = $query->ordered()
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(ManualTransferAccount $account) => $this->row($account));

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $rows,
        ]);
    }

    public function show(ManualTransferAccount $manualTransferAccount): JsonResponse
    {
        return response()->json(['data' => $this->row($manualTransferAccount)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        $account = new ManualTransferAccount([
            'bank_code'      => $data['bank_code'],
            'bank_name'      => $data['bank_name'],
            'account_number' => $data['account_number'],
            'account_holder' => $data['account_holder'],
            'note'           => $data['note'] ?? null,
            'is_active'      => (bool) $data['is_active'],
            'created_by'     => auth()->id(),
        ]);

        $account->placeAt((int) ($data['priority'] ?? ManualTransferAccount::max('priority') + 1));

        LogHelper::storeLog('Create Manual Transfer Account', "Menambah rekening \"{$account->bank_name} - {$account->account_number}\".");

        return response()->json(['message' => 'Rekening transfer manual berhasil ditambahkan.'], 201);
    }

    public function update(Request $request, ManualTransferAccount $manualTransferAccount): JsonResponse
    {
        $data = $request->validate($this->rules());

        $manualTransferAccount->fill([
            'bank_code'      => $data['bank_code'],
            'bank_name'      => $data['bank_name'],
            'account_number' => $data['account_number'],
            'account_holder' => $data['account_holder'],
            'note'           => $data['note'] ?? null,
            'is_active'      => (bool) $data['is_active'],
        ])->save();

        $target = (int) ($data['priority'] ?? $manualTransferAccount->priority);

        if ($target !== $manualTransferAccount->priority) {
            $manualTransferAccount->placeAt($target);
        }

        LogHelper::storeLog('Update Manual Transfer Account', "Mengubah rekening \"{$manualTransferAccount->bank_name} - {$manualTransferAccount->account_number}\".");

        return response()->json(['message' => 'Rekening transfer manual berhasil diperbarui.']);
    }

    public function destroy(ManualTransferAccount $manualTransferAccount): JsonResponse
    {
        $label = "{$manualTransferAccount->bank_name} - {$manualTransferAccount->account_number}";

        // Transaksi lama yang pernah memakai rekening ini tetap menyimpan
        // riwayatnya (manual_transfer_account_id nullOnDelete) — dihapus di
        // sini hanya berarti rekening tidak lagi ditawarkan ke pelanggan baru.
        $manualTransferAccount->delete();

        ManualTransferAccount::resequence();

        LogHelper::storeLog('Delete Manual Transfer Account', "Menghapus rekening \"{$label}\".");

        return response()->json(['message' => 'Rekening transfer manual berhasil dihapus.']);
    }

    public function toggle(ManualTransferAccount $manualTransferAccount): JsonResponse
    {
        $manualTransferAccount->update(['is_active' => !$manualTransferAccount->is_active]);

        return response()->json([
            'message'   => $manualTransferAccount->is_active
                ? "Rekening \"{$manualTransferAccount->bank_name}\" diaktifkan."
                : "Rekening \"{$manualTransferAccount->bank_name}\" dinonaktifkan.",
            'is_active' => $manualTransferAccount->is_active,
        ]);
    }

    public function move(Request $request, ManualTransferAccount $manualTransferAccount): JsonResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        if (!$manualTransferAccount->move($direction)) {
            return response()->json([
                'message' => $direction === 'up'
                    ? 'Rekening sudah berada di urutan teratas.'
                    : 'Rekening sudah berada di urutan terbawah.',
            ], 422);
        }

        $priority = $manualTransferAccount->fresh()->priority;

        return response()->json([
            'message'  => "Rekening dipindah ke urutan {$priority}.",
            'priority' => $priority,
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'bank_code'      => ['required', Rule::in(array_keys(config('payment_channels.bank_logos')))],
            'bank_name'      => 'required|string|max:60',
            'account_number' => 'required|string|max:40',
            'account_holder' => 'required|string|max:120',
            'note'           => 'nullable|string|max:190',
            'priority'       => 'nullable|integer|min:1|max:9999',
            'is_active'      => 'required|boolean',
        ];
    }

    /** @return array<string, mixed> */
    private function row(ManualTransferAccount $account): array
    {
        return [
            'id'             => $account->id,
            'bank_code'      => $account->bank_code,
            'bank_name'      => $account->bank_name,
            'account_number' => $account->account_number,
            'account_holder' => $account->account_holder,
            'note'           => $account->note,
            'logo'           => $account->logo_url,
            'priority'       => $account->priority,
            'is_active'      => $account->is_active,
            'created_at'     => optional($account->created_at)->format('d/m/Y H:i'),
        ];
    }
}
