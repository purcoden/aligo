<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;

    protected $table = 'roles';
    protected $fillable = ['name'];

    /**
     * Nama role super-admin. Beberapa pemeriksaan otorisasi (UserController,
     * RoleController) mengenali Administrator lewat nama ini, jadi nama itu
     * TIDAK boleh bisa diubah, dipakai ulang, atau dihapus lewat panel —
     * kalau tidak, pemilik izin `roles:edit` cukup me-rename role miliknya
     * menjadi "Administrator" untuk naik pangkat.
     */
    public const ADMINISTRATOR = 'Administrator';

    public static function isAdministratorName(?string $name): bool
    {
        return $name !== null && strcasecmp(trim($name), self::ADMINISTRATOR) === 0;
    }

    public function isAdministrator(): bool
    {
        return $this->name === self::ADMINISTRATOR;
    }

    public function users()
    {
        return $this->hasMany(User::class, 'role_id');
    }

    public function rolePermissions()
    {
        return $this->hasMany(RolePermission::class, 'role_id');
    }
}
