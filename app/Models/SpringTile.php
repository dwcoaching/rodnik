<?php

declare(strict_types=1);

namespace App\Models;

use App\Library\SpringsGeoJSON;
use App\Services\SourceRaster\RasterPyramid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SpringTile extends Model
{
    use HasFactory;

    public const DISK = 'tiles';

    public const LIMITS = [
        '0' => 1000,
        '5' => 1000,
        '8' => 0,
    ];

    protected $fillable = [
        'z', 'x', 'y',
    ];

    protected $geoJSONString = null;

    public static function checkXYZ($x, $y, $z)
    {
        if (! in_array($z, array_keys(static::LIMITS))) {
            abort(404);
        }

        $tileCount = pow(2, $z);

        if ($x < 0 || $y < 0 || $x >= $tileCount || $y >= $tileCount) {
            abort(404);
        }
    }

    public static function fromXYZ($x, $y, $z)
    {
        static::checkXYZ($x, $y, $z);

        return static::firstOrCreate([
            'x' => $x,
            'y' => $y,
            'z' => $z,
        ]);
    }

    public static function fromCoordinates($longitude, $latitude)
    {
        $longitude = (float) $longitude;
        $latitude = (float) $latitude;
        $zoom = collect(array_keys(static::LIMITS));

        $springTiles = $zoom->map(function ($z) use ($longitude, $latitude) {
            $x = floor((($longitude + 180) / 360) * pow(2, $z));
            $y = floor((1 - log(tan(deg2rad($latitude)) + 1 / cos(deg2rad($latitude))) / pi()) / 2 * pow(2, $z));

            return static::fromXYZ($x, $y, $z);
        });

        return $springTiles;
    }

    /**
     * Someone who edits a spring has to find the change on the map at once, so the files around it
     * are removed and the next request builds them. The world tile is the exception: every visitor
     * loads it, it takes seconds to build, and it shows a random sample anyway. An import changes
     * thousands of springs nobody is watching, so it leaves all overview tiles to the background.
     */
    public static function invalidate($longitude, $latitude, bool $byImport = false)
    {
        $springTiles = static::fromCoordinates($longitude, $latitude);
        $springTiles->each(function ($item) use ($byImport) {
            $item->isWorld() || ($byImport && $item->isOverview())
                ? $item->markStale()
                : $item->deleteFile();
        });

        if (static::DISK === self::DISK) {
            app(RasterPyramid::class)->invalidate((float) $longitude, (float) $latitude);
        }

        return $springTiles;
    }

    public function geoJSON()
    {
        if ($this->geoJSONString === null) {
            $this->geoJSONString = $this->generateGeoJSONString();
        }

        return $this->geoJSONString;
    }

    public function getLimit()
    {
        return static::LIMITS[$this->z];
    }

    public function generateGeoJSONString()
    {
        $springsQuery = Spring::query()
            ->whereNull('springs.hidden_at')
            ->whereNull('springs.redirect_to_spring_id')
            ->withVisibleReportConditions()
            ->withCount('visibleReports as reports_count');

        if ($this->getLimit()) {
            $randomQuery = $this->getRandomQuery();

            $springsQuery->joinSub($randomQuery, 'randomSprings', function ($join) {
                $join->on('springs.id', '=', 'randomSprings.id');
            });
        } else {
            $springsQuery
                ->where($this->getCoordinatesFunction());
        }

        $springs = $springsQuery->get();

        return SpringsGeoJSON::convert($springs);
    }

    public function path()
    {
        return '/'.$this->z.'/'.$this->x.'/'.$this->y.'.json';
    }

    /**
     * Overview tiles show a random sample of a huge area, so a slightly old one is as good as new.
     */
    public function isOverview(): bool
    {
        return $this->getLimit() > 0;
    }

    public function isWorld(): bool
    {
        return (int) $this->z === 0;
    }

    /**
     * Ask tiles:daemon for a new file and keep serving the old one meanwhile.
     *
     * An overview tile takes seconds to build, and the world one changes with every spring. When
     * its file was deleted instead, each visitor started a build of their own, and the OSM import,
     * which touches a spring several times a second, took the site down for two hours.
     */
    public function markStale(): void
    {
        $this->generated_at = null;
        $this->save();
    }

    public function saveFile()
    {
        // Stamped before the springs are read: a change that lands during the build clears the
        // stamp again, and the tile gets another build.
        $this->generated_at = now();
        $this->save();

        try {
            $this->replaceFile($this->geoJSON());
        } catch (Throwable $exception) {
            $this->markStale();

            throw $exception;
        }
    }

    /**
     * Nginx serves these files directly, so it must never find a half-written one.
     */
    private function replaceFile(string $contents): void
    {
        $disk = Storage::disk(static::DISK);
        $temporaryPath = $this->path().'.'.Str::random(8).'.tmp';

        $disk->put($temporaryPath, $contents);
        $disk->move($temporaryPath, $this->path());
    }

    public function deleteFile()
    {
        if (Storage::disk(static::DISK)->exists($this->path())) {
            Storage::disk(static::DISK)->delete($this->path());
        }

        $this->generated_at = null;
        $this->save();
    }

    public function getRandomQuery()
    {
        return Spring::query()
            ->select('springs.id')
            ->whereNull('springs.hidden_at')
            ->whereNull('springs.redirect_to_spring_id')
            ->where($this->getCoordinatesFunction())
            ->inRandomOrder()
            ->limit($this->getLimit());
    }

    public function getCoordinatesFunction()
    {
        $tileCount = pow(2, $this->z);
        $longitude_from = $this->x / $tileCount * 360 - 180;
        $longitude_to = ($this->x + 1) / $tileCount * 360 - 180;

        $latitude_from = rad2deg(atan(sinh(pi() * (1 - 2 * ($this->y + 1) / $tileCount))));
        $latitude_to = rad2deg(atan(sinh(pi() * (1 - 2 * $this->y / $tileCount))));

        $coordinatesFunction = function ($query) use ($latitude_from, $latitude_to, $longitude_from, $longitude_to) {
            $query->where('latitude', '>', $latitude_from)
                ->where('latitude', '<', $latitude_to)
                ->where('longitude', '>', $longitude_from)
                ->where('longitude', '<', $longitude_to);
        };

        return $coordinatesFunction;
    }
}
