<?php

namespace Tests\Unit;

use App\Models\SyncRun;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Carbon 3 (Laravel 11 and later) returns signed, fractional seconds from diffInSeconds(). The places that show a duration
 * must keep answering whole, non-negative seconds.
 */
class DurationsTest extends TestCase
{
    public function test_a_sync_run_reports_whole_seconds(): void
    {
        $run = new SyncRun();
        $run->started_at = Carbon::parse('2026-01-01 10:00:00');
        $run->finished_at = Carbon::parse('2026-01-01 10:01:05');

        $this->assertSame(65, $run->seconds());
    }

    public function test_a_sync_run_is_never_negative(): void
    {
        $run = new SyncRun();
        $run->started_at = Carbon::parse('2026-01-01 10:00:05');
        $run->finished_at = Carbon::parse('2026-01-01 10:00:00');

        $this->assertSame(5, $run->seconds());
    }

    public function test_a_run_still_going_has_no_duration(): void
    {
        $run = new SyncRun();
        $run->started_at = Carbon::parse('2026-01-01 10:00:00');

        $this->assertNull($run->seconds());
    }
}
