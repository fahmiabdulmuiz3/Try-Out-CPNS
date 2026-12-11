<?php
/**
 * Generator SQL Lengkap database/cpns_smart_db.sql
 * Menggabungkan schema.sql + data awal (users, categories, subcategories, 169 soal, paket try out, settings, & sampel hasil ujian).
 */

$schemaSql = file_get_contents(__DIR__ . '/schema.sql');
if ($schemaSql === false) {
    exit("schema.sql tidak ditemukan\n");
}

// Hapus COMMIT; di akhir schema.sql sementara agar kita lanjut di transaksi / script yang sama
$schemaSql = preg_replace('/\bCOMMIT;\s*$/i', '', $schemaSql);

$twk = require __DIR__ . '/seed_twk.php';
$tiu = require __DIR__ . '/seed_tiu.php';
$tkp = require __DIR__ . '/seed_tkp.php';

$sqlEscape = static function (?string $val): string {
    if ($val === null) {
        return 'NULL';
    }
    $escaped = str_replace(
        ['\\', "\0", "\n", "\r", "'", '"', "\x1a"],
        ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
        $val
    );
    return "'" . $escaped . "'";
};

$out = [];
$out[] = $schemaSql;
$out[] = "\n-- ============================================================================\n-- DATA AWAL CPNS SMART\n-- ============================================================================\n";

// 1. Users (Admin & Peserta)
$adminHash = password_hash('Admin123!', PASSWORD_BCRYPT);
$pesertaHash = password_hash('Peserta123!', PASSWORD_BCRYPT);

$users = [
    [1, 'Administrator CPNS SMART', 'admin', 'admin@cpnssmart.id', $adminHash, 'admin'],
    [2, 'Budi Santoso', 'peserta', 'peserta@cpnssmart.id', $pesertaHash, 'peserta'],
    [3, 'Siti Aminah', 'sitiaminah', 'siti.aminah@example.com', $pesertaHash, 'peserta'],
    [4, 'Rizky Pratama', 'rizkypratama', 'rizky.pratama@example.com', $pesertaHash, 'peserta'],
    [5, 'Dewi Lestari', 'dewilestari', 'dewi.lestari@example.com', $pesertaHash, 'peserta'],
];

$out[] = "INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `password_hash`, `role`, `is_active`) VALUES";
$uLines = [];
foreach ($users as $u) {
    $uLines[] = sprintf("(%d, %s, %s, %s, %s, %s, 1)", $u[0], $sqlEscape($u[1]), $sqlEscape($u[2]), $sqlEscape($u[3]), $sqlEscape($u[4]), $sqlEscape($u[5]));
}
$out[] = implode(",\n", $uLines) . ";\n";

$out[] = "INSERT INTO `participant_profiles` (`user_id`, `phone`, `gender`, `province`, `city`, `education_level`, `target_formation`) VALUES
(2, '081234567891', 'L', 'DKI Jakarta', 'Jakarta Selatan', 'S1', 'Analis Kebijakan Ahli Pertama'),
(3, '081234567892', 'P', 'Jawa Barat', 'Bandung', 'S1', 'Pranata Komputer Ahli Pertama'),
(4, '081234567893', 'L', 'Jawa Tengah', 'Semarang', 'S1', 'Auditor Ahli Pertama'),
(5, '081234567894', 'P', 'Jawa Timur', 'Surabaya', 'S1', 'Perencana Ahli Pertama');\n";

// 2. Categories
$out[] = "INSERT INTO `categories` (`id`, `code`, `name`, `description`, `default_question_count`, `max_score_per_question`, `sort_order`, `is_active`) VALUES
(1, 'TWK', 'Tes Wawasan Kebangsaan', 'Mengukur penguasaan pengetahuan dan kemampuan mengimplementasikan nilai Pancasila, UUD 1945, Bhinneka Tunggal Ika, NKRI, Nasionalisme, Integritas, dan Bela Negara.', 30, 5.00, 1, 1),
(2, 'TIU', 'Tes Intelegensia Umum', 'Mengukur kemampuan verbal, numerik, penalaran logis, analitis, serta kemampuan figural.', 35, 5.00, 2, 1),
(3, 'TKP', 'Tes Karakteristik Pribadi', 'Mengukur sikap pelayanan publik, jejaring kerja, sosial budaya, TIK, profesionalisme, integritas, serta anti-radikalisme.', 45, 5.00, 3, 1);\n";

// 3. Subcategories (10 TWK + 15 TIU + 13 TKP)
$subcategoriesList = [
    1 => ['Nasionalisme', 'Integritas', 'Bela Negara', 'Pilar Negara', 'Pancasila', 'UUD 1945', 'NKRI', 'Bhinneka Tunggal Ika', 'Sejarah Perjuangan Bangsa', 'Sistem Ketatanegaraan Indonesia'],
    2 => ['Sinonim', 'Antonim', 'Analogi Kata', 'Pengelompokan Kata', 'Deret Angka', 'Aritmetika', 'Perbandingan', 'Persentase', 'Soal Cerita Matematika', 'Penalaran Logis', 'Silogisme', 'Analisis Pernyataan', 'Kemampuan Verbal', 'Kemampuan Numerik', 'Kemampuan Figural'],
    3 => ['Pelayanan Publik', 'Jejaring Kerja', 'Sosial Budaya', 'Teknologi Informasi dan Komunikasi', 'Profesionalisme', 'Integritas Diri', 'Semangat Berprestasi', 'Kreativitas dan Inovasi', 'Orientasi pada Hasil', 'Kemampuan Beradaptasi', 'Pengambilan Keputusan', 'Kerja Sama', 'Pengendalian Diri'],
];

$subIdMap = [];
$subIdCounter = 1;
$subLines = [];
foreach ($subcategoriesList as $catId => $names) {
    foreach ($names as $name) {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        $subIdMap[$catId . '|' . $name] = $subIdCounter;
        $subLines[] = sprintf("(%d, %d, %s, %s, 1)", $subIdCounter, $catId, $sqlEscape($name), $sqlEscape($slug));
        $subIdCounter++;
    }
}
$out[] = "INSERT INTO `subcategories` (`id`, `category_id`, `name`, `slug`, `is_active`) VALUES\n" . implode(",\n", $subLines) . ";\n";

// 4. Passing Grade & Website Settings
$out[] = "INSERT INTO `passing_grade_settings` (`category_code`, `min_score`, `max_score`, `points_per_correct`, `updated_by`) VALUES
('TWK', 65.00, 150.00, 5.00, 1),
('TIU', 80.00, 175.00, 5.00, 1),
('TKP', 166.00, 225.00, 5.00, 1),
('TOTAL', 311.00, 550.00, 0.00, 1);\n";

$out[] = "INSERT INTO `website_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('site_name', 'CPNS SMART', 'general'),
('site_tagline', 'Persiapkan Dirimu, Raih Kesempatan Menjadi ASN.', 'general'),
('site_description', 'Platform simulasi dan try out CPNS berbasis Computer Assisted Test (CAT) untuk persiapan SKD TWK, TIU, dan TKP.', 'general'),
('contact_email', 'support@cpnssmart.id', 'contact'),
('contact_whatsapp', '0812-3456-7890', 'contact'),
('footer_text', '© 2026 CPNS SMART. Platform Simulasi Latihan CAT CPNS Independen.', 'general'),
('tie_breaker_mode', 'tkp_tiu_twk_time', 'exam'),
('certificate_prefix', 'CPNSSMART', 'certificate'),
('allow_registration', '1', 'auth');\n";

// 5. Questions, Options, Discussions
$qSql = [];
$optSql = [];
$discSql = [];
$qId = 1;
$twkIds = [];
$tiuIds = [];
$tkpIds = [];

$labels = ['A', 'B', 'C', 'D', 'E'];

$addQuestionBatch = static function (array $items, int $catId, bool $isTkp, bool $allowRotate) use (&$qId, &$qSql, &$optSql, &$discSql, &$twkIds, &$tiuIds, &$tkpIds, $subIdMap, $sqlEscape, $labels) {
    foreach ($items as $idx => $item) {
        $subId = $subIdMap[$catId . '|' . $item['sub']] ?? null;
        $img = $item['img'] ?? null;
        $ref = $item['ref'] ?? null;

        $qSql[] = sprintf(
            "(%d, %d, %s, %s, %s, %s, %s, 1, 1)",
            $qId,
            $catId,
            $subId ? (string)$subId : 'NULL',
            $sqlEscape($item['diff']),
            $sqlEscape($item['q']),
            $sqlEscape($img),
            $sqlEscape($ref)
        );

        // Rotasi posisi pilihan secara deterministik untuk TWK/TKP/TIU non-gambar agar kunci jawaban merata A-E
        $shift = ($allowRotate && empty($img)) ? (($idx * 3 + $catId) % 5) : 0;

        $origOpts = $item['opts'];
        $rotatedOpts = [];
        for ($i = 0; $i < 5; $i++) {
            $newLabel = $labels[$i];
            $srcLabel = $labels[($i + $shift) % 5];
            $rotatedOpts[$newLabel] = [
                'text' => $origOpts[$srcLabel],
                'src' => $srcLabel,
            ];
        }

        foreach ($rotatedOpts as $lbl => $info) {
            $srcLbl = $info['src'];
            if ($isTkp) {
                $weight = (float)$item['weights'][$srcLbl];
                $isCorrect = ($weight >= 5.0) ? 1 : 0;
            } else {
                $isCorrect = ($srcLbl === $item['ans']) ? 1 : 0;
                $weight = $isCorrect ? 5.0 : 0.0;
            }
            $optSql[] = sprintf(
                "(%d, %s, %s, %d, %.2F)",
                $qId,
                $sqlEscape($lbl),
                $sqlEscape($info['text']),
                $isCorrect,
                $weight
            );
        }

        $discSql[] = sprintf("(%d, %s, %s)", $qId, $sqlEscape($item['disc']), $sqlEscape($ref));

        if ($catId === 1) {
            $twkIds[] = $qId;
        } elseif ($catId === 2) {
            $tiuIds[] = $qId;
        } else {
            $tkpIds[] = $qId;
        }
        $qId++;
    }
};

$addQuestionBatch($twk, 1, false, true);
$addQuestionBatch($tiu, 2, false, true);
$addQuestionBatch($tkp, 3, true, true);

$out[] = "INSERT INTO `questions` (`id`, `category_id`, `subcategory_id`, `difficulty`, `question_text`, `image_path`, `source_reference`, `is_active`, `created_by`) VALUES\n" . implode(",\n", $qSql) . ";\n";
$out[] = "INSERT INTO `question_options` (`question_id`, `option_label`, `option_text`, `is_correct`, `score_weight`) VALUES\n" . implode(",\n", $optSql) . ";\n";
$out[] = "INSERT INTO `question_discussions` (`question_id`, `discussion_text`, `legal_reference`) VALUES\n" . implode(",\n", $discSql) . ";\n";

// 6. Try Out Packages
$out[] = "INSERT INTO `tryout_packages` (`id`, `title`, `slug`, `description`, `package_type`, `difficulty`, `twk_count`, `tiu_count`, `tkp_count`, `total_questions`, `duration_minutes`, `passing_twk`, `passing_tiu`, `passing_tkp`, `start_date`, `end_date`, `is_active`, `randomize_questions`, `randomize_options`, `discussion_release_mode`, `is_discussion_published`, `certificate_mode`, `created_by`) VALUES
(1, 'Try Out SKD CPNS Lengkap #1 (Standar CAT)', 'try-out-skd-lengkap-1', 'Simulasi penuh Seleksi Kompetensi Dasar (SKD) CPNS sesuai komposisi resmi 110 soal (30 TWK, 35 TIU, 45 TKP) dalam durasi 100 menit dengan standar passing grade TWK 65, TIU 80, dan TKP 166.', 'SKD_LENGKAP', 'Campuran', 30, 35, 45, 110, 100, 65.00, 80.00, 166.00, '2026-01-01 00:00:00', '2027-12-31 23:59:59', 1, 1, 0, 'immediate', 1, 'all', 1),
(2, 'Try Out Fokus TWK — Wawasan Kebangsaan', 'try-out-fokus-twk', 'Latihan terfokus 30 soal Tes Wawasan Kebangsaan (Nasionalisme, Integritas, Bela Negara, Pancasila, UUD 1945, NKRI, dan Bhinneka Tunggal Ika) dengan pembahasan referensi hukum.', 'TWK', 'HOTS', 30, 0, 0, 30, 30, 65.00, 0.00, 0.00, '2026-01-01 00:00:00', '2027-12-31 23:59:59', 1, 1, 0, 'immediate', 1, 'all', 1),
(3, 'Try Out Fokus TIU — Intelegensia Umum', 'try-out-fokus-tiu', 'Latihan terfokus 35 soal Tes Intelegensia Umum meliputi kemampuan verbal, numerik, deret angka, soal cerita, silogisme, penalaran analitis, serta soal figural bergambar.', 'TIU', 'Campuran', 0, 35, 0, 35, 35, 0.00, 80.00, 0.00, '2026-01-01 00:00:00', '2027-12-31 23:59:59', 1, 1, 0, 'immediate', 1, 'all', 1),
(4, 'Try Out Fokus TKP — Karakteristik Pribadi', 'try-out-fokus-tkp', 'Latihan terfokus 45 soal studi kasus TKP mencakup Pelayanan Publik, Jejaring Kerja, Sosial Budaya, TIK, Profesionalisme, dan Anti-Radikalisme dengan pembobotan poin 1-5.', 'TKP', 'HOTS', 0, 0, 45, 45, 40, 0.00, 0.00, 166.00, '2026-01-01 00:00:00', '2027-12-31 23:59:59', 1, 1, 0, 'immediate', 1, 'all', 1),
(5, 'Mini Try Out SKD Cepat (45 Soal)', 'mini-try-out-skd-cepat', 'Simulasi ringkas gabungan TWK, TIU, dan TKP (masing-masing 15 soal) untuk pemanasan dan evaluasi cepat manajemen waktu CAT.', 'LATIHAN_MATERI', 'Sedang', 15, 15, 15, 45, 45, 35.00, 40.00, 55.00, '2026-01-01 00:00:00', '2027-12-31 23:59:59', 1, 1, 0, 'immediate', 1, 'all', 1);\n";

// Link package questions
$pkgQ = [];
$addPkgLinks = static function (int $pkgId, array $ids) use (&$pkgQ) {
    $order = 1;
    foreach ($ids as $qid) {
        $pkgQ[] = sprintf("(%d, %d, %d)", $pkgId, $qid, $order++);
    }
};
$addPkgLinks(1, array_merge(array_slice($twkIds, 0, 30), array_slice($tiuIds, 0, 35), array_slice($tkpIds, 0, 45)));
$addPkgLinks(2, array_slice($twkIds, 0, 30));
$addPkgLinks(3, array_slice($tiuIds, 0, 35));
$addPkgLinks(4, array_slice($tkpIds, 0, 45));
$addPkgLinks(5, array_merge(array_slice($twkIds, 30, 15), array_slice($tiuIds, 10, 15), array_slice($tkpIds, 10, 15)));

$out[] = "INSERT INTO `tryout_package_questions` (`package_id`, `question_id`, `sort_order`) VALUES\n" . implode(",\n", $pkgQ) . ";\n";

// 7. Data Aktivitas & Hasil Ujian Awal yang Konsisten untuk Statistik & Ranking Real
$pkg1Order = json_encode(array_merge(array_slice($twkIds, 0, 30), array_slice($tiuIds, 0, 35), array_slice($tkpIds, 0, 45)));
$pkg5Order = json_encode(array_merge(array_slice($twkIds, 30, 15), array_slice($tiuIds, 10, 15), array_slice($tkpIds, 10, 15)));

$out[] = "INSERT INTO `exam_sessions` (`id`, `user_id`, `package_id`, `session_token`, `status`, `started_at`, `expires_at`, `finished_at`, `current_question_index`, `question_order_json`, `ip_address`) VALUES
(1, 3, 1, '" . hash('sha256', 'seed-sess-1') . "', 'completed', '2026-12-05 09:00:00', '2026-12-05 10:40:00', '2026-12-05 10:28:15', 109, " . $sqlEscape($pkg1Order) . ", '127.0.0.1'),
(2, 4, 1, '" . hash('sha256', 'seed-sess-2') . "', 'completed', '2026-12-06 14:00:00', '2026-12-06 15:40:00', '2026-12-06 15:34:40', 109, " . $sqlEscape($pkg1Order) . ", '127.0.0.1'),
(3, 5, 1, '" . hash('sha256', 'seed-sess-3') . "', 'completed', '2026-12-08 08:30:00', '2026-12-08 10:10:00', '2026-12-08 10:02:10', 109, " . $sqlEscape($pkg1Order) . ", '127.0.0.1'),
(4, 2, 5, '" . hash('sha256', 'seed-sess-4') . "', 'completed', '2026-12-09 19:00:00', '2026-12-09 19:45:00', '2026-12-09 19:38:20', 44, " . $sqlEscape($pkg5Order) . ", '127.0.0.1');\n";

$out[] = "INSERT INTO `exam_results` (`id`, `session_id`, `user_id`, `package_id`, `total_questions`, `answered_count`, `unanswered_count`, `twk_correct`, `tiu_correct`, `twk_score`, `tiu_score`, `tkp_score`, `total_score`, `twk_min`, `tiu_min`, `tkp_min`, `total_min`, `twk_passed`, `tiu_passed`, `tkp_passed`, `is_passed`, `duration_seconds`, `created_at`) VALUES
(1, 1, 3, 1, 110, 110, 0, 22, 26, 110.00, 130.00, 192.00, 432.00, 65.00, 80.00, 166.00, 311.00, 1, 1, 1, 1, 5295, '2026-12-05 10:28:15'),
(2, 2, 4, 1, 110, 108, 2, 18, 22, 90.00, 110.00, 182.00, 382.00, 65.00, 80.00, 166.00, 311.00, 1, 1, 1, 1, 5680, '2026-12-06 15:34:40'),
(3, 3, 5, 1, 110, 110, 0, 12, 23, 60.00, 115.00, 198.00, 373.00, 65.00, 80.00, 166.00, 311.00, 0, 1, 1, 0, 5530, '2026-12-08 10:02:10'),
(4, 4, 2, 5, 45, 45, 0, 11, 12, 55.00, 60.00, 68.00, 183.00, 35.00, 40.00, 55.00, 130.00, 1, 1, 1, 1, 2300, '2026-12-09 19:38:20');\n";

// Generate matching participant_answers for Session 4 (45 questions: 15 TWK, 15 TIU, 15 TKP) so Pembahasan & Analisis work immediately
$sess4Qids = array_merge(array_slice($twkIds, 30, 15), array_slice($tiuIds, 10, 15), array_slice($tkpIds, 10, 15));
// Map question_id => options from $optSql isn't stored as array, let's track it cleanly using a quick lookup
$ans4Sql = [];
foreach ($sess4Qids as $idx => $qidVal) {
    if ($idx < 15) {
        // TWK: first 11 correct (weight=5), 4 wrong (weight=0)
        $targetWeight = ($idx < 11) ? 5 : 0;
        $ans4Sql[] = sprintf("(4, %d, (SELECT id FROM question_options WHERE question_id=%d AND score_weight=%d LIMIT 1), (SELECT option_label FROM question_options WHERE question_id=%d AND score_weight=%d LIMIT 1), 0, '2026-12-09 19:15:00')", $qidVal, $qidVal, $targetWeight, $qidVal, $targetWeight);
    } elseif ($idx < 30) {
        // TIU: first 12 correct (weight=5), 3 wrong (weight=0)
        $tiuIdx = $idx - 15;
        $targetWeight = ($tiuIdx < 12) ? 5 : 0;
        $ans4Sql[] = sprintf("(4, %d, (SELECT id FROM question_options WHERE question_id=%d AND score_weight=%d LIMIT 1), (SELECT option_label FROM question_options WHERE question_id=%d AND score_weight=%d LIMIT 1), 0, '2026-12-09 19:25:00')", $qidVal, $qidVal, $targetWeight, $qidVal, $targetWeight);
    } else {
        // TKP: 8 questions with weight 5 (40) + 7 questions with weight 4 (28) = 68
        $tkpIdx = $idx - 30;
        $targetWeight = ($tkpIdx < 8) ? 5 : 4;
        $ans4Sql[] = sprintf("(4, %d, (SELECT id FROM question_options WHERE question_id=%d AND score_weight=%d LIMIT 1), (SELECT option_label FROM question_options WHERE question_id=%d AND score_weight=%d LIMIT 1), 0, '2026-12-09 19:35:00')", $qidVal, $qidVal, $targetWeight, $qidVal, $targetWeight);
    }
}
$out[] = "INSERT INTO `participant_answers` (`session_id`, `question_id`, `selected_option_id`, `selected_label`, `is_doubtful`, `answered_at`) VALUES\n" . implode(",\n", $ans4Sql) . ";\n";

$out[] = "INSERT INTO `certificates` (`result_id`, `user_id`, `package_id`, `certificate_number`, `verification_hash`, `issued_at`) VALUES
(1, 3, 1, 'CPNSSMART/2026/0001/00001', '" . md5('CPNSSMART/2026/0001/00001') . "', '2026-12-05 10:28:15'),
(2, 4, 1, 'CPNSSMART/2026/0001/00002', '" . md5('CPNSSMART/2026/0001/00002') . "', '2026-12-06 15:34:40'),
(4, 2, 5, 'CPNSSMART/2026/0005/00004', '" . md5('CPNSSMART/2026/0005/00004') . "', '2026-12-09 19:38:20');\n";

$out[] = "INSERT INTO `activity_logs` (`user_id`, `action`, `entity_type`, `entity_id`, `description`, `ip_address`) VALUES
(1, 'system_init', 'website_settings', 1, 'Inisialisasi awal database dan bank soal CPNS SMART (169 soal)', '127.0.0.1'),
(3, 'finish_exam', 'exam_results', 1, 'Menyelesaikan Try Out SKD CPNS Lengkap #1 dengan skor 432 (Memenuhi PG)', '127.0.0.1'),
(4, 'finish_exam', 'exam_results', 2, 'Menyelesaikan Try Out SKD CPNS Lengkap #1 dengan skor 382 (Memenuhi PG)', '127.0.0.1'),
(5, 'finish_exam', 'exam_results', 3, 'Menyelesaikan Try Out SKD CPNS Lengkap #1 dengan skor 373 (Belum Memenuhi PG TWK)', '127.0.0.1'),
(2, 'finish_exam', 'exam_results', 4, 'Menyelesaikan Mini Try Out SKD Cepat dengan skor 183 (Memenuhi PG)', '127.0.0.1');\n";

$out[] = "COMMIT;\n";

$targetPath = __DIR__ . '/cpns_smart_db.sql';
file_put_contents($targetPath, implode("\n", $out));

echo "Generated $targetPath (" . round(filesize($targetPath) / 1024, 1) . " KB) | TWK=" . count($twkIds) . " TIU=" . count($tiuIds) . " TKP=" . count($tkpIds) . "\n";
