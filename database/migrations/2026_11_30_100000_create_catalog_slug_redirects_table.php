<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renamed catalog slugs: an old ?group= / ?class= link answers 301 with the new slug,
 * and the card importer finds a class or group under its old slug (a fresh tree from
 * the classifier still has the old ones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // group | class
            $table->string('old_slug');
            $table->string('new_slug');
            $table->timestamps();
            $table->unique(['type', 'old_slug']);
            $table->index(['type', 'new_slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_slug_redirects');
    }
};
