<?php

namespace Tests\Feature;

use App\Models\CollaborativeField;
use App\Models\Field;
use App\Models\Project;
use App\Models\Specimen;
use App\Models\User;
use App\Models\UserCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The transcription form only shows a specimen of the project and the fields this person may work on; a hand-made
 * request that sends anything else has it left out.
 */
class SubmissionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;
    private Field $open;      // in the project, at the person's level
    private Field $higher;    // in the project, above the person's level
    private Field $elsewhere; // not in the project
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([[1, 'beginner', 0], [5, 'expert', 100]] as [$id, $name, $points]) {
            $cat = new UserCategory();
            $cat->forceFill(['id' => $id, 'category' => $name, 'points' => $points])->save();
        }

        $this->open = $this->field('locality', 1);
        $this->higher = $this->field('determiner', 5);
        $this->elsewhere = $this->field('habitat', 1);

        $this->project = new Project();
        $this->project->name = 'P';
        $this->project->user_id = 1;
        $this->project->active = 1;
        $this->project->field_view_default = 'all';
        $this->project->save();
        $this->project->fields()->attach([$this->open->id, $this->higher->id]);

        Specimen::create(['specimen_id' => '5151', 'project_id' => $this->project->id, 'images' => 'a.jpg']);

        $this->user = new User();
        $this->user->forceFill(['category' => 1, 'role' => 'user', 'name' => 'Someone', 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now(), 'field_view' => 'all'])->save();
    }

    private function field(string $name, int $level): Field
    {
        $field = new Field();
        $field->name = $name;
        $field->type = 'text';
        $field->position = 1;
        $field->min_user_level = $level;
        $field->save();

        return $field;
    }

    public function test_only_the_fields_the_person_may_work_on_are_stored(): void
    {
        $this->actingAs($this->user)->post('/store_user_response', [
            'project_id' => $this->project->id,
            'specimen_id' => '5151',
            'field' => [
                $this->open->id => [0 => 'Copenhagen'],
                $this->higher->id => [0 => 'Someone else'],
                $this->elsewhere->id => [0 => 'Forest'],
                999999 => [0 => 'No such field'],
            ],
        ]);

        $stored = CollaborativeField::where('specimen_id', '5151')->pluck('value', 'field_id')->all();
        $this->assertSame([$this->open->id => 'Copenhagen'], $stored);
    }

    public function test_a_specimen_of_another_project_is_refused(): void
    {
        $this->actingAs($this->user)->post('/store_user_response', [
            'project_id' => $this->project->id,
            'specimen_id' => 'not-in-this-project',
            'field' => [$this->open->id => [0 => 'Copenhagen']],
        ])->assertRedirect('/projects');

        $this->assertSame(0, CollaborativeField::count());
    }

    public function test_a_value_that_is_not_a_list_of_lines_is_ignored(): void
    {
        $this->actingAs($this->user)->post('/store_user_response', [
            'project_id' => $this->project->id,
            'specimen_id' => '5151',
            'field' => [$this->open->id => 'just a string'],
        ]);

        $this->assertSame(0, CollaborativeField::count());
    }
}
