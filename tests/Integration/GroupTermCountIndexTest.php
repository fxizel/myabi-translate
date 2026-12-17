<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseMigrations;
use Tests\TestCase;

class GroupTermCountIndexTest extends TestCase
{
    use IsolatedDatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Requires InnoDB foreign key indexes.');
        }
    }

    public function test_group_count_index_can_be_rolled_back_without_losing_the_group_foreign_key(): void
    {
        $migration = require database_path('migrations/2026_12_17_120000_index_group_term_counts.php');
        $columns = ['term_group_id', 'consolidated_into_id'];
        self::assertTrue(Schema::hasIndex('terms', $columns));

        $migration->down();
        $migration->down();
        self::assertFalse(Schema::hasIndex('terms', $columns));
        self::assertTrue(Schema::hasIndex('terms', ['term_group_id']));
        self::assertTrue(Schema::hasForeignKey('terms', ['term_group_id']));

        $migration->up();
        $migration->up();
        self::assertTrue(Schema::hasIndex('terms', $columns));
        self::assertTrue(Schema::hasForeignKey('terms', ['term_group_id']));
    }
}
