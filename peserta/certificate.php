<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../helpers/SimpleQr.php';
require_once __DIR__ . '/../helpers/PdfGenerator.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

// Download Sertifikat PDF
if (isset($_GET['download'])) {
    $certId = (int)$_GET['download'];
    $stmt = $pdo->prepare('
        SELECT c.*, u.full_name AS participant_name, p.title AS package_title,
               r.twk_score, r.tiu_score, r.tkp_score, r.total_score,
               r.twk_min, r.tiu_min, r.tkp_min, r.twk_passed, r.tiu_passed, r.tkp_passed, r.is_passed,
               r.created_at
        FROM certificates c
        JOIN users u ON u.id = c.user_id
        JOIN tryout_packages p ON p.id = c.package_id
        JOIN exam_results r ON r.id = c.result_id
        WHERE c.id = ? AND c.user_id = ? LIMIT 1
    ');
    $stmt->execute([$certId, $uid]);
    $cert = $stmt->fetch();
    if (!$cert) {
        set_flash('danger', 'Sertifikat tidak ditemukan.');
        redirect(base_url('peserta/certificate.php'));
    }

    $cert['exam_date'] = format_tanggal_id($cert['created_at']);
    $verifyUrl = base_url('verify.php?code=' . urlencode($cert['verification_hash']));
    $pdfBinary = PdfGenerator::generateCertificate($cert, $verifyUrl);

    $safeFile = 'Sertifikat_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $cert['certificate_number']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $safeFile . '"');
    header('Content-Length: ' . strlen($pdfBinary));
    echo $pdfBinary;
    exit;
}

$stmt = $pdo->prepare('
    SELECT c.*, p.title AS package_title,
           r.twk_score, r.tiu_score, r.tkp_score, r.total_score, r.is_passed, r.created_at
    FROM certificates c
    JOIN tryout_packages p ON p.id = c.package_id
    JOIN exam_results r ON r.id = c.result_id
    WHERE c.user_id = ?
    ORDER BY c.issued_at DESC
');
$stmt->execute([$uid]);
$certs = $stmt->fetchAll();

$pageTitle = 'Sertifikat Try Out';
$pageSubtitle = 'Unduh sertifikat hasil simulasi dalam format PDF dilengkapi QR verifikasi';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="alert alert-info small border-0 shadow-sm mb-4">
    <i class="bi bi-info-circle-fill me-2"></i>
    <strong>Catatan Penting:</strong> Sertifikat yang diterbitkan oleh platform ini merupakan <strong>sertifikat simulasi/latihan try out CPNS SMART</strong> sebagai dokumentasi evaluasi belajar dan <strong>bukan</strong> sertifikat kelulusan seleksi CPNS resmi BKN.
</div>

<?php if (empty($certs)): ?>
    <div class="card-modern p-5 text-center">
        <i class="bi bi-award display-4 text-muted mb-3 d-block"></i>
        <h5 class="fw-bold text-navy">Belum Ada Sertifikat</h5>
        <p class="text-muted small">Selesaikan paket try out yang menerbitkan sertifikat untuk mendapatkan sertifikat digital Anda.</p>
        <a href="<?= e(base_url('peserta/packages.php')) ?>" class="btn btn-primary">Ikuti Try Out</a>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($certs as $c):
            $verifyUrl = base_url('verify.php?code=' . urlencode($c['verification_hash']));
        ?>
            <div class="col-xl-6">
                <div class="card-modern p-0 overflow-hidden h-100" style="border: 2px solid #C2973C;">
                    <div class="px-4 py-3 text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #142B4A 0%, #1E3A5F 100%); border-bottom: 3px solid #C2973C;">
                        <div>
                            <div class="fw-bold" style="color: #F3D17A; letter-spacing: 2px; font-size: 0.8rem;">SERTIFIKAT SIMULASI SKD</div>
                            <div class="small opacity-75">NO: <?= e($c['certificate_number']) ?></div>
                        </div>
                        <span class="badge <?= !empty($c['is_passed']) ? 'bg-success' : 'bg-danger' ?>">
                            <?= !empty($c['is_passed']) ? 'Memenuhi PG' : 'Belum Memenuhi PG' ?>
                        </span>
                    </div>
                    <div class="p-4 bg-white">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <div class="flex-grow-1">
                                <div class="text-muted small">Diberikan kepada:</div>
                                <h5 class="fw-bold text-navy text-uppercase mb-1 pb-2" style="border-bottom: 2px solid #C2973C;">
                                    <?= e($user['full_name']) ?>
                                </h5>
                                <div class="small fw-semibold text-primary mt-2"><?= e($c['package_title']) ?></div>
                                <small class="text-muted d-block mb-3">Tanggal Ujian: <?= e(format_tanggal_id($c['created_at'], true)) ?></small>

                                <table class="table table-sm table-borderless small mb-0" style="max-width: 280px;">
                                    <tr><td class="ps-0 text-muted">Tes Wawasan Kebangsaan</td><td>:</td><td class="fw-bold text-end"><?= (int)$c['twk_score'] ?></td></tr>
                                    <tr><td class="ps-0 text-muted">Tes Intelegensia Umum</td><td>:</td><td class="fw-bold text-end"><?= (int)$c['tiu_score'] ?></td></tr>
                                    <tr style="border-bottom: 1px solid #C2973C;"><td class="ps-0 text-muted">Tes Karakteristik Pribadi</td><td>:</td><td class="fw-bold text-end"><?= (int)$c['tkp_score'] ?></td></tr>
                                    <tr><td class="ps-0 fw-bold text-navy pt-2">Total</td><td class="pt-2">:</td><td class="fw-bold text-navy text-end pt-2 fs-6"><?= (int)$c['total_score'] ?></td></tr>
                                </table>
                            </div>
                            <div class="text-center flex-shrink-0 p-2 rounded bg-white" style="border: 1px solid #C2973C;">
                                <?= SimpleQr::svg($verifyUrl, 90) ?>
                                <div class="text-muted mt-1" style="font-size: 0.65rem;">QR Verifikasi</div>
                            </div>
                        </div>
                        <div class="d-flex gap-2 pt-3 mt-3 border-top">
                            <a href="?download=<?= (int)$c['id'] ?>" class="btn btn-primary btn-sm px-3">
                                <i class="bi bi-file-earmark-pdf me-1"></i>Unduh PDF
                            </a>
                            <a href="<?= e($verifyUrl) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Cek Halaman Verifikasi
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
