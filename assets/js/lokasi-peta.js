// assets/js/lokasi-peta.js — peta untuk memilih titik pusat dan radius lokasi absensi
(() => {
    'use strict';

    const $ = (id) => document.getElementById(id);
    const mapEl = $('map');
    const message = $('map-message');
    if (!mapEl) return;

    function showMessage(text) {
        message.textContent = text;
        message.classList.remove('d-none');
    }

    // Leaflet dimuat dari CDN. Kalau gagal dimuat, isian koordinat manual tetap bisa dipakai.
    if (typeof L === 'undefined') {
        showMessage('Peta gagal dimuat. Isi lintang dan bujur secara manual.');
        return;
    }

    const latInput = $('latitude');
    const lngInput = $('longitude');
    const radInput = $('radius_m');

    const hasPoint = mapEl.dataset.hasPoint === '1';
    const start = [parseFloat(mapEl.dataset.lat), parseFloat(mapEl.dataset.lng)];

    const map = L.map(mapEl).setView(start, hasPoint ? 17 : 13);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; kontributor OpenStreetMap',
    }).addTo(map);

    let marker = null;
    let circle = null;

    // Isian desimal boleh memakai koma.
    const num = (value) => parseFloat(String(value).replace(',', '.'));
    const radius = () => {
        const r = num(radInput.value);
        return Number.isFinite(r) && r > 0 ? r : 0;
    };

    function setPoint(lat, lng, updateInputs = true) {
        if (!marker) {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            circle = L.circle([lat, lng], {
                radius: radius(),
                color: '#022060',
                fillColor: '#022060',
                fillOpacity: 0.15,
            }).addTo(map);
            marker.on('drag', () => {
                const p = marker.getLatLng();
                circle.setLatLng(p);
            });
            marker.on('dragend', () => {
                const p = marker.getLatLng();
                setPoint(p.lat, p.lng);
            });
        } else {
            marker.setLatLng([lat, lng]);
            circle.setLatLng([lat, lng]);
        }
        circle.setRadius(radius());

        if (updateInputs) {
            latInput.value = lat.toFixed(7);
            lngInput.value = lng.toFixed(7);
        }
    }

    // Klik peta: pindahkan penanda.
    map.on('click', (event) => setPoint(event.latlng.lat, event.latlng.lng));

    // Isi lintang/bujur manual: penanda mengikuti.
    function followInputs() {
        const lat = num(latInput.value);
        const lng = num(lngInput.value);
        if (Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
            setPoint(lat, lng, false);
            map.panTo([lat, lng]);
        }
    }
    latInput.addEventListener('change', followInputs);
    lngInput.addEventListener('change', followInputs);

    // Ubah radius: lingkaran ikut berubah saat mengetik.
    radInput.addEventListener('input', () => {
        if (circle) circle.setRadius(radius());
    });

    // Titik awal (mode ubah).
    if (hasPoint) setPoint(start[0], start[1], false);

    // Tombol "Pakai lokasi saya". Butuh HTTPS, jadi bisa gagal di alamat http biasa.
    $('btn-my-location').addEventListener('click', () => {
        message.classList.add('d-none');
        if (!navigator.geolocation) {
            showMessage('Browser ini tidak mendukung lokasi.');
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                setPoint(pos.coords.latitude, pos.coords.longitude);
                map.setView([pos.coords.latitude, pos.coords.longitude], 18);
            },
            (err) => {
                const names = {
                    1: 'Izin lokasi ditolak.',
                    2: 'Posisi tidak tersedia.',
                    3: 'Waktu habis.',
                };
                showMessage((names[err.code] || 'Gagal mengambil lokasi.')
                    + ' Pakai klik pada peta, atau buka situs lewat HTTPS.');
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 }
        );
    });
})();
