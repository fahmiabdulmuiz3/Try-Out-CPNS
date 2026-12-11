<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

$pkgFilter = (int)($_GET['package_id'] ?? 0);
$statusFilter = $_GET['status'] ?? '';
$search = clean_input($_GET['q'] ?? '');

$where = ['1=1'];
$params = [];
if ($pkgFilter > 0) {
    $where[] = 'r.package_id = ?';
    $params[] = $pkgFilter;
}
if ($statusFilter === '1' || $statusFilter === '0') {
    $where[] = 'r.is_passed = ?';
    $params[] = (int)$statusFilter;
}
if ($search !== '') {
    $where[] = '(u.full_name LIKE ? OR u.username LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$stmt = $pdo->prepare("
    SELECT r.*, u.full_name, u.username, p.title AS package_title
    FROM exam_results r
    JOIN users u ON u.id = r.user_id
    JOIN tryout_packages p ON p.id = r.package_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY r.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$results = $stmt->fetchAll();
$packages = $pdo->query('SELECT id, title FROM tryout_packages ORDER BY id ASC')->fetchAll();

$pageTitle = 'Hasil Ujian Peserta';
$pageSubtitle = 'Rekapitulasi nilai TWK, TIU, TKP, dan status passing grade';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="card-modern p-4">
    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-4"><input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Cari nama atau username..."></div>
        <div class="col-md-4">
            <select name="package_id" class="form-select form-select-sm">
                <option value="0">Semua Paket Try Out</option>
                <?php foreach ($packages as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= $pkgFilter === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select form-select-sm">
                <option value="">Semua Status</option>
                <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>>Memenuhi PG</option>
                <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>>Belum Memenuhi</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm w-100">Filter</button>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-modern table-hover small mb-0">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Peserta</th>
                    <th>Paket</th>
                    <th>TWK</th>
                    <th>TIU</th>
                    <th>TKP</th>
                    <th>Total</th>
                    <th>Status PG</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada data hasil ujian.</td></tr>
                <?php endif; ?>
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td><?= e(format_tanggal_id($r['created_at'], true)) ?></td>
                        <td><div class="fw-semibold text-navy"><?= e($r['full_name']) ?></div><small class="text-muted">@<?= e($r['username']) ?></small></td>
                        <td><?= e($r['package_title']) ?></td>
                        <td><span class="<?= (int)$r['twk_passed'] ? 'text-success fw-semibold' : 'text-danger fw-semibold' ?>"><?= (int)$r['twk_score'] ?></span></td>
                        <td><span class="<?= (int)$r['tiu_passed'] ? 'text-success fw-semibold' : 'text-danger fw-semibold' ?>"><?= (int)$r['tiu_score'] ?></span></td>
                        <td><span class="<?= (int)$r['tkp_passed'] ? 'text-success fw-semibold' : 'text-danger fw-semibold' ?>"><?= (int)$r['tkp_score'] ?></span></td>
                        <td class="fw-bold text-navy"><?= (int)$r['total_score'] ?></td>
                        <td><span class="badge <?= (int)$r['is_passed'] ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= (int)$r['is_passed'] ? 'Memenuhi PG' : 'Belum Memenuhi' ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
