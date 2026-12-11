<?php
/**
 * Engine Penilaian Otomatis CAT CPNS, Passing Grade, Analisis Kemampuan, & Sertifikat
 */

function get_passing_grade_config(PDO $pdo): array
{
    $defaults = [
        'TWK'   => ['min_score' => 60.00,  'max_score' => 150.00, 'points_per_correct' => 5.00],
        'TIU'   => ['min_score' => 70.00,  'max_score' => 175.00, 'points_per_correct' => 5.00],
        'TKP'   => ['min_score' => 90.00,  'max_score' => 225.00, 'points_per_correct' => 5.00],
        'TOTAL' => ['min_score' => 220.00, 'max_score' => 550.00, 'points_per_correct' => 0.00],
    ];
    try {
        $rows = $pdo->query('SELECT category_code, min_score, max_score, points_per_correct FROM passing_grade_settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['category_code']] = [
                'min_score' => (float)$row['min_score'],
                'max_score' => (float)$row['max_score'],
                'points_per_correct' => (float)$row['points_per_correct'],
            ];
        }
    } catch (Throwable $e) {
        // gunakan default
    }
    return $defaults;
}

/**
 * Evaluasi kelulusan passing grade secara murni (ketiga kategori wajib memenuhi ambang batas masing-masing)
 */
function evaluate_passing_grade(
    float $twkScore,
    float $tiuScore,
    float $tkpScore,
    float $twkMin = 60.0,
    float $tiuMin = 70.0,
    float $tkpMin = 90.0
): array {
    $twkPassed = $twkScore >= $twkMin;
    $tiuPassed = $tiuScore >= $tiuMin;
    $tkpPassed = $tkpScore >= $tkpMin;
    $totalScore = $twkScore + $tiuScore + $tkpScore;
    $totalMin = $twkMin + $tiuMin + $tkpMin;
    $isPassed = $twkPassed && $tiuPassed && $tkpPassed;

    return [
        'twk_score' => round($twkScore, 2),
        'tiu_score' => round($tiuScore, 2),
        'tkp_score' => round($tkpScore, 2),
        'total_score' => round($totalScore, 2),
        'twk_min' => round($twkMin, 2),
        'tiu_min' => round($tiuMin, 2),
        'tkp_min' => round($tkpMin, 2),
        'total_min' => round($totalMin, 2),
        'twk_passed' => $twkPassed ? 1 : 0,
        'tiu_passed' => $tiuPassed ? 1 : 0,
        'tkp_passed' => $tkpPassed ? 1 : 0,
        'is_passed' => $isPassed ? 1 : 0,
        'status_label' => $isPassed ? 'MEMENUHI PASSING GRADE' : 'BELUM MEMENUHI PASSING GRADE',
    ];
}

/**
 * Hitung dan simpan hasil ujian secara atomik dalam transaksi database.
 * Idempotent: jika sesi sudah diselesaikan, langsung kembalikan result yang sudah ada.
 */
function finalize_exam_session(PDO $pdo, int $sessionId, bool $isExpired = false): array
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT s.*, p.twk_count, p.tiu_count, p.tkp_count, p.passing_twk, p.passing_tiu, p.passing_tkp,
                   p.certificate_mode, p.package_type
            FROM exam_sessions s
            JOIN tryout_packages p ON p.id = s.package_id
            WHERE s.id = ?
            FOR UPDATE
        ');
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch();

        if (!$session) {
            throw new RuntimeException('Sesi ujian tidak ditemukan.');
        }

        // Cek jika sudah ada hasil
        $existingStmt = $pdo->prepare('SELECT * FROM exam_results WHERE session_id = ? LIMIT 1');
        $existingStmt->execute([$sessionId]);
        $existingResult = $existingStmt->fetch();
        if ($existingResult) {
            $pdo->commit();
            return $existingResult;
        }

        $pgConfig = get_passing_grade_config($pdo);
        $twkPoints = (float)($pgConfig['TWK']['points_per_correct'] ?: 5.0);
        $tiuPoints = (float)($pgConfig['TIU']['points_per_correct'] ?: 5.0);

        $questionIds = json_decode($session['question_order_json'], true) ?: [];
        $totalQuestions = count($questionIds);

        // Ambil jawaban peserta + info soal + opsi terpilih
        $ansStmt = $pdo->prepare('
            SELECT pa.question_id, pa.selected_option_id, pa.selected_label,
                   c.code AS category_code,
                   qo.is_correct, qo.score_weight
            FROM participant_answers pa
            JOIN questions q ON q.id = pa.question_id
            JOIN categories c ON c.id = q.category_id
            LEFT JOIN question_options qo ON qo.id = pa.selected_option_id AND qo.question_id = pa.question_id
            WHERE pa.session_id = ?
        ');
        $ansStmt->execute([$sessionId]);
        $answers = $ansStmt->fetchAll();

        $answeredCount = 0;
        $twkCorrect = 0;
        $tiuCorrect = 0;
        $twkScore = 0.0;
        $tiuScore = 0.0;
        $tkpScore = 0.0;

        foreach ($answers as $ans) {
            if (empty($ans['selected_option_id'])) {
                continue;
            }
            $answeredCount++;
            $cat = $ans['category_code'];
            if ($cat === 'TWK') {
                if ((int)$ans['is_correct'] === 1) {
                    $twkCorrect++;
                    $twkScore += $twkPoints;
                }
            } elseif ($cat === 'TIU') {
                if ((int)$ans['is_correct'] === 1) {
                    $tiuCorrect++;
                    $tiuScore += $tiuPoints;
                }
            } elseif ($cat === 'TKP') {
                $tkpScore += (float)$ans['score_weight'];
            }
        }

        $unansweredCount = max(0, $totalQuestions - $answeredCount);

        // Ambang batas paket (jika paket khusus per kategori, kategori yang tidak diujikan min = 0)
        $twkMin = ((int)$session['twk_count'] > 0) ? (float)$session['passing_twk'] : 0.0;
        $tiuMin = ((int)$session['tiu_count'] > 0) ? (float)$session['passing_tiu'] : 0.0;
        $tkpMin = ((int)$session['tkp_count'] > 0) ? (float)$session['passing_tkp'] : 0.0;

        $eval = evaluate_passing_grade($twkScore, $tiuScore, $tkpScore, $twkMin, $tiuMin, $tkpMin);

        // Hitung durasi pengerjaan (dibatasi maksimal waktu expired)
        $startedTs = strtotime($session['started_at']);
        $expiresTs = strtotime($session['expires_at']);
        $nowTs = time();
        $finishTs = $isExpired ? min($nowTs, $expiresTs) : min($nowTs, $expiresTs);
        $finishedAt = date('Y-m-d H:i:s', max($startedTs, $finishTs));
        $durationSeconds = max(1, (int)($finishTs - $startedTs));

        $newStatus = $isExpired ? 'expired' : 'completed';
        $pdo->prepare('UPDATE exam_sessions SET status = ?, finished_at = ? WHERE id = ?')
            ->execute([$newStatus, $finishedAt, $sessionId]);

        $insResult = $pdo->prepare('
            INSERT INTO exam_results (
                session_id, user_id, package_id, total_questions, answered_count, unanswered_count,
                twk_correct, tiu_correct, twk_score, tiu_score, tkp_score, total_score,
                twk_min, tiu_min, tkp_min, total_min,
                twk_passed, tiu_passed, tkp_passed, is_passed, duration_seconds
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $insResult->execute([
            $sessionId,
            (int)$session['user_id'],
            (int)$session['package_id'],
            $totalQuestions,
            $answeredCount,
            $unansweredCount,
            $twkCorrect,
            $tiuCorrect,
            $eval['twk_score'],
            $eval['tiu_score'],
            $eval['tkp_score'],
            $eval['total_score'],
            $eval['twk_min'],
            $eval['tiu_min'],
            $eval['tkp_min'],
            $eval['total_min'],
            $eval['twk_passed'],
            $eval['tiu_passed'],
            $eval['tkp_passed'],
            $eval['is_passed'],
            $durationSeconds,
        ]);

        $resultId = (int)$pdo->lastInsertId();

        // Terbitkan sertifikat jika memenuhi ketentuan paket
        $certMode = $session['certificate_mode'] ?? 'all';
        $shouldIssueCert = ($certMode === 'all') || ($certMode === 'passed_only' && $eval['is_passed'] === 1);
        if ($shouldIssueCert) {
            issue_certificate_for_result($pdo, $resultId, (int)$session['user_id'], (int)$session['package_id']);
        }

        $pdo->commit();

        log_activity(
            (int)$session['user_id'],
            'finish_exam',
            'exam_results',
            $resultId,
            sprintf('Menyelesaikan try out dengan skor Total %.0f (TWK %.0f, TIU %.0f, TKP %.0f)', $eval['total_score'], $eval['twk_score'], $eval['tiu_score'], $eval['tkp_score'])
        );

        $stmtFetch = $pdo->prepare('SELECT * FROM exam_results WHERE id = ?');
        $stmtFetch->execute([$resultId]);
        return $stmtFetch->fetch();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function issue_certificate_for_result(PDO $pdo, int $resultId, int $userId, int $packageId): void
{
    $settings = get_website_settings();
    $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper($settings['certificate_prefix'] ?? 'CPNSSMART')) ?: 'CPNSSMART';
    $certNumber = sprintf('%s/%s/%04d/%05d', $prefix, date('Y'), $packageId, $resultId);
    $hash = md5($certNumber . '|' . $userId . '|' . $resultId . '|' . bin2hex(random_bytes(8)));

    $stmt = $pdo->prepare('INSERT IGNORE INTO certificates (result_id, user_id, package_id, certificate_number, verification_hash) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$resultId, $userId, $packageId, $certNumber, $hash]);
}

/**
 * Cek apakah pembahasan boleh dibuka untuk suatu hasil ujian
 */
function can_view_discussion(array $package): bool
{
    $mode = $package['discussion_release_mode'] ?? 'immediate';
    if ($mode === 'immediate') {
        return true;
    }
    if ($mode === 'after_package_end') {
        if (empty($package['end_date'])) {
            return true;
        }
        return time() >= strtotime($package['end_date']);
    }
    if ($mode === 'manual') {
        return (int)($package['is_discussion_published'] ?? 0) === 1;
    }
    return false;
}

/**
 * Hitung status indikator warna kategori (success / warning / danger)
 */
function get_category_badge_state(float $score, float $minScore): array
{
    if ($minScore <= 0) {
        return ['color' => 'secondary', 'label' => 'Tidak Diujikan', 'icon' => 'dash-circle'];
    }
    if ($score >= $minScore) {
        return ['color' => 'success', 'label' => 'Memenuhi Passing Grade', 'icon' => 'check-circle-fill'];
    }
    if ($score >= ($minScore * 0.85)) {
        return ['color' => 'warning', 'label' => 'Mendekati Passing Grade', 'icon' => 'exclamation-triangle-fill'];
    }
    return ['color' => 'danger', 'label' => 'Belum Memenuhi Passing Grade', 'icon' => 'x-circle-fill'];
}

/**
 * Analisis rekomendasi personal berdasarkan hasil pengerjaan dan subkategori peserta
 */
function generate_personalized_recommendations(PDO $pdo, int $userId, ?int $resultId = null): array
{
    $recommendations = [];

    // Ambil hasil terbaru atau hasil spesifik
    if ($resultId) {
        $stmt = $pdo->prepare('SELECT r.*, p.twk_count, p.tiu_count, p.tkp_count FROM exam_results r JOIN tryout_packages p ON p.id = r.package_id WHERE r.id = ? AND r.user_id = ?');
        $stmt->execute([$resultId, $userId]);
        $latest = $stmt->fetch();
    } else {
        $stmt = $pdo->prepare('SELECT r.*, p.twk_count, p.tiu_count, p.tkp_count FROM exam_results r JOIN tryout_packages p ON p.id = r.package_id WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 1');
        $stmt->execute([$userId]);
        $latest = $stmt->fetch();
    }

    if (!$latest) {
        return [[
            'category' => 'UMUM',
            'level' => 'info',
            'title' => 'Mulai Simulasi CAT Pertama Anda',
            'message' => 'Anda belum menyelesaikan simulasi try out. Ikuti paket Try Out SKD Lengkap untuk memetakan kemampuan awal TWK, TIU, dan TKP Anda.'
        ]];
    }

    // Analisis performa subkategori milik peserta
    $subStmt = $pdo->prepare('
        SELECT c.code AS cat_code, sc.name AS subcat_name,
               COUNT(*) AS total_answered,
               AVG(CASE
                   WHEN c.code IN ("TWK", "TIU") THEN IF(qo.is_correct = 1, 100, 0)
                   ELSE (COALESCE(qo.score_weight, 0) / 5.0) * 100
               END) AS mastery_pct
        FROM participant_answers pa
        JOIN exam_sessions es ON es.id = pa.session_id
        JOIN questions q ON q.id = pa.question_id
        JOIN categories c ON c.id = q.category_id
        LEFT JOIN subcategories sc ON sc.id = q.subcategory_id
        LEFT JOIN question_options qo ON qo.id = pa.selected_option_id
        WHERE es.user_id = ? ' . ($resultId ? 'AND es.id = ?' : '') . '
        GROUP BY c.code, sc.id, sc.name
        HAVING sc.name IS NOT NULL
        ORDER BY mastery_pct ASC
    ');
    $params = [$userId];
    if ($resultId) {
        $params[] = (int)$latest['session_id'];
    }
    $subStmt->execute($params);
    $subStats = $subStmt->fetchAll();

    $weakByCat = ['TWK' => [], 'TIU' => [], 'TKP' => []];
    $strongByCat = ['TWK' => [], 'TIU' => [], 'TKP' => []];
    foreach ($subStats as $row) {
        $cat = $row['cat_code'];
        if ((float)$row['mastery_pct'] < 65) {
            $weakByCat[$cat][] = $row['subcat_name'];
        } else {
            $strongByCat[$cat][] = $row['subcat_name'];
        }
    }

    // TWK
    if ((float)$latest['twk_min'] > 0) {
        if ((int)$latest['twk_passed'] === 1) {
            $kuat = !empty($strongByCat['TWK']) ? implode(', ', array_slice($strongByCat['TWK'], 0, 3)) : 'Pancasila, UUD 1945, dan Nasionalisme';
            $recommendations[] = [
                'category' => 'TWK',
                'level' => 'success',
                'title' => 'TWK Memenuhi Passing Grade (' . number_format((float)$latest['twk_score'], 0) . '/' . number_format((float)$latest['twk_min'], 0) . ')',
                'message' => 'Nilai TWK Anda sudah melampaui ambang batas. Pertahankan penguasaan pada materi ' . $kuat . ' serta perbanyak latihan soal penalaran studi kasus kebangsaan.'
            ];
        } else {
            $lemah = !empty($weakByCat['TWK']) ? implode(', ', array_slice($weakByCat['TWK'], 0, 3)) : 'Pilar Negara, Bela Negara, dan Integritas';
            $recommendations[] = [
                'category' => 'TWK',
                'level' => 'danger',
                'title' => 'TWK Perlu Ditingkatkan (' . number_format((float)$latest['twk_score'], 0) . '/' . number_format((float)$latest['twk_min'], 0) . ')',
                'message' => 'Nilai TWK Anda belum mencapai target minimum ' . number_format((float)$latest['twk_min'], 0) . '. Fokuskan latihan pada submateri ' . $lemah . ' dan implementasi pasal-pasal UUD 1945.'
            ];
        }
    }

    // TIU
    if ((float)$latest['tiu_min'] > 0) {
        if ((int)$latest['tiu_passed'] === 1) {
            $kuat = !empty($strongByCat['TIU']) ? implode(', ', array_slice($strongByCat['TIU'], 0, 3)) : 'penalaran verbal, numerik, dan silogisme';
            $recommendations[] = [
                'category' => 'TIU',
                'level' => 'success',
                'title' => 'TIU Memenuhi Passing Grade (' . number_format((float)$latest['tiu_score'], 0) . '/' . number_format((float)$latest['tiu_min'], 0) . ')',
                'message' => 'Nilai TIU Anda sudah memenuhi ambang batas. Pertahankan ketelitian dan kecepatan pengerjaan pada materi ' . $kuat . '.'
            ];
        } else {
            $lemah = !empty($weakByCat['TIU']) ? implode(', ', array_slice($weakByCat['TIU'], 0, 3)) : 'numerik, deret angka, dan penalaran logis/analitis';
            $recommendations[] = [
                'category' => 'TIU',
                'level' => 'danger',
                'title' => 'TIU Belum Mencapai Target (' . number_format((float)$latest['tiu_score'], 0) . '/' . number_format((float)$latest['tiu_min'], 0) . ')',
                'message' => 'Nilai TIU Anda belum mencapai target minimum ' . number_format((float)$latest['tiu_min'], 0) . '. Tingkatkan latihan ' . $lemah . ' dengan target waktu di bawah 50 detik per soal.'
            ];
        }
    }

    // TKP
    if ((float)$latest['tkp_min'] > 0) {
        if ((int)$latest['tkp_passed'] === 1) {
            $kuat = !empty($strongByCat['TKP']) ? implode(', ', array_slice($strongByCat['TKP'], 0, 3)) : 'pelayanan publik, integritas, dan kerja sama';
            $recommendations[] = [
                'category' => 'TKP',
                'level' => 'success',
                'title' => 'TKP Memenuhi Passing Grade (' . number_format((float)$latest['tkp_score'], 0) . '/' . number_format((float)$latest['tkp_min'], 0) . ')',
                'message' => 'Nilai TKP Anda sudah memenuhi passing grade. Pertahankan kemampuan ' . $kuat . ' serta konsistensi memilih sikap ASN paling solutif dan profesional.'
            ];
        } else {
            $lemah = !empty($weakByCat['TKP']) ? implode(', ', array_slice($weakByCat['TKP'], 0, 3)) : 'Pelayanan Publik, Jejaring Kerja, dan TIK';
            $recommendations[] = [
                'category' => 'TKP',
                'level' => 'warning',
                'title' => 'TKP Perlu Penguatan Skor Maksimal (' . number_format((float)$latest['tkp_score'], 0) . '/' . number_format((float)$latest['tkp_min'], 0) . ')',
                'message' => 'Skor TKP Anda masih di bawah ' . number_format((float)$latest['tkp_min'], 0) . '. Biasakan mengidentifikasi opsi bernilai poin 5 pada aspek ' . $lemah . ' dengan prinsip berorientasi pelayanan, akuntabel, dan kolaboratif.'
            ];
        }
    }

    return $recommendations;
}
