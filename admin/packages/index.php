<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $pkgId = (int)($_POST['package_id'] ?? 0);

    if ($action === 'toggle_active' && $pkgId > 0) {
        $pdo->prepare('UPDATE tryout_packages SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$pkgId]);
        set_flash('success', 'Status paket try out berhasil diubah.');
        redirect(base_url('admin/packages/index.php'));
    }

    if ($action === 'toggle_discussion' && $pkgId > 0) {
        $pdo->prepare('UPDATE tryout_packages SET is_discussion_published = IF(is_discussion_published = 1, 0, 1) WHERE id = ?')->execute([$pkgId]);
        set_flash('success', 'Status publikasi pembahasan berhasil diperbarui.');
        redirect(base_url('admin/packages/index.php'));
    }

    if ($action === 'delete' && $pkgId > 0) {
        $pdo->prepare('DELETE FROM tryout_packages WHERE id = ?')->execute([$pkgId]);
        log_activity((int)$admin['id'], 'delete_package', 'tryout_packages', $pkgId, 'Menghapus paket try out ID #' . $pkgId);
        set_flash('success', 'Paket try out berhasil dihapus.');
        redirect(base_url('admin/packages/index.php'));
    }
}

$packages = $pdo->query("
    SELECT p.*,
           (SELECT COUNT(*) FROM tryout_package_questions pq WHERE pq.package_id = p.id) AS assigned_count,
           (SELECT COUNT(DISTINCT r.user_id) FROM exam_results r WHERE r.package_id = p.id) AS participant_count,
           (SELECT COUNT(*) FROM exam_results r WHERE r.package_id = p.id) AS attempt_count
    FROM tryout_packages p
    ORDER BY p.id DESC
")->fetchAll();

$pageTitle = 'Paket Try Out';
$pageSubtitle = 'Kelola paket simulasi CAT, komposisi soal, durasi, dan passing grade';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div class="small text-muted">Total <strong><?= count($packages) ?></strong> paket try out terdaftar</div>
    <a href="<?= e(base_url('admin/packages/form.php')) ?>" class="btn btn-primary btn-sm px-3">
        <i class="bi bi-plus-lg me-1"></i> Buat Paket Try Out Baru
    </a>
</div>

<div class="card-modern p-4">
    <div class="table-responsive">
        <table class="table table-modern table-hover small mb-0">
            <thead>
                <tr>
                    <th>Paket Try Out</th>
                    <th>Komposisi &amp; Durasi</th>
                    <th>Passing Grade</th>
                    <th>Peserta</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($packages as $pkg): ?>
                    <tr>
                        <td>
                            <div class="fw-bold text-navy"><?= e($pkg['title']) ?></div>
                            <div class="d-flex gap-1 mt-1">
                                <span class="badge badge-soft-primary"><?= e($pkg['package_type']) ?></span>
                                <span class="badge bg-light text-dark border"><?= e($pkg['difficulty']) ?></span>
                            </div>
                        </td>
                        <td>
                            <div><strong><?= (int)$pkg['total_questions'] ?> soal</strong> (<?= (int)$pkg['duration_minutes'] ?> menit)</div>
                            <small class="text-muted">TWK: <?= (int)$pkg['twk_count'] ?> | TIU: <?= (int)$pkg['tiu_count'] ?> | TKP: <?= (int)$pkg['tkp_count'] ?></small>
                            <div class="text-primary" style="font-size:0.75rem;">Terhubung di DB: <?= (int)$pkg['assigned_count'] ?> soal</div>
                        </td>
                        <td>
                            <small>TWK ≥ <?= (int)$pkg['passing_twk'] ?> | TIU ≥ <?= (int)$pkg['passing_tiu'] ?> | TKP ≥ <?= (int)$pkg['passing_tkp'] ?></small>
                            <div class="text-muted" style="font-size:0.74rem;">Pembahasan: <?= e($pkg['discussion_release_mode']) ?></div>
                        </td>
                        <td>
                            <span class="badge badge-soft-primary"><?= (int)$pkg['participant_count'] ?> peserta</span>
                            <div class="text-muted" style="font-size:0.74rem;"><?= (int)$pkg['attempt_count'] ?>x pengerjaan</div>
                        </td>
                        <td>
                            <span class="badge <?= (int)$pkg['is_active'] === 1 ? 'badge-soft-success' : 'badge-soft-secondary' ?>">
                                <?= (int)$pkg['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="<?= e(base_url('admin/packages/form.php?id=' . (int)$pkg['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit Paket &amp; Soal"><i class="bi bi-pencil"></i></a>
                                <form method="POST" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="package_id" value="<?= (int)$pkg['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Aktif/Nonaktifkan"><i class="bi bi-power"></i></button>
                                </form>
                                <form method="POST" class="d-inline form-confirm-delete" data-confirm-message="Hapus paket <?= e($pkg['title']) ?> beserta riwayat ujiannya?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="package_id" value="<?= (int)$pkg['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
