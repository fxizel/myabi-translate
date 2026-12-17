<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'term_states' => ['term_states_review_languages_index', ['review_languages']],
        'audit_events' => ['audit_events_entity_lookup_index', ['entity_type', 'entity_id']],
        'import_rows' => ['import_rows_import_collision_term_index', ['import_id', 'collision', 'term_id']],
        'proposals' => ['proposals_author_status_decided_index', ['author_id', 'status', 'decided_at']],
    ];

    public function up(): void
    {
        // Each ALTER commits independently on MariaDB. Resume after a partial migration.
        foreach (self::INDEXES as $table => [$name, $columns]) {
            if (Schema::hasIndex($table, $name)) {
                continue;
            }

            if (in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
                DB::statement("ALTER TABLE $table ADD INDEX $name (".implode(', ', $columns).'), ALGORITHM=INPLACE, LOCK=NONE');
            } else {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEXES) as $table => [$name]) {
            if (! Schema::hasIndex($table, $name)) {
                continue;
            }

            if (in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
                DB::statement("ALTER TABLE $table DROP INDEX $name, ALGORITHM=INPLACE, LOCK=NONE");
            } else {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
