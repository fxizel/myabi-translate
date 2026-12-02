@extends('layouts.app')
@section('title', __('ui.exports'))
@section('content')
@include('partials.heading', ['heading' => __('ui.exports'), 'description' => __('ui.exports_description')])
@php
    $selectedType = old('type', '');
    $selectedType = is_scalar($selectedType) ? (string) $selectedType : '';
    $selectedVersion = old('version_id', $versions->first()?->id);
    $selectedVersion = is_scalar($selectedVersion) ? (string) $selectedVersion : (string) ($versions->first()?->id ?? '');
    $selectedGroups = old('group_ids', []);
    $selectedGroups = is_array($selectedGroups) ? array_filter(array_map(
        static fn ($id) => is_int($id) || is_string($id) ? filter_var($id, FILTER_VALIDATE_INT) : false,
        $selectedGroups
    )) : [];
    $exportUnavailable = $versions->isEmpty();
@endphp
<section class="surface block" aria-labelledby="export-title">
    <h2 id="export-title">{{ __('ui.export_download') }}</h2>
    <p class="field-hint section" id="export-help">{{ __('ui.export_help') }}</p>
    @if($exportUnavailable)
        <div class="notice section" role="status">{{ __('ui.export_empty') }}</div>
    @endif
    <form class="section" method="post" action="{{ route('exports.download') }}" aria-describedby="export-help"
          data-export-form data-term-counts="{{ json_encode($termCounts, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR) }}"
          data-count-one="{{ __('ui.export_count_one') }}" data-count-many="{{ __('ui.export_count_many') }}"
          data-no-terms="{{ __('ui.export_no_terms') }}">
        @csrf
        <div class="form-grid">
            <label class="field">
                <span>{{ __('ui.type') }}</span>
                <select class="input" name="type" required>
                    <option value="" @selected($selectedType === '')>{{ __('ui.export_choose_type') }}</option>
                    @foreach($types as $code => $label)
                        <option value="{{ $code }}" @selected($selectedType === (string) $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                <span>{{ __('ui.version') }}</span>
                <select class="input" name="version_id" required>
                    @forelse($versions as $version)
                        <option value="{{ $version->id }}" @selected($selectedVersion === (string) $version->id)>{{ $version->number }} · {{ __('ui.status_'.$version->status) }}</option>
                    @empty
                        <option value="">{{ __('ui.none') }}</option>
                    @endforelse
                </select>
            </label>
        </div>
        @if($groups->isNotEmpty())
            <fieldset class="export-groups section" aria-describedby="export-groups-help" data-export-groups>
                <legend>{{ __('campaigns.groups') }} <span class="field-hint">· {{ __('ui.export_optional') }}</span></legend>
                <div class="row export-group-controls" data-group-controls hidden>
                    <button class="button" type="button" aria-expanded="false" aria-controls="export-group-picker" data-group-toggle>
                        {{ __('ui.export_choose_groups') }} <span class="export-group-caret" aria-hidden="true"></span>
                    </button>
                    @foreach($groups as $group)
                        <button class="button small export-group-tag" type="button" data-remove-group="{{ $group->id }}" hidden
                                aria-label="{{ __('ui.export_remove_group', ['group' => $group->title]) }}">
                            {{ $group->title }} @include('partials.icon', ['name' => 'close'])
                        </button>
                    @endforeach
                </div>
                <div id="export-group-picker" class="export-group-picker">
                    <div class="export-group-tools" data-group-tools hidden>
                        <input class="input" type="search" placeholder="{{ __('ui.search') }}" aria-label="{{ __('ui.export_search_group') }}" data-group-search>
                        <button class="button quiet" type="button" data-group-clear>{{ __('ui.export_clear_groups') }}</button>
                    </div>
                    @foreach($groups as $group)
                        <label class="export-group-option" data-group-option>
                            <input type="checkbox" name="group_ids[]" value="{{ $group->id }}" data-group-title="{{ $group->title }}"
                                   @checked(in_array($group->id, $selectedGroups, true))>
                            <span>{{ $group->title }} @if($group->archived_at)<small class="field-hint">· {{ __('campaigns.archived') }}</small>@endif</span>
                            <span class="field-hint export-group-count" data-group-count></span>
                        </label>
                    @endforeach
                    <p class="field-hint export-no-groups" role="status" data-no-groups hidden>{{ __('ui.export_no_groups_found') }}</p>
                </div>
                <p class="field-hint" id="export-groups-help">{{ __('ui.export_groups_help') }}</p>
            </fieldset>
        @endif
        <div class="form-actions export-actions">
            <p class="field-hint" role="status" data-export-count></p>
            <button class="button primary" @disabled($exportUnavailable) type="submit">@include('partials.icon', ['name' => 'download']){{ __('ui.export_download') }}</button>
        </div>
    </form>
</section>
<script src="{{ asset('js/exports.js') }}" defer></script>
@endsection
