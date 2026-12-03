<?php

namespace Tests\Unit;

use App\Models\Project;
use Tests\TestCase;

class ProjectProgressTest extends TestCase
{
    public function test_the_percentage_is_completed_fields_out_of_every_field_of_every_specimen(): void
    {
        $project = new Project();
        $project->specimens_count = 4;
        $project->possible_fields = 5;
        $project->fields_completed = 5;

        $this->assertEquals(25, $project->completed_percent);
    }

    public function test_an_empty_project_is_at_zero(): void
    {
        $project = new Project();
        $project->specimens_count = 0;
        $project->possible_fields = 5;
        $project->fields_completed = 0;

        $this->assertEquals(0, $project->completed_percent);
    }
}
