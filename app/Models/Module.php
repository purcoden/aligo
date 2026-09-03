<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class Module extends Model
{
    protected $table = 'modules';
    protected $fillable = ['name', 'slug'];

    public static function syncFromRoutes()
    {
        $routes = Route::getRoutes();
        foreach ($routes as $route) {
            $name = $route->getName();
            if ($name && str_ends_with($name, '.index')) {
                $slug = explode('.', $name)[0];
                static::firstOrCreate(
                    ['slug' => $slug],
                    ['name' => ucwords(str_replace(['-', '_'], ' ', $slug))]
                );
            }
        }
    }
}
