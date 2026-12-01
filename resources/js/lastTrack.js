import { normalizeTrackReference } from './mapUrlState.js';

// The track on the map is remembered like its position and zoom, so leaving for a page
// without the map (docs, a new report) and coming back shows it again.
const storageKey = 'rodnik.lastTrack';

const browserStorage = () => globalThis.localStorage;

export function readLastTrack(storage = browserStorage()) {
    try { return normalizeTrackReference(storage?.getItem(storageKey)); } catch { return null; }
}

export function rememberLastTrack(token, storage = browserStorage()) {
    const reference = normalizeTrackReference(token);
    if (!reference) return;
    try { storage?.setItem(storageKey, reference); } catch { /* Storage may be full or unavailable. */ }
}

export function forgetLastTrack(storage = browserStorage()) {
    try { storage?.removeItem(storageKey); } catch { /* Storage may be unavailable. */ }
}
