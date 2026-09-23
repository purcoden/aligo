<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    use HasFactory, Notifiable;
    public static $logDescription;
    protected $fillable = [
        'name',
        'email',
        'phone',
        'role_id',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    // Tambahkan ini di dalam class User
    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function isAdministrator(): bool
    {
        return $this->role?->name === Role::ADMINISTRATOR;
    }

    /**
     * Boleh tidaknya user ini memberikan / mengelola $role (menetapkannya ke
     * user lain, mengubah, atau menghapusnya).
     *
     *  - Administrator: boleh mengelola role apa pun.
     *  - Lainnya: TIDAK boleh menyentuh role Administrator, dan hanya boleh
     *    mengelola role yang izinnya merupakan subset dari izinnya sendiri.
     *    Tanpa aturan subset, pemilik `users:create` bisa membuat akun dengan
     *    role yang lebih kuat dari dirinya lalu login sebagai akun itu.
     */
    public function canManageRole(?Role $role): bool
    {
        if ($role === null || $this->isAdministrator()) {
            return true;
        }

        if ($role->isAdministrator() || !$this->role) {
            return false;
        }

        $columns = ['can_view', 'can_create', 'can_edit', 'can_delete'];

        $mine = \DB::table('role_permissions')
            ->where('role_id', $this->role_id)
            ->get()
            ->keyBy('module_id');

        foreach (\DB::table('role_permissions')->where('role_id', $role->id)->get() as $row) {
            foreach ($columns as $column) {
                if ($row->{$column} && !($mine->get($row->module_id)?->{$column})) {
                    return false;
                }
            }
        }

        return true;
    }

    public function hasAccess($moduleSlug, $action)
    {
        if (!$this->role) return false;

        return \DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_permissions.role_id', $this->role_id)
            ->where('modules.slug', $moduleSlug)
            ->where('can_' . $action, 1)
            ->exists();
    }
}
