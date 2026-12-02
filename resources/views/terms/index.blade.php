@extends('layouts.app')
@section('title', __('ui.translations'))
@section('content')
@php
    $catalogueHasCriteria = request()->anyFilled(['q', 'type', 'version_id', 'state', 'group_id', 'campaign_id', 'context']);
    $catalogueResetUrl = route('terms.index', ['language' => $language]);
@endphp
@include('partials.heading', ['heading'=>__('ui.translations'), 'description'=>__('ui.translate_description'), 'eyebrow'=>'01 / '.__('ui.workspace')])
@include('partials.languages')
@include('partials.term-filters')
@if($searchError ?? false)
<p class="notice warning" role="alert" data-search-error>{{ __('search.'.$searchErrorMessage) }}</p>
@else
@if($searchInfo)
<p class="notice @if(in_array($searchInfo['status'], ['timeout','unavailable'])) warning @endif" role="status" aria-live="polite" data-search-state="{{ $searchInfo['status'] }}" data-usual-count="{{ $searchInfo['usualCount'] }}" data-approximate-count="{{ $searchInfo['approximateCount'] }}">@if($searchInfo['status'] !== 'complete'){{ __('search.counts', ['usual' => $searchInfo['usualCount'], 'approximate' => $searchInfo['approximateCount']]) }}. @endif{{ $searchInfo['status'] === 'complete' ? __('search.summary', ['usual' => $searchInfo['usualCount'], 'approximate' => $searchInfo['approximateCount']]) : __('search.'.$searchInfo['status']) }}</p>
@endif

<form id="bulk-terms" method="post" action="{{ url('proposals/bulk-store') }}" data-bulk-proposals data-confirm="{{ __('ui.confirm_bulk') }}">
@csrf
<input type="hidden" name="confirmed" value="1">
<input type="hidden" name="language" value="{{ $language }}">
@if($canManage ?? false)
<section class="surface block catalogue-actions" aria-labelledby="catalogue-actions-title">
    <h2 id="catalogue-actions-title">{{ __('campaigns.selection') }}</h2>
    <p class="field-hint">{{ __('campaigns.selection_hint') }}</p>
    <div class="catalogue-action-grid">
        <div class="catalogue-action-group">
            <label class="field" for="selection-group"><span>{{ __('campaigns.group') }}</span></label>
            <div class="row">
                <select class="input" id="selection-group" name="group_id"><option value="">{{ __('campaigns.no_group') }}</option>@foreach($groups->whereNull('archived_at') as $group)<option value="{{ $group->id }}">{{ $group->title }}</option>@endforeach</select>
                <button class="button" type="submit" formaction="{{ route('groups.assign') }}" data-catalogue-submit>{{ __('campaigns.assign_group') }}</button>
            </div>
        </div>
        <div class="catalogue-action-group">
            <label class="field" for="selection-campaign"><span>{{ __('campaigns.campaign') }}</span></label>
            <div class="row">
                <select class="input" id="selection-campaign" name="campaign_id"><option value="">{{ __('campaigns.choose_campaign') }}</option>@foreach($compositionCampaigns as $compositionCampaign)<option value="{{ $compositionCampaign->id }}">{{ $compositionCampaign->title }} · {{ strtoupper($compositionCampaign->language) }}</option>@endforeach</select>
                <button class="button" type="submit" formaction="{{ route('campaigns.compose') }}" data-catalogue-submit>{{ __('campaigns.add_existing') }}</button>
                <button class="button quiet" type="submit" formaction="{{ route('campaigns.prepare') }}" data-catalogue-submit>{{ __('campaigns.new_campaign') }}</button>
            </div>
        </div>
    </div>
</section>
@endif
@unless($searchInfo)<p class="field-hint">{{ __('tables.sort_help') }}</p>@endunless
<div class="bulk-bar"><span><strong data-selected-count>0</strong> {{ __('ui.selected') }}</span><div class="row"><details><summary>{{ __('ui.columns') }}</summary><div class="check-group section">@foreach(['key','state'] as $column)<label class="check-label"><input type="checkbox" checked data-column-toggle="{{ $column }}" aria-controls="catalogue-table">{{ __('ui.'.$column) }}</label>@endforeach</div></details>@if(auth()->user()->canTranslate($language))<button class="button" type="submit" name="intent" value="arbitrate" data-bulk-arbitrate data-confirm="{{ __('ui.arbitration_bulk_confirm') }}" disabled>{{ __('ui.arbitrate_selection') }}</button>@endif<button class="button" type="submit" data-bulk-submit disabled>{{ __('ui.propose') }} →</button></div></div>
</form>
<div class="table-wrap" role="region" aria-label="{{ __('ui.translations') }}" tabindex="0"><table id="catalogue-table" class="catalogue-table" @unless($searchInfo) data-sortable-table @endunless data-sort-asc="{{ __('tables.sort_asc') }}" data-sort-desc="{{ __('tables.sort_desc') }}"><thead><tr><th class="checkbox-cell"><input type="checkbox" form="bulk-terms" data-select-all aria-label="{{ __('ui.select_all') }}"></th>
@include('partials.sortable-heading', ['columnIndex'=>1, 'columnName'=>'key', 'label'=>__('ui.key')])
@include('partials.sortable-heading', ['columnIndex'=>2, 'cellClass'=>'source-cell', 'label'=>__('ui.reference'), 'suffix'=>'de_CH'])
@include('partials.sortable-heading', ['columnIndex'=>3, 'cellClass'=>'translation-cell', 'label'=>__('ui.current_value'), 'suffix'=>$language])
@include('partials.sortable-heading', ['columnIndex'=>4, 'cellClass'=>'translation-cell', 'label'=>__('ui.proposal')])
@include('partials.sortable-heading', ['columnIndex'=>5, 'columnName'=>'state', 'label'=>__('ui.state')])
@include('partials.sortable-heading', ['columnIndex'=>6, 'columnName'=>'group', 'label'=>__('campaigns.group')])
</tr></thead><tbody>
@php($prefixSearch = app(\App\Services\CatalogueSearch\PrefixSearch::class))
@forelse($terms as $term)
@php($display = $term->attributesForDisplay())
@php($hasPending = $term->pending_count > 0)
@php($canPropose = !$hasPending && auth()->user()->canTranslate($language) && !$term->obsolete)
@php($canArbitrate = $term->pending_status === 'pending' && auth()->user()->canTranslate($language) && !$term->obsolete)
@php($firstAttribute = $term->display_attribute)
@php($match = $searchInfo['matches'][$term->id] ?? null)
@php($highlight = app(\App\Services\CatalogueSearch\Profile::class))
@php($reference = $display[$firstAttribute]['reference'] ?? '—')
@php($restoredSingle = old('term_id') == $term->id && old('attribute') === $firstAttribute && old('language') === $language && !old('proposal_id') && !old('supersedes_id') && \Illuminate\Support\Arr::has(session()->getOldInput(), 'value'))
@php($restoredBulk = old('rows.'.$term->id.'.attribute') === $firstAttribute && old('rows.'.$term->id.'.language') === $language && \Illuminate\Support\Arr::has(session()->getOldInput(), 'rows.'.$term->id.'.value'))
@php($restoredValue = $restoredSingle ? old('value','') : ($restoredBulk ? old('rows.'.$term->id.'.value','') : ''))
<tr data-catalogue-result-id="{{ $term->id }}">
    <td class="checkbox-cell">@if(($canManage ?? false) || $canPropose || $canArbitrate)<input type="checkbox" form="bulk-terms" name="term_ids[]" value="{{ $term->id }}" data-select-item data-term-id="{{ $term->id }}" data-proposal-eligible="{{ $canPropose ? '1' : '0' }}" @if($canArbitrate) data-arbitration-id="{{ $term->pending_id }}" data-arbitration-version="{{ $term->pending_version }}" @endif @checked(in_array($term->id, (array) old('term_ids', [])) || old('rows.'.$term->id.'.selected')) aria-label="{{ __('ui.select_item') }} {{ $term->label }}">@endif</td>
    <td data-column="key" data-sort-value="{{ $term->label }}"><a class="key" href="{{ url('terms/'.$term->id) }}?language={{ $language }}">{{ $prefixSearch->highlight($term->label, $prefixQuery, $highlight) }}</a><span class="cell-caption">{{ $types[$term->type] ?? $term->type }}</span></td>
    <td data-sort-value="{{ $display[$firstAttribute]['reference'] ?? '' }}"><span class="cell-caption">{{ \Illuminate\Support\Facades\Lang::has('catalogue.attributes.'.$firstAttribute) ? __('catalogue.attributes.'.$firstAttribute) : $firstAttribute }}</span><a class="source-text" href="{{ url('terms/'.$term->id) }}?language={{ $language }}#translation-0">{{ $match && $match['origin'] === 'reference' && $match['attribute'] === $firstAttribute ? $highlight->highlight($reference, $match['ranges']) : $prefixSearch->highlight($reference, $prefixQuery, $highlight) }}</a>@if($term->context)<span class="cell-caption">{{ $term->context }}</span>@endif @include('partials.catalogue-match', ['matchOrigin' => 'reference'])</td>
    <td data-sort-value="{{ $term->current_value ?? '' }}"><div class="translation-text">@if($term->current_value !== null && $term->current_value !== ''){{ $match && $match['origin'] === 'current' && $match['attribute'] === $firstAttribute ? $highlight->highlight($term->current_value, $match['ranges']) : $prefixSearch->highlight($term->current_value, $prefixQuery, $highlight) }}@else<span class="empty-value">{{ __('ui.no_translation') }}</span>@endif</div>@include('partials.catalogue-match', ['matchOrigin' => 'current'])</td>
    <td data-sort-value="{{ $term->pending_value ?? '' }}">
        @if($hasPending)<div class="translation-text">{{ $match && $match['origin'] === 'proposal' && (int) $match['proposal_id'] === (int) $term->pending_id ? $highlight->highlight($term->pending_value, $match['ranges']) : $term->pending_value }}</div><span class="cell-caption">{{ trans_choice('catalogue.pending_count', $term->pending_count, ['count'=>$term->pending_count]) }}@if($term->pending_count > 1 && $term->pending_status === 'pending') · {{ __('catalogue.latest_proposal') }}@endif · <a href="{{ url('terms/'.$term->id) }}?language={{ $language }}&amp;match_proposal={{ $term->pending_id }}#proposal-{{ $term->pending_id }}">{{ __('ui.details') }} →</a></span>
        @if($canArbitrate)<form method="post" action="{{ route('proposals.decide', $term->pending_id) }}" class="form-actions">@csrf<input type="hidden" name="lock_version" value="{{ $term->pending_version }}"><button class="button small" type="submit" name="decision" value="arbitrate">{{ __('ui.arbitrate') }}</button></form>@endif
        @elseif(auth()->user()->canTranslate($language) && !$term->obsolete)
        <form method="post" action="{{ url('terms/'.$term->id.'/proposals') }}">@csrf<input type="hidden" name="term_id" value="{{ $term->id }}"><input type="hidden" name="attribute" value="{{ $firstAttribute }}"><input type="hidden" name="language" value="{{ $language }}"><input type="hidden" name="lock_version" value="{{ $term->lock_version ?? 1 }}"><x-proposal-editor :id="'proposal-'.$term->id" :label="__('ui.proposal').' · '.$term->label" :value="$restoredValue" :restored="$restoredSingle || $restoredBulk" :source="data_get($display, $firstAttribute.'.reference', '')" :compact="true" /><div class="form-actions"><button class="button small" type="submit" name="intent" value="arbitrate">{{ __('ui.arbitrate') }}</button><button class="button small" type="submit">{{ __('ui.propose') }} →</button></div></form>
        @else<span class="empty-value">{{ __('ui.no_proposal') }}</span>@endif
        @if($term->other_pending_attributes->isNotEmpty())<div class="cell-caption">{{ __('catalogue.other_pending_attributes') }} : @foreach($term->other_pending_attributes as $pendingAttribute=>$pendingCount)<a href="{{ url('terms/'.$term->id) }}?language={{ $language }}#translation-{{ array_search($pendingAttribute, array_keys($display), true) }}">{{ \Illuminate\Support\Facades\Lang::has('catalogue.attributes.'.$pendingAttribute) ? __('catalogue.attributes.'.$pendingAttribute) : $pendingAttribute }} ({{ $pendingCount }})</a> @if($term->other_arbitrating_attributes->has($pendingAttribute))@include('partials.status', ['status' => 'arbitration'])@endif @unless($loop->last) · @endunless @endforeach</div>@endif
        @include('partials.catalogue-match', ['matchOrigin' => 'proposal'])
    </td>
    <td data-column="state" data-sort-value="{{ __('ui.status_'.($term->current_state ?? 'missing')) }}">
        @include('partials.status',['status'=>$term->current_state ?? 'missing'])
        @if($term->missing_attributes)
        <span class="cell-caption">@include('partials.status', ['status'=>'missing']) :
            @foreach($term->missing_attributes as $index=>$attribute)
            <a href="{{ url('terms/'.$term->id) }}?language={{ $language }}#translation-{{ $index }}">{{ \Illuminate\Support\Facades\Lang::has('catalogue.attributes.'.$attribute) ? __('catalogue.attributes.'.$attribute) : $attribute }}</a>@unless($loop->last), @endunless
            @endforeach
        </span>
        @endif
    </td>
    <td data-column="group">@if(!$term->group || $groups->contains('id',$term->term_group_id))@include('groups.badge',['group'=>$term->group])@else<span class="empty-value">{{ __('campaigns.restricted_group') }}</span>@endif </td>
</tr>
@empty
<tr><td colspan="7" data-column-span><div class="empty-state">
    <h2>{{ __('ui.empty_title') }}</h2>
    @if($catalogueHasCriteria)
        <p>{{ __('search.empty') }}</p>
        <a href="{{ $catalogueResetUrl }}" class="button">{{ __('ui.reset') }}</a>
    @else
        <p>{{ __('ui.empty_description') }}</p>
        @if($canManage ?? false)<a href="{{ url('imports') }}" class="button primary">{{ __('ui.new_import') }} →</a>@endif
    @endif
</div></td></tr>
@endforelse
</tbody></table></div>
@include('partials.pagination', ['items'=>$terms])
<script src="{{ asset('js/table-sort.js') }}" defer></script>
@endif
<script src="{{ asset('js/catalogue-search.js') }}" defer></script>
@endsection
