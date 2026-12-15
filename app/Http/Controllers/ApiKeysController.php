<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ApiKeys;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Making and revoking API keys (see App\Services\ApiKeys for who may do what). The key is shown once, when it is
 * made: only a fingerprint of it is kept.
 */
class ApiKeysController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, ApiKeys $keys)
    {
        $actor = $request->user();

        return view('api_keys.index', [
            'keys' => PersonalAccessToken::where('tokenable_type', User::class)->with('tokenable')->latest('id')->get()
                ->filter(fn ($key) => $keys->mayManage($actor, $key->tokenable)),
            'users' => User::whereNull('anonymized_at')->orderBy('name')->get()->filter(fn ($user) => $keys->mayCreateFor($actor, $user)),
        ]);
    }

    public function store(Request $request, ApiKeys $keys)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'user_id' => 'required|integer']);

        $for = User::find($data['user_id']);
        abort_unless($for && $keys->mayCreateFor($request->user(), $for), 403);

        return redirect('/api-keys')
            ->with('new_api_key', $keys->create($for, $data['name']))
            ->with('success', 'API key created');
    }

    /** For a key that was lost or may have leaked: it cannot be shown again, so it gets a new secret. */
    public function rotate(Request $request, ApiKeys $keys, $id)
    {
        $key = PersonalAccessToken::where('tokenable_type', User::class)->findOrFail($id);
        abort_unless($key->tokenable && $keys->mayCreateFor($request->user(), $key->tokenable), 403);

        return redirect('/api-keys')
            ->with('new_api_key', $keys->rotate($key))
            ->with('success', 'API key replaced');
    }

    public function destroy(Request $request, ApiKeys $keys, $id)
    {
        $key = PersonalAccessToken::where('tokenable_type', User::class)->findOrFail($id);
        abort_unless($keys->mayManage($request->user(), $key->tokenable), 403);
        $key->delete();

        return redirect('/api-keys')->with('success', 'API key revoked');
    }

    /** Everybody revokes the keys that act in their own name (from their profile). */
    public function destroyOwn(Request $request, $id)
    {
        $request->user()->tokens()->whereKey($id)->firstOrFail()->delete();

        return redirect('/profile')->with('success', 'API key revoked');
    }
}
