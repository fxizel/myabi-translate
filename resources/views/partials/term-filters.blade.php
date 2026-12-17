@php
    $catalogueSearch = isset($approximate);
    $unfiltered = $catalogueSearch ? __('catalogue.unfiltered') : null;
    $extraOptions = $catalogueSearch ? count(array_filter([
        request()->filled('context'),
        (request('sort') ?? 'updated') !== 'updated',
        (int) (request('per_page') ?? 25) !== 25,
    ])) : 0;
    $openMoreFilters = $catalogueSearch
        ? $extraOptions > 0
        : request()->hasAny(['organization_id','import_id','context','sort','search_mode','per_page']);
    $pageSizes = [25, 50, 100];
    $pageSize = (int) request('per_page', 25);
    if ($catalogueSearch && request()->filled('per_page') && !in_array($pageSize, $pageSizes, true)) {
        $pageSizes[] = $pageSize;
        sort($pageSizes);
    }
@endphp
<form method="get" action="{{ url()->current() }}" role="search" @class(['catalogue-filters', 'catalogue-search-form' => $catalogueSearch]) @if($catalogueSearch) data-catalogue-search @endif>
<input type="hidden" name="language" value="{{ $language ?? request('language','fr') }}">
@if($catalogueSearch)
<div class="catalogue-search-area">
    <div class="catalogue-search-fields">
@else
<div class="toolbar">
@endif
    <label class="field search"><span @class(['sr-only' => !$catalogueSearch])>{{ __('ui.search') }}</span><span class="search-control">@include('partials.icon', ['name' => 'search'])<input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.search_hint') }}" aria-describedby="search-help"></span></label>
    @if($catalogueSearch)
        <label class="field catalogue-search-mode">
            <span>{{ __('ui.search_mode') }}</span>
            <select class="input" name="search_mode" aria-describedby="search-help">
                <option value="text" @selected($mode === 'text')>{{ __('search.contains') }}</option>
                <option value="text_prefix" @selected($mode === 'text_prefix')>{{ __('search.starts_with') }}</option>
                <option value="approximate" @selected($mode === 'approximate')>{{ __('search.approximate') }}</option>
                <optgroup label="{{ __('search.advanced') }}">
                    <option value="prefix" @selected($mode === 'prefix')>{{ __('ui.search_prefix') }}</option>
                    @if($canManage ?? false)<option value="regex" @selected($mode === 'regex')>{{ __('ui.search_regex') }}</option>@endif
                </optgroup>
            </select>
        </label>
    </div>
    @php($searchHelp = ['text' => 'search.usual_help', 'text_prefix' => 'search.starts_with_help', 'approximate' => 'search.help', 'prefix' => 'search.key_prefix_help', 'regex' => 'search.regex_help'])
    <p class="field-hint catalogue-search-help" id="search-help" data-search-help
        @foreach($searchHelp as $searchMode => $message) data-mode-{{ str_replace('_', '-', $searchMode) }}="{{ __($message) }}" @endforeach
        data-short="{{ __('search.short_help') }}" data-quoted="{{ __('search.quoted_help') }}">{{ __($searchHelp[$mode]) }}</p>
</div>
<div class="catalogue-primary-filters">
    @endif
    <label class="field filter"><span @class(['sr-only' => !$catalogueSearch])>{{ __('ui.type') }}</span><select class="input" name="type"><option value="">{{ $unfiltered ?? __('ui.all_types') }}</option>@foreach($types as $key=>$typeLabel)<option value="{{ $key }}" @selected(request('type')===$key)>{{ is_array($typeLabel) ? ($typeLabel['name'] ?? $key) : $typeLabel }}</option>@endforeach</select></label>
    <label class="field filter"><span @class(['sr-only' => !$catalogueSearch])>{{ __('ui.version') }}</span><select class="input" name="version_id"><option value="">{{ $unfiltered ?? __('ui.all_versions') }}</option>@foreach($versions as $version)<option value="{{ $version->id }}" @selected(request('version_id')==$version->id)>{{ $version->number }}</option>@endforeach</select></label>
    <label class="field filter"><span @class(['sr-only' => !$catalogueSearch])>{{ __('ui.state') }}</span><select class="input" name="state"><option value="">{{ $unfiltered ?? __('ui.all_states') }}</option>@foreach(($validationFilter ?? false) ? ['pending', 'arbitration'] : ['missing', 'pending', 'arbitration', 'validated', 'published', 'review', 'obsolete'] as $state)<option value="{{ $state }}" @selected(request('state')===$state)>{{ __('ui.status_'.$state) }}</option>@endforeach</select></label>
    <label class="field filter"><span>{{ __('campaigns.group') }}</span><select class="input" name="group_id"><option value="">{{ $unfiltered ?? __('ui.all') }}</option><option value="none" @selected(request('group_id')==='none')>{{ __('campaigns.no_group') }}</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected(request('group_id')==$group->id)>{{ $group->title }}@if($group->archived_at) · {{ __('campaigns.archived') }}@endif</option>@endforeach</select></label>
    <label class="field filter"><span>{{ __('campaigns.campaign') }}</span><select class="input" name="campaign_id"><option value="">{{ $unfiltered ?? __('ui.all') }}</option>@foreach($filterCampaigns as $filterCampaign)<option value="{{ $filterCampaign->id }}" @selected(request('campaign_id')==$filterCampaign->id)>{{ $filterCampaign->title }} · {{ strtoupper($filterCampaign->language) }}@if($filterCampaign->archived_at) · {{ __('campaigns.archived') }}@endif</option>@endforeach</select></label>
    @if(!$catalogueSearch)
    <button class="button primary" type="submit">{{ __('ui.filter') }}</button><a class="button quiet" href="{{ url()->current() }}?language={{ $language ?? 'fr' }}">{{ __('ui.reset') }}</a>
    @endif
</div>
@if($catalogueSearch)<div class="catalogue-filter-footer">@endif
<details class="filters-more" @if($openMoreFilters) open @endif>
    <summary>{{ __('ui.filters') }}@if($extraOptions) ({{ $extraOptions }})@endif</summary>
    <div class="filters-grid">
    @if($validationFilter ?? false)<label class="field"><span>{{ __('ui.origin_organization') }}</span><select class="input" name="organization_id"><option value="">{{ __('ui.all_organizations') }}</option>@foreach($organizations ?? [] as $organization)<option value="{{ $organization->id }}" @selected(request('organization_id')==$organization->id)>{{ $organization->name }}</option>@endforeach</select></label>
    <label class="field"><span>{{ __('ui.associated_import') }}</span><input type="number" min="1" class="input" name="import_id" value="{{ request('import_id') }}"></label>@endif
    <label class="field"><span>{{ __('ui.context') }}</span><input class="input" name="context" value="{{ request('context') }}" placeholder="{{ __('ui.context_hint') }}"></label>
    <label class="field"><span>{{ __('ui.sort') }}</span><select class="input" name="sort"><option value="key" @selected(request('sort')==='key')>{{ __('ui.sort_key') }}</option><option value="updated" data-sort-recent data-usual-label="{{ __('ui.sort_recent') }}" data-relevance-label="{{ __('search.relevance') }}" @selected(request('sort','updated')==='updated')>{{ ($approximate ?? false) ? __('search.relevance') : __('ui.sort_recent') }}</option>@if($catalogueSearch && request('sort')==='created')<option value="created" selected>{{ __('catalogue.sort_created') }}</option>@endif</select></label>
    @unless($catalogueSearch)<label class="field"><span>{{ __('ui.search_mode') }}</span><select class="input" name="search_mode"><option value="text" @selected(request('search_mode','text')==='text')>{{ __('ui.search_text') }}</option><option value="prefix" @selected(request('search_mode')==='prefix')>{{ __('ui.search_prefix') }}</option>@if($canManage ?? false)<option value="regex" @selected(request('search_mode')==='regex')>{{ __('ui.search_regex') }}</option>@endif</select></label>@endunless
    <label class="field"><span>{{ $catalogueSearch ? __('catalogue.results_per_page') : __('ui.results').' / '.__('ui.page') }}</span><select class="input" name="per_page">@foreach($pageSizes as $size)<option value="{{ $size }}" @selected(request('per_page',25)==$size)>{{ $size }}</option>@endforeach @if($validationFilter ?? false)<option value="all" @selected(request('per_page')==='all')>{{ __('ui.all') }}</option>@endif</select></label>
</div>@unless($catalogueSearch)<p id="search-help" class="field-hint section">{{ __('ui.search_help') }}</p>@endunless</details>
@if($catalogueSearch)
    <div class="catalogue-filter-actions">
        @unless($searchError ?? false)
        <span class="catalogue-result-count">{{ trans_choice('catalogue.result_count', $terms->total(), ['count' => number_format($terms->total(), 0, '.', '’')]) }}</span>
        @endunless
        <a class="button quiet" href="{{ $catalogueResetUrl }}">{{ __('ui.reset') }}</a>
        <button class="button primary" type="submit">{{ __('ui.filter') }}</button>
    </div>
</div>
@endif
</form>
