<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

$historyStmt = $pdo->prepare("
    SELECT r.*, p.title AS package_title
    FROM exam_results r JOIN tryout_packages p ON p.id = r.package_id
    WHERE r.user_id = ? ORDER BY r.created_at ASC
");
$historyStmt->execute([$uid]);
$history = $historyStmt->fetchAll();

// Analisis per submateri berdasarkan jawaban peserta
$subStmt = $pdo->prepare("
    SELECT c.code AS cat_code, sc.name AS subcat_name,
           COUNT(*) AS total_q,
           ROUND(AVG(CASE
               WHEN c.code IN ('TWK', 'TIU') THEN IF(qo.is_correct = 1, 100, 0)
               ELSE (COALESCE(qo.score_weight, 0) / 5.0) * 100
           END), 1) AS mastery_pct
    FROM participant_answers pa
    JOIN exam_sessions es ON es.id = pa.session_id
    JOIN questions q ON q.id = pa.question_id
    JOIN categories c ON c.id = q.category_id
    LEFT JOIN subcategories sc ON sc.id = q.subcategory_id
    LEFT JOIN question_options qo ON qo.id = pa.selected_option_id
    WHERE es.user_id = ? AND sc.name IS NOT NULL
    GROUP BY c.code, sc.id, sc.name
    ORDER BY mastery_pct DESC
");
$subStmt->execute([$uid]);
$subMastery = $subStmt->fetchAll();

$strongest = array_slice($subMastery, 0, 5);
$weakest = array_slice(array_reverse($subMastery), 0, 5);
$recommendations = generate_personalized_recommendations($pdo, $uid);

$pageTitle = 'Analisis Kemampuan';
$pageSubtitle = 'Pemetaan kekuatan materi dan rekomendasi latihan personal';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<?php if (empty($history)): ?>
    <div class="card-modern p-5 text-center">
        <h5 class="fw-bold text-navy">Belum Ada Data Analisis</h5>
        <p class="text-muted small">Selesaikan minimal satu try out agar sistem dapat memetakan kekuatan dan kelemahan materi Anda.</p>
        <a href="<?= e(base_url('peserta/packages.php')) ?>" class="btn btn-primary">Mulai Try Out Sekarang</a>
    </div>
<?php else: ?>
    <div class="row g-4 mb-4">
        <div class="col-lg-4"><div class="card-modern p-4 h-100"><h6 class="fw-bold text-primary mb-3">Grafik Nilai TWK</h6><canvas id="twkChart" height="190"></canvas></div></div>
        <div class="col-lg-4"><div class="card-modern p-4 h-100"><h6 class="fw-bold text-success mb-3">Grafik Nilai TIU</h6><canvas id="tiuChart" height="190"></canvas></div></div>
        <div class="col-lg-4"><div class="card-modern p-4 h-100"><h6 class="fw-bold text-warning mb-3">Grafik Nilai TKP</h6><canvas id="tkpChart" height="190"></canvas></div></div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card-modern p-4 h-100">
                <h6 class="fw-bold text-success mb-3"><i class="bi bi-arrow-up-circle me-2"></i>Materi dengan Penguasaan Tertinggi</h6>
                <?php if (empty($strongest)): ?>
                    <p class="text-muted small mb-0">Data rincian per soal belum tersedia.</p>
                <?php else: ?>
                    <?php foreach ($strongest as $s): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span><span class="badge badge-soft-primary me-1"><?= e($s['cat_code']) ?></span> <?= e($s['subcat_name']) ?></span>
                                <strong><?= $s['mastery_pct'] ?>%</strong>
                            </div>
                            <div class="progress" style="height:7px;"><div class="progress-bar bg-success" style="width:<?= $s['mastery_pct'] ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card-modern p-4 h-100">
                <h6 class="fw-bold text-danger mb-3"><i class="bi bi-exclamation-circle me-2"></i>Materi yang Masih Perlu Ditingkatkan</h6>
                <?php if (empty($weakest)): ?>
                    <p class="text-muted small mb-0">Data rincian per soal belum tersedia.</p>
                <?php else: ?>
                    <?php foreach ($weakest as $w): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span><span class="badge badge-soft-warning me-1"><?= e($w['cat_code']) ?></span> <?= e($w['subcat_name']) ?></span>
                                <strong><?= $w['mastery_pct'] ?>%</strong>
                            </div>
                            <div class="progress" style="height:7px;"><div class="progress-bar bg-danger" style="width:<?= $w['mastery_pct'] ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card-modern p-4">
        <h6 class="fw-bold text-navy mb-3"><i class="bi bi-compass text-primary me-2"></i>Rekomendasi Latihan Berikutnya</h6>
        <div class="row g-3">
            <?php foreach ($recommendations as $rec): ?>
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border-start border-4 border-<?= e($rec['level']) ?> h-100 small">
                        <div class="fw-bold text-navy mb-1"><?= e($rec['title']) ?></div>
                        <div class="text-muted"><?= e($rec['message']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
<?php if (!empty($history)): ?>
<script>
const labels = <?= json_encode(array_map(fn($h) => date('d/m', strtotime($h['created_at'])), $history)) ?>;
function makeLine(id, label, data, color) {
    new Chart(document.getElementById(id), {
        type: 'line',
        data: { labels, datasets: [{ label, data, borderColor: color, backgroundColor: color + '22', fill: true, tension: 0.35 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });
}
makeLine('twkChart', 'TWK', <?= json_encode(array_map(fn($h) => (int)$h['twk_score'], $history)) ?>, '#2563EB');
makeLine('tiuChart', 'TIU', <?= json_encode(array_map(fn($h) => (int)$h['tiu_score'], $history)) ?>, '#16A34A');
makeLine('tkpChart', 'TKP', <?= json_encode(array_map(fn($h) => (int)$h['tkp_score'], $history)) ?>, '#F59E0B');
</script>
<?php endif; ?>
