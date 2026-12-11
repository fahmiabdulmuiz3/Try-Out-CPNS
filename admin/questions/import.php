<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../helpers/QuestionImporter.php';
$admin = require_role('admin');
$pdo = getDB();

// Download Template File Soal
if (isset($_GET['template'])) {
    $tpl = $_GET['template'];
    if ($tpl === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="template_soal_cpns.csv"');
        echo "\xEF\xBB\xBF";
        echo "category,subcategory,difficulty,question_text,option_a,option_b,option_c,option_d,option_e,correct_answer,bobot_a,bobot_b,bobot_c,bobot_d,bobot_e,discussion,legal_reference\n";
        echo "TWK,Pilar Negara,Sedang,\"Semboyan Bhinneka Tunggal Ika diambil dari kitab Sutasoma karya?\",Mpu Tantular,Mpu Prapanca,Mpu Sedah,Mpu Panuluh,Mpu Kanwa,A,5,0,0,0,0,\"Bhinneka Tunggal Ika berasal dari Kakawin Sutasoma karya Mpu Tantular.\",PP No. 66 Tahun 1951\n";
        echo "TIU,Deret Angka,Sedang,\"Lanjutkan deret berikut: 2, 6, 12, 20, 30, ...\",38,40,42,44,46,C,0,0,5,0,0,\"Selisih bertingkat +4, +6, +8, +10, +12 -> 30 + 12 = 42.\",Pola Bilangan\n";
        echo "TKP,Pelayanan Publik,HOTS,\"Seorang pemohon kebingungan mengisi formulir online di ruang tunggu. Sikap Anda?\",Membantu mengarahkan dengan ramah,Menyuruh baca panduan sendiri,Meminta satpam membantu,Membiarkan saja,Menolak membantu karena bukan tugas loket,A,5,3,4,1,2,\"Pelayanan prima mengutamakan bantuan aktif dan ramah kepada masyarakat.\",UU No. 25 Tahun 2009\n";
        exit;
    }
    if ($tpl === 'xlsx') {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="template_soal_cpns.xlsx"');
        echo QuestionImporter::outputSampleXlsx();
        exit;
    }
    if ($tpl === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="template_soal_cpns.json"');
        echo json_encode([
            [
                'category' => 'TIU',
                'subcategory' => 'Silogisme',
                'difficulty' => 'Sedang',
                'question_text' => 'Semua ASN wajib menjaga netralitas. Budi adalah ASN. Simpulan yang tepat adalah...',
                'option_a' => 'Budi wajib menjaga netralitas',
                'option_b' => 'Budi tidak perlu menjaga netralitas',
                'option_c' => 'Sebagian ASN bukan Budi',
                'option_d' => 'Budi bukan ASN',
                'option_e' => 'Tidak dapat disimpulkan',
                'correct_answer' => 'A',
                'discussion' => 'Modus Ponens: jika semua ASN wajib menjaga netralitas dan Budi adalah ASN, maka Budi wajib menjaga netralitas.',
                'legal_reference' => 'Logika Silogisme',
            ]
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($tpl === 'txt') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="template_soal_cpns.txt"');
        echo "[TWK]\n";
        echo "1. Lambang negara Indonesia adalah Garuda Pancasila yang diatur dalam UUD 1945 pasal...\n";
        echo "A. Pasal 35\nB. Pasal 36\nC. Pasal 36A\nD. Pasal 36B\nE. Pasal 36C\n";
        echo "Kunci: C\nSubkategori: UUD 1945\nKesulitan: Mudah\nPembahasan: Pasal 36A UUD 1945 mengatur Lambang Negara ialah Garuda Pancasila dengan semboyan Bhinneka Tunggal Ika.\n\n";
        echo "[TIU]\n";
        echo "2. Jika 3x + 5 = 20, maka nilai 2x adalah...\n";
        echo "A. 5\nB. 8\nC. 10\nD. 12\nE. 15\n";
        echo "Kunci: C\nSubkategori: Aritmetika\nKesulitan: Mudah\nPembahasan: 3x = 15 maka x = 5, sehingga 2x = 10.\n\n";
        echo "[TKP]\n";
        echo "3. Rekan kerja kesulitan memahami sistem aplikasi baru kantor. Sikap Anda?\n";
        echo "A. Membantu mengajari langkah penggunaannya hingga paham\n";
        echo "B. Memberikan tautan panduan resmi\n";
        echo "C. Menyarankan bertanya ke tim IT\n";
        echo "D. Membiarkannya belajar sendiri\n";
        echo "E. Mengambil alih pekerjaannya tanpa mengajari\n";
        echo "Bobot: A=5, B=4, C=3, D=1, E=2\nSubkategori: Teknologi Informasi dan Komunikasi\nKesulitan: Sedang\nPembahasan: Kolaborasi dan transfer pengetahuan digital (nilai 5) mempercepat adaptasi tim.\n";
        exit;
    }
}

$previewData = null;
$parseErrors = [];

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    // Langkah 1: Upload & Parse Preview
    if ($action === 'upload_preview') {
        if (empty($_FILES['question_file']['name'])) {
            set_flash('danger', 'Silakan pilih file soal terlebih dahulu.');
            redirect(base_url('admin/questions/import.php'));
        }

        $file = $_FILES['question_file'];
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 10485760) {
            set_flash('danger', 'File gagal diunggah atau ukurannya melebihi 10 MB.');
            redirect(base_url('admin/questions/import.php'));
        }

        $origName = $file['name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $defaultCat = $_POST['default_category'] ?? 'CAMPURAN';
        $defaultDiff = $_POST['default_difficulty'] ?? 'Sedang';

        $targetDir = UPLOAD_PATH . '/question_files';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $storedName = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $storedPath = $targetDir . '/' . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $storedPath)) {
            set_flash('danger', 'Gagal menyimpan file unggahan ke server.');
            redirect(base_url('admin/questions/import.php'));
        }

        $parsed = QuestionImporter::parseFile($storedPath, $origName, $defaultCat, $defaultDiff);

        if ($parsed['archive_only']) {
            // Simpan PDF sebagai arsip dokumen bank soal
            $stmt = $pdo->prepare('INSERT INTO question_imports (uploaded_by, original_filename, stored_filename, file_type, file_size, category_code, imported_count, failed_count, status, notes) VALUES (?, ?, ?, ?, ?, ?, 0, 0, "archived_only", ?)');
            $stmt->execute([(int)$admin['id'], $origName, $storedName, $ext, (int)$file['size'], $defaultCat, 'File dokumen PDF disimpan sebagai arsip referensi bank soal.']);
            log_activity((int)$admin['id'], 'upload_question_file', 'question_imports', (int)$pdo->lastInsertId(), 'Mengunggah arsip file soal: ' . $origName);
            set_flash('info', 'File PDF "' . $origName . '" berhasil disimpan ke Arsip Dokumen Soal. Untuk import otomatis langsung ke butir soal CAT, gunakan format CSV, XLSX, DOCX, JSON, atau TXT.');
            redirect(base_url('admin/questions/import.php'));
        }

        $_SESSION['pending_question_import'] = [
            'original_filename' => $origName,
            'stored_filename' => $storedName,
            'file_type' => $ext,
            'file_size' => (int)$file['size'],
            'category_code' => $defaultCat,
            'rows' => $parsed['rows'],
            'errors' => $parsed['errors'],
        ];
        $previewData = $_SESSION['pending_question_import'];
        $parseErrors = $parsed['errors'];
    }

    // Langkah 2: Konfirmasi Import ke Database
    if ($action === 'confirm_import') {
        $pending = $_SESSION['pending_question_import'] ?? null;
        if (!$pending || empty($pending['rows'])) {
            set_flash('danger', 'Tidak ada data preview soal yang siap diimpor.');
            redirect(base_url('admin/questions/import.php'));
        }

        // Terapkan pilihan kunci jawaban yang diubah admin di tabel preview
        $postedKeys = $_POST['keys'] ?? [];
        if (is_array($postedKeys)) {
            foreach ($pending['rows'] as $idx => &$row) {
                if (($row['category'] ?? '') !== 'TKP' && isset($postedKeys[$idx])) {
                    $chosen = strtoupper(trim((string)$postedKeys[$idx]));
                    if (in_array($chosen, ['A', 'B', 'C', 'D', 'E'], true)) {
                        $row['correct_answer'] = $chosen;
                        $row['weights'] = ['A' => 0.0, 'B' => 0.0, 'C' => 0.0, 'D' => 0.0, 'E' => 0.0];
                        $row['weights'][$chosen] = 5.0;
                    }
                }
            }
            unset($row);
        }

        $result = QuestionImporter::insertQuestions($pdo, $pending['rows'], (int)$admin['id']);
        $totalFailed = $result['failed'] + count($pending['errors'] ?? []);
        $status = $result['imported'] > 0 ? 'imported' : 'failed';

        if (!empty($pending['reprocess_import_id'])) {
            $importId = (int)$pending['reprocess_import_id'];
            $stmt = $pdo->prepare('UPDATE question_imports SET imported_count = ?, failed_count = ?, status = ?, notes = ? WHERE id = ?');
            $stmt->execute([
                $result['imported'],
                $totalFailed,
                $status,
                'Import otomatis dari file ' . strtoupper($pending['file_type']),
                $importId,
            ]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO question_imports (uploaded_by, original_filename, stored_filename, file_type, file_size, category_code, imported_count, failed_count, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                (int)$admin['id'],
                $pending['original_filename'],
                $pending['stored_filename'],
                $pending['file_type'],
                $pending['file_size'],
                $pending['category_code'],
                $result['imported'],
                $totalFailed,
                $status,
                'Import otomatis dari file ' . strtoupper($pending['file_type']),
            ]);
            $importId = (int)$pdo->lastInsertId();
        }

        unset($_SESSION['pending_question_import']);
        log_activity((int)$admin['id'], 'import_questions', 'question_imports', $importId, "Mengimpor {$result['imported']} soal dari {$pending['original_filename']}");
        set_flash('success', "Berhasil mengimpor {$result['imported']} soal ke Bank Soal!" . ($totalFailed > 0 ? " ($totalFailed baris dilewati karena format kurang lengkap.)" : ''));
        redirect(base_url('admin/questions/index.php'));
    }

    // Proses ulang file arsip (misal PDF yang sebelumnya berstatus archived_only)
    if ($action === 'reprocess_archive') {
        $importId = (int)($_POST['import_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM question_imports WHERE id = ? LIMIT 1');
        $stmt->execute([$importId]);
        $impRow = $stmt->fetch();
        if (!$impRow) {
            set_flash('danger', 'Data arsip file soal tidak ditemukan.');
            redirect(base_url('admin/questions/import.php'));
        }
        $storedPath = UPLOAD_PATH . '/question_files/' . $impRow['stored_filename'];
        if (!is_file($storedPath)) {
            set_flash('danger', 'File fisik tidak ditemukan di server.');
            redirect(base_url('admin/questions/import.php'));
        }
        $parsed = QuestionImporter::parseFile($storedPath, $impRow['original_filename'], $impRow['category_code'] ?: 'CAMPURAN', 'Sedang');
        if ($parsed['archive_only'] || empty($parsed['rows'])) {
            set_flash('warning', 'File "' . $impRow['original_filename'] . '" belum memiliki teks soal terstruktur yang dapat diekstrak otomatis.');
            redirect(base_url('admin/questions/import.php'));
        }
        $_SESSION['pending_question_import'] = [
            'reprocess_import_id' => $importId,
            'original_filename' => $impRow['original_filename'],
            'stored_filename' => $impRow['stored_filename'],
            'file_type' => $impRow['file_type'],
            'file_size' => (int)$impRow['file_size'],
            'category_code' => $impRow['category_code'],
            'rows' => $parsed['rows'],
            'errors' => $parsed['errors'],
        ];
        $previewData = $_SESSION['pending_question_import'];
        $parseErrors = $parsed['errors'];
    }

    if ($action === 'delete_import') {
        $importId = (int)($_POST['import_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM question_imports WHERE id = ? LIMIT 1');
        $stmt->execute([$importId]);
        $impRow = $stmt->fetch();
        if (!$impRow) {
            set_flash('danger', 'Data riwayat upload tidak ditemukan.');
            redirect(base_url('admin/questions/import.php'));
        }

        $safeName = basename((string)$impRow['stored_filename']);
        if ($safeName !== '') {
            $storedPath = UPLOAD_PATH . '/question_files/' . $safeName;
            if (is_file($storedPath)) {
                @unlink($storedPath);
            }
        }

        $pdo->prepare('DELETE FROM question_imports WHERE id = ?')->execute([$importId]);
        log_activity((int)$admin['id'], 'delete_question_import', 'question_imports', $importId, 'Menghapus riwayat upload file soal: ' . $impRow['original_filename']);
        set_flash('success', 'Riwayat dan file "' . $impRow['original_filename'] . '" berhasil dihapus.');
        redirect(base_url('admin/questions/import.php'));
    }

    if ($action === 'cancel_import') {
        unset($_SESSION['pending_question_import']);
        set_flash('info', 'Preview import dibatalkan.');
        redirect(base_url('admin/questions/import.php'));
    }
}

$imports = $pdo->query("
    SELECT qi.*, u.full_name
    FROM question_imports qi
    LEFT JOIN users u ON u.id = qi.uploaded_by
    ORDER BY qi.created_at DESC LIMIT 20
")->fetchAll();

$pageTitle = 'Upload & Import File Soal';
$pageSubtitle = 'Unggah file soal TWK, TIU, TKP dalam format Excel (.xlsx), CSV, Word (.docx), TXT, JSON, atau arsip PDF';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <a href="<?= e(base_url('admin/questions/index.php')) ?>" class="btn btn-sm btn-light border"><i class="bi bi-arrow-left me-1"></i>Kembali ke Bank Soal</a>
    <div class="d-flex flex-wrap gap-2">
        <a href="?template=xlsx" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Template XLSX</a>
        <a href="?template=csv" class="btn btn-sm btn-outline-primary"><i class="bi bi-filetype-csv me-1"></i>Template CSV</a>
        <a href="?template=txt" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-txt me-1"></i>Template TXT</a>
        <a href="?template=json" class="btn btn-sm btn-outline-dark"><i class="bi bi-filetype-json me-1"></i>Template JSON</a>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
            <h6 class="fw-bold text-navy mb-3"><i class="bi bi-cloud-arrow-up text-primary me-2"></i>Upload File Soal</h6>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_preview">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Pilih File Soal (.xlsx, .csv, .docx, .txt, .json, .pdf)</label>
                    <input type="file" name="question_file" class="form-control" accept=".csv,.xlsx,.docx,.txt,.json,.pdf" required>
                    <small class="text-muted">Maksimal 10 MB. File Excel, CSV, Word (.docx), TXT, JSON, maupun PDF teks akan diparsing otomatis dengan preview sebelum disimpan.</small>
                </div>
                <div class="row g-2 mb-4">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Kategori Default</label>
                        <select name="default_category" class="form-select form-select-sm">
                            <option value="CAMPURAN">Otomatis / Campuran</option>
                            <option value="TWK">TWK (Wawasan Kebangsaan)</option>
                            <option value="TIU">TIU (Intelegensia Umum)</option>
                            <option value="TKP">TKP (Karakteristik Pribadi)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Kesulitan Default</label>
                        <select name="default_difficulty" class="form-select form-select-sm">
                            <option value="Sedang">Sedang</option>
                            <option value="Mudah">Mudah</option>
                            <option value="Sulit">Sulit</option>
                            <option value="HOTS">HOTS</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-eye me-1"></i> Upload &amp; Preview Soal</button>
            </form>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100 bg-light-blue border-0">
            <h6 class="fw-bold text-navy mb-2"><i class="bi bi-info-circle text-primary me-2"></i>Panduan Format Upload File Soal</h6>
            <ul class="small text-muted mb-2 ps-3">
                <li><strong>Excel (.xlsx) &amp; CSV (.csv):</strong> Gunakan kolom header <code>category, subcategory, difficulty, question_text, option_a, option_b, option_c, option_d, option_e, correct_answer, bobot_a..bobot_e, discussion, legal_reference</code>.</li>
                <li><strong>Word (.docx) &amp; Teks (.txt):</strong> Tulis soal bernomor standar seperti contoh:
                    <pre class="bg-white p-2 rounded border mt-1 mb-1 small text-dark">[TIU]
1. Jika 2x + 4 = 14, berapakah nilai x?
A. 3  B. 4  C. 5  D. 6  E. 7
Kunci: C
Pembahasan: 2x = 10 maka x = 5.</pre>
                </li>
                <li><strong>Untuk soal TKP di TXT/DOCX:</strong> Tambahkan baris <code>Bobot: A=5, B=4, C=3, D=2, E=1</code>.</li>
                <li><strong>PDF (.pdf):</strong> File PDF teks bernomor standar (<code>1. ... A. ... B. ...</code>) akan diekstrak otomatis ke preview. Jika PDF tidak memiliki kunci jawaban, Anda dapat langsung memilih kunci jawaban di tabel preview sebelum disimpan.</li>
            </ul>
        </div>
    </div>
</div>

<?php if ($previewData !== null): ?>
<?php $hasMissingKeys = !empty(array_filter($previewData['rows'], static fn($r) => !empty($r['key_missing']))); ?>
<div class="card-modern p-4 mb-4 border-start border-4 border-primary">
    <form method="POST" id="confirmImportForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirm_import">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h6 class="fw-bold text-navy mb-0">Preview Hasil Parsing: <?= e($previewData['original_filename']) ?></h6>
                <small class="text-muted">Ditemukan <strong><?= count($previewData['rows']) ?></strong> soal valid siap impor<?= !empty($parseErrors) ? ' dan ' . count($parseErrors) . ' baris dilewati' : '' ?>.</small>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" form="cancelImportForm" class="btn btn-light border btn-sm">Batalkan</button>
                <?php if (!empty($previewData['rows'])): ?>
                    <button type="submit" class="btn btn-success btn-sm px-4"><i class="bi bi-check-lg me-1"></i>Konfirmasi Import <?= count($previewData['rows']) ?> Soal</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($hasMissingKeys): ?>
            <div class="alert alert-info small py-2">
                <i class="bi bi-info-circle me-1"></i>Sebagian soal tidak menyertakan baris <code>Kunci:</code> di dalam file (ditandai <span class="badge bg-warning text-dark">Cek Kunci</span>). Silakan pilih kunci jawaban yang benar pada kolom <strong>Kunci / Bobot</strong> sebelum menekan Konfirmasi Import (atau edit nanti di Bank Soal).
            </div>
        <?php endif; ?>

        <?php if (!empty($parseErrors)): ?>
            <div class="alert alert-warning small">
                <strong>Peringatan Parsing:</strong>
                <ul class="mb-0 ps-3"><?php foreach (array_slice($parseErrors, 0, 10) as $pe) echo '<li>' . e($pe) . '</li>'; ?></ul>
            </div>
        <?php endif; ?>

        <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
            <table class="table table-modern table-sm small mb-0">
                <thead><tr><th>#</th><th>Kategori</th><th>Submateri</th><th>Pertanyaan</th><th style="min-width: 150px;">Kunci / Bobot</th></tr></thead>
                <tbody>
                    <?php foreach ($previewData['rows'] as $idx => $r): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><span class="badge badge-soft-primary"><?= e($r['category']) ?></span></td>
                            <td><?= e($r['subcategory'] ?: '-') ?></td>
                            <td><?= e(mb_strimwidth($r['question_text'], 0, 110, '...')) ?></td>
                            <td>
                                <?php if ($r['category'] === 'TKP'): ?>
                                    <small class="text-muted">A:<?= $r['weights']['A'] ?> B:<?= $r['weights']['B'] ?> C:<?= $r['weights']['C'] ?> D:<?= $r['weights']['D'] ?> E:<?= $r['weights']['E'] ?></small>
                                <?php else: ?>
                                    <div class="d-flex align-items-center gap-1">
                                        <select name="keys[<?= $idx ?>]" class="form-select form-select-sm py-0 <?= !empty($r['key_missing']) ? 'border-warning bg-warning bg-opacity-10' : '' ?>" style="width: 72px;">
                                            <?php foreach (['A', 'B', 'C', 'D', 'E'] as $opt): ?>
                                                <option value="<?= $opt ?>" <?= ($r['correct_answer'] ?? 'A') === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (!empty($r['key_missing'])): ?>
                                            <span class="badge bg-warning text-dark">Cek Kunci</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
    <form method="POST" id="cancelImportForm" class="d-none">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel_import">
    </form>
</div>
<?php endif; ?>

<div class="card-modern p-4">
    <h6 class="fw-bold text-navy mb-3">Riwayat Upload &amp; Arsip File Soal</h6>
    <div class="table-responsive">
        <table class="table table-modern table-sm small mb-0">
            <thead><tr><th>Tanggal</th><th>Nama File</th><th>Format</th><th>Kategori</th><th>Berhasil</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php if (empty($imports)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">Belum ada riwayat unggahan file soal.</td></tr>
                <?php endif; ?>
                <?php foreach ($imports as $imp): ?>
                    <tr>
                        <td><?= e(format_tanggal_id($imp['created_at'], true)) ?></td>
                        <td class="fw-medium"><?= e($imp['original_filename']) ?></td>
                        <td><span class="badge bg-light text-dark border text-uppercase"><?= e($imp['file_type']) ?></span></td>
                        <td><?= e($imp['category_code']) ?></td>
                        <td><?= (int)$imp['imported_count'] ?> soal</td>
                        <td>
                            <span class="badge <?= $imp['status'] === 'imported' ? 'badge-soft-success' : ($imp['status'] === 'archived_only' ? 'badge-soft-primary' : 'badge-soft-danger') ?>">
                                <?= e($imp['status']) ?>
                            </span>
                        </td>
                        <td>
                            <div class="d-flex gap-1">
                                <?php if ($imp['status'] === 'archived_only'): ?>
                                    <form method="POST" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reprocess_archive">
                                        <input type="hidden" name="import_id" value="<?= (int)$imp['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-primary" title="Ekstrak &amp; Import Soal">
                                            <i class="bi bi-magic me-1"></i>Proses Soal
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <a href="<?= e(asset_url('uploads/question_files/' . $imp['stored_filename'])) ?>" class="btn btn-sm btn-outline-secondary" download="<?= e($imp['original_filename']) ?>" title="Unduh File">
                                    <i class="bi bi-download"></i>
                                </a>
                                <form method="POST" class="d-inline form-confirm-delete" data-confirm-message="Hapus riwayat dan file '<?= e($imp['original_filename']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_import">
                                    <input type="hidden" name="import_id" value="<?= (int)$imp['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Riwayat &amp; File">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
