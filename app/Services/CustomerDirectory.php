<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Direktori identitas pembeli untuk halaman Customer admin. Hanya MEMBACA:
 * tidak ada baris customers/vip_transactions yang diubah atau dihapus.
 *
 * Satu "identitas" adalah salah satu dari:
 *  - Terdaftar : baris customers dengan deleted_at NULL
 *  - Dihapus   : baris customers soft-deleted (transaksinya tetap menunjuk customer_id-nya)
 *  - Tamu      : kombinasi (email, nomor) unik pada vip_transactions yang customer_id-nya NULL
 *
 * "Duplikat" berarti email atau nomor WhatsApp (dinormalisasi ke 62xxx) yang sama
 * dipakai oleh lebih dari satu identitas di atas.
 */
class CustomerDirectory
{
    public const STATUS_REGISTERED = 'registered';
    public const STATUS_GUEST      = 'guest';
    public const STATUS_DELETED    = 'deleted';

    /** Union semua identitas; kolom sama di kedua sisi. */
    private function identities(): Builder
    {
        $customers = DB::table('customers')->selectRaw(
            "CASE WHEN deleted_at IS NULL THEN 'registered' ELSE 'deleted' END as status,
             id, name, username, email, phone, is_active, last_login_at, created_at, deleted_at,
             (SELECT COUNT(*) FROM vip_transactions t WHERE t.customer_id = customers.id) as transactions_count"
        );

        $guests = DB::table('vip_transactions')
            ->whereNull('customer_id')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereNotNull('customer_email')->where('customer_email', '!=', ''))
                ->orWhere(fn ($w) => $w->whereNotNull('customer_phone')->where('customer_phone', '!=', '')))
            ->groupBy('customer_email', 'customer_phone')
            ->selectRaw(
                "'guest' as status, NULL as id, MAX(customer_name) as name, NULL as username,
                 customer_email as email, customer_phone as phone, NULL as is_active,
                 NULL as last_login_at, MIN(created_at) as created_at, NULL as deleted_at,
                 COUNT(*) as transactions_count"
            );

        return $customers->unionAll($guests);
    }

    /**
     * @param  array<string, mixed>  $filters  q, status, active
     * @return array{total: int, filtered: int, rows: Collection<int, array<string, mixed>>}
     */
    public function paginate(array $filters, ?string $sort, string $dir, int $start, int $length): array
    {
        $base = fn () => DB::query()->fromSub($this->identities(), 'i');

        $apply = function (Builder $query) use ($filters) {
            $status = $filters['status'] ?? null;
            if (in_array($status, [self::STATUS_REGISTERED, self::STATUS_GUEST, self::STATUS_DELETED], true)) {
                $query->where('status', $status);
            }

            if (($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '') {
                $query->where('is_active', (bool) $filters['active']);
            }

            if (filled($filters['q'] ?? null)) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['q']) . '%';
                $query->where(fn ($w) => $w
                    ->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            }

            return $query;
        };

        $total    = $base()->count();
        $filtered = $apply($base())->count();

        $query = $apply($base());
        in_array($sort, ['name', 'username', 'email', 'phone', 'created_at', 'last_login_at'], true)
            ? $query->orderBy($sort, $dir)
            : $query->orderByDesc('created_at');
        $query->orderByDesc('id');

        $rows = $query->skip($start)->take($length)->get();

        return ['total' => $total, 'filtered' => $filtered, 'rows' => $this->present($rows)];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $rows): Collection
    {
        $duplicates = $this->duplicateIndex($rows);

        return $rows->map(function ($r) use ($duplicates) {
            $email = $this->emailKey($r->email);
            $phone = Customer::normalizePhone($r->phone);
            $self  = $this->identityKey($r);

            $dupEmail = $email !== null && count(array_diff($duplicates['email'][$email] ?? [], [$self])) > 0;
            $dupPhone = $phone !== null && count(array_diff($duplicates['phone'][$phone] ?? [], [$self])) > 0;

            return [
                'id'                 => $r->id !== null ? (int) $r->id : null,
                'status'             => $r->status,
                'name'               => $r->name,
                'username'           => $r->username,
                'email'              => $r->email,
                'phone'              => $r->phone,
                'is_active'          => $r->is_active === null ? null : (bool) $r->is_active,
                'transactions_count' => (int) $r->transactions_count,
                'is_duplicate'       => $dupEmail || $dupPhone,
                'duplicate_on'       => array_values(array_filter([$dupEmail ? 'email' : null, $dupPhone ? 'nomor' : null])),
                'last_login_at'      => $r->last_login_at ? date('d/m/Y H:i', strtotime($r->last_login_at)) : null,
                'created_at'         => $r->created_at ? date('d/m/Y', strtotime($r->created_at)) : null,
            ];
        });
    }

    /**
     * Untuk email/nomor pada halaman ini, kumpulkan SEMUA identitas (di seluruh
     * database, bukan hanya halaman) yang memakainya.
     *
     * @param  Collection<int, object>  $rows
     * @return array{email: array<string, list<string>>, phone: array<string, list<string>>}
     */
    private function duplicateIndex(Collection $rows): array
    {
        $emails = $rows->map(fn ($r) => $this->emailKey($r->email))->filter()->unique()->values()->all();
        $phones = $rows->map(fn ($r) => Customer::normalizePhone($r->phone))->filter()->unique()->values()->all();

        $index = ['email' => [], 'phone' => []];
        if ($emails === [] && $phones === []) {
            return $index;
        }

        // Nomor tamu disimpan mentah ("08…", "+62…"); cocokkan semua bentuknya, lalu normalisasi di PHP.
        $phoneForms = collect($phones)->flatMap(fn ($p) => [$p, '0' . substr($p, 2), '+' . $p])->unique()->values()->all();

        $matches = DB::query()->fromSub($this->identities(), 'i')
            ->where(fn ($q) => $q
                ->when($emails !== [], fn ($w) => $w->whereIn(DB::raw('LOWER(email)'), $emails))
                ->when($phoneForms !== [], fn ($w) => $w->orWhereIn('phone', $phoneForms)))
            ->get(['status', 'id', 'email', 'phone']);

        foreach ($matches as $m) {
            $key = $this->identityKey($m);
            if (($e = $this->emailKey($m->email)) !== null) {
                $index['email'][$e][$key] = $key;
            }
            if (($p = Customer::normalizePhone($m->phone)) !== null) {
                $index['phone'][$p][$key] = $key;
            }
        }

        foreach (['email', 'phone'] as $type) {
            $index[$type] = array_map('array_values', $index[$type]);
        }

        return $index;
    }

    private function identityKey(object $row): string
    {
        return $row->id !== null
            ? 'c:' . $row->id
            : 'g:' . ($this->emailKey($row->email) ?? '') . '|' . (Customer::normalizePhone($row->phone) ?? '');
    }

    private function emailKey(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }
}
