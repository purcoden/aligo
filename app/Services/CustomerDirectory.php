<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\VipTransaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Direktori identitas pembeli untuk halaman Customer admin. Hanya MEMBACA:
 * tidak ada baris customers/vip_transactions yang diubah atau dihapus.
 *
 * Satu "identitas" adalah salah satu dari tepat dua kategori:
 *  - Terdaftar : baris customers dengan deleted_at NULL
 *  - Tamu      : pasangan (email, nomor) TERNORMALISASI pada vip_transactions yang customer_id-nya NULL.
 *
 * Filter, pencarian, pengurutan, penghitungan total, dan paginasi seluruhnya
 * dijalankan di SQL (LIMIT/OFFSET) agar konsumsi memori PHP tetap konstan O(page_size).
 * Deteksi duplikat kontak (is_duplicate/needs_review) hanya mengecek email/nomor
 * milik baris yang tampil pada halaman aktif.
 */
class CustomerDirectory
{
    public const STATUS_REGISTERED = 'registered';
    public const STATUS_GUEST      = 'guest';

    private const SORTABLE = ['name', 'username', 'email', 'phone', 'created_at', 'last_login_at', 'transactions_count', 'paid_total'];

    /**
     * @param  array<string, mixed>  $filters  q, status, active
     * @return array{total: int, filtered: int, rows: Collection<int, array<string, mixed>>}
     */
    public function paginate(array $filters, ?string $sort, string $dir, int $start, int $length): array
    {
        $status = in_array($filters['status'] ?? null, [self::STATUS_REGISTERED, self::STATUS_GUEST], true)
            ? (string) $filters['status']
            : null;
        $term   = filled($filters['q'] ?? null) ? mb_strtolower(trim((string) $filters['q'])) : null;
        $active = ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== ''
            ? ((bool) $filters['active'] ? 1 : 0)
            : null;

        // Total seluruh identitas (Terdaftar + Tamu) sebelum filter
        $total = $this->countRegistered() + $this->countGuests();

        // Filter `active` hanya berlaku pada akun Terdaftar (Tamu punya is_active = NULL).
        // Bila user memilih status=guest sekaligus active=0/1, hasil pasti kosong.
        if ($status === self::STATUS_GUEST && $active !== null) {
            return ['total' => $total, 'filtered' => 0, 'rows' => collect()];
        }

        if ($status === self::STATUS_REGISTERED || $active !== null) {
            $baseQuery = $this->registeredSubquery();
        } elseif ($status === self::STATUS_GUEST) {
            $baseQuery = $this->guestSubquery();
        } else {
            $baseQuery = $this->registeredSubquery()->unionAll($this->guestSubquery());
        }

        $query = DB::query()->fromSub($baseQuery, 'identities');

        if ($active !== null) {
            $query->where('is_active', $active);
        }

        if ($term !== null) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            $query->where(function (Builder $q) use ($like): void {
                $q->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE ?", [$like, '\\'])
                    ->orWhereRaw("LOWER(COALESCE(username, '')) LIKE ? ESCAPE ?", [$like, '\\'])
                    ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ? ESCAPE ?", [$like, '\\'])
                    ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ? ESCAPE ?", [$like, '\\']);
            });
        }

        $filtered = ($status === null && $active === null && $term === null)
            ? $total
            : (clone $query)->count();

        if ($filtered === 0) {
            return ['total' => $total, 'filtered' => 0, 'rows' => collect()];
        }

        $direction = strtolower($dir) === 'asc' ? 'asc' : 'desc';
        $sortCol   = in_array($sort, self::SORTABLE, true) ? $sort : 'created_at';
        $sortDir   = in_array($sort, self::SORTABLE, true) ? $direction : 'desc';

        $rawRows = $query
            ->orderBy($sortCol, $sortDir)
            ->orderBy('row_key', 'desc')
            ->offset(max(0, $start))
            ->limit(max(1, min(100, $length)))
            ->get();

        $rows = $rawRows->map(fn (object $r) => $this->hydrateRow($r));
        $rows = $this->flagDuplicatesForPage($rows)->map(function (array $r) {
            $r['last_login_at']       = $r['last_login_at'] ? date('d/m/Y H:i', strtotime($r['last_login_at'])) : null;
            $r['created_at']          = $r['created_at'] ? date('d/m/Y', strtotime($r['created_at'])) : null;
            $r['last_transaction_at'] = $r['last_transaction_at'] ? date('d/m/Y H:i', strtotime($r['last_transaction_at'])) : null;

            return $r;
        });

        return ['total' => $total, 'filtered' => $filtered, 'rows' => $rows->values()];
    }

    /**
     * Profil lengkap satu identitas: ringkasan, riwayat transaksi, dan kandidat identitas lain.
     *
     * @return array<string, mixed>|null  null bila identitas tidak ada
     */
    public function profile(?int $customerId, ?string $email, ?string $phone): ?array
    {
        if ($customerId !== null) {
            $raw = DB::query()->fromSub($this->registeredSubquery($customerId), 'identities')->first();
        } else {
            $normEmail = Customer::normalizeEmail($email);
            $normPhone = Customer::normalizePhone($phone);
            $raw = DB::query()
                ->fromSub($this->guestSubquery(), 'identities')
                ->where('email_key', $normEmail ?? '')
                ->where('phone_key', $normPhone ?? '')
                ->first();
        }

        if ($raw === null) {
            return null;
        }

        $identity = $this->flagDuplicatesForPage(collect([$this->hydrateRow($raw)]))->first();
        $identity['candidates'] = $this->findCandidates($identity);
        $identity['transactions'] = $this->transactionsOf($identity);

        return $identity;
    }

    /** @return list<string> 'email' dan/atau 'nomor' yang dipakai bersama dua identitas */
    private function sharedContacts(array $a, array $b): array
    {
        return array_values(array_filter([
            $a['email_key'] !== null && $a['email_key'] === $b['email_key'] ? 'email' : null,
            $a['phone_key'] !== null && $a['phone_key'] === $b['phone_key'] ? 'nomor' : null,
        ]));
    }

    /** @return list<array<string, mixed>> */
    private function findCandidates(array $identity): array
    {
        $emailKey = $identity['email_key'];
        $phoneKey = $identity['phone_key'];

        if ($emailKey === null && $phoneKey === null) {
            return [];
        }

        $union = $this->registeredSubquery()->unionAll($this->guestSubquery());

        $matches = DB::query()
            ->fromSub($union, 'identities')
            ->where('row_key', '!=', $identity['key'])
            ->where(function (Builder $q) use ($emailKey, $phoneKey): void {
                if ($emailKey !== null) {
                    $q->orWhere('email_key', $emailKey);
                }
                if ($phoneKey !== null) {
                    $q->orWhere('phone_key', $phoneKey);
                }
            })
            ->limit(50)
            ->get();

        return $matches->map(function (object $raw) use ($identity): array {
            $other = $this->hydrateRow($raw);

            return [
                'key' => $other['key'],
                'id' => $other['id'],
                'status' => $other['status'],
                'name' => $other['name'],
                'email' => $other['email'],
                'phone' => $other['phone'],
                'transactions_count' => $other['transactions_count'],
                'shared' => $this->sharedContacts($identity, $other),
            ];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function transactionsOf(array $identity): array
    {
        $query = DB::table('vip_transactions')
            ->orderByDesc('id')
            ->select(['id', 'reference', 'customer_phone', 'status', 'payment_status', 'sell_price', 'created_at']);

        if ($identity['id'] !== null) {
            $query->where('customer_id', $identity['id']);
        } else {
            $phoneExpr = $this->normalizedPhoneSql('customer_phone');
            $query->whereNull('customer_id')
                ->whereRaw("LOWER(TRIM(COALESCE(customer_email, ''))) = ?", [$identity['email_key'] ?? ''])
                ->whereRaw("{$phoneExpr} = ?", [$identity['phone_key'] ?? '']);
        }

        $rows = $query->limit(200)->get();

        return $rows->map(fn ($t) => [
            'id'             => (int) $t->id,
            'reference'      => $t->reference,
            'status'         => $t->status,
            'payment_status' => $t->payment_status,
            'sell_price'     => (int) $t->sell_price,
            'is_settled'     => in_array($t->payment_status, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true),
            'created_at'     => $t->created_at ? date('d/m/Y H:i', strtotime($t->created_at)) : null,
        ])->values()->all();
    }

    private function countRegistered(): int
    {
        return (int) DB::table('customers')->whereNull('deleted_at')->count();
    }

    private function countGuests(): int
    {
        return (int) DB::query()->fromSub($this->guestSubquery(), 'guest_identities')->count();
    }

    private function registeredSubquery(?int $onlyCustomerId = null): Builder
    {
        $settled = VipTransaction::PAY_PAID;
        $trxStats = DB::table('vip_transactions')
            ->whereNotNull('customer_id')
            ->when($onlyCustomerId !== null, fn (Builder $q) => $q->where('customer_id', $onlyCustomerId))
            ->groupBy('customer_id')
            ->selectRaw(
                "customer_id,
                COUNT(*) as trx_count,
                COALESCE(SUM(CASE WHEN payment_status = '{$settled}' THEN sell_price ELSE 0 END), 0) as paid_total,
                COALESCE(SUM(CASE WHEN payment_status = '{$settled}' THEN 1 ELSE 0 END), 0) as paid_count,
                MAX(created_at) as last_at"
            );

        $emailExpr = "LOWER(TRIM(COALESCE(customers.email, '')))";
        $phoneExpr = $this->normalizedPhoneSql('customers.phone');
        $keyExpr   = $this->concatSql(["'c:'", 'customers.id']);

        return DB::table('customers')
            ->leftJoinSub($trxStats, 'trx', 'trx.customer_id', '=', 'customers.id')
            ->whereNull('customers.deleted_at')
            ->when($onlyCustomerId !== null, fn (Builder $q) => $q->where('customers.id', $onlyCustomerId))
            ->selectRaw(
                "{$keyExpr} as row_key,
                customers.id as id,
                '" . self::STATUS_REGISTERED . "' as status,
                customers.name as name,
                customers.username as username,
                customers.email as email,
                customers.phone as phone,
                {$emailExpr} as email_key,
                {$phoneExpr} as phone_key,
                CASE WHEN customers.email_verified_at IS NOT NULL THEN 1 ELSE 0 END as email_verified,
                CASE WHEN customers.is_active = 1 THEN 1 ELSE 0 END as is_active,
                COALESCE(trx.trx_count, 0) as transactions_count,
                COALESCE(trx.paid_total, 0) as paid_total,
                COALESCE(trx.paid_count, 0) as paid_count,
                trx.last_at as last_transaction_at,
                customers.last_login_at as last_login_at,
                customers.created_at as created_at"
            );
    }

    private function guestSubquery(): Builder
    {
        $settled   = VipTransaction::PAY_PAID;
        $emailExpr = "LOWER(TRIM(COALESCE(customer_email, '')))";
        $phoneExpr = $this->normalizedPhoneSql('customer_phone');
        $keyExpr   = $this->concatSql(["'g:'", 'g.email_key', "'|'", 'g.phone_key']);

        // Pre-compute email_key & phone_key pada inner subquery agar GROUP BY g.email_key, g.phone_key
        // 100% patuh terhadap MariaDB ONLY_FULL_GROUP_BY sekaligus kompatibel dengan SQLite.
        $inner = DB::table('vip_transactions')
            ->whereNull('customer_id')
            ->where(function (Builder $q): void {
                $q->where(fn (Builder $w) => $w->whereNotNull('customer_email')->where('customer_email', '!=', ''))
                    ->orWhere(fn (Builder $w) => $w->whereNotNull('customer_phone')->where('customer_phone', '!=', ''));
            })
            ->selectRaw(
                "customer_name,
                payment_status,
                sell_price,
                created_at,
                {$emailExpr} as email_key,
                {$phoneExpr} as phone_key"
            );

        return DB::query()
            ->fromSub($inner, 'g')
            ->where(fn (Builder $q) => $q->where('g.email_key', '!=', '')->orWhere('g.phone_key', '!=', ''))
            ->groupBy('g.email_key', 'g.phone_key')
            ->selectRaw(
                "{$keyExpr} as row_key,
                NULL as id,
                '" . self::STATUS_GUEST . "' as status,
                MAX(g.customer_name) as name,
                NULL as username,
                NULLIF(g.email_key, '') as email,
                NULLIF(g.phone_key, '') as phone,
                g.email_key as email_key,
                g.phone_key as phone_key,
                0 as email_verified,
                NULL as is_active,
                COUNT(*) as transactions_count,
                COALESCE(SUM(CASE WHEN g.payment_status = '{$settled}' THEN g.sell_price ELSE 0 END), 0) as paid_total,
                COALESCE(SUM(CASE WHEN g.payment_status = '{$settled}' THEN 1 ELSE 0 END), 0) as paid_count,
                MAX(g.created_at) as last_transaction_at,
                NULL as last_login_at,
                MIN(g.created_at) as created_at"
            );
    }

    /** @return array<string, mixed> */
    private function hydrateRow(object $r): array
    {
        $emailKey = ($r->email_key ?? '') !== '' ? (string) $r->email_key : null;
        $phoneKey = ($r->phone_key ?? '') !== '' ? (string) $r->phone_key : null;
        $status   = (string) $r->status;

        return [
            'key'                 => (string) $r->row_key,
            'id'                  => $r->id !== null ? (int) $r->id : null,
            'status'              => $status,
            'name'                => $r->name,
            'username'            => $r->username,
            'email'               => $status === self::STATUS_GUEST ? $emailKey : $r->email,
            'phone'               => $status === self::STATUS_GUEST ? $phoneKey : $r->phone,
            'email_key'           => $emailKey,
            'phone_key'           => $phoneKey,
            'email_verified'      => (bool) $r->email_verified,
            'is_active'           => $r->is_active === null ? null : (bool) $r->is_active,
            'transactions_count'  => (int) $r->transactions_count,
            'paid_total'          => (int) $r->paid_total,
            'paid_count'          => (int) $r->paid_count,
            'last_transaction_at' => $r->last_transaction_at ?: null,
            'last_login_at'       => $r->last_login_at ?: null,
            'created_at'          => $r->created_at ?: null,
            'is_duplicate'        => false,
            'needs_review'        => false,
            'duplicate_on'        => [],
        ];
    }

    /**
     * Deteksi duplikat email/nomor hanya untuk kontak yang muncul pada halaman saat ini
     * (menghindari pemuatan seluruh tabel customers & vip_transactions ke memori PHP).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function flagDuplicatesForPage(Collection $rows): Collection
    {
        $emails = $rows->pluck('email_key')->filter()->unique()->values()->all();
        $phones = $rows->pluck('phone_key')->filter()->unique()->values()->all();

        if ($emails === [] && $phones === []) {
            return $rows;
        }

        $union = $this->registeredSubquery()->unionAll($this->guestSubquery());

        $emailCounts = $emails !== []
            ? DB::query()
                ->fromSub($union, 'identities')
                ->whereIn('email_key', $emails)
                ->groupBy('email_key')
                ->selectRaw('email_key, COUNT(*) as cnt')
                ->pluck('cnt', 'email_key')
            : collect();

        $phoneCounts = $phones !== []
            ? DB::query()
                ->fromSub($this->registeredSubquery()->unionAll($this->guestSubquery()), 'identities')
                ->whereIn('phone_key', $phones)
                ->groupBy('phone_key')
                ->selectRaw('phone_key, COUNT(*) as cnt')
                ->pluck('cnt', 'phone_key')
            : collect();

        return $rows->map(function (array $r) use ($emailCounts, $phoneCounts) {
            $dupEmail = $r['email_key'] !== null && ((int) ($emailCounts[$r['email_key']] ?? 0)) > 1;
            $dupPhone = $r['phone_key'] !== null && ((int) ($phoneCounts[$r['phone_key']] ?? 0)) > 1;

            $r['is_duplicate'] = $r['needs_review'] = $dupEmail || $dupPhone;
            $r['duplicate_on'] = array_values(array_filter([$dupEmail ? 'email' : null, $dupPhone ? 'nomor' : null]));

            return $r;
        });
    }

    /**
     * Ekspresi SQL normalisasi nomor HP yang selaras dengan Customer::normalizePhone():
     * menghapus non-digit, mengganti awalan '0' -> '62', serta menambahkan '62' bila
     * non-kosong dan belum diawali '62'. Kompatibel di MariaDB 10.4+/10.11 dan SQLite.
     */
    private function normalizedPhoneSql(string $column): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(COALESCE({$column}, '')), ' ', ''), '-', ''), '+', ''), '.', ''), '(', ''), ')', ''), '/', '')";

            return "CASE WHEN {$clean} = '' THEN '' WHEN {$clean} LIKE '0%' THEN '62' || SUBSTR({$clean}, 2) WHEN {$clean} NOT LIKE '62%' THEN '62' || {$clean} ELSE {$clean} END";
        }

        $digits = "REGEXP_REPLACE(COALESCE({$column}, ''), '[^0-9]+', '')";

        return "CASE WHEN {$digits} = '' THEN '' WHEN {$digits} LIKE '0%' THEN CONCAT('62', SUBSTRING({$digits}, 2)) WHEN {$digits} NOT LIKE '62%' THEN CONCAT('62', {$digits}) ELSE {$digits} END";
    }

    /** @param list<string> $parts */
    private function concatSql(array $parts): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return implode(' || ', $parts);
        }

        return 'CONCAT(' . implode(', ', $parts) . ')';
    }
}
