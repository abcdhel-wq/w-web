<?php

/**
 * Generator PDF 1.4 murni PHP tanpa dependensi eksternal.
 * Mendukung A4 Portrait/Landscape, tabel multi-halaman otomatis, kotak ringkasan, dan footer halaman.
 */
class SimplePdf
{
    private float $width;
    private float $height;
    private float $marginLeft = 36.0;
    private float $marginRight = 36.0;
    private float $marginTop = 36.0;
    private float $marginBottom = 42.0;
    private float $y;

    /** @var string[] */
    private array $pages = [];
    private int $currentPage = -1;
    private string $footerLeft = '';

    public function __construct(string $orientation = 'P', string $footerLeft = 'Sistem Perpustakaan BookHouse')
    {
        if (strtoupper($orientation) === 'L') {
            $this->width = 841.89;
            $this->height = 595.28;
        } else {
            $this->width = 595.28;
            $this->height = 841.89;
        }
        $this->footerLeft = $footerLeft;
        $this->addPage();
    }

    public function getContentWidth(): float
    {
        return $this->width - $this->marginLeft - $this->marginRight;
    }

    public function getY(): float
    {
        return $this->y;
    }

    public function setY(float $y): void
    {
        $this->y = $y;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y = $this->height - $this->marginTop;
    }

    public function ensureSpace(float $needed): bool
    {
        if ($this->y - $needed < $this->marginBottom) {
            $this->addPage();
            return true;
        }
        return false;
    }

    public function moveY(float $delta): void
    {
        $this->y -= $delta;
    }

    private function appendCmd(string $cmd): void
    {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    private function encodeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        } else {
            $text = preg_replace('/[^\x20-\x7E\n]/', '?', $text) ?? $text;
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    public function estimateTextWidth(string $text, float $fontSize, bool $bold = false): float
    {
        $len = strlen($text);
        $narrow = substr_count($text, 'i') + substr_count($text, 'l') + substr_count($text, 'I')
            + substr_count($text, '.') + substr_count($text, ',') + substr_count($text, ':')
            + substr_count($text, ' ') + substr_count($text, '-');
        $wide = substr_count($text, 'W') + substr_count($text, 'M') + substr_count($text, 'm')
            + substr_count($text, 'w');
        $normal = max(0, $len - $narrow - $wide);
        $factor = $bold ? 1.06 : 1.0;
        return ($narrow * 0.28 + $normal * 0.53 + $wide * 0.78) * $fontSize * $factor;
    }

    /**
     * Memecah teks menjadi beberapa baris sesuai lebar maksimum.
     * @return string[]
     */
    public function wrapText(string $text, float $maxWidth, float $fontSize, bool $bold = false): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            return ['-'];
        }
        $paragraphs = explode("\n", $text);
        $lines = [];
        foreach ($paragraphs as $para) {
            $words = preg_split('/\s+/', trim($para)) ?: [''];
            $current = '';
            foreach ($words as $word) {
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($this->estimateTextWidth($candidate, $fontSize, $bold) <= $maxWidth) {
                    $current = $candidate;
                } else {
                    if ($current !== '') {
                        $lines[] = $current;
                        $current = $word;
                    } else {
                        // Potong kata yang terlalu panjang
                        $chunk = '';
                        $chars = str_split($word);
                        foreach ($chars as $ch) {
                            if ($this->estimateTextWidth($chunk . $ch, $fontSize, $bold) <= $maxWidth) {
                                $chunk .= $ch;
                            } else {
                                if ($chunk !== '') {
                                    $lines[] = $chunk;
                                }
                                $chunk = $ch;
                            }
                        }
                        $current = $chunk;
                    }
                }
            }
            if ($current !== '') {
                $lines[] = $current;
            }
        }
        return $lines ?: ['-'];
    }

    public function drawRect(float $x, float $yBottom, float $w, float $h, ?array $fillRgb = null, ?array $strokeRgb = null, float $lineWidth = 0.6): void
    {
        $cmd = sprintf("q %.2F w", $lineWidth);
        if ($fillRgb !== null) {
            $cmd .= sprintf(" %.3F %.3F %.3F rg", $fillRgb[0], $fillRgb[1], $fillRgb[2]);
        }
        if ($strokeRgb !== null) {
            $cmd .= sprintf(" %.3F %.3F %.3F RG", $strokeRgb[0], $strokeRgb[1], $strokeRgb[2]);
        }
        $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
        $cmd .= sprintf(" %.2F %.2F %.2F %.2F re %s Q", $x, $yBottom, $w, $h, $op);
        $this->appendCmd($cmd);
    }

    public function drawLine(float $x1, float $y1, float $x2, float $y2, array $rgb = [0.82, 0.85, 0.90], float $lineWidth = 0.7): void
    {
        $this->appendCmd(sprintf(
            "q %.2F w %.3F %.3F %.3F RG %.2F %.2F m %.2F %.2F l S Q",
            $lineWidth,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x1,
            $y1,
            $x2,
            $y2
        ));
    }

    public function drawText(float $x, float $y, string $text, float $fontSize = 10.0, string $style = 'R', array $rgb = [0.12, 0.16, 0.23]): void
    {
        $fontRef = match (strtoupper($style)) {
            'B' => '/F2',
            'I' => '/F3',
            default => '/F1',
        };
        $encoded = $this->encodeText($text);
        $this->appendCmd(sprintf(
            "BT %s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET",
            $fontRef,
            $fontSize,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $y,
            $encoded
        ));
    }

    public function drawAlignedText(float $x, float $y, float $boxWidth, string $text, float $fontSize = 10.0, string $style = 'R', string $align = 'L', array $rgb = [0.12, 0.16, 0.23]): void
    {
        $bold = strtoupper($style) === 'B';
        $tw = $this->estimateTextWidth($text, $fontSize, $bold);
        $tx = $x;
        if ($align === 'R') {
            $tx = $x + max(0.0, $boxWidth - $tw);
        } elseif ($align === 'C') {
            $tx = $x + max(0.0, ($boxWidth - $tw) / 2.0);
        }
        $this->drawText($tx, $y, $text, $fontSize, $style, $rgb);
    }

    public function drawHeaderBanner(string $title, string $subtitle, string $badgeText = ''): void
    {
        $cw = $this->getContentWidth();
        $bannerH = 56.0;
        $topY = $this->y;
        $bottomY = $topY - $bannerH;

        // Soft banner background + navy & cream accent strip
        $this->drawRect($this->marginLeft, $bottomY, $cw, $bannerH, [0.97, 0.96, 0.92], [0.13, 0.22, 0.44], 0.8);
        $this->drawRect($this->marginLeft, $bottomY, 6.0, $bannerH, [0.05, 0.11, 0.26], null);

        $this->drawText($this->marginLeft + 18, $topY - 24, $title, 15.0, 'B', [0.004, 0.027, 0.212]);
        $this->drawText($this->marginLeft + 18, $topY - 41, $subtitle, 9.5, 'R', [0.133, 0.224, 0.435]);

        if ($badgeText !== '') {
            $bw = min(180.0, max(95.0, $this->estimateTextWidth($badgeText, 9.0, true) + 20));
            $bx = $this->marginLeft + $cw - $bw - 12;
            $by = $topY - 38;
            $this->drawRect($bx, $by, $bw, 22.0, [0.051, 0.110, 0.259], null);
            $this->drawAlignedText($bx, $by + 7.5, $bw, $badgeText, 8.8, 'B', 'C', [0.988, 0.945, 0.816]);
        }

        $this->y = $bottomY - 14.0;
    }

    /**
     * @param array<int, array{label:string, value:string}> $items
     */
    public function drawSummaryCards(array $items): void
    {
        $count = count($items);
        if ($count === 0) {
            return;
        }
        $cw = $this->getContentWidth();
        $gap = 10.0;
        $cardW = ($cw - ($gap * ($count - 1))) / $count;
        $cardH = 44.0;
        $this->ensureSpace($cardH + 10);

        $topY = $this->y;
        $bottomY = $topY - $cardH;
        foreach ($items as $idx => $item) {
            $cx = $this->marginLeft + $idx * ($cardW + $gap);
            $this->drawRect($cx, $bottomY, $cardW, $cardH, [0.97, 0.98, 0.99], [0.85, 0.88, 0.93], 0.7);
            $this->drawText($cx + 10, $topY - 15, $item['label'], 8.2, 'R', [0.42, 0.48, 0.58]);
            $valText = (string) $item['value'];
            $valSize = 12.0;
            $maxTextW = max(30.0, $cardW - 20.0);
            while ($valSize > 8.0 && $this->estimateTextWidth($valText, $valSize, true) > $maxTextW) {
                $valSize -= 0.5;
            }
            if ($this->estimateTextWidth($valText, $valSize, true) > $maxTextW) {
                while (strlen($valText) > 4 && $this->estimateTextWidth($valText . '...', $valSize, true) > $maxTextW) {
                    $valText = substr($valText, 0, -1);
                }
                $valText .= '...';
            }
            $this->drawText($cx + 10, $topY - 33, $valText, $valSize, 'B', [0.11, 0.15, 0.24]);
        }
        $this->y = $bottomY - 14.0;
    }

    /**
     * @param array<int, array{label:string, width:float, align?:string}> $columns
     * @param array<int, array<int, string>> $rows
     */
    public function drawTable(array $columns, array $rows, float $fontSize = 8.5): void
    {
        $headerH = 24.0;
        $lineH = $fontSize + 4.0;
        $padX = 6.0;
        $padY = 6.0;

        $drawTableHeader = function () use ($columns, $headerH, $padX, $fontSize): void {
            $this->ensureSpace($headerH + 22);
            $x = $this->marginLeft;
            $topY = $this->y;
            $bottomY = $topY - $headerH;
            $totalW = array_sum(array_column($columns, 'width'));
            $this->drawRect($x, $bottomY, $totalW, $headerH, [0.051, 0.110, 0.259], [0.051, 0.110, 0.259], 0.5);
            foreach ($columns as $col) {
                $align = $col['align'] ?? 'L';
                $this->drawAlignedText(
                    $x + $padX,
                    $bottomY + 8.0,
                    $col['width'] - ($padX * 2),
                    $col['label'],
                    $fontSize,
                    'B',
                    $align,
                    [0.988, 0.945, 0.816]
                );
                $x += $col['width'];
            }
            $this->y = $bottomY;
        };

        $drawTableHeader();

        if (empty($rows)) {
            $totalW = array_sum(array_column($columns, 'width'));
            $emptyH = 26.0;
            $bottomY = $this->y - $emptyH;
            $this->drawRect($this->marginLeft, $bottomY, $totalW, $emptyH, [0.99, 0.99, 1.0], [0.85, 0.88, 0.93], 0.5);
            $this->drawAlignedText($this->marginLeft, $bottomY + 9, $totalW, 'Tidak ada data untuk periode ini.', $fontSize, 'I', 'C', [0.45, 0.50, 0.60]);
            $this->y = $bottomY - 12.0;
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            $wrappedCols = [];
            $maxLines = 1;
            foreach ($columns as $cIdx => $col) {
                $cellText = (string) ($row[$cIdx] ?? '');
                $lines = $this->wrapText($cellText, max(20.0, $col['width'] - ($padX * 2)), $fontSize, false);
                $wrappedCols[$cIdx] = $lines;
                if (count($lines) > $maxLines) {
                    $maxLines = count($lines);
                }
            }

            $rowH = max(20.0, ($maxLines * $lineH) + ($padY * 2) - 2.0);
            if ($this->ensureSpace($rowH)) {
                $drawTableHeader();
            }

            $topY = $this->y;
            $bottomY = $topY - $rowH;
            $bg = ($rowIndex % 2 === 1) ? [0.97, 0.98, 0.995] : [1.0, 1.0, 1.0];

            $x = $this->marginLeft;
            foreach ($columns as $cIdx => $col) {
                $w = $col['width'];
                $align = $col['align'] ?? 'L';
                $this->drawRect($x, $bottomY, $w, $rowH, $bg, [0.86, 0.89, 0.94], 0.45);
                $textY = $topY - $padY - $fontSize + 1.0;
                foreach ($wrappedCols[$cIdx] as $line) {
                    $this->drawAlignedText(
                        $x + $padX,
                        $textY,
                        $w - ($padX * 2),
                        $line,
                        $fontSize,
                        'R',
                        $align,
                        [0.14, 0.18, 0.27]
                    );
                    $textY -= $lineH;
                }
                $x += $w;
            }
            $this->y = $bottomY;
        }

        $this->y -= 12.0;
    }

    public function output(string $filename, bool $download = false): void
    {
        $totalPages = count($this->pages);
        $printedAt = date('d/m/Y H:i');

        // Tambahkan footer di setiap halaman
        foreach ($this->pages as $idx => $stream) {
            $this->currentPage = $idx;
            $fy = $this->marginBottom - 16.0;
            $this->drawLine($this->marginLeft, $fy + 10.0, $this->width - $this->marginRight, $fy + 10.0, [0.85, 0.88, 0.92], 0.6);
            $this->drawText($this->marginLeft, $fy, $this->footerLeft . ' | Dicetak: ' . $printedAt, 8.0, 'R', [0.45, 0.50, 0.60]);
            $this->drawAlignedText(
                $this->marginLeft,
                $fy,
                $this->getContentWidth(),
                'Halaman ' . ($idx + 1) . ' dari ' . $totalPages,
                8.0,
                'R',
                'R',
                [0.45, 0.50, 0.60]
            );
        }

        $objects = [];
        $pageObjIds = [];
        $baseObjId = 6;
        for ($i = 0; $i < $totalPages; $i++) {
            $pageObjIds[] = $baseObjId + ($i * 2);
        }

        $kidsStr = implode(' ', array_map(fn ($id) => $id . ' 0 R', $pageObjIds));
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = sprintf("<< /Type /Pages /Kids [ %s ] /Count %d >>", $kidsStr, $totalPages);
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>";

        foreach ($this->pages as $i => $stream) {
            $pageId = $baseObjId + ($i * 2);
            $contentId = $pageId + 1;
            $objects[$pageId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents %d 0 R >>",
                $this->width,
                $this->height,
                $contentId
            );
            $objects[$contentId] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream);
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 " . $count . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id < $count; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n";
        $pdf .= sprintf("<< /Size %d /Root 1 0 R >>\n", $count);
        $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

        $safeFilename = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) ?: 'dokumen.pdf';
        $disposition = $download ? 'attachment' : 'inline';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdf;
        exit;
    }
}
