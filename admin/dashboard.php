<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

// Statistik utama dari database
$totalPeserta = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'peserta'")->fetchColumn();
$activePeserta = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'peserta' AND is_active = 1")->fetchColumn();
$totalQuestions = (int)$pdo->query("SELECT COUNT(*) FROM questions WHERE is_active = 1")->fetchColumn();
$totalPackages = (int)$pdo->query("SELECT COUNT(*) FROM tryout_packages WHERE is_active = 1")->fetchColumn();
$totalCompleted = (int)$pdo->query("SELECT COUNT(*) FROM exam_results")->fetchColumn();
$avgTotal = (float)$pdo->query("SELECT COALESCE(ROUND(AVG(total_score), 1), 0) FROM exam_results")->fetchColumn();
$passedCount = (int)$pdo->query("SELECT COUNT(*) FROM exam_results WHERE is_passed = 1")->fetchColumn();
$failedCount = (int)$pdo->query("SELECT COUNT(*) FROM exam_results WHERE is_passed = 0")->fetchColumn();

$avgCats = $pdo->query("SELECT COALESCE(ROUND(AVG(twk_score),1),0) AS avg_twk, COALESCE(ROUND(AVG(tiu_score),1),0) AS avg_tiu, COALESCE(ROUND(AVG(tkp_score),1),0) AS avg_tkp FROM exam_results")->fetch();

// Trend pendaftaran & aktivitas try out 7 hari terakhir
$regTrend = $pdo->query("
    SELECT DATE(created_at) AS tgl, COUNT(*) AS jml
    FROM users WHERE role='peserta' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
    GROUP BY DATE(created_at) ORDER BY tgl ASC
")->fetchAll();

$examTrend = $pdo->query("
    SELECT DATE(created_at) AS tgl, COUNT(*) AS jml
    FROM exam_results WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
    GROUP BY DATE(created_at) ORDER BY tgl ASC
")->fetchAll();

$recentParticipants = $pdo->query("
    SELECT u.id, u.full_name, u.username, u.email, u.is_active, u.created_at,
           (SELECT COUNT(*) FROM exam_results r WHERE r.user_id = u.id) AS exams_done
    FROM users u WHERE u.role = 'peserta' ORDER BY u.created_at DESC LIMIT 6
")->fetchAll();

$recentActivities = $pdo->query("
    SELECT l.*, u.full_name
    FROM activity_logs l
    LEFT JOIN users u ON u.id = l.user_id
    ORDER BY l.created_at DESC LIMIT 8
")->fetchAll();

$pageTitle = 'Dashboard Admin';
$pageSubtitle = 'Ringkasan statistik dan aktivitas platform CPNS SMART';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card-modern p-3 h-100 d-flex flex-row align-items-center gap-3">
            <div class="stat-icon bg-light-blue text-primary"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="small text-muted">Total Peserta</div>
                <div class="fs-4 fw-bold text-navy"><?= number_format($totalPeserta) ?></div>
                <small class="text-success"><?= number_format($activePeserta) ?> aktif</small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-modern p-3 h-100 d-flex flex-row align-items-center gap-3">
            <div class="stat-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-journal-text"></i></div>
            <div>
                <div class="small text-muted">Bank Soal &amp; Paket</div>
                <div class="fs-4 fw-bold text-navy"><?= number_format($totalQuestions) ?> <span class="fs-6 fw-normal text-muted">soal</span></div>
                <small class="text-muted"><?= number_format($totalPackages) ?> paket try out aktif</small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-modern p-3 h-100 d-flex flex-row align-items-center gap-3">
            <div class="stat-icon bg-success bg-opacity-10 text-success"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="small text-muted">Ujian Diselesaikan</div>
                <div class="fs-4 fw-bold text-navy"><?= number_format($totalCompleted) ?></div>
                <small class="text-muted">Rata-rata nilai: <strong><?= $avgTotal ?></strong></small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-modern p-3 h-100 d-flex flex-row align-items-center gap-3">
            <div class="stat-icon bg-warning bg-opacity-10 text-warning"><i class="bi bi-award-fill"></i></div>
            <div>
                <div class="small text-muted">Kelulusan Passing Grade</div>
                <div class="fs-4 fw-bold text-navy"><?= number_format($passedCount) ?> <span class="fs-6 fw-normal text-success">Lulus</span></div>
                <small class="text-danger"><?= number_format($failedCount) ?> belum memenuhi PG</small>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-bar-chart me-2 text-primary"></i>Rata-Rata Nilai Per Kategori</h6>
            <canvas id="catAvgChart" height="200"></canvas>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-activity me-2 text-primary"></i>Aktivitas Pendaftaran &amp; Try Out</h6>
            <canvas id="activityTrendChart" height="200"></canvas>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-pie-chart me-2 text-success"></i>Rasio Passing Grade</h6>
            <canvas id="passRatioChart" height="200"></canvas>
        </div>
    </div>
</div>

<!-- Recent Tables -->
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card-modern p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-navy mb-0">Peserta Terdaftar Terbaru</h6>
                <a href="<?= e(base_url('admin/participants/index.php')) ?>" class="btn btn-sm btn-outline-primary">Kelola Peserta</a>
            </div>
            <div class="table-responsive">
                <table class="table table-modern table-hover mb-0 small">
                    <thead><tr><th>Nama</th><th>Email</th><th>Ujian</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentParticipants as $p): ?>
                            <tr>
                                <td><div class="fw-semibold"><?= e($p['full_name']) ?></div><small class="text-muted">@<?= e($p['username']) ?></small></td>
                                <td><?= e($p['email']) ?></td>
                                <td><span class="badge badge-soft-primary"><?= (int)$p['exams_done'] ?>x</span></td>
                                <td><span class="badge <?= (int)$p['is_active'] === 1 ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= (int)$p['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3">Aktivitas Terbaru</h6>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($recentActivities as $act): ?>
                    <div class="p-2 rounded-3 bg-light border d-flex justify-content-between align-items-start gap-2 small">
                        <div>
                            <div class="fw-semibold text-navy"><?= e($act['full_name'] ?? 'Sistem') ?> <span class="badge bg-secondary bg-opacity-25 text-dark"><?= e($act['action']) ?></span></div>
                            <div class="text-muted"><?= e($act['description'] ?? '') ?></div>
                        </div>
                        <small class="text-muted text-nowrap"><?= e(date('d/m H:i', strtotime($act['created_at']))) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
<script>
new Chart(document.getElementById('catAvgChart'), {
    type: 'bar',
    data: {
        labels: ['TWK', 'TIU', 'TKP'],
        datasets: [{
            label: 'Rata-Rata Nilai',
            data: [<?= (float)$avgCats['avg_twk'] ?>, <?= (float)$avgCats['avg_tiu'] ?>, <?= (float)$avgCats['avg_tkp'] ?>],
            backgroundColor: ['#2563EB', '#16A34A', '#F59E0B'],
            borderRadius: 8
        }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});

new Chart(document.getElementById('activityTrendChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($examTrend ?: [['tgl' => date('Y-m-d')]], 'tgl')) ?>,
        datasets: [{
            label: 'Try Out Selesai',
            data: <?= json_encode(array_map('intval', array_column($examTrend ?: [['jml' => 0]], 'jml'))) ?>,
            borderColor: '#2563EB',
            backgroundColor: 'rgba(37,99,235,0.1)',
            fill: true,
            tension: 0.35
        }, {
            label: 'Pendaftaran',
            data: <?= json_encode(array_map('intval', array_column($regTrend ?: [['jml' => 0]], 'jml'))) ?>,
            borderColor: '#16A34A',
            tension: 0.35
        }]
    },
    options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});

new Chart(document.getElementById('passRatioChart'), {
    type: 'doughnut',
    data: {
        labels: ['Memenuhi PG', 'Belum Memenuhi'],
        datasets: [{
            data: [<?= $passedCount ?>, <?= $failedCount ?>],
            backgroundColor: ['#16A34A', '#DC2626']
        }]
    },
    options: { plugins: { legend: { position: 'bottom' } } }
});
</script>
