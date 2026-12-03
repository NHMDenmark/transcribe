@extends('layouts.app')

@section('content')
<div class="container">
    <h1>{!! get_dialogs('Manual sync', $active_language) !!}</h1>

    @if ($report === null)
        <p><b style="color:red">Record #{{ $targetId }} was not found, or its field has no API mapping — nothing to sync.</b></p>
        <p><a href="{{ url('/validated') }}">&#8592; Back to validated list</a></p>
    @else
        {{-- the report of the sync: HTML it wrote itself, values escaped as it went --}}
        <div class="manual-sync-report">{!! $report !!}</div>
    @endif
</div>
@endsection
