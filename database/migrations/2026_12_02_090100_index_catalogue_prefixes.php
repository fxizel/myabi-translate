<?php

use App\Domain\Devconf\FormatRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $values = ['key' => 'label', 'reference' => 'catalogue_primary_reference'];
        foreach (['de', 'fr', 'it', 'en'] as $language) {
            $cases = [];
            foreach (FormatRegistry::all() as $format) {
                $path = '$.'.json_encode($format->attributeNames[0], JSON_THROW_ON_ERROR).'.'.json_encode($language, JSON_THROW_ON_ERROR);
                $cases[] = "WHEN '$format->code' THEN '".str_replace("'", "''", $path)."'";
            }
            $values[$language] = 'JSON_VALUE(validated, CASE type '.implode(' ', $cases).' END)';
        }

        // Queries have at most 250 characters. Virtual columns keep the prefixes in the indexes only.
        $changes = [];
        foreach ($values as $name => $expression) {
            $column = 'catalogue_prefix_'.$name;
            $changes[] = "ADD COLUMN `$column` VARCHAR(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin AS (LEFT(LOWER($expression), 250)) VIRTUAL INVISIBLE";
            $changes[] = "ADD INDEX `{$column}_index` (`$column`(191))";
        }
        DB::statement('ALTER TABLE terms '.implode(', ', $changes));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $changes = [];
        foreach (['key', 'reference', 'de', 'fr', 'it', 'en'] as $name) {
            $column = 'catalogue_prefix_'.$name;
            $changes[] = "DROP INDEX `{$column}_index`";
            $changes[] = "DROP COLUMN `$column`";
        }
        DB::statement('ALTER TABLE terms '.implode(', ', $changes));
    }
};
