<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = getDB();

if (is_post()) {
    require_csrf();
    $keys = ['site_name', 'site_tagline', 'site_description', 'contact_email', 'contact_whatsapp', 'footer_text', 'tie_breaker_mode', 'certificate_prefix'];
    $stmt = $pdo->prepare('INSERT INTO website_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($keys as $k) {
        $stmt->execute([$k, clean_input($_POST[$k] ?? '')]);
    }
    $stmt->execute(['allow_registration', !empty($_POST['allow_registration']) ? '1' : '0']);
    log_activity((int)$admin['id'], 'update_settings', 'website_settings', 1, 'Memperbarui pengaturan website');
    set_flash('success', 'Pengaturan website berhasil disimpan.');
    redirect(base_url('admin/settings/index.php'));
}

$settings = get_website_settings();
$pageTitle = 'Pengaturan Website';
$pageSubtitle = 'Konfigurasi identitas aplikasi, kontak, registrasi, dan tie-breaker ranking';
require_once __DIR__ . '/../../includes/head_assets.php';
?>
<div class="app-shell">
<?php require_once __DIR__ . '/../../includes/sidebar_admin.php'; ?>
<div class="app-main">
<?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

<form method="POST" class="card-modern p-4" style="max-width: 820px;">
    <?= csrf_field() ?>
    <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Nama Aplikasi</label><input type="text" name="site_name" class="form-control" value="<?= e($settings['site_name']) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Tagline</label><input type="text" name="site_tagline" class="form-control" value="<?= e($settings['site_tagline']) ?>" required></div>
    </div>
    <div class="mb-3"><label class="form-label small fw-semibold">Deskripsi Website</label><textarea name="site_description" class="form-control" rows="2"><?= e($settings['site_description']) ?></textarea></div>
    <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Email Kontak</label><input type="email" name="contact_email" class="form-control" value="<?= e($settings['contact_email']) ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">WhatsApp Kontak</label><input type="text" name="contact_whatsapp" class="form-control" value="<?= e($settings['contact_whatsapp']) ?>"></div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label small fw-semibold">Tie-Breaker Ranking Nilai Sama</label>
            <select name="tie_breaker_mode" class="form-select">
                <option value="tkp_tiu_twk_time" <?= ($settings['tie_breaker_mode'] ?? '') === 'tkp_tiu_twk_time' ? 'selected' : '' ?>>TKP Tertinggi -> TIU -> TWK -> Waktu Tercepat</option>
                <option value="time_only" <?= ($settings['tie_breaker_mode'] ?? '') === 'time_only' ? 'selected' : '' ?>>Waktu Penyelesaian Tercepat</option>
            </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Prefix Nomor Sertifikat</label><input type="text" name="certificate_prefix" class="form-control" value="<?= e($settings['certificate_prefix']) ?>"></div>
    </div>
    <div class="mb-3"><label class="form-label small fw-semibold">Teks Footer</label><input type="text" name="footer_text" class="form-control" value="<?= e($settings['footer_text']) ?>"></div>
    <div class="form-check form-switch mb-4">
        <input class="form-check-input" type="checkbox" name="allow_registration" value="1" id="allowRegSw" <?= ($settings['allow_registration'] ?? '1') === '1' ? 'checked' : '' ?>>
        <label class="form-check-label small fw-semibold" for="allowRegSw">Izinkan Registrasi Peserta Baru (Publik)</label>
    </div>
    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Pengaturan</button>
</form>

<?php require_once __DIR__ . '/../../includes/footer_scripts.php'; ?>
