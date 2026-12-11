<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

$stmt = $pdo->prepare("
    SELECT r.*, p.title AS package_title, c.id AS certificate_id
    FROM exam_results r
    JOIN tryout_packages p ON p.id = r.package_id
    LEFT JOIN certificates c ON c.result_id = r.id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
");
$stmt->execute([$uid]);
$results = $stmt->fetchAll();

$pageTitle = 'Riwayat Ujian';
$pageSubtitle = 'Daftar seluruh simulasi try out yang telah Anda selesaikan';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="card-modern p-4">
    <div class="table-responsive">
        <table class="table table-modern table-hover small mb-0">
            <thead>
                <tr><th>Tanggal</th><th>Paket Try Out</th><th>TWK</th><th>TIU</th><th>TKP</th><th>Total</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Anda belum menyelesaikan simulasi try out.</td></tr>
                <?php endif; ?>
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td><?= e(format_tanggal_id($r['created_at'], true)) ?></td>
                        <td class="fw-semibold text-navy"><?= e($r['package_title']) ?></td>
                        <td><?= (int)$r['twk_score'] ?></td>
                        <td><?= (int)$r['tiu_score'] ?></td>
                        <td><?= (int)$r['tkp_score'] ?></td>
                        <td class="fw-bold text-primary"><?= (int)$r['total_score'] ?></td>
                        <td><span class="badge <?= (int)$r['is_passed'] ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= (int)$r['is_passed'] ? 'Memenuhi PG' : 'Belum Memenuhi' ?></span></td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="<?= e(base_url('peserta/result.php?id=' . (int)$r['id'])) ?>" class="btn btn-sm btn-outline-primary">Hasil</a>
                                <a href="<?= e(base_url('peserta/discussion.php?result_id=' . (int)$r['id'])) ?>" class="btn btn-sm btn-outline-info">Pembahasan</a>
                                <?php if (!empty($r['certificate_id'])): ?>
                                    <a href="<?= e(base_url('peserta/certificate.php?download=' . (int)$r['certificate_id'])) ?>" class="btn btn-sm btn-outline-success" title="Unduh PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
