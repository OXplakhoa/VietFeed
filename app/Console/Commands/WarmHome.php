<?php

namespace App\Console\Commands;

use App\Content\HomeEdition;
use Illuminate\Console\Command;

class WarmHome extends Command
{
    protected $signature = 'home:warm';

    protected $description = 'Warm the home page caches so visitors never wait on a cold rebuild';

    public function handle(HomeEdition $edition): int
    {
        $edition->warm();

        return self::SUCCESS;
    }
}
