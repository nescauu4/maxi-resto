<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEV-B TV signage (OP-05, RN-23, PR-15, TS-54/TS-55): a library of validated images and videos, ordered playlists,
 * a daily schedule per TV and immutable publications. Each TV only ever plays a complete publication of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tv_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('title', 120);
            $t->enum('type', ['image', 'video']);
            $t->string('mime', 60);
            $t->string('extension', 8);
            $t->char('checksum', 64);
            $t->unsignedBigInteger('size');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('created_by');
            $t->foreign(['created_by', 'establishment_id'], 'tv_media_user_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'checksum']);
            $t->unique(['id', 'establishment_id']);
        });

        Schema::create('tv_playlists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('updated_by');
            $t->foreign(['updated_by', 'establishment_id'], 'tv_playlists_user_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'name']);
            $t->unique(['id', 'establishment_id']);
        });

        Schema::create('tv_playlist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('playlist_id');
            $t->foreign(['playlist_id', 'establishment_id'], 'tv_items_playlist_fk')->references(['id', 'establishment_id'])->on('tv_playlists')->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->enum('type', ['image', 'video', 'menu']);
            $t->unsignedBigInteger('media_id')->nullable();
            $t->foreign(['media_id', 'establishment_id'], 'tv_items_media_fk')->references(['id', 'establishment_id'])->on('tv_media')->restrictOnDelete();
            // Menu screens: one category of the common catalogue, or all of them when empty.
            $t->unsignedBigInteger('category_id')->nullable();
            $t->foreign(['category_id', 'establishment_id'], 'tv_items_category_fk')->references(['id', 'establishment_id'])->on('categories')->restrictOnDelete();
            $t->string('title', 80)->nullable();
            // Videos may have none: they then play to the end.
            $t->unsignedSmallInteger('duration_seconds')->nullable();
            $t->timestamps();
            $t->index(['playlist_id', 'position']);
        });

        Schema::create('tv_screens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('device_id');
            $t->foreign(['device_id', 'establishment_id'], 'tv_screens_device_fk')->references(['id', 'establishment_id'])->on('devices')->restrictOnDelete();
            $t->unsignedBigInteger('default_playlist_id')->nullable();
            $t->foreign(['default_playlist_id', 'establishment_id'], 'tv_screens_playlist_fk')->references(['id', 'establishment_id'])->on('tv_playlists')->restrictOnDelete();
            $t->unsignedInteger('version')->default(1);
            // What the player last said it plays, and when it last asked for its manifest ("ligada").
            $t->unsignedInteger('acknowledged_number')->nullable();
            $t->char('acknowledged_menu', 16)->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('last_error', 200)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->foreign(['updated_by', 'establishment_id'], 'tv_screens_user_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique('device_id');
        });

        Schema::create('tv_schedule_slots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('device_id');
            $t->foreign(['device_id', 'establishment_id'], 'tv_slots_device_fk')->references(['id', 'establishment_id'])->on('devices')->restrictOnDelete();
            $t->unsignedBigInteger('playlist_id');
            $t->foreign(['playlist_id', 'establishment_id'], 'tv_slots_playlist_fk')->references(['id', 'establishment_id'])->on('tv_playlists')->restrictOnDelete();
            // Minutes after midnight, local time; the end is exclusive and may be 1440 (24:00).
            $t->unsignedSmallInteger('start_minute');
            $t->unsignedSmallInteger('end_minute');
            $t->timestamps();
            $t->index(['device_id', 'start_minute']);
        });

        Schema::create('tv_publications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('device_id');
            $t->foreign(['device_id', 'establishment_id'], 'tv_publications_device_fk')->references(['id', 'establishment_id'])->on('devices')->restrictOnDelete();
            $t->unsignedInteger('number');
            $t->longText('manifest');
            $t->char('checksum', 64);
            $t->enum('state', ['published', 'replaced'])->default('published');
            $t->unsignedBigInteger('published_by');
            $t->foreign(['published_by', 'establishment_id'], 'tv_publications_user_fk')->references(['id', 'establishment_id'])->on('users')->restrictOnDelete();
            $t->timestamp('published_at');
            $t->timestamp('replaced_at')->nullable();
            $t->unique(['device_id', 'number']);
            $t->index(['device_id', 'state']);
        });
    }

    public function down(): void
    {
        foreach (['tv_publications', 'tv_schedule_slots', 'tv_screens', 'tv_playlist_items', 'tv_playlists', 'tv_media'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
