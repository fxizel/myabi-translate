<?php

namespace Tests\Feature;

use App\Domain\Devconf\FormatRegistry;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\MyabiVersion;
use App\Models\Organisation;
use App\Models\Proposal;
use App\Models\Publication;
use App\Models\Term;
use App\Models\TermState;
use App\Models\User;
use App\Services\DailyDigestService;
use App\Services\SourceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\GuardedSchemaReset;
use Tests\TestCase;

class CatalogueStateTest extends TestCase
{
    use GuardedSchemaReset;
    use RefreshDatabase {
        refreshTestDatabase as private refreshUsingTransaction;
    }

    protected function refreshTestDatabase()
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $this->refreshUsingTransaction();
        }

        // Projection trigger DDL commits implicitly on MariaDB.
        $this->resetIsolatedTestSchema();
        $this->beforeApplicationDestroyed(function () {
            $this->resetIsolatedTestSchema();
            DB::disconnect();
        });
    }

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(RequireTwoFactor::class);
        $organization = Organisation::create(['code' => 'VD', 'name' => 'Vaud', 'active' => true]);
        $this->reader = User::factory()->create(['organization_id' => $organization->id, 'roles' => ['reader'], 'languages' => ['fr']]);
        $this->mock(SourceRecord::class)->shouldReceive('attributes')->andReturnUsing(function (Term $term) {
            return array_fill_keys(FormatRegistry::get($term->type)->attributeNames, ['reference' => 'Reference', 'translations' => [], 'columns' => ['fr' => 'fr_CH']]);
        });
        $this->actingAs($this->reader);
    }

    public function test_each_format_tracks_all_attributes_and_distinguishes_empty_zero_and_null(): void
    {
        foreach (FormatRegistry::all() as $format) {
            $validated = array_fill_keys($format->attributeNames, ['fr' => '0', 'de' => '', 'it' => null]);
            $term = $this->term($format->code, $validated, [$format->attributeNames[0] => ['fr' => true, 'en' => false]]);
            $state = TermState::findOrFail($term->id);
            self::assertSame(12, $state->missing_languages, $format->code);
            self::assertSame(3, $state->validated_languages, $format->code);
            self::assertSame(2, $state->review_languages, $format->code);
            self::assertSame(0, $state->published_languages, $format->code);
            self::assertTrue(TermState::matchingState('validated', 'fr')->whereKey($term->id)->exists());
            self::assertFalse(TermState::matchingState('missing', 'de')->whereKey($term->id)->exists());
        }
    }

    public function test_partial_multi_attribute_validation_can_match_missing_and_validated_filters(): void
    {
        $attributes = FormatRegistry::get('law')->attributeNames;
        $term = $this->term('law', [$attributes[1] => ['fr' => 'Traduction secondaire']]);
        foreach (['missing', 'validated'] as $state) {
            $response = $this->get('/terms?state='.$state.'&language=fr&type=law')->assertOk();
            self::assertSame([$term->id], $response->viewData('terms')->pluck('id')->all());
            self::assertSame(['law' => 1], $response->viewData('typeCounts')->all());
        }
        $term->update(['validated' => array_fill_keys($attributes, ['fr' => 'Traduction'])]);
        self::assertSame(0, $this->get('/terms?state=missing&language=fr&type=law')->assertOk()->viewData('terms')->total());
    }

    public function test_missing_filter_links_to_the_untranslated_secondary_attribute(): void
    {
        $this->reader->update(['locale' => 'fr']);
        $attributes = FormatRegistry::get('law')->attributeNames;
        $term = $this->term('law', [
            $attributes[0] => ['fr' => 'Motif validé'],
            $attributes[1] => ['it' => 'Justification italienne'],
            $attributes[2] => ['fr' => 'Recours validé'],
        ]);
        $this->term('law', array_fill_keys($attributes, ['fr' => 'Traduction validée']));
        $secondaryLink = '/terms/'.$term->id.'?language=fr#translation-1';

        $response = $this->get('/terms?state=missing&language=fr&type=law')->assertOk();
        self::assertSame([$term->id], $response->viewData('terms')->pluck('id')->all());
        self::assertSame(1, $response->viewData('terms')->total());
        $response->assertSee('Motif validé')->assertSee('badge badge-missing', false)
            ->assertSee($secondaryLink, false)->assertSee('Justification courte');
        $this->get('/terms?state=validated&language=fr&type=law')->assertOk()->assertDontSee($secondaryLink, false);
    }

    public function test_raw_sql_changes_obsolescence_and_rollback_keep_projection_coherent(): void
    {
        $term = $this->term('server');
        self::assertSame(15, TermState::findOrFail($term->id)->missing_languages);
        DB::table('terms')->where('id', $term->id)->update(['validated' => json_encode(['label' => ['fr' => 'Valeur']]), 'review_needed' => json_encode(['label' => ['fr' => true]])]);
        self::assertSame(2, TermState::findOrFail($term->id)->validated_languages);
        self::assertSame(2, TermState::findOrFail($term->id)->review_languages);
        DB::beginTransaction();
        DB::table('terms')->where('id', $term->id)->update(['obsolete' => true]);
        $obsolete = TermState::findOrFail($term->id);
        self::assertSame(0, $obsolete->validated_languages);
        self::assertSame(0, $obsolete->review_languages);
        self::assertSame(0, $obsolete->missing_languages);
        self::assertTrue($obsolete->obsolete);
        DB::rollBack();
        self::assertSame(2, TermState::findOrFail($term->id)->review_languages);
        $term->update(['review_needed' => ['label' => ['fr' => false, 'it' => 'true']]]);
        self::assertSame(0, TermState::findOrFail($term->id)->review_languages);
        $term->delete();
        self::assertFalse(TermState::whereKey($term->id)->exists());
    }

    public function test_pending_filter_returns_only_rows_with_the_pending_badge_in_the_selected_language(): void
    {
        $law = $this->term('law', ['Cause Text' => ['fr' => null], 'Legal Remedies' => ['fr' => 'Validé']], ['Cause Text' => ['fr' => false]]);
        $incident = $this->term('incident');
        $italian = $this->term('server');
        $secondaryOnly = $this->term('law');
        $replacement = $this->term('server', ['label' => ['fr' => '0']]);
        $review = $this->term('server', [], ['label' => ['fr' => true]]);
        $obsolete = $this->term('server');
        $obsolete->update(['obsolete' => true]);

        foreach ([[$law, 'Cause Text', 'fr'], [$incident, 'TEXT', 'fr'], [$italian, 'label', 'it'],
            [$secondaryOnly, 'Short Justification', 'fr'], [$replacement, 'label', 'fr'], [$review, 'label', 'fr'], [$obsolete, 'label', 'fr']] as [$term, $attribute, $language]) {
            Proposal::create(['term_id' => $term->id, 'attribute' => $attribute, 'language' => $language,
                'value' => 'Synthetic proposal', 'value_hash' => hash('sha256', 'Synthetic proposal'), 'status' => 'pending',
                'author_id' => $this->reader->id, 'anomalies' => [], 'edit_history' => []]);
        }

        $french = $this->get('/terms?state=pending&language=fr')->assertOk();
        self::assertEqualsCanonicalizing([$law->id, $incident->id], $french->viewData('terms')->pluck('id')->all());
        self::assertSame(2, $french->viewData('terms')->total());
        self::assertSame(['law' => 1, 'incident' => 1], $french->viewData('typeCounts')->all());
        self::assertSame(['pending'], $french->viewData('terms')->pluck('current_state')->unique()->values()->all());
        self::assertSame([$italian->id], $this->get('/terms?state=pending&language=it')->assertOk()->viewData('terms')->pluck('id')->all());
    }

    public function test_published_filter_requires_current_revision_language_available_publication_and_version(): void
    {
        $version = $this->version('2026.2');
        $otherVersion = $this->version('2026.3');
        $publication = Publication::create(['version_id' => $version->id, 'number' => '2026.2-01', 'status' => 'published',
            'types' => ['server'], 'recipients' => [$this->reader->organization_id], 'created_by' => $this->reader->id, 'updated_by' => $this->reader->id]);
        $term = $this->term('server', ['label' => ['fr' => 'Publiée']]);
        // Publication uses bulk SQL markers; Eloquent events are not involved.
        DB::table('terms')->where('id', $term->id)->update(['last_publication_id' => $publication->id, 'last_published_revision' => 1]);
        self::assertSame(2, TermState::findOrFail($term->id)->published_languages);
        self::assertSame(1, TermState::matchingState('published', 'fr', $version->id)->count());
        self::assertSame(0, TermState::matchingState('published', 'it', $version->id)->count());
        self::assertSame(0, TermState::matchingState('published', 'fr', $otherVersion->id)->count());
        self::assertSame([$term->id], $this->get('/terms?state=published&language=fr')->assertOk()->viewData('terms')->pluck('id')->all());
        $publication->update(['status' => 'withdrawn']);
        self::assertSame(0, $this->get('/terms?state=published&language=fr')->assertOk()->viewData('terms')->total());
        $publication->update(['status' => 'published']);
        $term->update(['revision_no' => 2]);
        self::assertSame(0, TermState::findOrFail($term->id)->published_languages);
        self::assertSame(0, TermState::matchingState('published', 'fr')->count());
    }

    public function test_projection_backfill_and_state_routes_preserve_global_language_filters(): void
    {
        $common = $this->term('server', ['label' => ['fr' => 'FR']], ['label' => ['fr' => true]]);
        $own = $this->term('server', ['label' => ['it' => 'IT']], ['label' => ['it' => true]], $this->reader->organization_id);
        $foreign = Organisation::create(['code' => 'FR', 'name' => 'Fribourg', 'active' => true]);
        $external = $this->term('server', ['label' => ['fr' => 'External']], ['label' => ['fr' => true]], $foreign->id);
        DB::table('term_states')->delete();
        $migration = require database_path('migrations/2026_09_21_200000_create_compact_term_states.php');
        $migration->up();
        self::assertSame(3, TermState::count());
        self::assertSame([$common->id, $external->id], $this->get('/terms?state=review&language=fr')->assertOk()->viewData('terms')->pluck('id')->all());
        self::assertSame([$own->id], $this->get('/terms?state=validated&language=it')->assertOk()->viewData('terms')->pluck('id')->all());
        $common->update(['obsolete' => true]);
        self::assertSame([$common->id], $this->get('/terms?state=obsolete')->assertOk()->viewData('terms')->pluck('id')->all());
        self::assertSame(1, $this->get('/terms?state=review&language=fr')->assertOk()->viewData('terms')->total());
    }

    public function test_dashboard_review_count_is_global_and_ignores_obsolete_or_false_flags(): void
    {
        $this->term('server', [], ['label' => ['fr' => true]]);
        $this->term('server', [], ['label' => ['fr' => false]]);
        $this->term('server', [], ['label' => ['fr' => true]])->update(['obsolete' => true]);
        $foreign = Organisation::create(['code' => 'FR', 'name' => 'Fribourg', 'active' => true]);
        $this->term('server', [], ['label' => ['fr' => true]], $foreign->id);
        self::assertSame(2, $this->get('/')->assertOk()->viewData('stats')['review']);
        $this->reader->update(['roles' => ['manager' => ['fr']]]);
        self::assertSame(2, $this->get('/')->assertOk()->viewData('stats')['review']);
    }

    public function test_digest_and_dashboard_count_current_terms_once_and_review_filter_keeps_language_bits(): void
    {
        $this->reader->update(['roles' => ['manager' => ['fr']]]);
        $multiple = $this->term('law', [], ['Cause Text' => ['de' => true], 'Legal Remedies' => ['fr' => true, 'it' => true]]);
        $this->term('server', [], ['label' => ['de' => true]]);
        $this->term('server', [], ['label' => ['fr' => true]])->update(['consolidated_into_id' => $multiple->id]);
        $this->term('server', [], ['label' => ['fr' => true]])->update(['obsolete' => true]);
        $this->term('server', [], ['label' => ['fr' => 'true'], 'TEXT' => ['fr' => true]]);

        self::assertSame(2, $this->get('/')->assertOk()->viewData('stats')['review']);
        self::assertSame(2, app(DailyDigestService::class)->counts($this->reader)['review']);
        self::assertSame([$multiple->id], $this->get('/terms?state=review&language=fr')->assertOk()->viewData('terms')->pluck('id')->all());
        self::assertSame(0, $this->get('/terms?state=review&language=en')->assertOk()->viewData('terms')->total());
    }

    public function test_catalogue_indexes_support_partial_migration_and_rollback_without_changing_data(): void
    {
        $term = $this->term('server', [], ['label' => ['fr' => true]]);
        $migration = require database_path('migrations/2026_12_17_140000_index_catalogue_and_activity_queries.php');
        $indexes = [
            'term_states' => ['review_languages'],
            'audit_events' => ['entity_type', 'entity_id'],
            'import_rows' => ['import_id', 'collision', 'term_id'],
            'proposals' => ['author_id', 'status', 'decided_at'],
        ];
        foreach ($indexes as $table => $columns) {
            self::assertTrue(Schema::hasIndex($table, $columns));
        }
        Schema::table('import_rows', fn ($table) => $table->dropIndex('import_rows_import_collision_term_index'));
        $migration->up();
        self::assertTrue(Schema::hasIndex('import_rows', $indexes['import_rows']));
        $migration->down();
        $migration->down();
        foreach ($indexes as $table => $columns) {
            self::assertFalse(Schema::hasIndex($table, $columns));
        }
        self::assertTrue(Schema::hasIndex('audit_events', ['entity_type']));
        self::assertTrue(Schema::hasIndex('terms', ['term_group_id', 'consolidated_into_id']));
        $migration->up();
        foreach ($indexes as $table => $columns) {
            self::assertTrue(Schema::hasIndex($table, $columns));
        }
        self::assertSame(2, TermState::findOrFail($term->id)->review_languages);
    }

    private function version(string $number): MyabiVersion
    {
        return MyabiVersion::create(['number' => $number, 'released_at' => '2026-09-01', 'status' => 'preparation', 'created_by' => $this->reader->id, 'updated_by' => $this->reader->id]);
    }

    private function term(string $type, array $validated = [], array $review = [], ?int $organizationId = null): Term
    {
        $label = 'Synthetic '.bin2hex(random_bytes(5));

        return Term::create(['type' => $type, 'identity_hash' => hash('sha256', $type.$label), 'key' => [$label],
            'label' => $label, 'context' => '', 'source_text' => 'Reference', 'search_text' => $label.' Reference',
            'semantic_hash' => str_repeat('a', 64), 'source_hash' => str_repeat('b', 64), 'source_import_id' => 1,
            'source_offset' => 0, 'source_length' => 1, 'validated' => $validated, 'review_needed' => $review, 'revision_no' => 1,
            'created_by' => $this->reader->id, 'updated_by' => $this->reader->id]);
    }
}
