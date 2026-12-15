<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserCategory;
use App\Services\ApiKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Who may make and revoke API keys: a key submits in a person's name, so only administrators do, and only root for
 * a root account.
 */
class ApiKeysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new UserCategory())->forceFill(['id' => 1, 'category' => 'beginner', 'points' => 10])->save();
    }

    private function user(string $role = 'user'): User
    {
        $user = new User();
        $user->forceFill(['category' => 1, 'role' => $role, 'name' => $role . ' ' . uniqid(), 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_an_administrator_adds_a_user_for_a_program_and_gives_it_a_key(): void
    {
        $this->actingAs($this->user('admin'))->post('/user_edit', ['user_id' => '', 'name' => 'Label reader', 'email' => 'reader@example.test', 'category' => 1])
            ->assertRedirect('/users');
        $agent = User::where('email', 'reader@example.test')->sole();

        $this->post('/api-keys', ['name' => 'reader', 'user_id' => $agent->id])->assertRedirect('/api-keys')->assertSessionHas('new_api_key');
        $plain = session('new_api_key');
        $this->get('/api-keys')->assertOk()->assertSee('reader')->assertSee($plain);
        $this->get('/api-keys')->assertDontSee($plain);

        // the account has no password: nobody signs in with it, the key is the way in
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post('/login', ['email' => 'reader@example.test', 'password' => 'password']);
        $this->assertGuest();
        $this->withToken($plain)->getJson('/api/v1/me')->assertOk()->assertJsonPath('name', 'Label reader')->assertJsonPath('level', 'beginner');
    }

    public function test_rotating_replaces_the_secret_and_nothing_else(): void
    {
        $admin = $this->user('admin');
        $agent = $this->user();
        $old = app(ApiKeys::class)->create($agent, 'reader');
        $id = PersonalAccessToken::sole()->id;

        $this->actingAs($agent)->post("/api-keys/$id/rotate")->assertForbidden();
        $this->actingAs($admin)->post("/api-keys/$id/rotate")->assertRedirect('/api-keys')->assertSessionHas('new_api_key');
        $new = session('new_api_key');
        $this->get('/api-keys')->assertOk()->assertSee($new);

        $this->assertSame([$id, 'reader'], [PersonalAccessToken::sole()->id, PersonalAccessToken::sole()->name]);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withToken($old)->getJson('/api/v1/me')->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withToken($new)->getJson('/api/v1/me')->assertOk();

        $root = $this->user('root');
        app(ApiKeys::class)->create($root, 'of-root');
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post('/api-keys/' . PersonalAccessToken::where('name', 'of-root')->value('id') . '/rotate')->assertForbidden();
    }

    public function test_only_root_gives_or_takes_the_key_of_a_root_account(): void
    {
        $admin = $this->user('admin');
        $root = $this->user('root');

        $this->actingAs($admin)->post('/api-keys', ['name' => 'k', 'user_id' => $root->id])->assertForbidden();
        $this->actingAs($root)->post('/api-keys', ['name' => 'of-root', 'user_id' => $root->id])->assertSessionHas('new_api_key');

        $this->actingAs($admin)->get('/api-keys')->assertOk()->assertDontSee('of-root');
        $this->delete('/api-keys/' . PersonalAccessToken::sole()->id)->assertForbidden();
        $this->actingAs($root)->delete('/api-keys/' . PersonalAccessToken::sole()->id)->assertRedirect('/api-keys');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_others_make_no_keys_but_revoke_their_own(): void
    {
        $user = $this->user();
        app(ApiKeys::class)->create($user, 'mine-to-revoke');
        $key = PersonalAccessToken::sole();

        foreach ([$user, $this->user('project_manager')] as $other) {
            $this->actingAs($other)->get('/api-keys')->assertForbidden();
            $this->post('/api-keys', ['name' => 'k', 'user_id' => $other->id])->assertForbidden();
            $this->delete('/api-keys/' . $key->id)->assertForbidden();
        }

        $this->actingAs($this->user())->delete('/profile/api-keys/' . $key->id)->assertNotFound();
        $this->actingAs($user)->get('/profile')->assertSee('mine-to-revoke');
        $this->delete('/profile/api-keys/' . $key->id)->assertRedirect('/profile');
        $this->assertSame(0, PersonalAccessToken::count());
    }
}
