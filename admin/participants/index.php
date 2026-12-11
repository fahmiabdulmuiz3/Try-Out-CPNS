<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

// Handle POST Actions: Toggle Active, Edit, Delete, Create
if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);

    if ($action === 'toggle_status' && $uid > 0) {
        $stmt = $pdo->prepare("SELECT id, is_active, full_name FROM users WHERE id = ? AND role = 'peserta'");
        $stmt->execute([$uid]);
        $target = $stmt->fetch();
        if ($target) {
            $newState = (int)$target['is_active'] === 1 ? 0 : 1;
            $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?")->execute([$newState, $uid]);
            log_activity((int)$admin['id'], 'toggle_participant', 'users', $uid, ($newState ? 'Mengaktifkan' : 'Menonaktifkan') . ' akun ' . $target['full_name']);
            set_flash('success', 'Status akun peserta berhasil diperbarui.');
        }
        redirect(base_url('admin/participants/index.php'));
    }

    if ($action === 'edit_participant' && $uid > 0) {
        $fullName = clean_input($_POST['full_name'] ?? '');
        $email = strtolower(clean_input($_POST['email'] ?? ''));
        $phone = clean_input($_POST['phone'] ?? '');
        $province = clean_input($_POST['province'] ?? '');
        $targetForm = clean_input($_POST['target_formation'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('danger', 'Nama lengkap dan format email harus valid.');
            redirect(base_url('admin/participants/index.php'));
        }
        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $dup->execute([$email, $uid]);
        if ($dup->fetch()) {
            set_flash('danger', 'Email sudah digunakan oleh pengguna lain.');
            redirect(base_url('admin/participants/index.php'));
        }

        $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ? AND role = 'peserta'")->execute([$fullName, $email, $uid]);
        if ($newPass !== '' && strlen($newPass) >= 8) {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($newPass, PASSWORD_BCRYPT), $uid]);
        }
        $pdo->prepare("INSERT INTO participant_profiles (user_id, phone, province, target_formation) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE phone = VALUES(phone), province = VALUES(province), target_formation = VALUES(target_formation)")
            ->execute([$uid, $phone ?: null, $province ?: null, $targetForm ?: null]);

        log_activity((int)$admin['id'], 'edit_participant', 'users', $uid, 'Memperbarui data peserta ' . $fullName);
        set_flash('success', 'Data peserta berhasil diperbarui.');
        redirect(base_url('admin/participants/index.php'));
    }

    if ($action === 'delete_participant' && $uid > 0) {
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'peserta'")->execute([$uid]);
        log_activity((int)$admin['id'], 'delete_participant', 'users', $uid, 'Menghapus akun peserta ID #' . $uid);
        set_flash('success', 'Akun peserta berhasil dihapus.');
        redirect(base_url('admin/participants/index.php'));
    }
}

$search = clean_input($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$viewHistoryId = (int)($_GET['history'] ?? 0);

$where = ["u.role = 'peserta'"];
$params = [];
if ($search !== '') {
    $where[] = "(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($statusFilter === '1' || $statusFilter === '0') {
    $where[] = "u.is_active = ?";
    $params[] = (int)$statusFilter;
}

$sql = "SELECT u.*, p.phone, p.province, p.target_formation,
               COUNT(r.id) AS total_exams,
               COALESCE(ROUND(AVG(r.total_score), 1), 0) AS avg_score,
               COALESCE(MAX(r.total_score), 0) AS max_score
        FROM users u
        LEFT JOIN participant_profiles p ON p.user_id = u.id
        LEFT JOIN exam_results r ON r.user_id = u.id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY u.id
        ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$participants = $stmt->fetchAll();

$historyData = null;
$historyUser = null;
if ($viewHistoryId > 0) {
    $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'peserta'");
    $uStmt->execute([$viewHistoryId]);
    $historyUser = $uStmt->fetch();
    if ($historyUser) {
        $hStmt = $pdo->prepare("
            SELECT r.*, pkg.title AS package_title
            FROM exam_results r
            JOIN tryout_packages pkg ON pkg.id = r.package_id
            WHERE r.user_id = ?
            ORDER BY r.created_at DESC
        ");
        $hStmt->execute([$viewHistoryId]);
        $historyData = $hStmt->fetchAll();
    }
}

$pageTitle = 'Data Peserta';
$pageSubtitle = 'Kelola akun peserta, status aktif, serta riwayat nilai ujian';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<?php if ($historyUser): ?>
<div class="card-modern p-4 mb-4 border-start border-4 border-primary">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h6 class="fw-bold text-navy mb-0">Riwayat Ujian: <?= e($historyUser['full_name']) ?></h6>
            <small class="text-muted"><?= e($historyUser['email']) ?> (@<?= e($historyUser['username']) ?>)</small>
        </div>
        <a href="<?= e(base_url('admin/participants/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Tutup Riwayat</a>
    </div>
    <?php if (empty($historyData)): ?>
        <p class="text-muted small mb-0">Peserta ini belum menyelesaikan simulasi try out.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-modern table-sm mb-0 small">
                <thead><tr><th>Tanggal</th><th>Paket</th><th>TWK</th><th>TIU</th><th>TKP</th><th>Total</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($historyData as $h): ?>
                        <tr>
                            <td><?= e(format_tanggal_id($h['created_at'], true)) ?></td>
                            <td><?= e($h['package_title']) ?></td>
                            <td><?= (int)$h['twk_score'] ?></td>
                            <td><?= (int)$h['tiu_score'] ?></td>
                            <td><?= (int)$h['tkp_score'] ?></td>
                            <td class="fw-bold"><?= (int)$h['total_score'] ?></td>
                            <td><span class="badge <?= (int)$h['is_passed'] === 1 ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= (int)$h['is_passed'] === 1 ? 'Memenuhi PG' : 'Belum Memenuhi' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card-modern p-4">
    <form method="GET" class="row g-2 mb-4 align-items-center">
        <div class="col-md-5">
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Cari nama, username, atau email...">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">Semua Status</option>
                <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?= e(base_url('admin/participants/index.php')) ?>" class="btn btn-light border btn-sm">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-modern table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Peserta</th>
                    <th>Kontak &amp; Formasi</th>
                    <th>Try Out</th>
                    <th>Rata-Rata / Tertinggi</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($participants)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data peserta ditemukan.</td></tr>
                <?php endif; ?>
                <?php foreach ($participants as $p): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold text-navy"><?= e($p['full_name']) ?></div>
                            <div class="text-muted">@<?= e($p['username']) ?> • <?= e($p['email']) ?></div>
                        </td>
                        <td>
                            <div><?= e($p['phone'] ?: '-') ?> <?= $p['province'] ? '(' . e($p['province']) . ')' : '' ?></div>
                            <small class="text-muted"><?= e($p['target_formation'] ?: 'Formasi belum diisi') ?></small>
                        </td>
                        <td><span class="badge badge-soft-primary"><?= (int)$p['total_exams'] ?>x selesai</span></td>
                        <td><strong><?= $p['avg_score'] ?></strong> / <span class="text-success fw-semibold"><?= (int)$p['max_score'] ?></span></td>
                        <td>
                            <span class="badge <?= (int)$p['is_active'] === 1 ? 'badge-soft-success' : 'badge-soft-danger' ?>">
                                <?= (int)$p['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="?history=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-info" title="Riwayat Nilai"><i class="bi bi-clock-history"></i></a>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-user"
                                        data-bs-toggle="modal" data-bs-target="#editUserModal"
                                        data-id="<?= (int)$p['id'] ?>"
                                        data-name="<?= e($p['full_name']) ?>"
                                        data-email="<?= e($p['email']) ?>"
                                        data-phone="<?= e($p['phone'] ?? '') ?>"
                                        data-province="<?= e($p['province'] ?? '') ?>"
                                        data-formation="<?= e($p['target_formation'] ?? '') ?>"
                                        title="Edit Peserta"><i class="bi bi-pencil"></i></button>
                                <form method="POST" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="user_id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="<?= (int)$p['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                        <i class="bi bi-<?= (int)$p['is_active'] === 1 ? 'pause-circle' : 'play-circle' ?>"></i>
                                    </button>
                                </form>
                                <form method="POST" class="d-inline form-confirm-delete" data-confirm-message="Hapus permanen akun <?= e($p['full_name']) ?> beserta seluruh riwayat ujiannya?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_participant">
                                    <input type="hidden" name="user_id" value="<?= (int)$p['id'] ?>">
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

<!-- Modal Edit Peserta -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content rounded-4 border-0 shadow">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_participant">
            <input type="hidden" name="user_id" id="editUserId">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold text-navy">Edit Data Peserta</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label small fw-semibold">Nama Lengkap</label><input type="text" name="full_name" id="editFullName" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" id="editEmail" class="form-control" required></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label small fw-semibold">No. HP</label><input type="text" name="phone" id="editPhone" class="form-control"></div>
                    <div class="col-6"><label class="form-label small fw-semibold">Provinsi</label><input type="text" name="province" id="editProvince" class="form-control"></div>
                </div>
                <div class="mb-3"><label class="form-label small fw-semibold">Target Formasi</label><input type="text" name="target_formation" id="editFormation" class="form-control"></div>
                <div class="mb-0"><label class="form-label small fw-semibold">Reset Password Baru (opsional, min. 8 karakter)</label><input type="password" name="new_password" class="form-control" minlength="8" placeholder="Kosongkan jika tidak diubah"></div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
<script>
document.querySelectorAll('.btn-edit-user').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('editUserId').value = btn.dataset.id;
        document.getElementById('editFullName').value = btn.dataset.name;
        document.getElementById('editEmail').value = btn.dataset.email;
        document.getElementById('editPhone').value = btn.dataset.phone;
        document.getElementById('editProvince').value = btn.dataset.province;
        document.getElementById('editFormation').value = btn.dataset.formation;
    });
});
</script>
