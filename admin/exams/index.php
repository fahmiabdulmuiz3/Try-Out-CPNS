<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'update_passing_grade') {
        $twkMin = (float)($_POST['twk_min'] ?? 60);
        $tiuMin = (float)($_POST['tiu_min'] ?? 70);
        $tkpMin = (float)($_POST['tkp_min'] ?? 90);
        $totalMin = $twkMin + $tiuMin + $tkpMin;

        $upd = $pdo->prepare('UPDATE passing_grade_settings SET min_score = ?, updated_by = ? WHERE category_code = ?');
        $upd->execute([$twkMin, (int)$admin['id'], 'TWK']);
        $upd->execute([$tiuMin, (int)$admin['id'], 'TIU']);
        $upd->execute([$tkpMin, (int)$admin['id'], 'TKP']);
        $upd->execute([$totalMin, (int)$admin['id'], 'TOTAL']);

        log_activity((int)$admin['id'], 'update_passing_grade', 'passing_grade_settings', 1, "Memperbarui PG: TWK $twkMin, TIU $tiuMin, TKP $tkpMin");
        set_flash('success', 'Pengaturan passing grade utama berhasil disimpan.');
        redirect(base_url('admin/exams/index.php'));
    }

    if ($action === 'force_finish') {
        $sessId = (int)($_POST['session_id'] ?? 0);
        if ($sessId > 0) {
            finalize_exam_session($pdo, $sessId, true);
            set_flash('success', 'Sesi ujian #' . $sessId . ' berhasil diselesaikan dan dinilai.');
        }
        redirect(base_url('admin/exams/index.php'));
    }
}

$pg = get_passing_grade_config($pdo);
$sessions = $pdo->query("
    SELECT s.*, u.full_name, u.username, p.title AS package_title
    FROM exam_sessions s
    JOIN users u ON u.id = s.user_id
    JOIN tryout_packages p ON p.id = s.package_id
    ORDER BY s.created_at DESC LIMIT 30
")->fetchAll();

$pageTitle = 'Pengaturan Ujian & Monitoring Sesi';
$pageSubtitle = 'Konfigurasi ambang batas passing grade dan pantau sesi CAT peserta';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-sliders text-primary me-2"></i>Pengaturan Passing Grade Utama</h6>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_passing_grade">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Minimum Nilai TWK <span class="text-muted fw-normal">(40% dari 150 = 60)</span></label>
                    <input type="number" step="0.5" name="twk_min" id="pgTwkInput" class="form-control" value="<?= (float)$pg['TWK']['min_score'] ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Minimum Nilai TIU <span class="text-muted fw-normal">(40% dari 175 = 70)</span></label>
                    <input type="number" step="0.5" name="tiu_min" id="pgTiuInput" class="form-control" value="<?= (float)$pg['TIU']['min_score'] ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Minimum Nilai TKP <span class="text-muted fw-normal">(40% dari 225 = 90)</span></label>
                    <input type="number" step="0.5" name="tkp_min" id="pgTkpInput" class="form-control" value="<?= (float)$pg['TKP']['min_score'] ?>" required>
                </div>
                <div class="alert alert-light border small mb-3">
                    Total Akumulasi Minimum: <strong><?= number_format($pg['TWK']['min_score'] + $pg['TIU']['min_score'] + $pg['TKP']['min_score'], 0) ?></strong> dari 550 (<strong><?= number_format((($pg['TWK']['min_score'] + $pg['TIU']['min_score'] + $pg['TKP']['min_score']) / 550) * 100, 1) ?>%</strong>). Peserta wajib memenuhi ketiga kategori secara terpisah.
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('pgTwkInput').value=60;document.getElementById('pgTiuInput').value=70;document.getElementById('pgTkpInput').value=90;">Set 40%</button>
                    <button type="submit" class="btn btn-primary flex-grow-1">Simpan Passing Grade</button>
                </div>
            </form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-laptop text-primary me-2"></i>Monitoring Sesi Ujian CAT Terbaru</h6>
            <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                <table class="table table-modern table-sm small mb-0">
                    <thead><tr><th>Peserta</th><th>Paket</th><th>Mulai</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($sessions as $s): ?>
                            <tr>
                                <td><div class="fw-semibold"><?= e($s['full_name']) ?></div><small class="text-muted">@<?= e($s['username']) ?></small></td>
                                <td><?= e(mb_strimwidth($s['package_title'], 0, 32, '...')) ?></td>
                                <td><?= e(date('d/m H:i', strtotime($s['started_at']))) ?></td>
                                <td>
                                    <span class="badge <?= $s['status'] === 'completed' ? 'badge-soft-success' : ($s['status'] === 'in_progress' ? 'badge-soft-warning' : 'badge-soft-secondary') ?>">
                                        <?= e($s['status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($s['status'] === 'in_progress'): ?>
                                        <form method="POST" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="force_finish">
                                            <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Selesaikan</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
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
