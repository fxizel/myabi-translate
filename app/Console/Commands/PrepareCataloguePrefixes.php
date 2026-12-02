<?php

namespace App\Console\Commands;

use App\Domain\Devconf\FormatRegistry;
use App\Models\Term;
use App\Services\OperationLock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareCataloguePrefixes extends Command
{
    protected $signature = 'referentiel:prepare-prefixes';

    protected $description = 'Prepare the main catalogue reference for existing terms';

    public function handle(OperationLock $lock): int
    {
        return $lock->run(function () {
            // NULL marks an unprepared term. An empty reference is a valid result.
            Term::whereNull('catalogue_primary_reference')->with('sourceImport')->chunkById(300, function ($terms) {
                DB::transaction(function () use ($terms) {
                    foreach ($terms as $term) {
                        $attribute = FormatRegistry::get($term->type)->attributeNames[0];
                        $reference = $term->attributesForDisplay()[$attribute]['reference'];
                        DB::table('terms')->where('id', $term->id)->update(['catalogue_primary_reference' => $reference]);
                    }
                });
            });
            $this->info('Catalogue prefixes prepared.');

            return self::SUCCESS;
        }, true);
    }
}
