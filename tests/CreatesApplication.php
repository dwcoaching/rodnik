<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->refuseNonTestingDatabase($app);

        return $app;
    }

    /**
     * RefreshDatabase drops every table, so stop before it can reach a real database.
     */
    private function refuseNonTestingDatabase(Application $app): void
    {
        $database = $app->make('db')->connection()->getDatabaseName();

        if (! $app->environment('testing') || ! in_array($database, ['rodnik_test', 'rodnik_testing'], true)) {
            throw new RuntimeException("Tests refused to run: environment [{$app->environment()}], database [{$database}].");
        }
    }
}
