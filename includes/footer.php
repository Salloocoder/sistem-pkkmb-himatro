<?php if (current_user()): ?>
        </main>
    </div> <!-- End app-wrapper -->
<?php else: ?>
    </main>
<?php endif; ?>

<?php if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__DIR__ . '/../index.php')): ?>
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <h5>Jurusan Teknik Elektro &amp; Komputer</h5>
                <p class="mb-1">Fakultas Teknik, Universitas Negeri Gorontalo</p>
                <p class="mb-1"><a href="https://maps.google.com/maps?udm&amp;fvr=1&amp;pvq=Cg0vZy8xMXNkd2p0MGxkIhUKD2Zha3VsdGFzIHRla25paxACGAOJAQHqau70sCj1&amp;lqi=Cg9mYWt1bHRhcyB0ZWtuaWtIzISyuLO4gIAIWhkQABABGAAYASIPZmFrdWx0YXMgdGVrbmlrkgEVdW5pdmVyc2l0eV9kZXBhcnRtZW50&amp;vet=10CAAQoqAOahcKEwiQv9WdzraYAxUAAAAAHQAAAAAQEQ..i&amp;cs=0&amp;um=1&amp;ie=UTF-8&amp;fb=1&amp;gl=id&amp;sa=X&amp;ftid=0x327ed5287fbda665:0xf528b0f4ee6aea01" target="_blank" rel="noopener">Jl. Prof. Dr.Ing. B.J. Habibie, Moutong – Tilongkabila Kab Bone Bolango – Provinsi Gorontalo 96554 Indonesia</a></p>
                <p class="mb-3">Telp: (0435) 821125</p>
                <div class="d-flex gap-3 mt-3">
                    <a href="https://www.instagram.com/himatroftung/" target="_blank" rel="noopener" title="Instagram" class="fs-5"><i class="bi bi-instagram"></i></a>
                    <a href="mailto:himatroung2001@gmail.com" title="Email" class="fs-5"><i class="bi bi-envelope-fill"></i></a>
                </div>
            </div>

            <div class="col-lg-2 col-md-6">
                <h5>Program Studi</h5>
                <ul>
                    <li><a href="https://elektro.ft.ung.ac.id/mahasiswa" target="_blank">Pendidikan Vokasional Rekayasa Elektro</a></li>
                    <li><a href="https://elektro.ft.ung.ac.id/mahasiswa" target="_blank">Teknik Elektro</a></li>
                    <li><a href="https://elektro.ft.ung.ac.id/mahasiswa" target="_blank">Teknik Komputer</a></li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6">
                <h5>Tautan Penting</h5>
                <ul>
                    <li><a href="https://www.ung.ac.id/" target="_blank">Universitas Negeri Gorontalo (UNG)</a></li>
                    <li><a href="https://ft.ung.ac.id/" target="_blank">Fakultas Teknik (FT)</a></li>
                    <li><a href="https://elektro.ft.ung.ac.id/mahasiswa" target="_blank">Jurusan Teknik Elektro dan Komputer (JTEK)</a></li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6">
                <h5>Hubungi Kami</h5>
                <p class="mb-2">Ada pertanyaan?</p>
                <a href="mailto:himatroung2001@gmail.com" class="btn btn-outline-warning btn-sm rounded-pill px-3 mt-2 text-warning fw-bold border-warning">
                    <i class="bi bi-envelope-fill me-2"></i> Kirim Email
                </a>
                <a href="https://www.instagram.com/himatroftung/" target="_blank" class="btn btn-outline-light btn-sm rounded-pill px-3 mt-2 fw-bold text-white">
                    <i class="bi bi-instagram me-2"></i> DM Instagram
                </a>
            </div>
        </div>

        <div class="footer-bottom d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
            <div>
                &copy; <?= date('Y') ?> Himpunan Mahasiswa Jurusan Teknik Elektro dan Komputer — Fakultas Teknik UNG
            </div>
            <div>
                Sistem Informasi HIMATRO
            </div>
        </div>
    </div>
</footer>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (current_user()): ?>
<script>
(() => {
    const wrapper = document.querySelector('.app-wrapper');
    const sidebar = document.getElementById('app-sidebar');
    const collapseToggle = document.querySelector('.sidebar-collapse-toggle');
    const mobileCloseToggle = document.querySelector('.sidebar-mobile-toggle');
    const mobileToggle = document.querySelector('.mobile-toggle');
    if (!wrapper || !sidebar || !collapseToggle || !mobileCloseToggle || !mobileToggle) return;

    collapseToggle.addEventListener('click', () => {
        const collapsed = wrapper.classList.toggle('sidebar-collapsed');
        document.cookie = `pkkmb_sidebar_collapsed=${collapsed ? '1' : '0'}; path=/; max-age=31536000; samesite=lax`;
        collapseToggle.setAttribute('aria-expanded', String(!collapsed));
        collapseToggle.setAttribute('aria-label', collapsed ? 'Perlebar menu' : 'Ciutkan menu');
        collapseToggle.title = collapsed ? 'Perlebar menu' : 'Ciutkan menu';
    });

    const setMobileSidebarOpen = (open) => {
        sidebar.classList.toggle('show', open);
        document.body.classList.toggle('sidebar-open', open);
        mobileToggle.setAttribute('aria-expanded', String(open));
        mobileToggle.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
        mobileCloseToggle.setAttribute('aria-expanded', String(open));
        mobileCloseToggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    };

    mobileToggle.addEventListener('click', () => {
        setMobileSidebarOpen(!sidebar.classList.contains('show'));
    });
    mobileCloseToggle.addEventListener('click', () => setMobileSidebarOpen(false));

    document.addEventListener('click', (event) => {
        if (sidebar.classList.contains('show')
            && !sidebar.contains(event.target)
            && !mobileToggle.contains(event.target)
            && !mobileCloseToggle.contains(event.target)) {
            setMobileSidebarOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') setMobileSidebarOpen(false);
    });
})();
</script>
<?php endif; ?>
<?php foreach (($pageScripts ?? []) as $src): ?>
<script src="<?= e(url($src)) ?>"></script>
<?php endforeach; ?>
</body>
</html>