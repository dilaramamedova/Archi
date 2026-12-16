<?php

use App\Models\Translation;
use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pre-launch QA (16.12.2026), the data half of the fixes:
 * - the copy the fixes added (qa_*_translations.php data files);
 * - phones stored in one form (+994XXXXXXXXX) so login by phone finds the account however
 *   it is typed — a number that would collide with another account's is left as it was;
 * - catalog names that existed only in Azerbaijani (ru / en were the az text): sections,
 *   groups, classes, attribute names and option labels get ru / en from
 *   catalog_names_translations.php where ru / en are still the az text or empty.
 */
return new class extends Migration
{
    public const COPY_FILES = ['qa_main_translations', 'qa_auth_translations', 'qa_specialists_translations', 'qa_seller_translations'];

    public function up(): void
    {
        foreach (self::COPY_FILES as $file) {
            $path = database_path("seeders/data/{$file}.php");
            if (! is_file($path)) {
                continue;
            }
            foreach (require $path as $group => $items) {
                foreach ($items as $key => $value) {
                    Translation::updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
                }
            }
        }
        Translation::clearCache();

        foreach (DB::table('users')->whereNotNull('phone')->get(['id', 'phone']) as $user) {
            $normalized = Phone::normalize($user->phone);
            if ($normalized === null || $normalized === $user->phone) {
                continue;
            }
            if (DB::table('users')->where('phone', $normalized)->where('id', '!=', $user->id)->exists()) {
                continue;
            }
            DB::table('users')->where('id', $user->id)->update(['phone' => $normalized]);
        }

        $names = database_path('seeders/data/catalog_names_translations.php');
        if (is_file($names)) {
            $dictionary = require $names;
            foreach ([['categories', 'name'], ['sub_categories', 'name'], ['attributes', 'name'], ['attribute_options', 'value']] as [$table, $column]) {
                DB::table($table)->select(['id', $column])->orderBy('id')->chunkById(1000, function ($rows) use ($table, $column, $dictionary) {
                    foreach ($rows as $row) {
                        $value = json_decode((string) $row->{$column}, true);
                        $az = is_array($value) ? trim((string) ($value['az'] ?? '')) : '';
                        if ($az === '' || ! isset($dictionary[$az])) {
                            continue;
                        }
                        $changed = false;
                        foreach (['ru' => 0, 'en' => 1] as $locale => $i) {
                            $current = trim((string) ($value[$locale] ?? ''));
                            if ($current === '' || $current === $az) {
                                $value[$locale] = $dictionary[$az][$i];
                                $changed = true;
                            }
                        }
                        if ($changed) {
                            DB::table($table)->where('id', $row->id)->update([$column => json_encode($value, JSON_UNESCAPED_UNICODE)]);
                        }
                    }
                });
            }
            \App\Support\VersionedCache::flushAll();
        }
    }

    public function down(): void
    {
        // Data fixes stay.
    }
};
