<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;

$categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC')->fetchAll();
$subcategories = $pdo->query('SELECT * FROM subcategories ORDER BY category_id ASC, name ASC')->fetchAll();

$question = [
    'category_id' => 1,
    'subcategory_id' => '',
    'difficulty' => 'Sedang',
    'question_text' => '',
    'image_path' => '',
    'source_reference' => '',
    'is_active' => 1,
    'discussion_text' => '',
    'legal_reference' => '',
];
$opts = [
    'A' => ['text' => '', 'is_correct' => 1, 'weight' => 5],
    'B' => ['text' => '', 'is_correct' => 0, 'weight' => 4],
    'C' => ['text' => '', 'is_correct' => 0, 'weight' => 3],
    'D' => ['text' => '', 'is_correct' => 0, 'weight' => 2],
    'E' => ['text' => '', 'is_correct' => 0, 'weight' => 1],
];

if ($isEdit) {
    $qStmt = $pdo->prepare('SELECT q.*, d.discussion_text, d.legal_reference FROM questions q LEFT JOIN question_discussions d ON d.question_id = q.id WHERE q.id = ?');
    $qStmt->execute([$id]);
    $found = $qStmt->fetch();
    if (!$found) {
        set_flash('danger', 'Soal tidak ditemukan.');
        redirect(base_url('admin/questions/index.php'));
    }
    $question = $found;
    $optRows = $pdo->prepare('SELECT * FROM question_options WHERE question_id = ?');
    $optRows->execute([$id]);
    foreach ($optRows->fetchAll() as $o) {
        $opts[$o['option_label']] = [
            'text' => $o['option_text'],
            'is_correct' => (int)$o['is_correct'],
            'weight' => (float)$o['score_weight'],
        ];
    }
}

$errors = [];
if (is_post()) {
    require_csrf();
    $catId = (int)($_POST['category_id'] ?? 1);
    $subId = !empty($_POST['subcategory_id']) ? (int)$_POST['subcategory_id'] : null;
    $diff = $_POST['difficulty'] ?? 'Sedang';
    $qText = clean_input($_POST['question_text'] ?? '');
    $isActive = !empty($_POST['is_active']) ? 1 : 0;
    $discText = clean_input($_POST['discussion_text'] ?? '');
    $legalRef = clean_input($_POST['legal_reference'] ?? '');
    $correctAns = strtoupper($_POST['correct_answer'] ?? 'A');

    // Cari kode kategori
    $catCode = 'TWK';
    foreach ($categories as $c) {
        if ((int)$c['id'] === $catId) {
            $catCode = $c['code'];
            break;
        }
    }

    $postOpts = [];
    foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
        $txt = clean_input($_POST['opt_' . strtolower($lbl)] ?? '');
        if ($txt === '') {
            $errors[] = "Pilihan $lbl wajib diisi.";
        }
        $w = $catCode === 'TKP'
            ? (float)($_POST['weight_' . strtolower($lbl)] ?? 1)
            : (($correctAns === $lbl) ? 5.0 : 0.0);
        $isCorr = ($catCode === 'TKP') ? ($w >= 5.0 ? 1 : 0) : (($correctAns === $lbl) ? 1 : 0);
        $postOpts[$lbl] = ['text' => $txt, 'is_correct' => $isCorr, 'weight' => $w];
    }

    if ($qText === '') {
        $errors[] = 'Teks pertanyaan wajib diisi.';
    }

    $imagePath = $question['image_path'] ?? '';
    if (!empty($_POST['remove_image'])) {
        $imagePath = '';
    }
    if (!empty($_FILES['question_image']['name'])) {
        $up = handle_image_upload($_FILES['question_image'], 'questions');
        if (!$up['ok']) {
            $errors[] = $up['error'];
        } else {
            $imagePath = $up['path'];
        }
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            if ($isEdit) {
                $pdo->prepare('UPDATE questions SET category_id=?, subcategory_id=?, difficulty=?, question_text=?, image_path=?, source_reference=?, is_active=? WHERE id=?')
                    ->execute([$catId, $subId, $diff, $qText, $imagePath ?: null, $legalRef ?: null, $isActive, $id]);
                $qIdTarget = $id;
                $pdo->prepare('DELETE FROM question_options WHERE question_id = ?')->execute([$qIdTarget]);
            } else {
                $pdo->prepare('INSERT INTO questions (category_id, subcategory_id, difficulty, question_text, image_path, source_reference, is_active, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$catId, $subId, $diff, $qText, $imagePath ?: null, $legalRef ?: null, $isActive, (int)$admin['id']]);
                $qIdTarget = (int)$pdo->lastInsertId();
            }

            $insOpt = $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, is_correct, score_weight) VALUES (?, ?, ?, ?, ?)');
            foreach ($postOpts as $lbl => $o) {
                $insOpt->execute([$qIdTarget, $lbl, $o['text'], $o['is_correct'], $o['weight']]);
            }

            $pdo->prepare('INSERT INTO question_discussions (question_id, discussion_text, legal_reference) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE discussion_text=VALUES(discussion_text), legal_reference=VALUES(legal_reference)')
                ->execute([$qIdTarget, $discText ?: 'Pembahasan belum ditambahkan.', $legalRef ?: null]);

            $pdo->commit();
            log_activity((int)$admin['id'], $isEdit ? 'edit_question' : 'add_question', 'questions', $qIdTarget, ($isEdit ? 'Mengedit' : 'Menambahkan') . " soal $catCode #$qIdTarget");
            set_flash('success', 'Soal berhasil disimpan ke Bank Soal.');
            redirect(base_url('admin/questions/index.php'));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $errors[] = 'Gagal menyimpan soal ke database.';
        }
    }
    $question['category_id'] = $catId;
    $question['subcategory_id'] = $subId;
    $question['difficulty'] = $diff;
    $question['question_text'] = $qText;
    $question['is_active'] = $isActive;
    $question['discussion_text'] = $discText;
    $question['legal_reference'] = $legalRef;
    $opts = $postOpts;
}

$pageTitle = $isEdit ? 'Edit Soal #' . $id : 'Tambah Soal Baru';
$pageSubtitle = 'Form input soal TWK, TIU, atau TKP beserta pembahasan';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="mb-3">
    <a href="<?= e(base_url('admin/questions/index.php')) ?>" class="btn btn-sm btn-light border"><i class="bi bi-arrow-left me-1"></i>Kembali ke Bank Soal</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger small rounded-3"><ul class="mb-0 ps-3"><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" id="questionForm" class="card-modern p-4">
    <?= csrf_field() ?>
    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <label class="form-label small fw-semibold">Kategori Utama</label>
            <select name="category_id" id="catSelect" class="form-select" required>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" data-code="<?= e($c['code']) ?>" <?= (int)$question['category_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                        <?= e($c['code']) ?> — <?= e($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold">Subkategori Materi</label>
            <select name="subcategory_id" id="subcatSelect" class="form-select">
                <option value="">-- Pilih Subkategori --</option>
                <?php foreach ($subcategories as $sc): ?>
                    <option value="<?= (int)$sc['id'] ?>" data-cat="<?= (int)$sc['category_id'] ?>" <?= (int)$question['subcategory_id'] === (int)$sc['id'] ? 'selected' : '' ?>>
                        <?= e($sc['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold">Tingkat Kesulitan</label>
            <select name="difficulty" class="form-select">
                <?php foreach (['Mudah', 'Sedang', 'Sulit', 'HOTS'] as $lvl): ?>
                    <option value="<?= $lvl ?>" <?= $question['difficulty'] === $lvl ? 'selected' : '' ?>><?= $lvl ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex align-items-end">
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" name="is_active" id="isActiveSwitch" value="1" <?= (int)$question['is_active'] === 1 ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold" for="isActiveSwitch">Aktif</label>
            </div>
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label small fw-semibold">Pertanyaan</label>
        <textarea name="question_text" id="qText" class="form-control" rows="4" required><?= e($question['question_text']) ?></textarea>
    </div>

    <div class="mb-4">
        <label class="form-label small fw-semibold">Gambar Pendukung Soal (Opsional, JPG/PNG/WEBP max 2MB)</label>
        <input type="file" name="question_image" class="form-control form-control-sm" accept="image/*">
        <?php if (!empty($question['image_path'])): ?>
            <div class="mt-2 d-flex align-items-center gap-3">
                <img src="<?= e(asset_url($question['image_path'])) ?>" style="max-height: 90px;" class="rounded border">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rmImg">
                    <label class="form-check-label small text-danger" for="rmImg">Hapus gambar saat ini</label>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <h6 class="fw-bold text-navy mb-3">Pilihan Jawaban &amp; Penilaian</h6>
    <div id="twkTiuHelp" class="alert alert-light border small py-2 mb-3">
        Untuk <strong>TWK / TIU</strong>, pilih satu <strong>Kunci Jawaban Benar</strong> (bernilai 5 poin, selain itu 0 poin).
    </div>
    <div id="tkpHelp" class="alert alert-warning bg-opacity-10 border-warning small py-2 mb-3 d-none">
        Untuk <strong>TKP</strong>, atur <strong>Bobot Nilai (1–5)</strong> masing-masing opsi sesuai kunci penilaian perilaku profesional.
    </div>

    <?php foreach (['A', 'B', 'C', 'D', 'E'] as $lbl):
        $o = $opts[$lbl];
    ?>
        <div class="row g-2 align-items-center mb-2">
            <div class="col-auto">
                <span class="badge bg-navy px-2 py-2" style="width: 32px;"><?= $lbl ?></span>
            </div>
            <div class="col">
                <input type="text" name="opt_<?= strtolower($lbl) ?>" id="opt_<?= $lbl ?>" class="form-control form-control-sm" value="<?= e($o['text']) ?>" placeholder="Teks pilihan <?= $lbl ?>" required>
            </div>
            <div class="col-auto key-radio-col">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="correct_answer" id="key_<?= $lbl ?>" value="<?= $lbl ?>" <?= (int)$o['is_correct'] === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="key_<?= $lbl ?>">Kunci Benar</label>
                </div>
            </div>
            <div class="col-auto tkp-weight-col d-none" style="width: 120px;">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Bobot</span>
                    <input type="number" name="weight_<?= strtolower($lbl) ?>" id="weight_<?= $lbl ?>" class="form-control" min="0" max="5" step="1" value="<?= (int)$o['weight'] ?>">
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="row g-3 mt-3">
        <div class="col-md-8">
            <label class="form-label small fw-semibold">Pembahasan Soal</label>
            <textarea name="discussion_text" id="discText" class="form-control" rows="3" placeholder="Jelaskan konsep jawaban benar (TWK/TIU) atau alasan bobot setiap opsi (TKP)"><?= e($question['discussion_text']) ?></textarea>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold">Referensi Hukum / Sumber (Opsional)</label>
            <input type="text" name="legal_reference" class="form-control" value="<?= e($question['legal_reference']) ?>" placeholder="Contoh: UUD 1945 Pasal 27 Ayat (3)">
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
        <button type="button" class="btn btn-outline-info" id="btnPreviewDraft" data-bs-toggle="modal" data-bs-target="#draftPreviewModal">
            <i class="bi bi-eye me-1"></i> Preview Sebelum Publikasi
        </button>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Simpan Soal</button>
    </div>
</form>

<div class="modal fade" id="draftPreviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-navy text-white">
                <h6 class="modal-title fw-bold">Preview Soal Sebelum Dipublikasikan</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="draftPreviewBody"></div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
<script>
const catSel = document.getElementById('catSelect');
const subSel = document.getElementById('subcatSelect');

function syncCategoryMode() {
    const selectedOpt = catSel.options[catSel.selectedIndex];
    const code = selectedOpt.dataset.code;
    const catId = selectedOpt.value;
    const isTkp = code === 'TKP';

    document.querySelectorAll('.key-radio-col').forEach(el => el.classList.toggle('d-none', isTkp));
    document.querySelectorAll('.tkp-weight-col').forEach(el => el.classList.toggle('d-none', !isTkp));
    document.getElementById('twkTiuHelp').classList.toggle('d-none', isTkp);
    document.getElementById('tkpHelp').classList.toggle('d-none', !isTkp);

    Array.from(subSel.options).forEach(opt => {
        if (!opt.value) return;
        opt.hidden = opt.dataset.cat !== catId;
    });
    if (subSel.selectedOptions[0] && subSel.selectedOptions[0].hidden) {
        subSel.value = '';
    }
}
catSel.addEventListener('change', syncCategoryMode);
syncCategoryMode();

document.getElementById('btnPreviewDraft').addEventListener('click', () => {
    const code = catSel.options[catSel.selectedIndex].dataset.code;
    const q = document.getElementById('qText').value;
    const disc = document.getElementById('discText').value;
    let html = `<span class="badge bg-primary mb-2">${code}</span><p class="fw-medium mb-3">${q.replace(/\n/g, '<br>')}</p><div class="d-grid gap-2 mb-3">`;
    ['A','B','C','D','E'].forEach(l => {
        const txt = document.getElementById('opt_' + l).value;
        let badge = '';
        if (code === 'TKP') {
            badge = `<span class="badge bg-warning text-dark ms-auto">Bobot ${document.getElementById('weight_' + l).value}</span>`;
        } else if (document.getElementById('key_' + l).checked) {
            badge = `<span class="badge bg-success ms-auto">Kunci Benar</span>`;
        }
        html += `<div class="p-2 border rounded d-flex align-items-center gap-2"><strong>${l}.</strong> <span>${txt}</span> ${badge}</div>`;
    });
    html += `</div>`;
    if (disc) html += `<div class="alert alert-info small mb-0"><strong>Pembahasan:</strong><br>${disc}</div>`;
    document.getElementById('draftPreviewBody').innerHTML = html;
});
</script>
