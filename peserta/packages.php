<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

// Mulai atau lanjutkan sesi ujian CAT via POST
if (is_post()) {
    require_csrf();
    $pkgId = (int)($_POST['package_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM tryout_packages WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$pkgId]);
    $pkg = $stmt->fetch();

    if (!$pkg) {
        set_flash('danger', 'Paket try out tidak tersedia.');
        redirect(base_url('peserta/packages.php'));
    }

    $now = time();
    if (!empty($pkg['start_date']) && $now < strtotime($pkg['start_date'])) {
        set_flash('warning', 'Paket try out ini belum dibuka.');
        redirect(base_url('peserta/packages.php'));
    }
    if (!empty($pkg['end_date']) && $now > strtotime($pkg['end_date'])) {
        set_flash('warning', 'Periode paket try out ini telah berakhir.');
        redirect(base_url('peserta/packages.php'));
    }

    // Cek apakah sudah ada sesi in_progress yang belum expired
    $existStmt = $pdo->prepare("SELECT * FROM exam_sessions WHERE user_id = ? AND package_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1");
    $existStmt->execute([$uid, $pkgId]);
    $existing = $existStmt->fetch();

    if ($existing) {
        if (strtotime($existing['expires_at']) <= $now) {
            finalize_exam_session($pdo, (int)$existing['id'], true);
        } else {
            redirect(base_url('peserta/exam.php?session_id=' . (int)$existing['id']));
        }
    }

    // Ambil daftar soal paket dari tryout_package_questions, atau fallback otomatis dari bank soal
    $qStmt = $pdo->prepare("
        SELECT q.id, c.code AS cat_code
        FROM tryout_package_questions pq
        JOIN questions q ON q.id = pq.question_id AND q.is_active = 1
        JOIN categories c ON c.id = q.category_id
        WHERE pq.package_id = ?
        ORDER BY pq.sort_order ASC
    ");
    $qStmt->execute([$pkgId]);
    $pkgQuestions = $qStmt->fetchAll();

    if (empty($pkgQuestions)) {
        // Fallback pilih otomatis sesuai kuota
        $pick = static function (string $cat, int $limit) use ($pdo): array {
            if ($limit <= 0) return [];
            $st = $pdo->prepare('SELECT q.id, c.code AS cat_code FROM questions q JOIN categories c ON c.id = q.category_id WHERE c.code = ? AND q.is_active = 1 ORDER BY RAND() LIMIT ?');
            $st->bindValue(1, $cat);
            $st->bindValue(2, $limit, PDO::PARAM_INT);
            $st->execute();
            return $st->fetchAll();
        };
        $pkgQuestions = array_merge(
            $pick('TWK', (int)$pkg['twk_count']),
            $pick('TIU', (int)$pkg['tiu_count']),
            $pick('TKP', (int)$pkg['tkp_count'])
        );
    }

    if (empty($pkgQuestions)) {
        set_flash('danger', 'Paket belum memiliki soal aktif.');
        redirect(base_url('peserta/packages.php'));
    }

    // Kelompokkan TWK -> TIU -> TKP, acak di dalam kategori jika randomize_questions = 1
    $byCat = ['TWK' => [], 'TIU' => [], 'TKP' => []];
    foreach ($pkgQuestions as $pq) {
        $byCat[$pq['cat_code']][] = (int)$pq['id'];
    }
    if ((int)$pkg['randomize_questions'] === 1) {
        foreach ($byCat as &$list) {
            shuffle($list);
        }
        unset($list);
    }
    $orderedIds = array_merge($byCat['TWK'], $byCat['TIU'], $byCat['TKP']);

    $startedAt = date('Y-m-d H:i:s', $now);
    $expiresAt = date('Y-m-d H:i:s', $now + ((int)$pkg['duration_minutes'] * 60));
    $token = hash('sha256', $uid . '|' . $pkgId . '|' . bin2hex(random_bytes(16)));

    $ins = $pdo->prepare('
        INSERT INTO exam_sessions (user_id, package_id, session_token, status, started_at, expires_at, current_question_index, question_order_json, ip_address, user_agent)
        VALUES (?, ?, ?, "in_progress", ?, ?, 0, ?, ?, ?)
    ');
    $ins->execute([
        $uid,
        $pkgId,
        $token,
        $startedAt,
        $expiresAt,
        json_encode($orderedIds),
        get_client_ip(),
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250),
    ]);
    $newSessionId = (int)$pdo->lastInsertId();
    log_activity($uid, 'start_exam', 'exam_sessions', $newSessionId, 'Memulai ujian paket: ' . $pkg['title']);

    redirect(base_url('peserta/exam.php?session_id=' . $newSessionId));
}

$typeFilter = $_GET['type'] ?? '';
$where = ['is_active = 1'];
$params = [];
if ($typeFilter !== '') {
    $where[] = 'package_type = ?';
    $params[] = $typeFilter;
}

$stmt = $pdo->prepare('SELECT * FROM tryout_packages WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC');
$stmt->execute($params);
$packages = $stmt->fetchAll();

// Cek sesi aktif per paket
$actStmt = $pdo->prepare("SELECT package_id, id FROM exam_sessions WHERE user_id = ? AND status = 'in_progress' AND expires_at > NOW()");
$actStmt->execute([$uid]);
$activeByPkg = $actStmt->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Paket & Daftar Try Out';
$pageSubtitle = 'Pilih paket simulasi CAT CPNS yang ingin Anda kerjakan';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="<?= e(base_url('peserta/packages.php')) ?>" class="btn btn-sm <?= $typeFilter === '' ? 'btn-primary' : 'btn-light border' ?>">Semua Paket</a>
    <a href="?type=SKD_LENGKAP" class="btn btn-sm <?= $typeFilter === 'SKD_LENGKAP' ? 'btn-primary' : 'btn-light border' ?>">SKD Lengkap</a>
    <a href="?type=TWK" class="btn btn-sm <?= $typeFilter === 'TWK' ? 'btn-primary' : 'btn-light border' ?>">Fokus TWK</a>
    <a href="?type=TIU" class="btn btn-sm <?= $typeFilter === 'TIU' ? 'btn-primary' : 'btn-light border' ?>">Fokus TIU</a>
    <a href="?type=TKP" class="btn btn-sm <?= $typeFilter === 'TKP' ? 'btn-primary' : 'btn-light border' ?>">Fokus TKP</a>
</div>

<div class="row g-4">
    <?php foreach ($packages as $pkg):
        $hasActive = isset($activeByPkg[$pkg['id']]);
    ?>
        <div class="col-md-6 col-xl-4">
            <div class="card-modern p-4 h-100 d-flex flex-column hover-lift">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge badge-soft-primary"><?= e($pkg['package_type']) ?></span>
                    <span class="badge bg-light text-dark border"><?= e($pkg['difficulty']) ?></span>
                </div>
                <h5 class="fw-bold text-navy mb-2"><?= e($pkg['title']) ?></h5>
                <p class="small text-muted flex-grow-1"><?= e($pkg['description']) ?></p>

                <div class="bg-light rounded-3 p-3 small mb-3">
                    <div class="d-flex justify-content-between mb-1"><span>Jumlah Soal</span><strong><?= (int)$pkg['total_questions'] ?> Soal</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Komposisi</span><span>TWK <?= (int)$pkg['twk_count'] ?> • TIU <?= (int)$pkg['tiu_count'] ?> • TKP <?= (int)$pkg['tkp_count'] ?></span></div>
                    <div class="d-flex justify-content-between"><span>Durasi Ujian</span><strong><?= (int)$pkg['duration_minutes'] ?> Menit</strong></div>
                </div>

                <?php if ($hasActive): ?>
                    <a href="<?= e(base_url('peserta/exam.php?session_id=' . (int)$activeByPkg[$pkg['id']])) ?>" class="btn btn-warning w-100 fw-semibold">
                        <i class="bi bi-play-fill me-1"></i>Lanjutkan Ujian Berjalan
                    </a>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="package_id" value="<?= (int)$pkg['id'] ?>">
                        <button type="submit" class="btn btn-primary w-100 fw-semibold">
                            <i class="bi bi-pc-display me-1"></i>Mulai Simulasi CAT
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
