<?php

use App\Models\Category;
use App\Services\ProductCard\CardImporter;
use App\Services\ProductCard\CardValues;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ «Landşaft və abadlaşdırma» (02.12.2026), after the slug renames (2026_12_03_110000):
 * - §2 each card asks only its own services (no «Əkin xidməti» on a pool robot);
 * - §3 pack quantity, load and filter media show their unit beside the figure («10 ədəd»,
 *   «150 kg»); «Qalınlıq» on slabs, kerbs and decking, «Hündürlük» elsewhere instead of
 *   «Hündürlük / qalınlıq»; «sm» instead of «cm» (the site's spelling) and the ready-made
 *   pool in mm; «…, minimum / maksimum» in ru / en too, «İş nöqtəsində sərf / basqı».
 * Names in landsaft.php are the ones in the client's admin (checked 03.12.2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('attribute_sub_category')->where('unit', 'cm')->update(['unit' => 'sm']);

        // A fresh database has no catalog tree yet — ProductCardSeeder imports later.
        if (Category::query()->where('slug', 'landsaft-ve-abadlasdirma')->whereNull('parent_id')->exists()) {
            app(CardImporter::class)->importFile('landsaft');
        }

        CardValues::fillStored();
    }

    public function down(): void
    {
        // Card fixes stay.
    }
};
