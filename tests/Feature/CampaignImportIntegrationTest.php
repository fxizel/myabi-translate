<?php

namespace Tests\Feature;

use App\Domain\Devconf\Encoding;
use App\Domain\Devconf\FormatRegistry;
use App\Models\ImportBatch;
use App\Models\MyabiVersion;
use App\Models\Revision;
use App\Models\Term;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\GroupService;
use App\Services\ImportService;
use App\Services\IncidentListAssignment;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CampaignImportIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $participant;

    private User $validator;

    private MyabiVersion $version;

    private string $isolatedStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolatedStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'myabi-campaign-test-'.bin2hex(random_bytes(8));
        mkdir($this->isolatedStorage.'/app/private', 0700, true);
        $this->app->useStoragePath($this->isolatedStorage);
        foreach (['manager', 'participant', 'validator'] as $actor) {
            $role = $actor === 'participant' ? 'translator' : $actor;
            $this->$actor = User::factory()->create(['roles' => [$role => ['fr']], 'organization_id' => null]);
        }
        User::factory()->create(['is_technical' => true, 'active' => false]);
        $this->version = MyabiVersion::create(['number' => 'Synthetic-2026', 'released_at' => '2026-10-01', 'status' => 'current', 'created_by' => $this->manager->id, 'updated_by' => $this->manager->id]);
    }

    protected function tearDown(): void
    {
        if (isset($this->isolatedStorage) && dirname($this->isolatedStorage) === rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) && str_starts_with(basename($this->isolatedStorage), 'myabi-campaign-test-')) {
            File::deleteDirectory($this->isolatedStorage);
        }
        parent::tearDown();
    }

    private function import(array $rows, string $type = 'server'): ImportBatch
    {
        $format = FormatRegistry::get($type);
        $path = storage_path('app/private/input-'.bin2hex(random_bytes(8)).'.csv');
        $handle = fopen($path, 'wb');
        $write = fn (array $values) => fwrite($handle, Encoding::encode('"'.implode('";"', array_map(fn ($value) => str_replace('"', '""', $value), $values)).'"')."\r\n");
        $write($format->headers);
        foreach ($rows as $row) {
            $write(array_map(fn ($column) => $row[$column] ?? '', $format->headers));
        }
        fclose($handle);
        $service = app(ImportService::class);
        $import = $service->receive($path, $format->filename, ['type' => $type, 'version_id' => $this->version->id, 'organization_id' => null, 'source_kind' => 'publisher'], $this->manager);
        $service->analyze($import);
        $service->apply($import->fresh());

        return $import->fresh();
    }

    private function campaign(string $objective, array $terms)
    {
        return app(CampaignService::class)->create($this->manager, [
            'title' => 'Synthetic '.$objective, 'objective' => $objective, 'language' => 'fr',
            'assignee_ids' => [$this->participant->id], 'term_ids' => array_map(fn ($term) => $term->id, $terms),
        ]);
    }

    public function test_list_assignment_excludes_import_collisions_and_synchronizes_the_target_campaign(): void
    {
        $row = ['GROUPTYPE' => '014X', 'CODEVALUE' => 'A', 'TEXT_DE' => 'Synthetic'];
        $this->import([$row, ['CODEVALUE' => 'B'] + $row, ['CODEVALUE' => 'B', 'TEXT_DE' => 'Different'] + $row], 'incident');
        $group = app(GroupService::class)->create($this->manager, ['title' => 'Synthetic group']);
        $campaign = app(CampaignService::class)->create($this->manager, [
            'title' => 'Synthetic campaign', 'language' => 'fr', 'objective' => 'translation',
            'group_ids' => [$group->id], 'assignee_ids' => [$this->participant->id],
        ]);
        $service = app(IncidentListAssignment::class);
        [$report, $ids] = $service->simulate($group->id, ['014X']);
        self::assertSame(2, $report['totals']['total']);
        self::assertSame(1, $report['totals']['collisions']);
        self::assertSame([$campaign->id], array_column($report['campaigns'], 'id'));
        self::assertSame([Term::where('label', 'like', '014X / A /%')->sole()->id], $ids);
        self::assertSame(0, $campaign->participations()->count());
        $service->apply($group->id, ['014X'], $this->manager->id, $report['fingerprint'], fn () => null);
        self::assertSame($ids, $campaign->participations()->pluck('term_id')->all());
        self::assertSame($ids, $group->terms()->pluck('id')->all());
    }

    public function test_transfer_to_secondary_group_keeps_validations_proposals_revisions_and_completed_campaign(): void
    {
        $this->import([['GROUPTYPE' => '027X', 'CODEVALUE' => 'A', 'TEXT_DE' => 'Synthetic', 'TEXT_FR' => 'Translation']], 'incident');
        $term = Term::sole();
        $groups = app(GroupService::class);
        $from = $groups->create($this->manager, ['title' => 'Previous']);
        $primary = $groups->create($this->manager, ['title' => 'New']);
        $secondary = $groups->create($this->manager, ['title' => 'Processed']);
        $groups->assign($this->manager, $term, $from);
        $campaign = app(CampaignService::class)->create($this->manager, [
            'title' => 'Existing campaign', 'language' => 'fr', 'objective' => 'translation',
            'group_ids' => [$from->id], 'assignee_ids' => [$this->participant->id],
        ]);
        app(CampaignService::class)->start($this->manager, $campaign);
        $proposal = $term->proposals()->where('language', 'fr')->sole();
        app(WorkflowService::class)->decide($this->validator, $proposal, 'validate', $proposal->lock_version);
        self::assertSame('completed', $campaign->fresh()->status);
        $before = fn () => [
            $term->fresh()->validated, $term->revisions()->orderBy('id')->get()->toArray(),
            $proposal->fresh()->getAttributes(), $campaign->fresh()->getAttributes(),
            $campaign->participations()->sole()->getAttributes(), $campaign->events()->orderBy('id')->get()->toArray(),
        ];
        $work = $before();
        $service = app(IncidentListAssignment::class);
        [$report] = $service->simulate($primary->id, ['027X'], $secondary->id);
        self::assertSame('completed', $report['source_groups'][$from->id]['campaigns'][0]['status']);
        $service->apply($primary->id, ['027X'], $this->manager->id, $report['fingerprint'], fn () => null, $secondary->id);
        self::assertSame($secondary->id, $term->fresh()->term_group_id);
        self::assertSame($work, $before());
    }

    public function test_imported_pending_proposal_is_relevant_and_validation_confirms_its_campaign(): void
    {
        $this->import([['Name' => 'Synthetic.A', 'de_CH' => 'Reference A', 'fr_CH' => 'Translation A']]);
        $term = Term::firstOrFail();
        $proposal = $term->proposals()->where('language', 'fr')->firstOrFail();
        self::assertNotNull($proposal->context_fingerprint);
        $campaign = $this->campaign('translation', [$term]);
        $participation = $campaign->participations()->firstOrFail();
        self::assertSame($proposal->id, $participation->tracked_proposal_id);
        app(CampaignService::class)->start($this->manager, $campaign);
        app(WorkflowService::class)->decide($this->validator, $proposal, 'validate', $proposal->lock_version);
        self::assertSame('confirmed', $participation->fresh()->status);
        self::assertSame('completed', $campaign->fresh()->status);
        self::assertTrue($campaign->events()->where('action', 'confirmed_by_validation')->exists());
    }

    public function test_legacy_pending_proposal_uses_its_archived_source_lineage_only_when_context_matches(): void
    {
        $row = ['Name' => 'Synthetic.A', 'de_CH' => 'Reference A', 'fr_CH' => 'Translation A'];
        $this->import([$row]);
        $term = Term::firstOrFail();
        $second = $this->import([$row]);
        $presence = DB::table('import_rows')->where('import_id', $second->id)->first();
        $legacy = $term->replicate();
        $legacy->fill(['source_import_id' => $second->id, 'source_offset' => $presence->offset, 'source_length' => $presence->length]);
        $legacy->save();
        $revision = Revision::create(['term_id' => $legacy->id, 'number' => 1, 'version_id' => $this->version->id,
            'source_import_id' => $second->id, 'source_offset' => $presence->offset, 'source_length' => $presence->length,
            'validated' => [], 'metadata' => ['key' => $term->key, 'context' => $term->context],
            'origin' => 'import', 'origin_id' => $second->id, 'created_by' => $this->manager->id, 'created_at' => now()]);
        DB::table('term_consolidations')->insert(['legacy_term_id' => $legacy->id, 'common_term_id' => $term->id, 'metadata' => '{}', 'created_at' => now()]);
        DB::table('terms')->where('id', $legacy->id)->update(['consolidated_into_id' => $term->id]);
        $proposal = $term->proposals()->where('language', 'fr')->firstOrFail();
        $proposal->update(['legacy_term_id' => $legacy->id, 'import_id' => $second->id, 'context_fingerprint' => null]);

        self::assertTrue(app(CampaignService::class)->isRelevant($proposal->fresh(), $term->fresh()));
        self::assertNull($proposal->fresh()->context_fingerprint, 'Checking context must not rewrite historical proposals.');
        DB::table('revisions')->where('id', $revision->id)->update(['metadata' => json_encode(['key' => $term->key, 'context' => 'Different context'], JSON_THROW_ON_ERROR)]);
        self::assertFalse(app(CampaignService::class)->isRelevant($proposal->fresh(), $term->fresh()));
    }

    public function test_real_reimport_reexamines_open_confirmations_but_preserves_finished_history(): void
    {
        $this->import([
            ['Name' => 'Synthetic.A', 'de_CH' => 'Reference A', 'fr_CH' => 'Translation A'],
            ['Name' => 'Synthetic.B', 'de_CH' => 'Reference B', 'fr_CH' => 'Translation B'],
        ]);
        $terms = Term::orderBy('id')->get();
        foreach ($terms as $term) {
            $proposal = $term->proposals()->where('language', 'fr')->firstOrFail();
            app(WorkflowService::class)->decide($this->validator, $proposal, 'validate', $proposal->lock_version);
        }
        $term = $terms->first()->fresh();
        $open = $this->campaign('revision', $terms->all());
        $finished = $this->campaign('revision', [$term]);
        foreach ([$open, $finished] as $campaign) {
            app(CampaignService::class)->start($this->manager, $campaign);
            app(CampaignService::class)->confirm($this->participant, $campaign->fresh(), $term);
        }
        $this->import([
            ['Name' => 'Synthetic.A', 'de_CH' => 'Changed reference A', 'fr_CH' => 'Translation A'],
            ['Name' => 'Synthetic.B', 'de_CH' => 'Reference B', 'fr_CH' => 'Translation B'],
        ]);
        self::assertSame('to_process', $open->participations()->where('term_id', $term->id)->firstOrFail()->status);
        self::assertSame('confirmed', $finished->participations()->where('term_id', $term->id)->firstOrFail()->status);
        self::assertSame('completed', $finished->fresh()->status);
        self::assertTrue($open->events()->where('action', 'automatic_reexamination')->exists());
        self::assertTrue($finished->events()->where('action', 'confirmed_without_change')->exists());
    }

    public function test_source_change_detaches_stale_followed_proposal_without_cancelling_it(): void
    {
        $this->import([['Name' => 'Synthetic.A', 'de_CH' => 'Reference A', 'fr_CH' => 'Translation A']]);
        $term = Term::firstOrFail();
        $proposal = $term->proposals()->where('language', 'fr')->firstOrFail();
        $campaign = $this->campaign('translation', [$term]);
        app(CampaignService::class)->start($this->manager, $campaign);
        $this->import([['Name' => 'Synthetic.A', 'de_CH' => 'Changed reference', 'fr_CH' => 'Translation A']]);
        $participation = $campaign->participations()->firstOrFail();
        self::assertSame('to_process', $participation->status);
        self::assertNull($participation->tracked_proposal_id);
        self::assertSame('pending', $proposal->fresh()->status);
        self::assertFalse(app(CampaignService::class)->isRelevant($proposal->fresh(), $term->fresh()));
    }

    public function test_reimport_admits_group_member_when_its_target_cell_becomes_present(): void
    {
        $row = ['Form Type' => 'Synthetic', 'Form Template Name' => 'Generic', 'Control Name' => 'Label', 'Column Name' => 'Value',
            'Default Language' => 'de_CH', 'Default Label' => 'Reference', 'Language 1' => 'it_CH', 'Translation 1' => 'Italian value'];
        $this->import([$row], 'form');
        $term = Term::firstOrFail();
        $group = app(GroupService::class)->create($this->manager, ['title' => 'Synthetic forms']);
        app(GroupService::class)->assignTerms($this->manager, $group, [$term->id]);
        $campaign = app(CampaignService::class)->create($this->manager, ['title' => 'Waiting for target column', 'objective' => 'translation', 'language' => 'fr', 'group_ids' => [$group->id]]);
        self::assertSame(0, $campaign->metrics()['total']);
        self::assertSame(1, $campaign->admission_report['missing_column']);
        self::assertNull($campaign->first_admitted_at);
        $this->import([array_replace($row, ['Language 2' => 'fr_CH', 'Translation 2' => ''])], 'form');
        self::assertSame(1, $campaign->fresh()->metrics()['total']);
        self::assertNotNull($campaign->fresh()->first_admitted_at);
        self::assertSame('to_process', $campaign->participations()->firstOrFail()->status);
    }
}
