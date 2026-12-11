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
$questionId = (int)($input['question_id'] ?? 0);
$optionId = isset($input['option_id']) && $input['option_id'] !== '' && $input['option_id'] !== null ? (int)$input['option_id'] : null;
$isDoubtful = !empty($input['is_doubtful']) ? 1 : 0;
$currentIndex = isset($input['current_index']) ? max(0, (int)$input['current_index']) : null;

$stmt = $pdo->prepare('SELECT * FROM exam_sessions WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([$sessionId, $uid]);
$session = $stmt->fetch();

if (!$session) {
    json_response(['success' => false, 'message' => 'Sesi ujian tidak ditemukan.'], 404);
}

if ($session['status'] !== 'in_progress') {
    $resStmt = $pdo->prepare('SELECT id FROM exam_results WHERE session_id = ? LIMIT 1');
    $resStmt->execute([$sessionId]);
    $resId = (int)$resStmt->fetchColumn();
    json_response([
        'success' => false,
        'finished' => true,
        'result_id' => $resId,
        'message' => 'Ujian telah berakhir dan tidak dapat diubah lagi.'
    ], 409);
}

// Validasi waktu server
if (time() >= strtotime($session['expires_at'])) {
    $res = finalize_exam_session($pdo, $sessionId, true);
    json_response([
        'success' => false,
        'expired' => true,
        'result_id' => (int)$res['id'],
        'message' => 'Waktu ujian telah habis. Jawaban Anda telah dikumpulkan otomatis.'
    ], 409);
}

$orderIds = json_decode($session['question_order_json'], true) ?: [];
if (!in_array($questionId, $orderIds, true)) {
    json_response(['success' => false, 'message' => 'Soal tidak terdaftar dalam sesi ujian ini.'], 400);
}

$selectedLabel = null;
if ($optionId !== null) {
    $optStmt = $pdo->prepare('SELECT id, option_label FROM question_options WHERE id = ? AND question_id = ? LIMIT 1');
    $optStmt->execute([$optionId, $questionId]);
    $optRow = $optStmt->fetch();
    if (!$optRow) {
        json_response(['success' => false, 'message' => 'Opsi jawaban tidak valid.'], 400);
    }
    $selectedLabel = $optRow['option_label'];
}

$upStmt = $pdo->prepare('
    INSERT INTO participant_answers (session_id, question_id, selected_option_id, selected_label, is_doubtful, answered_at)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        selected_option_id = VALUES(selected_option_id),
        selected_label = VALUES(selected_label),
        is_doubtful = VALUES(is_doubtful),
        answered_at = IF(VALUES(selected_option_id) IS NOT NULL, NOW(), NULL)
');
$upStmt->execute([
    $sessionId,
    $questionId,
    $optionId,
    $selectedLabel,
    $isDoubtful,
    $optionId !== null ? date('Y-m-d H:i:s') : null,
]);

if ($currentIndex !== null) {
    $pdo->prepare('UPDATE exam_sessions SET current_question_index = ? WHERE id = ?')->execute([$currentIndex, $sessionId]);
}

$remainingSeconds = max(0, strtotime($session['expires_at']) - time());

json_response([
    'success' => true,
    'remaining_seconds' => $remainingSeconds,
    'selected_label' => $selectedLabel,
    'is_doubtful' => $isDoubtful,
]);
