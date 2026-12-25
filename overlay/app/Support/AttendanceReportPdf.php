<?php

namespace App\Support;

/**
 * Pure-PHP multi-page A4 (Portrait & 842x595pt Landscape) PDF 1.4 generator
 * for Daily, Weekly, Monthly, and Yearly Teacher & Student Attendance Reports
 * (zero external dependencies).
 *
 * Supports multi-line ("\n") stacked matrix cells, left/center/right alignment,
 * compact matrix margins & font sizing, repeating headers on page breaks,
 * shaded holiday/half-day columns, and 3-column official signature blocks.
 */
class AttendanceReportPdf
{
    /**
     * Render a multi-page A4 attendance report PDF.
     *
     * @param  array{
     *   school_name: string,
     *   school_address?: ?string,
     *   school_phone?: ?string,
     *   title: string,
     *   subtitle: string,
     *   generated_at: string,
     *   generated_by: string,
     *   summary_items?: list<string>,
     *   sections: list<array{
     *     heading?: ?string,
     *     subheading?: ?string,
     *     font_size?: float,
     *     cell_pad?: float,
     *     columns: list<array{label: string, width: float, align?: string, fill_gray?: ?float}>,
     *     rows: list<list<string>>,
     *     footer_note?: ?string
     *   }>,
     *   landscape?: bool,
     *   compact?: bool,
     *   signatures?: list<string>
     * }  $doc
     */
    public static function render(array $doc): string
    {
        $landscape = ! empty($doc['landscape']);
        $compact = ! empty($doc['compact']);
        $pageW = $landscape ? 842.0 : 595.0;
        $pageH = $landscape ? 595.0 : 842.0;

        $marginL = $landscape ? ($compact ? 20.0 : 26.0) : 32.0;
        $marginR = $landscape ? ($compact ? 20.0 : 26.0) : 32.0;
        $marginTop = $landscape ? 28.0 : 36.0;
        $marginBottom = $landscape ? 42.0 : 46.0;
        $usableW = $pageW - $marginL - $marginR;

        $pages = [];
        $stream = [];
        $y = $pageH - $marginTop;

        $pushPage = static function () use (&$pages, &$stream): void {
            if ($stream !== []) {
                $pages[] = $stream;
                $stream = [];
            }
        };

        $text = static function (float $x, float $yy, string $str, float $size = 8.5, bool $bold = false, float $gray = 0.0) use (&$stream): void {
            $font = $bold ? 'F2' : 'F1';
            $ascii = self::toPdfAscii($str);
            $colorCmd = $gray > 0.0 ? sprintf('%.2F g ', $gray) : '0 g ';
            $stream[] = sprintf('BT %s/%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $colorCmd, $font, $size, $x, $yy, $ascii);
        };

        $centerText = static function (float $yy, string $str, float $size = 9.0, bool $bold = false, float $gray = 0.0) use ($pageW, $marginL, $text): void {
            $approxW = strlen(self::toPlainAscii($str)) * ($size * 0.49);
            $x = max($marginL, ($pageW - $approxW) / 2.0);
            $text($x, $yy, $str, $size, $bold, $gray);
        };

        $rightText = static function (float $rx, float $yy, string $str, float $size = 8.5, bool $bold = false, float $gray = 0.0) use ($marginL, $text): void {
            $approxW = strlen(self::toPlainAscii($str)) * ($size * 0.49);
            $text(max($marginL, $rx - $approxW), $yy, $str, $size, $bold, $gray);
        };

        $cellText = static function (float $cx, float $cw, float $yy, string $str, string $align, float $pad, float $size, bool $bold, float $gray) use ($text): void {
            $plain = self::toPlainAscii($str);
            if ($plain === '') {
                return;
            }
            $approxW = strlen($plain) * ($size * 0.49);
            if ($align === 'right') {
                $tx = max($cx + 1.0, $cx + $cw - $pad - $approxW);
            } elseif ($align === 'center') {
                $tx = max($cx + 1.0, $cx + (($cw - $approxW) / 2.0));
            } else {
                $tx = $cx + $pad;
            }
            $text($tx, $yy, $plain, $size, $bold, $gray);
        };

        $rect = static function (float $x, float $yy, float $w, float $h, float $fillGray = 0.94, ?float $strokeGray = null) use (&$stream): void {
            if ($strokeGray !== null) {
                $stream[] = sprintf('q %.2F g %.2F G 0.5 w %.2F %.2F %.2F %.2F re B Q', $fillGray, $strokeGray, $x, $yy, $w, $h);
            } else {
                $stream[] = sprintf('q %.2F g %.2F %.2F %.2F %.2F re f Q', $fillGray, $x, $yy, $w, $h);
            }
        };

        $line = static function (float $x1, float $y1, float $x2, float $y2, float $width = 0.5, float $gray = 0.72) use (&$stream): void {
            $stream[] = sprintf('q %.2F G %.2F w %.2F %.2F m %.2F %.2F l S Q', $gray, $width, $x1, $y1, $x2, $y2);
        };

        $drawPageHeader = static function (bool $isFirst) use (&$y, $pageH, $marginTop, $marginL, $pageW, $marginR, $usableW, $doc, $centerText, $text, $rightText, $rect, $line): void {
            $y = $pageH - $marginTop;
            $centerText($y, strtoupper((string) ($doc['school_name'] ?: 'SCHOOL MANAGEMENT SYSTEM')), $isFirst ? 13.0 : 10.2, true, 0.0);
            $y -= $isFirst ? 13.5 : 11.5;

            if ($isFirst) {
                $contactParts = array_filter([
                    trim((string) ($doc['school_address'] ?? '')),
                    ! empty($doc['school_phone']) ? 'Phone: ' . trim((string) $doc['school_phone']) : '',
                ]);
                if ($contactParts !== []) {
                    $centerText($y, implode('  |  ', $contactParts), 7.8, false, 0.30);
                    $y -= 11.0;
                }
            }

            $centerText($y, (string) $doc['title'], $isFirst ? 10.8 : 9.2, true, 0.08);
            $y -= 11.5;

            if (! empty($doc['subtitle'])) {
                $centerText($y, (string) $doc['subtitle'], 8.2, false, 0.28);
                $y -= 9.5;
            }

            $line($marginL, $y, $pageW - $marginR, $y, 0.9, 0.25);
            $y -= 10.5;

            if ($isFirst) {
                $text($marginL, $y, 'Generated: ' . (string) $doc['generated_at'], 7.4, false, 0.35);
                $rightText($pageW - $marginR, $y, 'Printed By: ' . (string) $doc['generated_by'], 7.4, false, 0.35);
                $y -= 9.5;

                $summaryItems = $doc['summary_items'] ?? [];
                if ($summaryItems !== []) {
                    $boxH = 17.0;
                    $rect($marginL, $y - $boxH + 4.0, $usableW, $boxH, 0.95, 0.80);
                    $summaryStr = implode('   |   ', $summaryItems);
                    $centerText($y - 8.0, self::fitText($summaryStr, $usableW - 14.0, 8.0), 8.0, true, 0.12);
                    $y -= ($boxH + 7.0);
                } else {
                    $y -= 4.0;
                }
            } else {
                $y -= 4.0;
            }
        };

        $drawTableHeader = static function (array $columns, float $hdrFont, float $pad) use (&$y, $marginL, $usableW, $rect, $cellText): void {
            $maxHdrLines = 1;
            foreach ($columns as $col) {
                $parts = explode("\n", (string) $col['label']);
                if (count($parts) > $maxHdrLines) {
                    $maxHdrLines = count($parts);
                }
            }

            $lineStep = $hdrFont + 1.8;
            $hdrH = $maxHdrLines > 1 ? max(18.0, ($maxHdrLines * $lineStep) + 5.0) : 18.0;
            $rect($marginL, $y - $hdrH + 4.0, $usableW, $hdrH, 0.15, 0.15);

            $cx = $marginL;
            foreach ($columns as $col) {
                $cw = (float) $col['width'];
                $align = (string) ($col['align'] ?? 'left');
                $parts = explode("\n", (string) $col['label']);
                $startY = $maxHdrLines > 1 ? ($y - 6.0) : ($y - 8.5);
                foreach ($parts as $lIdx => $rawLine) {
                    $lSize = $lIdx === 0 ? $hdrFont : max(5.4, $hdrFont - 0.9);
                    $fitted = self::fitText($rawLine, $cw - ($pad * 2.0), $lSize);
                    $cellText($cx, $cw, $startY - ($lIdx * $lineStep), $fitted, $align, $pad, $lSize, $lIdx === 0, 1.0);
                }
                $cx += $cw;
            }
            $y -= $hdrH;
        };

        // Start page 1
        $drawPageHeader(true);

        foreach ($doc['sections'] as $secIdx => $sec) {
            $columns = self::normalizeColumnWidths($sec['columns'], $usableW);
            $heading = trim((string) ($sec['heading'] ?? ''));
            $subheading = trim((string) ($sec['subheading'] ?? ''));
            $rows = $sec['rows'] ?? [];
            $fontSize = (float) ($sec['font_size'] ?? ($compact ? 7.0 : 8.0));
            $hdrFont = min(8.0, max(6.0, $fontSize));
            $cellPad = (float) ($sec['cell_pad'] ?? ($compact ? 2.0 : 3.0));

            $neededStart = ($heading !== '' ? 20.0 : 0.0) + 22.0 + 18.0;
            if ($y - $neededStart < $marginBottom) {
                $pushPage();
                $drawPageHeader(false);
            } elseif ($secIdx > 0) {
                $y -= 8.0;
            }

            if ($heading !== '') {
                $text($marginL, $y, $heading, 9.5, true, 0.05);
                if ($subheading !== '') {
                    $rightText($pageW - $marginR, $y, $subheading, 7.8, false, 0.35);
                }
                $y -= 12.5;
            }

            $drawTableHeader($columns, $hdrFont, $cellPad);

            if ($rows === []) {
                $rowH = 16.0;
                $rect($marginL, $y - $rowH + 4.0, $usableW, $rowH, 0.98, 0.88);
                $text($marginL + 6.0, $y - 7.5, 'No records found for this selection.', 8.0, false, 0.45);
                $y -= $rowH;
            } else {
                $baseRowH = $compact ? 14.0 : 15.5;
                foreach ($rows as $rIdx => $cells) {
                    $maxLines = 1;
                    $splitCells = [];
                    foreach ($columns as $cIdx => $col) {
                        $raw = (string) ($cells[$cIdx] ?? '');
                        $lines = $raw === '' ? [''] : explode("\n", $raw);
                        $splitCells[$cIdx] = $lines;
                        if (count($lines) > $maxLines) {
                            $maxLines = count($lines);
                        }
                    }

                    $lineStep = $fontSize + 1.6;
                    $rowH = $maxLines > 1
                        ? max($baseRowH, ($maxLines * $lineStep) + 4.5)
                        : $baseRowH;

                    if ($y - $rowH < $marginBottom) {
                        $pushPage();
                        $drawPageHeader(false);
                        if ($heading !== '') {
                            $text($marginL, $y, $heading . ' (cont.)', 9.0, true, 0.15);
                            $y -= 12.0;
                        }
                        $drawTableHeader($columns, $hdrFont, $cellPad);
                    }

                    $rowFill = ($rIdx % 2 === 1) ? 0.965 : 1.0;
                    $rect($marginL, $y - $rowH + 4.0, $usableW, $rowH, $rowFill, 0.88);

                    $cx = $marginL;
                    foreach ($columns as $cIdx => $col) {
                        $cw = (float) $col['width'];
                        if (isset($col['fill_gray']) && $col['fill_gray'] !== null) {
                            $rect($cx, $y - $rowH + 4.0, $cw, $rowH, (float) $col['fill_gray'], 0.88);
                        } elseif ($compact) {
                            $line($cx, $y + 4.0, $cx, $y - $rowH + 4.0, 0.35, 0.88);
                        }

                        $align = (string) ($col['align'] ?? 'left');
                        $lines = $splitCells[$cIdx];
                        $lineCount = count($lines);
                        $firstLineY = $lineCount > 1
                            ? ($y - 5.5)
                            : ($y - ($rowH / 2.0) + 0.6);

                        foreach ($lines as $lIdx => $ln) {
                            if ($ln === '') {
                                continue;
                            }
                            $isPrimary = ($lineCount > 1 && $lIdx === 0);
                            $lSize = ($lineCount > 1 && $lIdx > 0) ? max(5.3, $fontSize - 0.9) : $fontSize;
                            $lGray = ($lineCount > 1 && $lIdx > 0) ? 0.28 : 0.08;
                            $val = self::fitText($ln, $cw - ($cellPad * 2.0), $lSize);
                            $cellText($cx, $cw, $firstLineY - ($lIdx * $lineStep), $val, $align, $cellPad, $lSize, $isPrimary, $lGray);
                        }
                        $cx += $cw;
                    }
                    $y -= $rowH;
                }
            }

            if (! empty($sec['footer_note'])) {
                $y -= 4.0;
                $text($marginL, $y - 4.0, (string) $sec['footer_note'], 7.4, false, 0.35);
                $y -= 11.0;
            }
        }

        // Signature block on last page (3-column in landscape, or custom signatures list)
        if ($y - 50.0 < $marginBottom) {
            $pushPage();
            $drawPageHeader(false);
        }
        $sigY = max($marginBottom + 15.0, $y - 34.0);
        $signatures = $doc['signatures'] ?? ($landscape
            ? ['Prepared By', 'Headmaster', 'Principal']
            : ['Prepared / Printed By', 'Headmaster / Principal Signature']);

        $sigCount = count($signatures);
        if ($sigCount >= 3) {
            $sigLineW = min(160.0, ($usableW - 80.0) / $sigCount);
            $gap = ($usableW - ($sigLineW * $sigCount)) / max(1, $sigCount - 1);
            foreach ($signatures as $sIdx => $sigLabel) {
                $sx = $marginL + ($sIdx * ($sigLineW + $gap));
                $line($sx, $sigY, $sx + $sigLineW, $sigY, 0.6, 0.35);
                $cellText($sx, $sigLineW, $sigY - 10.5, (string) $sigLabel, 'center', 2.0, 7.8, $sIdx > 0, 0.22);
            }
        } else {
            $line($marginL, $sigY, $marginL + 150.0, $sigY, 0.6, 0.35);
            $text($marginL, $sigY - 11.0, (string) ($signatures[0] ?? 'Prepared / Printed By'), 8.0, false, 0.30);

            $rightSigX = $pageW - $marginR - 170.0;
            $line($rightSigX, $sigY, $pageW - $marginR, $sigY, 0.6, 0.35);
            $text($rightSigX, $sigY - 11.0, (string) ($signatures[1] ?? 'Headmaster / Principal Signature'), 8.0, true, 0.20);
        }

        $pushPage();

        // Append page footer (Page X of Y) to every page
        $totalPages = count($pages);
        $finalStreams = [];
        foreach ($pages as $idx => $pStream) {
            $pageNum = $idx + 1;
            $footerY = 20.0;
            $pStream[] = sprintf('q 0.80 G 0.5 w %.2F %.2F m %.2F %.2F l S Q', $marginL, $footerY + 10.0, $pageW - $marginR, $footerY + 10.0);
            $leftFoot = self::toPdfAscii((string) ($doc['school_name'] ?: 'School SMS') . ' - Official Attendance Report');
            $rightFoot = self::toPdfAscii("Page {$pageNum} of {$totalPages}");
            $pStream[] = sprintf('BT 0.40 g /F1 7.5 Tf %.2F %.2F Td (%s) Tj ET', $marginL, $footerY, $leftFoot);
            $approxW = strlen("Page {$pageNum} of {$totalPages}") * 3.8;
            $pStream[] = sprintf('BT 0.40 g /F1 7.5 Tf %.2F %.2F Td (%s) Tj ET', $pageW - $marginR - $approxW, $footerY, $rightFoot);
            $finalStreams[] = implode("\n", $pStream);
        }

        return self::assemblePdf($finalStreams, $pageW, $pageH);
    }

    /**
     * Scale column widths proportionally to fit usable page width.
     *
     * @param  list<array{label: string, width: float, align?: string, fill_gray?: ?float}>  $columns
     * @return list<array{label: string, width: float, align?: string, fill_gray?: ?float}>
     */
    private static function normalizeColumnWidths(array $columns, float $usableW): array
    {
        $sum = 0.0;
        foreach ($columns as $c) {
            $sum += (float) $c['width'];
        }
        if ($sum <= 0.0) {
            return $columns;
        }
        $scale = $usableW / $sum;
        foreach ($columns as &$c) {
            $c['width'] = round(((float) $c['width']) * $scale, 2);
        }

        return $columns;
    }

    private static function fitText(string $str, float $maxWidthPt, float $fontSize): string
    {
        $plain = self::toPlainAscii($str);
        $maxChars = max(2, (int) floor(max(4.0, $maxWidthPt) / ($fontSize * 0.50)));
        if (strlen($plain) <= $maxChars) {
            return $plain;
        }
        if ($maxChars <= 3) {
            return substr($plain, 0, $maxChars);
        }

        return substr($plain, 0, max(1, $maxChars - 2)) . '..';
    }

    /**
     * Assemble a valid multi-page PDF 1.4 binary string.
     *
     * @param  list<string>  $pageStreams
     */
    private static function assemblePdf(array $pageStreams, float $pageW, float $pageH): string
    {
        $pageCount = count($pageStreams);
        $kidRefs = [];
        for ($i = 0; $i < $pageCount; $i++) {
            $kidRefs[] = (5 + $i * 2) . ' 0 R';
        }

        $objects = [];
        $objects[1] = "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n";
        $objects[2] = '2 0 obj << /Type /Pages /Kids [' . implode(' ', $kidRefs) . "] /Count {$pageCount} >> endobj\n";
        $objects[3] = "3 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n";
        $objects[4] = "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj\n";

        foreach ($pageStreams as $i => $content) {
            $pageId = 5 + $i * 2;
            $contentId = 6 + $i * 2;
            $objects[$pageId] = sprintf(
                "%d 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >> endobj\n",
                $pageId,
                $pageW,
                $pageH,
                $contentId
            );
            $objects[$contentId] = "{$contentId} 0 obj << /Length " . strlen($content) . " >>\nstream\n{$content}\nendstream\nendobj\n";
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $obj) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    private static function toPlainAscii(string $s): string
    {
        $s = str_replace(['৳', '—', '–', '·', '•'], ['BDT ', '-', '-', '-', '-'], $s);
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        $out = $converted !== false ? $converted : $s;

        return trim((string) (preg_replace('/[^\x20-\x7E]/', ' ', $out) ?? ''));
    }

    private static function toPdfAscii(string $s): string
    {
        $plain = self::toPlainAscii($s);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $plain);
    }
}
