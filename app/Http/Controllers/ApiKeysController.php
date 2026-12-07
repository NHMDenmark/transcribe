<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Services\ApiKeys;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        $projects = $this->projectsOf($actor);

        return view('api_keys.index', [
            'keys' => PersonalAccessToken::where('tokenable_type', User::class)->with('tokenable')->latest('id')->get()
                ->filter(fn ($key) => $keys->mayManage($actor, $key)),
            'users' => User::whereNull('anonymized_at')->orderBy('name')->get()->filter(fn ($user) => $keys->mayCreateFor($actor, $user)),
            'projects' => $projects,
            'project_names' => Project::pluck('name', 'id'),
            'chosen_project' => (int) $request->query('project'),
            'service' => $keys,
        ]);
    }

    public function store(Request $request, ApiKeys $keys)
    {
        $actor = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'user_id' => 'required|integer',
            'projects' => 'sometimes|array',
            'projects.*' => 'integer',
        ]);

        $for = User::find($data['user_id']);
        abort_unless($for && $keys->mayCreateFor($actor, $for), 403);

        // every project (also future ones) is for administrators to give
        $projects = null;
        if (! ($actor->isAdmin() && $request->boolean('every_project'))) {
            $projects = array_map('intval', $data['projects'] ?? []);
            if ($projects === []) {
                throw ValidationException::withMessages(['projects' => 'Choose at least one project.']);
            }
            abort_unless(array_diff($projects, $this->projectsOf($actor)->pluck('id')->all()) === [], 403);
        }

        return redirect('/api-keys')
            ->with('new_api_key', $keys->create($for, $data['name'], $projects))
            ->with('success', 'API key created');
    }

    public function destroy(Request $request, ApiKeys $keys, $id)
    {
        $key = PersonalAccessToken::where('tokenable_type', User::class)->findOrFail($id);
        abort_unless($keys->mayManage($request->user(), $key), 403);
        $key->delete();

        return redirect('/api-keys')->with('success', 'API key revoked');
    }

    /** Everybody revokes the keys that act in their own name (from their profile). */
    public function destroyOwn(Request $request, $id)
    {
        $request->user()->tokens()->whereKey($id)->firstOrFail()->delete();

        return redirect('/profile')->with('success', 'API key revoked');
    }

    private function projectsOf(User $actor)
    {
        return Project::when(! $actor->isAdmin(), fn ($q) => $q->whereIn('id', $actor->managedProjectIds()))->orderBy('name')->get(['id', 'name']);
    }
}
