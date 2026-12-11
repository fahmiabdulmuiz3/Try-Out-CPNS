<?php
$user = current_user();
$flash = get_flash();
$initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $user['full_name'] ?? 'U'), 0, 2) ?: 'U');
?>
<header class="app-topbar">
    <div class="d-flex align-items-center gap-3">
        <button class="btn btn-light btn-sm d-lg-none border" id="sidebarToggleBtn" type="button" aria-label="Buka Menu">
            <i class="bi bi-list fs-5"></i>
        </button>
        <div>
            <h5 class="mb-0 fw-bold text-navy"><?= e($pageTitle ?? 'Dashboard') ?></h5>
            <?php if (!empty($pageSubtitle)): ?>
                <small class="text-muted"><?= e($pageSubtitle) ?></small>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex align-items-center gap-3">
        <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-secondary btn-sm d-none d-sm-inline-flex align-items-center gap-1" title="Lihat Beranda">
            <i class="bi bi-house"></i> <span>Beranda</span>
        </a>
        <div class="dropdown">
            <button class="btn btn-light border rounded-pill d-flex align-items-center gap-2 py-1 px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="badge rounded-pill bg-primary" style="width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;"><?= e($initials) ?></span>
                <span class="d-none d-md-inline fw-medium small text-dark"><?= e($user['full_name'] ?? 'Pengguna') ?></span>
                <i class="bi bi-chevron-down small text-muted"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 mt-2">
                <li class="px-3 py-2 border-bottom">
                    <div class="fw-semibold small"><?= e($user['full_name'] ?? '') ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($user['email'] ?? '') ?> (<?= strtoupper(e($user['role'] ?? '')) ?>)</div>
                </li>
                <?php if (($user['role'] ?? '') === 'peserta'): ?>
                    <li><a class="dropdown-item py-2 small" href="<?= e(base_url('peserta/profile.php')) ?>"><i class="bi bi-person me-2"></i>Profil Saya</a></li>
                <?php else: ?>
                    <li><a class="dropdown-item py-2 small" href="<?= e(base_url('admin/settings/index.php')) ?>"><i class="bi bi-gear me-2"></i>Pengaturan</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li><a class="dropdown-item py-2 small text-danger btn-logout-confirm" href="<?= e(base_url('auth/logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
            </ul>
        </div>
    </div>
</header>
<main class="app-content">
<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show rounded-3 border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-info-circle me-2"></i><?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php endif; ?>
