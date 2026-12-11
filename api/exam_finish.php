<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    json_response(['success' => false, 'message' => 'Method not allowed'], 405);
}

$user = current_user();
if (!$user || $user['role'] !== 'peserta') {
    json_response(['success' => false, 'message' => 'Unauthorized'], 401);
}

require_csrf();
$pdo = getDB();
$uid = (int)$user['id'];

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}
$sessionId = (int)($input['session_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM exam_sessions WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([$sessionId, $uid]);
$session = $stmt->fetch();

if (!$session) {
    if (is_ajax_request()) {
        json_response(['success' => false, 'message' => 'Sesi ujian tidak ditemukan.'], 404);
    }
    set_flash('danger', 'Sesi ujian tidak ditemukan.');
    redirect(base_url('peserta/dashboard.php'));
}

$isExpired = time() >= strtotime($session['expires_at']);
$result = finalize_exam_session($pdo, $sessionId, $isExpired);

if (is_ajax_request()) {
    json_response([
        'success' => true,
        'result_id' => (int)$result['id'],
        'redirect_url' => base_url('peserta/result.php?id=' . (int)$result['id']),
    ]);
}

redirect(base_url('peserta/result.php?id=' . (int)$result['id']));
