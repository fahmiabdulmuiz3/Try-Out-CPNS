<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/logo.php';

$pdo = getDB();
$settings = get_website_settings();
$user = current_user();

// Statistik real dari database
$stats = [
    'participants' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'peserta'")->fetchColumn(),
    'packages'     => (int)$pdo->query("SELECT COUNT(*) FROM tryout_packages WHERE is_active = 1")->fetchColumn(),
    'completed'    => (int)$pdo->query("SELECT COUNT(*) FROM exam_results")->fetchColumn(),
    'questions'    => (int)$pdo->query("SELECT COUNT(*) FROM questions WHERE is_active = 1")->fetchColumn(),
    'passed'       => (int)$pdo->query("SELECT COUNT(*) FROM exam_results WHERE is_passed = 1")->fetchColumn(),
    'avg_score'    => (float)$pdo->query("SELECT COALESCE(ROUND(AVG(total_score), 1), 0) FROM exam_results")->fetchColumn(),
];

$passRate = $stats['completed'] > 0 ? round(($stats['passed'] / $stats['completed']) * 100, 1) : 0;

$packages = $pdo->query("SELECT * FROM tryout_packages WHERE is_active = 1 ORDER BY id ASC LIMIT 6")->fetchAll();
$pgConfig = get_passing_grade_config($pdo);

$pageTitle = 'Beranda — Platform Simulasi CAT CPNS';
require_once __DIR__ . '/includes/head_assets.php';
?>
<!-- Public Navbar -->
<nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top py-2">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-navy" href="<?= e(base_url()) ?>">
            <?= render_brand_logo(36, false) ?>
            <?= render_brand_title(false, 'fs-5') ?>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="publicNav">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-2 fw-medium small">
                <li class="nav-item"><a class="nav-link" href="#beranda">Beranda</a></li>
                <li class="nav-item"><a class="nav-link" href="#tentang">Tentang Kami</a></li>
                <li class="nav-item"><a class="nav-link" href="#paket">Paket Try Out</a></li>
                <li class="nav-item"><a class="nav-link" href="#fitur">Fitur</a></li>
                <li class="nav-item"><a class="nav-link" href="#panduan">Panduan</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(base_url('verify.php')) ?>">Verifikasi Sertifikat</a></li>
            </ul>
            <div class="d-flex gap-2">
                <?php if ($user): ?>
                    <a href="<?= e(base_url($user['role'] === 'admin' ? 'admin/dashboard.php' : 'peserta/dashboard.php')) ?>" class="btn btn-primary btn-sm px-3">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                    <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline-danger btn-sm px-3 btn-logout-confirm">Logout</a>
                <?php else: ?>
                    <a href="<?= e(base_url('auth/login.php')) ?>" class="btn btn-outline-primary btn-sm px-3">Login</a>
                    <a href="<?= e(base_url('auth/register.php')) ?>" class="btn btn-primary btn-sm px-3">Registrasi Gratis</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<section id="beranda" class="hero-section">
    <div class="container position-relative">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <span class="badge bg-white bg-opacity-10 text-info border border-info border-opacity-25 rounded-pill px-3 py-2 mb-3">
                    <i class="bi bi-patch-check me-1"></i> <?= e($settings['site_tagline']) ?>
                </span>
                <h1 class="display-5 fw-bold mb-3 lh-sm">Persiapkan Dirimu Menghadapi Seleksi CPNS!</h1>
                <p class="lead text-light opacity-75 mb-4">
                    Latihan soal, simulasi CAT, dan evaluasi kemampuan TWK, TIU, serta TKP dalam satu platform pembelajaran yang mudah digunakan.
                </p>
                <div class="d-flex flex-wrap gap-3 mb-5">
                    <a href="<?= e(base_url($user ? 'peserta/packages.php' : 'auth/register.php')) ?>" class="btn btn-light btn-lg fw-semibold text-navy px-4 shadow-sm">
                        <i class="bi bi-play-circle-fill text-primary me-2"></i>Mulai Try Out Gratis
                    </a>
                    <a href="#fitur" class="btn btn-outline-light btn-lg px-4">
                        Pelajari Fitur
                    </a>
                </div>
                <div class="row g-3">
                    <div class="col-6 col-sm-3">
                        <div class="bg-white bg-opacity-10 rounded-3 p-3 border border-white border-opacity-10">
                            <div class="fs-4 fw-bold"><?= number_format($stats['participants']) ?></div>
                            <small class="opacity-75">Peserta Terdaftar</small>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="bg-white bg-opacity-10 rounded-3 p-3 border border-white border-opacity-10">
                            <div class="fs-4 fw-bold"><?= number_format($stats['packages']) ?></div>
                            <small class="opacity-75">Paket Try Out</small>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="bg-white bg-opacity-10 rounded-3 p-3 border border-white border-opacity-10">
                            <div class="fs-4 fw-bold"><?= number_format($stats['completed']) ?></div>
                            <small class="opacity-75">Simulasi Selesai</small>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="bg-white bg-opacity-10 rounded-3 p-3 border border-white border-opacity-10">
                            <div class="fs-4 fw-bold"><?= $passRate ?>%</div>
                            <small class="opacity-75">Lulus Passing Grade</small>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Interactive CAT Preview Card -->
            <div class="col-lg-5" id="preview-cat">
                <div class="card-modern text-dark overflow-hidden shadow-lg border-0">
                    <div class="bg-navy text-white px-4 py-3 d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-pc-display text-info"></i>
                            <span class="fw-semibold small">Preview Simulasi CAT</span>
                        </div>
                        <span class="badge bg-primary" id="previewTimer">01:39:45</span>
                    </div>
                    <div class="p-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge badge-soft-primary">Soal No. 1 • TWK</span>
                            <span class="small text-muted"><?= number_format($stats['questions']) ?>+ Soal Aktif</span>
                        </div>
                        <p class="fw-medium small mb-3">
                            Dalam hierarki peraturan perundang-undangan Indonesia menurut UU No. 12 Tahun 2011, posisi tepat di bawah UUD NRI Tahun 1945 adalah...
                        </p>
                        <div class="d-grid gap-2 mb-3" id="previewOptions">
                            <button type="button" class="btn btn-sm btn-outline-secondary text-start preview-opt" data-correct="1">A. Ketetapan MPR</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-start preview-opt" data-correct="0">B. Peraturan Pemerintah</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-start preview-opt" data-correct="0">C. Peraturan Presiden</button>
                        </div>
                        <div id="previewFeedback" class="small text-muted bg-light p-2 rounded-2">
                            <i class="bi bi-hand-index me-1"></i> Klik salah satu opsi di atas untuk mencoba simulasi interaktif.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Tentang Kami & Keunggulan -->
<section id="tentang" class="py-5 bg-white border-bottom">
    <div class="container py-3">
        <div class="row align-items-center g-4">
            <div class="col-lg-5">
                <span class="text-primary fw-semibold small text-uppercase">Tentang Kami</span>
                <h2 class="fw-bold text-navy mt-1 mb-3">Platform Latihan CAT Modern, Terukur, dan Gratis</h2>
                <p class="text-muted">
                    <?= e($settings['site_description']) ?> Seluruh perhitungan skor, ambang batas passing grade, pemeringkatan nasional, dan analisis kelemahan materi diproses otomatis secara real-time.
                </p>
                <div class="d-flex flex-column gap-2 mt-3">
                    <div class="d-flex align-items-center gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>Timer sinkron waktu server (anti-manipulasi)</span></div>
                    <div class="d-flex align-items-center gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>Auto-save jawaban setiap klik, aman saat refresh</span></div>
                    <div class="d-flex align-items-center gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>Analisis submateri &amp; rekomendasi belajar personal</span></div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="card-modern p-4 h-100 hover-lift">
                            <div class="stat-icon bg-light-blue text-primary mb-3"><i class="bi bi-stopwatch"></i></div>
                            <h5 class="fw-bold text-navy">Simulasi Waktu Nyata</h5>
                            <p class="text-muted small mb-0">110 soal dalam 100 menit sesuai pola SKD CPNS untuk melatih ketahanan konsentrasi dan manajemen waktu.</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card-modern p-4 h-100 hover-lift">
                            <div class="stat-icon bg-success bg-opacity-10 text-success mb-3"><i class="bi bi-calculator"></i></div>
                            <h5 class="fw-bold text-navy">Passing Grade Terpisah</h5>
                            <p class="text-muted small mb-0">Validasi otomatis tiga kategori secara terpisah (TWK ≥ 65, TIU ≥ 80, TKP ≥ 166) agar evaluasi akurat.</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card-modern p-4 h-100 hover-lift">
                            <div class="stat-icon bg-warning bg-opacity-10 text-warning mb-3"><i class="bi bi-lightbulb"></i></div>
                            <h5 class="fw-bold text-navy">Pembahasan Komprehensif</h5>
                            <p class="text-muted small mb-0">Dilengkapi dasar hukum TWK, langkah hitung cepat TIU, serta rasionalisasi bobot skor 1–5 pada soal TKP.</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card-modern p-4 h-100 hover-lift">
                            <div class="stat-icon bg-info bg-opacity-10 text-info mb-3"><i class="bi bi-award"></i></div>
                            <h5 class="fw-bold text-navy">Sertifikat PDF &amp; QR</h5>
                            <p class="text-muted small mb-0">Unduh sertifikat hasil simulasi berbentuk PDF yang dilengkapi kode QR verifikasi elektronik.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Kategori Ujian -->
<section id="fitur" class="py-5">
    <div class="container py-3">
        <div class="text-center mb-5">
            <span class="text-primary fw-semibold small text-uppercase">Materi Ujian SKD</span>
            <h2 class="fw-bold text-navy mt-1">Tiga Pilar Kompetensi &amp; Passing Grade</h2>
            <p class="text-muted mx-auto" style="max-width: 620px;">Standar penilaian otomatis mengacu pada ambang batas masing-masing subtes yang dapat dikonfigurasi admin.</p>
        </div>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="card-modern p-4 h-100 border-top border-4 border-primary">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge badge-soft-primary px-3 py-2">TWK</span>
                        <span class="fw-bold text-navy">Min. <?= number_format($pgConfig['TWK']['min_score'], 0) ?></span>
                    </div>
                    <h5 class="fw-bold text-navy">Tes Wawasan Kebangsaan</h5>
                    <p class="text-muted small">Menguji Nasionalisme, Integritas, Bela Negara, Pilar Negara, Pancasila, UUD 1945, NKRI, Bhinneka Tunggal Ika, dan Ketatanegaraan. Benar +5, Salah/Kosong 0.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card-modern p-4 h-100 border-top border-4 border-success">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge badge-soft-success px-3 py-2">TIU</span>
                        <span class="fw-bold text-navy">Min. <?= number_format($pgConfig['TIU']['min_score'], 0) ?></span>
                    </div>
                    <h5 class="fw-bold text-navy">Tes Intelegensia Umum</h5>
                    <p class="text-muted small">Menguji kemampuan verbal (sinonim, antonim, analogi), numerik (deret, aritmetika, soal cerita), penalaran logis/analitis, serta figural bergambar. Benar +5.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card-modern p-4 h-100 border-top border-4 border-warning">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge badge-soft-warning px-3 py-2">TKP</span>
                        <span class="fw-bold text-navy">Min. <?= number_format($pgConfig['TKP']['min_score'], 0) ?></span>
                    </div>
                    <h5 class="fw-bold text-navy">Tes Karakteristik Pribadi</h5>
                    <p class="text-muted small">Mengukur Pelayanan Publik, Jejaring Kerja, Sosial Budaya, TIK, Profesionalisme, Integritas, dan Anti-Radikalisme dengan skala bobot nilai 1 sampai 5 per opsi.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Paket Try Out -->
<section id="paket" class="py-5 bg-white border-top border-bottom">
    <div class="container py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 gap-2">
            <div>
                <span class="text-primary fw-semibold small text-uppercase">Katalog Simulasi</span>
                <h2 class="fw-bold text-navy mt-1 mb-0">Paket Try Out Tersedia</h2>
            </div>
            <a href="<?= e(base_url($user ? 'peserta/packages.php' : 'auth/register.php')) ?>" class="btn btn-outline-primary btn-sm">Lihat Semua Paket <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
        <div class="row g-4">
            <?php foreach ($packages as $pkg): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card-modern p-4 h-100 d-flex flex-column hover-lift">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge badge-soft-primary"><?= e($pkg['package_type']) ?></span>
                            <span class="badge bg-light text-dark border"><?= e($pkg['difficulty']) ?></span>
                        </div>
                        <h5 class="fw-bold text-navy mb-2"><?= e($pkg['title']) ?></h5>
                        <p class="text-muted small flex-grow-1"><?= e(mb_strimwidth($pkg['description'] ?? '', 0, 125, '...')) ?></p>
                        <div class="d-flex justify-content-between text-muted small border-top pt-3 mb-3">
                            <span><i class="bi bi-list-check me-1"></i><?= (int)$pkg['total_questions'] ?> Soal</span>
                            <span><i class="bi bi-clock me-1"></i><?= (int)$pkg['duration_minutes'] ?> Menit</span>
                            <span class="text-success fw-semibold">Gratis</span>
                        </div>
                        <a href="<?= e(base_url($user ? 'peserta/packages.php' : 'auth/login.php')) ?>" class="btn btn-primary w-100">
                            Ikuti Simulasi
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Cara Mengikuti Try Out -->
<section id="panduan" class="py-5">
    <div class="container py-3">
        <div class="text-center mb-5">
            <span class="text-primary fw-semibold small text-uppercase">Panduan Singkat</span>
            <h2 class="fw-bold text-navy mt-1">Cara Mengikuti Try Out di CPNS SMART</h2>
        </div>
        <div class="row g-4 text-center">
            <div class="col-6 col-md-3">
                <div class="card-modern p-4 h-100">
                    <div class="badge bg-primary rounded-circle fs-5 mx-auto mb-3" style="width:42px;height:42px;display:flex;align-items:center;justify-content:center;">1</div>
                    <h6 class="fw-bold text-navy">Daftar Akun</h6>
                    <p class="small text-muted mb-0">Buat akun peserta secara gratis dalam 1 menit.</p>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card-modern p-4 h-100">
                    <div class="badge bg-primary rounded-circle fs-5 mx-auto mb-3" style="width:42px;height:42px;display:flex;align-items:center;justify-content:center;">2</div>
                    <h6 class="fw-bold text-navy">Pilih Paket</h6>
                    <p class="small text-muted mb-0">Pilih Try Out SKD Lengkap atau latihan fokus TWK/TIU/TKP.</p>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card-modern p-4 h-100">
                    <div class="badge bg-primary rounded-circle fs-5 mx-auto mb-3" style="width:42px;height:42px;display:flex;align-items:center;justify-content:center;">3</div>
                    <h6 class="fw-bold text-navy">Kerjakan CAT</h6>
                    <p class="small text-muted mb-0">Jawab soal dengan navigasi nomor dan penanda ragu-ragu.</p>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card-modern p-4 h-100">
                    <div class="badge bg-success rounded-circle fs-5 mx-auto mb-3" style="width:42px;height:42px;display:flex;align-items:center;justify-content:center;">4</div>
                    <h6 class="fw-bold text-navy">Evaluasi &amp; Ranking</h6>
                    <p class="small text-muted mb-0">Lihat hasil instan, pembahasan lengkap, peringkat, dan sertifikat PDF.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Testimoni & FAQ -->
<section class="py-5 bg-white border-top">
    <div class="container py-3">
        <div class="row g-5">
            <div class="col-lg-6">
                <span class="text-primary fw-semibold small text-uppercase">Pengalaman Pengguna</span>
                <h3 class="fw-bold text-navy mt-1 mb-4">Testimoni Peserta Latihan</h3>
                <div class="d-flex flex-column gap-3">
                    <div class="card-modern p-4">
                        <p class="small text-muted mb-2">"Tampilan CAT-nya sangat mirip suasana ujian sebenarnya. Fitur analisis submateri membantu saya sadar kalau selama ini lemah di deret angka dan penalaran analitis."</p>
                        <div class="fw-semibold small text-navy">— Ratna P., Pejuang Formasi Analis Kebijakan</div>
                    </div>
                    <div class="card-modern p-4">
                        <p class="small text-muted mb-2">"Pembahasan TKP-nya menjelaskan kenapa pilihan bernilai 5 dan 4 berbeda. Sangat membantu untuk menyamakan pola pikir profesional ASN."</p>
                        <div class="fw-semibold small text-navy">— Hendra K., Pejuang Formasi Pranata Komputer</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <span class="text-primary fw-semibold small text-uppercase">Pertanyaan Umum</span>
                <h3 class="fw-bold text-navy mt-1 mb-4">FAQ</h3>
                <div class="accordion" id="faqAccordion">
                    <div class="accordion-item border rounded-3 mb-2 overflow-hidden">
                        <h2 class="accordion-header"><button class="accordion-button fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">Apakah seluruh try out di CPNS SMART gratis?</button></h2>
                        <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqAccordion">
                            <div class="accordion-body small text-muted">Ya, siapa saja dapat mendaftar, mengikuti simulasi CAT, membaca pembahasan, melihat ranking, dan mengunduh sertifikat latihan secara gratis.</div>
                        </div>
                    </div>
                    <div class="accordion-item border rounded-3 mb-2 overflow-hidden">
                        <h2 class="accordion-header"><button class="accordion-button collapsed fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">Bagaimana jika koneksi terputus atau halaman ter-refresh saat ujian?</button></h2>
                        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body small text-muted">Setiap pilihan jawaban otomatis tersimpan ke database MySQL. Timer juga dihitung berdasarkan waktu berakhir di server sehingga sesi tetap aman saat halaman dimuat ulang.</div>
                        </div>
                    </div>
                    <div class="accordion-item border rounded-3 overflow-hidden">
                        <h2 class="accordion-header"><button class="accordion-button collapsed fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">Apakah sertifikat yang diterbitkan merupakan bukti kelulusan resmi BKN?</button></h2>
                        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body small text-muted">Bukan. Sertifikat digital CPNS SMART adalah sertifikat latihan/simulasi try out sebagai dokumentasi evaluasi belajar pribadi dan bukan dokumen kelulusan seleksi CPNS resmi pemerintah.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="bg-navy text-white py-4">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-2">
            <?= render_brand_logo(30, true) ?>
            <div>
                <div class="fw-bold small"><?= e($settings['site_name']) ?></div>
                <div class="opacity-75" style="font-size: 0.78rem;"><?= e($settings['footer_text']) ?></div>
            </div>
        </div>
        <div class="small opacity-75">
            <i class="bi bi-envelope me-1"></i> <?= e($settings['contact_email']) ?> &nbsp;|&nbsp;
            <i class="bi bi-whatsapp me-1"></i> <?= e($settings['contact_whatsapp']) ?>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(asset_url('js/app.js')) ?>"></script>
<script>
document.querySelectorAll('.preview-opt').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.preview-opt').forEach(b => b.classList.remove('btn-success', 'btn-danger', 'text-white'));
        const ok = btn.dataset.correct === '1';
        btn.classList.add(ok ? 'btn-success' : 'btn-danger', 'text-white');
        const fb = document.getElementById('previewFeedback');
        fb.className = 'small p-2 rounded-2 ' + (ok ? 'bg-success bg-opacity-10 text-success' : 'bg-danger bg-opacity-10 text-danger');
        fb.innerHTML = ok
            ? '<i class="bi bi-check-circle-fill me-1"></i><strong>Tepat!</strong> Ketetapan MPR berada tepat di bawah UUD NRI Tahun 1945 (Pasal 7 Ayat 1 UU 12/2011).'
            : '<i class="bi bi-x-circle-fill me-1"></i><strong>Kurang tepat.</strong> Jawaban yang benar adalah A. Ketetapan MPR.';
    });
});
</script>
</body>
</html>
