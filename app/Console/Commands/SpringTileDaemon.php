<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

final class SpringTileDaemon extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tiles:daemon';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Start a daemon that is looking for missing
        spring tiles and generates them';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // Stop on queue:restart, like the queue workers do: every deploy sends it, and the
        // supervisor starts the daemon again with the new code.
        $restartedAt = Cache::get('illuminate:queue:restart');

        while (Cache::get('illuminate:queue:restart') === $restartedAt) {
            Artisan::call('tiles:generate-global');

            sleep(60);
        }

        return self::SUCCESS;
    }
}
