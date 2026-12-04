<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Specimen;
use App\Models\User;
use App\Models\UserCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * An upload of specimens is all or nothing: a file with a bad row leaves the project's specimens as they were, also
 * when it was meant to replace them.
 */
class SpecimenImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $cat = new UserCategory();
        $cat->forceFill(['id' => 5, 'category' => 'level 5', 'points' => 20])->save();

        $this->admin = new User();
        $this->admin->forceFill(['category' => 5, 'role' => 'root', 'name' => 'Root', 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now()])->save();

        $this->project = new Project();
        $this->project->name = 'P';
        $this->project->user_id = $this->admin->id;
        $this->project->active = 1;
        $this->project->save();

        Specimen::create(['specimen_id' => 'old-1', 'project_id' => $this->project->id, 'images' => 'a.jpg']);
    }

    private function upload(string $csv): \Illuminate\Testing\TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $csv);

        return $this->actingAs($this->admin)->post('/import', [
            'project_id' => $this->project->id,
            'min_user_level' => 5,
            'replace_update' => 0,   // replace
            'file' => new UploadedFile($path, 'specimens.csv', 'text/csv', null, true),
        ]);
    }

    public function test_a_file_with_a_bad_row_changes_nothing(): void
    {
        $this->upload("specimen_id,images\nnew-1,b.jpg\nnew-2,\n")->assertSessionHasErrors();

        $this->assertSame(['old-1'], Specimen::where('project_id', $this->project->id)->pluck('specimen_id')->all());
    }

    public function test_a_good_file_replaces_the_specimens(): void
    {
        $this->upload("specimen_id,images\nnew-1,b.jpg\nnew-2,c.jpg|d.jpg\n")
            ->assertRedirect('projects/' . $this->project->id . '/specimens');

        $this->assertEqualsCanonicalizing(['new-1', 'new-2'],
            Specimen::where('project_id', $this->project->id)->pluck('specimen_id')->all());
    }
}
