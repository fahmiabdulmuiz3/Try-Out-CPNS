<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/logo.php';
require_once __DIR__ . '/helpers/SimpleQr.php';

$pdo = getDB();
$code = clean_input($_GET['code'] ?? $_GET['hash'] ?? '');
$cert = null;
$searched = ($code !== '');

if ($searched) {
    $stmt = $pdo->prepare('
        SELECT c.*, u.full_name, p.title AS package_title, r.twk_score, r.tiu_score, r.tkp_score, r.total_score, r.is_passed, r.created_at AS exam_date
        FROM certificates c
        JOIN users u ON u.id = c.user_id
        JOIN tryout_packages p ON p.id = c.package_id
        JOIN exam_results r ON r.id = c.result_id
        WHERE c.verification_hash = ? OR c.certificate_number = ?
        LIMIT 1
    ');
    $stmt->execute([$code, $code]);
    $cert = $stmt->fetch();
}

$pageTitle = 'Verifikasi Sertifikat Simulasi';
require_once __DIR__ . '/includes/head_assets.php';
?>
<div class="min-vh-100 py-5 px-3" style="background: #F5F7FB;">
    <div class="container" style="max-width: 820px;">
        <div class="text-center mb-4">
            <a href="<?= e(base_url()) ?>" class="d-inline-flex align-items-center gap-2 text-decoration-none text-navy fw-bold fs-4">
                <?= render_brand_logo(38, false) ?>
                <?= render_brand_title(false) ?>
            </a>
            <h4 class="fw-bold text-navy mt-3">Verifikasi Keaslian Sertifikat Simulasi</h4>
            <p class="text-muted small">Masukkan nomor sertifikat atau kode verifikasi QR untuk memeriksa validitas hasil try out.</p>
        </div>

        <div class="card-modern p-4 mb-4">
            <form method="GET" class="d-flex gap-2">
                <input type="text" name="code" class="form-control" value="<?= e($code) ?>" placeholder="Contoh: CPNSSMART/2026/0001/00001 atau kode hash" required>
                <button class="btn btn-primary px-4" type="submit"><i class="bi bi-search me-1"></i>Verifikasi</button>
            </form>
        </div>

        <?php if ($searched): ?>
            <?php if ($cert):
                $verifySelfUrl = base_url('verify.php?code=' . urlencode($cert['verification_hash']));
                $isPassed = (int)$cert['is_passed'] === 1;
            ?>
                <div class="alert alert-success d-flex align-items-center gap-2 small shadow-sm mb-3">
                    <i class="bi bi-patch-check-fill fs-5"></i>
                    <span><strong>Sertifikat Simulasi Terdaftar &amp; Valid</strong> — Data sesuai dengan catatan sistem CAT CPNS SMART By Ilham Gulo.</span>
                </div>

                <!-- Tampilan Sertifikat Rapi Bergaya SKD -->
                <div class="position-relative bg-white shadow-sm overflow-hidden mb-3" style="border: 3px solid #C2973C; border-radius: 6px; padding: 8px;">
                    <div class="position-relative bg-white p-4 p-md-5" style="border: 1px solid #142B4A;">
                        <!-- Ornamen Sudut Kiri Atas Navy & Emas -->
                        <div style="position: absolute; top: 0; left: 0; width: 120px; height: 120px; background: linear-gradient(135deg, #142B4A 50%, transparent 50%); pointer-events: none;"></div>
                        <div style="position: absolute; top: 14px; left: 14px; width: 52px; height: 52px; border: 2px solid #C2973C; transform: rotate(45deg); pointer-events: none;"></div>

                        <!-- Brand Badge Kanan Atas -->
                        <div class="d-flex justify-content-end mb-2 position-relative">
                            <div class="text-end" style="border-bottom: 2px solid #C2973C; padding-bottom: 4px;">
                                <div class="fw-bold text-navy small lh-1">CPNS <span class="text-primary">SMART</span></div>
                                <div class="text-muted" style="font-size: 0.7rem;">By Ilham Gulo</div>
                            </div>
                        </div>

                        <!-- Header Sertifikat -->
                        <div class="text-center position-relative mt-1 mb-4">
                            <div style="font-family: Georgia, 'Times New Roman', serif; font-size: 2.1rem; font-weight: 700; letter-spacing: 6px; color: #BA8D32; line-height: 1.1;">
                                SERTIFIKAT
                            </div>
                            <div style="font-family: Georgia, 'Times New Roman', serif; font-size: 1.25rem; font-weight: 700; letter-spacing: 1px; color: #142B4A;">
                                SIMULASI SELEKSI KOMPETENSI DASAR
                            </div>
                            <div class="small fw-semibold text-dark mt-1">NO : <?= e($cert['certificate_number']) ?></div>
                        </div>

                        <!-- Nama Peserta -->
                        <div class="text-center mb-4">
                            <div class="text-muted small mb-1" style="font-family: Georgia, 'Times New Roman', serif;">Diberikan kepada :</div>
                            <h3 class="fw-bold text-navy text-uppercase d-inline-block px-4 pb-2 mb-2" style="font-family: Georgia, 'Times New Roman', serif; border-bottom: 2px solid #C2973C;">
                                <?= e($cert['full_name']) ?>
                            </h3>
                            <div class="small text-dark">Tanggal Ujian : <strong><?= e(format_tanggal_id($cert['exam_date'], true)) ?></strong></div>
                            <div class="small text-primary fw-semibold"><?= e($cert['package_title']) ?></div>
                        </div>

                        <!-- Nilai Sejajar & QR Code -->
                        <div class="row align-items-center justify-content-center g-4 my-2">
                            <div class="col-md-7">
                                <table class="table table-sm table-borderless mb-1 mx-auto" style="max-width: 340px; font-family: Georgia, 'Times New Roman', serif;">
                                    <tr>
                                        <td class="text-dark py-1">Tes Wawasan Kebangsaan</td>
                                        <td class="text-dark py-1 text-center" width="20">:</td>
                                        <td class="fw-bold text-navy py-1 text-end" width="60"><?= (int)$cert['twk_score'] ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-dark py-1">Tes Intelegensia Umum</td>
                                        <td class="text-dark py-1 text-center">:</td>
                                        <td class="fw-bold text-navy py-1 text-end"><?= (int)$cert['tiu_score'] ?></td>
                                    </tr>
                                    <tr style="border-bottom: 2px solid #C2973C;">
                                        <td class="text-dark py-1 pb-2">Tes Karakteristik Pribadi</td>
                                        <td class="text-dark py-1 pb-2 text-center">:</td>
                                        <td class="fw-bold text-navy py-1 pb-2 text-end"><?= (int)$cert['tkp_score'] ?></td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold text-navy pt-2 fs-6">Total</td>
                                        <td class="fw-bold text-navy pt-2 text-center">:</td>
                                        <td class="fw-bold text-primary pt-2 text-end fs-5"><?= (int)$cert['total_score'] ?></td>
                                    </tr>
                                </table>
                                <div class="text-center mt-2">
                                    <span class="badge <?= $isPassed ? 'badge-soft-success' : 'badge-soft-danger' ?> px-3 py-2">
                                        <?= $isPassed ? 'MEMENUHI PASSING GRADE' : 'BELUM MEMENUHI PASSING GRADE' ?>
                                    </span>
                                </div>
                            </div>
                            <div class="col-md-4 text-center">
                                <div class="d-inline-block p-2 bg-white rounded" style="border: 1px solid #C2973C;">
                                    <?= SimpleQr::svg($verifySelfUrl, 108) ?>
                                    <div class="text-muted mt-1" style="font-size: 0.7rem;">QR Verifikasi</div>
                                </div>
                            </div>
                        </div>

                        <!-- Catatan & Pengesahan Bawah -->
                        <div class="text-center mt-4 pt-3 border-top">
                            <div class="small text-muted" style="font-family: Georgia, 'Times New Roman', serif;">
                                Sertifikat Simulasi / Latihan Try Out CAT CPNS &mdash; Bukan sertifikat kelulusan seleksi CPNS resmi BKN
                            </div>
                            <div class="small text-dark mt-2">Diterbitkan secara elektronik oleh :</div>
                            <div class="fw-bold text-navy small" style="font-family: Georgia, 'Times New Roman', serif;">CPNS SMART By Ilham Gulo</div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="card-modern p-4 border-start border-4 border-danger text-danger">
                    <i class="bi bi-x-circle-fill me-2"></i><strong>Sertifikat tidak ditemukan.</strong> Pastikan nomor sertifikat atau kode QR yang dimasukkan benar.
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="text-center mt-4">
            <a href="<?= e(base_url()) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali ke Beranda</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
