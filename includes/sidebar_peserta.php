<?php
$currentScript = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
$isActive = static fn(string $needle): string => str_contains($currentScript, $needle) ? 'active' : '';
require_once __DIR__ . '/logo.php';
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="app-sidebar" id="appSidebar">
    <a href="<?= e(base_url('peserta/dashboard.php')) ?>" class="sidebar-brand">
        <?= render_brand_logo(36, true) ?>
        <div>
            <div class="fw-bold fs-6 lh-sm"><?= render_brand_title(true) ?></div>
            <small class="text-info opacity-75" style="font-size: 0.72rem;">Portal Peserta CAT</small>
        </div>
    </a>
    <div class="sidebar-menu">
        <div class="menu-label">Menu Peserta</div>
        <a href="<?= e(base_url('peserta/dashboard.php')) ?>" class="nav-link <?= $isActive('/peserta/dashboard.php') ?>">
            <i class="bi bi-grid-1x2"></i><span>Dashboard</span>
        </a>
        <a href="<?= e(base_url('peserta/packages.php')) ?>" class="nav-link <?= $isActive('/peserta/packages.php') ?>">
            <i class="bi bi-journal-check"></i><span>Paket &amp; Daftar Try Out</span>
        </a>
        <a href="<?= e(base_url('peserta/packages.php?type=SKD_LENGKAP')) ?>" class="nav-link <?= $isActive('/peserta/exam.php') ?>">
            <i class="bi bi-pc-display"></i><span>Simulasi CAT</span>
        </a>

        <div class="menu-label">Evaluasi &amp; Nilai</div>
        <a href="<?= e(base_url('peserta/history.php')) ?>" class="nav-link <?= $isActive('/peserta/history.php') ?>">
            <i class="bi bi-clock-history"></i><span>Riwayat Ujian</span>
        </a>
        <a href="<?= e(base_url('peserta/result.php')) ?>" class="nav-link <?= $isActive('/peserta/result.php') ?>">
            <i class="bi bi-bar-chart-line"></i><span>Hasil Ujian</span>
        </a>
        <a href="<?= e(base_url('peserta/discussion.php')) ?>" class="nav-link <?= $isActive('/peserta/discussion.php') ?>">
            <i class="bi bi-book-half"></i><span>Pembahasan Soal</span>
        </a>
        <a href="<?= e(base_url('peserta/ranking.php')) ?>" class="nav-link <?= $isActive('/peserta/ranking.php') ?>">
            <i class="bi bi-trophy"></i><span>Ranking</span>
        </a>
        <a href="<?= e(base_url('peserta/analytics.php')) ?>" class="nav-link <?= $isActive('/peserta/analytics.php') ?>">
            <i class="bi bi-graph-up-arrow"></i><span>Analisis Kemampuan</span>
        </a>
        <a href="<?= e(base_url('peserta/certificate.php')) ?>" class="nav-link <?= $isActive('/peserta/certificate.php') ?>">
            <i class="bi bi-award"></i><span>Sertifikat</span>
        </a>

        <div class="menu-label">Akun</div>
        <a href="<?= e(base_url('peserta/profile.php')) ?>" class="nav-link <?= $isActive('/peserta/profile.php') ?>">
            <i class="bi bi-person-circle"></i><span>Profil Saya</span>
        </a>
        <a href="<?= e(base_url('auth/logout.php')) ?>" class="nav-link text-danger mt-2 btn-logout-confirm">
            <i class="bi bi-box-arrow-right"></i><span>Logout</span>
        </a>
    </div>
</aside>
