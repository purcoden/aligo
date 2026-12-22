<?php

namespace Tests\Feature;

use App\Http\Controllers\ArticleController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArticleContentStandardTest extends TestCase
{
    use RefreshDatabase;

    private function createArticleAdmin(): User
    {
        $role = Role::create(['name' => 'Administrator']);
        $moduleId = DB::table('modules')->insertGetId([
            'name' => 'Articles',
            'slug' => 'articles',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('role_permissions')->insert([
            'role_id' => $role->id,
            'module_id' => $moduleId,
            'can_view' => 1,
            'can_create' => 1,
            'can_edit' => 1,
            'can_delete' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::create([
            'name' => 'Admin Artikel',
            'email' => 'admin.artikel@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
        ]);
    }

    public function test_admin_articles_page_shows_2000_word_limit_and_cta_guidance(): void
    {
        $admin = $this->createArticleAdmin();

        $this->actingAs($admin, 'web')
            ->get('/admin/articles')
            ->assertOk()
            ->assertSee('2.000 kata')
            ->assertSee('https://aligo.id');
    }

    public function test_article_up_to_2000_words_is_accepted_and_over_2000_words_is_rejected(): void
    {
        Storage::fake('public');
        $admin = $this->createArticleAdmin();

        $body2000 = '<p>' . implode(' ', array_fill(0, ArticleController::MAX_BODY_WORDS, 'aligo')) . '</p>';
        $body2001 = '<p>' . implode(' ', array_fill(0, ArticleController::MAX_BODY_WORDS + 1, 'aligo')) . '</p>';

        // 2.000 words -> accepted (201)
        $this->actingAs($admin, 'web')
            ->postJson('/admin/articles', [
                'title' => 'Artikel Uji 2000 Kata',
                'category' => 'Esports',
                'excerpt' => 'Ringkasan artikel uji batas 2000 kata.',
                'body' => $body2000,
                'is_active' => 1,
                'image' => UploadedFile::fake()->image('cover-ok.jpg', 1280, 800),
            ])
            ->assertStatus(201);

        // 2.001 words -> rejected (422)
        $this->actingAs($admin, 'web')
            ->postJson('/admin/articles', [
                'title' => 'Artikel Uji 2001 Kata',
                'category' => 'Esports',
                'excerpt' => 'Ringkasan artikel uji melebihi 2000 kata.',
                'body' => $body2001,
                'is_active' => 1,
                'image' => UploadedFile::fake()->image('cover-over.jpg', 1280, 800),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body']);
    }
}
