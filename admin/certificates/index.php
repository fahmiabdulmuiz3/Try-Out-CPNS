<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

$certs = $pdo->query("
    SELECT c.*, u.full_name, p.title AS package_title, r.total_score, r.is_passed
    FROM certificates c
    JOIN users u ON u.id = c.user_id
    JOIN tryout_packages p ON p.id = c.package_id
    JOIN exam_results r ON r.id = c.result_id
    ORDER BY c.issued_at DESC LIMIT 100
")->fetchAll();

$pageTitle = 'Sertifikat Peserta';
$pageSubtitle = 'Daftar sertifikat simulasi digital yang telah diterbitkan';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="card-modern p-4">
    <div class="table-responsive">
        <table class="table table-modern table-hover small mb-0">
            <thead><tr><th>Nomor Sertifikat</th><th>Peserta</th><th>Paket Try Out</th><th>Total Nilai</th><th>Tanggal Terbit</th><th class="text-end">Verifikasi</th></tr></thead>
            <tbody>
                <?php if (empty($certs)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada sertifikat diterbitkan.</td></tr>
                <?php endif; ?>
                <?php foreach ($certs as $c): ?>
                    <tr>
                        <td class="fw-semibold text-navy"><?= e($c['certificate_number']) ?></td>
                        <td><?= e($c['full_name']) ?></td>
                        <td><?= e($c['package_title']) ?></td>
                        <td><strong><?= (int)$c['total_score'] ?></strong> <span class="badge <?= (int)$c['is_passed'] ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= (int)$c['is_passed'] ? 'PG' : 'Belum PG' ?></span></td>
                        <td><?= e(format_tanggal_id($c['issued_at'], true)) ?></td>
                        <td class="text-end">
                            <a href="<?= e(base_url('verify.php?code=' . urlencode($c['verification_hash']))) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-qr-code me-1"></i>Verifikasi</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
