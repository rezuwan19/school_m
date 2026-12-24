<?php

namespace App\Support;

/**
 * Pure-PHP multi-page A4 PDF 1.4 generator for official Daily & Monthly
 * Teacher and Student Attendance Reports (zero external dependencies).
 *
 * Uses built-in Type1 Helvetica & Helvetica-Bold with clean tables,
 * repeating headers on page breaks, summary strips, and signature lines.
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
     *     columns: list<array{label: string, width: float, align?: string}>,
     *     rows: list<list<string>>,
     *     footer_note?: ?string
     *   }>,
     *   landscape?: bool
     * }  $doc
     */
    public static function render(array $doc): string
    {
        $landscape = ! empty($doc['landscape']);
        $pageW = $landscape ? 842.0 : 595.0; // A4
        $pageH = $landscape ? 595.0 : 842.0;
        $marginL = 32.0;
        $marginR = 32.0;
        $marginTop = 36.0;
        $marginBottom = 46.0;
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
            $centerText($y, strtoupper((string) ($doc['school_name'] ?: 'SCHOOL MANAGEMENT SYSTEM')), $isFirst ? 13.5 : 10.5, true, 0.0);
            $y -= $isFirst ? 14.0 : 12.0;

            if ($isFirst) {
                $contactParts = array_filter([
                    trim((string) ($doc['school_address'] ?? '')),
                    ! empty($doc['school_phone']) ? 'Phone: ' . trim((string) $doc['school_phone']) : '',
                ]);
                if ($contactParts !== []) {
                    $centerText($y, implode('  |  ', $contactParts), 8.0, false, 0.30);
                    $y -= 11.5;
                }
            }

            $centerText($y, (string) $doc['title'], $isFirst ? 11.0 : 9.5, true, 0.08);
            $y -= 12.0;

            if (! empty($doc['subtitle'])) {
                $centerText($y, (string) $doc['subtitle'], 8.5, false, 0.28);
                $y -= 10.0;
            }

            $line($marginL, $y, $pageW - $marginR, $y, 0.9, 0.25);
            $y -= 11.0;

            if ($isFirst) {
                $text($marginL, $y, 'Generated: ' . (string) $doc['generated_at'], 7.5, false, 0.35);
                $rightText($pageW - $marginR, $y, 'Printed By: ' . (string) $doc['generated_by'], 7.5, false, 0.35);
                $y -= 10.0;

                $summaryItems = $doc['summary_items'] ?? [];
                if ($summaryItems !== []) {
                    $boxH = 18.0;
                    $rect($marginL, $y - $boxH + 4.0, $usableW, $boxH, 0.95, 0.80);
                    $summaryStr = implode('   |   ', $summaryItems);
                    $centerText($y - 8.5, self::fitText($summaryStr, $usableW - 14.0, 8.2), 8.2, true, 0.12);
                    $y -= ($boxH + 8.0);
                } else {
                    $y -= 4.0;
                }
            } else {
                $y -= 4.0;
            }
        };

        $drawTableHeader = static function (array $columns) use (&$y, $marginL, $usableW, $rect, $text, $rightText): void {
            $hdrH = 18.0;
            $rect($marginL, $y - $hdrH + 4.0, $usableW, $hdrH, 0.16, 0.16);
            $cx = $marginL;
            foreach ($columns as $col) {
                $cw = (float) $col['width'];
                $align = (string) ($col['align'] ?? 'left');
                $label = self::fitText((string) $col['label'], $cw - 6.0, 8.0);
                if ($align === 'right') {
                    $rightText($cx + $cw - 3.0, $y - 8.5, $label, 8.0, true, 1.0);
                } else {
                    $text($cx + 3.0, $y - 8.5, $label, 8.0, true, 1.0);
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

            $neededStart = ($heading !== '' ? 20.0 : 0.0) + 18.0 + 16.0;
            if ($y - $neededStart < $marginBottom) {
                $pushPage();
                $drawPageHeader(false);
            } elseif ($secIdx > 0) {
                $y -= 8.0;
            }

            if ($heading !== '') {
                $text($marginL, $y, $heading, 9.8, true, 0.05);
                if ($subheading !== '') {
                    $rightText($pageW - $marginR, $y, $subheading, 8.0, false, 0.35);
                }
                $y -= 13.0;
            }

            $drawTableHeader($columns);

            if ($rows === []) {
                $rowH = 16.0;
                $rect($marginL, $y - $rowH + 4.0, $usableW, $rowH, 0.98, 0.88);
                $text($marginL + 6.0, $y - 7.5, 'No records found for this selection.', 8.0, false, 0.45);
                $y -= $rowH;
            } else {
                $rowH = 15.5;
                foreach ($rows as $rIdx => $cells) {
                    if ($y - $rowH < $marginBottom) {
                        $pushPage();
                        $drawPageHeader(false);
                        if ($heading !== '') {
                            $text($marginL, $y, $heading . ' (cont.)', 9.2, true, 0.15);
                            $y -= 12.5;
                        }
                        $drawTableHeader($columns);
                    }

                    $fill = ($rIdx % 2 === 1) ? 0.96 : 1.0;
                    $rect($marginL, $y - $rowH + 4.0, $usableW, $rowH, $fill, 0.88);

                    $cx = $marginL;
                    foreach ($columns as $cIdx => $col) {
                        $cw = (float) $col['width'];
                        $align = (string) ($col['align'] ?? 'left');
                        $val = self::fitText((string) ($cells[$cIdx] ?? ''), $cw - 6.0, 8.0);
                        if ($align === 'right') {
                            $rightText($cx + $cw - 3.0, $y - 7.2, $val, 8.0, false, 0.08);
                        } else {
                            $text($cx + 3.0, $y - 7.2, $val, 8.0, false, 0.08);
                        }
                        $cx += $cw;
                    }
                    $y -= $rowH;
                }
            }

            if (! empty($sec['footer_note'])) {
                $y -= 4.0;
                $text($marginL, $y - 4.0, (string) $sec['footer_note'], 7.6, false, 0.35);
                $y -= 12.0;
            }
        }

        // Signature block on last page
        if ($y - 52.0 < $marginBottom) {
            $pushPage();
            $drawPageHeader(false);
        }
        $sigY = max($marginBottom + 16.0, $y - 36.0);
        $line($marginL, $sigY, $marginL + 150.0, $sigY, 0.6, 0.35);
        $text($marginL, $sigY - 11.0, 'Prepared / Printed By', 8.0, false, 0.30);

        $rightSigX = $pageW - $marginR - 170.0;
        $line($rightSigX, $sigY, $pageW - $marginR, $sigY, 0.6, 0.35);
        $text($rightSigX, $sigY - 11.0, 'Headmaster / Principal Signature', 8.0, true, 0.20);

        $pushPage();

        // Append page footer (Page X of Y) to every page
        $totalPages = count($pages);
        $finalStreams = [];
        foreach ($pages as $idx => $pStream) {
            $pageNum = $idx + 1;
            $footerY = 22.0;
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
     * @param  list<array{label: string, width: float, align?: string}>  $columns
     * @return list<array{label: string, width: float, align?: string}>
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
        $maxChars = max(3, (int) floor($maxWidthPt / ($fontSize * 0.50)));
        if (strlen($plain) <= $maxChars) {
            return $plain;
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
        // Object layout:
        // 1: Catalog
        // 2: Pages
        // 3: Font F1 (Helvetica)
        // 4: Font F2 (Helvetica-Bold)
        // For each page i:
        //   pageObjId = 5 + i*2
        //   contentObjId = 6 + i*2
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
