<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 80);
            $t->boolean('active')->default(true);
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 100)->unique();
            $t->string('name', 160);
        });
        Schema::create('permission_role', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->primary(['role_id', 'permission_id']);
        });
        Schema::create('role_user', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('role_id')->constrained()->restrictOnDelete();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->primary(['user_id', 'role_id', 'establishment_id']);
            $t->foreign(['user_id', 'establishment_id'])->references(['user_id', 'establishment_id'])->on('user_establishment')->restrictOnDelete();
        });
        Schema::create('permission_user', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->restrictOnDelete();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->enum('effect', ['allow', 'deny']);
            $t->primary(['user_id', 'permission_id', 'establishment_id']);
            $t->foreign(['user_id', 'establishment_id'])->references(['user_id', 'establishment_id'])->on('user_establishment')->restrictOnDelete();
        });
        Schema::create('recovery_secrets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('secret_hash');
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('action', 100);
            $t->string('target_type', 80)->nullable();
            $t->unsignedBigInteger('target_id')->nullable();
            $t->json('context');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['establishment_id', 'created_at']);
        });
        Schema::create('halls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('code', 40);
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->unique(['id', 'establishment_id']);
        });
        Schema::create('restaurant_tables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('hall_id');
            $t->string('code', 40);
            $t->string('name', 120);
            $t->unsignedSmallInteger('capacity')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->foreign(['hall_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('halls')->restrictOnDelete();
        });
        Schema::create('devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('code', 40);
            $t->string('name', 120);
            $t->enum('kind', ['POS', 'KDS', 'TV', 'PRINT']);
            $t->string('credential_hash')->nullable();
            $t->boolean('active')->default(false);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('code', 40);
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->unique(['id', 'establishment_id']);
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('category_id');
            $t->string('code', 40);
            $t->string('name', 160);
            $t->enum('base_unit', ['un', 'kg', 'L']);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->unique(['id', 'establishment_id']);
            $t->foreign(['category_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('categories')->restrictOnDelete();
        });
        Schema::create('product_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('product_id');
            $t->unsignedInteger('version');
            $t->decimal('unit_price', 19, 6);
            $t->char('currency', 3)->default('MZN');
            $t->timestamp('valid_from');
            $t->timestamp('valid_to')->nullable();
            $t->unique(['product_id', 'version']);
            $t->foreign(['product_id', 'establishment_id'])->references(['id', 'establishment_id'])->on('products')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE establishments ADD CONSTRAINT establishment_currency CHECK (currency = 'MZN')");
        DB::statement("ALTER TABLE product_prices ADD CONSTRAINT product_price_nonnegative CHECK (unit_price >= 0), ADD CONSTRAINT product_currency CHECK (currency = 'MZN'), ADD CONSTRAINT product_price_dates CHECK (valid_to IS NULL OR valid_to > valid_from)");
    }

    public function down(): void
    {
        foreach (['product_prices', 'products', 'categories', 'devices', 'restaurant_tables', 'halls', 'audit_events', 'recovery_secrets', 'permission_user', 'role_user', 'permission_role', 'permissions', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('ALTER TABLE establishments DROP CHECK establishment_currency');
    }
};
