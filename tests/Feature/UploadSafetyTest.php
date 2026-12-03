<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Models\UserCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Uploaded images are stored in public/, which the web server serves (and would run, for a .php file): the name of
 * the stored file is made by the platform, with the extension of what the file really is.
 */
class UploadSafetyTest extends TestCase
{
    use RefreshDatabase;

    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        $cat = new UserCategory();
        $cat->forceFill(['id' => 5, 'category' => 'level 5', 'points' => 20])->save();

        $user = new User();
        $user->forceFill(['category' => 5, 'role' => 'root', 'name' => 'Root', 'email' => uniqid() . '@example.test',
            'password' => bcrypt('password'), 'email_verified_at' => now()])->save();

        return $user;
    }

    /** A real PNG, sent under another name (.html would be served as a page, .php run by the server). */
    private function disguisedPng(string $name = 'evil.html'): UploadedFile
    {
        $image = imagecreatetruecolor(4, 4);
        $path = tempnam(sys_get_temp_dir(), 'png');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public function test_a_project_cover_is_stored_with_the_extension_of_what_it_is(): void
    {
        $this->actingAs($this->admin())->post('/projects', [
            'name' => 'Moths',
            'active' => 'on',
            'cover_image' => $this->disguisedPng(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $stored = Project::where('name', 'Moths')->sole()->cover_image;
        $this->created[] = public_path('cover_images/' . $stored);

        $this->assertStringEndsWith('.png', $stored);
        $this->assertStringNotContainsString('.html', $stored);
        $this->assertFileExists(public_path('cover_images/' . $stored));
    }

    public function test_a_language_takes_no_file_and_a_code_of_letters_only(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/languages', ['iso2' => 'x"y', 'text' => 'Bad'])->assertSessionHasErrors('iso2');

        $this->actingAs($admin)->post('/languages', ['iso2' => 'pt', 'text' => 'Português', 'cover_image' => $this->disguisedPng('evil.php')])->assertRedirect();
        $this->assertSame('noimage.jpg', \App\Models\Language::where('iso2', 'pt')->sole()->cover_image);
    }
}
