<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'terms_group_canonical_index';

    public function up(): void
    {
        if (Schema::hasIndex('terms', self::INDEX)) {
            return;
        }

        // Cover both the groups on the current page and the canonical term filter.
        if (in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            DB::statement('ALTER TABLE terms ADD INDEX '.self::INDEX.' (term_group_id, consolidated_into_id), ALGORITHM=INPLACE, LOCK=NONE');

            return;
        }

        Schema::table('terms', fn (Blueprint $table) => $table->index(['term_group_id', 'consolidated_into_id'], self::INDEX));
    }

    public function down(): void
    {
        if (! Schema::hasIndex('terms', self::INDEX)) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            // InnoDB may have removed the implicit foreign key index when adding the covering index.
            $restore = Schema::hasIndex('terms', ['term_group_id'])
                ? ''
                : 'ADD INDEX terms_term_group_id_foreign (term_group_id), ';
            DB::statement('ALTER TABLE terms '.$restore.'DROP INDEX '.self::INDEX.', ALGORITHM=INPLACE, LOCK=NONE');

            return;
        }

        Schema::table('terms', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
    }
};
