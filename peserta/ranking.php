<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

$packages = $pdo->query('SELECT id, title FROM tryout_packages WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$pkgId = (int)($_GET['package_id'] ?? ($packages[0]['id'] ?? 1));
$period = $_GET['period'] ?? 'all';
$search = clean_input($_GET['q'] ?? '');

$settings = get_website_settings();
$tieMode = $settings['tie_breaker_mode'] ?? 'tkp_tiu_twk_time';
$orderBy = match ($tieMode) {
    'time_only' => 'r.is_passed DESC, r.total_score DESC, r.duration_seconds ASC, r.created_at ASC',
    default => 'r.is_passed DESC, r.total_score DESC, r.tkp_score DESC, r.tiu_score DESC, r.twk_score DESC, r.duration_seconds ASC',
};

$where = ['r.package_id = ?'];
$params = [$pkgId];
if ($period === '7d') $where[] = 'r.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
elseif ($period === '30d') $where[] = 'r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
if ($search !== '') {
    $where[] = '(u.full_name LIKE ? OR u.username LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$stmt = $pdo->prepare("
    SELECT r.*, u.full_name, u.username
    FROM exam_results r
    JOIN users u ON u.id = r.user_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY $orderBy
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = 'Ranking Peserta';
$pageSubtitle = 'Peringkat resmi per paket try out (perbandingan setara pada paket yang sama)';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="card-modern p-4">
    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-5">
            <select name="package_id" class="form-select form-select-sm">
                <?php foreach ($packages as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= $pkgId === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <select name="period" class="form-select form-select-sm">
                <option value="all" <?= $period === 'all' ? 'selected' : '' ?>>Semua Periode</option>
                <option value="7d" <?= $period === '7d' ? 'selected' : '' ?>>7 Hari Terakhir</option>
                <option value="30d" <?= $period === '30d' ? 'selected' : '' ?>>30 Hari Terakhir</option>
            </select>
        </div>
        <div class="col-md-3"><input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Cari nama peserta..."></div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100">Filter</button></div>
    </form>

    <div class="table-responsive">
        <table class="table table-modern table-hover small mb-0">
            <thead>
                <tr><th>Peringkat</th><th>Nama Peserta</th><th>TWK</th><th>TIU</th><th>TKP</th><th>Total Nilai</th><th>Status Passing Grade</th></tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada peserta pada paket try out ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $idx => $r):
                    $isMe = (int)$r['user_id'] === $uid;
                ?>
                    <tr class="<?= $isMe ? 'table-primary' : '' ?>">
                        <td><span class="badge <?= $idx < 3 ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">#<?= $idx + 1 ?></span></td>
                        <td>
                            <div class="fw-semibold text-navy"><?= e($r['full_name']) ?> <?= $isMe ? '<span class="badge bg-primary ms-1">Anda</span>' : '' ?></div>
                            <small class="text-muted">Durasi: <?= e(format_duration((int)$r['duration_seconds'])) ?></small>
                        </td>
                        <td><?= (int)$r['twk_score'] ?></td>
                        <td><?= (int)$r['tiu_score'] ?></td>
                        <td><?= (int)$r['tkp_score'] ?></td>
                        <td class="fw-bold text-primary"><?= (int)$r['total_score'] ?></td>
                        <td><span class="badge <?= (int)$r['is_passed'] ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= (int)$r['is_passed'] ? 'Memenuhi PG' : 'Belum Memenuhi' ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
