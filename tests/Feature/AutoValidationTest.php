<?php

namespace Tests\Feature;

use App\Models\CollaborativeField;
use App\Models\User;
use App\Models\UserCategory;
use App\Models\ValidatedField;
use App\Services\AutoValidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutoValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // three levels; the middle one is reached with 1 valid submission, the top one with 2
        foreach ([[5, 20, 0], [4, 30, 1], [3, 40, 2]] as [$id, $points, $required]) {
            $level = new UserCategory();
            $level->id = $id;
            $level->category = 'level ' . $id;
            $level->points = $points;
            $level->validations_required = $required;
            $level->save();
        }
    }

    private function person(string $name): User
    {
        $user = new User();
        $user->name = $name;
        $user->email = uniqid() . '@example.test';
        $user->password = bcrypt('password');
        $user->category = 5;
        $user->role = 'user';
        $user->save();

        return $user;
    }

    private function submit(User $user, string $value, int $points, string $specimen = '100'): void
    {
        $row = new CollaborativeField();
        $row->specimen_id = $specimen;
        $row->field_id = 1;
        $row->position = 1;
        $row->value = $value;
        $row->points = $points;
        $row->user_id = $user->id;
        $row->status = 1;
        $row->project_id = 7;
        $row->save();
    }

    public function test_nothing_is_validated_below_the_points_needed(): void
    {
        $this->submit($this->person('a'), 'Lisbon', 20);
        $this->submit($this->person('b'), 'Lisbon', 20);

        app(AutoValidation::class)->forSpecimen('100');

        $this->assertSame(0, ValidatedField::count());
    }

    public function test_agreeing_submissions_validate_the_value_and_settle_the_line(): void
    {
        $a = $this->person('a');
        $b = $this->person('b');
        $c = $this->person('c');
        $this->submit($a, 'Lisbon', 30);
        $this->submit($b, 'Lisbon', 30);
        $this->submit($c, 'Porto', 30);

        app(AutoValidation::class)->forSpecimen('100');

        $valid = ValidatedField::sole();
        $this->assertSame('Lisbon', $valid->value);
        $this->assertSame(7, (int) $valid->project_id);
        $this->assertSame([2, 2, 3], CollaborativeField::orderBy('id')->pluck('status')->map(fn ($s) => (int) $s)->all());

        // the people who agreed are counted and move up the level their valid submissions reach
        $this->assertSame(1, (int) $a->fresh()->validated);
        $this->assertSame(4, (int) $a->fresh()->category);
        $this->assertSame(5, (int) $c->fresh()->category, 'a rejected submission does not promote');
    }

    public function test_a_new_validation_supersedes_the_earlier_one_of_the_line(): void
    {
        $first = app(AutoValidation::class)->validate(['specimen_id' => '100', 'field_id' => 1, 'position' => 1, 'value' => 'old'], 'system');
        app(AutoValidation::class)->validate(['specimen_id' => '100', 'field_id' => 1, 'position' => 1, 'value' => 'new'], 'system');

        $this->assertSame(0, (int) ValidatedField::find($first)->status);
        $this->assertSame('new', ValidatedField::where('status', 1)->sole()->value);
    }

    public function test_the_command_validates_every_specimen_and_a_level_is_never_lowered(): void
    {
        $a = $this->person('a');
        $a->category = 3;
        $a->save();
        $this->submit($a, 'x', 60, '100');
        $this->submit($a, 'y', 60, '200');

        $this->artisan('platform:autovalidate')->assertSuccessful();

        $this->assertSame(2, ValidatedField::count());
        $this->assertSame(3, (int) $a->fresh()->category);
    }
}
