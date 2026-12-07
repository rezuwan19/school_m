<?php

namespace App\Support;

use App\Models\Setting;

class ReceiptConfig
{
    /**
     * Toggleable sections/fields on Money Receipts (Admin Panel configurable).
     *
     * @var array<string, array{label: string, default: string}>
     */
    public const VISIBLE_FIELDS = [
        'receipt.show_school_contact' => ['label' => 'School Address & Phone', 'default' => '1'],
        'receipt.show_student_bn' => ['label' => 'Student Bengali Name', 'default' => '1'],
        'receipt.show_admission_no' => ['label' => 'Admission Number', 'default' => '1'],
        'receipt.show_academic_year' => ['label' => 'Academic Year, Group & Shift', 'default' => '1'],
        'receipt.show_parents' => ['label' => 'Father & Mother Names', 'default' => '1'],
        'receipt.show_guardian_mobile' => ['label' => 'Guardian Mobile Number', 'default' => '1'],
        'receipt.show_overall_due' => ['label' => 'Overall Student Due Balance', 'default' => '1'],
        'receipt.show_payment_account' => ['label' => 'Payment Method, Receiving Account & TrxID', 'default' => '1'],
        'receipt.show_receiver_details' => ['label' => 'Collected By (Accountant Name, Role & ID)', 'default' => '1'],
        'receipt.show_barcode' => ['label' => 'Code-39 Barcode', 'default' => '1'],
        'receipt.show_qr' => ['label' => 'Verification QR Code (Domain Link / PDF)', 'default' => '1'],
        'receipt.show_signatures' => ['label' => 'Guardian & Receiver Signature Lines', 'default' => '1'],
    ];

    public static function isVisible(string $key): bool
    {
        $default = self::VISIBLE_FIELDS[$key]['default'] ?? '1';

        return Setting::get($key, $default) === '1';
    }

    public static function domain(): string
    {
        $raw = trim((string) Setting::get('receipt.domain', ''));
        if ($raw === '') {
            return rtrim(url('/'), '/');
        }

        if (! preg_match('#^https?://#i', $raw)) {
            $raw = 'https://' . ltrim($raw, '/');
        }

        return rtrim($raw, '/');
    }

    public static function qrDirectPdf(): bool
    {
        return Setting::get('receipt.qr_direct_pdf', '0') === '1';
    }

    public static function footerNote(): string
    {
        $note = trim((string) Setting::get('receipt.footer_note', 'Computer generated official receipt — Thank you!'));

        return $note !== '' ? $note : 'Computer generated official receipt — Thank you!';
    }

    public static function signatureFor(string $receiptNo): string
    {
        $key = (string) config('app.key', 'school-sms-receipt-key');

        return substr(hash_hmac('sha256', strtoupper(trim($receiptNo)), $key), 0, 16);
    }

    public static function isValidSignature(string $receiptNo, ?string $sig): bool
    {
        if (! $sig) {
            return false;
        }

        return hash_equals(self::signatureFor($receiptNo), strtolower(trim($sig)));
    }

    public static function verificationUrl(string $receiptNo, bool $pdf = false): string
    {
        $base = self::domain();
        $code = rawurlencode(trim($receiptNo));
        $path = '/verify/receipt/' . $code . ($pdf ? '/pdf' : '');

        return $base . $path . '?sig=' . self::signatureFor($receiptNo);
    }

    public static function qrTargetUrl(string $receiptNo): string
    {
        return self::verificationUrl($receiptNo, self::qrDirectPdf());
    }
}
