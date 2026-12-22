<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ProductCard\CardImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * (Re)loads a section's product cards from database/seeders/data/product_cards/<file>.php.
 * Safe to run again after editing the file — see docs/product-cards.md.
 *
 * By default the import keeps admin changes (TZ «Kataloq — yekun» §2): names, groups,
 * switched-off classes, slugs and edited fields stay; new classes, fields and options
 * are added; the report lists both («+» added, «~» updated, «!» kept). `--dry-run`
 * shows that report without saving; `--force` rewrites everything from the file.
 */
class ImportProductCards extends Command
{
    protected $signature = 'product-cards:import
        {file : Card file name, e.g. doseme}
        {--dry-run : Show what would change, save nothing}
        {--force : Overwrite admin changes with the file (names, groups, activity, fields)}';

    protected $description = 'Load category product cards (parameters per class) from a data file';

    public function handle(CardImporter $importer): int
    {
        $importer->protect(! $this->option('force'));
        $dry = (bool) $this->option('dry-run');

        DB::beginTransaction();
        try {
            $log = $importer->importFile((string) $this->argument('file'));
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $dry ? DB::rollBack() : DB::commit();

        foreach ($log as $line) {
            $this->line($line);
        }

        $count = fn (string $mark) => count(array_filter($log, fn ($l) => str_contains($l, " {$mark} ") || str_starts_with(ltrim($l), "{$mark} ")));
        $this->newLine();
        $this->info(sprintf('Added: %d · updated: %d · kept (admin): %d%s', $count('+'), $count('~'), $count('!'), $dry ? ' — dry run, nothing saved' : ''));

        return self::SUCCESS;
    }
}
