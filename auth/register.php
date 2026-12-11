<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/logo.php';

if ($existing = current_user()) {
    redirect(base_url($existing['role'] === 'admin' ? 'admin/dashboard.php' : 'peserta/dashboard.php'));
}

$settings = get_website_settings();
$allowReg = ($settings['allow_registration'] ?? '1') === '1';

$errors = [];
$form = ['full_name' => '', 'username' => '', 'email' => ''];

if (is_post()) {
    require_csrf();
    if (!$allowReg) {
        $errors[] = 'Pendaftaran peserta baru sedang ditutup sementara oleh administrator.';
    } else {
        $form['full_name'] = clean_input($_POST['full_name'] ?? '');
        $form['username']  = strtolower(clean_input($_POST['username'] ?? ''));
        $form['email']     = strtolower(clean_input($_POST['email'] ?? ''));
        $password          = (string)($_POST['password'] ?? '');
        $confirm           = (string)($_POST['password_confirm'] ?? '');

        if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 3) {
            $errors[] = 'Nama lengkap minimal 3 karakter.';
        }
        if (!preg_match('/^[a-z0-9_.-]{4,30}$/', $form['username'])) {
            $errors[] = 'Username harus 4–30 karakter (huruf kecil, angka, titik, underscore, atau tanda hubung).';
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format alamat email tidak valid.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }

        if (empty($errors)) {
            $pdo = getDB();
            $chkEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chkEmail->execute([$form['email']]);
            if ($chkEmail->fetch()) {
                $errors[] = 'Alamat email sudah terdaftar. Silakan gunakan email lain atau login.';
            }

            $chkUser = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $chkUser->execute([$form['username']]);
            if ($chkUser->fetch()) {
                $errors[] = 'Username sudah digunakan. Pilih username lain.';
            }

            if (empty($errors)) {
                $pdo->beginTransaction();
                try {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $ins = $pdo->prepare('INSERT INTO users (full_name, username, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, "peserta", 1)');
                    $ins->execute([$form['full_name'], $form['username'], $form['email'], $hash]);
                    $newId = (int)$pdo->lastInsertId();

                    $pdo->prepare('INSERT INTO participant_profiles (user_id) VALUES (?)')->execute([$newId]);
                    $pdo->commit();

                    log_activity($newId, 'register', 'users', $newId, 'Registrasi akun peserta baru');
                    set_flash('success', 'Registrasi berhasil! Silakan login menggunakan username atau email Anda.');
                    redirect(base_url('auth/login.php'));
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Register error: ' . $e->getMessage());
                    $errors[] = 'Terjadi kesalahan saat menyimpan data registrasi.';
                }
            }
        }
    }
}

$pageTitle = 'Registrasi Peserta';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="min-vh-100 d-flex align-items-center justify-content-center py-5 px-3" style="background: linear-gradient(135deg, #EFF6FF 0%, #F5F7FB 100%);">
    <div class="card-modern p-4 p-md-5 w-100" style="max-width: 500px;">
        <div class="text-center mb-4">
            <a href="<?= e(base_url()) ?>" class="d-inline-flex align-items-center gap-2 text-decoration-none text-navy fw-bold fs-4 mb-2">
                <?= render_brand_logo(40, false) ?>
                <?= render_brand_title(false) ?>
            </a>
            <p class="text-muted small mb-0">Daftar gratis untuk mengikuti simulasi Try Out CAT CPNS</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger small rounded-3">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" id="registerForm" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Nama Lengkap</label>
                <input type="text" name="full_name" class="form-control" value="<?= e($form['full_name']) ?>" placeholder="Contoh: Andi Wijaya" required minlength="3">
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Username</label>
                    <input type="text" name="username" class="form-control" value="<?= e($form['username']) ?>" placeholder="andiwijaya" required pattern="[a-zA-Z0-9_.-]{4,30}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($form['email']) ?>" placeholder="andi@email.com" required>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Password (minimal 8 karakter)</label>
                <div class="input-group">
                    <input type="password" name="password" id="regPass" class="form-control" placeholder="Minimal 8 karakter" required minlength="8">
                    <button class="btn btn-outline-secondary toggle-pass" type="button" data-target="regPass"><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label small fw-semibold">Konfirmasi Password</label>
                <div class="input-group">
                    <input type="password" name="password_confirm" id="regPass2" class="form-control" placeholder="Ulangi password" required minlength="8">
                    <button class="btn btn-outline-secondary toggle-pass" type="button" data-target="regPass2"><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Daftar Sekarang</button>
        </form>

        <div class="text-center mt-4 pt-3 border-top small">
            Sudah memiliki akun? <a href="<?= e(base_url('auth/login.php')) ?>" class="fw-semibold text-decoration-none">Login di sini</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.toggle-pass').forEach(btn => {
    btn.addEventListener('click', function () {
        const inp = document.getElementById(this.dataset.target);
        const icon = this.querySelector('i');
        if (inp.type === 'password') {
            inp.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            inp.type = 'password';
            icon.className = 'bi bi-eye';
        }
    });
});
</script>
</body>
</html>
