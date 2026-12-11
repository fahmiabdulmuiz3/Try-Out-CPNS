<?php
/**
 * Helper Import & Parsing File Soal CPNS (CSV, XLSX, DOCX, JSON, TXT) + Arsip Dokumen Soal
 */

class QuestionImporter
{
    public const ALLOWED_EXTENSIONS = ['csv', 'xlsx', 'json', 'txt', 'docx', 'pdf'];

    /**
     * Parse file terstruktur menjadi array baris soal standar untuk preview & import
     * @return array{ok:bool, rows:array, errors:array, format:string, archive_only:bool}
     */
    public static function parseFile(string $filePath, string $originalName, string $defaultCategory = 'CAMPURAN', string $defaultDifficulty = 'Sedang'): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return ['ok' => false, 'rows' => [], 'errors' => ['Format file .' . $ext . ' tidak didukung. Gunakan CSV, XLSX, DOCX, JSON, TXT, atau PDF.'], 'format' => $ext, 'archive_only' => false];
        }

        try {
            $rawRows = match ($ext) {
                'csv'  => self::parseCsv($filePath),
                'xlsx' => self::parseXlsx($filePath),
                'json' => self::parseJson($filePath),
                'txt'  => self::parseTextContent(file_get_contents($filePath) ?: '', $defaultCategory, $defaultDifficulty),
                'docx' => self::parseDocx($filePath, $defaultCategory, $defaultDifficulty),
                'pdf'  => self::parsePdf($filePath, $originalName, $defaultCategory, $defaultDifficulty),
                default => [],
            };
        } catch (Throwable $e) {
            return ['ok' => false, 'rows' => [], 'errors' => ['Gagal membaca file: ' . $e->getMessage()], 'format' => $ext, 'archive_only' => false];
        }

        $allowMissingKey = in_array($ext, ['pdf', 'docx', 'txt'], true);
        $normalized = [];
        $errors = [];
        foreach ($rawRows as $idx => $row) {
            $lineNo = $idx + 1;
            $item = self::normalizeRow($row, $defaultCategory, $defaultDifficulty, $allowMissingKey);
            if ($item['valid']) {
                $normalized[] = $item['data'];
            } else {
                $errors[] = "Baris/Soal #$lineNo: " . $item['error'];
            }
        }

        if ($ext === 'pdf' && count($normalized) === 0 && count($errors) === 0) {
            return [
                'ok' => true,
                'rows' => [],
                'errors' => ['PDF tidak memiliki teks soal terstruktur yang dapat diekstrak otomatis (kemungkinan hasil scan gambar). File disimpan sebagai arsip.'],
                'format' => 'pdf',
                'archive_only' => true,
            ];
        }

        return [
            'ok' => count($normalized) > 0 || count($errors) === 0,
            'rows' => $normalized,
            'errors' => $errors,
            'format' => $ext,
            'archive_only' => false,
        ];
    }

    private static function parseCsv(string $filePath): array
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new RuntimeException('File CSV tidak dapat dibaca.');
        }
        // Hilangkan UTF-8 BOM
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        $lines = preg_split("/\r\n|\n|\r/", $content);
        if (!$lines || count($lines) < 2) {
            return [];
        }

        // Deteksi delimiter koma vs titik koma
        $firstLine = $lines[0];
        $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $headers = fgetcsv($handle, 0, $delimiter);
        if (!$headers) {
            fclose($handle);
            return [];
        }
        $headers = array_map(fn($h) => strtolower(trim((string)$h)), $headers);

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($data, fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $h) {
                $assoc[$h] = isset($data[$i]) ? trim((string)$data[$i]) : '';
            }
            $rows[] = $assoc;
        }
        fclose($handle);
        return $rows;
    }

    private static function parseXlsx(string $filePath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif untuk membaca file XLSX.');
        }
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File XLSX tidak valid atau rusak.');
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $xml = @simplexml_load_string($ssXml);
            if ($xml) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string)$r->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) {
            throw new RuntimeException('Worksheet sheet1.xml tidak ditemukan dalam XLSX.');
        }

        $xml = @simplexml_load_string($sheetXml);
        if (!$xml) {
            throw new RuntimeException('Gagal mem-parsing XML worksheet.');
        }

        $matrix = [];
        foreach ($xml->sheetData->row as $row) {
            $rowValues = [];
            foreach ($row->c as $c) {
                $ref = (string)$c['r'];
                $colLetters = preg_replace('/[0-9]+/', '', $ref);
                $colIdx = self::colLettersToIndex($colLetters);
                $type = (string)$c['t'];
                $val = '';
                if ($type === 's') {
                    $ssIdx = (int)$c->v;
                    $val = $sharedStrings[$ssIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string)$c->is->t;
                } else {
                    $val = (string)$c->v;
                }
                $rowValues[$colIdx] = trim($val);
            }
            if (!empty($rowValues)) {
                $maxIdx = max(array_keys($rowValues));
                $filled = [];
                for ($i = 0; $i <= $maxIdx; $i++) {
                    $filled[] = $rowValues[$i] ?? '';
                }
                $matrix[] = $filled;
            }
        }

        if (count($matrix) < 2) {
            return [];
        }

        $headers = array_map(fn($h) => strtolower(trim((string)$h)), $matrix[0]);
        $rows = [];
        for ($r = 1; $r < count($matrix); $r++) {
            if (count(array_filter($matrix[$r], fn($v) => $v !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $h) {
                if ($h !== '') {
                    $assoc[$h] = $matrix[$r][$i] ?? '';
                }
            }
            $rows[] = $assoc;
        }
        return $rows;
    }

    private static function colLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private static function parseJson(string $filePath): array
    {
        $content = file_get_contents($filePath);
        $decoded = json_decode($content ?: '', true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Format JSON tidak valid.');
        }
        if (isset($decoded['questions']) && is_array($decoded['questions'])) {
            return $decoded['questions'];
        }
        return $decoded;
    }

    private static function parseDocx(string $filePath, string $defaultCategory, string $defaultDifficulty): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif untuk membaca DOCX.');
        }
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File DOCX tidak valid.');
        }
        $docXml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($docXml === false) {
            throw new RuntimeException('Konten word/document.xml tidak ditemukan.');
        }

        $xml = @simplexml_load_string($docXml);
        if (!$xml) {
            throw new RuntimeException('Gagal membaca XML dokumen Word.');
        }

        $paragraphs = [];
        $body = $xml->xpath('//w:body/w:p');
        if ($body) {
            foreach ($body as $p) {
                $texts = $p->xpath('.//w:t');
                $line = '';
                if ($texts) {
                    foreach ($texts as $t) {
                        $line .= (string)$t;
                    }
                }
                $line = trim($line);
                if ($line !== '') {
                    $paragraphs[] = $line;
                }
            }
        }
        return self::parseTextContent(implode("\n", $paragraphs), $defaultCategory, $defaultDifficulty);
    }

    /**
     * Ekstrak teks dari file PDF murni menggunakan PHP (tanpa dependency eksternal)
     */
    private static function parsePdf(string $filePath, string $originalName, string $defaultCategory, string $defaultDifficulty): array
    {
        $raw = file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            throw new RuntimeException('File PDF tidak dapat dibaca.');
        }

        $text = self::extractPdfText($raw);
        if (trim($text) === '') {
            return [];
        }

        // Auto-deteksi kategori dari nama file atau isi awal jika default CAMPURAN
        $effectiveCategory = $defaultCategory;
        if (!in_array($effectiveCategory, ['TWK', 'TIU', 'TKP'], true)) {
            $hint = strtoupper($originalName . "\n" . substr($text, 0, 1200));
            $hasTwk = str_contains($hint, 'TWK');
            $hasTiu = str_contains($hint, 'TIU');
            $hasTkp = str_contains($hint, 'TKP');
            if ($hasTwk && !$hasTiu && !$hasTkp) {
                $effectiveCategory = 'TWK';
            } elseif ($hasTiu && !$hasTwk && !$hasTkp) {
                $effectiveCategory = 'TIU';
            } elseif ($hasTkp && !$hasTwk && !$hasTiu) {
                $effectiveCategory = 'TKP';
            }
        }

        return self::parseTextContent($text, $effectiveCategory, $defaultDifficulty);
    }

    private static function extractPdfText(string $raw): string
    {
        if (!preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $raw, $matches)) {
            return '';
        }

        $chunks = [];
        foreach ($matches[1] as $streamData) {
            $decoded = @gzuncompress($streamData);
            if ($decoded === false) {
                $decoded = @gzinflate($streamData);
            }
            if ($decoded === false) {
                $decoded = $streamData;
            }
            if (!str_contains($decoded, 'BT') || (!str_contains($decoded, 'Tj') && !str_contains($decoded, 'TJ'))) {
                continue;
            }

            // Ekstrak operator teks sambil mempertahankan pemisah baris (Td/TD/T*/Tm/ET)
            $pattern = '/\(((?:\\\\.|[^()\\\\])*)\)\s*(?:Tj|\'|")|\[(.*?)\]\s*TJ|<([0-9A-Fa-f\s]+)>\s*Tj|(?:\bT\*|\bET\b|[\d.\-]+\s+[\d.\-]+\s+T[dD]|[\d.\-]+\s+[\d.\-]+\s+[\d.\-]+\s+[\d.\-]+\s+[\d.\-]+\s+[\d.\-]+\s+Tm)/s';
            if (preg_match_all($pattern, $decoded, $ops, PREG_SET_ORDER)) {
                $buf = '';
                foreach ($ops as $op) {
                    if (!empty($op[1])) {
                        $buf .= self::decodePdfLiteral($op[1]);
                    } elseif (!empty($op[2])) {
                        if (preg_match_all('/\(((?:\\\\.|[^()\\\\])*)\)|<([0-9A-Fa-f\s]+)>/', $op[2], $parts, PREG_SET_ORDER)) {
                            foreach ($parts as $p) {
                                if (!empty($p[1])) {
                                    $buf .= self::decodePdfLiteral($p[1]);
                                } elseif (!empty($p[2])) {
                                    $buf .= self::decodePdfHex($p[2]);
                                }
                            }
                        }
                    } elseif (!empty($op[3])) {
                        $buf .= self::decodePdfHex($op[3]);
                    } else {
                        // Operator pindah baris / posisi
                        if ($buf !== '' && !str_ends_with($buf, "\n")) {
                            $buf .= "\n";
                        }
                    }
                }
                if (trim($buf) !== '') {
                    $chunks[] = $buf;
                }
            }
        }

        $fullText = implode("\n", $chunks);
        // Bersihkan noise umum watermark/footer PDF latihan CPNS
        $lines = preg_split("/\r\n|\n|\r/", $fullText) ?: [];
        $cleaned = [];
        foreach ($lines as $ln) {
            $t = trim($ln);
            if ($t === '' || $t === '-') {
                continue;
            }
            if (preg_match('/^(?:www\.CatBKN\.com|Video Pembahasan Soal|Situs video pembahasan|Halaman\s+\d+)/i', $t)) {
                continue;
            }
            $cleaned[] = $t;
        }
        return implode("\n", $cleaned);
    }

    private static function decodePdfLiteral(string $s): string
    {
        $s = preg_replace_callback('/\\\\([0-7]{1,3}|[nrtbf()\\\\])/', static function ($m): string {
            $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
            return $map[$m[1]] ?? chr(octdec($m[1]));
        }, $s) ?? $s;

        if (str_contains($s, "\x00")) {
            if (strlen($s) % 2 === 1) {
                $s = "\x00" . $s;
            }
            $converted = @mb_convert_encoding($s, 'UTF-8', 'UTF-16BE');
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }
        return $s;
    }

    private static function decodePdfHex(string $hex): string
    {
        $hex = preg_replace('/\s+/', '', $hex) ?? '';
        if ($hex === '' || strlen($hex) % 2 !== 0) {
            return '';
        }
        $bin = @hex2bin($hex);
        if ($bin === false) {
            return '';
        }
        if (str_contains($bin, "\x00") || str_starts_with($bin, "\xFE\xFF")) {
            $converted = @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
            if (is_string($converted)) {
                return $converted;
            }
        }
        return $bin;
    }

    /**
     * Parser cerdas untuk format teks soal CPNS (TXT / DOCX / PDF)
     */
    public static function parseTextContent(string $content, string $defaultCategory = 'CAMPURAN', string $defaultDifficulty = 'Sedang'): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split("/\r\n|\n|\r/", $content) ?: [];

        $rows = [];
        $currentCategory = in_array($defaultCategory, ['TWK', 'TIU', 'TKP'], true) ? $defaultCategory : 'TWK';
        $current = null;
        $lastField = null;
        $lastQuestionNum = 0;

        $flush = static function () use (&$current, &$rows) {
            if ($current !== null && trim($current['question_text']) !== '') {
                $rows[] = $current;
            }
            $current = null;
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            // Deteksi penanda kategori global/blok: [TWK], [TIU], [TKP] atau "Kategori: TIU"
            if (preg_match('/^\[(TWK|TIU|TKP)\]$/i', $line, $m)) {
                $currentCategory = strtoupper($m[1]);
                continue;
            }
            if (preg_match('/^kategori\s*[:=]\s*(TWK|TIU|TKP)$/i', $line, $m)) {
                if ($current !== null) {
                    $current['category'] = strtoupper($m[1]);
                } else {
                    $currentCategory = strtoupper($m[1]);
                }
                continue;
            }

            // Awal soal bernomor: "1. Pertanyaan..." atau "1." pada baris sendiri
            // Abaikan daftar angka beruntun seperti "1), 2), 3)" yang merupakan teks opsi
            if (preg_match('/^(\d+)\s*[\.\)]\s*(.*)$/', $line, $m) && !preg_match('/^\d+\s*[\.\)]\s*,/', $line)) {
                $num = (int)$m[1];
                $waitingOptionText = ($current !== null && $lastField !== null && str_starts_with($lastField, 'option_') && $current[$lastField] === '');
                $isSubItem = $waitingOptionText
                    || ($current !== null && $current['option_a'] === '')
                    || ($current !== null && $current['option_e'] === '' && $num !== $lastQuestionNum + 1);
                if (!$isSubItem) {
                    $flush();
                    $lastQuestionNum = $num;
                    $current = [
                        'category' => $currentCategory,
                        'subcategory' => '',
                        'difficulty' => $defaultDifficulty,
                        'question_text' => trim($m[2]),
                        'option_a' => '',
                        'option_b' => '',
                        'option_c' => '',
                        'option_d' => '',
                        'option_e' => '',
                        'correct_answer' => '',
                        'weights' => '',
                        'discussion' => '',
                        'legal_reference' => '',
                    ];
                    $lastField = 'question_text';
                    continue;
                }
            }

            if ($current === null) {
                continue;
            }

            // Pilihan A-E (baik "A. teks" maupun "A." pada baris sendiri)
            if (preg_match('/^([A-E])\s*[\.\)]\s*(.*)$/i', $line, $m)) {
                $lbl = strtolower($m[1]);
                $current['option_' . $lbl] = trim($m[2]);
                $lastField = 'option_' . $lbl;
                continue;
            }

            // Kunci jawaban TWK/TIU
            if (preg_match('/^(?:kunci|jawaban|kunci\s+jawaban)\s*[:=]\s*([A-E])\b/i', $line, $m)) {
                $current['correct_answer'] = strtoupper($m[1]);
                $lastField = null;
                continue;
            }

            // Bobot TKP: "Bobot: A=5, B=4, C=3, D=2, E=1" atau "Bobot: 5,4,3,2,1"
            if (preg_match('/^(?:bobot|skor|nilai)\s*[:=]\s*(.+)$/i', $line, $m)) {
                $current['weights'] = trim($m[1]);
                $current['category'] = 'TKP';
                $lastField = null;
                continue;
            }

            // Pembahasan
            if (preg_match('/^(?:pembahasan|penjelasan)\s*[:=]\s*(.+)$/i', $line, $m)) {
                $current['discussion'] = trim($m[1]);
                $lastField = 'discussion';
                continue;
            }

            // Subkategori
            if (preg_match('/^(?:subkategori|materi|topik)\s*[:=]\s*(.+)$/i', $line, $m)) {
                $current['subcategory'] = trim($m[1]);
                $lastField = null;
                continue;
            }

            // Kesulitan
            if (preg_match('/^(?:kesulitan|tingkat\s+kesulitan|level)\s*[:=]\s*(Mudah|Sedang|Sulit|HOTS)$/i', $line, $m)) {
                $current['difficulty'] = ucfirst(strtolower($m[1])) === 'Hots' ? 'HOTS' : ucfirst(strtolower($m[1]));
                $lastField = null;
                continue;
            }

            // Referensi hukum
            if (preg_match('/^(?:referensi|dasar\s+hukum)\s*[:=]\s*(.+)$/i', $line, $m)) {
                $current['legal_reference'] = trim($m[1]);
                $lastField = null;
                continue;
            }

            // Lanjutan baris sebelumnya
            if ($lastField !== null) {
                $current[$lastField] .= ' ' . $line;
            }
        }
        $flush();

        // Deteksi blok Kunci Jawaban terpisah di bagian akhir dokumen (misal: "KUNCI JAWABAN\n1. C  2. A ...")
        if (preg_match('/(?:^|\n)\s*(?:kunci\s+jawaban(?:\s+dan\s+pembahasan)?|daftar\s+kunci)\s*[:\-]?\s*\n(.+)$/is', $content, $keyBlock)) {
            if (preg_match_all('/\b(\d{1,3})\s*[\.\):\-]\s*([A-E])\b/i', $keyBlock[1], $km, PREG_SET_ORDER)) {
                $keyMap = [];
                foreach ($km as $pair) {
                    $keyMap[(int)$pair[1]] = strtoupper($pair[2]);
                }
                foreach ($rows as $idx => &$r) {
                    $qNum = $idx + 1;
                    if (($r['correct_answer'] ?? '') === '' && isset($keyMap[$qNum])) {
                        $r['correct_answer'] = $keyMap[$qNum];
                    }
                }
                unset($r);
            }
        }

        return $rows;
    }

    private static function normalizeRow(array $row, string $defaultCategory, string $defaultDifficulty, bool $allowMissingKey = false): array
    {
        $get = static function (array $keys) use ($row): string {
            foreach ($keys as $k) {
                if (isset($row[$k]) && trim((string)$row[$k]) !== '') {
                    return trim((string)$row[$k]);
                }
            }
            return '';
        };

        $catRaw = strtoupper($get(['category', 'kategori', 'jenis']));
        if (!in_array($catRaw, ['TWK', 'TIU', 'TKP'], true)) {
            $catRaw = in_array($defaultCategory, ['TWK', 'TIU', 'TKP'], true) ? $defaultCategory : 'TWK';
        }

        $diffRaw = $get(['difficulty', 'tingkat_kesulitan', 'kesulitan', 'level']);
        $diffMap = ['mudah' => 'Mudah', 'sedang' => 'Sedang', 'sulit' => 'Sulit', 'hots' => 'HOTS'];
        $difficulty = $diffMap[strtolower($diffRaw)] ?? $defaultDifficulty;

        $questionText = $get(['question_text', 'pertanyaan', 'soal']);
        if ($questionText === '') {
            return ['valid' => false, 'error' => 'Teks pertanyaan kosong.'];
        }

        $optA = $get(['option_a', 'pilihan_a', 'opsi_a', 'a']);
        $optB = $get(['option_b', 'pilihan_b', 'opsi_b', 'b']);
        $optC = $get(['option_c', 'pilihan_c', 'opsi_c', 'c']);
        $optD = $get(['option_d', 'pilihan_d', 'opsi_d', 'd']);
        $optE = $get(['option_e', 'pilihan_e', 'opsi_e', 'e']);

        if ($optA === '' || $optB === '' || $optC === '' || $optD === '' || $optE === '') {
            return ['valid' => false, 'error' => 'Semua pilihan A, B, C, D, E wajib diisi.'];
        }

        $weights = ['A' => 0.0, 'B' => 0.0, 'C' => 0.0, 'D' => 0.0, 'E' => 0.0];
        $correctLabel = strtoupper($get(['correct_answer', 'kunci', 'kunci_jawaban', 'jawaban']));

        $keyMissing = false;
        if ($catRaw === 'TKP') {
            $wStr = $get(['weights', 'bobot', 'bobot_tkp']);
            if ($wStr !== '') {
                if (preg_match_all('/([A-E])\s*[:=]\s*(\d+(?:\.\d+)?)/i', $wStr, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $weights[strtoupper($m[1])] = (float)$m[2];
                    }
                } else {
                    $nums = preg_split('/[\s,;]+/', trim($wStr));
                    $labels = ['A', 'B', 'C', 'D', 'E'];
                    foreach ($labels as $idx => $lbl) {
                        if (isset($nums[$idx]) && is_numeric($nums[$idx])) {
                            $weights[$lbl] = (float)$nums[$idx];
                        }
                    }
                }
            } else {
                // Cek kolom individual weight_a..weight_e atau bobot_a..bobot_e
                foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
                    $wVal = $get(['weight_' . strtolower($lbl), 'bobot_' . strtolower($lbl)]);
                    if ($wVal !== '' && is_numeric($wVal)) {
                        $weights[$lbl] = (float)$wVal;
                    }
                }
            }
            if (array_sum($weights) <= 0) {
                $weights = ['A' => 5.0, 'B' => 4.0, 'C' => 3.0, 'D' => 2.0, 'E' => 1.0];
                $keyMissing = true;
            }
            $maxW = max($weights);
            $correctLabel = array_search($maxW, $weights, true) ?: 'A';
        } else {
            if (!in_array($correctLabel, ['A', 'B', 'C', 'D', 'E'], true)) {
                if ($allowMissingKey && $correctLabel === '') {
                    $correctLabel = 'A';
                    $keyMissing = true;
                } else {
                    return ['valid' => false, 'error' => 'Kunci jawaban harus A, B, C, D, atau E untuk kategori ' . $catRaw . '.'];
                }
            }
            $weights[$correctLabel] = 5.0;
        }

        $discussion = $get(['discussion', 'pembahasan', 'penjelasan']);
        if ($discussion === '') {
            $discussion = 'Pembahasan untuk soal ' . $catRaw . ' ini belum ditambahkan secara rinci.';
        }

        return [
            'valid' => true,
            'data' => [
                'category' => $catRaw,
                'subcategory' => $get(['subcategory', 'subkategori', 'materi']),
                'difficulty' => $difficulty,
                'question_text' => $questionText,
                'options' => [
                    'A' => $optA,
                    'B' => $optB,
                    'C' => $optC,
                    'D' => $optD,
                    'E' => $optE,
                ],
                'correct_answer' => $correctLabel,
                'key_missing' => $keyMissing,
                'weights' => $weights,
                'discussion' => $discussion,
                'legal_reference' => $get(['legal_reference', 'referensi', 'dasar_hukum']),
            ],
        ];
    }

    /**
     * Simpan array soal yang sudah dinormalisasi ke database
     * @return array{imported:int, failed:int, errors:array}
     */
    public static function insertQuestions(PDO $pdo, array $rows, int $adminId): array
    {
        $catRows = $pdo->query('SELECT id, code FROM categories')->fetchAll();
        $catMap = [];
        foreach ($catRows as $c) {
            $catMap[$c['code']] = (int)$c['id'];
        }

        $subRows = $pdo->query('SELECT id, category_id, LOWER(name) AS lname FROM subcategories')->fetchAll();
        $subMap = [];
        foreach ($subRows as $s) {
            $subMap[$s['category_id'] . '|' . $s['lname']] = (int)$s['id'];
        }

        $imported = 0;
        $failed = 0;
        $errors = [];

        $insQ = $pdo->prepare('INSERT INTO questions (category_id, subcategory_id, difficulty, question_text, is_active, created_by) VALUES (?, ?, ?, ?, 1, ?)');
        $insOpt = $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, is_correct, score_weight) VALUES (?, ?, ?, ?, ?)');
        $insDisc = $pdo->prepare('INSERT INTO question_discussions (question_id, discussion_text, legal_reference) VALUES (?, ?, ?)');
        $insSub = $pdo->prepare('INSERT INTO subcategories (category_id, name, slug, is_active) VALUES (?, ?, ?, 1)');

        $pdo->beginTransaction();
        try {
            foreach ($rows as $idx => $item) {
                $catId = $catMap[$item['category']] ?? null;
                if (!$catId) {
                    $failed++;
                    $errors[] = 'Kategori tidak dikenal pada soal #' . ($idx + 1);
                    continue;
                }

                $subId = null;
                $subName = trim($item['subcategory'] ?? '');
                if ($subName !== '') {
                    $key = $catId . '|' . strtolower($subName);
                    if (isset($subMap[$key])) {
                        $subId = $subMap[$key];
                    } else {
                        $slug = slugify($subName);
                        $insSub->execute([$catId, $subName, $slug . '-' . substr(md5($key), 0, 4)]);
                        $subId = (int)$pdo->lastInsertId();
                        $subMap[$key] = $subId;
                    }
                }

                $insQ->execute([$catId, $subId, $item['difficulty'], $item['question_text'], $adminId]);
                $qId = (int)$pdo->lastInsertId();

                foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
                    $isCorrect = ($item['category'] !== 'TKP' && $item['correct_answer'] === $lbl) ? 1 : 0;
                    $weight = (float)($item['weights'][$lbl] ?? 0.0);
                    $insOpt->execute([$qId, $lbl, $item['options'][$lbl], $isCorrect, $weight]);
                }

                $insDisc->execute([$qId, $item['discussion'], $item['legal_reference'] ?: null]);
                $imported++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['imported' => $imported, 'failed' => $failed, 'errors' => $errors];
    }

    /**
     * Hasilkan file template XLSX minimal valid tanpa dependency eksternal
     */
    public static function outputSampleXlsx(): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'cpns_tpl_');
        $zip = new ZipArchive();
        $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $headers = ['category', 'subcategory', 'difficulty', 'question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'correct_answer', 'bobot_a', 'bobot_b', 'bobot_c', 'bobot_d', 'bobot_e', 'discussion', 'legal_reference'];
        $sampleRows = [
            ['TWK', 'Pilar Negara', 'Sedang', 'Landasan konstitusional negara Indonesia yang mengatur bentuk negara kesatuan dan republik tercantum dalam UUD 1945 pasal?', 'Pasal 1 Ayat (1)', 'Pasal 2 Ayat (1)', 'Pasal 3 Ayat (1)', 'Pasal 4 Ayat (1)', 'Pasal 5 Ayat (1)', 'A', '5', '0', '0', '0', '0', 'Pasal 1 Ayat (1) UUD 1945 menyatakan Negara Indonesia ialah Negara Kesatuan, yang berbentuk Republik.', 'UUD 1945 Pasal 1 Ayat (1)'],
            ['TIU', 'Kemampuan Numerik', 'Sedang', 'Jika sebuah proyek dapat diselesaikan oleh 12 pekerja dalam 15 hari, berapa hari yang dibutuhkan jika dikerjakan oleh 20 pekerja?', '8 hari', '9 hari', '10 hari', '11 hari', '12 hari', 'B', '0', '5', '0', '0', '0', 'Perbandingan berbalik nilai: 12 x 15 = 20 x t -> t = 180 / 20 = 9 hari.', 'Aritmetika Sosial'],
            ['TKP', 'Pelayanan Publik', 'HOTS', 'Saat jam istirahat, seorang warga datang dari desa terpencil membutuhkan legalisasi berkas mendesak. Sikap Anda adalah?', 'Segera melayani dengan ramah sebelum beristirahat', 'Meminta warga menunggu hingga jam istirahat selesai', 'Menyarankan datang keesokan harinya', 'Meminta petugas keamanan melayani', 'Mengabaikan karena sedang jam istirahat', 'A', '5', '4', '2', '3', '1', 'Pelayanan publik prima mengutamakan responsivitas dan empati kepada masyarakat yang membutuhkan.', 'UU No. 25 Tahun 2009 tentang Pelayanan Publik'],
        ];

        $allRows = array_merge([$headers], $sampleRows);
        $sheetRowsXml = '';
        foreach ($allRows as $rIdx => $cols) {
            $rowNum = $rIdx + 1;
            $sheetRowsXml .= '<row r="' . $rowNum . '">';
            foreach ($cols as $cIdx => $val) {
                $colRef = self::indexToColLetters($cIdx) . $rowNum;
                $escaped = htmlspecialchars((string)$val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheetRowsXml .= '<c r="' . $colRef . '" t="inlineStr"><is><t>' . $escaped . '</t></is></c>';
            }
            $sheetRowsXml .= '</row>';
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="BankSoal" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRowsXml . '</sheetData></worksheet>');
        $zip->close();

        $binary = file_get_contents($tmpFile) ?: '';
        @unlink($tmpFile);
        return $binary;
    }

    private static function indexToColLetters(int $index): string
    {
        $letters = '';
        $index++;
        while ($index > 0) {
            $rem = ($index - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $index = intdiv($index - 1, 26);
        }
        return $letters;
    }
}
