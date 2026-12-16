<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OverpassBatch;
use App\Models\SpringTile;
use App\Models\WateredSpringTile;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

final class SpringTilesGlobalGenerate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tiles:generate-global';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Build the files of new and outdated map tiles';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $tiles = $this->staleTiles(SpringTile::class);

        foreach ($tiles as $tile) {
            echo "Generating File for Spring Tile /{$tile->z}/{$tile->x}/{$tile->y}/\n";
            $starttime = microtime(true);
            $tile->saveFile();
            $time = round(microtime(true) - $starttime, 2);
            echo "Generated in {$time}\n\n";
        }

        $tiles = $this->staleTiles(WateredSpringTile::class);

        foreach ($tiles as $tile) {
            echo "Generating File for Watered Spring Tile /{$tile->z}/{$tile->x}/{$tile->y}/\n";
            $starttime = microtime(true);
            $tile->saveFile();
            $time = round(microtime(true) - $starttime, 2);
            echo "Generated in {$time}\n\n";
        }
    }

    /**
     * An OSM import outdates the overview tiles all the time, so they wait until it has parsed
     * everything and are drawn once. Until then visitors get the previous files.
     *
     * @param  class-string<SpringTile>  $tileClass
     * @return Collection<int, SpringTile>
     */
    private function staleTiles(string $tileClass): Collection
    {
        $tiles = $tileClass::whereNull('generated_at')->get();

        if (! OverpassBatch::isParsing()) {
            return $tiles;
        }

        return $tiles->reject(fn (SpringTile $tile): bool => $tile->isOverview());
    }
}
