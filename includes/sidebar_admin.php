<?php
$currentScript = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
$isActive = static fn(string $needle): string => str_contains($currentScript, $needle) ? 'active' : '';
require_once __DIR__ . '/logo.php';
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="app-sidebar" id="appSidebar">
    <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="sidebar-brand">
        <?= render_brand_logo(36, true) ?>
        <div>
            <div class="fw-bold fs-6 lh-sm"><?= render_brand_title(true) ?></div>
            <small class="text-info opacity-75" style="font-size: 0.72rem;">Panel Administrator</small>
        </div>
    </a>
    <div class="sidebar-menu">
        <div class="menu-label">Utama</div>
        <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="nav-link <?= $isActive('/admin/dashboard.php') ?>">
            <i class="bi bi-speedometer2"></i><span>Dashboard</span>
        </a>
        <a href="<?= e(base_url('admin/participants/index.php')) ?>" class="nav-link <?= $isActive('/admin/participants/') ?>">
            <i class="bi bi-people"></i><span>Data Peserta</span>
        </a>

        <div class="menu-label">Bank Soal &amp; Paket</div>
        <a href="<?= e(base_url('admin/questions/index.php')) ?>" class="nav-link <?= $isActive('/admin/questions/index.php') || $isActive('/admin/questions/form.php') ? 'active' : '' ?>">
            <i class="bi bi-journal-text"></i><span>Bank Soal</span>
        </a>
        <a href="<?= e(base_url('admin/questions/import.php')) ?>" class="nav-link <?= $isActive('/admin/questions/import.php') ?>">
            <i class="bi bi-cloud-arrow-up"></i><span>Upload File Soal</span>
        </a>
        <a href="<?= e(base_url('admin/categories/index.php')) ?>" class="nav-link <?= $isActive('/admin/categories/') ?>">
            <i class="bi bi-tags"></i><span>Kategori Soal</span>
        </a>
        <a href="<?= e(base_url('admin/packages/index.php')) ?>" class="nav-link <?= $isActive('/admin/packages/') ?>">
            <i class="bi bi-box-seam"></i><span>Paket Try Out</span>
        </a>

        <div class="menu-label">Ujian &amp; Evaluasi</div>
        <a href="<?= e(base_url('admin/exams/index.php')) ?>" class="nav-link <?= $isActive('/admin/exams/') ?>">
            <i class="bi bi-laptop"></i><span>Pengaturan Ujian</span>
        </a>
        <a href="<?= e(base_url('admin/results/index.php')) ?>" class="nav-link <?= $isActive('/admin/results/') ?>">
            <i class="bi bi-clipboard-check"></i><span>Hasil Ujian</span>
        </a>
        <a href="<?= e(base_url('admin/rankings/index.php')) ?>" class="nav-link <?= $isActive('/admin/rankings/') ?>">
            <i class="bi bi-trophy"></i><span>Ranking Peserta</span>
        </a>
        <a href="<?= e(base_url('admin/results/discussions.php')) ?>" class="nav-link <?= $isActive('/admin/results/discussions.php') ?>">
            <i class="bi bi-lightbulb"></i><span>Pembahasan Soal</span>
        </a>
        <a href="<?= e(base_url('admin/certificates/index.php')) ?>" class="nav-link <?= $isActive('/admin/certificates/') ?>">
            <i class="bi bi-award"></i><span>Sertifikat</span>
        </a>

        <div class="menu-label">Laporan &amp; Sistem</div>
        <a href="<?= e(base_url('admin/reports/index.php')) ?>" class="nav-link <?= $isActive('/admin/reports/') ?>">
            <i class="bi bi-file-earmark-bar-graph"></i><span>Laporan</span>
        </a>
        <a href="<?= e(base_url('admin/settings/index.php')) ?>" class="nav-link <?= $isActive('/admin/settings/') ?>">
            <i class="bi bi-gear"></i><span>Pengaturan Website</span>
        </a>
        <a href="<?= e(base_url('auth/logout.php')) ?>" class="nav-link text-danger mt-2 btn-logout-confirm">
            <i class="bi bi-box-arrow-right"></i><span>Logout</span>
        </a>
    </div>
</aside>
