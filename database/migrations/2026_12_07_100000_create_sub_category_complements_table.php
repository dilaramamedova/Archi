<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TZ «Tamamlayıcı məhsullar» (04.12.2026):
 * - §1 class-level complements («kafel → yapışqan, dərz doldurucu»): required or
 *   recommended, ordered, with a quantity rule (text and, optionally, a calculator
 *   consumption norm for the later «≈ N kg» step);
 * - §3 the specialty that installs a class («Laminat/parket ustası» for laminate) — the
 *   product page's specialists block shows only that trade, and hides when it is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_category_complements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_category_id')->constrained('sub_categories')->cascadeOnDelete();
            $table->foreignId('complement_sub_category_id')->constrained('sub_categories')->cascadeOnDelete();
            $table->string('kind', 16)->default('recommended'); // required | recommended
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('quantity_rule')->nullable();
            $table->foreignId('calculator_material_norm_id')->nullable()->constrained('calculator_material_norms')->nullOnDelete();
            $table->timestamps();

            $table->unique(['sub_category_id', 'complement_sub_category_id'], 'sub_category_complements_pair_unique');
        });

        Schema::table('sub_categories', function (Blueprint $table) {
            $table->foreignId('specialist_specialty_id')->nullable()->after('category_id')
                ->constrained('specialist_specialties')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sub_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('specialist_specialty_id');
        });
        Schema::dropIfExists('sub_category_complements');
    }
};
