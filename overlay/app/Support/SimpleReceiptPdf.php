<?php

namespace App\Support;

/**
 * Pure-PHP single-page PDF 1.4 generator for official Money Receipts.
 * Uses built-in Type1 Helvetica & Helvetica-Bold (zero external packages).
 */
class SimpleReceiptPdf
{
    /**
     * @param  array{
     *   school_name: string,
     *   school_address: ?string,
     *   school_phone: ?string,
     *   receipt_no: string,
     *   date_time: string,
     *   student_name: string,
     *   student_uid: string,
     *   admission_no: ?string,
     *   academic_year: ?string,
     *   class_section: string,
     *   roll_no: string,
     *   father_name: ?string,
     *   mother_name: ?string,
     *   guardian_mobile: ?string,
     *   items: list<array{title: string, type: string, paid: string, due: string}>,
     *   total_paid: string,
     *   bill_due: string,
     *   overall_due: ?string,
     *   method: ?string,
     *   received_account: ?string,
     *   payer_phone: ?string,
     *   transaction_ref: ?string,
     *   note: ?string,
     *   receiver_name: ?string,
     *   receiver_role: ?string,
     *   receiver_id: ?string,
     *   verify_url: ?string,
     *   footer_note: string
     * }  $d
     */
    public static function render(array $d): string
    {
        $w = 420; // A5 portrait width (148mm)
        $h = 595; // A5 portrait height (210mm)
        $left = 26;
        $right = $w - 26;
        $y = $h - 30;

        $stream = [];
        $text = static function (float $x, float $yy, string $str, int $size = 9, bool $bold = false) use (&$stream): void {
            $font = $bold ? 'F2' : 'F1';
            $ascii = self::toPdfAscii($str);
            $stream[] = sprintf('BT /%s %d Tf %.2F %.2F Td (%s) Tj ET', $font, $size, $x, $yy, $ascii);
        };
        $center = static function (float $yy, string $str, int $size = 9, bool $bold = false) use ($w, $text): void {
            $approxWidth = strlen(self::toPlainAscii($str)) * ($size * 0.50);
            $x = max(20.0, ($w - $approxWidth) / 2.0);
            $text($x, $yy, $str, $size, $bold);
        };
        $rightText = static function (float $rx, float $yy, string $str, int $size = 9, bool $bold = false) use ($text): void {
            $approxWidth = strlen(self::toPlainAscii($str)) * ($size * 0.50);
            $text(max(20.0, $rx - $approxWidth), $yy, $str, $size, $bold);
        };
        $dashLine = static function (float $yy) use (&$stream, $left, $right): void {
            $stream[] = sprintf('q 0.6 w [3 2] 0 d %.2F %.2F m %.2F %.2F l S Q', $left, $yy, $right, $yy);
        };
        $solidLine = static function (float $yy, float $width = 1.0) use (&$stream, $left, $right): void {
            $stream[] = sprintf('q %.2F w %.2F %.2F m %.2F %.2F l S Q', $width, $left, $yy, $right, $yy);
        };

        // 1. Header
        $center($y, strtoupper($d['school_name']), 13, true);
        $y -= 13;
        if (! empty($d['school_address'])) {
            $center($y, $d['school_address'], 8, false);
            $y -= 11;
        }
        if (! empty($d['school_phone'])) {
            $center($y, 'Phone: ' . $d['school_phone'], 8, false);
            $y -= 11;
        }
        $center($y, '[ VERIFIED GUARDIAN FEE RECEIPT ]', 9, true);
        $y -= 10;
        $dashLine($y);
        $y -= 14;

        // 2. Receipt Metadata
        $text($left, $y, 'Receipt No.: ' . $d['receipt_no'], 9, true);
        $rightText($right, $y, 'Date: ' . $d['date_time'], 9, false);
        $y -= 10;
        $dashLine($y);
        $y -= 13;

        // 3. Student & Guardian
        $text($left, $y, 'STUDENT & GUARDIAN', 8, true);
        $y -= 12;
        $kv = static function (string $k, string $v, bool $boldVal = false) use (&$y, $left, $text): void {
            $text($left, $y, $k, 9, false);
            $text($left + 108, $y, $v, 9, $boldVal);
            $y -= 12;
        };

        $kv('Student Name:', $d['student_name'], true);
        $kv('Student ID:', $d['student_uid'], true);
        if (! empty($d['admission_no'])) {
            $kv('Admission No.:', $d['admission_no']);
        }
        if (! empty($d['academic_year'])) {
            $kv('Academic Year:', $d['academic_year']);
        }
        $kv('Class / Section:', $d['class_section'] . '  |  Roll: ' . $d['roll_no'], true);
        if (! empty($d['father_name'])) {
            $kv("Father's Name:", $d['father_name']);
        }
        if (! empty($d['mother_name'])) {
            $kv("Mother's Name:", $d['mother_name']);
        }
        if (! empty($d['guardian_mobile'])) {
            $kv('Guardian Mobile:', $d['guardian_mobile']);
        }
        $y -= 2;
        $dashLine($y);
        $y -= 13;

        // 4. Fee Items
        $text($left, $y, 'FEE ITEM', 8, true);
        $rightText($right - 68, $y, 'PAID', 8, true);
        $rightText($right, $y, 'DUE', 8, true);
        $y -= 5;
        $solidLine($y, 0.7);
        $y -= 12;

        foreach ($d['items'] as $it) {
            if ($y < 140) {
                break;
            }
            $text($left, $y, mb_strimwidth($it['title'], 0, 38, '...'), 9, true);
            $rightText($right - 68, $y, 'BDT ' . $it['paid'], 9, true);
            $rightText($right, $y, 'BDT ' . $it['due'], 9, false);
            $y -= 12;
        }

        $y -= 2;
        $solidLine($y, 1.2);
        $y -= 14;
        $text($left, $y, 'TOTAL PAID NOW', 11, true);
        $rightText($right, $y, 'BDT ' . $d['total_paid'], 11, true);
        $y -= 6;
        $solidLine($y, 1.2);
        $y -= 13;

        $text($left, $y, 'Remaining Balance (This Bill):', 9, false);
        $rightText($right, $y, 'BDT ' . $d['bill_due'], 9, true);
        $y -= 12;

        if ($d['overall_due'] !== null) {
            $text($left, $y, 'Overall Student Due:', 9, false);
            $rightText($right, $y, 'BDT ' . $d['overall_due'], 9, true);
            $y -= 12;
        }

        $dashLine($y);
        $y -= 13;

        // 5. Payment Method & Account
        if (! empty($d['method'])) {
            $text($left, $y, 'PAYMENT METHOD & ACCOUNT', 8, true);
            $y -= 12;
            $kv('Method:', $d['method'], true);
            if (! empty($d['received_account'])) {
                $kv('Received Account:', $d['received_account']);
            }
            if (! empty($d['payer_phone'])) {
                $kv('Sender Mobile:', $d['payer_phone']);
            }
            if (! empty($d['transaction_ref'])) {
                $kv('TrxID / Ref:', $d['transaction_ref'], true);
            }
            if (! empty($d['note'])) {
                $kv('Note:', mb_strimwidth($d['note'], 0, 48, '...'));
            }
            $dashLine($y);
            $y -= 13;
        }

        // 6. Receiver Details
        if (! empty($d['receiver_name'])) {
            $text($left, $y, 'COLLECTED BY', 8, true);
            $y -= 12;
            $kv('Received By:', $d['receiver_name'], true);
            if (! empty($d['receiver_role'])) {
                $kv('Role:', $d['receiver_role']);
            }
            if (! empty($d['receiver_id'])) {
                $kv('Account / ID:', $d['receiver_id']);
            }
            $dashLine($y);
            $y -= 13;
        }

        // 7. Verification Link & Footer
        if (! empty($d['verify_url']) && $y > 55) {
            $text($left, $y, 'Verify Online: ' . mb_strimwidth($d['verify_url'], 0, 68, '...'), 7, false);
            $y -= 14;
        }
        $center(max(24.0, $y), $d['footer_note'], 8, true);

        $content = implode("\n", $stream);

        // Assemble minimal PDF 1.4 objects
        $objects = [];
        $objects[] = "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n";
        $objects[] = "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n";
        $objects[] = "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 {$w} {$h}] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >> endobj\n";
        $objects[] = "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n";
        $objects[] = "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj\n";
        $objects[] = "6 0 obj << /Length " . strlen($content) . " >>\nstream\n{$content}\nendstream\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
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
        $s = str_replace(['৳', '—', '–', '·'], ['BDT ', '-', '-', '-'], $s);
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        $out = $converted !== false ? $converted : $s;

        return preg_replace('/[^\x20-\x7E]/', ' ', $out) ?? '';
    }

    private static function toPdfAscii(string $s): string
    {
        $plain = self::toPlainAscii($s);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $plain);
    }
}
