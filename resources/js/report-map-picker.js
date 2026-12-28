import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const pickerRoot = document.querySelector('[data-report-map-picker]');

if (pickerRoot) {
    const configEl = document.getElementById('report-map-picker-config');
    const config = configEl ? JSON.parse(configEl.textContent) : {};
    const messages = config.messages || {};

    const canvasEl = pickerRoot.querySelector('[data-map-picker-canvas]');
    const latInput = document.getElementById('latitude');
    const lngInput = document.getElementById('longitude');
    const statusEl = pickerRoot.querySelector('[data-map-picker-status]');
    const centerBtn = pickerRoot.querySelector('[data-map-picker-center]');
    const locateBtn = pickerRoot.querySelector('[data-map-picker-locate]');
    const clearBtn = pickerRoot.querySelector('[data-map-picker-clear]');
    const divisionSelect = document.getElementById('division');
    const districtSelect = document.getElementById('district');

    const vp = config.viewport || {};
    const defaultCenter = Array.isArray(vp.center) ? vp.center : [23.685, 90.3563];
    const defaultZoom = Number(vp.zoom || 7);

    let map = null;
    let marker = null;

    function formatCoord(value) {
        return Number(value).toFixed(6);
    }

    function updateStatus(lat, lng) {
        if (!statusEl) return;
        if (Number.isFinite(lat) && Number.isFinite(lng)) {
            const tpl = messages.selected || 'Pinned at :lat, :lng';
            statusEl.textContent = tpl.replace(':lat', formatCoord(lat)).replace(':lng', formatCoord(lng));
        } else {
            statusEl.textContent = messages.none || 'No map pin selected yet.';
        }
    }

    function notifyPreview() {
        latInput?.dispatchEvent(new Event('input', { bubbles: true }));
        lngInput?.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function placeMarker(lat, lng, { pan = true, emit = true } = {}) {
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

        const roundedLat = formatCoord(lat);
        const roundedLng = formatCoord(lng);

        if (latInput) latInput.value = roundedLat;
        if (lngInput) lngInput.value = roundedLng;

        if (map) {
            if (!marker) {
                marker = L.circleMarker([lat, lng], {
                    radius: 9,
                    color: '#07655d',
                    weight: 2.5,
                    fillColor: '#14b8a6',
                    fillOpacity: 0.85,
                }).addTo(map);
            } else {
                marker.setLatLng([lat, lng]);
            }

            if (pan) {
                map.setView([lat, lng], Math.max(map.getZoom(), 12));
            }
        }

        updateStatus(Number(roundedLat), Number(roundedLng));
        if (emit) notifyPreview();
    }

    function clearPin() {
        if (latInput) latInput.value = '';
        if (lngInput) lngInput.value = '';
        if (marker && map) {
            map.removeLayer(marker);
            marker = null;
        }
        updateStatus(NaN, NaN);
        notifyPreview();
    }

    function resolveSelectedRegionCenter() {
        const divMap = config.divisions || {};
        const divVal = divisionSelect?.value || '';
        const distVal = districtSelect?.value || '';

        if (divVal && divMap[divVal]) {
            if (distVal && Array.isArray(divMap[divVal].districts)) {
                const match = divMap[divVal].districts.find((d) => d.value === distVal);
                if (match?.center && Number.isFinite(match.center.lat) && Number.isFinite(match.center.lng)) {
                    return { lat: match.center.lat, lng: match.center.lng, zoom: 11 };
                }
            }
            const divCenter = divMap[divVal].center;
            if (divCenter && Number.isFinite(divCenter.lat) && Number.isFinite(divCenter.lng)) {
                return { lat: divCenter.lat, lng: divCenter.lng, zoom: 9 };
            }
        }

        return { lat: defaultCenter[0], lng: defaultCenter[1], zoom: defaultZoom };
    }

    function initMap() {
        if (!canvasEl || map) return;

        const initLat = Number.parseFloat(latInput?.value || '');
        const initLng = Number.parseFloat(lngInput?.value || '');
        const hasInitial = Number.isFinite(initLat) && Number.isFinite(initLng);
        const start = hasInitial ? { lat: initLat, lng: initLng, zoom: 13 } : resolveSelectedRegionCenter();

        map = L.map(canvasEl, {
            center: [start.lat, start.lng],
            zoom: start.zoom,
            minZoom: 6,
            maxZoom: 18,
            maxBounds: vp.bounds || [[20.34, 87.95], [26.75, 92.85]],
            maxBoundsViscosity: 0.75,
        });

        if (config.maptiler_enabled && config.tile_url) {
            const maptilerLayer = L.tileLayer(config.tile_url, {
                attribution: config.attribution || '© MapTiler © OpenStreetMap contributors',
                tileSize: 256,
                maxZoom: 18,
                crossOrigin: true,
            });
            const osmBackup = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 18,
            });
            maptilerLayer.on('tileerror', () => {
                if (map.hasLayer(maptilerLayer)) {
                    map.removeLayer(maptilerLayer);
                    osmBackup.addTo(map);
                }
            });
            maptilerLayer.addTo(map);
            L.control.layers({ MapTiler: maptilerLayer, OpenStreetMap: osmBackup }, {}, { position: 'topright' }).addTo(map);
        } else {
            const googleStreets = L.tileLayer('https://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                maxZoom: 18,
                attribution: '© Google Maps',
            });
            const googleSatellite = L.tileLayer('https://{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                maxZoom: 18,
                attribution: '© Google Maps',
            });
            const osmLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '© OpenStreetMap contributors',
            });
            let loaded = 0;
            let failed = 0;
            googleStreets.on('tileload', () => { loaded++; });
            googleStreets.on('tileerror', () => {
                failed++;
                if (loaded === 0 && failed >= 2 && map.hasLayer(googleStreets)) {
                    map.removeLayer(googleStreets);
                    osmLayer.addTo(map);
                }
            });
            googleStreets.addTo(map);
            L.control.layers({
                'Google Map': googleStreets,
                Satellite: googleSatellite,
                OpenStreetMap: osmLayer,
            }, {}, { position: 'topright' }).addTo(map);
        }

        if (hasInitial) {
            placeMarker(initLat, initLng, { pan: false, emit: false });
        }

        map.on('click', (event) => {
            placeMarker(event.latlng.lat, event.latlng.lng, { pan: false, emit: true });
        });

        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => {
                map?.invalidateSize();
            }).observe(canvasEl);
        }
    }

    initMap();

    const refreshMapLayout = () => {
        setTimeout(() => {
            map?.invalidateSize();
        }, 50);
    };

    document.querySelectorAll('[data-wizard-tab], #wizard-prev, #wizard-next').forEach((btn) => {
        btn.addEventListener('click', refreshMapLayout);
    });

    const syncFromInputs = () => {
        const lat = Number.parseFloat(latInput?.value || '');
        const lng = Number.parseFloat(lngInput?.value || '');
        if (Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
            placeMarker(lat, lng, { pan: true, emit: false });
        } else if (!latInput?.value.trim() && !lngInput?.value.trim()) {
            if (marker && map) {
                map.removeLayer(marker);
                marker = null;
            }
            updateStatus(NaN, NaN);
        }
    };

    latInput?.addEventListener('change', syncFromInputs);
    lngInput?.addEventListener('change', syncFromInputs);

    const recenterToRegion = () => {
        if (!map) return;
        const target = resolveSelectedRegionCenter();
        map.setView([target.lat, target.lng], target.zoom);
    };

    centerBtn?.addEventListener('click', recenterToRegion);
    districtSelect?.addEventListener('change', () => {
        if (!latInput?.value && !lngInput?.value) {
            recenterToRegion();
        }
    });
    divisionSelect?.addEventListener('change', () => {
        if (!latInput?.value && !lngInput?.value) {
            recenterToRegion();
        }
    });

    clearBtn?.addEventListener('click', clearPin);

    locateBtn?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            if (statusEl) statusEl.textContent = messages.geolocate_unsupported || 'Geolocation not supported.';
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (position) => {
                placeMarker(position.coords.latitude, position.coords.longitude, { pan: true, emit: true });
            },
            () => {
                if (statusEl) statusEl.textContent = messages.geolocate_error || 'Could not detect location.';
            },
            { enableHighAccuracy: false, timeout: 8000 }
        );
    });
}
