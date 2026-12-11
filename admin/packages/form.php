<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$pgDefault = get_passing_grade_config($pdo);

$pkg = [
    'title' => '',
    'description' => '',
    'package_type' => 'SKD_LENGKAP',
    'difficulty' => 'Campuran',
    'twk_count' => 30,
    'tiu_count' => 35,
    'tkp_count' => 45,
    'duration_minutes' => 100,
    'passing_twk' => $pgDefault['TWK']['min_score'],
    'passing_tiu' => $pgDefault['TIU']['min_score'],
    'passing_tkp' => $pgDefault['TKP']['min_score'],
    'start_date' => date('Y-m-d\T00:00'),
    'end_date' => date('Y-m-d\T23:59', strtotime('+1 year')),
    'is_active' => 1,
    'randomize_questions' => 1,
    'randomize_options' => 0,
    'discussion_release_mode' => 'immediate',
    'is_discussion_published' => 1,
    'certificate_mode' => 'all',
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM tryout_packages WHERE id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        set_flash('danger', 'Paket try out tidak ditemukan.');
        redirect(base_url('admin/packages/index.php'));
    }
    $pkg = $found;
    $pkg['start_date'] = $found['start_date'] ? date('Y-m-d\TH:i', strtotime($found['start_date'])) : '';
    $pkg['end_date'] = $found['end_date'] ? date('Y-m-d\TH:i', strtotime($found['end_date'])) : '';
}

$errors = [];
if (is_post()) {
    require_csrf();
    $title = clean_input($_POST['title'] ?? '');
    $desc = clean_input($_POST['description'] ?? '');
    $type = $_POST['package_type'] ?? 'SKD_LENGKAP';
    $diff = $_POST['difficulty'] ?? 'Campuran';
    $twkCnt = max(0, (int)($_POST['twk_count'] ?? 0));
    $tiuCnt = max(0, (int)($_POST['tiu_count'] ?? 0));
    $tkpCnt = max(0, (int)($_POST['tkp_count'] ?? 0));
    $totalQ = $twkCnt + $tiuCnt + $tkpCnt;
    $durMin = max(5, (int)($_POST['duration_minutes'] ?? 100));
    $pgTwk = (float)($_POST['passing_twk'] ?? 60);
    $pgTiu = (float)($_POST['passing_tiu'] ?? 70);
    $pgTkp = (float)($_POST['passing_tkp'] ?? 90);
    $startDate = !empty($_POST['start_date']) ? date('Y-m-d H:i:s', strtotime($_POST['start_date'])) : null;
    $endDate = !empty($_POST['end_date']) ? date('Y-m-d H:i:s', strtotime($_POST['end_date'])) : null;
    $isActive = !empty($_POST['is_active']) ? 1 : 0;
    $randQ = !empty($_POST['randomize_questions']) ? 1 : 0;
    $randO = !empty($_POST['randomize_options']) ? 1 : 0;
    $discMode = $_POST['discussion_release_mode'] ?? 'immediate';
    $discPub = ($discMode === 'immediate' || !empty($_POST['is_discussion_published'])) ? 1 : 0;
    $certMode = $_POST['certificate_mode'] ?? 'all';
    $autoAssign = !empty($_POST['auto_assign_questions']);

    if ($title === '' || $totalQ <= 0) {
        $errors[] = 'Nama paket dan jumlah soal minimal 1 wajib diisi.';
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            if ($isEdit) {
                $pdo->prepare('UPDATE tryout_packages SET title=?, description=?, package_type=?, difficulty=?, twk_count=?, tiu_count=?, tkp_count=?, total_questions=?, duration_minutes=?, passing_twk=?, passing_tiu=?, passing_tkp=?, start_date=?, end_date=?, is_active=?, randomize_questions=?, randomize_options=?, discussion_release_mode=?, is_discussion_published=?, certificate_mode=? WHERE id=?')
                    ->execute([$title, $desc, $type, $diff, $twkCnt, $tiuCnt, $tkpCnt, $totalQ, $durMin, $pgTwk, $pgTiu, $pgTkp, $startDate, $endDate, $isActive, $randQ, $randO, $discMode, $discPub, $certMode, $id]);
                $pkgTarget = $id;
            } else {
                $slug = slugify($title) . '-' . substr(uniqid(), -4);
                $pdo->prepare('INSERT INTO tryout_packages (title, slug, description, package_type, difficulty, twk_count, tiu_count, tkp_count, total_questions, duration_minutes, passing_twk, passing_tiu, passing_tkp, start_date, end_date, is_active, randomize_questions, randomize_options, discussion_release_mode, is_discussion_published, certificate_mode, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$title, $slug, $desc, $type, $diff, $twkCnt, $tiuCnt, $tkpCnt, $totalQ, $durMin, $pgTwk, $pgTiu, $pgTkp, $startDate, $endDate, $isActive, $randQ, $randO, $discMode, $discPub, $certMode, (int)$admin['id']]);
                $pkgTarget = (int)$pdo->lastInsertId();
            }

            if ($autoAssign || !$isEdit) {
                $pdo->prepare('DELETE FROM tryout_package_questions WHERE package_id = ?')->execute([$pkgTarget]);
                $pickByCat = static function (string $catCode, int $limit) use ($pdo): array {
                    if ($limit <= 0) return [];
                    $st = $pdo->prepare('SELECT q.id FROM questions q JOIN categories c ON c.id = q.category_id WHERE c.code = ? AND q.is_active = 1 ORDER BY RAND() LIMIT ?');
                    $st->bindValue(1, $catCode);
                    $st->bindValue(2, $limit, PDO::PARAM_INT);
                    $st->execute();
                    return $st->fetchAll(PDO::FETCH_COLUMN);
                };
                $picked = array_merge($pickByCat('TWK', $twkCnt), $pickByCat('TIU', $tiuCnt), $pickByCat('TKP', $tkpCnt));
                $insLink = $pdo->prepare('INSERT INTO tryout_package_questions (package_id, question_id, sort_order) VALUES (?, ?, ?)');
                $ord = 1;
                foreach ($picked as $qid) {
                    $insLink->execute([$pkgTarget, (int)$qid, $ord++]);
                }
            }

            $pdo->commit();
            log_activity((int)$admin['id'], $isEdit ? 'edit_package' : 'create_package', 'tryout_packages', $pkgTarget, 'Menyimpan paket try out: ' . $title);
            set_flash('success', 'Paket try out berhasil disimpan.');
            redirect(base_url('admin/packages/index.php'));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            $errors[] = 'Gagal menyimpan paket try out.';
        }
    }
}

$pageTitle = $isEdit ? 'Edit Paket Try Out' : 'Buat Paket Try Out Baru';
$pageSubtitle = 'Atur komposisi soal TWK, TIU, TKP, durasi, dan passing grade';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="mb-3">
    <a href="<?= e(base_url('admin/packages/index.php')) ?>" class="btn btn-sm btn-light border"><i class="bi bi-arrow-left me-1"></i>Kembali ke Paket Try Out</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger small rounded-3"><ul class="mb-0 ps-3"><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div>
<?php endif; ?>

<form method="POST" class="card-modern p-4">
    <?= csrf_field() ?>
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label small fw-semibold">Nama Paket Try Out</label>
            <input type="text" name="title" class="form-control" value="<?= e($pkg['title']) ?>" required>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold">Jenis Paket</label>
            <select name="package_type" class="form-select">
                <?php foreach (['SKD_LENGKAP' => 'Try Out SKD Lengkap', 'TWK' => 'Try Out TWK', 'TIU' => 'Try Out TIU', 'TKP' => 'Try Out TKP', 'LATIHAN_MATERI' => 'Latihan per Materi', 'SIMULASI_PENUH' => 'Simulasi CAT Penuh'] as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $pkg['package_type'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold">Tingkat Kesulitan</label>
            <select name="difficulty" class="form-select">
                <?php foreach (['Campuran', 'Mudah', 'Sedang', 'Sulit', 'HOTS'] as $d): ?>
                    <option value="<?= $d ?>" <?= $pkg['difficulty'] === $d ? 'selected' : '' ?>><?= $d ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label small fw-semibold">Deskripsi</label>
        <textarea name="description" class="form-control" rows="2"><?= e($pkg['description']) ?></textarea>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><label class="form-label small fw-semibold">Jumlah Soal TWK</label><input type="number" name="twk_count" class="form-control" min="0" value="<?= (int)$pkg['twk_count'] ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small fw-semibold">Jumlah Soal TIU</label><input type="number" name="tiu_count" class="form-control" min="0" value="<?= (int)$pkg['tiu_count'] ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small fw-semibold">Jumlah Soal TKP</label><input type="number" name="tkp_count" class="form-control" min="0" value="<?= (int)$pkg['tkp_count'] ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small fw-semibold">Durasi (Menit)</label><input type="number" name="duration_minutes" class="form-control" min="5" value="<?= (int)$pkg['duration_minutes'] ?>"></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Passing Grade TWK</label><input type="number" step="0.5" name="passing_twk" class="form-control" value="<?= (float)$pkg['passing_twk'] ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Passing Grade TIU</label><input type="number" step="0.5" name="passing_tiu" class="form-control" value="<?= (float)$pkg['passing_tiu'] ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Passing Grade TKP</label><input type="number" step="0.5" name="passing_tkp" class="form-control" value="<?= (float)$pkg['passing_tkp'] ?>"></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Mulai</label><input type="datetime-local" name="start_date" class="form-control" value="<?= e($pkg['start_date']) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Berakhir</label><input type="datetime-local" name="end_date" class="form-control" value="<?= e($pkg['end_date']) ?>"></div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold">Rilis Pembahasan</label>
            <select name="discussion_release_mode" class="form-select">
                <option value="immediate" <?= $pkg['discussion_release_mode'] === 'immediate' ? 'selected' : '' ?>>Langsung setelah ujian selesai</option>
                <option value="after_package_end" <?= $pkg['discussion_release_mode'] === 'after_package_end' ? 'selected' : '' ?>>Setelah periode paket berakhir</option>
                <option value="manual" <?= $pkg['discussion_release_mode'] === 'manual' ? 'selected' : '' ?>>Manual dipublikasikan admin</option>
            </select>
        </div>
    </div>

    <div class="row g-3 mb-4 align-items-center">
        <div class="col-md-4">
            <label class="form-label small fw-semibold">Ketentuan Sertifikat</label>
            <select name="certificate_mode" class="form-select">
                <option value="all" <?= $pkg['certificate_mode'] === 'all' ? 'selected' : '' ?>>Seluruh peserta yang selesai</option>
                <option value="passed_only" <?= $pkg['certificate_mode'] === 'passed_only' ? 'selected' : '' ?>>Hanya peserta memenuhi Passing Grade</option>
                <option value="none" <?= $pkg['certificate_mode'] === 'none' ? 'selected' : '' ?>>Tidak diterbitkan sertifikat</option>
            </select>
        </div>
        <div class="col-md-8 d-flex flex-wrap gap-4 pt-3">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="swAct" <?= (int)$pkg['is_active'] === 1 ? 'checked' : '' ?>><label class="form-check-label small" for="swAct">Paket Aktif</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="randomize_questions" value="1" id="swRQ" <?= (int)$pkg['randomize_questions'] === 1 ? 'checked' : '' ?>><label class="form-check-label small" for="swRQ">Acak Urutan Soal</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="randomize_options" value="1" id="swRO" <?= (int)$pkg['randomize_options'] === 1 ? 'checked' : '' ?>><label class="form-check-label small" for="swRO">Acak Opsi Jawaban</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="auto_assign_questions" value="1" id="swAuto" <?= !$isEdit ? 'checked' : '' ?>><label class="form-check-label small text-primary fw-semibold" for="swAuto">Pilih Ulang Soal Otomatis dari Bank Soal</label></div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 pt-3 border-top">
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Simpan Paket Try Out</button>
    </div>
</form>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
