// assets/js/absen.js — halaman absen: cari lokasi terbaik, ambil foto, kirim ke server.
(() => {
    'use strict';

    const app = document.getElementById('absen-app');
    if (!app) return;

    const $ = (id) => document.getElementById(id);
    const cfg = {
        endpoint: app.dataset.endpoint,
        csrf: app.dataset.csrf,
        sessionId: app.dataset.sessionId,
        home: app.dataset.home,
        targetLat: parseFloat(app.dataset.targetLat),
        targetLng: parseFloat(app.dataset.targetLng),
        radius: parseFloat(app.dataset.radius),
        maxAccuracy: parseFloat(app.dataset.maxAccuracy),
    };

    const MAX_WAIT_MS = 20000;
    const PHOTO_MAX_WIDTH = 800;

    let best = null;
    let watchId = null;
    let waitTimer = null;
    let photoBlob = null;
    let stream = null;
    let submitting = false;

    if (!window.isSecureContext) {
        $('secure-warning').classList.remove('d-none');
    }

    // ---------- Bantu ----------
    function haversine(lat1, lon1, lat2, lon2) {
        const R = 6371000;
        const rad = (d) => (d * Math.PI) / 180;
        const dLat = rad(lat2 - lat1);
        const dLon = rad(lon2 - lon1);
        const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLon / 2) ** 2;
        return 2 * R * Math.asin(Math.sqrt(a));
    }

    function updateSubmit() {
        const locationOk = best && best.accuracy <= cfg.maxAccuracy;
        $('btn-submit').disabled = !(locationOk && photoBlob) || submitting;
    }

    // ---------- Lokasi ----------
    function renderLocation(searching) {
        if (!best) return;
        const distance = haversine(cfg.targetLat, cfg.targetLng, best.lat, best.lng);
        const accOk = best.accuracy <= cfg.maxAccuracy;
        const inside = distance <= cfg.radius;

        $('loc-status').innerHTML = searching
            ? `<i class="bi bi-arrow-repeat spin"></i> Mencari lokasi... (akurasi: ${best.accuracy.toFixed(0)} m)`
            : (accOk
                ? `<i class="bi bi-check-circle-fill text-success"></i> Lokasi ditemukan (akurasi ${best.accuracy.toFixed(0)} m)`
                : `<i class="bi bi-exclamation-triangle-fill text-danger"></i> Akurasi ${best.accuracy.toFixed(0)} m terlalu besar (batas ${cfg.maxAccuracy.toFixed(0)} m)`);
        $('loc-status').className = 'small text-center ' + (accOk ? 'text-success' : 'text-danger');

        $('loc-detail').innerHTML = `Jarak ke titik absensi: <strong>${distance.toFixed(0)} m</strong> `
            + `(batas ${cfg.radius.toFixed(0)} m) ${inside ? '<span class="text-success fw-bold">- Dalam jangkauan</span>' : '<span class="text-danger fw-bold">- Di luar jangkauan</span>'}`;
        $('loc-detail').className = 'small mt-2 text-center';
    }

    function stopLocating() {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        clearTimeout(waitTimer);
        $('btn-locate').disabled = false;
        $('btn-locate').innerHTML = '<i class="bi bi-geo-alt me-1"></i> Cari Lokasi Lagi';
    }

    function finishLocating() {
        stopLocating();
        if (best) {
            renderLocation(false);
            if (best.accuracy > cfg.maxAccuracy) {
                $('loc-status').innerHTML += '<br>Pindah ke tempat terbuka, lalu cari lagi.';
            }
        } else {
            $('loc-status').innerHTML = '<i class="bi bi-x-circle-fill text-danger"></i> Lokasi gagal didapatkan.';
        }
        updateSubmit();
    }

    $('btn-locate').addEventListener('click', () => {
        if (!navigator.geolocation) {
            $('loc-status').textContent = 'Browser ini tidak mendukung fitur lokasi.';
            return;
        }
        best = null;
        $('loc-detail').textContent = '';
        $('loc-status').className = 'small text-center text-secondary';
        $('loc-status').innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Mencari lokasi...';
        $('btn-locate').disabled = true;
        updateSubmit();

        watchId = navigator.geolocation.watchPosition(
            (pos) => {
                const c = pos.coords;
                if (!best || c.accuracy < best.accuracy) {
                    best = { lat: c.latitude, lng: c.longitude, accuracy: c.accuracy, timestamp: pos.timestamp };
                }
                renderLocation(true);
                if (best.accuracy <= cfg.maxAccuracy) finishLocating();
            },
            (err) => {
                const names = { 1: 'Izin lokasi ditolak.', 2: 'GPS tidak tersedia.', 3: 'Waktu habis.' };
                stopLocating();
                $('loc-status').className = 'small text-center text-danger';
                $('loc-status').innerHTML = `<i class="bi bi-exclamation-triangle-fill"></i> ${names[err.code] || 'Gagal mengambil lokasi.'}`;
            },
            { enableHighAccuracy: true, timeout: MAX_WAIT_MS, maximumAge: 0 }
        );
        waitTimer = setTimeout(finishLocating, MAX_WAIT_MS);
    });

    // ---------- Foto ----------
    function showPhoto(blob) {
        photoBlob = blob;
        const preview = $('preview');
        preview.src = URL.createObjectURL(blob);
        preview.classList.remove('d-none');
        $('video').classList.add('d-none');
        $('btn-shot').classList.add('d-none');
        $('btn-cam').classList.add('d-none');
        $('btn-retake').classList.remove('d-none');
        $('photo-status').innerHTML = `<i class="bi bi-check-circle-fill text-success"></i> Foto siap (${(blob.size / 1024).toFixed(0)} KB).`;
        $('photo-status').className = 'small text-center text-success mt-3';
        updateSubmit();
    }

    function stopCamera() {
        if (stream) stream.getTracks().forEach((t) => t.stop());
        stream = null;
    }

    function canvasToBlob(source, width, height) {
        const scale = Math.min(1, PHOTO_MAX_WIDTH / width);
        const canvas = $('canvas');
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
        return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.7));
    }

    function useFallback(message) {
        $('fallback').classList.remove('d-none');
        $('btn-cam').classList.add('d-none');
        if (message) $('photo-status').textContent = message;
    }

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        useFallback('Kamera langsung tidak tersedia.');
    }

    $('btn-cam').addEventListener('click', async () => {
        try {
            // Sembunyikan tulisan "Kamera belum aktif"
            document.getElementById('camera-placeholder').classList.add('d-none');

            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 1280 } },
                audio: false,
            });
            const video = $('video');
            video.srcObject = stream;
            video.classList.remove('d-none');
            $('btn-shot').classList.remove('d-none');
            $('btn-cam').classList.add('d-none');
            $('photo-status').innerHTML = 'Arahkan wajah ke kamera, lalu tekan tombol merah.';
            $('photo-status').className = 'small text-center text-primary mt-3';
        } catch (err) {
            // Tampilkan lagi placeholder jika gagal
            document.getElementById('camera-placeholder').classList.remove('d-none');
            useFallback('Kamera tidak bisa dibuka (' + err.name + '). Gunakan aplikasi kamera di bawah.');
        }
    });

    $('btn-shot').addEventListener('click', async () => {
        const video = $('video');
        if (!video.videoWidth) {
            $('photo-status').textContent = 'Kamera belum siap, coba lagi sebentar.';
            return;
        }
        const blob = await canvasToBlob(video, video.videoWidth, video.videoHeight);
        stopCamera();
        showPhoto(blob);
    });

    $('btn-retake').addEventListener('click', () => {
        photoBlob = null;
        $('preview').classList.add('d-none');
        $('btn-retake').classList.add('d-none');
        $('photo-status').innerHTML = '<i class="bi bi-info-circle me-1"></i> Belum ada foto.';
        $('photo-status').className = 'small text-secondary text-center mt-3';
        
        if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia && $('fallback').classList.contains('d-none')) {
            $('btn-cam').classList.remove('d-none');
            
            // Munculkan kembali placeholder
            document.getElementById('camera-placeholder').classList.remove('d-none');
        }
        updateSubmit();
    });

    $('file-in').addEventListener('change', async (event) => {
        const file = event.target.files[0];
        if (!file) return;
        try {
            const bitmap = await createImageBitmap(file);
            const blob = await canvasToBlob(bitmap, bitmap.width, bitmap.height);
            showPhoto(blob);
        } catch (err) {
            $('photo-status').className = 'small text-center text-danger mt-3';
            $('photo-status').textContent = 'Foto tidak bisa dibaca. Coba ambil lagi.';
        }
    });

    // ---------- Kirim ----------
    $('btn-submit').addEventListener('click', async () => {
        if (!best || !photoBlob || submitting) return;
        submitting = true;
        updateSubmit();
        $('btn-submit').innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Mengirim...';
        const message = $('submit-message');
        message.className = 'small mt-2 text-center text-secondary';
        message.textContent = '';

        const form = new FormData();
        form.append('csrf_token', cfg.csrf);
        form.append('session_id', cfg.sessionId);
        form.append('latitude', best.lat.toFixed(7));
        form.append('longitude', best.lng.toFixed(7));
        form.append('accuracy', best.accuracy.toFixed(2));
        form.append('fix_age_s', ((Date.now() - best.timestamp) / 1000).toFixed(1));
        form.append('photo', photoBlob, 'selfie.jpg');

        const uncertain = (text) => {
            message.className = 'small mt-2 text-center text-danger';
            message.innerHTML = text + '<br>Absen mungkin sudah tercatat.<br>';
            const link = document.createElement('a');
            link.href = cfg.home;
            link.textContent = 'Periksa riwayat absensi di beranda';
            link.className = 'fw-bold';
            message.appendChild(link);
            message.appendChild(document.createTextNode(' sebelum mengirim ulang.'));
        };

        try {
            const response = await fetch(cfg.endpoint, { method: 'POST', body: form, credentials: 'same-origin' });
            const raw = await response.text();
            let data = null;
            try { data = JSON.parse(raw); } catch (e) { /* bukan JSON */ }

            if (!data) {
                console.error('Balasan server bukan JSON:', raw.slice(0, 500));
                uncertain('Balasan server tidak terbaca (kode ' + response.status + ').');
                return;
            }

            if (response.ok && data && data.ok) {
                app.querySelectorAll('section').forEach((s) => s.classList.add('d-none'));
                $('success-title').textContent = data.status_label;
                $('success-detail').innerHTML = `Tercatat pukul <strong>${data.checked_in_at}</strong>.<br>Jarak ${data.distance_m} m dari titik absen.`;
                $('success-box').classList.remove('d-none');
                return;
            }
            message.className = 'small mt-2 text-center text-danger fw-bold';
            message.textContent = data.message || 'Absen gagal. Coba lagi.';
            if (response.status === 409) {
                $('btn-submit').disabled = true;
            }
        } catch (err) {
            uncertain('Koneksi terputus saat mengirim.');
        } finally {
            submitting = false;
            $('btn-submit').innerHTML = 'Kirim Absen';
            updateSubmit();
        }
    });
})();