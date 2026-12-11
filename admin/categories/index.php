<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_subcategory') {
        $catId = (int)($_POST['category_id'] ?? 0);
        $name = clean_input($_POST['name'] ?? '');
        $desc = clean_input($_POST['description'] ?? '');
        if ($catId > 0 && $name !== '') {
            $slug = slugify($name);
            $stmt = $pdo->prepare('INSERT INTO subcategories (category_id, name, slug, description, is_active) VALUES (?, ?, ?, ?, 1)');
            $stmt->execute([$catId, $name, $slug . '-' . substr(uniqid(), -3), $desc ?: null]);
            set_flash('success', 'Subkategori materi berhasil ditambahkan.');
        } else {
            set_flash('danger', 'Kategori dan nama subkategori wajib diisi.');
        }
        redirect(base_url('admin/categories/index.php'));
    }
    if ($action === 'delete_subcategory') {
        $sid = (int)($_POST['subcategory_id'] ?? 0);
        if ($sid > 0) {
            $pdo->prepare('DELETE FROM subcategories WHERE id = ?')->execute([$sid]);
            set_flash('success', 'Subkategori berhasil dihapus.');
        }
        redirect(base_url('admin/categories/index.php'));
    }
}

$categories = $pdo->query("
    SELECT c.*, (SELECT COUNT(*) FROM questions q WHERE q.category_id = c.id) AS total_q
    FROM categories c ORDER BY c.sort_order ASC
")->fetchAll();

$subcategories = $pdo->query("
    SELECT s.*, c.code AS cat_code, (SELECT COUNT(*) FROM questions q WHERE q.subcategory_id = s.id) AS total_q
    FROM subcategories s JOIN categories c ON c.id = s.category_id
    ORDER BY c.sort_order ASC, s.name ASC
")->fetchAll();

$pageTitle = 'Kategori & Subkategori Soal';
$pageSubtitle = 'Pengelompokan materi TWK, TIU, dan TKP';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="row g-3 mb-4">
    <?php foreach ($categories as $cat): ?>
        <div class="col-md-4">
            <div class="card-modern p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge badge-soft-primary fs-6"><?= e($cat['code']) ?></span>
                    <span class="fw-bold text-navy"><?= (int)$cat['total_q'] ?> Soal</span>
                </div>
                <h6 class="fw-bold text-navy"><?= e($cat['name']) ?></h6>
                <p class="small text-muted mb-0"><?= e($cat['description']) ?></p>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card-modern p-4">
            <h6 class="fw-bold text-navy mb-3">Tambah Subkategori Materi</h6>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_subcategory">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Kategori Utama</label>
                    <select name="category_id" class="form-select" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>"><?= e($cat['code']) ?> — <?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nama Subkategori</label>
                    <input type="text" name="name" class="form-control" placeholder="Contoh: Penalaran Analitis" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Deskripsi (Opsional)</label>
                    <textarea name="description" class="form-control" rows="2"></textarea>
                </div>
                <button type="submit" class="btn btn-primary w-100">Tambah Subkategori</button>
            </form>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card-modern p-4">
            <h6 class="fw-bold text-navy mb-3">Daftar Subkategori Materi (<?= count($subcategories) ?>)</h6>
            <div class="table-responsive" style="max-height: 520px; overflow-y: auto;">
                <table class="table table-modern table-hover table-sm mb-0 small">
                    <thead><tr><th>Kategori</th><th>Subkategori</th><th>Jumlah Soal</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($subcategories as $sc): ?>
                            <tr>
                                <td><span class="badge badge-soft-primary"><?= e($sc['cat_code']) ?></span></td>
                                <td class="fw-medium"><?= e($sc['name']) ?></td>
                                <td><?= (int)$sc['total_q'] ?> soal</td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline form-confirm-delete" data-confirm-message="Hapus subkategori <?= e($sc['name']) ?>? Soal terkait tidak akan terhapus.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_subcategory">
                                        <input type="hidden" name="subcategory_id" value="<?= (int)$sc['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
