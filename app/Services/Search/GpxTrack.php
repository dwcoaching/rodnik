<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Rules\GeoJsonTrackRule;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use XMLReader;

/** Convert just the route lines to the same FeatureCollection the map stores. */
final class GpxTrack
{
    public function read(UploadedFile $file): string
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader;
        try {
            if (! $reader->open($file->getRealPath(), null, LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0))) {
                throw new InvalidArgumentException('Cannot open GPX file.');
            }

            return $this->lines($reader);
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function lines(XMLReader $reader): string
    {
        $lines = [];
        $count = 0;
        $path = [];
        $line = [];

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                throw new InvalidArgumentException('GPX must not contain a document type declaration.');
            }
            if ($reader->nodeType !== XMLReader::ELEMENT && $reader->nodeType !== XMLReader::END_ELEMENT) {
                continue;
            }

            $path = array_slice($path, 0, $reader->depth);
            $path[] = $reader->localName;
            $node = implode('/', $path);
            if ($node === 'gpx/trk/trkseg' || $node === 'gpx/rte') {
                if ($reader->nodeType === XMLReader::END_ELEMENT && count($line) >= 2) {
                    $lines[] = $line;
                }
                $line = [];
            } elseif ($reader->nodeType === XMLReader::ELEMENT
                && ($node === 'gpx/trk/trkseg/trkpt' || $node === 'gpx/rte/rtept')) {
                $lon = $reader->getAttribute('lon');
                $lat = $reader->getAttribute('lat');
                if (! is_numeric($lon) || ! is_numeric($lat) || abs((float) $lon) > 180 || abs((float) $lat) > 90) {
                    throw new InvalidArgumentException('Each route point needs a valid latitude and longitude.');
                }
                if (++$count > GeoJsonTrackRule::MAX_COORDINATES) {
                    throw new InvalidArgumentException('Too many GPX points.');
                }
                $line[] = [(float) $lon, (float) $lat];
            }
        }

        if (libxml_get_last_error() || $lines === []) {
            throw new InvalidArgumentException('Provide valid GPX with at least two points in one track segment or route.');
        }

        return json_encode(['type' => 'FeatureCollection', 'features' => [[
            'type' => 'Feature',
            'properties' => (object) [],
            'geometry' => count($lines) === 1
                ? ['type' => 'LineString', 'coordinates' => $lines[0]]
                : ['type' => 'MultiLineString', 'coordinates' => $lines],
        ]]], JSON_THROW_ON_ERROR);
    }
}
