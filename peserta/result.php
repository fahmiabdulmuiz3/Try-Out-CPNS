<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

$resultId = (int)($_GET['id'] ?? 0);
if ($resultId > 0) {
    $stmt = $pdo->prepare('
        SELECT r.*, p.title AS package_title, p.twk_count, p.tiu_count, p.tkp_count,
               p.discussion_release_mode, p.is_discussion_published, p.end_date,
               c.id AS certificate_id, c.certificate_number
        FROM exam_results r
        JOIN tryout_packages p ON p.id = r.package_id
        LEFT JOIN certificates c ON c.result_id = r.id
        WHERE r.id = ? AND r.user_id = ? LIMIT 1
    ');
    $stmt->execute([$resultId, $uid]);
} else {
    $stmt = $pdo->prepare('
        SELECT r.*, p.title AS package_title, p.twk_count, p.tiu_count, p.tkp_count,
               p.discussion_release_mode, p.is_discussion_published, p.end_date,
               c.id AS certificate_id, c.certificate_number
        FROM exam_results r
        JOIN tryout_packages p ON p.id = r.package_id
        LEFT JOIN certificates c ON c.result_id = r.id
        WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 1
    ');
    $stmt->execute([$uid]);
}
$result = $stmt->fetch();

if (!$result) {
    set_flash('info', 'Anda belum memiliki hasil ujian. Silakan ikuti paket try out terlebih dahulu.');
    redirect(base_url('peserta/packages.php'));
}

$twkMax = max(1, (int)$result['twk_count'] * 5);
$tiuMax = max(1, (int)$result['tiu_count'] * 5);
$tkpMax = max(1, (int)$result['tkp_count'] * 5);
$totalMax = ((int)$result['twk_count'] + (int)$result['tiu_count'] + (int)$result['tkp_count']) * 5;
$achievementPct = $totalMax > 0 ? round(((float)$result['total_score'] / $totalMax) * 100, 1) : 0;

$canDiscuss = can_view_discussion($result);
$recommendations = generate_personalized_recommendations($pdo, $uid, (int)$result['id']);

$twkState = get_category_badge_state((float)$result['twk_score'], (float)$result['twk_min']);
$tiuState = get_category_badge_state((float)$result['tiu_score'], (float)$result['tiu_min']);
$tkpState = get_category_badge_state((float)$result['tkp_score'], (float)$result['tkp_min']);

$pageTitle = 'Hasil Ujian CAT';
$pageSubtitle = $result['package_title'];
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<!-- Banner Ujian Selesai -->
<div class="card-modern p-4 p-md-5 mb-4 border-top border-4 <?= (int)$result['is_passed'] === 1 ? 'border-success' : 'border-danger' ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <span class="badge <?= (int)$result['is_passed'] === 1 ? 'badge-soft-success' : 'badge-soft-danger' ?> px-3 py-2 mb-2">
                <i class="bi bi-<?= (int)$result['is_passed'] === 1 ? 'check-circle-fill' : 'x-circle-fill' ?> me-1"></i>
                <?= (int)$result['is_passed'] === 1 ? 'MEMENUHI PASSING GRADE' : 'BELUM MEMENUHI PASSING GRADE' ?>
            </span>
            <h3 class="fw-bold text-navy mb-1">UJIAN TELAH SELESAI</h3>
            <div class="text-muted small">
                Peserta: <strong><?= e($user['full_name']) ?></strong> • Paket: <strong><?= e($result['package_title']) ?></strong>
            </div>
        </div>
        <div class="text-md-end">
            <div class="small text-muted">Nilai Total</div>
            <div class="display-5 fw-bold text-primary lh-1"><?= number_format((float)$result['total_score'], 0) ?></div>
            <small class="text-muted">Pencapaian <?= $achievementPct ?>% dari skor maks <?= $totalMax ?></small>
        </div>
    </div>

    <div class="row g-3 small text-center">
        <div class="col-6 col-md-3">
            <div class="p-3 bg-light rounded-3">
                <div class="text-muted">Tanggal Ujian</div>
                <div class="fw-bold text-navy mt-1"><?= e(format_tanggal_id($result['created_at'], true)) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 bg-light rounded-3">
                <div class="text-muted">Durasi Pengerjaan</div>
                <div class="fw-bold text-navy mt-1"><?= e(format_duration((int)$result['duration_seconds'])) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 bg-light rounded-3">
                <div class="text-muted">Total &amp; Dijawab</div>
                <div class="fw-bold text-success mt-1"><?= (int)$result['answered_count'] ?> / <?= (int)$result['total_questions'] ?> Soal</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 bg-light rounded-3">
                <div class="text-muted">Tidak Dijawab</div>
                <div class="fw-bold text-danger mt-1"><?= (int)$result['unanswered_count'] ?> Soal</div>
            </div>
        </div>
    </div>
</div>

<!-- 3 Kartu Nilai Kategori -->
<div class="row g-4 mb-4">
    <?php
    $cards = [
        ['code' => 'TWK', 'title' => 'Tes Wawasan Kebangsaan', 'score' => (float)$result['twk_score'], 'min' => (float)$result['twk_min'], 'state' => $twkState, 'count' => (int)$result['twk_count']],
        ['code' => 'TIU', 'title' => 'Tes Intelegensia Umum', 'score' => (float)$result['tiu_score'], 'min' => (float)$result['tiu_min'], 'state' => $tiuState, 'count' => (int)$result['tiu_count']],
        ['code' => 'TKP', 'title' => 'Tes Karakteristik Pribadi', 'score' => (float)$result['tkp_score'], 'min' => (float)$result['tkp_min'], 'state' => $tkpState, 'count' => (int)$result['tkp_count']],
    ];
    foreach ($cards as $c):
    ?>
    <div class="col-md-4">
        <div class="card-modern p-4 h-100 border-start border-4 border-<?= e($c['state']['color']) ?>">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fw-bold text-navy"><?= $c['code'] ?> — <?= $c['title'] ?></span>
            </div>
            <div class="d-flex align-items-baseline justify-content-between my-2">
                <div class="display-6 fw-bold text-<?= e($c['state']['color']) ?>"><?= number_format($c['score'], 0) ?></div>
                <div class="text-end small text-muted">
                    <div>Nilai Minimum: <strong><?= number_format($c['min'], 0) ?></strong></div>
                    <div>Jumlah Soal: <?= $c['count'] ?></div>
                </div>
            </div>
            <span class="badge badge-soft-<?= e($c['state']['color']) ?> w-100 py-2">
                <i class="bi bi-<?= e($c['state']['icon']) ?> me-1"></i><?= e($c['state']['label']) ?>
            </span>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Grafik & Rekomendasi + Aksi -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3">Perbandingan Nilai vs Ambang Batas (Passing Grade)</h6>
            <canvas id="resultCompareChart" height="200"></canvas>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100 d-flex flex-column">
            <h6 class="fw-bold text-navy mb-3">Rekomendasi Peningkatan Kemampuan</h6>
            <div class="d-flex flex-column gap-2 flex-grow-1 mb-3">
                <?php foreach ($recommendations as $rec): ?>
                    <div class="p-3 rounded-3 bg-light border-start border-4 border-<?= e($rec['level']) ?> small">
                        <div class="fw-bold text-navy"><?= e($rec['title']) ?></div>
                        <div class="text-muted"><?= e($rec['message']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <?php if ($canDiscuss): ?>
                    <a href="<?= e(base_url('peserta/discussion.php?result_id=' . (int)$result['id'])) ?>" class="btn btn-primary">
                        <i class="bi bi-book-half me-1"></i>Lihat Pembahasan Soal
                    </a>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary" disabled title="Pembahasan belum dibuka oleh admin">
                        <i class="bi bi-lock me-1"></i>Pembahasan Belum Dibuka
                    </button>
                <?php endif; ?>
                <a href="<?= e(base_url('peserta/ranking.php?package_id=' . (int)$result['package_id'])) ?>" class="btn btn-outline-primary">
                    <i class="bi bi-trophy me-1"></i>Lihat Ranking
                </a>
                <?php if (!empty($result['certificate_id'])): ?>
                    <a href="<?= e(base_url('peserta/certificate.php?download=' . (int)$result['certificate_id'])) ?>" class="btn btn-success">
                        <i class="bi bi-file-earmark-pdf me-1"></i>Unduh Sertifikat PDF
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
<script>
new Chart(document.getElementById('resultCompareChart'), {
    type: 'bar',
    data: {
        labels: ['TWK', 'TIU', 'TKP'],
        datasets: [
            {
                label: 'Nilai Anda',
                data: [<?= (float)$result['twk_score'] ?>, <?= (float)$result['tiu_score'] ?>, <?= (float)$result['tkp_score'] ?>],
                backgroundColor: '#2563EB',
                borderRadius: 6
            },
            {
                label: 'Ambang Batas (PG)',
                data: [<?= (float)$result['twk_min'] ?>, <?= (float)$result['tiu_min'] ?>, <?= (float)$result['tkp_min'] ?>],
                backgroundColor: '#94A3B8',
                borderRadius: 6
            }
        ]
    },
    options: { scales: { y: { beginAtZero: true } } }
});
</script>
