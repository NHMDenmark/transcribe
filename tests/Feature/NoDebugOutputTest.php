<?php

namespace Tests\Feature;

use App\Services\AutoValidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Debug output (print_r, echo) written during a request ends up in the response of whoever triggered it, ahead of the
 * redirect or the JSON. The automatic validation that follows every submission must stay silent.
 */
class NoDebugOutputTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_automatic_validation_after_a_submission_prints_nothing(): void
    {
        ob_start();
        try {
            app(AutoValidation::class)->forSpecimen(123456);
        } finally {
            $printed = ob_get_clean();
        }

        $this->assertSame('', $printed);
    }
}
