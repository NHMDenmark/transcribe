<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\Project;
use App\Models\Specimen;
use App\Models\User;
use App\Models\UserCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The project actions that lean on the services (the next specimen, the progress figures) answer as they should.
 */
class ProjectActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Project $project;
    private Field $field;

    protected function setUp(): void
    {
        parent::setUp();

        $cat = new UserCategory();
        $cat->forceFill(['id' => 5, 'category' => 'level 5', 'points' => 20])->save();

        $this->admin = new User();
        $this->admin->forceFill(['category' => 5, 'role' => 'root', 'name' => 'Root', 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now(), 'field_view' => 'all'])->save();

        $this->field = new Field();
        $this->field->name = 'locality';
        $this->field->type = 'text';
        $this->field->position = 1;
        $this->field->min_user_level = 5;
        $this->field->save();

        $this->project = new Project();
        $this->project->name = 'P';
        $this->project->user_id = $this->admin->id;
        $this->project->active = 1;
        $this->project->field_view_default = 'all';
        $this->project->save();
        $this->project->fields()->attach($this->field->id);

        Specimen::create(['specimen_id' => '7070', 'project_id' => $this->project->id, 'images' => 'a.jpg', 'min_user_level' => 5]);
    }

    public function test_start_opens_the_next_specimen(): void
    {
        $this->actingAs($this->admin)->get('/projects/' . $this->project->id . '/start')
            ->assertRedirect('/projects/' . $this->project->id . '/7070');
    }

    public function test_changing_the_fields_of_a_project_saves_them_and_its_figures(): void
    {
        $this->actingAs($this->admin)->post('/project_update_fields', ['project_id' => $this->project->id, 'field' => []])
            ->assertRedirect('projects/' . $this->project->id . '/fields');

        $this->project->refresh();
        $this->assertCount(0, $this->project->fields);
        $this->assertEquals(0, $this->project->possible_fields);
    }
}
