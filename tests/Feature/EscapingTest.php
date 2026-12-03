<?php

namespace Tests\Feature;

use App\Models\CollaborativeField;
use App\Models\Comment;
use App\Models\Field;
use App\Models\Language;
use App\Models\Project;
use App\Models\Specimen;
use App\Models\User;
use App\Models\UserCategory;
use App\Models\ValidatedField;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What users type (values, comments, names) is shown to other people, administrators included: it must reach the
 * page as text, never as markup.
 */
class EscapingTest extends TestCase
{
    use RefreshDatabase;

    private const ATTACK = '<img src=x onerror=alert(1)>';

    private Field $field;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $cat = new UserCategory();
        $cat->id = 5;
        $cat->category = 'level 5';
        $cat->points = 20;
        $cat->save();

        $this->field = new Field();
        $this->field->name = 'locality';
        $this->field->type = 'text';
        $this->field->position = 1;
        $this->field->min_user_level = 5;
        $this->field->save();

        $this->project = new Project();
        $this->project->name = 'P';
        $this->project->user_id = 1;
        $this->project->active = 1;
        $this->project->field_view_default = 'all';
        $this->project->save();
        $this->project->fields()->attach($this->field->id);

        Specimen::create(['specimen_id' => '4242', 'project_id' => $this->project->id, 'images' => 'a.jpg']);
    }

    private function person(string $role = 'user', string $name = 'Someone'): User
    {
        $user = new User();
        $user->category = 5;
        $user->role = $role;
        $user->name = $name;
        $user->email = uniqid() . '@example.test';
        $user->password = bcrypt('password');
        $user->email_verified_at = now();
        $user->field_view = 'all';
        $user->save();

        return $user;
    }

    public function test_comment_html_escapes_first_and_then_links_addresses(): void
    {
        $this->assertSame('&lt;b&gt;hi&lt;/b&gt;', comment_html('<b>hi</b>'));
        $this->assertSame(
            'see <a href="https://example.org/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">https://example.org/a?b=1&amp;c=2</a>.',
            comment_html('see https://example.org/a?b=1&c=2.')
        );
        $this->assertStringNotContainsString('<script', comment_html('https://x.org/"><script>alert(1)</script>'));
        $this->assertStringNotContainsString('href="javascript', comment_html('javascript:alert(1)'));
    }

    public function test_a_comment_is_shown_as_text_on_the_home_page_and_the_comments_page(): void
    {
        $author = $this->person();
        $comment = new Comment();
        $comment->value = self::ATTACK;
        $comment->specimen_id = '4242';
        $comment->field_id = $this->field->id;
        $comment->project_id = $this->project->id;
        $comment->user_id = $author->id;
        $comment->status = 1;
        $comment->save();

        $admin = $this->person('admin');
        foreach (['/', '/comments'] as $url) {
            $page = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString(self::ATTACK, $page, $url);
            $this->assertStringContainsString(e(self::ATTACK), $page, $url);
        }
    }

    public function test_a_new_comment_comes_back_as_text(): void
    {
        $response = $this->actingAs($this->person())->post('/submit_comment', [
            'comment_value' => self::ATTACK,
            'comment_specimen_id' => '4242',
            'comment_field_id' => $this->field->id,
            'comment_project_id' => $this->project->id,
            'last_comment_id' => 0,
        ])->assertOk();

        $this->assertStringNotContainsString(self::ATTACK, $response->json('html'));
        $this->assertStringContainsString(e(self::ATTACK), $response->json('html'));
    }

    public function test_only_the_author_deletes_a_comment(): void
    {
        $author = $this->person();
        $comment = new Comment();
        $comment->forceFill(['value' => 'x', 'specimen_id' => '4242', 'field_id' => $this->field->id, 'user_id' => $author->id, 'status' => 1])->save();

        $this->actingAs($this->person())->post('/delete_comment', ['comment_id' => $comment->id])->assertForbidden();
        $this->assertSame(1, (int) $comment->fresh()->status);

        $this->actingAs($author)->post('/delete_comment', ['comment_id' => $comment->id])->assertOk();
        $this->assertSame(0, (int) $comment->fresh()->status);
    }

    public function test_submitted_and_validated_values_are_shown_as_text_to_administrators(): void
    {
        $user = $this->person();
        $row = new CollaborativeField();
        $row->forceFill(['specimen_id' => '4242', 'field_id' => $this->field->id, 'position' => 1, 'value' => self::ATTACK,
            'user_id' => $user->id, 'status' => 1, 'points' => 20, 'project_id' => $this->project->id])->save();

        $valid = new ValidatedField();
        $valid->forceFill(['specimen_id' => '4242', 'field_id' => $this->field->id, 'position' => 1, 'value' => self::ATTACK,
            'user_id' => $user->id, 'status' => 3, 'error' => '<b>from Specify</b>', 'project_id' => $this->project->id])->save();

        $admin = $this->person('admin');
        foreach (['/all_submissions', '/validated'] as $url) {
            $page = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString(self::ATTACK, $page, $url);
        }
        $this->assertStringNotContainsString('<b>from Specify</b>', $this->actingAs($admin)->get('/validated')->getContent());
    }

    public function test_a_name_cannot_break_out_of_the_users_list(): void
    {
        $this->person('user', '" onmouseover="alert(1)');

        $page = $this->actingAs($this->person('admin'))->get('/users')->assertOk()->getContent();

        $this->assertStringNotContainsString('" onmouseover="alert(1)', $page);
    }

    public function test_the_list_of_validated_values_ignores_an_unknown_sort(): void
    {
        $this->actingAs($this->person('admin'))->get('/validated?sort=nonsense&direction=sideways')->assertOk();
    }

    public function test_the_language_cookie_counts_only_for_a_language_of_the_platform(): void
    {
        foreach (['en', 'pt'] as $i => $iso) {
            $language = new Language();
            $language->forceFill(['iso2' => $iso, 'text' => $iso, 'active' => 1, 'master' => $i === 0 ? 1 : 0])->save();
        }

        // the menu sets it from JavaScript and the application reads it as it is ($_COOKIE)
        $_COOKIE['active_language'] = '"><script>x</script>';
        try {
            $page = $this->actingAs($this->person())->get('/')->assertOk()->getContent();
        } finally {
            unset($_COOKIE['active_language']);
        }
        $this->assertStringNotContainsString('<script>x</script>', $page);
    }
}
