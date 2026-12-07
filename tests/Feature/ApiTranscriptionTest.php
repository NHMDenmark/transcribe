<?php

namespace Tests\Feature;

use App\Models\CollaborativeField;
use App\Models\Field;
use App\Models\Project;
use App\Models\Specimen;
use App\Models\User;
use App\Models\UserCategory;
use App\Models\ValidatedField;
use App\Services\ApiKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The API: a program with a user's key does what that user does at the form, with the same rules.
 */
class ApiTranscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;
    private Field $locality;
    private Field $date;
    private Field $sex;
    private Field $expertOnly;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([[1, 'beginner', 30, 0], [5, 'expert', 60, 1000]] as [$id, $name, $points, $required]) {
            $cat = new UserCategory();
            $cat->forceFill(['id' => $id, 'category' => $name, 'points' => $points, 'validations_required' => $required])->save();
        }

        $this->locality = $this->field(['name' => 'locality', 'type' => 'text', 'have_doubts' => 1]);
        $this->date = $this->field(['name' => 'date', 'type' => 'text', 'explode_fields' => 'Year|Month|Day', 'explode_char' => '|']);
        $this->sex = $this->field(['name' => 'sex', 'type' => 'radio', 'option_values' => "male\nfemale"]);
        $this->expertOnly = $this->field(['name' => 'determiner', 'type' => 'text', 'min_user_level' => 5]);

        $this->project = $this->project('Moths');
        $this->project->fields()->attach([$this->locality->id, $this->date->id, $this->sex->id, $this->expertOnly->id]);
        foreach (['A1', 'A2'] as $id) {
            Specimen::create(['specimen_id' => $id, 'project_id' => $this->project->id, 'images' => 'https://img.test/' . $id . '.jpg|scans/' . $id . '_b.jpg', 'min_user_level' => 1]);
        }
    }

    private function field(array $attributes): Field
    {
        $field = new Field();
        $field->forceFill($attributes + ['position' => 1, 'min_user_level' => 1])->save();

        return $field;
    }

    private function project(string $name): Project
    {
        $project = new Project();
        $project->forceFill(['name' => $name, 'user_id' => 1, 'active' => 1])->save();

        return $project;
    }

    private function user(int $level = 1, string $role = 'user'): User
    {
        $user = new User();
        $user->forceFill(['category' => $level, 'role' => $role, 'name' => 'Agent ' . uniqid(), 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now()])->save();

        return $user;
    }

    /** Sends the next requests with a key of this user. */
    private function as(User $user, ?array $projects = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(app(ApiKeys::class)->create($user, 'agent', $projects));
    }

    private function submit(string $specimen, array $fields): TestResponse
    {
        return $this->postJson("/api/v1/projects/{$this->project->id}/specimens/$specimen/submissions", ['fields' => $fields]);
    }

    public function test_without_a_key_nothing_answers(): void
    {
        $this->get('/api/v1/projects')->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
        $this->withToken('1|nonsense')->getJson('/api/v1/me')->assertStatus(401);

        // a browser session is not a key
        $this->actingAs($this->user())->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_projects_and_the_next_specimen_with_the_fields_of_the_users_level(): void
    {
        $this->as($this->user())->getJson('/api/v1/projects')->assertOk()->assertJsonPath('projects.0.name', 'Moths');

        $next = $this->getJson("/api/v1/projects/{$this->project->id}/next")->assertOk()
            ->assertJsonPath('specimen.id', 'A1')
            ->assertJsonPath('specimen.images', ['https://img.test/A1.jpg', url('scans/A1_b.jpg')]);

        $fields = collect($next->json('fields'))->keyBy('name');
        $this->assertSame(['date', 'locality', 'sex'], $fields->keys()->sort()->values()->all());   // not the expert's field
        $this->assertSame(['Year', 'Month', 'Day'], $fields['date']['parts']);
        $this->assertSame(['male', 'female'], array_column($fields['sex']['options'], 'value'));
        $this->assertTrue($fields['locality']['allows_doubt']);
    }

    public function test_a_submission_is_the_users_own_with_their_points(): void
    {
        $agent = $this->user();
        $this->as($agent)->submit('A1', [
            ['id' => $this->locality->id, 'lines' => [['value' => 'Boserup', 'doubt' => true]]],
            ['id' => $this->date->id, 'lines' => [['parts' => ['Day' => '12', 'Year' => '1898', 'Month' => '06']]]],
            ['id' => $this->sex->id, 'lines' => [['value' => 'n.a.']]],
        ])->assertStatus(201)->assertJsonPath('validated', []);

        $rows = CollaborativeField::where('user_id', $agent->id)->where('status', 1)->get()->keyBy('field_id');
        $this->assertSame('Boserup', $rows[$this->locality->id]->value);
        $this->assertEquals(1, $rows[$this->locality->id]->doubt);
        $this->assertEquals(30, $rows[$this->locality->id]->points);
        $this->assertEquals($this->project->id, $rows[$this->locality->id]->project_id);
        $this->assertSame('1898|06|12', $rows[$this->date->id]->value);   // saved as the form saves it
        $this->assertSame('n.a.', $rows[$this->sex->id]->value);

        // answered: not offered again
        $this->getJson("/api/v1/projects/{$this->project->id}/next")->assertJsonPath('specimen.id', 'A2');
    }

    public function test_it_is_validated_together_with_a_person_and_differences_are_told(): void
    {
        $person = $this->user();
        $this->actingAs($person)->post('/store_user_response', ['project_id' => $this->project->id, 'specimen_id' => 'A1',
            'field' => [$this->locality->id => [0 => 'Boserup']]]);

        $this->as($this->user())->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'Roskilde']]]])
            ->assertStatus(201)
            ->assertJsonPath('differences.0.yours', 'Roskilde')
            ->assertJsonPath('differences.0.others.0', ['value' => 'Boserup', 'users' => 1]);
        $this->assertSame(0, ValidatedField::count());

        // agreeing: 30 + 30 points
        $this->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'Boserup']]]])
            ->assertStatus(201)->assertJsonPath('validated.0.value', 'Boserup');
    }

    public function test_a_wrong_request_saves_nothing_and_names_the_problems(): void
    {
        $this->as($this->user())->submit('A1', [
            ['id' => $this->locality->id, 'lines' => [['value' => 'Boserup']]],
            ['id' => $this->sex->id, 'lines' => [['value' => 'unknown']]],
            ['id' => $this->date->id, 'lines' => [['value' => '1898']]],
            ['id' => $this->expertOnly->id, 'lines' => [['value' => 'Someone']]],
        ])->assertStatus(422)->assertJsonValidationErrors(['fields.1.lines.0.value', 'fields.2.lines.0.parts', 'fields.3.id']);

        $this->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => '']]]])->assertStatus(422);
        $this->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'a'], ['value' => 'b']]]])->assertStatus(422);
        $this->submit('A1', [])->assertStatus(422);
        $this->submit('ZZ', [['id' => $this->locality->id, 'lines' => [['value' => 'x']]]])->assertStatus(404);

        $this->assertSame(0, CollaborativeField::count());
    }

    public function test_checkboxes_with_and_without_a_separator(): void
    {
        $joined = $this->field(['name' => 'stages', 'type' => 'checkboxes', 'option_values' => "egg\nlarva\nadult", 'choices_separator' => ';']);
        $apart = $this->field(['name' => 'parts', 'type' => 'checkboxes', 'option_values' => "wing\nleg"]);
        $this->project->fields()->attach([$joined->id, $apart->id]);

        $this->as($this->user())->submit('A1', [
            ['id' => $joined->id, 'lines' => [['values' => ['adult', 'egg']]]],
            ['id' => $apart->id, 'lines' => [['value' => 'wing'], ['value' => 'leg']]],
        ])->assertStatus(201);

        $this->assertSame('egg;adult', CollaborativeField::where('field_id', $joined->id)->sole()->value);
        $this->assertSame(['wing', 'leg'], CollaborativeField::where('field_id', $apart->id)->orderBy('position')->pluck('value')->all());
    }

    public function test_skipped_fields_are_not_offered_again(): void
    {
        $this->as($this->user())->postJson("/api/v1/projects/{$this->project->id}/specimens/A1/skip", ['fields' => [$this->locality->id]])->assertOk();

        $next = $this->getJson("/api/v1/projects/{$this->project->id}/next")->assertJsonPath('specimen.id', 'A1');
        $this->assertNotContains($this->locality->id, array_column($next->json('fields'), 'id'));

        $this->postJson("/api/v1/projects/{$this->project->id}/specimens/A1/skip")->assertOk();
        $this->getJson("/api/v1/projects/{$this->project->id}/next")->assertJsonPath('specimen.id', 'A2');

        $this->travel(25)->hours();
        $this->getJson("/api/v1/projects/{$this->project->id}/next")->assertJsonPath('specimen.id', 'A1');
    }

    public function test_only_some_fields_when_asked(): void
    {
        $next = $this->as($this->user())->getJson("/api/v1/projects/{$this->project->id}/next?fields={$this->sex->id}")->assertOk();

        $this->assertSame([$this->sex->id], array_column($next->json('fields'), 'id'));
    }

    public function test_a_key_works_only_on_its_projects(): void
    {
        $other = $this->project('Beetles');

        $this->as($this->user(), [$other->id])->getJson('/api/v1/projects')->assertJsonCount(1, 'projects')->assertJsonPath('projects.0.name', 'Beetles');
        $this->getJson("/api/v1/projects/{$this->project->id}/next")->assertStatus(404);
        $this->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'x']]]])->assertStatus(404);
    }

    /** docs/openapi.json is written by hand: every route is in it, and the answers have the keys it lists. */
    public function test_the_openapi_description_matches_the_api(): void
    {
        $spec = $this->getJson('/api/v1/openapi.json')->assertOk()->assertJsonPath('servers.0.url', url('api/v1'))->json();
        $this->get('/api-docs')->assertOk()->assertSee('openapi.json');

        $routes = collect(\Illuminate\Support\Facades\Route::getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/') && $r->uri() !== 'api/v1/openapi.json')
            ->map(fn ($r) => strtolower($r->methods()[0]) . ' ' . substr($r->uri(), strlen('api/v1')))->sort()->values()->all();
        $described = collect($spec['paths'])
            ->flatMap(fn ($operations, $path) => array_map(fn ($method) => "$method $path", array_keys($operations)))->sort()->values()->all();
        $this->assertSame($routes, $described);

        // every reference points at something
        preg_match_all('~"#\\\\?/([^"]+)"~', json_encode($spec), $references);
        foreach ($references[1] as $reference) {
            $this->assertNotNull(data_get($spec, str_replace(['\\/', '/'], '.', $reference)), $reference);
        }
        $this->assertNotEmpty($references[1]);

        $keys = function (string $schema, array $answer) use ($spec) {
            $this->assertEqualsCanonicalizing(array_keys($spec['components']['schemas'][$schema]['properties']), array_keys($answer), $schema);
        };
        $this->as($this->user());
        $url = "/api/v1/projects/{$this->project->id}";
        $keys('Me', $this->getJson('/api/v1/me')->json());
        $keys('Project', $this->getJson('/api/v1/projects')->json('projects.0'));
        $keys('ProjectWithFields', $this->getJson($url)->json());
        $next = $this->getJson("$url/next")->json();
        $keys('Next', $next);
        $keys('Field', $next['fields'][0]);
        $keys('Saved', $this->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'x']]]])->json());
    }

    public function test_the_user_progresses_like_anybody_else(): void
    {
        UserCategory::where('id', 5)->update(['validations_required' => 1]);
        $person = $this->user();
        $agent = $this->user();

        $this->as($person)->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'Boserup']]]]);
        $this->as($agent)->submit('A1', [['id' => $this->locality->id, 'lines' => [['value' => 'Boserup']]]]);

        $this->assertEquals(5, $agent->fresh()->category);
        $this->app['auth']->forgetGuards();   // a new request reads the user again
        $this->getJson('/api/v1/me')->assertJsonPath('level', 'expert')->assertJsonPath('submissions.validated', 1);
    }
}
