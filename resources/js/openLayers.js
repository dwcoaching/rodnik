import Map from 'ol/Map';
import Feature from 'ol/Feature';
import { Circle as CircleStyle, Fill, Icon, Stroke, Style, Text } from 'ol/style';
import { OSM, XYZ, Vector as VectorSource} from 'ol/source';
import { Tile as TileLayer, Vector as VectorLayer } from 'ol/layer';
import { fromLonLat, toLonLat, transformExtent } from 'ol/proj';
import { containsCoordinate } from 'ol/extent';
import GeoJSON from 'ol/format/GeoJSON';
import { ScaleLine } from 'ol/control';
import GPX from 'ol/format/GPX';
import visible from '@/filters/visible.js'
import Buffer from '@/buffer.js'
import DragAndDrop from 'ol/interaction/DragAndDrop.js';

import { createXYZ } from 'ol/tilegrid';
import { tile } from 'ol/loadingstrategy';
import Geolocation from 'ol/Geolocation';
import Point from 'ol/geom/Point';

import OSMLayer from '@/layers/osm';
import OpenTopoMapLayer from '@/layers/openTopoMap';
import MapyLayer from '@/layers/mapy';
import OutdoorsLayer from '@/layers/outdoors';
import GoogleTerrainLayer from '@/layers/googleTerrain';
import GoogleSatelliteLayer from '@/layers/googleSatellite';
import SpringsFinalLayer from '@/layers/springs/final';
import SpringsApproximatedLayer from '@/layers/springs/approximated';
import SpringsDistantLayer from '@/layers/springs/distant';
import WateredSpringsApproximatedLayer from '@/layers/springs/wateredApproximated';
import WateredSpringsDistantLayer from '@/layers/springs/wateredDistant';
import SpringsRasterLayer from '@/layers/springs/raster';
import TrackLayer from '@/layers/tracks/track';
import BufferLayer from '@/layers/tracks/buffer';
import TrackSimplifiedLayer from '@/layers/tracks/trackSimplified';
import locateByPhoto from '@/utils/locateByPhoto';

import StravaPublicLayer from '@/layers/stravaPublic';
import OSMTracesLayer from '@/layers/osmTraces';

import finalStyle from '@/styles/final';
import selectedStyle, { selectedStyle as selectionOutline } from '@/styles/selected';
import { getInitialCenter, getInitialZoom, getInitialSourceName, saveLastCenter, saveLastZoom, saveLastSourceName } from '@/initial';

import GeolocationLayer from '@/layers/geolocation';

import SpringsFinalSource from '@/sources/final.js';
import SpringsUserSource from '@/sources/user.js';
import trans from '@/i18n';
import locationErrorStatus from './locationErrorStatus.js';
import localizedControls from '@/localizedControls';
import Tracks from './tracks.js';
import { forgetLastTrack, readLastTrack, rememberLastTrack } from './lastTrack.js';
import createMapView from './mapView.js';
import { captureTrackNavigationState, trackGeoJson } from './trackNavigationState.js';
import { afterMapUiReady, normalizeSharedMapState, sharedMapFilters, sharedMapPage, sharedMapSources } from './sharedMapState.js';
import { normalizeOverviewManifest, normalizeSourceOpacity, readSourceOpacity, saveSourceOpacity } from './sourceOverview.js';

const focusZoom = 14;
const placeFocusDuration = 400;

const searchMarkerImage = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" width="56" height="72" viewBox="0 0 28 36">'
    + '<path d="M14 35S26.5 22.4 26.5 13.6a12.5 12.5 0 0 0-25 0C1.5 22.4 14 35 14 35Z" fill="#18181b" stroke="#fff" stroke-width="2" stroke-linejoin="round"/>'
    + '<circle cx="14" cy="13.6" r="4.6" fill="#fff"/></svg>',
)}`;
let searchMarkerPin = null;
let searchMarkerLabel = null;

function searchMarkerStyle(feature) {
    // Built lazily: icon styles create browser images.
    searchMarkerPin ??= new Style({ image: new Icon({ src: searchMarkerImage, anchor: [0.5, 1], scale: 0.5 }) });
    const label = feature.get('label');
    if (!label) return searchMarkerPin;
    if (searchMarkerLabel?.getText().getText() !== label) {
        searchMarkerLabel = new Style({
            text: new Text({
                text: label,
                font: '600 13px Nunito, ui-sans-serif, system-ui, sans-serif',
                fill: new Fill({ color: '#18181b' }),
                stroke: new Stroke({ color: '#ffffff', width: 3 }),
                textAlign: 'left',
                textBaseline: 'middle',
                offsetX: 16,
                offsetY: -22,
            }),
        });
    }

    return [searchMarkerPin, searchMarkerLabel];
}

export default class OpenLayersMap {

    constructor(elementId, config = {}) {
        this.debug = false
        this.disposed = false;
        this.navigationRestoreGeneration = 0;
        this.trackImportGeneration = 0;
        this.sharedConfig = config;
        this.initialSharedState = config.state ? normalizeSharedMapState(config.state) : null;
        this.sharedRestoreGeneration = 0;
        this.restoringSharedState = false;
        this.preserveMapView = Boolean(this.initialSharedState);
        this.userOverviewNeedsFit = false;

        this.finalZoom = 9;
        this.approximatedZoom = 6;

        this.elementId = elementId;

        this.filters = Alpine.reactive({
            all: true,
            spring: true,
            water_well: true,
            water_tap: true,
            drinking_water: true,
            fountain: true,
            other: true,
            with_reports: false,
            along: false,
        });

        this.overlays = Alpine.reactive({
            stravaPublic: false,
            osmTraces: false
        });
        this.sourceState = Alpine.reactive({ name: 'osm' });
        this.sourceOverview = Alpine.reactive({ opacity: readSourceOpacity(), ready: false, active: false });
        this.location = Alpine.reactive({ status: 'idle', prompting: false });
        this.locationAttempt = 0;
        this.overviewManifest = null;
        this.overviewRequestGeneration = 0;

        this.currentOverlays = {...this.overlays};

        this.osmLayer = new OSMLayer();
        this.mapyLayer = new MapyLayer();
        this.outdoorsLayer = new OutdoorsLayer();
        this.openTopoMapLayer = new OpenTopoMapLayer();
        this.googleTerrainLayer = new GoogleTerrainLayer();
        this.googleSatelliteLayer = new GoogleSatelliteLayer();

        this.stravaPublicLayer = new StravaPublicLayer();
        this.osmTracesLayer = new OSMTracesLayer();

        this.currentLayer = this.osmLayer;

        this.springsFinalLayer = new SpringsFinalLayer();
        this.reportCoordinates = {};
        this.reportSelectionFeature = new Feature();
        this.reportSelectionLayer = new VectorLayer({
            source: new VectorSource({ features: [this.reportSelectionFeature] }),
            style: selectionOutline,
            maxZoom: this.finalZoom,
            zIndex: 1000,
        });
        this.springsApproximatedLayer = new SpringsApproximatedLayer();
        this.springsDistantLayer = new SpringsDistantLayer();
        this.wateredSpringsApproximatedLayer = new WateredSpringsApproximatedLayer();
        this.wateredSpringsDistantLayer = new WateredSpringsDistantLayer();
        this.springsRasterLayer = new SpringsRasterLayer({
            onError: () => this.sourceOverviewTileFailed(),
        });

        this.applySourceOpacity();

        this.springsFinalSource = new SpringsFinalSource(() => this.featuresLoadEnd());
        this.springsUserSource = new SpringsUserSource(() => this.featuresLoadEnd());

        this.trackLayer = new TrackLayer()
        this.bufferLayer = new BufferLayer()
        this.trackSimplifiedLayer = new TrackSimplifiedLayer()
        this.searchMarkerLayer = new VectorLayer({
            source: new VectorSource(),
            style: searchMarkerStyle,
            zIndex: 1001,
            updateWhileAnimating: true,
            updateWhileInteracting: true,
        });

        this.featureToBeSelected = null;
        this.selectedFeature = null;
        this.featureIdToBeSelected = null;

        this.buffer = new Buffer();
        this.tracks = new Tracks({
            apply: track => this.applySharedTrack(track),
            changed: () => this.trackPersistenceChanged(),
        });
        this.sharedTrack = this.tracks.state;

        this.view = createMapView({
            center: this.initialSharedState ? fromLonLat(this.initialSharedState.center) : getInitialCenter(),
            zoom: this.initialSharedState?.zoom ?? getInitialZoom(),
        });

        this.geolocation = new Geolocation({
            trackingOptions: {
                enableHighAccuracy: true,
            },
            projection: this.view.getProjection(),
        });

        this.scaleControl = new ScaleLine({
            units: 'metric',
            bar: false,
            steps: 4,
            text: true,
            minWidth: 100,
        });

        this.map = new Map({
            controls: localizedControls().extend([this.scaleControl]),
            target: this.elementId,
            layers: [
                this.wateredSpringsDistantLayer,
                this.wateredSpringsApproximatedLayer,
                this.springsDistantLayer,
                this.springsApproximatedLayer,
                this.springsRasterLayer,
                this.springsFinalLayer,
                this.reportSelectionLayer,
                this.trackLayer,
                this.bufferLayer,
                this.trackSimplifiedLayer,
                this.searchMarkerLayer,
            ],
            view: this.view,
            moveTolerance: 5,
        });

        this.source(this.initialSharedState?.sourceName ?? getInitialSourceName())

        this.map.on('moveend', (e) => {
            if (this.queryParameters.location) {
                this.mapMoved(this.getCoordinates());
            }

            saveLastCenter(this.map.getView().getCenter());
            saveLastZoom(this.map.getView().getZoom());
            window.dispatchEvent(new CustomEvent('map-viewport-changed'));
            this.notifySharedStateChange();
        });

        this.map.on('click', (e) => {
            // if (this.queryParameters.location) {
            //     return
            // }

            let features = this.map.getFeaturesAtPixel(e.pixel, {
                hitTolerance: 2,
                layerFilter: (candidate) => {
                    return candidate instanceof SpringsFinalLayer || candidate === this.reportSelectionLayer;
                }
            });

            if (features.length > 0) {
                this.selectFeature(features[0])
            } else {
                this.deselectFeature()
            }
        });

        this.dismissSearchMarkerOnSingleClick();

        this.map.on('pointerdrag', (e) => {
            if (this.queryParameters.location) {
                this.mapMoved(this.getCoordinates());
            }
        });

        this.dragAndDrop = new DragAndDrop({
            formatConstructors: [GPX],
            target: this.map.getViewport()
        });

        this.dragAndDrop.on('addfeatures', (evt) => {
            this.upload(evt.file);
        });
          
        this.map.addInteraction(this.dragAndDrop);

        this.queryParameters = Alpine.reactive({
            spring: null,
            user: null,
            location: null,
            coordinates: null,
        })

        this.previousQueryParameters = JSON.parse(JSON.stringify(this.queryParameters))

        this.queryEffect = Alpine.effect(() => {
            this.queryParameters

            this.springsSource(this.queryParameters.user)

            const reportCoordinates = this.reportCoordinates[this.queryParameters.spring];
            this.reportSelectionLayer.setVisible(!this.queryParameters.user);
            this.reportSelectionFeature.setProperties({
                id: this.queryParameters.spring,
                geometry: reportCoordinates ? new Point(fromLonLat(reportCoordinates)) : null,
            });

            if (this.queryParameters.spring > 0) {
                this.highlightFeatureById(this.queryParameters.spring)
            } else {
                this.dehighlightFeature()
            }

            if (this.queryParameters.coordinates) {
                this.locate(this.queryParameters.coordinates);
                this.queryParameters.coordinates = null
            }
        })

        this.overviewVisibilityListener = () => this.sourceOverviewVisibilityChanged();
        document.addEventListener('visibilitychange', this.overviewVisibilityListener);
        this.refreshSourceOverview();

        this.ready = afterMapUiReady().then(async () => {
            if (this.disposed || this.navigationRestoreGeneration > 0) return;
            if (this.initialSharedState) {
                await this.restoreSharedState(this.initialSharedState, { track: this.sharedConfig.track ?? null });
            } else if (this.sharedConfig.track) {
                this.loadSharedTrack(this.sharedConfig.track, { fit: true });
            } else if (!this.trackLayer.restoreFromLocalStorage()) {
                // A GPX file still in local storage was never saved and is newer than the remembered track.
                const lastTrack = readLastTrack();
                if (lastTrack) this.loadSharedTrack(lastTrack);
            }
            if (!this.disposed && this.sharedConfig.localTrack) this.restoreLocalTrack(this.sharedConfig.localTrack);
        });
        this.map.once('postrender', () => {

            const viewport = this.map.getViewport()

            viewport.addEventListener('dragenter', (e) => {
                e.preventDefault()
                e.stopPropagation()
                this.showDropHint()
            })

            viewport.addEventListener('dragleave', (e) => {
                e.preventDefault()
                e.stopPropagation()
                this.hideDropHint()
            })
            
            viewport.addEventListener('dragover', (e) => {
                e.preventDefault()
                e.stopPropagation()
                this.showDropHint()
            })
            
            viewport.addEventListener('drop', async (e) => {
                e.preventDefault()
                e.stopPropagation()
                this.hideDropHint()

                if (e.dataTransfer.files.length > 0) {
                    let photo = e.dataTransfer.files.item(0)

                    locateByPhoto(photo, (result) => {
                        if (this.disposed) return;
                        this.locateWithIntelligentZoom([result.longitude, result.latitude])
                        if (! this.queryParameters.location) {
                            window.dispatchEvent(
                                new CustomEvent('duo-visit',
                                    {
                                        detail: {
                                            location: 1
                                        }
                                    }
                                )
                            )
                        }
                    })
                }
            })  
        })
    }

    showDropHint() { this.map.getTargetElement().classList.add('drop-active'); }
    hideDropHint() { this.map.getTargetElement().classList.remove('drop-active'); }

    getLayout() {
        return this.sharedConfig?.layout?.() ?? Alpine.store('mapLayout');
    }

    captureNavigationState() {
        const layout = this.getLayout();
        return {
            center: [...this.view.getCenter()],
            projection: this.view.getProjection().getCode(),
            zoom: this.view.getZoom(),
            sourceName: this.sourceState.name,
            filters: { ...this.filters },
            overlays: { ...this.overlays },
            fullscreen: layout.fullscreen,
            minimized: layout.minimized,
            track: captureTrackNavigationState(this.trackLayer.getSource(), this.view.getProjection().getCode()),
            trackReference: this.sharedTrack?.token
                ? { hash: this.sharedTrack.hash, token: this.sharedTrack.token, name: this.sharedTrack.name } : null,
        };
    }

    async restoreNavigationState(state) {
        this.setSearchMarker(null);
        this.trackImportGeneration++;
        this.fitSharedTrack = false;
        const generation = ++this.navigationRestoreGeneration;
        this.sharedRestoreGeneration++;
        this.restoringSharedState = false;
        this.restoringNavigationState = true;
        this.preserveMapView = true;
        this.view.cancelAnimations();
        this.source(state.sourceName);
        Object.assign(this.filters, state.filters);
        Object.assign(this.overlays, state.overlays);
        this.updateOverlays();
        Object.assign(this.getLayout(), { fullscreen: state.fullscreen, minimized: state.minimized });
        this.fullscreen = state.fullscreen;
        const features = new GeoJSON().readFeatures(state.track ?? { type: 'FeatureCollection', features: [] }, {
            dataProjection: 'EPSG:4326', featureProjection: this.view.getProjection(),
        });
        const source = this.trackLayer.getSource();
        source.clear();
        source.addFeatures(features);
        this.trackLayer.isUploaded.value = features.length > 0;
        if (features.length) this.buffer.setTrack(features);
        else this.buffer.clear();
        if (state.trackReference) this.tracks?.load(state.trackReference);
        else this.tracks?.replace(state.track);
        await Alpine.nextTick();
        if (this.disposed || generation !== this.navigationRestoreGeneration) return;
        this.map.updateSize();
        this.view.cancelAnimations();
        this.view.setCenter(state.center);
        this.view.setZoom(state.zoom);
        this.updateFilterStyles();
        this.map.renderSync();
        this.restoringNavigationState = false;
    }

    refreshSpringData() {
        if (this.disposed) return;
        this.dehighlightFeature();
        this.featureIdToBeSelected = this.queryParameters.spring || null;
        this.reportCoordinates = {};
        this.reportSelectionFeature.setGeometry(null);

        const previousFinalSource = this.springsFinalSource;
        this.springsFinalSource = new SpringsFinalSource(() => this.featuresLoadEnd());
        this.springsUserSource.invalidateCache();
        this.springsFinalLayer.setSource(this.queryParameters.user ? this.springsUserSource : this.springsFinalSource);
        previousFinalSource.dispose();

        for (const [layer, Layer] of [
            [this.springsApproximatedLayer, SpringsApproximatedLayer],
            [this.springsDistantLayer, SpringsDistantLayer],
            [this.wateredSpringsApproximatedLayer, WateredSpringsApproximatedLayer],
            [this.wateredSpringsDistantLayer, WateredSpringsDistantLayer],
        ]) {
            const previousSource = layer.getSource();
            // Fresh sources isolate late tile responses while retaining each layer's loading strategy.
            const replacement = new Layer();
            const source = replacement.getSource();
            replacement.setSource(null);
            replacement.dispose();
            layer.setSource(source);
            previousSource.dispose();
        }
        if (this.springsRasterLayer) this.refreshSourceOverview();
    }

    async refreshSourceOverview() {
        if (this.disposed || globalThis.document?.hidden) return;
        clearTimeout(this.overviewRetryTimer);
        this.overviewRequest?.abort();
        const request = new AbortController();
        this.overviewRequest = request;
        const generation = ++this.overviewRequestGeneration;
        try {
            const response = await fetch('/source-tiles.json', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                signal: request.signal,
            });
            if (!response.ok) throw new Error('Source overview is unavailable.');
            const manifest = normalizeOverviewManifest(await response.json());
            if (!manifest) throw new Error('Source overview manifest is invalid.');
            if (this.disposed || generation !== this.overviewRequestGeneration) return;
            this.overviewManifest = manifest;
            this.updateSourceOverview();
            this.scheduleSourceOverviewRefresh();
        } catch (error) {
            if (this.disposed || generation !== this.overviewRequestGeneration || error.name === 'AbortError') return;
            this.sourceOverviewFailed();
        }
    }

    sourceOverviewFailed() {
        if (this.disposed) return;
        this.overviewManifest = null;
        this.springsRasterLayer.clearOverview();
        this.updateSourceOverview();
        this.scheduleSourceOverviewRefresh();
    }

    /**
     * One failed tile is not a reason to drop the layer. Its revision may have been
     * replaced, so look for a newer one; only a failing manifest restores the vector overview.
     */
    sourceOverviewTileFailed() {
        if (this.disposed || this.overviewTileErrorTimer) return;
        this.overviewTileErrorTimer = setTimeout(() => {
            this.overviewTileErrorTimer = null;
            this.refreshSourceOverview();
        }, 2000);
    }

    scheduleSourceOverviewRefresh() {
        clearTimeout(this.overviewRetryTimer);
        if (!this.disposed && !globalThis.document?.hidden) {
            this.overviewRetryTimer = setTimeout(() => this.refreshSourceOverview(), 60_000);
        }
    }

    sourceOverviewVisibilityChanged() {
        if (this.disposed) return;
        if (globalThis.document?.hidden) {
            clearTimeout(this.overviewRetryTimer);
            this.overviewRequestGeneration++;
            this.overviewRequest?.abort();
        } else this.refreshSourceOverview();
    }

    updateSourceOverview() {
        if (!this.springsRasterLayer || this.disposed) return;
        const user = this.queryParameters?.user > 0;
        const raster = Boolean(!user && this.overviewManifest
            && this.springsRasterLayer.setOverview(this.overviewManifest, this.filters));
        this.sourceOverview.ready = Boolean(this.overviewManifest);
        this.sourceOverview.active = raster;
        this.springsRasterLayer.setVisible(raster);
        this.finalZoom = raster ? this.overviewManifest.max_zoom : 9;
        this.springsFinalLayer.setMinZoom(user ? 0 : this.finalZoom);
        this.reportSelectionLayer?.setMaxZoom(this.finalZoom);
        for (const layer of [this.springsApproximatedLayer, this.springsDistantLayer,
            this.wateredSpringsApproximatedLayer, this.wateredSpringsDistantLayer]) {
            layer.setVisible(!user && !raster);
        }
    }

    get springVectorLayers() {
        return [
            this.springsFinalLayer,
            this.springsApproximatedLayer,
            this.springsDistantLayer,
            this.wateredSpringsApproximatedLayer,
            this.wateredSpringsDistantLayer,
        ];
    }

    applySourceOpacity() {
        for (const layer of [this.springsRasterLayer, ...this.springVectorLayers]) {
            layer.setOpacity(this.sourceOverview.opacity);
        }
    }

    setSourceOpacity(value) {
        this.sourceOverview.opacity = normalizeSourceOpacity(value);
        this.applySourceOpacity();
        saveSourceOpacity(this.sourceOverview.opacity);
    }

    refreshLocale() {
        const translations = window.rodnikMapTranslations ?? {};
        const translate = key => key.replace(/^map\./, '').split('.').reduce((value, part) => value?.[part], translations);
        this.map.getTargetElement().querySelectorAll('[data-map-i18n]').forEach(element => {
            const value = translate(element.dataset.mapI18n);
            if (typeof value === 'string') element.textContent = value;
        });
        this.map.getTargetElement().querySelectorAll('[data-map-i18n-title]').forEach(element => {
            const value = translate(element.dataset.mapI18nTitle);
            if (typeof value === 'string') element.title = value;
        });
        this.map.getControls().clear();
        localizedControls().forEach(control => this.map.addControl(control));
        this.map.addControl(this.scaleControl);
    }

    dispose() {
        this.disposed = true;
        this.sharedRestoreGeneration++;
        this.navigationRestoreGeneration++;
        this.overviewRequestGeneration++;
        this.overviewRequest?.abort();
        clearTimeout(this.overviewRetryTimer);
        clearTimeout(this.overviewTileErrorTimer);
        globalThis.document?.removeEventListener('visibilitychange', this.overviewVisibilityListener);
        this.springsRasterLayer?.dispose();
        Alpine.release(this.queryEffect);
        this.springsFinalSource.dispose();
        this.springsUserSource.cancelRequests();
        this.tracks.clear();
        this.buffer.clear(false);
        this.geolocation.setTracking(false);
        this.map.setTarget(null);
        this.map.dispose();
    }

    captureSharedState() {
        const layout = this.getLayout();
        return normalizeSharedMapState({
            version: 1,
            center: toLonLat(this.view.getCenter()),
            zoom: this.view.getZoom(),
            sourceName: this.sourceState.name,
            filters: sharedMapFilters(this.filters),
            overlays: { ...this.overlays },
            page: sharedMapPage(this.queryParameters),
            fullscreen: layout.fullscreen ?? this.fullscreen ?? false,
            minimized: layout.minimized ?? false,
        });
    }

    async restoreSharedState(state, { track } = {}) {
        this.setSearchMarker(null);
        this.trackImportGeneration++;
        this.fitSharedTrack = false;
        const saved = normalizeSharedMapState(state);
        const generation = ++this.sharedRestoreGeneration;
        this.restoringSharedState = true;
        this.preserveMapView = true;
        this.view.cancelAnimations();
        this.source(saved.sourceName);
        Object.assign(this.filters, saved.filters, {
            all: ['spring', 'water_well', 'water_tap', 'drinking_water', 'fountain', 'other'].every(key => saved.filters[key]),
        });
        Object.assign(this.overlays, saved.overlays);
        this.updateOverlays();
        Object.assign(this.getLayout(), { fullscreen: saved.fullscreen, minimized: saved.minimized });
        this.fullscreen = saved.fullscreen;
        this.previousQueryParameters = { ...saved.page };
        Object.assign(this.queryParameters, saved.page, { coordinates: null });
        if (track !== undefined) {
            // A link or saved map without a track shows the map without one, so nothing is remembered.
            if (!track) forgetLastTrack();
            this.trackLayer.clear({ persist: false });
            this.tracks.load(track);
        }
        await Alpine.nextTick();
        if (this.disposed || generation !== this.sharedRestoreGeneration) return;
        this.map.updateSize();
        this.view.cancelAnimations();
        this.view.setCenter(fromLonLat(saved.center));
        this.view.setZoom(saved.zoom);
        this.updateFilterStyles();
        this.map.renderSync();
        this.restoringSharedState = false;
        window.dispatchEvent(new CustomEvent('map-filters-changed'));
        window.dispatchEvent(new CustomEvent('map-viewport-changed'));
        window.dispatchEvent(new CustomEvent('map-shared-state-restored'));
    }

    applySharedTrack(track) {
        const safeTrack = {
            ...track,
            features: track.features.map(feature => ({
                ...feature,
                properties: feature.properties === null ? null : Object.fromEntries(
                    Object.entries(feature.properties ?? {}).filter(([key]) => key !== 'geometry'),
                ),
            })),
        };
        const features = new GeoJSON().readFeatures(safeTrack, {
            dataProjection: 'EPSG:4326', featureProjection: this.view.getProjection(),
        });
        this.trackLayer.getSource().clear();
        this.trackLayer.getSource().addFeatures(features);
        this.trackLayer.isUploaded.value = features.length > 0;
        if (features.length) {
            this.buffer.setTrack(features);
            if (this.fitSharedTrack) {
                this.view.fit(this.trackLayer.getSource().getExtent(), { padding: [60, 60, 60, 60], maxZoom: 16 });
            }
        } else this.buffer.clear();
        this.fitSharedTrack = false;
    }

    restoreLocalTrack(track) {
        this.applySharedTrack(track);
        this.tracks.replace(track);
    }

    loadSharedTrack(reference, { fit = false } = {}) {
        this.trackImportGeneration++;
        this.trackLayer.clear({ persist: false });
        this.fitSharedTrack = fit;
        return this.tracks.load(reference);
    }

    trackChanged(name = null) {
        const track = trackGeoJson(this.trackLayer.getSource().getFeatures(), this.view.getProjection());
        this.tracks.replace(track, { name });
        this.notifySharedStateChange();
    }

    trackPersistenceChanged() {
        if (this.sharedTrack?.status === 'saved') {
            this.trackLayer.clearFromLocalStorage();
            rememberLastTrack(this.sharedTrack.token);
        }
        if (this.sharedTrack?.status === 'missing') forgetLastTrack();
        if (this.sharedTrack?.status === 'missing' && this.filters.along) {
            this.filters.along = false;
            this.updateFilterStyles();
            window.dispatchEvent(new CustomEvent('map-filters-changed'));
        }
        window.dispatchEvent(new CustomEvent('map-track-persistence-changed'));
    }

    ensureSharedTrack() {
        return this.tracks.ensure();
    }

    retrySharedTrack() {
        return this.tracks.retry();
    }

    recoverSharedTrack(token, options) {
        return this.tracks.recoverMissing(token, options);
    }

    notifySharedStateChange() {
        if (!this.disposed && !this.restoringSharedState && !this.restoringNavigationState) window.dispatchEvent(new CustomEvent('map-state-changed'));
    }

    getCoordinates() {
        let coordinates = toLonLat(this.view.getCenter());
        coordinates[0] = coordinates[0].toFixed(6);
        coordinates[1] = coordinates[1].toFixed(6);
        return coordinates.reverse().join(', ');
    }

    getViewportBounds() {
        const size = this.map.getSize();
        if (!size || !size[0] || !size[1]) return null;

        const extent = this.view.calculateExtent(size);
        const [west, south] = toLonLat(extent.slice(0, 2));
        const [east, north] = toLonLat(extent.slice(2, 4));
        const world = this.view.getProjection().getExtent();
        const wholeWorld = extent[2] - extent[0] >= world[2] - world[0];

        return {
            west: wholeWorld ? -180 : west,
            south: Math.max(-90, south),
            east: wholeWorld ? 180 : east,
            north: Math.min(90, north),
        };
    }

    featuresLoadEnd() {
        if (this.disposed) return;
        let id = this.featureIdToBeSelected;

        if (id) {
            this.featureIdToBeSelected = null;
            this.highlightFeatureById(id);
        }

        this.fitUserOverview();
    }

    locateMe() {
        const known = this.geolocation.getTracking()
            ? this.geolocation.getPosition() ?? this.lastLocation
            : null;
        if (known) {
            this.location.status = 'tracking';
            this.flyToLocation(known);
            return;
        }
        if (this.location.status === 'locating') return;

        const geolocation = globalThis.navigator?.geolocation;
        if (!geolocation || globalThis.isSecureContext === false) {
            this.location.status = 'unsupported';
            return;
        }

        const attempt = ++this.locationAttempt;
        const current = () => !this.disposed && attempt === this.locationAttempt;
        this.location.status = 'locating';
        this.location.prompting = false;

        Promise.resolve()
            .then(() => globalThis.navigator.permissions?.query({ name: 'geolocation' }))
            .then(permission => {
                if (current() && this.location.status === 'locating') {
                    this.location.prompting = permission?.state === 'prompt';
                }
            })
            .catch(() => {});

        geolocation.getCurrentPosition((position) => {
            if (!current()) return;
            this.lastLocation = fromLonLat([position.coords.longitude, position.coords.latitude]);
            this.location.status = 'tracking';
            this.location.prompting = false;
            this.flyToLocation(this.lastLocation);
            this.watchMe();
        }, (error) => {
            if (!current()) return;
            this.location.status = locationErrorStatus(error);
            this.location.prompting = false;
        }, { timeout: 20000, maximumAge: 60000 });
    }

    flyToLocation(center) {
        this.view.animate({ center, zoom: 18, duration: 250 });
    }

    dismissLocationNotice() {
        if (this.location.status !== 'tracking') this.location.status = 'idle';
        this.location.prompting = false;
    }

    watchMe() {
        if (this.disposed) return;
        this.geolocation.setTracking(true);
        if (this.geolocationLayer) return;

        const accuracyFeature = new Feature();
        this.geolocation.on('change:accuracyGeometry', () => {
            accuracyFeature.setGeometry(this.geolocation.getAccuracyGeometry());
        });

        this.geolocation.on('error', (error) => {
            if (this.disposed || error.code !== 1) return;
            this.geolocation.setTracking(false);
            this.lastLocation = null;
            this.location.status = 'denied';
        });

        const positionFeature = new Feature();
        positionFeature.setStyle(
            new Style({
                image: new CircleStyle({
                    radius: 6,
                    fill: new Fill({
                        color: '#000000',
                    }),
                    stroke: new Stroke({
                        color: '#fff',
                        width: 2,
                    }),
                }),
            })
        );

        accuracyFeature.setStyle(
            new Style({
                fill: new Fill({
                    color: [255, 255, 255, 0.5],
                }),
                stroke: new Stroke({
                    color: '#00000',
                    width: 2,
                }),
            })
        );

        this.geolocation.on('change:position', () => {
            const coordinates = this.geolocation.getPosition();
            if (coordinates) this.lastLocation = coordinates;
            positionFeature.setGeometry(coordinates ? new Point(coordinates) : null);
        });

        this.geolocationLayer = new GeolocationLayer(accuracyFeature, positionFeature);

        this.map.addLayer(this.geolocationLayer);
    }

    download() {
        if (this.view.getZoom() < 9
            && this.springsFinalLayer.getSource() instanceof SpringsFinalSource) {
            alert(trans('zoom_in_to_export', 'Please zoom in to export GPX'))
            return false
        }

        const extent = this.map.getView().calculateExtent(this.map.getSize())

        const features = this.springsFinalLayer.getSource().getFeaturesInExtent(extent)
        const renamedFeatures = features.map((feature) => {
            if (! feature.getProperties().name) {
                feature.setProperties({
                    name: feature.getProperties().type
                })
            }
            
            feature.setProperties({
                link: `${window.rodnikPublicBaseUrl}/${feature.getProperties().id}`
            })
            
            return feature
        })

        const visibleFeatures = features.filter((feature) => {
            return visible(feature)
        })

        const gpx = new GPX()
        const gpxString = gpx.writeFeatures(visibleFeatures, {
            dataProjection: 'EPSG:4326', // GPX standard projection
            featureProjection: this.map.getView().getProjection() // Your map's projec
        })

        const blob = new Blob([`<?xml version="1.0" encoding="utf-8"?>\n${gpxString}`], { type: 'application/gpx+xml;charset=utf-8;' })
        const url = URL.createObjectURL(blob)

        const date = (new Date()).toISOString().slice(0, 19).replace('T', '--').replaceAll(':', '-');
        const link = document.createElement('a')
        link.href = url
        link.download = `rodnik-${date}.gpx`
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
    }

    upload(file) {
        if (file) {
            const generation = this.trackImportGeneration = (this.trackImportGeneration ?? 0) + 1;
            this.fitSharedTrack = false;
            if (file.type.startsWith('image/')) {
                locateByPhoto(file, (result) => {
                    if (this.disposed || generation !== this.trackImportGeneration) return;
                    this.locate([result.longitude, result.latitude])
                    if (! this.queryParameters.location) {
                        window.dispatchEvent(
                            new CustomEvent('duo-visit',
                                {
                                    detail: {
                                        location: 1
                                    }
                                }
                            )
                        )
                    }
                })
            } else {
                const reader = new FileReader()
                reader.readAsText(file);
                reader.onload = (e) => {
                    if (this.disposed || generation !== this.trackImportGeneration) return;
                    const content = e.target.result
                    this.trackLayer.load(content, { name: file.name?.replace(/\.gpx$/i, '') })
                }
            }
            
            
        }
    }

    source(name) {
        if (!sharedMapSources.includes(name)) name = 'osm';
        switch(name) {
            case 'osm':
                this.map.removeLayer(this.currentLayer);
                this.currentLayer = this.osmLayer;
                this.map.addLayer(this.currentLayer);
                break;
            case 'mapy':
                this.map.removeLayer(this.currentLayer);
                this.currentLayer = this.mapyLayer;
                this.map.addLayer(this.currentLayer);
                break;
            case 'outdoors' :
                this.map.removeLayer(this.currentLayer);
                this.currentLayer = this.outdoorsLayer;
                this.map.addLayer(this.currentLayer);
                break;
              case 'openTopoMap' :
                this.map.removeLayer(this.currentLayer);
                this.currentLayer = this.openTopoMapLayer;
                this.map.addLayer(this.currentLayer);
                break;
            case 'terrain' :
                this.map.removeLayer(this.currentLayer);
                this.currentLayer = this.googleTerrainLayer;
                this.map.addLayer(this.currentLayer);
                break;
            case 'satellite' :
                this.map.removeLayer(this.currentLayer);
                this.currentLayer = this.googleSatelliteLayer;
                this.map.addLayer(this.currentLayer);
                break;
        }

        this.sourceState.name = name;
        saveLastSourceName(name)
        this.notifySharedStateChange();
    }

    updateFilterStyles() {
        this.springVectorLayers.forEach(layer => layer.changed());
        this.updateSourceOverview();
    }

    updateFilters() {
        this.updateFilterStyles();
        window.dispatchEvent(new CustomEvent('map-filters-changed'));
        this.notifySharedStateChange();
    }

    updateOverlays() {
        if (this.overlays.stravaPublic) {
            if (! this.currentOverlays.stravaPublic) {
                this.map.addLayer(this.stravaPublicLayer);
                this.currentOverlays.stravaPublic = true;
            }
        } else {
            if (this.currentOverlays.stravaPublic) {
                this.map.removeLayer(this.stravaPublicLayer);
                this.currentOverlays.stravaPublic = false;
            }
        }

        if (this.overlays.osmTraces) {
            if (! this.currentOverlays.osmTraces) {
                this.map.addLayer(this.osmTracesLayer);
                this.currentOverlays.osmTraces = true;
            }
        } else {
            if (this.currentOverlays.osmTraces) {
                this.map.removeLayer(this.osmTracesLayer);
                this.currentOverlays.osmTraces = false;
            }
        }
        this.notifySharedStateChange();
    }

    highlightFeatureById(id) {
        let feature = this.springsFinalLayer.getSource().getFeatureById(id);
        this.featureIdToBeSelected = feature ? null : id;
        if (feature) {
            this.highlightFeature(feature);
        }
    }

    locateFeature(feature) {
        this.view.animate(
            {
                center: feature.getGeometry().flatCoordinates,
                duration: 250
            }
        );
    }

    locate(coordinates) {
        const zoom = focusZoom

        this.view.animate(
            {
                center: fromLonLat(coordinates),
                zoom: zoom,
                duration: 250
            }
        );
    }

    locateWithZoom(coordinates) {
        let zoom = this.view.getZoom();

        saveLastCenter(coordinates);
        saveLastZoom(zoom);

        this.view.animate(
            {
                center: fromLonLat(coordinates),
                zoom: zoom,
                duration: 100
            }
        );
    }

    locateWithIntelligentZoom(coordinates) {
        const zoom = this.view.getZoom() < this.finalZoom ? 14 : this.view.getZoom()

        this.view.animate(
            {
                center: fromLonLat(coordinates),
                zoom: zoom,
                duration: 250
            }
        );
    }

    zoom(zoom) {
        saveLastZoom(zoom);

        this.view.animate(
            {
                zoom: zoom,
                duration: 100
            }
        );
    }

    locateWorld() {
        const extent = this.springsFinalLayer.getSource().getExtent();
        if (!extent.every(Number.isFinite)) return false;
        this.view.fit(extent);
        
        let naturalZoom = Math.floor(this.view.getZoom() - 1)
        let sensibleZoom = 8
        
        this.view.setZoom(naturalZoom > sensibleZoom ? sensibleZoom : naturalZoom);
    }

    fitUserOverview() {
        if (this.userOverviewNeedsFit && !this.preserveMapView && this.queryParameters.user
            && !this.queryParameters.spring && !this.queryParameters.location) {
            if (this.locateWorld() !== false) this.userOverviewNeedsFit = false;
        }
    }

    highlightFeature(feature) {
        if (this.previouslyHighlightedFeature) {
            if (feature.get('id') == this.previouslyHighlightedFeature.get('id')) {
                return false;
            } else {
                this.previouslyHighlightedFeature.setStyle(finalStyle);
            }
        }

        this.dehighlightPreviousFeature();

        this.previouslyHighlightedFeature = feature;
        feature.setStyle(selectedStyle);
    }

    selectFeature(feature) {
        window.dispatchEvent(new CustomEvent('duo-visit', {
            detail: {
                spring: feature.get('id'),
                user: this.queryParameters.user > 0 ? this.queryParameters.user : null,
                location: null,
                preserveMapView: true,
            }
        }));

        // Fullscreen hides the source panel, so choosing a source brings the panel back.
        if (this.getLayout().fullscreen) {
            this.setFullscreen(false);
            this.locateFeature(feature);
        }
    }

    dehighlightFeature() {
        this.featureIdToBeSelected = null;
        if (this.previouslyHighlightedFeature) {
            this.previouslyHighlightedFeature.setStyle(finalStyle);
            this.previouslyHighlightedFeature = null;
        }
    }

    deselectFeature() {
        window.dispatchEvent(new CustomEvent('duo-visit', {
            detail: {
                spring: null,
                user: this.queryParameters.user > 0 ? this.queryParameters.user : null,
                preserveMapView: true,
            }
        }));
    }

    dehighlightPreviousFeature() {
        if (this.previouslyHighlightedFeature) {
            this.previouslyHighlightedFeature.setStyle(finalStyle);
        }

        this.previouslyHighlightedFeature = null;
    }

    springsSource(userId) {
        if (userId > 0) {
            this.mode = 'user';

            this.springsFinalLayer.setMinZoom(0);
            this.springsApproximatedLayer.setVisible(false);
            this.springsDistantLayer.setVisible(false);
            this.wateredSpringsApproximatedLayer.setVisible(false);
            this.wateredSpringsDistantLayer.setVisible(false);

            if (this.springsUserSource.getUser() == userId) {
                this.springsFinalLayer.setSource(this.springsUserSource)
                this.fitUserOverview();
            } else {
                this.springsUserSource.setUser(userId);
                this.springsFinalLayer.setSource(this.springsUserSource);
            }
        } else {
            this.mode = 'global';

            this.springsFinalLayer.setMinZoom(9);
            this.springsApproximatedLayer.setVisible(true);
            this.springsDistantLayer.setVisible(true);
            this.wateredSpringsApproximatedLayer.setVisible(true);
            this.wateredSpringsDistantLayer.setVisible(true);

            this.springsFinalLayer.setSource(this.springsFinalSource);
        }
        this.updateSourceOverview();
    }

    setFullscreen(value) {
        this.fullscreen = value;
        this.getLayout().fullscreen = value;
        this.notifySharedStateChange();
    }

    mapMoved(coordinates) {
        const event = new CustomEvent('map-moved', {detail: {coordinates: coordinates}});
        window.dispatchEvent(event);
    }

    containsCoordinates(coordinates) {
        if (!Array.isArray(coordinates) || coordinates.length !== 2 || !coordinates.every(Number.isFinite)
            || this.getLayout().minimized) return false;
        const size = this.map.getSize();
        if (!size?.[0] || !size?.[1]) return false;

        return containsCoordinate(this.view.calculateExtent(size), fromLonLat(coordinates));
    }

    isSpringFocused(coordinates) {
        if (!this.containsCoordinates(coordinates)) return false;
        const [x, y] = fromLonLat(coordinates);
        const [centerX, centerY] = this.view.getCenter();

        return this.view.getZoom() >= focusZoom - 0.01
            && Math.hypot(centerX - x, centerY - y) <= 2 * this.view.getResolution();
    }

    focusSpring(coordinates) {
        if (this.getLayout().minimized) {
            this.getLayout().minimized = false;
            this.notifySharedStateChange();
        }

        this.view.animate({
            center: fromLonLat(coordinates),
            zoom: Math.max(this.view.getZoom(), focusZoom),
            duration: 250,
        });
    }

    async focusPlace({ center = null, zoom = null, bounds = null, label = null, marker = false } = {}) {
        if (this.disposed) return;
        const generation = this.placeFocusGeneration = (this.placeFocusGeneration ?? 0) + 1;
        const layout = this.getLayout();
        if (layout.minimized) {
            layout.minimized = false;
            this.notifySharedStateChange();
            // The fit depends on the expanded map size, which Alpine applies on the next tick.
            await Alpine.nextTick();
            if (this.disposed || generation !== this.placeFocusGeneration) return;
            this.map.updateSize();
        }

        this.view.cancelAnimations();
        const duration = globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 0 : placeFocusDuration;
        this.setSearchMarker(marker ? center : null, label);

        if (bounds) {
            const size = this.map.getSize();
            const padding = size?.[0] && size[0] < 500 ? 24 : 48;
            let [west, south, east, north] = bounds;
            // The view cannot pan across the antimeridian, so only the side holding more of the place is shown.
            if (east > 180) [west, east] = 180 - west >= east - 180 ? [west, 180] : [-180, east - 360];
            const latitude = value => Math.max(-85, Math.min(85, value));
            this.view.fit(transformExtent([west, latitude(south), east, latitude(north)], 'EPSG:4326', this.view.getProjection()), {
                ...(size ? { size } : {}),
                padding: [padding, padding, padding, padding],
                maxZoom: 12,
                duration,
            });
        } else if (center) {
            this.view.animate({
                center: fromLonLat(center),
                zoom: zoom ?? Math.max(this.view.getZoom(), 13),
                duration,
            });
        }
    }

    // A double-click zooms in around the found place, so only a single click dismisses its pin.
    dismissSearchMarkerOnSingleClick() {
        this.map.on('singleclick', () => this.setSearchMarker(null));
    }

    setSearchMarker(center = null, label = null) {
        const source = this.searchMarkerLayer?.getSource();
        if (!source) return;
        source.clear();
        if (center) source.addFeature(new Feature({ geometry: new Point(fromLonLat(center)), label }));
    }

    duoVisit({ preserveMapView = false, preserveMapViewIfVisible = false, ...queryParameters }) {
        this.preserveMapView = Boolean(preserveMapView || this.restoringSharedState
            || (preserveMapViewIfVisible && this.containsCoordinates(queryParameters.coordinates)));
        const nextPage = { ...this.queryParameters, ...queryParameters };
        this.userOverviewNeedsFit = !this.preserveMapView && Boolean(nextPage.user)
            && !nextPage.spring && !nextPage.location
            && (nextPage.user != this.queryParameters.user || Boolean(this.queryParameters.spring || this.queryParameters.location));
        if (queryParameters.coordinates && queryParameters.spring) {
            this.reportCoordinates[queryParameters.spring] = queryParameters.coordinates;
        }
        if (this.preserveMapView) {
            queryParameters.coordinates = null;
        } else if (queryParameters.spring || queryParameters.location) {
            this.setFullscreen(false);
            this.getLayout().minimized = false;
        }

        this.previousQueryParameters = JSON.parse(JSON.stringify(this.queryParameters))
        Object.assign(this.queryParameters, queryParameters);
        this.notifySharedStateChange();
    }
}
