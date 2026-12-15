<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Audit tombol hapus panel admin: (1) tidak ada URL admin yang ditulis tanpa prefix
 * /admin di view (penyebab "Data tidak ditemukan."), (2) setiap route DELETE admin
 * menolak tamu dan staf tanpa izin delete, apa pun ID-nya.
 */
class AdminDeleteButtonsAuditTest extends TestCase
{
    private const ADMIN_MODULES = [
        'users', 'roles', 'customers', 'banners', 'articles', 'catalog-filters', 'flash-sales',
        'manual-transfer', 'service-categories', 'transactions', 'services', 'payment-settings',
    ];

    public function test_admin_views_never_hardcode_admin_urls_without_the_admin_prefix(): void
    {
        $offenders = [];
        $pattern = '#(?:url\(|[`\'"])\s*[\'"`]?/(?:' . implode('|', self::ADMIN_MODULES) . ')(?:[/\'"`$]|\)|$)#';

        foreach (File::allFiles(resource_path('views')) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            // Storefront, email, dan halaman error punya URL publiknya sendiri.
            if (preg_match('#/views/(store|emails|errors|vendor|seo|auth)/#', $path)) {
                continue;
            }

            foreach (file($file->getPathname()) as $n => $line) {
                if (preg_match('#(?:action|url|item|base|fetch\(|\$\.(?:ajax|get|post)\()[^\n]*[`\'"]/(?:' . implode('|', self::ADMIN_MODULES) . ')\b#', $line)
                    || preg_match('#url\([\'"]/(?:' . implode('|', self::ADMIN_MODULES) . ')[\'"/]#', $line)
                    || preg_match('#[`\'"]/(?:users|customers|roles|banners|articles)/\$\{#', $line)) {
                    $offenders[] = basename($path) . ':' . ($n + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $offenders, "URL admin tanpa prefix /admin:\n" . implode("\n", $offenders));
    }

    public function test_every_admin_delete_route_rejects_guests_and_users_without_delete_permission(): void
    {
        foreach (['activity_logs', 'role_permissions', 'modules', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('modules', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
            $t->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('module_id');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_create')->default(false);
            $t->boolean('can_edit')->default(false);
            $t->boolean('can_delete')->default(false);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 15)->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });

        // Role 9 boleh melihat & mengubah semua modul, tetapi TIDAK boleh menghapus.
        foreach (self::ADMIN_MODULES as $i => $slug) {
            DB::table('modules')->insert(['id' => $i + 1, 'name' => $slug, 'slug' => $slug]);
            DB::table('role_permissions')->insert([
                'role_id' => 9, 'module_id' => $i + 1,
                'can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 0,
            ]);
        }

        $actor = User::withoutEvents(fn() => User::create([
            'name' => 'Staf', 'email' => 'staf@aligo.test', 'role_id' => 9, 'password' => 'password-123',
        ]));

        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (!in_array('DELETE', $route->methods(), true) || !str_starts_with($route->uri(), 'admin/')) {
                continue;
            }

            // Route-model binding berjalan sebelum checkAccess: tabelnya harus ada.
            foreach ($route->signatureParameters(['subClass' => \Illuminate\Database\Eloquent\Model::class]) as $param) {
                $model = $param->getType()->getName();
                $table = (new $model)->getTable();
                if (!Schema::hasTable($table)) {
                    Schema::create($table, function (Blueprint $t) use ($model) {
                        $t->id();
                        if (in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($model), true)) {
                            $t->softDeletes();
                        }
                    });
                }
                if (!DB::table($table)->where('id', 1)->exists()) {
                    DB::table($table)->insert(['id' => 1]);
                }
            }

            $uri = preg_replace('#\{[^}]+\}#', '1', $route->uri());
            $checked++;

            $this->app['auth']->forgetGuards();
            $this->deleteJson('/' . $uri)->assertStatus(401);

            $this->actingAs($actor)
                ->deleteJson('/' . $uri, [], ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertStatus(403);

            $this->assertContains(
                true,
                array_map(fn($m) => str_contains($m, 'checkAccess:') && str_ends_with($m, ',delete'), $route->gatherMiddleware()),
                "Route {$route->uri()} tidak dilindungi checkAccess:*,delete",
            );
        }

        $this->assertGreaterThanOrEqual(10, $checked);
    }
}
