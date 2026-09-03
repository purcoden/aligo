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
