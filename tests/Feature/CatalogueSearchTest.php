<?php

namespace Tests\Feature;

use App\Domain\Devconf\FormatRegistry;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\Organisation;
use App\Models\Proposal;
use App\Models\Term;
use App\Models\User;
use App\Services\CatalogueSearch\Profile;
use App\Services\SourceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogueSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(RequireTwoFactor::class);
        $organization = Organisation::create(['code' => 'VD', 'name' => 'Vaud', 'active' => true]);
        $this->reader = User::factory()->create(['organization_id' => $organization->id, 'roles' => ['reader'], 'languages' => ['fr']]);
        $this->mock(SourceRecord::class)->shouldReceive('attributes')->andReturnUsing(fn (Term $term) => [
            FormatRegistry::get($term->type)->attributeNames[0] => [
                'reference' => $term->catalogue_primary_reference ?? $term->source_text, 'translations' => [], 'columns' => ['fr' => 'fr_CH'],
            ],
        ]);
        $this->actingAs($this->reader);
    }

    public function test_pagination_reuses_type_totals_and_has_stable_ties(): void
    {
        $ids = [];
        for ($i = 0; $i < 31; $i++) {
            $ids[] = $this->term('key-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), $i < 20 ? 'server' : 'mric')->id;
        }
        DB::enableQueryLog();
        $first = $this->get('/terms?per_page=10&sort=updated')->assertOk();
        $terms = $first->viewData('terms');
        self::assertSame(31, $terms->total());
        self::assertSame(['mric' => 11, 'server' => 20], $first->viewData('typeCounts')->all());
        self::assertSame(array_slice($ids, 0, 10), $terms->pluck('id')->all());
        $aggregateQueries = array_filter(DB::getQueryLog(), fn ($query) => str_contains(strtolower($query['query']), 'sum(case when type'));
        self::assertCount(1, $aggregateQueries);
        self::assertEmpty(array_filter(DB::getQueryLog(), fn ($query) => str_contains(strtolower($query['query']), 'count(*) as aggregate') && str_contains($query['query'], 'terms')));
        $second = $this->get('/terms?per_page=10&sort=updated&page=2')->assertOk()->viewData('terms');
        self::assertSame(array_slice($ids, 10, 10), $second->pluck('id')->all());
        self::assertSame(31, $second->total());
    }

    public function test_counts_and_pages_apply_the_same_global_prefix_filters(): void
    {
        $common = $this->term('Code Common');
        $own = $this->term('Code Own', organizationId: $this->reader->organization_id);
        $other = Organisation::create(['code' => 'FR', 'name' => 'Fribourg', 'active' => true]);
        $external = $this->term('Code External', organizationId: $other->id);
        $this->term('Other Code');
        $response = $this->get('/terms?q=code&search_mode=prefix&sort=key')->assertOk();
        self::assertSame([$common->id, $external->id, $own->id], $response->viewData('terms')->pluck('id')->all());
        self::assertSame(3, $response->viewData('terms')->total());
        self::assertSame(['server' => 3], $response->viewData('typeCounts')->all());
        $empty = $this->get('/terms?q=absent')->assertOk();
        self::assertSame(0, $empty->viewData('terms')->total());
        self::assertSame([], $empty->viewData('typeCounts')->all());
    }

    public function test_literal_like_symbols_are_not_query_wildcards(): void
    {
        $literal = $this->term('prefix%_literal');
        $this->term('prefixXYZliteral');
        $response = $this->get('/terms?'.http_build_query(['q' => 'prefix%_', 'search_mode' => 'prefix']))->assertOk();
        self::assertSame([$literal->id], $response->viewData('terms')->pluck('id')->all());
    }

    public function test_empty_filtered_catalogue_keeps_the_applied_options_and_can_reset_in_the_same_language(): void
    {
        $this->reader->update(['locale' => 'fr']);
        $term = $this->term('Visible term');

        $this->get('/terms?language=it&context=absent&per_page=10&sort=created')
            ->assertOk()
            ->assertSee('0 résultats')
            ->assertSee('Filtres complémentaires (3)')
            ->assertSee('option value="10" selected', false)
            ->assertSee('option value="created" selected', false)
            ->assertSee('href="'.route('terms.index', ['language' => 'it']).'" class="button"', false);

        $reset = $this->get('/terms?language=it')->assertOk();
        self::assertSame('it', $reset->viewData('language'));
        self::assertSame([$term->id], $reset->viewData('terms')->pluck('id')->all());
    }

    public function test_starts_with_checks_the_three_displayed_fields_and_the_target_language(): void
    {
        $key = $this->term('730 / 8000000 /  / ', 'incident');
        $middle = $this->term('01X / T000730 / 100 / X000123', 'incident');
        $reference = $this->term('Synthetic.Reference', reference: '730 / Référence de repli');
        $current = $this->term('Synthetic.Current', 'incident');
        $current->update(['validated' => ['TEXT' => ['fr' => '730 / Traduction'], 'SHORTTEXT' => ['it' => '730 / Attribut secondaire']]]);
        $other = $this->term('Synthetic.Other', 'incident');
        $other->update(['validated' => ['TEXT' => ['it' => '730 / Traduzione'], 'SHORTTEXT' => ['fr' => '730 / Attribut secondaire']]]);
        $proposal = $this->proposal($middle, 'fr');
        $proposal->update(['attribute' => 'TEXT', 'value' => '730 / Proposition']);

        $url = '/terms?search_mode=text_prefix&q=730+%2F';
        $response = $this->get($url)->assertOk()->assertSee('<mark>730 /</mark>', false)
            ->assertSee('value="text_prefix" selected', false)->assertDontSee('value="regex"', false);
        self::assertEqualsCanonicalizing([$key->id, $reference->id, $current->id], $response->viewData('terms')->pluck('id')->all());
        self::assertSame(['server' => 1, 'incident' => 2], $response->viewData('typeCounts')->all());
        self::assertSame([$key->id, $other->id], $this->get($url.'&language=it&type=incident&sort=key')->assertOk()->viewData('terms')->pluck('id')->all());
        self::assertSame([$key->id], $this->get('/terms?search_mode=prefix&q=730+%2F&type=incident')->assertOk()->viewData('terms')->pluck('id')->all());
        self::assertEqualsCanonicalizing([$key->id, $middle->id], $this->get('/terms?q=730+%2F&type=incident')->assertOk()->viewData('terms')->pluck('id')->all());
    }

    public function test_starts_with_preserves_outer_spaces_and_literal_symbols_across_pages(): void
    {
        $ids = [];
        for ($i = 0; $i < 12; $i++) {
            $ids[] = $this->term(' Élan /%_! '.str_pad((string) $i, 2, '0', STR_PAD_LEFT))->id;
        }
        $this->term('Élan /%_! Sans espace initial');
        $this->term(' Élan /%_!Sans espace final');
        $this->term(' Elan /%_! Sans accent');
        $this->term(' Élan /ABC! Sans signes');
        $url = '/terms?'.http_build_query(['q' => ' éLAN /%_! ', 'search_mode' => 'text_prefix', 'per_page' => 10, 'sort' => 'key']);

        $first = $this->get($url)->assertOk();
        self::assertSame(' éLAN /%_! ', $first->viewData('prefixQuery'));
        self::assertSame(12, $first->viewData('terms')->total());
        self::assertSame(array_slice($ids, 0, 10), $first->viewData('terms')->pluck('id')->all());
        $next = $first->viewData('terms')->nextPageUrl();
        self::assertStringContainsString('search_mode=text_prefix', $next);
        self::assertSame(array_slice($ids, 10), $this->get($next)->assertOk()->viewData('terms')->pluck('id')->all());
    }

    public function test_starts_with_does_not_report_partial_results_before_preparation(): void
    {
        $term = $this->term('Synthetic.Legacy', reference: 'Repli importé');
        $empty = $this->term('Synthetic.Empty', reference: '');
        DB::table('terms')->whereIn('id', [$term->id, $empty->id])->update(['catalogue_primary_reference' => null]);

        $url = '/terms?search_mode=text_prefix&q=Repli';
        $this->get($url)->assertStatus(503)->assertSee(__('search.prefix_not_prepared'))->assertDontSee('data-catalogue-result-id', false);
        $this->get('/terms?q=Legacy')->assertOk();
        $this->artisan('referentiel:prepare-prefixes')->assertSuccessful();
        $this->artisan('referentiel:prepare-prefixes')->assertSuccessful();

        self::assertSame([$term->id], $this->get($url)->assertOk()->viewData('terms')->pluck('id')->all());
        self::assertSame('', $empty->fresh()->catalogue_primary_reference);
        self::assertSame($term->updated_at->toDateTimeString(), $term->fresh()->updated_at->toDateTimeString());
    }

    public function test_projection_tracks_raw_sql_writes_and_transaction_rollback(): void
    {
        $term = $this->term('Original');
        self::assertSame('Original Reference', DB::table('term_search')->where('term_id', $term->id)->value('search_text'));
        DB::table('terms')->where('id', $term->id)->update(['search_text' => 'A manual translation and comment']);
        $found = $this->get('/terms?q=manual')->assertOk()->viewData('terms');
        self::assertSame([$term->id], $found->pluck('id')->all());
        DB::beginTransaction();
        DB::table('terms')->where('id', $term->id)->update(['search_text' => 'Uncommitted draft']);
        self::assertSame('Uncommitted draft', DB::table('term_search')->where('term_id', $term->id)->value('search_text'));
        DB::rollBack();
        self::assertSame('A manual translation and comment', DB::table('term_search')->where('term_id', $term->id)->value('search_text'));
        $term->delete();
        self::assertFalse(DB::table('term_search')->where('term_id', $term->id)->exists());
    }

    public function test_quoted_exact_phrase_preserves_word_order_and_literal_symbols(): void
    {
        $phrase = $this->term('A literal 50%_value phrase');
        $this->term('A literal 50percent value phrase');
        $response = $this->get('/terms?'.http_build_query(['q' => '"literal 50%_value"']))->assertOk();
        self::assertSame([$phrase->id], $response->viewData('terms')->pluck('id')->all());
        self::assertSame(0, $this->get('/terms?'.http_build_query(['q' => '"phrase literal"']))->assertOk()->viewData('terms')->total());
    }

    public function test_text_probe_keeps_the_exact_totals_and_pages_on_mariadb(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The text probe uses MariaDB statement limits.');
        }

        $ids = [];
        for ($i = 0; $i < 12; $i++) {
            $ids[] = $this->term('Sample text '.$i, $i < 8 ? 'server' : 'mric')->id;
        }
        $this->term('Sample text legacy')->update(['consolidated_into_id' => $ids[0]]);
        $this->term('Different text');
        $url = '/terms?q=sample&per_page=10&sort=updated';
        foreach ([0, 13, 1] as $limit) {
            config(['catalogue-search.text_probe_limit' => $limit]);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $first = $this->get($url)->assertOk();
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();
            $probes = array_filter($queries, fn ($sql) => str_starts_with($sql, 'SET STATEMENT max_statement_time'));
            self::assertCount($limit > 0 ? 1 : 0, $probes);
            $forcedSort = array_filter($queries, fn ($sql) => str_contains(strtolower($sql), 'force index (terms_updated_page_index)'));
            self::assertCount($limit === 13 ? 0 : 1, $forcedSort);
            self::assertSame(12, $first->viewData('terms')->total());
            self::assertSame(['mric' => 4, 'server' => 8], $first->viewData('typeCounts')->all());
            self::assertSame(array_slice($ids, 0, 10), $first->viewData('terms')->pluck('id')->all());
            self::assertSame(array_slice($ids, 10), $this->get($url.'&page=2')->assertOk()->viewData('terms')->pluck('id')->all());
        }
    }

    public function test_approximate_index_status_is_visible_and_can_be_checked_from_the_cli(): void
    {
        $this->get('/terms')->assertOk()->assertSee(__('search.index_not_initialized'));
        $this->artisan('referentiel:catalogue-search-status')->expectsOutput('not_prepared')->assertExitCode(1);

        DB::table('catalogue_search_state')->where('id', 1)->update([
            'references_ready' => true, 'ready' => true, 'active_generation' => 1, 'normalization_version' => Profile::VERSION,
        ]);
        $this->get('/terms')->assertOk()->assertDontSee(__('search.index_not_initialized'))->assertDontSee(__('search.service_unavailable'));
        $this->artisan('referentiel:catalogue-search-status')->expectsOutput('ready')->assertExitCode(0);

        DB::table('catalogue_search_dirty')->insert(['term_id' => 1, 'mutation_no' => 1]);
        $this->get('/terms')->assertOk()->assertSee(__('search.service_unavailable'));
        $this->artisan('referentiel:catalogue-search-status')->expectsOutput('unavailable')->assertExitCode(1);
    }

    public function test_pending_counts_terms_once_and_preserves_language_scope_and_decision_changes(): void
    {
        $common = $this->term('Common pending');
        $own = $this->term('Own pending', organizationId: $this->reader->organization_id);
        $foreign = Organisation::create(['code' => 'FR', 'name' => 'Fribourg', 'active' => true]);
        $private = $this->term('Private pending', organizationId: $foreign->id);
        $first = $this->proposal($common, 'fr');
        $duplicate = $this->proposal($common, 'fr');
        $italian = $this->proposal($own, 'it');
        $this->proposal($private, 'fr');
        $response = $this->get('/terms?state=pending&language=fr')->assertOk();
        self::assertSame([$common->id, $private->id], $response->viewData('terms')->pluck('id')->all());
        self::assertSame(['server' => 2], $response->viewData('typeCounts')->all());
        self::assertSame([$own->id], $this->get('/terms?state=pending&language=it')->assertOk()->viewData('terms')->pluck('id')->all());
        $first->update(['status' => 'validated']);
        self::assertSame(2, $this->get('/terms?state=pending&language=fr')->assertOk()->viewData('terms')->total());
        $duplicate->update(['status' => 'rejected']);
        self::assertSame(1, $this->get('/terms?state=pending&language=fr')->assertOk()->viewData('terms')->total());
        $italian->update(['language' => 'fr']);
        self::assertSame([$own->id, $private->id], $this->get('/terms?state=pending&language=fr')->assertOk()->viewData('terms')->pluck('id')->all());
        $this->reader->update(['roles' => ['manager']]);
        $this->actingAs($this->reader->fresh());
        $managed = $this->get('/terms?state=pending&language=fr')->assertOk()->viewData('terms');
        self::assertSame([$own->id, $private->id], $managed->pluck('id')->all());
        self::assertSame(2, $managed->total());
    }

    private function proposal(Term $term, string $language): Proposal
    {
        return Proposal::create(['term_id' => $term->id, 'attribute' => 'label', 'language' => $language,
            'value' => 'Synthetic pending', 'value_hash' => hash('sha256', 'Synthetic pending'), 'status' => 'pending',
            'author_id' => $this->reader->id, 'organization_id' => $this->reader->organization_id, 'anomalies' => [], 'edit_history' => []]);
    }

    private function term(string $label, string $type = 'server', ?int $organizationId = null, string $reference = 'Reference'): Term
    {
        return Term::create(['type' => $type, 'identity_hash' => hash('sha256', $type.$label), 'key' => [$label],
            'label' => $label, 'context' => '', 'source_text' => $reference, 'catalogue_primary_reference' => $reference, 'search_text' => $label.' '.$reference,
            'semantic_hash' => str_repeat('a', 64), 'source_hash' => str_repeat('b', 64), 'source_import_id' => 1,
            'source_offset' => 0, 'source_length' => 1, 'validated' => [], 'review_needed' => [],
            'created_by' => $this->reader->id, 'updated_by' => $this->reader->id, 'created_at' => '2026-09-01 00:00:00', 'updated_at' => '2026-09-01 00:00:00']);
    }
}
