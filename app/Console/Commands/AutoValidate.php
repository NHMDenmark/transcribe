<?php

namespace App\Console\Commands;

use App\Services\AutoValidation;
use Illuminate\Console\Command;

class AutoValidate extends Command
{
    protected $signature = 'platform:autovalidate';

    protected $description = 'Validate every value whose agreeing submissions reach the points needed (each submission already does this for its own specimen: this only catches up on lines left behind, e.g. by an interrupted request)';

    public function handle(AutoValidation $validation): int
    {
        $count = $validation->all();
        $this->components->info("$count value(s) validated.");

        return self::SUCCESS;
    }
}
