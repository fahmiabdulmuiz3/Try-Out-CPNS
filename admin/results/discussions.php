<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'update_release') {
        $pkgId = (int)($_POST['package_id'] ?? 0);
        $mode = $_POST['discussion_release_mode'] ?? 'immediate';
        $pub = !empty($_POST['is_discussion_published']) ? 1 : 0;
        $pdo->prepare('UPDATE tryout_packages SET discussion_release_mode = ?, is_discussion_published = ? WHERE id = ?')->execute([$mode, $pub, $pkgId]);
        set_flash('success', 'Pengaturan rilis pembahasan paket berhasil diperbarui.');
        redirect(base_url('admin/results/discussions.php'));
    }
}

$packages = $pdo->query('SELECT id, title, discussion_release_mode, is_discussion_published, end_date FROM tryout_packages ORDER BY id ASC')->fetchAll();
$recentDiscussions = $pdo->query('
    SELECT q.id, c.code AS cat_code, q.question_text, d.discussion_text, d.legal_reference
    FROM questions q
    JOIN categories c ON c.id = q.category_id
    LEFT JOIN question_discussions d ON d.question_id = q.id
    ORDER BY q.id DESC LIMIT 20
')->fetchAll();

$pageTitle = 'Manajemen Pembahasan Soal';
$pageSubtitle = 'Atur waktu pembukaan pembahasan per paket & tinjau kelengkapan pembahasan';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="card-modern p-4 mb-4">
    <h6 class="fw-bold text-navy mb-3">Kontrol Waktu Rilis Pembahasan Paket Try Out</h6>
    <div class="table-responsive">
        <table class="table table-modern table-sm small mb-0">
            <thead><tr><th>Paket Try Out</th><th>Mode Pembukaan Pembahasan</th><th>Status Publikasi</th><th class="text-end">Simpan</th></tr></thead>
            <tbody>
                <?php foreach ($packages as $p): ?>
                    <tr>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_release">
                            <input type="hidden" name="package_id" value="<?= (int)$p['id'] ?>">
                            <td class="fw-semibold text-navy"><?= e($p['title']) ?></td>
                            <td>
                                <select name="discussion_release_mode" class="form-select form-select-sm">
                                    <option value="immediate" <?= $p['discussion_release_mode'] === 'immediate' ? 'selected' : '' ?>>Langsung setelah ujian</option>
                                    <option value="after_package_end" <?= $p['discussion_release_mode'] === 'after_package_end' ? 'selected' : '' ?>>Setelah paket berakhir</option>
                                    <option value="manual" <?= $p['discussion_release_mode'] === 'manual' ? 'selected' : '' ?>>Setelah admin mempublikasikan</option>
                                </select>
                            </td>
                            <td>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_discussion_published" value="1" <?= (int)$p['is_discussion_published'] === 1 ? 'checked' : '' ?>>
                                    <label class="form-check-label">Dipublikasikan</label>
                                </div>
                            </td>
                            <td class="text-end"><button type="submit" class="btn btn-sm btn-primary">Simpan</button></td>
                        </form>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card-modern p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-navy mb-0">Daftar Pembahasan Soal Terbaru</h6>
        <a href="<?= e(base_url('admin/questions/index.php')) ?>" class="btn btn-sm btn-outline-primary">Edit di Bank Soal</a>
    </div>
    <div class="table-responsive">
        <table class="table table-modern table-sm small mb-0">
            <thead><tr><th>ID</th><th>Kategori</th><th>Soal</th><th>Pembahasan</th><th>Referensi</th></tr></thead>
            <tbody>
                <?php foreach ($recentDiscussions as $d): ?>
                    <tr>
                        <td>#<?= (int)$d['id'] ?></td>
                        <td><span class="badge badge-soft-primary"><?= e($d['cat_code']) ?></span></td>
                        <td><?= e(mb_strimwidth($d['question_text'], 0, 75, '...')) ?></td>
                        <td><?= e(mb_strimwidth($d['discussion_text'] ?? '-', 0, 110, '...')) ?></td>
                        <td><small class="text-muted"><?= e($d['legal_reference'] ?: '-') ?></small></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
