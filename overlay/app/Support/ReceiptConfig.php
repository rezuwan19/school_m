<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

class ReceiptConfig
{
    /**
     * A-to-Z toggleable fields on Money Receipts (Admin Panel configurable), grouped by section.
     *
     * @var array<string, array{label: string, default: string, group: string}>
     */
    public const VISIBLE_FIELDS = [
        // 1. School Header
        'receipt.show_school_name' => ['label' => 'School Name', 'default' => '1', 'group' => 'School Header'],
        'receipt.show_school_contact' => ['label' => 'School Address & Phone', 'default' => '1', 'group' => 'School Header'],
        'receipt.show_receipt_badge' => ['label' => 'Receipt Title Badge (GUARDIAN FEE RECEIPT)', 'default' => '1', 'group' => 'School Header'],

        // 2. Receipt Metadata
        'receipt.show_receipt_no' => ['label' => 'Receipt Number', 'default' => '1', 'group' => 'Receipt Metadata'],
        'receipt.show_payment_datetime' => ['label' => 'Payment Date & Time', 'default' => '1', 'group' => 'Receipt Metadata'],

        // 3. Student & Guardian
        'receipt.show_student_name' => ['label' => 'Student Name (English)', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_student_bn' => ['label' => 'Student Bengali Name', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_student_uid' => ['label' => 'Student ID (UID)', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_admission_no' => ['label' => 'Admission Number', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_class_roll' => ['label' => 'Class, Section & Roll No.', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_academic_year' => ['label' => 'Academic Year, Group & Shift', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_parents' => ['label' => 'Father & Mother Names', 'default' => '1', 'group' => 'Student & Guardian'],
        'receipt.show_guardian_mobile' => ['label' => 'Guardian Mobile Number', 'default' => '1', 'group' => 'Student & Guardian'],

        // 4. Fee Breakdown & Balances
        'receipt.show_fee_items' => ['label' => 'Itemized Fee Breakdown Table', 'default' => '1', 'group' => 'Fee Breakdown & Balances'],
        'receipt.show_bill_due' => ['label' => 'Remaining Balance (This Bill)', 'default' => '1', 'group' => 'Fee Breakdown & Balances'],
        'receipt.show_overall_due' => ['label' => 'Overall Student Due Balance', 'default' => '1', 'group' => 'Fee Breakdown & Balances'],
        'receipt.show_paid_badge' => ['label' => '"NO DUE / PAID IN FULL" Stamp', 'default' => '1', 'group' => 'Fee Breakdown & Balances'],

        // 5. Payment Method & Reference
        'receipt.show_payment_account' => ['label' => 'Payment Method & Receiving Account', 'default' => '1', 'group' => 'Payment Method & Reference'],
        'receipt.show_payer_phone' => ['label' => 'Sender / Payer Mobile No.', 'default' => '1', 'group' => 'Payment Method & Reference'],
        'receipt.show_transaction_ref' => ['label' => 'Transaction ID (TrxID / Ref)', 'default' => '1', 'group' => 'Payment Method & Reference'],
        'receipt.show_payment_note' => ['label' => 'Payment Note / Remarks', 'default' => '1', 'group' => 'Payment Method & Reference'],

        // 6. Collected By (Staff / Employee Variations)
        'receipt.show_receiver_details' => ['label' => 'Show "Collected By" Section (Master Toggle)', 'default' => '1', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_name' => ['label' => 'Collector Name (Staff Full Name)', 'default' => '1', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_role' => ['label' => 'Collector Designation / Role', 'default' => '1', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_employee_no' => ['label' => 'Collector Employee No.', 'default' => '1', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_uid' => ['label' => 'Collector Staff UID (e.g. T0000067)', 'default' => '1', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_email' => ['label' => 'Collector Email / Account ID', 'default' => '0', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_phone' => ['label' => 'Collector Phone Number', 'default' => '0', 'group' => 'Collected By (Staff / Employee Info)'],
        'receipt.show_collector_entry_time' => ['label' => 'Collection Entry Time', 'default' => '1', 'group' => 'Collected By (Staff / Employee Info)'],

        // 7. Verification & Footer
        'receipt.show_barcode' => ['label' => 'Code-39 Barcode', 'default' => '1', 'group' => 'Verification & Footer'],
        'receipt.show_qr' => ['label' => 'Verification QR Code (Domain Link / PDF)', 'default' => '1', 'group' => 'Verification & Footer'],
        'receipt.show_signatures' => ['label' => 'Guardian & Receiver Signature Lines', 'default' => '1', 'group' => 'Verification & Footer'],
        'receipt.show_footer_note' => ['label' => 'Footer Thank-You Note', 'default' => '1', 'group' => 'Verification & Footer'],
    ];

    /**
     * Group VISIBLE_FIELDS by section label for clean Admin Settings UI.
     *
     * @return array<string, array<string, array{label: string, default: string, group: string}>>
     */
    public static function groupedFields(): array
    {
        $grouped = [];
        foreach (self::VISIBLE_FIELDS as $key => $meta) {
            $grouped[$meta['group']][$key] = $meta;
        }

        return $grouped;
    }

    /**
     * Resolve structured collector (staff/employee) details for a receipt receiver user.
     *
     * @return array{name: string, role: string, employee_no: ?string, uid: ?string, email: ?string, phone: ?string}
     */
    public static function collectorDetails(?User $rcv): array
    {
        $teacher = $rcv?->teacher;
        $role = $teacher?->designation
            ?: ($rcv && method_exists($rcv, 'getRoleNames') && $rcv->getRoleNames()->isNotEmpty()
                ? ucwords(str_replace('_', ' ', $rcv->getRoleNames()->implode(', ')))
                : 'Accountant');

        return [
            'name' => $rcv?->name ?: 'System',
            'role' => $role,
            'employee_no' => $teacher?->employee_no ?: null,
            'uid' => $teacher?->uid ?: null,
            'email' => $rcv?->email ?: null,
            'phone' => $teacher?->phone ?: ($rcv?->phone ?? null),
        ];
    }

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
