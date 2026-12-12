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
