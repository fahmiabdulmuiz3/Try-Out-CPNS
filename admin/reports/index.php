<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../helpers/PdfGenerator.php';
$admin = require_role('admin');
$pdo = getDB();

$reportType = $_GET['type'] ?? 'results';
$pkgId = (int)($_GET['package_id'] ?? 0);
$dateFrom = $_GET['from'] ?? '';
$dateTo = $_GET['to'] ?? '';
$statusPg = $_GET['pg'] ?? '';
$export = $_GET['export'] ?? '';

$packages = $pdo->query('SELECT id, title FROM tryout_packages ORDER BY id ASC')->fetchAll();

// Build Query berdasarkan jenis laporan
$headers = [];
$tableRows = [];
$reportTitle = 'Laporan Hasil Ujian CPNS SMART';

if ($reportType === 'participants') {
    $reportTitle = 'Laporan Data Peserta CPNS SMART';
    $where = ["u.role = 'peserta'"];
    $params = [];
    if ($dateFrom !== '') { $where[] = 'DATE(u.created_at) >= ?'; $params[] = $dateFrom; }
    if ($dateTo !== '') { $where[] = 'DATE(u.created_at) <= ?'; $params[] = $dateTo; }
    $stmt = $pdo->prepare("
        SELECT u.full_name, u.username, u.email, COALESCE(p.province, '-') AS province,
               COALESCE(p.target_formation, '-') AS target_formation,
               IF(u.is_active=1, 'Aktif', 'Nonaktif') AS status, u.created_at
        FROM users u LEFT JOIN participant_profiles p ON p.user_id = u.id
        WHERE " . implode(' AND ', $where) . " ORDER BY u.created_at DESC
    ");
    $stmt->execute($params);
    $headers = ['Nama Lengkap', 'Username', 'Email', 'Provinsi', 'Target Formasi', 'Status', 'Tanggal Daftar'];
    foreach ($stmt->fetchAll() as $r) {
        $tableRows[] = [$r['full_name'], $r['username'], $r['email'], $r['province'], $r['target_formation'], $r['status'], date('d/m/Y', strtotime($r['created_at']))];
    }
} else {
    $where = ['1=1'];
    $params = [];
    if ($pkgId > 0) { $where[] = 'r.package_id = ?'; $params[] = $pkgId; }
    if ($dateFrom !== '') { $where[] = 'DATE(r.created_at) >= ?'; $params[] = $dateFrom; }
    if ($dateTo !== '') { $where[] = 'DATE(r.created_at) <= ?'; $params[] = $dateTo; }
    if ($reportType === 'passed' || $statusPg === '1') {
        $where[] = 'r.is_passed = 1';
        $reportTitle = 'Laporan Peserta Memenuhi Passing Grade';
    } elseif ($reportType === 'failed' || $statusPg === '0') {
        $where[] = 'r.is_passed = 0';
        $reportTitle = 'Laporan Peserta Belum Memenuhi Passing Grade';
    } elseif ($reportType === 'ranking') {
        $reportTitle = 'Laporan Peringkat Peserta Try Out';
    } elseif (in_array($reportType, ['twk', 'tiu', 'tkp'], true)) {
        $reportTitle = 'Laporan Nilai Kategori ' . strtoupper($reportType);
    }

    $orderBy = $reportType === 'ranking'
        ? 'r.is_passed DESC, r.total_score DESC, r.tkp_score DESC, r.tiu_score DESC, r.duration_seconds ASC'
        : 'r.created_at DESC';

    $stmt = $pdo->prepare("
        SELECT u.full_name, p.title AS package_title, r.twk_score, r.tiu_score, r.tkp_score, r.total_score,
               r.twk_passed, r.tiu_passed, r.tkp_passed, r.is_passed, r.duration_seconds, r.created_at
        FROM exam_results r
        JOIN users u ON u.id = r.user_id
        JOIN tryout_packages p ON p.id = r.package_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderBy
    ");
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    if ($reportType === 'twk') {
        $headers = ['Nama Peserta', 'Paket Try Out', 'Nilai TWK', 'Status TWK', 'Tanggal'];
        foreach ($data as $r) {
            $tableRows[] = [$r['full_name'], $r['package_title'], (int)$r['twk_score'], (int)$r['twk_passed'] ? 'Lulus PG' : 'Belum PG', date('d/m/Y H:i', strtotime($r['created_at']))];
        }
    } elseif ($reportType === 'tiu') {
        $headers = ['Nama Peserta', 'Paket Try Out', 'Nilai TIU', 'Status TIU', 'Tanggal'];
        foreach ($data as $r) {
            $tableRows[] = [$r['full_name'], $r['package_title'], (int)$r['tiu_score'], (int)$r['tiu_passed'] ? 'Lulus PG' : 'Belum PG', date('d/m/Y H:i', strtotime($r['created_at']))];
        }
    } elseif ($reportType === 'tkp') {
        $headers = ['Nama Peserta', 'Paket Try Out', 'Nilai TKP', 'Status TKP', 'Tanggal'];
        foreach ($data as $r) {
            $tableRows[] = [$r['full_name'], $r['package_title'], (int)$r['tkp_score'], (int)$r['tkp_passed'] ? 'Lulus PG' : 'Belum PG', date('d/m/Y H:i', strtotime($r['created_at']))];
        }
    } else {
        $headers = ['No', 'Nama Peserta', 'Paket Try Out', 'TWK', 'TIU', 'TKP', 'Total', 'Status PG', 'Tanggal'];
        foreach ($data as $i => $r) {
            $tableRows[] = [$i + 1, $r['full_name'], $r['package_title'], (int)$r['twk_score'], (int)$r['tiu_score'], (int)$r['tkp_score'], (int)$r['total_score'], (int)$r['is_passed'] ? 'MEMENUHI PG' : 'BELUM MEMENUHI', date('d/m/Y', strtotime($r['created_at']))];
        }
    }
}

// Ekspor CSV / Excel / PDF
if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_' . $reportType . '_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($tableRows as $row) fputcsv($out, $row);
    fclose($out);
    exit;
}

if ($export === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_' . $reportType . '_' . date('Ymd') . '.xls"');
    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body>';
    echo '<h3>' . e($reportTitle) . '</h3><table border="1"><thead><tr>';
    foreach ($headers as $h) echo '<th style="background:#142B4A;color:#fff;">' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($tableRows as $row) {
        echo '<tr>';
        foreach ($row as $cell) echo '<td>' . e((string)$cell) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></body></html>';
    exit;
}

if ($export === 'pdf') {
    $subtitle = 'Dicetak oleh Administrator pada ' . date('d/m/Y H:i') . ' WIB | Total Baris: ' . count($tableRows);
    $pdfBin = PdfGenerator::generateTableReport($reportTitle, $subtitle, $headers, $tableRows);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="laporan_' . $reportType . '_' . date('Ymd') . '.pdf"');
    header('Content-Length: ' . strlen($pdfBin));
    echo $pdfBin;
    exit;
}

$pageTitle = 'Laporan & Ekspor Data';
$pageSubtitle = 'Cetak laporan hasil try out, nilai per kategori, dan peringkat dalam format PDF, Excel, atau CSV';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<div class="card-modern p-4 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold">Jenis Laporan</label>
            <select name="type" class="form-select form-select-sm">
                <option value="results" <?= $reportType === 'results' ? 'selected' : '' ?>>Laporan Hasil Ujian</option>
                <option value="participants" <?= $reportType === 'participants' ? 'selected' : '' ?>>Laporan Data Peserta</option>
                <option value="twk" <?= $reportType === 'twk' ? 'selected' : '' ?>>Laporan Nilai TWK</option>
                <option value="tiu" <?= $reportType === 'tiu' ? 'selected' : '' ?>>Laporan Nilai TIU</option>
                <option value="tkp" <?= $reportType === 'tkp' ? 'selected' : '' ?>>Laporan Nilai TKP</option>
                <option value="passed" <?= $reportType === 'passed' ? 'selected' : '' ?>>Peserta Memenuhi PG</option>
                <option value="failed" <?= $reportType === 'failed' ? 'selected' : '' ?>>Peserta Belum Memenuhi PG</option>
                <option value="ranking" <?= $reportType === 'ranking' ? 'selected' : '' ?>>Laporan Peringkat Peserta</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold">Paket Try Out</label>
            <select name="package_id" class="form-select form-select-sm">
                <option value="0">Semua Paket</option>
                <?php foreach ($packages as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= $pkgId === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Dari Tanggal</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>"></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Sampai</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($dateTo) ?>"></div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel me-1"></i>Tampilkan</button></div>
    </form>
</div>

<div class="card-modern p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="fw-bold text-navy mb-0"><?= e($reportTitle) ?> (<?= count($tableRows) ?> baris)</h6>
        <div class="d-flex gap-2">
            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf'])) ?>" class="btn btn-sm btn-danger"><i class="bi bi-file-earmark-pdf me-1"></i>Ekspor PDF</a>
            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel'])) ?>" class="btn btn-sm btn-success"><i class="bi bi-file-earmark-excel me-1"></i>Ekspor Excel</a>
            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-filetype-csv me-1"></i>Ekspor CSV</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-modern table-sm small mb-0">
            <thead><tr><?php foreach ($headers as $h) echo '<th>' . e($h) . '</th>'; ?></tr></thead>
            <tbody>
                <?php if (empty($tableRows)): ?>
                    <tr><td colspan="<?= count($headers) ?>" class="text-center text-muted py-4">Tidak ada data untuk filter laporan ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($tableRows as $row): ?>
                    <tr><?php foreach ($row as $cell) echo '<td>' . e((string)$cell) . '</td>'; ?></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
