const typeFilters = ['spring', 'water_well', 'water_tap', 'drinking_water', 'fountain', 'other'];

export function normalizeOverviewManifest(value) {
    if (!value || typeof value.revision !== 'string' || !/^[a-zA-Z0-9_-]+$/.test(value.revision)
        || !Number.isInteger(value.max_zoom) || value.max_zoom < 0 || value.max_zoom > 16
        || !Number.isInteger(value.tile_size) || value.tile_size < 256 || value.tile_size > 1024
        || ![1, 2].includes(value.tile_pixel_ratio)
        || typeof value.url !== 'string' || !value.url.startsWith('/') || value.url.startsWith('//')
        || !['{z}', '{x}', '{y}'].every(part => value.url.includes(part))) return null;

    return {
        revision: value.revision,
        max_zoom: value.max_zoom,
        tile_size: value.tile_size,
        tile_pixel_ratio: value.tile_pixel_ratio,
        url: value.url,
    };
}

export function sourceOverviewUrl(manifest, filters = {}) {
    if (filters.along || filters.with_reports || typeFilters.some(key => filters[key] === false)) return null;
    return manifest.url;
}
