<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $qid = (int)($_POST['question_id'] ?? 0);
    if ($action === 'delete' && $qid > 0) {
        $pdo->prepare('DELETE FROM questions WHERE id = ?')->execute([$qid]);
        log_activity((int)$admin['id'], 'delete_question', 'questions', $qid, 'Menghapus soal ID #' . $qid);
        set_flash('success', 'Soal berhasil dihapus.');
        redirect(base_url('admin/questions/index.php'));
    }
    if ($action === 'toggle' && $qid > 0) {
        $pdo->prepare('UPDATE questions SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$qid]);
        set_flash('success', 'Status soal berhasil diubah.');
        redirect($_SERVER['HTTP_REFERER'] ?? base_url('admin/questions/index.php'));
    }
}

$search = clean_input($_GET['q'] ?? '');
$catFilter = strtoupper(clean_input($_GET['cat'] ?? ''));
$diffFilter = clean_input($_GET['diff'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(q.question_text LIKE ? OR sc.name LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like);
}
if (in_array($catFilter, ['TWK', 'TIU', 'TKP'], true)) {
    $where[] = 'c.code = ?';
    $params[] = $catFilter;
}
if (in_array($diffFilter, ['Mudah', 'Sedang', 'Sulit', 'HOTS'], true)) {
    $where[] = 'q.difficulty = ?';
    $params[] = $diffFilter;
}
$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM questions q JOIN categories c ON c.id = q.category_id LEFT JOIN subcategories sc ON sc.id = q.subcategory_id WHERE $whereSql");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$listStmt = $pdo->prepare("
    SELECT q.*, c.code AS cat_code, sc.name AS subcat_name, d.discussion_text
    FROM questions q
    JOIN categories c ON c.id = q.category_id
    LEFT JOIN subcategories sc ON sc.id = q.subcategory_id
    LEFT JOIN question_discussions d ON d.question_id = q.id
    WHERE $whereSql
    ORDER BY q.id DESC
    LIMIT $perPage OFFSET $offset
");
$listStmt->execute($params);
$questions = $listStmt->fetchAll();

// Ambil opsi untuk preview modal
$qIds = array_column($questions, 'id');
$optionsByQ = [];
if (!empty($qIds)) {
    $in = implode(',', array_map('intval', $qIds));
    $optRows = $pdo->query("SELECT * FROM question_options WHERE question_id IN ($in) ORDER BY option_label ASC")->fetchAll();
    foreach ($optRows as $o) {
        $optionsByQ[$o['question_id']][] = $o;
    }
}

$countsByCat = $pdo->query("SELECT c.code, COUNT(*) AS jml FROM questions q JOIN categories c ON c.id = q.category_id GROUP BY c.code")->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Bank Soal CPNS';
$pageSubtitle = 'Kelola soal TWK, TIU, TKP dan upload file soal';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div class="d-flex flex-wrap gap-2">
        <span class="badge badge-soft-primary px-3 py-2">TWK: <?= (int)($countsByCat['TWK'] ?? 0) ?> soal</span>
        <span class="badge badge-soft-success px-3 py-2">TIU: <?= (int)($countsByCat['TIU'] ?? 0) ?> soal</span>
        <span class="badge badge-soft-warning px-3 py-2">TKP: <?= (int)($countsByCat['TKP'] ?? 0) ?> soal</span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('admin/questions/import.php')) ?>" class="btn btn-outline-primary btn-sm px-3">
            <i class="bi bi-cloud-arrow-up me-1"></i> Upload File Soal
        </a>
        <a href="<?= e(base_url('admin/questions/form.php')) ?>" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-plus-lg me-1"></i> Tambah Soal Manual
        </a>
    </div>
</div>

<div class="card-modern p-4">
    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-5">
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Cari teks pertanyaan atau submateri...">
        </div>
        <div class="col-md-2">
            <select name="cat" class="form-select form-select-sm">
                <option value="">Semua Kategori</option>
                <option value="TWK" <?= $catFilter === 'TWK' ? 'selected' : '' ?>>TWK</option>
                <option value="TIU" <?= $catFilter === 'TIU' ? 'selected' : '' ?>>TIU</option>
                <option value="TKP" <?= $catFilter === 'TKP' ? 'selected' : '' ?>>TKP</option>
            </select>
        </div>
        <div class="col-md-2">
            <select name="diff" class="form-select form-select-sm">
                <option value="">Semua Level</option>
                <?php foreach (['Mudah', 'Sedang', 'Sulit', 'HOTS'] as $lvl): ?>
                    <option value="<?= $lvl ?>" <?= $diffFilter === $lvl ? 'selected' : '' ?>><?= $lvl ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-funnel me-1"></i>Filter</button>
            <a href="<?= e(base_url('admin/questions/index.php')) ?>" class="btn btn-light border btn-sm">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-modern table-hover mb-0 small">
            <thead>
                <tr>
                    <th width="70">ID</th>
                    <th width="130">Kategori</th>
                    <th>Pertanyaan</th>
                    <th width="100">Level</th>
                    <th width="90">Status</th>
                    <th width="160" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($questions)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada soal yang sesuai filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($questions as $q):
                    $opts = $optionsByQ[$q['id']] ?? [];
                    $previewPayload = [
                        'id' => $q['id'],
                        'cat' => $q['cat_code'],
                        'sub' => $q['subcat_name'] ?? '-',
                        'diff' => $q['difficulty'],
                        'text' => $q['question_text'],
                        'image' => $q['image_path'] ? asset_url($q['image_path']) : '',
                        'options' => $opts,
                        'disc' => $q['discussion_text'] ?? '',
                    ];
                ?>
                    <tr>
                        <td class="text-muted fw-semibold">#<?= (int)$q['id'] ?></td>
                        <td>
                            <span class="badge <?= $q['cat_code'] === 'TWK' ? 'badge-soft-primary' : ($q['cat_code'] === 'TIU' ? 'badge-soft-success' : 'badge-soft-warning') ?>"><?= e($q['cat_code']) ?></span>
                            <div class="text-muted mt-1" style="font-size:0.75rem;"><?= e($q['subcat_name'] ?: '-') ?></div>
                        </td>
                        <td>
                            <div class="fw-medium text-dark"><?= e(mb_strimwidth($q['question_text'], 0, 120, '...')) ?></div>
                            <?php if (!empty($q['image_path'])): ?>
                                <small class="text-primary"><i class="bi bi-image me-1"></i>Memiliki gambar soal</small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-light text-dark border"><?= e($q['difficulty']) ?></span></td>
                        <td>
                            <span class="badge <?= (int)$q['is_active'] === 1 ? 'badge-soft-success' : 'badge-soft-secondary' ?>">
                                <?= (int)$q['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-info btn-preview-q"
                                        data-bs-toggle="modal" data-bs-target="#previewQuestionModal"
                                        data-json="<?= e(json_encode($previewPayload, JSON_UNESCAPED_UNICODE)) ?>" title="Preview Soal">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <a href="<?= e(base_url('admin/questions/form.php?id=' . (int)$q['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit Soal">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Aktif/Nonaktifkan"><i class="bi bi-power"></i></button>
                                </form>
                                <form method="POST" class="d-inline form-confirm-delete" data-confirm-message="Hapus soal #<?= (int)$q['id'] ?> secara permanen?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="mt-4 d-flex justify-content-between align-items-center">
            <small class="text-muted">Menampilkan halaman <?= $page ?> dari <?= $totalPages ?> (total <?= $totalRows ?> soal)</small>
            <ul class="pagination pagination-sm mb-0">
                <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $p ?>&q=<?= urlencode($search) ?>&cat=<?= urlencode($catFilter) ?>&diff=<?= urlencode($diffFilter) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="previewQuestionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-navy text-white">
                <h6 class="modal-title fw-bold">Preview Tampilan Soal CAT</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="previewModalBody"></div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
<script>
document.querySelectorAll('.btn-preview-q').forEach(btn => {
    btn.addEventListener('click', () => {
        const d = JSON.parse(btn.dataset.json);
        let html = `<div class="d-flex justify-content-between mb-3">
            <span class="badge bg-primary">${d.cat} • ${d.sub}</span>
            <span class="badge bg-light text-dark border">Level: ${d.diff}</span>
        </div>`;
        html += `<p class="fw-medium mb-3">${d.text.replace(/\n/g, '<br>')}</p>`;
        if (d.image) {
            html += `<div class="mb-3"><img src="${d.image}" class="img-fluid rounded border" style="max-height:260px;"></div>`;
        }
        html += `<div class="d-grid gap-2 mb-3">`;
        (d.options || []).forEach(o => {
            const isWin = d.cat === 'TKP' ? Number(o.score_weight) === 5 : Number(o.is_correct) === 1;
            const badge = d.cat === 'TKP'
                ? `<span class="badge bg-warning text-dark ms-auto">Bobot: ${Number(o.score_weight)}</span>`
                : (isWin ? `<span class="badge bg-success ms-auto">Kunci Benar (+5)</span>` : '');
            html += `<div class="p-2 rounded border d-flex align-items-center gap-2 ${isWin ? 'border-success bg-success bg-opacity-10' : ''}">
                <strong>${o.option_label}.</strong> <span>${o.option_text}</span> ${badge}
            </div>`;
        });
        html += `</div>`;
        if (d.disc) {
            html += `<div class="alert alert-info small mb-0"><strong>Pembahasan:</strong><br>${d.disc}</div>`;
        }
        document.getElementById('previewModalBody').innerHTML = html;
    });
});
</script>
