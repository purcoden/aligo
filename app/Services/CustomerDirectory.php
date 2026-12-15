<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\VipTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Direktori identitas pembeli untuk halaman Customer admin. Hanya MEMBACA:
 * tidak ada baris customers/vip_transactions yang diubah atau dihapus.
 *
 * Satu "identitas" adalah salah satu dari:
 *  - Terdaftar : baris customers dengan deleted_at NULL
 *  - Dihapus   : baris customers soft-deleted (transaksinya tetap menunjuk customer_id-nya)
 *  - Tamu      : pasangan (email, nomor) TERNORMALISASI pada vip_transactions yang customer_id-nya NULL.
 *                Profil tamu tidak pernah disimpan sebagai baris customers, jadi checkout berulang
 *                tidak bisa menggandakan profil; ia hanya menambah transaksi pada identitas yang sama.
 *
 * "Perlu Ditinjau" (needs_review) = email atau nomor (dinormalisasi ke 62xxx) yang sama dipakai oleh
 * lebih dari satu identitas. Satu kesamaan kontak TIDAK menggabungkan apa pun: kandidat hanya
 * ditandai, penautan dilakukan admin lewat GuestHistoryLinker.
 *
 * Total pembayaran = SUM(sell_price) transaksi yang lunas (paid) atau manual, aturan yang sama
 * dengan kartu pendapatan dashboard admin.
 */
class CustomerDirectory
{
    public const STATUS_REGISTERED = 'registered';
    public const STATUS_GUEST      = 'guest';
    public const STATUS_DELETED    = 'deleted';
    public const STATUS_REVIEW     = 'review'; // hanya filter: identitas yang needs_review

    private const SORTABLE = ['name', 'username', 'email', 'phone', 'created_at', 'last_login_at', 'transactions_count', 'paid_total'];

    /**
     * @param  array<string, mixed>  $filters  q, status, active
     * @return array{total: int, filtered: int, rows: Collection<int, array<string, mixed>>}
     */
    public function paginate(array $filters, ?string $sort, string $dir, int $start, int $length): array
    {
        $all   = $this->identities();
        $total = $all->count();

        $status = $filters['status'] ?? null;
        $term   = filled($filters['q'] ?? null) ? mb_strtolower(trim((string) $filters['q'])) : null;
        $active = ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== ''
            ? (bool) $filters['active'] : null;

        $rows = $all->filter(function (array $r) use ($status, $term, $active) {
            if ($status === self::STATUS_REVIEW && ! $r['needs_review']) {
                return false;
            }
            if (in_array($status, [self::STATUS_REGISTERED, self::STATUS_GUEST, self::STATUS_DELETED], true) && $r['status'] !== $status) {
                return false;
            }
            if ($active !== null && $r['is_active'] !== $active) {
                return false;
            }
            if ($term !== null) {
                $hay = mb_strtolower(implode(' ', [$r['name'], $r['username'], $r['email'], $r['phone']]));

                return str_contains($hay, $term);
            }

            return true;
        });

        $filtered = $rows->count();

        $explicit = in_array($sort, self::SORTABLE, true);
        $rows = $rows->sortBy([
            [$explicit ? $sort : 'created_at', $explicit ? $dir : 'desc'],
            ['key', 'desc'],
        ])->values();

        $page = $rows->slice($start, $length)->values()->map(function (array $r) {
            $r['last_login_at']       = $r['last_login_at'] ? date('d/m/Y H:i', strtotime($r['last_login_at'])) : null;
            $r['created_at']          = $r['created_at'] ? date('d/m/Y', strtotime($r['created_at'])) : null;
            $r['last_transaction_at'] = $r['last_transaction_at'] ? date('d/m/Y H:i', strtotime($r['last_transaction_at'])) : null;

            return $r;
        });

        return ['total' => $total, 'filtered' => $filtered, 'rows' => $page];
    }

    /**
     * Profil lengkap satu identitas: ringkasan, riwayat transaksi, dan kandidat identitas lain.
     *
     * @return array<string, mixed>|null  null bila identitas tidak ada
     */
    public function profile(?int $customerId, ?string $email, ?string $phone): ?array
    {
        $all = $this->identities();

        $key = $customerId !== null
            ? 'c:' . $customerId
            : $this->guestKey(Customer::normalizeEmail($email), Customer::normalizePhone($phone));

        $identity = $all->firstWhere('key', $key);
        if ($identity === null) {
            return null;
        }

        $identity['candidates'] = $all
            ->filter(fn ($o) => $o['key'] !== $key && $this->sharedContacts($identity, $o) !== [])
            ->map(fn ($o) => [
                'key' => $o['key'], 'id' => $o['id'], 'status' => $o['status'], 'name' => $o['name'],
                'email' => $o['email'], 'phone' => $o['phone'], 'transactions_count' => $o['transactions_count'],
                'shared' => $this->sharedContacts($identity, $o),
            ])->values()->all();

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
    private function transactionsOf(array $identity): array
    {
        $query = DB::table('vip_transactions')
            ->orderByDesc('id')
            ->select(['id', 'reference', 'customer_phone', 'status', 'payment_status', 'sell_price', 'created_at']);

        if ($identity['id'] !== null) {
            $query->where('customer_id', $identity['id']);
        } else {
            $query->whereNull('customer_id')
                ->where(fn ($q) => $identity['email_key'] !== null
                    ? $q->whereRaw('LOWER(TRIM(customer_email)) = ?', [$identity['email_key']])
                    : $q->whereNull('customer_email')->orWhere('customer_email', ''));
        }

        $rows = $query->get();

        if ($identity['id'] === null) {
            $rows = $rows->filter(fn ($t) => Customer::normalizePhone($t->customer_phone) === $identity['phone_key']);
        }

        return $rows->take(200)->map(fn ($t) => [
            'id'             => (int) $t->id,
            'reference'      => $t->reference,
            'status'         => $t->status,
            'payment_status' => $t->payment_status,
            'sell_price'     => (int) $t->sell_price,
            'is_settled'     => in_array($t->payment_status, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true),
            'created_at'     => $t->created_at ? date('d/m/Y H:i', strtotime($t->created_at)) : null,
        ])->values()->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function identities(): Collection
    {
        // Total bayar = pembayaran pelanggan saja; order manual admin (PAY_MANUAL) tidak ikut.
        $settled   = "payment_status = '" . VipTransaction::PAY_PAID . "'";
        $aggregate = "COUNT(*) as trx_count,
             COALESCE(SUM(CASE WHEN {$settled} THEN sell_price ELSE 0 END), 0) as paid_total,
             COALESCE(SUM(CASE WHEN {$settled} THEN 1 ELSE 0 END), 0) as paid_count,
             MAX(created_at) as last_at";

        $stats = DB::table('vip_transactions')->whereNotNull('customer_id')->groupBy('customer_id')
            ->selectRaw("customer_id, {$aggregate}")->get()->keyBy('customer_id');

        $identities = [];

        foreach (Customer::withTrashed()->get() as $c) {
            $identities['c:' . $c->id] = $this->make(
                key: 'c:' . $c->id,
                status: $c->trashed() ? self::STATUS_DELETED : self::STATUS_REGISTERED,
                id: $c->id, name: $c->name, username: $c->username, email: $c->email, phone: $c->phone,
                isActive: (bool) $c->is_active, lastLogin: $c->last_login_at?->toDateTimeString(),
                createdAt: $c->created_at?->toDateTimeString(), stats: $stats->get($c->id),
                verified: $c->hasVerifiedEmail(),
            );
        }

        // Tamu: dikelompokkan per email (huruf kecil) + nomor mentah di SQL, lalu disatukan per nomor
        // ternormalisasi di PHP supaya "0812…", "+62812…", dan "62812…" jadi satu identitas.
        $guestRows = DB::table('vip_transactions')->whereNull('customer_id')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereNotNull('customer_email')->where('customer_email', '!=', ''))
                ->orWhere(fn ($w) => $w->whereNotNull('customer_phone')->where('customer_phone', '!=', '')))
            ->groupByRaw('LOWER(TRIM(customer_email)), customer_phone')
            ->selectRaw("LOWER(TRIM(customer_email)) as g_email, customer_phone as g_phone, MAX(customer_name) as g_name,
                MIN(created_at) as first_at, {$aggregate}")
            ->get();

        foreach ($guestRows as $g) {
            $email = Customer::normalizeEmail($g->g_email);
            $phone = Customer::normalizePhone($g->g_phone);
            $key   = $this->guestKey($email, $phone);

            if (! isset($identities[$key])) {
                $identities[$key] = $this->make(
                    key: $key, status: self::STATUS_GUEST, id: null, name: $g->g_name, username: null,
                    email: $email, phone: $phone, isActive: null, lastLogin: null, createdAt: $g->first_at,
                    stats: null, verified: false,
                );
            }

            $row = &$identities[$key];
            $row['transactions_count'] += (int) $g->trx_count;
            $row['paid_total']         += (int) $g->paid_total;
            $row['paid_count']         += (int) $g->paid_count;
            $row['last_transaction_at'] = max((string) $row['last_transaction_at'], (string) $g->last_at) ?: null;
            $row['created_at']          = min((string) $row['created_at'], (string) $g->first_at) ?: null;
            unset($row);
        }

        return $this->flagDuplicates(collect(array_values($identities)));
    }

    /** @return array<string, mixed> */
    private function make(string $key, string $status, ?int $id, ?string $name, ?string $username, ?string $email,
        ?string $phone, ?bool $isActive, ?string $lastLogin, ?string $createdAt, ?object $stats, bool $verified): array
    {
        return [
            'key'                 => $key,
            'id'                  => $id,
            'status'              => $status,
            'name'                => $name,
            'username'            => $username,
            'email'               => $email,
            'phone'               => $phone,
            'email_key'           => Customer::normalizeEmail($email),
            'phone_key'           => Customer::normalizePhone($phone),
            'email_verified'      => $verified,
            'is_active'           => $isActive,
            'transactions_count'  => (int) ($stats->trx_count ?? 0),
            'paid_total'          => (int) ($stats->paid_total ?? 0),
            'paid_count'          => (int) ($stats->paid_count ?? 0),
            'last_transaction_at' => $stats->last_at ?? null,
            'last_login_at'       => $lastLogin,
            'created_at'          => $createdAt,
            'is_duplicate'        => false,
            'needs_review'        => false,
            'duplicate_on'        => [],
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function flagDuplicates(Collection $rows): Collection
    {
        $byEmail = $rows->filter(fn ($r) => $r['email_key'] !== null)->groupBy('email_key')->map->count();
        $byPhone = $rows->filter(fn ($r) => $r['phone_key'] !== null)->groupBy('phone_key')->map->count();

        return $rows->map(function (array $r) use ($byEmail, $byPhone) {
            $dupEmail = $r['email_key'] !== null && ($byEmail[$r['email_key']] ?? 0) > 1;
            $dupPhone = $r['phone_key'] !== null && ($byPhone[$r['phone_key']] ?? 0) > 1;

            $r['is_duplicate'] = $r['needs_review'] = $dupEmail || $dupPhone;
            $r['duplicate_on'] = array_values(array_filter([$dupEmail ? 'email' : null, $dupPhone ? 'nomor' : null]));

            return $r;
        });
    }

    private function guestKey(?string $email, ?string $phone): string
    {
        return 'g:' . ($email ?? '') . '|' . ($phone ?? '');
    }
}
