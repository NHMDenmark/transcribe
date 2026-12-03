<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The field-view and hide-field buttons go back to the page they came from (the "return" field): only to a page of
 * this site, never to another site a link could put there.
 */
class ReturnAddressTest extends TestCase
{
    use RefreshDatabase;

    private function person(): User
    {
        $cat = new UserCategory();
        $cat->forceFill(['id' => 1, 'category' => 'beginner', 'points' => 0])->save();

        $user = new User();
        $user->forceFill(['category' => 1, 'role' => 'user', 'name' => 'Someone', 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_a_page_of_this_site_is_where_it_goes_back(): void
    {
        $this->actingAs($this->person())->post('/set_field_view', ['field_view' => 'all', 'return' => '/projects/3/42'])
            ->assertRedirect(url('/projects/3/42'));
    }

    public function test_another_site_is_not(): void
    {
        $user = $this->person();

        foreach (['//evil.test/x', '/\\evil.test/x', 'https://evil.test/x'] as $return) {
            $response = $this->actingAs($user)->from('/projects')->post('/toggle_field_ban', ['field_id' => 7, 'return' => $return]);
            $response->assertRedirect(url('/projects'));
        }
    }
}
