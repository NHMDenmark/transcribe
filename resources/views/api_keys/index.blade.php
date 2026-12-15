@extends('layouts.app')

@section('content')
<div class="container">
    <h1>{!! get_dialogs('API keys', $active_language) !!}</h1>
    <p class="text-muted">
        {!! get_dialogs('A key lets a program (for example an AI agent) transcribe as a user: the same level, points, progression and validation. Whoever holds the key submits in that user\'s name.', $active_language) !!}
        <a href="{{ url('help/api') }}" target="_blank" rel="noopener">{!! get_dialogs('Read more', $active_language) !!}</a>
        · <a href="{{ url('api-docs') }}" target="_blank" rel="noopener">Swagger</a>
    </p>
    <p class="text-muted">
        {!! get_dialogs('A key sees and does what its user can. To give a program an account of its own, add the user first.', $active_language) !!}
        <a href="{{ url('users') }}">{!! get_dialogs('Users', $active_language) !!}</a>
    </p>

    @if(session('new_api_key'))
    <div class="alert alert-warning">
        <p class="mb-2"><strong>{!! get_dialogs('Copy the key now: it is not shown again.', $active_language) !!}</strong></p>
        <input type="text" class="form-control font-monospace" readonly value="{{ session('new_api_key') }}" onclick="this.select()">
    </div>
    @endif

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title">{!! get_dialogs('New key', $active_language) !!}</h5>
            <form method="post" action="{{ url('/api-keys') }}">
                @csrf
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="key_name">{!! get_dialogs('Name of the key', $active_language) !!}</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="key_name" name="name" maxlength="100" required value="{{ old('name') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="key_user">{!! get_dialogs('Acts as the user', $active_language) !!}</label>
                        <select class="form-select" id="key_user" name="user_id" required>
                            <option value=""></option>
                            @foreach($users as $user)
                            <option value="{{ $user->id }}" {{ (int) old('user_id') === $user->id ? 'selected' : '' }}>{{ $user->name }} ({{ $user->email }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">{!! get_dialogs('Create key', $active_language) !!}</button>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>{!! get_dialogs('Name of the key', $active_language) !!}</th>
                    <th>{!! get_dialogs('User', $active_language) !!}</th>
                    <th>{!! get_dialogs('Created', $active_language) !!}</th>
                    <th>{!! get_dialogs('Last used', $active_language) !!}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($keys as $key)
                <tr>
                    <td>{{ $key->name }}</td>
                    <td>{{ $key->tokenable->name ?? '' }}</td>
                    <td>{{ $key->created_at?->format('Y-m-d') }}</td>
                    <td>{{ $key->last_used_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="text-end text-nowrap">
                        <form method="post" class="d-inline" action="{{ url('/api-keys/' . $key->id . '/rotate') }}" onsubmit="return confirm({{ json_encode(get_dialogs_simple('Replace this key with a new one? The old one stops working at once.', $active_language)) }})">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary btn-sm">{!! get_dialogs('Rotate', $active_language) !!}</button>
                        </form>
                        <form method="post" class="d-inline" action="{{ url('/api-keys/' . $key->id) }}" onsubmit="return confirm('{{ get_dialogs_simple('Revoke this key?', $active_language) }}')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm">{!! get_dialogs('Revoke', $active_language) !!}</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-muted">{!! get_dialogs('No keys yet.', $active_language) !!}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
