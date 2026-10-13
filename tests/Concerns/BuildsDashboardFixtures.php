<?php

namespace Tests\Concerns;

use App\Models\Article;
use App\Models\CatalogFilter;
use App\Models\Customer;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

/**
 * Skema :memory: + helper untuk test dashboard pelanggan (beranda, katalog order,
 * form order). Memakai buildPaymentSchema() (vip_transactions, vip_services, tabel
 * Flash Sale) lalu menambah tabel katalog/artikel/banner/pelanggan.
 */
trait BuildsDashboardFixtures
{
    use BuildsPaymentFixtures;

    protected function buildDashboardSchema(): void
    {
        $this->buildPaymentSchema();

        Config::set('vipayment.not_sellable', []);
        CatalogFilter::forgetFallbackLabelCache();

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('phone', 24)->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        // Skema produksi tidak berasal dari migrasi; kolom email_verified_at dan tabel OTP
        // ditambahkan oleh migrasi baru, jadi dijalankan di sini (sekaligus menguji keduanya).
        foreach (['2026_10_14_000100_add_email_verified_at_to_customers_table', '2026_10_14_000200_create_customer_email_verifications_table'] as $migration) {
            (include base_path("database/migrations/{$migration}.php"))->up();
        }

        Schema::create('catalog_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label', 120);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name', 120);
            $table->string('label', 120)->nullable();
            $table->string('publisher', 120)->nullable();
            $table->text('server_options')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->foreignId('catalog_filter_id')->nullable();
            $table->string('slug', 190)->nullable();
            $table->string('icon', 64)->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_thumb')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            $table->string('slug', 200)->unique();
            $table->string('category', 60);
            $table->string('excerpt', 300)->default('');
            $table->longText('body')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_thumb')->nullable();
            $table->string('meta_title', 70)->nullable();
            $table->string('meta_description', 160)->nullable();
            $table->string('og_image_path')->nullable();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('link')->nullable();
            $table->string('image_path');
            $table->string('image_thumb')->nullable();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_settings', fn (Blueprint $table) => $table->id());

        Schema::create('manual_transfer_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
        });
    }

    protected function dashCustomer(string $username = 'achmad.g'): Customer
    {
        return Customer::create([
            'name' => 'Achmad Gozali', 'username' => $username, 'email' => $username . '@example.test',
            'phone' => '081234567890', 'password' => 'secret-password', 'is_active' => true,
        ]);
    }

    protected function dashFilter(string $key, string $label, int $sort = 1, bool $active = true): CatalogFilter
    {
        return CatalogFilter::query()->forceCreate([
            'key' => $key, 'label' => $label, 'sort_order' => $sort, 'is_active' => $active, 'is_system' => false,
        ]);
    }

    protected function dashCategory(int $id, ?CatalogFilter $filter, array $attrs = []): ServiceCategory
    {
        return ServiceCategory::query()->forceCreate(array_merge([
            'id' => $id, 'kind' => 'game', 'name' => "Cat {$id}", 'label' => "Cat {$id}",
            'slug' => "cat-{$id}", 'is_active' => true, 'input_type' => 'game_id',
            'catalog_filter_id' => $filter?->id, 'sort_order' => $id,
        ], $attrs));
    }

    protected function dashService(int $categoryId, array $attrs = []): VipService
    {
        $sell = $attrs['sell_price'] ?? 1100;

        // price_basic == sell_price dan margin 0, supaya harga yang dihitung
        // purchasePayload() sama dengan kolom sell_price (dipakai "Mulai Rp ...").
        return VipService::query()->forceCreate(array_merge([
            'kind' => 'game', 'service_category_id' => $categoryId, 'code' => 'S' . uniqid(),
            'category' => 'Test', 'name' => '86 Diamonds', 'meta' => ['joki' => false],
            'status' => 'available', 'is_active' => true, 'price_basic' => $sell, 'sell_price' => $sell,
            'margin_type' => 'flat', 'margin_value' => 0,
        ], $attrs));
    }

    protected function dashArticle(string $slug, string $category, array $attrs = []): Article
    {
        return Article::query()->forceCreate(array_merge([
            'title' => "Artikel {$slug}", 'slug' => $slug, 'category' => $category,
            'excerpt' => "Ringkasan {$slug}.", 'body' => '<p>x</p>', 'image_path' => 'articles/x.webp',
            'is_active' => true, 'published_at' => now()->subDay(), 'priority' => 1,
        ], $attrs));
    }

    protected function dashTrx(Customer $c, string $ref, array $attrs = []): VipTransaction
    {
        $t = new VipTransaction();
        $t->forceFill(array_merge([
            'reference' => $ref, 'customer_id' => $c->id, 'service_name' => 'Mobile Legends 86 Diamonds',
            'target' => '123456789', 'sell_price' => 10000, 'status' => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID, 'kind' => 'game',
        ], $attrs))->save();

        return $t;
    }
}
