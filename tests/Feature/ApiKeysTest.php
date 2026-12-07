<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Models\UserCategory;
use App\Services\ApiKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Who may make and revoke API keys: a key submits in a person's name, so a project manager's reach is limited to
 * ordinary users and their own projects.
 */
class ApiKeysTest extends TestCase
{
    use RefreshDatabase;

    private Project $mine;
    private Project $theirs;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        (new UserCategory())->forceFill(['id' => 1, 'category' => 'beginner', 'points' => 10])->save();

        $this->manager = $this->user('project_manager');
        $this->mine = $this->project('Mine', $this->manager->id);
        $this->theirs = $this->project('Theirs', 999);
    }

    private function user(string $role = 'user'): User
    {
        $user = new User();
        $user->forceFill(['category' => 1, 'role' => $role, 'name' => $role . ' ' . uniqid(), 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now()])->save();

        return $user;
    }

    private function project(string $name, int $creator): Project
    {
        $project = new Project();
        $project->forceFill(['name' => $name, 'user_id' => $creator, 'active' => 1])->save();

        return $project;
    }

    public function test_a_manager_makes_a_key_for_a_user_on_their_project_and_sees_it_once(): void
    {
        $agent = $this->user();

        $this->actingAs($this->manager)->post('/api-keys', ['name' => 'reader', 'user_id' => $agent->id, 'projects' => [$this->mine->id]])
            ->assertRedirect('/api-keys')->assertSessionHas('new_api_key');
        $plain = session('new_api_key');

        $this->get('/api-keys')->assertOk()->assertSee('reader')->assertSee($plain);
        $this->get('/api-keys')->assertDontSee($plain);

        $key = PersonalAccessToken::sole();
        $this->assertSame($agent->id, (int) $key->tokenable_id);
        $this->assertSame([$this->mine->id], app(ApiKeys::class)->projectIds($key));
    }

    public function test_a_manager_cannot_reach_beyond_their_projects_or_ordinary_users(): void
    {
        $agent = $this->user();
        $this->actingAs($this->manager);

        $this->post('/api-keys', ['name' => 'k', 'user_id' => $agent->id, 'projects' => [$this->theirs->id]])->assertForbidden();
        $this->post('/api-keys', ['name' => 'k', 'user_id' => $this->user('admin')->id, 'projects' => [$this->mine->id]])->assertForbidden();
        $this->post('/api-keys', ['name' => 'k', 'user_id' => $this->user('project_manager')->id, 'projects' => [$this->mine->id]])->assertForbidden();
        $this->post('/api-keys', ['name' => 'k', 'user_id' => $agent->id, 'every_project' => 1])->assertSessionHasErrors('projects');
        $this->assertSame(0, PersonalAccessToken::count());

        // a key an administrator made for another project: not listed, not revocable
        app(ApiKeys::class)->create($agent, 'elsewhere', [$this->theirs->id]);
        $this->get('/api-keys')->assertOk()->assertDontSee('elsewhere');
        $this->delete('/api-keys/' . PersonalAccessToken::sole()->id)->assertForbidden();
    }

    public function test_administrators_may_give_every_project_but_only_root_a_root_account(): void
    {
        $admin = $this->user('admin');
        $root = $this->user('root');

        $this->actingAs($admin)->post('/api-keys', ['name' => 'all', 'user_id' => $this->user()->id, 'every_project' => 1])->assertSessionHas('new_api_key');
        $this->assertNull(app(ApiKeys::class)->projectIds(PersonalAccessToken::sole()));

        $this->actingAs($admin)->post('/api-keys', ['name' => 'k', 'user_id' => $root->id, 'every_project' => 1])->assertForbidden();
        $this->actingAs($root)->post('/api-keys', ['name' => 'k', 'user_id' => $root->id, 'every_project' => 1])->assertSessionHas('new_api_key');
    }

    public function test_ordinary_users_make_no_keys_but_revoke_their_own(): void
    {
        $user = $this->user();
        app(ApiKeys::class)->create($user, 'mine-to-revoke', [$this->mine->id]);
        $key = PersonalAccessToken::sole();

        $this->actingAs($user)->get('/api-keys')->assertForbidden();
        $this->post('/api-keys', ['name' => 'k', 'user_id' => $user->id, 'projects' => [$this->mine->id]])->assertForbidden();

        $this->actingAs($this->user())->delete('/profile/api-keys/' . $key->id)->assertNotFound();
        $this->actingAs($user)->get('/profile')->assertSee('mine-to-revoke');
        $this->delete('/profile/api-keys/' . $key->id)->assertRedirect('/profile');
        $this->assertSame(0, PersonalAccessToken::count());
    }
}
