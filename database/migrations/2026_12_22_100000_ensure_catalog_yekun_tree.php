<?php

use App\Support\CatalogTree;
use Illuminate\Database\Migrations\Migration;

/**
 * TZ «Kataloq — yekun» §0: the 2 sections, 20 groups and 60 classes the admin created on
 * prod (11–16.12.2026). Prod already has them — nothing changes there; a local or test
 * database gets the same tree by slug, so the cards (§3) have somewhere to go.
 */
return new class extends Migration
{
    public function up(): void
    {
        CatalogTree::ensure(require database_path('seeders/data/catalog_yekun_tree.php'));
    }

    public function down(): void
    {
        // Admin-owned rows: never removed by a rollback.
    }
};
