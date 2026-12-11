<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'profile';
    if ($action === 'profile') {
        $fullName = clean_input($_POST['full_name'] ?? '');
        $phone = clean_input($_POST['phone'] ?? '');
        $gender = in_array($_POST['gender'] ?? '', ['L', 'P'], true) ? $_POST['gender'] : null;
        $province = clean_input($_POST['province'] ?? '');
        $city = clean_input($_POST['city'] ?? '');
        $edu = clean_input($_POST['education_level'] ?? '');
        $target = clean_input($_POST['target_formation'] ?? '');

        if (mb_strlen($fullName) < 3) {
            set_flash('danger', 'Nama lengkap minimal 3 karakter.');
            redirect(base_url('peserta/profile.php'));
        }
        $pdo->prepare('UPDATE users SET full_name = ? WHERE id = ?')->execute([$fullName, $uid]);
        $_SESSION['user_name'] = $fullName;
        $pdo->prepare('INSERT INTO participant_profiles (user_id, phone, gender, province, city, education_level, target_formation) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE phone=VALUES(phone), gender=VALUES(gender), province=VALUES(province), city=VALUES(city), education_level=VALUES(education_level), target_formation=VALUES(target_formation)')
            ->execute([$uid, $phone ?: null, $gender, $province ?: null, $city ?: null, $edu ?: null, $target ?: null]);
        set_flash('success', 'Profil berhasil diperbarui.');
        redirect(base_url('peserta/profile.php'));
    }

    if ($action === 'password') {
        $old = (string)($_POST['old_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $conf = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($old, $user['password_hash'])) {
            set_flash('danger', 'Password lama tidak sesuai.');
        } elseif (strlen($new) < 8 || $new !== $conf) {
            set_flash('danger', 'Password baru minimal 8 karakter dan konfirmasi harus cocok.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_BCRYPT), $uid]);
            set_flash('success', 'Password akun berhasil diubah.');
        }
        redirect(base_url('peserta/profile.php'));
    }
}

$pageTitle = 'Profil Saya';
$pageSubtitle = 'Kelola informasi pribadi dan keamanan akun Anda';
require_once __DIR__ . '/../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../includes/sidebar_peserta.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" class="card-modern p-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <h6 class="fw-bold text-navy mb-3">Biodata Peserta</h6>
            <div class="row g-3 mb-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Nama Lengkap</label><input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Email (Tetap)</label><input type="email" class="form-control bg-light" value="<?= e($user['email']) ?>" disabled></div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">No. HP / WhatsApp</label><input type="text" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>"></div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Jenis Kelamin</label>
                    <select name="gender" class="form-select">
                        <option value="">-- Pilih --</option>
                        <option value="L" <?= ($user['gender'] ?? '') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                        <option value="P" <?= ($user['gender'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option>
                    </select>
                </div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Provinsi</label><input type="text" name="province" class="form-control" value="<?= e($user['province'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Kota / Kabupaten</label><input type="text" name="city" class="form-control" value="<?= e($user['city'] ?? '') ?>"></div>
            </div>
            <div class="row g-3 mb-4">
                <div class="col-md-4"><label class="form-label small fw-semibold">Pendidikan</label><input type="text" name="education_level" class="form-control" value="<?= e($user['education_level'] ?? '') ?>" placeholder="S1 / D3 / SMA"></div>
                <div class="col-md-8"><label class="form-label small fw-semibold">Target Formasi CPNS</label><input type="text" name="target_formation" class="form-control" value="<?= e($user['target_formation'] ?? '') ?>" placeholder="Contoh: Analis Kebijakan Ahli Pertama"></div>
            </div>
            <button type="submit" class="btn btn-primary px-4">Simpan Profil</button>
        </form>
    </div>
    <div class="col-lg-5">
        <form method="POST" class="card-modern p-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <h6 class="fw-bold text-navy mb-3">Ubah Password</h6>
            <div class="mb-3"><label class="form-label small fw-semibold">Password Saat Ini</label><input type="password" name="old_password" class="form-control" required></div>
            <div class="mb-3"><label class="form-label small fw-semibold">Password Baru (min. 8 karakter)</label><input type="password" name="new_password" class="form-control" minlength="8" required></div>
            <div class="mb-4"><label class="form-label small fw-semibold">Konfirmasi Password Baru</label><input type="password" name="confirm_password" class="form-control" minlength="8" required></div>
            <button type="submit" class="btn btn-navy w-100">Perbarui Password</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_scripts.php'; ?>
