<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\SitemapCatalog;
use Illuminate\Console\Command;

final class SitemapRefresh extends Command
{
    protected $signature = 'sitemap:refresh';

    protected $description = 'Recompute the cached places and source count listed in the sitemaps';

    public function handle(SitemapCatalog $catalog): int
    {
        $catalog->refresh();
        $this->info('Sitemaps refreshed.');

        return self::SUCCESS;
    }
}
