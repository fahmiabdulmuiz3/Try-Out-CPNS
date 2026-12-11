<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

// Ringkasan akun peserta
$summaryStmt = $pdo->prepare("
    SELECT COUNT(*) AS completed_count,
           COALESCE(ROUND(AVG(total_score), 1), 0) AS avg_score,
           COALESCE(MAX(total_score), 0) AS max_score,
           COALESCE(ROUND(AVG(twk_score), 1), 0) AS avg_twk,
           COALESCE(ROUND(AVG(tiu_score), 1), 0) AS avg_tiu,
           COALESCE(ROUND(AVG(tkp_score), 1), 0) AS avg_tkp
    FROM exam_results WHERE user_id = ?
");
$summaryStmt->execute([$uid]);
$sum = $summaryStmt->fetch();

$totalStarted = $pdo->prepare("SELECT COUNT(*) FROM exam_sessions WHERE user_id = ?");
$totalStarted->execute([$uid]);
$totalJoined = (int)$totalStarted->fetchColumn();

// Peringkat terbaik peserta di paket terbaru yang diikuti
$rankText = '-';
$latestResStmt = $pdo->prepare("SELECT * FROM exam_results WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
$latestResStmt->execute([$uid]);
$latestRes = $latestResStmt->fetch();
if ($latestRes) {
    $rkStmt = $pdo->prepare("
        SELECT COUNT(*) + 1 FROM exam_results
        WHERE package_id = ? AND (total_score > ? OR (total_score = ? AND duration_seconds < ?))
    ");
    $rkStmt->execute([(int)$latestRes['package_id'], $latestRes['total_score'], $latestRes['total_score'], $latestRes['duration_seconds']]);
    $rankNum = (int)$rkStmt->fetchColumn();

    $totPkgStmt = $pdo->prepare("SELECT COUNT(*) FROM exam_results WHERE package_id = ?");
    $totPkgStmt->execute([(int)$latestRes['package_id']]);
    $totPkg = (int)$totPkgStmt->fetchColumn();
    $rankText = "#$rankNum dari $totPkg";
}

// Grafik perkembangan nilai
$histStmt = $pdo->prepare("
    SELECT r.twk_score, r.tiu_score, r.tkp_score, r.total_score, r.created_at, p.title AS package_title
    FROM exam_results r JOIN tryout_packages p ON p.id = r.package_id
    WHERE r.user_id = ? ORDER BY r.created_at ASC LIMIT 10
");
$histStmt->execute([$uid]);
$historyAsc = $histStmt->fetchAll();

// Riwayat terbaru
$recentHistory = array_reverse(array_slice($historyAsc, -5));

// Paket tersedia
$packages = $pdo->query("SELECT * FROM tryout_packages WHERE is_active = 1 ORDER BY id ASC LIMIT 4")->fetchAll();

// Sesi yang sedang berlangsung
$activeSessStmt = $pdo->prepare("
    SELECT s.*, p.title AS package_title
    FROM exam_sessions s JOIN tryout_packages p ON p.id = s.package_id
    WHERE s.user_id = ? AND s.status = 'in_progress' AND s.expires_at > NOW()
    ORDER BY s.started_at DESC LIMIT 1
");
$activeSessStmt->execute([$uid]);
$activeSession = $activeSessStmt->fetch();

$pg = get_passing_grade_config($pdo);
$recommendations = generate_personalized_recommendations($pdo, $uid);

$pageTitle = 'Dashboard Peserta';
$pageSubtitle = 'Ringkasan progres latihan CAT CPNS Anda';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<!-- Welcome Banner -->
<div class="card-modern p-4 mb-4 bg-navy text-white border-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h4 class="fw-bold mb-1">Selamat Datang, <?= e($user['full_name']) ?>!</h4>
            <p class="mb-0 opacity-75 small">
                <?= !empty($user['target_formation']) ? 'Target Formasi: ' . e($user['target_formation']) . ' • ' : '' ?>
                Terus asah kecepatan dan ketepatan mengerjakan soal CAT CPNS.
            </p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($activeSession): ?>
                <a href="<?= e(base_url('peserta/exam.php?session_id=' . (int)$activeSession['id'])) ?>" class="btn btn-warning fw-semibold">
                    <i class="bi bi-play-fill me-1"></i>Lanjutkan Ujian Aktif
                </a>
            <?php endif; ?>
            <a href="<?= e(base_url('peserta/packages.php')) ?>" class="btn btn-primary fw-semibold">
                <i class="bi bi-pc-display me-1"></i>Mulai Try Out Baru
            </a>
        </div>
    </div>
</div>

<!-- 5 Ringkasan -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg">
        <div class="card-modern p-3 h-100">
            <small class="text-muted">Try Out Diikuti</small>
            <div class="fs-4 fw-bold text-navy mt-1"><?= $totalJoined ?></div>
        </div>
    </div>
    <div class="col-6 col-lg">
        <div class="card-modern p-3 h-100">
            <small class="text-muted">Ujian Selesai</small>
            <div class="fs-4 fw-bold text-success mt-1"><?= (int)$sum['completed_count'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg">
        <div class="card-modern p-3 h-100">
            <small class="text-muted">Rata-Rata Nilai</small>
            <div class="fs-4 fw-bold text-primary mt-1"><?= $sum['avg_score'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg">
        <div class="card-modern p-3 h-100">
            <small class="text-muted">Nilai Tertinggi</small>
            <div class="fs-4 fw-bold text-navy mt-1"><?= (int)$sum['max_score'] ?></div>
        </div>
    </div>
    <div class="col-12 col-lg">
        <div class="card-modern p-3 h-100">
            <small class="text-muted">Peringkat Terbaru</small>
            <div class="fs-4 fw-bold text-warning mt-1"><?= e($rankText) ?></div>
        </div>
    </div>
</div>

<!-- 3 Kategori Card -->
<div class="row g-3 mb-4">
    <?php
    $catCards = [
        ['code' => 'TWK', 'title' => 'Tes Wawasan Kebangsaan', 'avg' => (float)$sum['avg_twk'], 'min' => (float)$pg['TWK']['min_score'], 'max' => 150, 'color' => 'primary'],
        ['code' => 'TIU', 'title' => 'Tes Intelegensia Umum', 'avg' => (float)$sum['avg_tiu'], 'min' => (float)$pg['TIU']['min_score'], 'max' => 175, 'color' => 'success'],
        ['code' => 'TKP', 'title' => 'Tes Karakteristik Pribadi', 'avg' => (float)$sum['avg_tkp'], 'min' => (float)$pg['TKP']['min_score'], 'max' => 225, 'color' => 'warning'],
    ];
    foreach ($catCards as $cc):
        $pct = min(100, round(($cc['avg'] / $cc['max']) * 100));
    ?>
    <div class="col-md-4">
        <div class="card-modern p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge badge-soft-<?= $cc['color'] ?> fw-bold"><?= $cc['code'] ?></span>
                <small class="text-muted">PG Standar: <?= (int)$cc['min'] ?></small>
            </div>
            <h6 class="fw-bold text-navy mb-2"><?= $cc['title'] ?></h6>
            <div class="d-flex justify-content-between align-items-baseline mb-1">
                <span class="fs-4 fw-bold text-navy"><?= $cc['avg'] ?></span>
                <small class="text-muted">Rata-rata skor</small>
            </div>
            <div class="progress" style="height: 8px;">
                <div class="progress-bar bg-<?= $cc['color'] ?>" style="width: <?= $pct ?>%"></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Chart & Recommendations -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-graph-up text-primary me-2"></i>Grafik Perkembangan Nilai</h6>
            <?php if (empty($historyAsc)): ?>
                <div class="text-center text-muted py-5 small">Belum ada riwayat nilai untuk ditampilkan pada grafik.</div>
            <?php else: ?>
                <canvas id="scoreProgressChart" height="170"></canvas>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-lightbulb text-warning me-2"></i>Rekomendasi Latihan Personal</h6>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($recommendations as $rec): ?>
                    <div class="p-3 rounded-3 border-start border-4 border-<?= e($rec['level']) ?> bg-light small">
                        <div class="fw-bold text-navy mb-1"><?= e($rec['title']) ?></div>
                        <div class="text-muted"><?= e($rec['message']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Recent History & Available Packages -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-navy mb-0">Riwayat Try Out Terbaru</h6>
                <a href="<?= e(base_url('peserta/history.php')) ?>" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
            </div>
            <div class="table-responsive">
                <table class="table table-modern table-sm small mb-0">
                    <thead><tr><th>Paket</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php if (empty($recentHistory)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada riwayat ujian selesai.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($historyAsc as $idx => $h): ?>
                            <!-- tampilkan terbaru di atas -->
                        <?php endforeach; ?>
                        <?php foreach ($recentHistory as $h): ?>
                            <tr>
                                <td><div class="fw-semibold"><?= e(mb_strimwidth($h['package_title'], 0, 32, '...')) ?></div><small class="text-muted"><?= e(format_tanggal_id($h['created_at'])) ?></small></td>
                                <td class="fw-bold text-navy"><?= (int)$h['total_score'] ?></td>
                                <td><span class="badge <?= (int)$h['total_score'] >= 311 ? 'badge-soft-success' : 'badge-soft-secondary' ?>">Selesai</span></td>
                                <td><a href="<?= e(base_url('peserta/history.php')) ?>" class="btn btn-sm btn-light border py-0 px-2">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-navy mb-0">Paket Try Out Tersedia</h6>
                <a href="<?= e(base_url('peserta/packages.php')) ?>" class="btn btn-sm btn-outline-primary">Semua Paket</a>
            </div>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($packages as $pkg): ?>
                    <div class="p-3 rounded-3 border d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <div class="fw-semibold text-navy small"><?= e($pkg['title']) ?></div>
                            <small class="text-muted"><?= (int)$pkg['total_questions'] ?> soal • <?= (int)$pkg['duration_minutes'] ?> menit</small>
                        </div>
                        <a href="<?= e(base_url('peserta/packages.php')) ?>" class="btn btn-sm btn-primary text-nowrap">Mulai</a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
<?php if (!empty($historyAsc)): ?>
<script>
new Chart(document.getElementById('scoreProgressChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_map(fn($h) => date('d/m', strtotime($h['created_at'])), $historyAsc)) ?>,
        datasets: [
            { label: 'Total', data: <?= json_encode(array_map(fn($h) => (int)$h['total_score'], $historyAsc)) ?>, borderColor: '#142B4A', borderWidth: 2.5, tension: 0.3 },
            { label: 'TWK', data: <?= json_encode(array_map(fn($h) => (int)$h['twk_score'], $historyAsc)) ?>, borderColor: '#2563EB', tension: 0.3 },
            { label: 'TIU', data: <?= json_encode(array_map(fn($h) => (int)$h['tiu_score'], $historyAsc)) ?>, borderColor: '#16A34A', tension: 0.3 },
            { label: 'TKP', data: <?= json_encode(array_map(fn($h) => (int)$h['tkp_score'], $historyAsc)) ?>, borderColor: '#F59E0B', tension: 0.3 }
        ]
    },
    options: { scales: { y: { beginAtZero: true } } }
});
</script>
<?php endif; ?>
