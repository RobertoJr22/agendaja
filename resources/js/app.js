import './push';

/**
 * Mapa (OpenStreetMap via Leaflet), usado na página do negócio e para o dono
 * marcar o sítio do negócio. O Leaflet só é carregado nas páginas com mapa.
 *
 * <div x-data="leafletMap({ lat, lng, editable })" wire:ignore> <div x-ref="map"></div> </div>
 * Quando editable, escreve em $wire.latitude e $wire.longitude.
 */
const LUANDA = [-8.839, 13.2894];

document.addEventListener('alpine:init', () => {
    /**
     * Mapa do Explorar: um pino por negócio (os mesmos da lista e dos filtros).
     * Os pontos vêm em JSON num <script x-ref="points">, que o Livewire atualiza quando
     * os filtros mudam; depois de cada atualização, o mapa volta a ler e a pôr os pinos.
     */
    window.Alpine.data('exploreMap', () => ({
        locating: false,
        error: null,

        async init() {
            const L = (await import('leaflet')).default;
            const map = L.map(this.$refs.map, { scrollWheelZoom: true, tap: true }).setView(LUANDA, 12);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
            }).addTo(map);

            // Guardados fora do estado reativo do Alpine (o Leaflet não gosta de proxies).
            this.$el._leaflet = { L, map, layer: L.layerGroup().addTo(map), me: null };
            this.draw(true);

            this.$wire.$hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => this.draw(true))));
        },

        points() {
            try {
                return JSON.parse(this.$refs.points?.textContent || '[]');
            } catch {
                return [];
            }
        },

        draw(fit) {
            const ref = this.$el._leaflet;
            if (!ref) return;

            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
            const icon = ref.L.divIcon({ className: '', html: '<span class="map-pin"></span>', iconSize: [28, 28], iconAnchor: [14, 28], popupAnchor: [0, -26] });
            const pts = this.points();

            if (pts.map((p) => p.id).join(',') === ref.key) return; // nada mudou (ex.: outra atualização da página)

            ref.layer.clearLayers();
            pts.forEach((p) => {
                const logo = p.logo
                    ? `<img src="${esc(p.logo)}" alt="" class="map-card-logo">`
                    : `<span class="map-card-logo">${esc(p.name.charAt(0).toUpperCase())}</span>`;
                const rating = p.rating ? `<span class="map-card-star">★ ${esc(p.rating)}</span> (${p.reviews}) · ` : '';

                ref.L.marker([p.lat, p.lng], { icon, keyboard: false, title: p.name })
                    .bindPopup(
                        `<a href="${esc(p.url)}" class="map-card">
                            ${logo}
                            <span class="map-card-body">
                                <strong>${esc(p.name)}</strong>
                                <span>${rating}${esc(p.category)}</span>
                                <span class="${p.open ? 'map-card-open' : 'map-card-closed'}">${p.open ? 'Aberto agora' : 'Fechado agora'}</span>
                                <span class="map-card-cta">${esc(p.action)} →</span>
                            </span>
                        </a>`,
                        { closeButton: false, minWidth: 220 },
                    )
                    .addTo(ref.layer);
            });

            // Só volta a centrar quando os pinos mudam (filtros), sem animação a meio de outra.
            const key = pts.map((p) => p.id).join(',');
            if (fit && pts.length && key !== ref.key) {
                ref.map.invalidateSize();
                ref.map.stop();
                ref.map.fitBounds(ref.L.latLngBounds(pts.map((p) => [p.lat, p.lng])), { padding: [40, 40], maxZoom: 15, animate: false });
            }
            ref.key = key;
        },

        nearMe() {
            if (!navigator.geolocation) {
                this.error = 'Este aparelho não indica a localização.';
                return;
            }

            this.locating = true;
            this.error = null;
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locating = false;
                    const ref = this.$el._leaflet;
                    const here = [pos.coords.latitude, pos.coords.longitude];

                    ref.me?.remove();
                    ref.me = ref.L.circleMarker(here, { radius: 8, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 }).addTo(ref.map);
                    ref.map.setView(here, 15);
                },
                () => {
                    this.locating = false;
                    this.error = 'Não foi possível saber onde está. Confirme que a localização está ligada e permitida para o AgendaJá.';
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
            );
        },
    }));

    window.Alpine.data('leafletMap', ({ lat = null, lng = null, editable = false } = {}) => ({
        lat,
        lng,
        locating: false,
        error: null,
        // Poupar dados: o mapa (Leaflet e os mosaicos, centenas de KB) só carrega quando
        // a pessoa chega a ele; com «Poupança de dados» ligada, só quando toca em «Mostrar o mapa».
        waiting: !editable,
        saveData: !editable && !!navigator.connection?.saveData,

        init() {
            if (editable) return this.load();
            if (this.saveData) return;

            const io = new IntersectionObserver((entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    io.disconnect();
                    this.load();
                }
            }, { rootMargin: '200px' });
            io.observe(this.$el);
        },

        async load() {
            this.waiting = false;
            const L = (await import('leaflet')).default;
            const has = this.lat !== null && this.lng !== null;

            // Guardados fora do estado reativo do Alpine (o Leaflet não gosta de proxies).
            this.$el._leaflet = { L, map: null, marker: null };

            const map = L.map(this.$refs.map, { scrollWheelZoom: false }).setView(has ? [this.lat, this.lng] : LUANDA, has ? 16 : 12);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
            }).addTo(map);
            this.$el._leaflet.map = map;

            if (has) this.place(this.lat, this.lng);
            if (editable) map.on('click', (e) => this.pick(e.latlng.lat, e.latlng.lng));
        },

        place(lat, lng) {
            const ref = this.$el._leaflet;

            if (ref.marker) {
                ref.marker.setLatLng([lat, lng]);
                return;
            }

            const icon = ref.L.divIcon({ className: '', html: '<span class="map-pin"></span>', iconSize: [28, 28], iconAnchor: [14, 28] });
            ref.marker = ref.L.marker([lat, lng], { icon, draggable: editable, keyboard: false }).addTo(ref.map);

            if (editable) {
                ref.marker.on('dragend', (e) => {
                    const p = e.target.getLatLng();
                    this.pick(p.lat, p.lng);
                });
            }
        },

        pick(lat, lng) {
            this.lat = Number(lat.toFixed(7));
            this.lng = Number(lng.toFixed(7));
            this.error = null;
            this.place(this.lat, this.lng);
            this.$wire.set('latitude', this.lat, false);
            this.$wire.set('longitude', this.lng, false);
        },

        locate() {
            if (!navigator.geolocation) {
                this.error = 'Este dispositivo não indica a localização.';
                return;
            }

            this.locating = true;
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locating = false;
                    this.pick(pos.coords.latitude, pos.coords.longitude);
                    this.$el._leaflet.map.setView([this.lat, this.lng], 17);
                },
                () => {
                    this.locating = false;
                    this.error = 'Não foi possível obter a localização. Toque no mapa para marcar o sítio.';
                },
                { enableHighAccuracy: true, timeout: 10000 },
            );
        },

        clear() {
            const ref = this.$el._leaflet;
            ref.marker?.remove();
            ref.marker = null;
            this.lat = this.lng = null;
            this.$wire.set('latitude', null, false);
            this.$wire.set('longitude', null, false);
        },
    }));
});
