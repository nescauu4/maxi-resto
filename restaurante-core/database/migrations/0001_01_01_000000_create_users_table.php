<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('establishments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 160);
            $t->char('currency', 3)->default('MZN');
            $t->string('timezone')->default('Africa/Maputo');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('name', 160);
            $t->string('username', 80)->unique();
            $t->string('password');
            $t->boolean('active')->default(true);
            $t->unsignedInteger('access_version')->default(1);
            $t->boolean('must_change_password')->default(false);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('user_establishment', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->boolean('active')->default(true);
            $t->primary(['user_id', 'establishment_id']);
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('user_establishment');
        Schema::dropIfExists('users');
        Schema::dropIfExists('establishments');
    }
};
