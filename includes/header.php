<?php
// includes/header.php
$pageTitle = $pageTitle ?? APP_NAME;
$navUser   = current_user();
$currentFile = basename($_SERVER['PHP_SELF']);
$sidebarCollapsed = $navUser && ($_COOKIE['pkkmb_sidebar_collapsed'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('assets/img/logo-himatro.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet"> 
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="<?= e(url('assets/css/app.css')) ?>?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>" rel="stylesheet">
</head>
<body>

<?php if ($navUser): ?>
    <button class="mobile-toggle" type="button" aria-label="Buka navigasi" aria-expanded="false" aria-controls="app-sidebar">
        <i class="bi bi-list"></i><span class="visually-hidden">Buka navigasi</span>
    </button>

    <div class="app-wrapper<?= $sidebarCollapsed ? ' sidebar-collapsed' : '' ?>">
        <!-- Sidebar -->
        <aside class="app-sidebar" id="app-sidebar">
            <a href="<?= e(role_home($navUser['role'])) ?>" class="sidebar-brand" title="<?= e(APP_NAME) ?>">
                <img src="<?= e(url('assets/img/logo-himatro.png')) ?>" alt="Logo">
                <div>
                    <div class="brand-title"><?= e(APP_NAME) ?></div>
                    <div class="brand-sub"><?= e(APP_ORG) ?></div>
                </div>
            </a>
            <div class="sidebar-collapse-row">
                <button class="sidebar-collapse-toggle" type="button" aria-label="<?= $sidebarCollapsed ? 'Perlebar menu' : 'Ciutkan menu' ?>" aria-expanded="<?= $sidebarCollapsed ? 'false' : 'true' ?>" aria-controls="app-sidebar" title="<?= $sidebarCollapsed ? 'Perlebar menu' : 'Ciutkan menu' ?>">
                    <i class="bi bi-list"></i><span class="sidebar-toggle-label">Menu</span>
                </button>
                <button class="sidebar-mobile-toggle" type="button" aria-label="Buka menu" aria-expanded="false" aria-controls="app-sidebar">
                    <i class="bi bi-list"></i><span>Menu</span>
                </button>
            </div>

            <ul class="sidebar-menu">
                <?php if ($navUser['role'] === 'peserta'): ?>
                    <li><a href="<?= e(url('peserta/index.php')) ?>" class="<?= $currentFile === 'index.php' ? 'active' : '' ?>" title="Beranda"><i class="bi bi-house-door"></i><span class="sidebar-label">Beranda</span></a></li>
                    <li><a href="<?= e(url('peserta/profil.php')) ?>" class="<?= $currentFile === 'profil.php' ? 'active' : '' ?>" title="Profil Saya"><i class="bi bi-person"></i><span class="sidebar-label">Profil Saya</span></a></li>
                <?php else: ?>
                    <li><a href="<?= e(url('admin/index.php')) ?>" class="<?= $currentFile === 'index.php' ? 'active' : '' ?>" title="Dashboard"><i class="bi bi-grid-1x2"></i><span class="sidebar-label">Dashboard</span></a></li>
                    <li><a href="<?= e(url('admin/peserta.php')) ?>" class="<?= $currentFile === 'peserta.php' ? 'active' : '' ?>" title="Data Peserta"><i class="bi bi-people"></i><span class="sidebar-label">Data Peserta</span></a></li>
                    <li><a href="<?= e(url('admin/pengumuman.php')) ?>" class="<?= $currentFile === 'pengumuman.php' ? 'active' : '' ?>" title="Pengumuman"><i class="bi bi-megaphone"></i><span class="sidebar-label">Pengumuman</span></a></li>
                    <li><a href="<?= e(url('admin/artikel.php')) ?>" class="<?= $currentFile === 'artikel.php' ? 'active' : '' ?>" title="Artikel/Info"><i class="bi bi-file-earmark-text"></i><span class="sidebar-label">Artikel/Info</span></a></li>
                    <li><a href="<?= e(url('admin/dokumen.php')) ?>" class="<?= in_array($currentFile, ['dokumen.php', 'dokumen_form.php']) ? 'active' : '' ?>" title="Dokumen"><i class="bi bi-folder"></i><span class="sidebar-label">Dokumen</span></a></li>
                    <li><a href="<?= e(url('admin/galeri.php')) ?>" class="<?= $currentFile === 'galeri.php' ? 'active' : '' ?>" title="Galeri Foto"><i class="bi bi-images"></i><span class="sidebar-label">Galeri Foto</span></a></li>
                    <li><a href="<?= e(url('admin/kegiatan.php')) ?>" class="<?= in_array($currentFile, ['kegiatan.php', 'kegiatan_form.php', 'sesi.php', 'sesi_form.php']) ? 'active' : '' ?>" title="Kegiatan"><i class="bi bi-calendar-event"></i><span class="sidebar-label">Kegiatan</span></a></li>
                    <li><a href="<?= e(url('admin/lokasi.php')) ?>" class="<?= in_array($currentFile, ['lokasi.php', 'lokasi_form.php']) ? 'active' : '' ?>" title="Lokasi"><i class="bi bi-geo-alt"></i><span class="sidebar-label">Lokasi</span></a></li>
                    <li><a href="<?= e(url('admin/rekap.php')) ?>" class="<?= in_array($currentFile, ['rekap.php', 'rekap_koreksi.php']) ? 'active' : '' ?>" title="Absensi"><i class="bi bi-check2-square"></i><span class="sidebar-label">Absensi</span></a></li>
                    <li><a href="<?= e(url('admin/laporan.php')) ?>" class="<?= $currentFile === 'laporan.php' ? 'active' : '' ?>" title="Laporan"><i class="bi bi-file-earmark-excel"></i><span class="sidebar-label">Laporan</span></a></li>
                    <li><a href="<?= e(url('admin/pengaturan.php')) ?>" class="<?= $currentFile === 'pengaturan.php' ? 'active' : '' ?>" title="Pengaturan"><i class="bi bi-gear"></i><span class="sidebar-label">Pengaturan</span></a></li>
                    <li><a href="<?= e(url('admin/audit.php')) ?>" class="<?= $currentFile === 'audit.php' ? 'active' : '' ?>" title="Audit Log"><i class="bi bi-clock-history"></i><span class="sidebar-label">Audit Log</span></a></li>
                    <?php if ($navUser['role'] === 'admin'): ?>
                        <li><a href="<?= e(url('admin/panitia.php')) ?>" class="<?= in_array($currentFile, ['panitia.php', 'panitia_form.php']) ? 'active' : '' ?>" title="Panitia"><i class="bi bi-shield-lock"></i><span class="sidebar-label">Panitia</span></a></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>

            <div class="sidebar-footer">
                <div class="mb-3 text-white-50 small text-center">
                    <?= e($navUser['full_name']) ?><br>
                    <span class="badge bg-light text-dark mt-1"><?= e(ucfirst($navUser['role'])) ?></span>
                </div>
                <form method="post" action="<?= e(url('logout.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="btn-logout" title="Keluar"><i class="bi bi-box-arrow-right me-1"></i><span class="sidebar-label">Keluar</span></button>
                </form>
            </div>
        </aside>

        <!-- Konten Utama -->
        <main class="main-content">
<?php else: ?>
    <!-- Navbar Publik (Belum Login) -->
    <nav class="navbar navbar-expand-md navbar-dark fixed-top public-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(url('index.php')) ?>">
                <img src="<?= e(url('assets/img/logo-himatro.png')) ?>" alt="Logo" class="brand-logo" width="40" height="40">
                <?php if ($currentFile === 'index.php'): ?>
                <span>
                    <span class="brand-title text-white d-block mb-0">HIMATRO FAKULTAS TEKNIK - UNG</span>
                    <span class="brand-sub d-block">Himpunan Mahasiswa Jurusan Teknik Elektro dan Komputer</span>
                </span>
                <?php else: ?>
                <span>
                    <span class="brand-title text-white d-block mb-0"><?= e(APP_NAME) ?></span>
                    <span class="brand-sub d-block"><?= e(APP_ORG) ?></span>
                </span>
                <?php endif; ?>
            </a>
            <button class="navbar-toggler public-navbar-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#public-navbar-actions" aria-controls="public-navbar-actions" aria-expanded="false" aria-label="Buka menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse public-navbar-actions" id="public-navbar-actions">
                <a href="<?= e(url('index.php')) ?>" class="public-nav-link public-nav-page">Beranda</a>
                <a href="<?= e(url('agenda.php')) ?>" class="public-nav-link public-nav-page">Agenda</a>
                <a href="<?= e(url('galeri.php')) ?>" class="public-nav-link public-nav-page">Galeri</a>
                <a href="<?= e(url('login.php')) ?>" class="public-nav-link public-nav-login">Masuk</a>
                <a href="<?= e(url('register.php')) ?>" class="public-nav-link public-nav-register">Daftar</a>
            </div>
        </div>
    </nav>
    <!-- Padding top agar tidak tertutup navbar fixed -->
    <main class="public-main">
<?php endif; ?>