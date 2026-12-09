// assets/js/wilayah.js — dropdown wilayah berjenjang dari API publik
// Provinsi -> Kabupaten/Kota -> Kecamatan -> Kelurahan/Desa
(() => {
    'use strict';

    // Browser memanggil perantara di server kita (api/wilayah.php), bukan API publik langsung.
    // Perantara itulah yang menghubungi API publik dan menyimpan hasilnya (cache).
    const ENDPOINT = document.getElementById('wilayah-error')?.dataset.endpoint || 'api/wilayah.php';
    const query = (level, parent) =>
        `${ENDPOINT}?level=${level}` + (parent ? `&parent=${encodeURIComponent(parent)}` : '');

    const levels = [
        { id: 'province', label: 'provinsi',       url: () => query('province') },
        { id: 'regency',  label: 'kabupaten/kota', url: (p) => query('regency', p) },
        { id: 'district', label: 'kecamatan',      url: (p) => query('district', p) },
        { id: 'village',  label: 'kelurahan/desa', url: (p) => query('village', p) },
    ].map((level) => ({
        ...level,
        select: document.getElementById(`${level.id}_code`),
        nameInput: document.getElementById(`${level.id}_name`),
        token: 0, // penanda permintaan terbaru, untuk membuang jawaban yang sudah usang
    }));

    const errorBox = document.getElementById('wilayah-error');
    if (!levels[0].select) return;

    const cache = new Map();

    async function fetchList(url) {
        if (cache.has(url)) return cache.get(url);
        const response = await fetch(url);
        if (!response.ok) {
            let detail = '';
            try { detail = (await response.json()).error || ''; } catch (_) { /* abaikan */ }
            throw new Error(`HTTP ${response.status} ${detail}`.trim());
        }
        const json = await response.json();
        // Beberapa layanan membungkus daftar dalam { data: [...] }.
        const data = Array.isArray(json) ? json : json.data;
        if (!Array.isArray(data)) throw new Error('Format data tidak dikenali');
        cache.set(url, data);
        return data;
    }

    function setPlaceholder(level, text, disabled) {
        level.select.innerHTML = '';
        const option = document.createElement('option');
        option.value = '';
        option.textContent = text;
        level.select.appendChild(option);
        level.select.disabled = disabled;
        level.nameInput.value = '';
    }

    // Kosongkan level mulai dari index tertentu sampai yang terdalam.
    function resetFrom(index) {
        for (let i = index; i < levels.length; i++) {
            levels[i].token++; // batalkan permintaan yang masih berjalan
            setPlaceholder(levels[i], `Pilih ${levels[i - 1].label} dulu`, true);
        }
    }

    async function loadLevel(index, parentCode) {
        const level = levels[index];
        const myToken = ++level.token;
        setPlaceholder(level, `Memuat ${level.label}...`, true);

        try {
            const list = await fetchList(level.url(parentCode));
            if (myToken !== level.token) return false; // sudah ada pilihan yang lebih baru

            setPlaceholder(level, `Pilih ${level.label}`, false);
            list.forEach((item) => {
                const option = document.createElement('option');
                // API berbeda memakai nama kolom berbeda ("id" atau "code").
                option.value = String(item.id ?? item.code);
                option.textContent = item.name;
                level.select.appendChild(option);
            });
            errorBox.classList.add('d-none');
            return true;
        } catch (error) {
            // Tampilkan sebab aslinya di Console browser (F12) supaya mudah dilacak.
            console.error('Gagal memuat ' + level.label + ':', error);
            if (myToken !== level.token) return false;
            setPlaceholder(level, 'Gagal memuat', true);
            errorBox.textContent = `Daftar ${level.label} gagal dimuat. Periksa koneksi internet, lalu muat ulang halaman.`;
            errorBox.classList.remove('d-none');
            return false;
        }
    }

    levels.forEach((level, index) => {
        level.select.addEventListener('change', () => {
            const selected = level.select.options[level.select.selectedIndex];
            level.nameInput.value = level.select.value ? selected.textContent : '';
            resetFrom(index + 1);
            if (level.select.value && index < levels.length - 1) {
                loadLevel(index + 1, level.select.value);
            }
        });
    });

    // Saat halaman dibuka: muat provinsi, lalu kembalikan pilihan lama (setelah form gagal divalidasi).
    (async function init() {
        resetFrom(1);
        if (!(await loadLevel(0))) return;

        for (let i = 0; i < levels.length; i++) {
            const level = levels[i];
            const oldCode = level.select.dataset.old;
            if (!oldCode) break;

            level.select.value = oldCode;
            if (level.select.value !== oldCode) break;
            level.nameInput.value = level.select.options[level.select.selectedIndex].textContent;

            if (i < levels.length - 1 && !(await loadLevel(i + 1, oldCode))) break;
        }
    })();
})();
