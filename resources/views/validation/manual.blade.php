@extends('layouts.app')

@section('content')
@php
    $button = 'display:inline-block;padding:10px 24px;border-radius:6px;font-weight:bold;';
@endphp
<div class="container">
    <h1>{!! get_dialogs('Manual sync', $active_language) !!}</h1>

    @if (!empty($missing) || ($report === null && $record === null && $targetId))
        <p><b style="color:red">Record #{{ $targetId }} was not found, or its field has no API mapping — nothing to sync.</b></p>

    @elseif ($report !== null)
        @if (!empty($dryRun))
            <p><b style="color:#b30000">{!! get_dialogs('Dry run: nothing was written.', $active_language) !!}</b></p>
        @endif
        {{-- the report of the sync: HTML it wrote itself, values escaped as it went --}}
        <div class="manual-sync-report">{!! $report !!}</div>

        @if ($next)
            <form method="post" action="{{ url('/validate/manual/' . $next) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-primary" style="{{ $button }}">&#9654; {!! get_dialogs('Process next', $active_language) !!}</button>
            </form>
        @endif

    @elseif ($record === null)
        <p><b style="color:green">{!! get_dialogs('No more records to process.', $active_language) !!}</b></p>

    @else
        <h3>Record ID: {{ $record->id }}</h3>
        <p>
            Field: <b>{{ $record->field->name ?? '' }}</b> (field_id={{ $record->field_id }})<br>
            Specimen: <b>{{ $record->specimen_id }}</b> · Project: {{ $record->project_id ?? '—' }} · Status: {{ $record->status }}<br>
            Value: <code style="background:#eee;padding:2px 6px;">{{ $record->value }}</code>
        </p>
        <form method="post" action="{{ url('/validate/manual/' . $record->id) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-primary" style="{{ $button }}">&#9654; {!! get_dialogs('Send to Specify', $active_language) !!}</button>
        </form>
        <form method="post" action="{{ url('/validate/manual/' . $record->id) }}" class="d-inline ms-2">
            @csrf
            <input type="hidden" name="dryrun" value="1">
            <button type="submit" class="btn btn-outline-secondary" title="{{ get_dialogs_simple('Shows what would be written, without writing anything', $active_language) }}">{!! get_dialogs('Dry run', $active_language) !!}</button>
        </form>
    @endif

    <p class="mt-4"><a href="{{ url('/validated') }}">&#8592; Back to validated list</a></p>
</div>
@endsection
