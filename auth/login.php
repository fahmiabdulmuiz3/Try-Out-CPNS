<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/logo.php';

if ($existing = current_user()) {
    redirect(base_url($existing['role'] === 'admin' ? 'admin/dashboard.php' : 'peserta/dashboard.php'));
}

$error = '';
$identifier = '';

if (is_post()) {
    require_csrf();
    $identifier = clean_input($_POST['identifier'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $remember = !empty($_POST['remember']);

    if ($identifier === '' || $password === '') {
        $error = 'Username/email dan password wajib diisi.';
    } elseif (is_login_throttled($identifier)) {
        $error = 'Terlalu banyak percobaan login gagal. Silakan tunggu 15 menit sebelum mencoba kembali.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ((int)$user['is_active'] !== 1) {
                $error = 'Akun Anda sedang dinonaktifkan oleh administrator. Hubungi admin untuk informasi lebih lanjut.';
            } else {
                clear_login_attempts($identifier);
                login_user($user, $remember);
                set_flash('success', 'Selamat datang kembali, ' . $user['full_name'] . '!');
                redirect(base_url($user['role'] === 'admin' ? 'admin/dashboard.php' : 'peserta/dashboard.php'));
            }
        } else {
            record_login_attempt($identifier);
            $error = 'Username/email atau password tidak sesuai.';
        }
    }
}

$flash = get_flash();
$pageTitle = 'Login Akun';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="min-vh-100 d-flex align-items-center justify-content-center py-5 px-3" style="background: linear-gradient(135deg, #EFF6FF 0%, #F5F7FB 100%);">
    <div class="card-modern p-4 p-md-5 w-100" style="max-width: 440px;">
        <div class="text-center mb-4">
            <a href="<?= e(base_url()) ?>" class="d-inline-flex align-items-center gap-2 text-decoration-none text-navy fw-bold fs-4 mb-2">
                <?= render_brand_logo(40, false) ?>
                <?= render_brand_title(false) ?>
            </a>
            <p class="text-muted small mb-0">Masuk ke akun Anda untuk memulai simulasi CAT</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> small rounded-3 py-2"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger small rounded-3 py-2"><i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Username atau Email</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                    <input type="text" name="identifier" class="form-control" value="<?= e($identifier) ?>" placeholder="Masukkan username atau email" required autofocus>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                    <input type="password" name="password" id="loginPassword" class="form-control" placeholder="Masukkan password" required>
                    <button class="btn btn-outline-secondary" type="button" id="toggleLoginPass" aria-label="Tampilkan Password"><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="rememberMe" value="1">
                    <label class="form-check-label small text-muted" for="rememberMe">Ingat saya (30 hari)</label>
                </div>
                <a href="<?= e(base_url()) ?>" class="small text-decoration-none">Kembali ke Beranda</a>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Masuk Sekarang</button>
        </form>

        <div class="text-center mt-4 pt-3 border-top small">
            Belum punya akun? <a href="<?= e(base_url('auth/register.php')) ?>" class="fw-semibold text-decoration-none">Daftar Gratis</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('toggleLoginPass')?.addEventListener('click', function () {
    const inp = document.getElementById('loginPassword');
    const icon = this.querySelector('i');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.className = 'bi bi-eye-slash';
    } else {
        inp.type = 'password';
        icon.className = 'bi bi-eye';
    }
});
</script>
</body>
</html>
