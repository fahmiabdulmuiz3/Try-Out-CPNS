<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

$resultId = (int)($_GET['result_id'] ?? 0);
if ($resultId > 0) {
    $stmt = $pdo->prepare('
        SELECT r.*, s.question_order_json, p.title AS package_title, p.discussion_release_mode, p.is_discussion_published, p.end_date
        FROM exam_results r
        JOIN exam_sessions s ON s.id = r.session_id
        JOIN tryout_packages p ON p.id = r.package_id
        WHERE r.id = ? AND r.user_id = ? LIMIT 1
    ');
    $stmt->execute([$resultId, $uid]);
} else {
    $stmt = $pdo->prepare('
        SELECT r.*, s.question_order_json, p.title AS package_title, p.discussion_release_mode, p.is_discussion_published, p.end_date
        FROM exam_results r
        JOIN exam_sessions s ON s.id = r.session_id
        JOIN tryout_packages p ON p.id = r.package_id
        WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 1
    ');
    $stmt->execute([$uid]);
}
$result = $stmt->fetch();

if (!$result) {
    set_flash('info', 'Selesaikan minimal satu try out untuk mempelajari pembahasan soal.');
    redirect(base_url('peserta/packages.php'));
}

$canView = can_view_discussion($result);
$catFilter = strtoupper($_GET['cat'] ?? '');

$items = [];
if ($canView) {
    $qIds = json_decode($result['question_order_json'], true) ?: [];
    if (!empty($qIds)) {
        $in = implode(',', array_map('intval', $qIds));
        $qRows = $pdo->query("
            SELECT q.*, c.code AS cat_code, sc.name AS subcat_name, d.discussion_text, d.legal_reference
            FROM questions q
            JOIN categories c ON c.id = q.category_id
            LEFT JOIN subcategories sc ON sc.id = q.subcategory_id
            LEFT JOIN question_discussions d ON d.question_id = q.id
            WHERE q.id IN ($in)
        ")->fetchAll(PDO::FETCH_UNIQUE);

        $optRows = $pdo->query("SELECT * FROM question_options WHERE question_id IN ($in) ORDER BY option_label ASC")->fetchAll();
        $optsByQ = [];
        foreach ($optRows as $o) {
            $optsByQ[(int)$o['question_id']][] = $o;
        }

        $ansStmt = $pdo->prepare('SELECT question_id, selected_option_id, selected_label FROM participant_answers WHERE session_id = ?');
        $ansStmt->execute([(int)$result['session_id']]);
        $ansMap = $ansStmt->fetchAll(PDO::FETCH_UNIQUE);

        foreach ($qIds as $idx => $qid) {
            $q = $qRows[$qid] ?? null;
            if (!$q) continue;
            if ($catFilter !== '' && $q['cat_code'] !== $catFilter) continue;
            $items[] = [
                'no' => $idx + 1,
                'q' => $q,
                'options' => $optsByQ[$qid] ?? [],
                'user_ans' => $ansMap[$qid] ?? null,
            ];
        }
    }
}

$pageTitle = 'Pembahasan Soal';
$pageSubtitle = $result['package_title'];
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div class="d-flex gap-2">
        <a href="?result_id=<?= (int)$result['id'] ?>" class="btn btn-sm <?= $catFilter === '' ? 'btn-primary' : 'btn-light border' ?>">Semua</a>
        <a href="?result_id=<?= (int)$result['id'] ?>&cat=TWK" class="btn btn-sm <?= $catFilter === 'TWK' ? 'btn-primary' : 'btn-light border' ?>">TWK</a>
        <a href="?result_id=<?= (int)$result['id'] ?>&cat=TIU" class="btn btn-sm <?= $catFilter === 'TIU' ? 'btn-primary' : 'btn-light border' ?>">TIU</a>
        <a href="?result_id=<?= (int)$result['id'] ?>&cat=TKP" class="btn btn-sm <?= $catFilter === 'TKP' ? 'btn-primary' : 'btn-light border' ?>">TKP</a>
    </div>
    <a href="<?= e(base_url('peserta/result.php?id=' . (int)$result['id'])) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Hasil Ujian
    </a>
</div>

<?php if (!$canView): ?>
    <div class="card-modern p-5 text-center">
        <i class="bi bi-lock-fill display-4 text-warning mb-3 d-block"></i>
        <h5 class="fw-bold text-navy">Pembahasan Soal Belum Dibuka</h5>
        <p class="text-muted small mb-0">
            Admin menjadwalkan pembahasan untuk paket ini agar dibuka sesuai ketentuan paket (setelah periode berakhir atau publikasi manual).
        </p>
    </div>
<?php else: ?>
    <div class="d-flex flex-column gap-4">
        <?php foreach ($items as $item):
            $q = $item['q'];
            $cat = $q['cat_code'];
            $uSelId = $item['user_ans']['selected_option_id'] ?? null;
            $uSelLabel = $item['user_ans']['selected_label'] ?? null;

            $statusBadge = '<span class="badge badge-soft-secondary">Tidak Dijawab</span>';
            if ($uSelId) {
                foreach ($item['options'] as $o) {
                    if ((int)$o['id'] === (int)$uSelId) {
                        if ($cat === 'TKP') {
                            $w = (int)$o['score_weight'];
                            $cls = $w === 5 ? 'badge-soft-success' : ($w >= 3 ? 'badge-soft-warning' : 'badge-soft-danger');
                            $statusBadge = "<span class=\"badge $cls\">Jawaban Anda: {$o['option_label']} (Skor $w)</span>";
                        } else {
                            $statusBadge = (int)$o['is_correct'] === 1
                                ? '<span class="badge badge-soft-success"><i class="bi bi-check-circle me-1"></i>Benar (+5)</span>'
                                : '<span class="badge badge-soft-danger"><i class="bi bi-x-circle me-1"></i>Salah (0)</span>';
                        }
                        break;
                    }
                }
            }
        ?>
        <div class="card-modern p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                <div>
                    <span class="badge bg-navy me-1">No. <?= $item['no'] ?></span>
                    <span class="badge badge-soft-primary"><?= e($cat) ?> • <?= e($q['subcat_name'] ?: '-') ?></span>
                </div>
                <?= $statusBadge ?>
            </div>

            <p class="fw-medium mb-3"><?= nl2br(e($q['question_text'])) ?></p>
            <?php if (!empty($q['image_path'])): ?>
                <div class="mb-3"><img src="<?= e(asset_url($q['image_path'])) ?>" class="img-fluid rounded border" style="max-height:300px;"></div>
            <?php endif; ?>

            <div class="d-grid gap-2 mb-3">
                <?php foreach ($item['options'] as $o):
                    $isUser = $uSelId && (int)$o['id'] === (int)$uSelId;
                    $isBest = $cat === 'TKP' ? (int)$o['score_weight'] === 5 : (int)$o['is_correct'] === 1;
                    $rowClass = 'border bg-white';
                    if ($isBest) $rowClass = 'border-success bg-success bg-opacity-10';
                    elseif ($isUser && !$isBest) $rowClass = 'border-danger bg-danger bg-opacity-10';
                ?>
                    <div class="p-2 px-3 rounded-3 <?= $rowClass ?> d-flex align-items-center gap-2 small">
                        <strong><?= e($o['option_label']) ?>.</strong>
                        <span class="flex-grow-1"><?= e($o['option_text']) ?></span>
                        <?php if ($isUser): ?>
                            <span class="badge bg-primary">Pilihan Anda</span>
                        <?php endif; ?>
                        <?php if ($cat === 'TKP'): ?>
                            <span class="badge <?= (int)$o['score_weight'] === 5 ? 'bg-success' : 'bg-light text-dark border' ?>">Bobot <?= (int)$o['score_weight'] ?></span>
                        <?php elseif ($isBest): ?>
                            <span class="badge bg-success">Kunci Benar</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="alert alert-light border-start border-4 border-primary small mb-0">
                <div class="fw-bold text-navy mb-1"><i class="bi bi-lightbulb text-warning me-1"></i>Pembahasan</div>
                <div class="text-dark"><?= nl2br(e($q['discussion_text'] ?? 'Pembahasan belum tersedia.')) ?></div>
                <?php if (!empty($q['legal_reference'])): ?>
                    <div class="text-muted mt-1"><i class="bi bi-bookmark me-1"></i>Referensi: <?= e($q['legal_reference']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
