<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Term;
use App\Models\TermGroup;
use App\Models\User;
use App\Services\GroupService;
use App\Services\IncidentListAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AssignIncidentListsTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private User $actor;

    private TermGroup $group;

    private array $options;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/lists-'.bin2hex(random_bytes(8)));
        File::makeDirectory($this->directory, 0700, true);
        $this->app->useStoragePath($this->directory);
        $this->actor = User::factory()->create(['roles' => ['manager']]);
        $this->group = app(GroupService::class)->create($this->actor, ['title' => 'Synthetic target']);
        $this->options = ['--fichier' => storage_path('input.csv'), '--groupe' => $this->group->id];
        file_put_contents(storage_path('input.csv'), "\xEF\xBB\xBFListe de codes myABI\r\n\" 07Z \"\r\n");
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    private function term(string $code, string $value, array $overrides = []): Term
    {
        $key = [$code, $value, '', ''];
        $hash = hash('sha256', json_encode(['incident', $key]));

        return Term::create($overrides + [
            'type' => 'incident', 'identity_hash' => $hash, 'raw_identity_hash' => $hash,
            'key' => $key, 'context' => $code, 'label' => implode(' / ', $key),
            'source_text' => '07Z / reference', 'search_text' => 'Synthetic',
            'semantic_hash' => $hash, 'source_hash' => $hash, 'validated' => [], 'review_needed' => [],
            'source_import_id' => 1, 'source_offset' => 0, 'source_length' => 1,
            'created_by' => $this->actor->id, 'updated_by' => $this->actor->id,
        ]);
    }

    private function simulate(): array
    {
        $status = Artisan::call('referentiel:affecter-listes', $this->options);
        $output = Artisan::output();
        self::assertSame(0, $status, $output);
        self::assertStringNotContainsString('07Z', $output);
        self::assertStringNotContainsString('Synthetic', $output);
        self::assertSame(1, preg_match('~reports/(listes-[\w-]+\.json)~', $output, $m));

        return json_decode(file_get_contents(storage_path('app/private/reports/'.$m[1])), true, flags: JSON_THROW_ON_ERROR);
    }

    private function writeOptions(array $report): array
    {
        return ['--appliquer' => true, '--gestionnaire' => $this->actor->id, '--empreinte' => $report['fingerprint']] + $this->options;
    }

    public function test_private_dry_run_exact_codes_and_only_new_eligible_terms_are_assigned_once(): void
    {
        $other = app(GroupService::class)->create($this->actor, ['title' => 'Synthetic previous']);
        $term = $this->term('07Z', 'A', ['validated' => ['TEXT' => ['fr' => 'Existing']]]);
        $conflict = $this->term('07Z', 'B', ['term_group_id' => $other->id]);
        $this->term('07Z', 'C', ['term_group_id' => $this->group->id]);
        $this->term('07Z', 'D', ['obsolete' => true]);
        $this->term('07Z', 'A', ['consolidated_into_id' => $term->id]);
        $this->term('07Z', 'E', ['type' => 'server']);
        foreach (['07Z1', '7Z', '07z', ' 07Z'] as $code) {
            $this->term($code, 'A');
        }
        $generation = DB::table('catalogue_state')->value('generation');
        $report = $this->simulate();
        self::assertTrue($report['simulation']);
        self::assertSame('07Z', $report['lists'][0]['code']);
        self::assertSame(['total' => 4, 'ungrouped' => 2, 'already' => 1, 'conflicts' => 1, 'obsolete' => 1,
            'collisions' => 0, 'inconsistent' => 0, 'eligible' => 1, 'already_secondary' => 0, 'transferable' => 0, 'missing' => 0], $report['totals']);
        self::assertSame([$other->id => 1], $report['other_groups']);
        self::assertNull($term->fresh()->term_group_id);
        self::assertSame($generation, DB::table('catalogue_state')->value('generation'));
        self::assertSame(0, AuditEvent::count());
        $this->artisan('referentiel:affecter-listes', $this->writeOptions($report))->assertSuccessful();
        self::assertSame($this->group->id, $term->fresh()->term_group_id);
        self::assertSame($term->validated, $term->fresh()->validated);
        self::assertSame($other->id, $conflict->fresh()->term_group_id);
        self::assertSame(2, $this->group->terms()->count());
        self::assertSame(0, $this->simulate()['totals']['eligible']);
        self::assertSame([$term->id], AuditEvent::sole()->after_values['term_ids']);
    }

    public function test_secondary_group_only_receives_reviewed_conflicts_and_keeps_work_and_original_memberships_in_audit(): void
    {
        $groups = app(GroupService::class);
        $previous = $groups->create($this->actor, ['title' => 'Previous']);
        $secondary = $groups->create($this->actor, ['title' => 'Processed']);
        $kept = $this->term('07Z', 'A', ['term_group_id' => $this->group->id])->fresh();
        $done = $this->term('07Z', 'B', ['term_group_id' => $secondary->id])->fresh();
        $move = $this->term('07Z', 'C', ['term_group_id' => $previous->id, 'validated' => ['TEXT' => ['fr' => 'Synthetic']]]);
        $free = $this->term('07Z', 'D');
        $old = $this->term('07Z', 'E', ['term_group_id' => $previous->id, 'obsolete' => true]);
        $elsewhere = $this->term('08Z', 'F', ['term_group_id' => $previous->id]);
        $default = $this->simulate();
        $this->options['--groupe-conflits'] = $secondary->id;
        $this->artisan('referentiel:affecter-listes', $this->writeOptions($default))->assertFailed();
        $report = $this->simulate();
        self::assertSame(1, $report['totals']['eligible']);
        self::assertSame(1, $report['totals']['transferable']);
        self::assertSame(1, $report['totals']['already_secondary']);
        self::assertSame(1, $report['totals']['already']);
        self::assertSame(2, $report['other_groups'][$previous->id]);
        self::assertSame($previous->id, $move->fresh()->term_group_id);
        self::assertNull($free->fresh()->term_group_id);
        $this->travel(1)->minute();
        $this->artisan('referentiel:affecter-listes', $this->writeOptions($report))->assertSuccessful();
        self::assertSame($kept->getAttributes(), $kept->fresh()->getAttributes());
        self::assertSame($done->getAttributes(), $done->fresh()->getAttributes());
        self::assertSame($secondary->id, $move->fresh()->term_group_id);
        self::assertSame($move->validated, $move->fresh()->validated);
        self::assertSame($this->group->id, $free->fresh()->term_group_id);
        self::assertSame($previous->id, $old->fresh()->term_group_id);
        self::assertSame($previous->id, $elsewhere->fresh()->term_group_id);
        $event = AuditEvent::where('entity_id', $secondary->id)->sole();
        self::assertSame($previous->id, $event->before_values['term_group_id']);
        self::assertSame([$move->id], $event->after_values['term_ids']);
        $again = $this->simulate();
        self::assertSame(0, $again['totals']['eligible'] + $again['totals']['transferable']);
    }

    public function test_conflict_destination_must_be_distinct_active_and_unchanged(): void
    {
        $this->artisan('referentiel:affecter-listes', $this->options + ['--groupe-conflits' => $this->group->id])->assertExitCode(2);
        $this->artisan('referentiel:affecter-listes', $this->options + ['--groupe-conflits' => 'invalid'])->assertExitCode(2);
        $other = app(GroupService::class)->create($this->actor, ['title' => 'Previous']);
        $secondary = app(GroupService::class)->create($this->actor, ['title' => 'Processed']);
        $free = $this->term('07Z', 'A');
        $move = $this->term('07Z', 'B', ['term_group_id' => $other->id]);
        $this->options['--groupe-conflits'] = $secondary->id;
        $report = $this->simulate();
        $other->update(['title' => 'Renamed']);
        $this->artisan('referentiel:affecter-listes', $this->writeOptions($report))->assertFailed();
        $secondary->update(['archived_at' => now()]);
        $this->artisan('referentiel:affecter-listes', $this->options)->assertFailed();
        self::assertNull($free->fresh()->term_group_id);
        self::assertSame($other->id, $move->fresh()->term_group_id);
    }

    public function test_stale_plan_permissions_and_conflicting_options_refuse_writes(): void
    {
        $term = $this->term('07Z', 'A');
        $options = $this->writeOptions($this->simulate());
        $reader = User::factory()->create(['roles' => ['reader']]);
        $this->artisan('referentiel:affecter-listes', ['--simulation' => true] + $options)->assertExitCode(2);
        $this->artisan('referentiel:affecter-listes', ['--appliquer' => true] + $this->options)->assertExitCode(2);
        $this->artisan('referentiel:affecter-listes', ['--gestionnaire' => $reader->id] + $options)->assertFailed();
        $this->term('07Z', 'B');
        $this->artisan('referentiel:affecter-listes', $options)->assertFailed();
        $this->group->update(['archived_at' => now()]);
        $this->artisan('referentiel:affecter-listes', $this->options)->assertFailed();
        self::assertNull($term->fresh()->term_group_id);
        self::assertSame(0, AuditEvent::count());
    }

    public function test_invalid_files_inconsistent_context_missing_lists_and_duplicate_identities(): void
    {
        foreach (["code\n", "bad\n07Z\n", "code\n07Z\n 07Z\n", "code\n07Z;B\n", "code\n\n", "code\n07Z,9\n"] as $csv) {
            file_put_contents(storage_path('input.csv'), $csv);
            $this->artisan('referentiel:affecter-listes', $this->options)->assertFailed();
        }
        file_put_contents(storage_path('input.csv'), "GROUPTYPE\n07Z\n0\n");
        $this->term('07Z', 'A', ['context' => 'other']);
        $this->term('different', 'B', ['context' => '07Z']);
        $report = $this->simulate();
        self::assertSame(2, $report['totals']['inconsistent']);
        self::assertSame(1, $report['totals']['missing']);
        $this->artisan('referentiel:affecter-listes', $this->writeOptions($report))->assertFailed();
        $this->term('07Z', 'A');
        $this->artisan('referentiel:affecter-listes', $this->options)->assertFailed();
    }

    public function test_second_batch_never_overwrites_a_concurrent_assignment_and_can_resume(): void
    {
        $other = app(GroupService::class)->create($this->actor, ['title' => 'Previous']);
        for ($i = 0; $i < 502; $i++) {
            $last = $this->term('07Z', (string) $i);
        }
        $service = app(IncidentListAssignment::class);
        try {
            $service->apply($this->group->id, ['07Z'], $this->actor->id, $this->simulate()['fingerprint'],
                fn () => $last->update(['term_group_id' => $other->id]));
            self::fail('Concurrent change should stop the second batch.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('modifiée', $e->getMessage());
        }
        self::assertSame(500, $this->group->terms()->count());
        self::assertSame($other->id, $last->fresh()->term_group_id);
        $report = $this->simulate();
        self::assertSame(1, $report['totals']['eligible']);
        $this->artisan('referentiel:affecter-listes', $this->writeOptions($report))->assertSuccessful();
        self::assertSame(501, $this->group->terms()->count());
    }
}
