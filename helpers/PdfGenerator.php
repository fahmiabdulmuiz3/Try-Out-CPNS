<?php
/**
 * Generator PDF Murni PHP 1.4 (Tanpa Composer / Library Eksternal)
 * Mendukung Sertifikat Digital (Landscape A4 + QR Matrix) dan Laporan Multi-Halaman (A4).
 */

class PdfGenerator
{
    private static function esc(string $text): string
    {
        $text = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($text === false) {
            $text = preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private static function textWidthApprox(string $text, float $fontSize): float
    {
        return strlen($text) * $fontSize * 0.50;
    }

    /**
     * Build binary PDF 1.4 document from an array of page content streams
     */
    private static function buildPdf(array $pageStreams, float $widthPt, float $heightPt): string
    {
        $objects = [];
        // 1: Catalog, 2: Pages, 3: Helvetica, 4: Helvetica-Bold, 5: Times-Bold, 6: Times-Roman
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>";
        $objects[6] = "<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>";

        $pageObjIds = [];
        $nextId = 7;
        foreach ($pageStreams as $stream) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjIds[] = $pageId;

            $len = strlen($stream);
            $objects[$contentId] = "<< /Length $len >>\nstream\n$stream\nendstream";
            $objects[$pageId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R /F4 6 0 R >> >> /Contents %d 0 R >>",
                $widthPt,
                $heightPt,
                $contentId
            );
        }

        $kidsStr = implode(' ', array_map(fn($id) => "$id 0 R", $pageObjIds));
        $objects[2] = "<< /Type /Pages /Kids [$kidsStr] /Count " . count($pageObjIds) . " >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";

        return $pdf;
    }

    /**
     * Hasilkan PDF Sertifikat Simulasi Try Out CPNS (A4 Landscape: 841.89 x 595.28 pt)
     * Tata letak rapi bergaya Sertifikat SKD (Ornamen Navy-Emas, Header Serif Emas, Rincian Nilai Sejajar, & QR Verifikasi)
     */
    public static function generateCertificate(array $certData, string $verifyUrl): string
    {
        $w = 841.89;
        $h = 595.28;
        $s = '';

        // Latar belakang putih gading lembut
        $s .= "0.985 0.985 0.990 rg 0 0 $w $h re f\n";
        $s .= "1 1 1 rg 22 22 " . ($w - 44) . " " . ($h - 44) . " re f\n";

        // Ornamen sudut kiri atas (Navy & Emas bergaya SKD)
        $s .= "0.078 0.169 0.290 rg 22 573 m 175 573 l 22 410 l h f\n";
        $s .= "0.118 0.251 0.420 rg 22 573 m 135 573 l 22 452 l h f\n";
        $s .= "0.761 0.592 0.235 RG 2.2 w 145 573 m 22 440 l S\n";

        // Ornamen belah ketupat emas di sisi kiri
        $s .= "0.761 0.592 0.235 RG 2.0 w\n";
        $s .= "22 415 m 58 379 l 22 343 l S\n";
        $s .= "44 375 m 76 343 l 44 311 l 12 343 l h S\n";

        // Ornamen sudut kanan bawah tipis
        $s .= "0.078 0.169 0.290 rg 819.89 22 m 730 22 l 819.89 112 l h f\n";
        $s .= "0.761 0.592 0.235 RG 1.8 w 745 22 m 819.89 97 l S\n";

        // Bingkai luar Emas & bingkai dalam Navy tipis
        $s .= "0.761 0.592 0.235 RG 2.2 w 22 22 " . ($w - 44) . " " . ($h - 44) . " re S\n";
        $s .= "0.078 0.169 0.290 RG 0.7 w 29 29 " . ($w - 58) . " " . ($h - 58) . " re S\n";

        // Badge Brand di kanan atas
        $s .= "BT /F2 11 Tf 0.078 0.169 0.290 rg 662 544 Td (" . self::esc('CPNS SMART') . ") Tj ET\n";
        $s .= "BT /F1 8.5 Tf 0.42 0.47 0.55 rg 662 531 Td (" . self::esc('By Ilham Gulo') . ") Tj ET\n";
        $s .= "0.761 0.592 0.235 RG 1 w 662 526 m 792 526 l S\n";

        $drawCenter = static function (string $text, float $y, string $font, float $size, string $rgb) use (&$s, $w) {
            $esc = self::esc($text);
            $factor = ($font === 'F3' || $font === 'F4') ? 0.52 : 0.50;
            $tw = strlen($esc) * $size * $factor;
            $x = max(60, ($w - $tw) / 2);
            $s .= "BT /$font $size Tf $rgb rg $x $y Td ($esc) Tj ET\n";
        };

        // Judul Utama Emas & Subjudul
        $drawCenter('S E R T I F I K A T', 506, 'F3', 32, '0.733 0.553 0.196');
        $drawCenter('SIMULASI SELEKSI KOMPETENSI DASAR', 474, 'F3', 19, '0.078 0.125 0.200');
        $drawCenter('NO : ' . ($certData['certificate_number'] ?? '-'), 450, 'F2', 11, '0.15 0.20 0.28');

        // Penerima
        $drawCenter('Diberikan kepada :', 414, 'F4', 12.5, '0.22 0.27 0.35');
        $drawCenter(strtoupper($certData['participant_name'] ?? 'PESERTA'), 378, 'F3', 23, '0.078 0.169 0.290');

        // Garis emas di bawah nama
        $s .= "0.761 0.592 0.235 RG 1.8 w 225 366 m 617 366 l S\n";

        // Tanggal & Paket Ujian
        $drawCenter('Tanggal Ujian : ' . ($certData['exam_date'] ?? '-'), 345, 'F4', 11.5, '0.20 0.25 0.33');
        $drawCenter($certData['package_title'] ?? 'Try Out SKD CPNS Lengkap', 327, 'F2', 10.5, '0.145 0.388 0.922');

        // Blok Nilai Sejajar (Kiri-Tengah) & QR Code (Kanan)
        $labelX = 240.0;
        $colonX = 438.0;
        $valX = 456.0;
        $yTwk = 278.0;
        $yTiu = 254.0;
        $yTkp = 230.0;
        $yTotal = 196.0;

        $drawRow = static function (string $label, string $val, float $y, string $font, float $size, string $rgb) use (&$s, $labelX, $colonX, $valX) {
            $s .= "BT /$font $size Tf $rgb rg $labelX $y Td (" . self::esc($label) . ") Tj ET\n";
            $s .= "BT /$font $size Tf $rgb rg $colonX $y Td (:) Tj ET\n";
            $s .= "BT /$font $size Tf $rgb rg $valX $y Td (" . self::esc($val) . ") Tj ET\n";
        };

        $drawRow('Tes Wawasan Kebangsaan', (string)intval($certData['twk_score'] ?? 0), $yTwk, 'F4', 13, '0.12 0.16 0.24');
        $drawRow('Tes Intelegensia Umum', (string)intval($certData['tiu_score'] ?? 0), $yTiu, 'F4', 13, '0.12 0.16 0.24');
        $drawRow('Tes Karakteristik Pribadi', (string)intval($certData['tkp_score'] ?? 0), $yTkp, 'F4', 13, '0.12 0.16 0.24');

        // Garis pemisah emas sebelum Total
        $s .= "0.761 0.592 0.235 RG 1.3 w 240 218 m 515 218 l S\n";
        $drawRow('Total', (string)intval($certData['total_score'] ?? 0), $yTotal, 'F3', 14.5, '0.078 0.169 0.290');

        // Badge Status Passing Grade
        $isPassed = !empty($certData['is_passed']);
        $statusText = $isPassed ? 'MEMENUHI PASSING GRADE' : 'BELUM MEMENUHI PASSING GRADE';
        $statusRgb = $isPassed ? '0.086 0.639 0.290' : '0.863 0.149 0.149';
        $s .= "BT /F2 9.5 Tf $statusRgb rg 240 174 Td (" . self::esc('Status: ' . $statusText) . ") Tj ET\n";

        // QR Code Verifikasi di sebelah kanan blok nilai
        $qrMatrix = SimpleQr::matrix($verifyUrl);
        $n = count($qrMatrix);
        $qrBoxSize = 94.0;
        $cell = $qrBoxSize / $n;
        $qrX = 576.0;
        $qrY = 188.0;
        $s .= "1 1 1 rg " . ($qrX - 6) . " " . ($qrY - 6) . " " . ($qrBoxSize + 12) . " " . ($qrBoxSize + 12) . " re f\n";
        $s .= "0.761 0.592 0.235 RG 1.0 w " . ($qrX - 6) . " " . ($qrY - 6) . " " . ($qrBoxSize + 12) . " " . ($qrBoxSize + 12) . " re S\n";
        $s .= "0.078 0.169 0.290 rg\n";
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (!empty($qrMatrix[$r][$c])) {
                    $px = $qrX + $c * $cell;
                    $py = $qrY + ($n - 1 - $r) * $cell;
                    $s .= sprintf("%.2F %.2F %.2F %.2F re f\n", $px, $py, $cell, $cell);
                }
            }
        }
        $s .= "BT /F1 8 Tf 0.35 0.40 0.48 rg " . ($qrX + 14) . " " . ($qrY - 17) . " Td (" . self::esc('QR Verifikasi') . ") Tj ET\n";

        // Keterangan masa berlaku / disclaimer simulasi & pengesahan di bawah tengah
        $drawCenter('Sertifikat Simulasi / Latihan Try Out CAT CPNS', 132, 'F4', 10.5, '0.28 0.33 0.42');
        $drawCenter('Bukan sertifikat kelulusan seleksi CPNS resmi BKN', 117, 'F4', 9.5, '0.42 0.47 0.54');

        $drawCenter('Diterbitkan secara elektronik oleh :', 86, 'F4', 10.5, '0.25 0.30 0.38');
        $drawCenter('CPNS SMART By Ilham Gulo', 67, 'F3', 12, '0.078 0.169 0.290');
        $drawCenter('Kode Verifikasi: ' . ($certData['verification_hash'] ?? '-'), 49, 'F1', 8.5, '0.45 0.50 0.58');

        return self::buildPdf([$s], $w, $h);
    }

    /**
     * Hasilkan PDF Laporan Tabel Multi-Halaman (A4 Landscape: 841.89 x 595.28 pt)
     */
    public static function generateTableReport(string $title, string $subtitle, array $headers, array $rows, array $colWidths = []): string
    {
        $w = 841.89;
        $h = 595.28;
        $marginX = 36.0;
        $tableWidth = $w - 2 * $marginX;
        $colCount = count($headers);

        if (empty($colWidths)) {
            $colWidths = array_fill(0, $colCount, $tableWidth / max(1, $colCount));
        } else {
            $sum = array_sum($colWidths);
            $colWidths = array_map(fn($cw) => ($cw / $sum) * $tableWidth, $colWidths);
        }

        $pages = [];
        $rowsPerPage = 20;
        $chunks = empty($rows) ? [[]] : array_chunk($rows, $rowsPerPage);
        $totalPages = count($chunks);

        foreach ($chunks as $pIdx => $chunk) {
            $s = '';
            // Header bar
            $s .= "0.078 0.169 0.290 rg $marginX 535 $tableWidth 36 re f\n";
            $s .= "BT /F2 13 Tf 1 1 1 rg " . ($marginX + 12) . " 550 Td (" . self::esc($title) . ") Tj ET\n";
            $s .= "BT /F1 8.5 Tf 0.78 0.87 1.00 rg " . ($marginX + 12) . " 539 Td (" . self::esc($subtitle) . ") Tj ET\n";

            // Table header
            $y = 505.0;
            $rowH = 21.0;
            $s .= "0.90 0.94 0.99 rg $marginX $y $tableWidth $rowH re f\n";
            $s .= "0.75 0.82 0.92 RG 0.6 w $marginX $y $tableWidth $rowH re S\n";

            $cx = $marginX;
            foreach ($headers as $i => $hdr) {
                $maxChars = max(4, (int)floor($colWidths[$i] / 5.2));
                $txt = mb_strimwidth((string)$hdr, 0, $maxChars, '..');
                $s .= "BT /F2 8.5 Tf 0.078 0.169 0.290 rg " . ($cx + 5) . " " . ($y + 7) . " Td (" . self::esc($txt) . ") Tj ET\n";
                $cx += $colWidths[$i];
            }

            if (empty($chunk)) {
                $y -= $rowH;
                $s .= "BT /F1 9.5 Tf 0.45 0.50 0.55 rg " . ($marginX + 10) . " " . ($y + 6) . " Td (" . self::esc('Tidak ada data yang sesuai filter.') . ") Tj ET\n";
            } else {
                foreach ($chunk as $rIdx => $row) {
                    $y -= $rowH;
                    if ($rIdx % 2 === 1) {
                        $s .= "0.97 0.98 1.00 rg $marginX $y $tableWidth $rowH re f\n";
                    }
                    $s .= "0.88 0.91 0.95 RG 0.4 w $marginX $y $tableWidth $rowH re S\n";
                    $cx = $marginX;
                    foreach ($row as $i => $cellVal) {
                        $cw = $colWidths[$i] ?? 80;
                        $maxChars = max(4, (int)floor($cw / 4.8));
                        $txt = mb_strimwidth((string)$cellVal, 0, $maxChars, '..');
                        $s .= "BT /F1 8 Tf 0.12 0.16 0.23 rg " . ($cx + 5) . " " . ($y + 7) . " Td (" . self::esc($txt) . ") Tj ET\n";
                        $cx += $cw;
                    }
                }
            }

            // Footer halaman
            $footerTxt = sprintf('CPNS SMART | Dicetak: %s | Halaman %d dari %d', date('d/m/Y H:i'), $pIdx + 1, $totalPages);
            $s .= "BT /F1 8 Tf 0.45 0.50 0.58 rg $marginX 22 Td (" . self::esc($footerTxt) . ") Tj ET\n";
            $pages[] = $s;
        }

        return self::buildPdf($pages, $w, $h);
    }
}
