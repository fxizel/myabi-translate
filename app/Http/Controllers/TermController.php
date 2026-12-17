<?php

namespace App\Http\Controllers;

use App\Domain\Devconf\FormatRegistry;
use App\Models\AuditEvent;
use App\Models\ImportBatch;
use App\Models\MyabiVersion;
use App\Models\Organisation;
use App\Models\Proposal;
use App\Models\Term;
use App\Models\TermGroup;
use App\Models\TermState;
use App\Models\TranslationCampaign;
use App\Services\CatalogueSearch\ListUnavailable;
use App\Services\CatalogueSearch\PrefixSearch;
use App\Services\CatalogueSearch\Search;
use App\Services\SourceRecord;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TermController extends Controller
{
    public static function typeLabels(): array
    {
        return array_map(function ($format) {
            $key = 'catalogue.types.'.$format->code;

            return app('translator')->has($key) ? __($key) : $format->label;
        }, FormatRegistry::all());
    }

    public static function filters(): array
    {
        return ['types' => self::typeLabels(), 'versions' => MyabiVersion::orderByDesc('released_at')->get(), 'organizations' => Organisation::orderBy('code')->get()];
    }

    public function dashboard(Request $request)
    {
        $query = Term::visibleTo($request->user());
        $pending = Proposal::whereIn('status', Proposal::OPEN_STATUSES);
        if (! $request->user()->canManage()) {
            $pending->whereIn('language', $request->user()->canValidateAny() ? $request->user()->roleLanguages('validator') : $request->user()->roleLanguages('translator'));
        }

        return view('dashboard', [...self::filters(), 'stats' => ['terms' => $query->count(), 'pending' => $pending->count(), 'overdue' => (clone $pending)->where('created_at', '<=', now()->subDays(30))->count(),
            'review' => TermState::countCurrentForReview()],
            'imports' => $request->user()->canManage() ? ImportBatch::with('version', 'author')->latest()->limit(5)->get() : collect(),
            'currentVersion' => MyabiVersion::where('status', 'current')->first()]);
    }

    public function index(Request $request)
    {
        $now = microtime(true);
        $requestStarted = app()->runningInConsole() ? $now : (float) $request->server('REQUEST_TIME_FLOAT', $now);
        $frontStarted = $request->server('MYABI_REQUEST_STARTED_AT');
        if (is_numeric($frontStarted) && is_finite((float) $frontStarted) && (float) $frontStarted > 0) {
            // An internal FastCGI parameter includes upstream waiting; never trust an HTTP header.
            $requestStarted = min($requestStarted, (float) $frontStarted);
        }
        $started = hrtime(true) / 1e9 - max(0, $now - $requestStarted);
        $data = $request->validate(['type' => 'nullable|in:'.implode(',', array_keys(FormatRegistry::all())), 'language' => 'nullable|in:de,fr,it,en', 'q' => 'nullable|string|max:250',
            'version_id' => 'nullable|integer|exists:myabi_versions,id', 'context' => 'nullable|string|max:255', 'per_page' => 'nullable|integer|min:10|max:100',
            'state' => 'nullable|in:missing,pending,arbitration,validated,published,review,obsolete', 'sort' => 'nullable|in:key,updated,created', 'search_mode' => 'nullable|in:text,text_prefix,approximate,prefix,regex', 'group_id' => ['nullable', 'regex:/^(none|[1-9][0-9]*)$/'],
            'campaign_id' => 'nullable|integer|exists:translation_campaigns,id', 'approximate' => 'nullable|boolean']);
        $language = $data['language'] ?? 'fr';
        $state = $data['state'] ?? null;
        $mode = $data['search_mode'] ?? 'text';
        if ($mode === 'text' && ($data['approximate'] ?? false)) {
            $mode = 'approximate';
        }
        $approximate = $mode === 'approximate';
        $text = $data['q'] ?? '';
        $hasQuery = $request->filled('q');
        $prefixQuery = $mode === 'text_prefix' && $hasQuery ? $text : '';
        $quoted = str_starts_with($text, '"') && str_ends_with($text, '"');
        $literal = $quoted ? substr($text, 1, -1) : $text;
        $probeLimit = (int) config('catalogue-search.text_probe_limit');
        $probeText = $probeLimit > 0 && $mode === 'text' && mb_strlen($literal) >= 3
            && DB::getDriverName() === 'mariadb'
            && ! $request->anyFilled(['context', 'group_id', 'campaign_id', 'type', 'version_id', 'state']);
        if (($approximate || in_array($state, Proposal::OPEN_STATUSES, true) || ($hasQuery && in_array($mode, ['text', 'text_prefix'], true))) && DB::transactionLevel() === 0) {
            return app(Search::class)->snapshot(fn () => $this->index($request));
        }
        $searchInfo = null;
        $searchErrorMessage = null;
        $textIds = null;
        $query = Term::visibleTo($request->user())->with('sourceImport', 'lastPublication');
        if (($data['group_id'] ?? '') === 'none') {
            $query->whereNull('term_group_id');
        } elseif ($request->filled('group_id')) {
            $query->where('term_group_id', (int) $data['group_id']);
        }
        if ($request->filled('campaign_id')) {
            $campaign = TranslationCampaign::visibleTo($request->user())->findOrFail($data['campaign_id']);
            $query->whereIn('id', $campaign->participations()->where('active', true)->select('term_id'));
        }
        if ($request->filled('type')) {
            $query->where('type', $data['type']);
        }
        if ($request->filled('version_id')) {
            $query->whereIn('id', DB::table('import_rows')->join('import_batches', 'import_batches.id', '=', 'import_rows.import_id')->where('import_batches.version_id', $data['version_id'])->where('status', 'applied')->select('term_id'));
        }
        if ($request->filled('context')) {
            $query->where('context', $data['context']);
        }
        if ($hasQuery && ! $approximate && $mode !== 'text_prefix') {
            if ($mode === 'regex') {
                abort_unless($request->user()->canManage(), 403);
                if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'])) {
                    throw ValidationException::withMessages(['q' => __('ui.regex_mariadb')]);
                }
                if (@preg_match('~'.str_replace('~', '\~', $text).'~u', '') === false) {
                    throw ValidationException::withMessages(['q' => __('ui.regex_invalid')]);
                }
                $query->whereIn('id', DB::table('term_search')->select('term_id')->whereRaw('search_text REGEXP ?', [$text]));
            } else {
                $prefix = $mode === 'prefix' && ! $quoted;
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $literal);
                $pattern = ($prefix ? '' : '%').$escaped.'%';
                if ($prefix) {
                    $query->whereRaw("label LIKE ? ESCAPE '!'", [$pattern]);
                } else {
                    $matches = DB::table('term_search')->select('term_id')->whereRaw("search_text LIKE ? ESCAPE '!'", [$pattern]);
                    $textIds = $probeText ? $this->probeTextIds($matches, $probeLimit) : null;
                    if ($textIds === null) {
                        $query->whereIn('id', $matches);
                    } else {
                        $query->whereKey($textIds->all());
                    }
                }
            }
        }
        if ($state === 'pending') {
            $query->matchingPendingBadge($language);
        }
        if ($state === Proposal::ARBITRATION) {
            $query->matchingArbitrationBadge($language);
        }
        if (in_array($state, ['missing', 'validated', 'review', 'published', 'obsolete'])) {
            $query->whereIn('id', TermState::matchingState($state, $language, $request->filled('version_id') ? (int) $data['version_id'] : null)->select('id'));
        }
        if ($prefixQuery !== '') {
            $prefixSearch = app(PrefixSearch::class);
            if ($prefixSearch->hasUnpreparedReferences($query)) {
                $searchErrorMessage = 'prefix_not_prepared';
            } else {
                $prefixSearch->apply($query, $prefixQuery, $language);
            }
        }
        $sort = match ($data['sort'] ?? 'updated') {
            'key' => 'label','created' => 'created_at',default => 'updated_at'
        };
        $perPage = (int) ($data['per_page'] ?? 25);
        $page = LengthAwarePaginator::resolveCurrentPage();
        if ($searchErrorMessage !== null) {
            $ids = $typeCounts = collect();
        } elseif ($approximate && $hasQuery) {
            try {
                $searchInfo = app(Search::class)->search($query, $data, $page, $started);
                $ids = $searchInfo['ids'];
                $typeCounts = $searchInfo['typeCounts'];
            } catch (ListUnavailable) {
                $searchErrorMessage = 'baseline_unavailable';
                $ids = $typeCounts = collect();
            }
        } elseif ($textIds?->isEmpty()) {
            $ids = $typeCounts = collect();
        } else {
            // A single aggregate supplies the totals by type and paginator total.
            // GROUP BY type otherwise encourages MariaDB to walk the type index and
            // fetch every large catalogue row in index order for text predicates.
            $countQuery = (clone $query)->withoutEagerLoads();
            foreach (array_keys(FormatRegistry::all()) as $type) {
                $countQuery->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) AS '.$type, [$type]);
            }
            $counts = $countQuery->toBase()->first();
            $typeCounts = collect((array) $counts)->map(fn ($count) => (int) $count)->filter(fn ($count) => $count > 0);
            // Select only this page's IDs first so the date/id index covers the
            // ordered scan; hydrate at most 100 large rows after SQL filtering.
            $pageQuery = (clone $query)->withoutEagerLoads()->select('id');
            // Rare arbitrations can start with the proposal index. Keep the ordered scan for pending proposals.
            if ($textIds === null && $state !== Proposal::ARBITRATION && in_array(DB::getDriverName(), ['mariadb', 'mysql']) && $sort !== 'label' && ! $request->anyFilled(['context', 'group_id', 'campaign_id']) && ! in_array($mode, ['prefix', 'text_prefix'], true)) {
                $pageQuery->forceIndex($sort === 'created_at' ? 'terms_created_page_index' : 'terms_updated_page_index');
            }
            $ids = $typeCounts->sum() > ($page - 1) * $perPage
                ? $pageQuery->orderBy($sort, $sort === 'label' ? 'asc' : 'desc')->orderBy('id')->forPage($page, $perPage)->pluck('id')
                : collect();
        }
        $rows = Term::visibleTo($request->user())->with('sourceImport', 'lastPublication', 'group')->whereIn('id', $ids)->get()->keyBy('id');
        $items = $ids->map(fn ($id) => $rows->get($id))->filter()->values();
        $terms = (new LengthAwarePaginator($items, $typeCounts->sum(), $perPage, $page, ['path' => $request->url()]))->withQueryString();
        $proposals = Proposal::whereIn('term_id', $terms->pluck('id'))->inLanguage($language)->whereIn('status', Proposal::OPEN_STATUSES)
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Proposal::ARBITRATION])->orderByDesc('created_at')->orderByDesc('id')->get()->groupBy(['term_id', 'attribute', 'language']);
        foreach ($terms as $term) {
            $attributes = FormatRegistry::get($term->type)->attributeNames;
            $attribute = $attributes[0];
            $pending = $proposals->get($term->id, collect())->get($attribute, collect())->get($language, collect());
            $term->display_attribute = $attribute;
            $term->current_value = data_get($term->validated, [$attribute, $language]);
            $term->current_state = $term->state($attribute, $language, $pending->isNotEmpty(), $pending->first()?->status === Proposal::ARBITRATION);
            if ($state === 'missing' && $term->current_value !== null) {
                $term->missing_attributes = array_filter(array_slice($attributes, 1, preserve_keys: true),
                    fn ($name) => data_get($term->validated, [$name, $language]) === null);
            }
            $term->pending_value = $pending->first()?->value;
            $term->pending_id = $pending->first()?->id;
            $term->pending_version = $pending->first()?->lock_version;
            $term->pending_status = $pending->first()?->status;
            $term->pending_count = $pending->count();
            $otherCells = $proposals->get($term->id, collect())->only(array_slice($attributes, 1));
            $term->other_pending_attributes = $otherCells->map(fn ($languages) => $languages->get($language, collect())->count());
            $term->other_arbitrating_attributes = $term->obsolete ? collect() : $otherCells->filter(
                fn ($languages) => $languages->get($language, collect())->first()?->status === Proposal::ARBITRATION
            );
            if ($term->current_state === 'published' && $request->filled('version_id') && $term->lastPublication?->version_id != (int) $request->query('version_id')) {
                $term->current_state = 'validated';
            }
        }

        $groups = TermGroup::visibleTo($request->user())->orderBy('title')->get();
        $filterCampaigns = TranslationCampaign::visibleTo($request->user())->orderBy('title')->get();
        $compositionCampaigns = $request->user()->canManage() ? $filterCampaigns->whereNull('archived_at')->whereIn('status', ['todo', 'in_progress']) : collect();

        $view = view('terms.index', [...self::filters(), ...compact('terms', 'language', 'typeCounts', 'groups', 'filterCampaigns', 'compositionCampaigns', 'mode', 'prefixQuery', 'approximate', 'searchInfo', 'searchErrorMessage'),
            'searchError' => $searchErrorMessage !== null]);

        return $searchErrorMessage !== null ? response($view, 503) : $view;
    }

    private function probeTextIds(QueryBuilder $matches, int $limit): ?Collection
    {
        $probe = (clone $matches)->limit($limit + 1);
        try {
            $seconds = (float) config('catalogue-search.text_probe_seconds');
            $rows = DB::select('SET STATEMENT max_statement_time = '.$seconds.' FOR '.$probe->toSql(), $probe->getBindings());
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1969) {
                throw $error;
            }

            return null;
        }

        // Only a complete candidate set can drive the totals and page.
        return count($rows) <= $limit ? collect(array_column($rows, 'term_id')) : null;
    }

    public function show(Request $request, string $term, SourceRecord $source)
    {
        if ($request->filled('match_proposal') && DB::transactionLevel() === 0) {
            return app(Search::class)->snapshot(fn () => $this->show($request, $term, $source));
        }
        abort_unless($request->user()->canSeeCatalogue(), 403);
        $term = Term::withoutGlobalScope('current')->findOrFail($term);
        if ($term->consolidated_into_id !== null) {
            return redirect()->route('terms.show', [...$request->query(), 'term' => $term->consolidated_into_id, 'lineage' => $term->id]);
        }
        $lineageIds = DB::table('term_consolidations')->where('common_term_id', $term->id)->pluck('legacy_term_id');
        $lineages = Term::withoutGlobalScope('current')->whereIn('id', $lineageIds)->orderBy('created_at')->orderBy('id')->get();
        $lineageId = $request->integer('lineage', $term->id);
        abort_unless($lineageId === $term->id || $lineageIds->contains($lineageId), 404);
        $revisionTerm = $lineageId === $term->id ? $term : $lineages->firstWhere('id', $lineageId);
        $historicalLineage = $lineageId !== $term->id;
        $term->load('group');
        $language = in_array($request->query('language'), ['de', 'fr', 'it', 'en']) ? $request->query('language') : 'fr';
        $attributes = $term->attributesForDisplay();
        $openAttributes = Proposal::openAttributesForTerms([$term->id], $language)->get($term->id, collect());
        $proposalPage = null;
        if ($request->filled('match_proposal')) {
            $request->validate(['match_proposal' => 'integer|min:1']);
            $matched = $term->proposals()->findOrFail($request->integer('match_proposal'));
            $before = $term->proposals()->where(fn ($q) => $q->where('created_at', '>', $matched->created_at)
                ->orWhere(fn ($q) => $q->where('created_at', $matched->created_at)->where('id', '>', $matched->id)))->count();
            if (! $request->filled('page')) {
                $proposalPage = intdiv($before, 50) + 1;
            }
        }
        $proposals = $term->proposals()->with('author', 'organization', 'import.organization', 'imports.organization')->latest()->orderByDesc('id')->paginate(50, ['*'], 'page', $proposalPage)->withQueryString();
        $revisions = $revisionTerm->revisions()->with('author')->orderByDesc('number')->paginate(30, ['*'], 'revisions_page');
        $presences = DB::table('import_rows')->join('import_batches', 'import_batches.id', '=', 'import_rows.import_id')->join('myabi_versions', 'myabi_versions.id', '=', 'import_batches.version_id')
            ->where('term_id', $term->id)->where('import_batches.status', 'applied')->select('import_rows.*', 'myabi_versions.number as version_number', 'import_batches.filename', 'import_batches.created_at')->orderByDesc('import_id')->paginate(25, ['*'], 'presence_page');
        $comparison = null;
        $restoreRevision = null;
        if ($request->filled('restore_revision')) {
            $restoreRevision = $revisionTerm->revisions()->where('number', (int) $request->query('restore_revision'))->firstOrFail();
        }
        if ($request->filled('from') && $request->filled('to')) {
            foreach (['from', 'to'] as $side) {
                $revision = $revisionTerm->revisions()->where('number', (int) $request->query($side))->firstOrFail();
                $comparison[$side] = ['revision' => $revision, 'attributes' => $source->attributes($revision), 'validated' => $revision->validated];
            }
        }
        // The two entity types are disjoint. Keep the indexed audit keys textual and paginate them together.
        $termEvents = DB::table('audit_events')->select('id')->where('entity_type', Term::class)
            ->whereIn('entity_id', $lineageIds->prepend($term->id)->map(fn ($id) => (string) $id));
        $proposalEvents = DB::table('proposals')->select('audit_events.id')
            ->join('audit_events', 'audit_events.entity_id', '=', DB::raw('CAST(proposals.id AS CHAR)'))
            ->where('audit_events.entity_type', Proposal::class)->where('proposals.term_id', $term->id);
        $events = AuditEvent::with('user')
            ->joinSub($termEvents->unionAll($proposalEvents), 'history', 'history.id', '=', 'audit_events.id')
            ->orderByDesc('audit_events.id')->paginate(30, ['audit_events.*'], 'history_page');

        $groups = TermGroup::visibleTo($request->user())->orderBy('title')->get();

        return view('terms.show', [...self::filters(), ...compact('term', 'attributes', 'openAttributes', 'proposals', 'revisions', 'presences', 'comparison', 'language', 'events', 'restoreRevision', 'groups', 'lineages', 'lineageId', 'historicalLineage'), 'sourceMetadata' => $source->row($term)]);
    }
}
