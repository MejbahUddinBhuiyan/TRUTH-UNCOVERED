import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { HeatLayer } from 'leaflet.heat';

const configElement = document.getElementById('heatmap-config');
const root = document.querySelector('[data-heatmap-page]');

if (configElement && root) {
    const config = JSON.parse(configElement.textContent);
    const messages = config.messages;
    const locale = document.documentElement.lang || 'en';
    const formatter = new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-US');

    const form = root.querySelector('[data-heatmap-form]');
    const placeInput = form.elements.namedItem('place');
    const divisionSelect = form.elements.namedItem('division');
    const districtSelect = form.elements.namedItem('district');
    const categorySelect = form.elements.namedItem('category');
    const startInput = form.elements.namedItem('start_date');
    const endInput = form.elements.namedItem('end_date');

    const filterSummary = root.querySelector('[data-heatmap-filter-summary]');
    const totalEl = root.querySelector('[data-heatmap-total]');
    const regionCountEl = root.querySelector('[data-heatmap-region-count]');
    const selectedCategoryEl = root.querySelector('[data-heatmap-selected-category]');
    const selectedDatesEl = root.querySelector('[data-heatmap-selected-dates]');
    const statusEl = root.querySelector('[data-heatmap-status]');
    const providerNoticeEl = root.querySelector('[data-heatmap-provider-notice]');
    const emptyOverlayEl = root.querySelector('[data-heatmap-empty-overlay]');
    const emptyTitleEl = root.querySelector('[data-heatmap-empty-title]');
    const emptySubtitleEl = root.querySelector('[data-heatmap-empty-subtitle]');
    const categoryCardsEl = root.querySelector('[data-heatmap-category-cards]');
    const categoryEmptyEl = root.querySelector('[data-heatmap-category-empty]');
    const retryBtn = root.querySelector('[data-heatmap-retry]');
    const resetViewBtn = root.querySelector('[data-heatmap-reset-view]');
    const clearBtn = root.querySelector('[data-heatmap-clear]');
    const mapContainer = root.querySelector('[data-heatmap-canvas]');
    const tableBody = root.querySelector('[data-heatmap-table-body]');
    const emptyStateEl = root.querySelector('[data-heatmap-table-empty]');
    const barsContainer = root.querySelector('[data-heatmap-bars]');

    let controller = null;
    let map = null;
    let heatLayer = null;
    let markerGroup = null;
    let loadedTileCount = 0;
    let failedTileCount = 0;

    function initMap() {
        if (!mapContainer || map) return;

        const vp = config.viewport || {};
        const center = vp.center || [23.685, 90.3563];
        const zoom = vp.zoom || 7;

        map = L.map(mapContainer, {
            center,
            zoom,
            minZoom: vp.min_zoom || 6,
            maxZoom: vp.max_zoom || 13,
            maxBounds: vp.bounds || [[20.34, 87.95], [26.75, 92.85]],
            maxBoundsViscosity: 0.85,
            zoomControl: true,
        });

        markerGroup = L.layerGroup().addTo(map);

        if (config.maptiler_enabled && config.tile_url) {
            const maptilerLayer = L.tileLayer(config.tile_url, {
                attribution: config.attribution || '© MapTiler © OpenStreetMap contributors',
                tileSize: 256,
                maxZoom: vp.max_zoom || 13,
                crossOrigin: true,
            });
            const osmBackupLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: vp.max_zoom || 13,
            });

            maptilerLayer.on('tileload', () => {
                loadedTileCount++;
                if (providerNoticeEl && !providerNoticeEl.hidden) {
                    providerNoticeEl.hidden = true;
                    providerNoticeEl.textContent = '';
                }
            });

            maptilerLayer.on('tileerror', () => {
                failedTileCount++;
                if (loadedTileCount === 0 && failedTileCount >= 2) {
                    map.removeLayer(maptilerLayer);
                    osmBackupLayer.addTo(map);
                }
            });

            osmBackupLayer.on('tileerror', () => {
                if (loadedTileCount === 0 && providerNoticeEl) {
                    providerNoticeEl.hidden = false;
                    providerNoticeEl.textContent = messages.map_unavailable;
                }
            });

            maptilerLayer.addTo(map);
            L.control.layers({
                [messages.layer_maptiler || 'MapTiler']: maptilerLayer,
                [messages.layer_osm || 'OpenStreetMap']: osmBackupLayer,
            }, {}, { position: 'topright' }).addTo(map);
        } else {
            const googleStreets = L.tileLayer('https://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                maxZoom: vp.max_zoom || 13,
                attribution: '© Google Maps',
            });
            const googleHybrid = L.tileLayer('https://{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                maxZoom: vp.max_zoom || 13,
                attribution: '© Google Maps',
            });
            const googleTerrain = L.tileLayer('https://{s}.google.com/vt/lyrs=p&x={x}&y={y}&z={z}', {
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                maxZoom: vp.max_zoom || 13,
                attribution: '© Google Maps',
            });
            const osmStreets = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: vp.max_zoom || 13,
                attribution: '© OpenStreetMap contributors',
            });

            let switchedFallback = false;

            googleStreets.on('tileload', () => {
                loadedTileCount++;
                if (providerNoticeEl && !providerNoticeEl.hidden) {
                    providerNoticeEl.hidden = true;
                    providerNoticeEl.textContent = '';
                }
            });

            googleStreets.on('tileerror', () => {
                failedTileCount++;
                if (!switchedFallback && loadedTileCount === 0 && failedTileCount >= 2) {
                    switchedFallback = true;
                    map.removeLayer(googleStreets);
                    osmStreets.addTo(map);
                }
            });

            osmStreets.on('tileload', () => {
                loadedTileCount++;
                if (providerNoticeEl && !providerNoticeEl.hidden) {
                    providerNoticeEl.hidden = true;
                    providerNoticeEl.textContent = '';
                }
            });

            osmStreets.on('tileerror', () => {
                if (loadedTileCount === 0 && providerNoticeEl) {
                    providerNoticeEl.hidden = false;
                    providerNoticeEl.textContent = messages.map_unavailable;
                }
            });

            googleStreets.addTo(map);
            L.control.layers({
                [messages.layer_google_streets || 'Google Streets']: googleStreets,
                [messages.layer_google_hybrid || 'Google Satellite']: googleHybrid,
                [messages.layer_google_terrain || 'Google Terrain']: googleTerrain,
                [messages.layer_osm || 'OpenStreetMap']: osmStreets,
            }, {}, { position: 'topright' }).addTo(map);
        }

        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => {
                map?.invalidateSize();
            }).observe(mapContainer);
        }
    }

    function updateDistricts(preferredDistrict = '') {
        const div = divisionSelect.value;
        const mapByDiv = config.districts_by_division || {};
        let options = {};

        if (div && mapByDiv[div]) {
            options = mapByDiv[div];
        } else {
            Object.values(mapByDiv).forEach((group) => {
                Object.entries(group).forEach(([k, v]) => {
                    options[k] = v;
                });
            });
        }

        const current = preferredDistrict || districtSelect.value;
        const placeholder = districtSelect.querySelector('option[value=""]')?.textContent || '';
        districtSelect.innerHTML = '';

        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = placeholder;
        districtSelect.appendChild(allOpt);

        Object.entries(options)
            .sort(([, a], [, b]) => a.localeCompare(b))
            .forEach(([key, label]) => {
                const opt = document.createElement('option');
                opt.value = key;
                opt.textContent = label;
                if (key === current) opt.selected = true;
                districtSelect.appendChild(opt);
            });
    }

    function updateSummaryPills() {
        const parts = [];
        const placeVal = placeInput ? placeInput.value.trim() : '';
        const div = divisionSelect.value;
        const dist = districtSelect.value;
        const cat = categorySelect.value;
        const s = startInput.value;
        const e = endInput.value;

        if (placeVal) parts.push(placeVal);
        if (div) parts.push(config.divisions[div] || div);
        if (dist) {
            const label = div && config.districts_by_division[div]?.[dist]
                ? config.districts_by_division[div][dist]
                : dist;
            parts.push(label);
        }
        if (cat) parts.push(config.categories[cat] || cat);
        if (s || e) parts.push(`${s || '…'} → ${e || '…'}`);

        filterSummary.textContent = parts.length > 0 ? parts.join(' · ') : messages.all_bangladesh;
        selectedCategoryEl.textContent = cat ? (config.categories[cat] || cat) : messages.all_categories;
        selectedDatesEl.textContent = (s || e) ? `${s || '…'} — ${e || '…'}` : messages.all_dates;
    }

    function buildQueryParams() {
        const params = new URLSearchParams();
        ['place', 'division', 'district', 'category', 'start_date', 'end_date'].forEach((name) => {
            const field = form.elements.namedItem(name);
            const val = field ? field.value.trim() : '';
            if (val !== '') params.set(name, val);
        });
        return params;
    }

    function tierBadgeStyle(tier) {
        switch (tier) {
            case 'very_high':
                return 'bg-rose-50 text-rose-800 border-rose-200';
            case 'high':
                return 'bg-amber-50 text-amber-800 border-amber-200';
            case 'moderate':
                return 'bg-emerald-50 text-emerald-800 border-emerald-200';
            default:
                return 'bg-sky-50 text-sky-800 border-sky-200';
        }
    }

    function tierMarkerColor(tier) {
        switch (tier) {
            case 'very_high':
                return '#dc2626';
            case 'high':
                return '#ea580c';
            case 'moderate':
                return '#0d9488';
            default:
                return '#0284c7';
        }
    }

    function formatCategoryText(categories) {
        if (!Array.isArray(categories) || categories.length === 0) {
            return '—';
        }
        return categories
            .map((entry) => `${config.categories[entry.category] || entry.category}: ${formatter.format(entry.count)}`)
            .join(', ');
    }

    function renderCategoryCards(data) {
        if (!categoryCardsEl || !categoryEmptyEl) return;
        categoryCardsEl.innerHTML = '';

        const items = data.category_breakdown || [];
        if (items.length === 0) {
            categoryEmptyEl.hidden = false;
            return;
        }

        categoryEmptyEl.hidden = true;
        items.forEach((entry) => {
            const pill = document.createElement('div');
            pill.className = 'inline-flex items-center gap-2 rounded-xl border border-[#b7ddd0] bg-white px-3.5 py-2 text-xs font-bold text-[#102f3a] shadow-xs';
            const catSpan = document.createElement('span');
            catSpan.textContent = config.categories[entry.category] || entry.category;
            const countSpan = document.createElement('span');
            countSpan.className = 'rounded-full bg-[#07655d] px-2 py-0.5 text-[11px] font-extrabold text-white tabular-nums';
            countSpan.textContent = formatter.format(entry.count);
            pill.append(catSpan, countSpan);
            categoryCardsEl.appendChild(pill);
        });
    }

    function renderMapLayers(data) {
        if (!map) return;

        if (heatLayer) {
            map.removeLayer(heatLayer);
            heatLayer = null;
        }
        markerGroup.clearLayers();

        const points = data.heatmap_points || [];
        const regions = data.regions || [];
        const searchLoc = data.search_location || null;

        if (regions.length === 0) {
            if (emptyOverlayEl) {
                emptyOverlayEl.hidden = false;
                if (emptyTitleEl) {
                    emptyTitleEl.textContent = searchLoc
                        ? `${searchLoc.label} — ${messages.no_incident_title}`
                        : messages.no_incident_title;
                }
                if (emptySubtitleEl) {
                    emptySubtitleEl.textContent = messages.no_incident_subtitle;
                }
            }

            if (searchLoc) {
                map.setView([searchLoc.lat, searchLoc.lng], searchLoc.level === 'district' ? 10 : 8);
                const emptyPin = L.circleMarker([searchLoc.lat, searchLoc.lng], {
                    radius: 10,
                    color: '#475569',
                    weight: 2,
                    fillColor: '#94a3b8',
                    fillOpacity: 0.65,
                });
                const popupNode = document.createElement('div');
                popupNode.className = 'text-xs leading-5';
                const strong = document.createElement('strong');
                strong.textContent = searchLoc.label;
                const msg = document.createElement('div');
                msg.className = 'font-semibold text-slate-700';
                msg.textContent = messages.no_incident_title;
                popupNode.append(strong, msg);
                emptyPin.bindPopup(popupNode).bindTooltip(popupNode, { direction: 'top' }).addTo(markerGroup);
                emptyPin.openPopup();
            }

            return;
        }

        if (emptyOverlayEl) {
            emptyOverlayEl.hidden = true;
        }

        if (points.length > 0) {
            heatLayer = new HeatLayer(points, {
                radius: 36,
                blur: 24,
                maxZoom: 10,
                max: 1.0,
                minOpacity: 0.35,
                gradient: {
                    0.2: '#0284c7',
                    0.45: '#0d9488',
                    0.7: '#f59e0b',
                    1.0: '#dc2626',
                },
            }).addTo(map);
        }

        regions.forEach((region) => {
            const divLabel = config.divisions[region.division] || region.division;
            const regLabel = region.district
                ? (config.districts_by_division[region.division]?.[region.district] || region.district)
                : `${divLabel} (${messages.division_only})`;
            const tierText = messages.tiers[region.tier] || region.tier;

            const circle = L.circleMarker([region.lat, region.lng], {
                radius: Math.min(20, Math.max(8, 6 + Math.round(region.weight * 12))),
                color: '#102f3a',
                weight: 1.5,
                fillColor: tierMarkerColor(region.tier),
                fillOpacity: 0.78,
            });

            const buildCard = () => {
                const tooltipNode = document.createElement('div');
                tooltipNode.className = 'text-xs leading-5 min-w-[180px]';
                const titleEl = document.createElement('strong');
                titleEl.textContent = `${regLabel} — ${formatter.format(region.count)} ${messages.reports_unit}`;
                const tierEl = document.createElement('div');
                tierEl.className = 'font-semibold text-[#07655d]';
                tierEl.textContent = tierText;

                tooltipNode.append(titleEl, tierEl);

                if (Array.isArray(region.categories) && region.categories.length > 0) {
                    const catHeader = document.createElement('div');
                    catHeader.className = 'mt-1.5 border-t border-slate-200 pt-1 font-bold text-slate-700';
                    catHeader.textContent = messages.category_breakdown_title;
                    tooltipNode.appendChild(catHeader);

                    const ul = document.createElement('ul');
                    ul.className = 'mt-0.5 space-y-0.5 text-slate-700';
                    region.categories.forEach((entry) => {
                        const li = document.createElement('li');
                        li.textContent = `• ${config.categories[entry.category] || entry.category}: ${formatter.format(entry.count)}`;
                        ul.appendChild(li);
                    });
                    tooltipNode.appendChild(ul);
                }

                const noteEl = document.createElement('div');
                noteEl.className = 'mt-1 text-[11px] text-slate-500';
                noteEl.textContent = messages.centroid_tooltip;
                tooltipNode.appendChild(noteEl);

                return tooltipNode;
            };

            circle.bindTooltip(buildCard(), { direction: 'top', opacity: 0.97 });
            circle.bindPopup(buildCard());
            circle.addTo(markerGroup);

            if (regions.length === 1 && (placeInput?.value.trim() || districtSelect.value)) {
                circle.openPopup();
            }
        });

        if (searchLoc) {
            if (regions.length === 1) {
                map.setView([regions[0].lat, regions[0].lng], searchLoc.level === 'district' ? 10 : 8);
            } else {
                const bounds = L.latLngBounds(regions.map((r) => [r.lat, r.lng]));
                if (bounds.isValid()) {
                    map.fitBounds(bounds.pad(0.35), { maxZoom: 9 });
                }
            }
        } else if (regions.length > 0 && (divisionSelect.value || placeInput?.value.trim())) {
            const bounds = L.latLngBounds(regions.map((r) => [r.lat, r.lng]));
            if (bounds.isValid()) {
                map.fitBounds(bounds.pad(0.35), { maxZoom: 9 });
            }
        }
    }

    function renderBreakdown(data) {
        tableBody.innerHTML = '';
        barsContainer.innerHTML = '';
        renderCategoryCards(data);

        const regions = data.regions || [];
        if (regions.length === 0) {
            emptyStateEl.hidden = false;
            return;
        }
        emptyStateEl.hidden = true;

        const maxCap = Math.max(50, data.scale?.reference_cap || 50);

        regions.forEach((region) => {
            const divLabel = config.divisions[region.division] || region.division;
            const distLabel = region.district
                ? (config.districts_by_division[region.division]?.[region.district] || region.district)
                : messages.division_only;
            const tierLabel = messages.tiers[region.tier] || region.tier;

            const tr = document.createElement('tr');
            tr.className = 'border-t border-slate-100';

            const tdDiv = document.createElement('td');
            tdDiv.className = 'px-4 py-3 font-medium text-[#102f3a]';
            tdDiv.textContent = divLabel;

            const tdDist = document.createElement('td');
            tdDist.className = 'px-4 py-3 font-semibold text-[#102f3a]';
            tdDist.textContent = distLabel;

            const tdCount = document.createElement('td');
            tdCount.className = 'px-4 py-3 font-bold tabular-nums text-[#07655d]';
            tdCount.textContent = formatter.format(region.count);

            const tdCategories = document.createElement('td');
            tdCategories.className = 'px-4 py-3 text-xs text-slate-600';
            tdCategories.textContent = formatCategoryText(region.categories);

            const tdTier = document.createElement('td');
            tdTier.className = 'px-4 py-3';
            const badge = document.createElement('span');
            badge.className = `inline-flex rounded-full border px-2.5 py-0.5 text-xs font-bold ${tierBadgeStyle(region.tier)}`;
            badge.textContent = tierLabel;
            tdTier.appendChild(badge);

            tr.append(tdDiv, tdDist, tdCount, tdCategories, tdTier);
            tableBody.appendChild(tr);

            // Accessible horizontal bar representation
            const barItem = document.createElement('div');
            const barHeader = document.createElement('div');
            barHeader.className = 'flex items-center justify-between text-xs font-semibold text-slate-700';
            const nameSpan = document.createElement('span');
            nameSpan.textContent = `${distLabel} (${divLabel})`;
            const valSpan = document.createElement('span');
            valSpan.className = 'font-bold text-[#102f3a] tabular-nums';
            valSpan.textContent = formatter.format(region.count);
            barHeader.append(nameSpan, valSpan);

            const track = document.createElement('div');
            track.className = 'mt-1.5 h-2.5 w-full overflow-hidden rounded-full bg-slate-200';
            const fill = document.createElement('div');
            fill.className = 'h-full rounded-full transition-all';
            fill.style.width = `${Math.min(100, Math.max(8, Math.round((region.count / maxCap) * 100)))}%`;
            fill.style.backgroundColor = tierMarkerColor(region.tier);
            track.appendChild(fill);

            barItem.append(barHeader, track);
            barsContainer.appendChild(barItem);
        });
    }

    async function loadHeatmap(pushUrl = true) {
        updateSummaryPills();
        if (controller) controller.abort();
        controller = new AbortController();

        const params = buildQueryParams();
        if (pushUrl) {
            const nextUrl = params.toString() ? `${window.location.pathname}?${params.toString()}` : window.location.pathname;
            window.history.replaceState(null, '', nextUrl);
        }

        statusEl.textContent = messages.loading;
        retryBtn.hidden = true;
        mapContainer?.setAttribute('aria-busy', 'true');

        try {
            const queryString = params.toString();
            const url = queryString ? `${config.endpoint}?${queryString}` : config.endpoint;
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });

            if (response.status === 422) {
                throw new Error(messages.invalid_filters);
            }
            if (!response.ok) {
                throw new Error(messages.error);
            }

            const payload = await response.json();
            const data = payload.data;

            totalEl.textContent = data.summary.total === null
                ? messages.withheld_short
                : formatter.format(data.summary.total);
            regionCountEl.textContent = formatter.format(data.summary.publishable_regions || 0);

            if (data.summary.empty) {
                statusEl.textContent = messages.empty;
            } else if (data.summary.withheld) {
                statusEl.textContent = messages.withheld;
            } else if (data.summary.suppressed_regions_present) {
                statusEl.textContent = messages.partial_suppressed;
            } else {
                statusEl.textContent = messages.loaded;
            }

            renderMapLayers(data);
            renderBreakdown(data);
        } catch (error) {
            if (controller.signal.aborted) return;
            statusEl.textContent = error.message === messages.invalid_filters ? messages.invalid_filters : messages.error;
            retryBtn.hidden = false;
        } finally {
            if (!controller.signal.aborted) {
                mapContainer?.setAttribute('aria-busy', 'false');
            }
        }
    }

    function validateDates() {
        if (startInput.value && endInput.value && startInput.value > endInput.value) {
            endInput.setCustomValidity(messages.date_order);
        } else {
            endInput.setCustomValidity('');
        }
    }

    const initial = new URLSearchParams(window.location.search);
    ['place', 'division', 'district', 'category', 'start_date', 'end_date'].forEach((key) => {
        const field = form.elements.namedItem(key);
        if (initial.has(key) && field) {
            field.value = initial.get(key);
        }
    });
    updateDistricts(initial.get('district') || '');

    divisionSelect.addEventListener('change', () => updateDistricts(''));
    startInput.addEventListener('input', validateDates);
    endInput.addEventListener('input', validateDates);

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        validateDates();
        if (form.reportValidity()) {
            loadHeatmap(true);
        }
    });

    clearBtn?.addEventListener('click', () => {
        form.reset();
        endInput.setCustomValidity('');
        updateDistricts('');
        const vp = config.viewport || {};
        map?.setView(vp.center || [23.685, 90.3563], vp.zoom || 7);
        loadHeatmap(true);
    });

    resetViewBtn?.addEventListener('click', () => {
        const vp = config.viewport || {};
        map?.setView(vp.center || [23.685, 90.3563], vp.zoom || 7);
    });

    retryBtn?.addEventListener('click', () => loadHeatmap(false));

    initMap();
    loadHeatmap(false);
}
