<?php

namespace App\Services\Fees;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeWaiver;
use App\Models\Setting;
use App\Services\Identity\UidSequence;
use DateTimeImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class FeeService
{
    /** দেরির ফির নিয়ম। $feeType দিলে: শুধু মাসিক বেতনে প্রযোজ্য, অন্য ধরনে কখনো দেরির ফি নেই। */
    public static function rule(?string $feeType = null): FeeRule
    {
        if ($feeType !== null && ! FeeType::hasLateFee($feeType)) {
            return new FeeRule('none');
        }
        $type = Setting::get('fees.late_fee_type', 'none');

        return new FeeRule(
            in_array($type, ['none', 'flat', 'per_day'], true) ? $type : 'none',
            (float) Setting::get('fees.late_fee_amount', '0'),
            (int) Setting::get('fees.late_grace_days', '0'),
            (float) Setting::get('fees.late_fee_cap', '0'),
        );
    }

    /** @return array<string, mixed> */
    public function summary(FeeInvoice $inv, ?string $asOf = null): array
    {
        // রিপোর্টে withSum দিয়ে আগে থেকে লোড করা যোগফল থাকলে সেটাই ব্যবহার হয় (প্রতি ইনভয়েসে আলাদা কুয়েরি এড়াতে)
        $attrs = $inv->getAttributes();
        $paid = array_key_exists('paid_sum', $attrs) ? (float) $attrs['paid_sum'] : (float) $inv->payments()->sum('amount');
        $waived = array_key_exists('waived_sum', $attrs) ? (float) $attrs['waived_sum'] : (float) $inv->waivers()->sum('amount');

        return InvoiceBalance::summarize(
            (float) $inv->amount,
            $inv->due_date->toDateString(),
            (float) $inv->late_fee_charged,
            $paid,
            $waived,
            $asOf ?? today()->toDateString(),
            self::rule($inv->fee_type ?? FeeType::OTHER)
        );
    }

    // ---------------------------------------------------------------- ইনভয়েস তৈরি

    public function createInvoice(
        Enrollment $e,
        string $title,
        float $amount,
        string $dueDate,
        ?int $by = null,
        string $feeType = FeeType::OTHER,
        ?string $period = null
    ): FeeInvoice {
        if ($amount <= 0) {
            throw new DomainException('Invoice amount must be greater than zero.');
        }
        if (! FeeType::isValid($feeType)) {
            throw new DomainException("Unknown fee type: {$feeType}.");
        }
        if ($period !== null && $this->invoiceFor($e->id, $feeType, $period)) {
            throw new DomainException('This invoice already exists for the student (' . FeeType::label($feeType) . ', ' . $period . ').');
        }

        return FeeInvoice::create([
            'enrollment_id' => $e->id, 'fee_type' => $feeType, 'period' => $period, 'title' => $title,
            'amount' => $amount, 'due_date' => $dueDate, 'created_by' => $by,
        ]);
    }

    private function invoiceFor(int $enrollmentId, string $feeType, string $period): ?FeeInvoice
    {
        return FeeInvoice::query()->where('enrollment_id', $enrollmentId)->where('fee_type', $feeType)->where('period', $period)->first();
    }

    /** একটি সেকশনের সব সক্রিয় শিক্ষার্থীর জন্য একই (কাস্টম) ইনভয়েস। সংখ্যা ফেরত দেয়। */
    public function bulkInvoices(int $sectionId, int $yearId, string $title, float $amount, string $dueDate, ?int $by = null): int
    {
        return DB::transaction(function () use ($sectionId, $yearId, $title, $amount, $dueDate, $by) {
            $n = 0;
            $enrollments = Enrollment::query()
                ->where('section_id', $sectionId)->where('academic_year_id', $yearId)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->get();
            foreach ($enrollments as $e) {
                $this->createInvoice($e, $title, $amount, $dueDate, $by);
                $n++;
            }

            return $n;
        });
    }

    // ---------------------------------------------------------------- ক্লাসভিত্তিক ফির তালিকা

    public function structureAmount(int $yearId, int $classId, string $type): float
    {
        return (float) FeeStructure::query()->where('academic_year_id', $yearId)->where('school_class_id', $classId)->where('fee_type', $type)->value('amount');
    }

    /** @return array<int, array<string, float>>  [class_id][fee_type] => amount */
    public function structureMap(int $yearId): array
    {
        $map = [];
        foreach (FeeStructure::query()->where('academic_year_id', $yearId)->get() as $row) {
            $map[$row->school_class_id][$row->fee_type] = (float) $row->amount;
        }

        return $map;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $input  [class_id][fee_type] => টাকা (খালি বা 0 = এই ধরন নেই)
     * @return int  কয়টি ঘর সংরক্ষিত/মোছা হয়েছে
     */
    public function saveStructure(int $yearId, array $input): int
    {
        return DB::transaction(function () use ($yearId, $input) {
            $n = 0;
            foreach ($input as $classId => $types) {
                foreach (FeeType::STRUCTURED as $type) {
                    if (! is_array($types) || ! array_key_exists($type, $types)) {
                        continue;
                    }
                    $raw = trim((string) $types[$type]);
                    $key = ['academic_year_id' => $yearId, 'school_class_id' => (int) $classId, 'fee_type' => $type];
                    if ($raw === '' || (is_numeric($raw) && (float) $raw == 0.0)) {
                        FeeStructure::query()->where($key)->delete();
                        $n++;
                        continue;
                    }
                    if (! is_numeric($raw) || (float) $raw < 0) {
                        throw new DomainException('Fee amounts must be a number (0 or more).');
                    }
                    FeeStructure::query()->updateOrCreate($key, ['amount' => round((float) $raw, 2)]);
                    $n++;
                }
            }

            return $n;
        });
    }

    /** নতুন শিক্ষাবর্ষে আগের বছরের তালিকা কপি। যে ঘরে টাকা বসানো আছে সেটা বদলায় না। সংখ্যা ফেরত দেয়। */
    public function copyStructure(int $fromYearId, int $toYearId): int
    {
        if ($fromYearId === $toYearId) {
            throw new DomainException('Choose a different year to copy from.');
        }

        return DB::transaction(function () use ($fromYearId, $toYearId) {
            $n = 0;
            foreach (FeeStructure::query()->where('academic_year_id', $fromYearId)->get() as $row) {
                $key = ['academic_year_id' => $toYearId, 'school_class_id' => $row->school_class_id, 'fee_type' => $row->fee_type];
                if (! FeeStructure::query()->where($key)->exists()) {
                    FeeStructure::query()->create($key + ['amount' => $row->amount]);
                    $n++;
                }
            }

            return $n;
        });
    }

    // ---------------------------------------------------------------- স্বয়ংক্রিয় ইনভয়েস তৈরি (ক্লাসের তালিকা থেকে)

    /**
     * একই (ধরন, পিরিয়ড)-এর ইনভয়েস আগে থেকে থাকলে বাদ দেয় (বারবার চালালে ডুপ্লিকেট হয় না)।
     *
     * @return array{created: int, skipped: int, no_fee: int, amount: float}
     *   created = নতুন (dryRun হলে "হতো"), skipped = আগে থেকেই ছিল, no_fee = ক্লাসের তালিকায় এই ফি বসানো নেই, amount = নতুনগুলোর মোট টাকা
     */
    public function generate(
        string $type,
        int $yearId,
        string $period,
        string $title,
        string $dueDate,
        ?int $classId = null,
        ?int $sectionId = null,
        ?int $by = null,
        bool $dryRun = false
    ): array {
        if (! in_array($type, FeeType::STRUCTURED, true)) {
            throw new DomainException('This fee type cannot be generated from the fee structure.');
        }

        return DB::transaction(function () use ($type, $yearId, $period, $title, $dueDate, $classId, $sectionId, $by, $dryRun) {
            $res = ['created' => 0, 'skipped' => 0, 'no_fee' => 0, 'amount' => 0.0];
            $amounts = $this->structureMap($yearId);
            $enrollments = Enrollment::query()->with('section')
                ->where('academic_year_id', $yearId)->where('status', 'active')
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->when($classId, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('school_class_id', $classId)))
                ->orderBy('id')->get();

            foreach ($enrollments as $e) {
                if ($type === FeeType::SESSION && $e->student?->isOldStudent()) {
                    $res['skipped']++;
                    continue;
                }
                $amount = $amounts[$e->section->school_class_id][$type] ?? 0.0;
                if ($amount <= 0) {
                    $res['no_fee']++;
                    continue;
                }
                if ($this->invoiceFor($e->id, $type, $period)) {
                    $res['skipped']++;
                    continue;
                }
                if (! $dryRun) {
                    $this->createInvoice($e, $title, $amount, $dueDate, $by, $type, $period);
                }
                $res['created']++;
                $res['amount'] = round($res['amount'] + $amount, 2);
            }

            return $res;
        });
    }

    /** @param string $month  YYYY-MM */
    public function generateMonthly(int $yearId, string $month, string $dueDate, ?int $classId = null, ?int $sectionId = null, ?int $by = null, bool $dryRun = false): array
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (! $d || $d->format('Y-m') !== $month) {
            throw new DomainException('Month must look like 2027-01.');
        }

        return $this->generate(FeeType::MONTHLY, $yearId, $month, 'Monthly Tuition - ' . $d->format('M Y'), $dueDate, $classId, $sectionId, $by, $dryRun);
    }

    /** @param string $month  YYYY-MM */
    public function generateCoaching(int $yearId, string $month, string $dueDate, ?int $classId = null, ?int $sectionId = null, ?int $by = null, bool $dryRun = false): array
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (! $d || $d->format('Y-m') !== $month) {
            throw new DomainException('Month must look like 2027-01.');
        }

        return $this->generate(FeeType::COACHING, $yearId, $month, 'Coaching Fee - ' . $d->format('M Y'), $dueDate, $classId, $sectionId, $by, $dryRun);
    }

    /** একই মাসে স্কুল ফি ও কোচিং ফি একসাথে তৈরি। */
    public function generateSchoolAndCoaching(int $yearId, string $month, string $dueDate, ?int $classId = null, ?int $sectionId = null, ?int $by = null, bool $dryRun = false): array
    {
        return DB::transaction(function () use ($yearId, $month, $dueDate, $classId, $sectionId, $by, $dryRun) {
            $m = $this->generateMonthly($yearId, $month, $dueDate, $classId, $sectionId, $by, $dryRun);
            $c = $this->generateCoaching($yearId, $month, $dueDate, $classId, $sectionId, $by, $dryRun);

            return [
                'created' => $m['created'] + $c['created'],
                'skipped' => $m['skipped'] + $c['skipped'],
                'no_fee' => $m['no_fee'] + $c['no_fee'],
                'amount' => round($m['amount'] + $c['amount'], 2),
            ];
        });
    }

    /**
     * পরীক্ষা তৈরির সময় নির্দিষ্ট ক্লাস(গুলো)র সক্রিয় শিক্ষার্থীদের জন্য পরীক্ষার ফি ইনভয়েস তৈরি।
     * অন্য ক্লাসের শিক্ষার্থীদের কোনো ইনভয়েস তৈরি হবে না।
     *
     * @param  list<int>  $classIds
     */
    public function chargeExamForClasses(Exam $exam, array $classIds, float $amount, string $dueDate, ?int $by = null): int
    {
        if ($amount <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($exam, $classIds, $amount, $dueDate, $by) {
            $enrollments = Enrollment::query()
                ->where('academic_year_id', $exam->academic_year_id)
                ->where('status', 'active')
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->when($classIds !== [], fn ($q) => $q->whereHas('section', fn ($s) => $s->whereIn('school_class_id', $classIds)))
                ->orderBy('id')
                ->get();

            $period = 'exam-' . $exam->id;
            $title = 'Exam Fee - ' . $exam->name;
            $created = 0;

            foreach ($enrollments as $e) {
                if ($this->invoiceFor($e->id, FeeType::EXAM, $period)) {
                    continue;
                }
                $this->createInvoice($e, $title, round($amount, 2), $dueDate, $by, FeeType::EXAM, $period);
                $created++;
            }

            return $created;
        });
    }

    public function generateExam(int $yearId, string $examName, string $dueDate, ?int $classId = null, ?int $sectionId = null, ?int $by = null, bool $dryRun = false): array
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $examName));
        if ($name === '') {
            throw new DomainException('Exam name is required.');
        }

        // period ছোট হাতের করে রাখা হয়, যাতে "Half Yearly" ও "half yearly" একই ধরা হয় (MySQL/SQLite দুটোতেই)
        return $this->generate(FeeType::EXAM, $yearId, mb_strtolower($name), 'Exam Fee - ' . $name, $dueDate, $classId, $sectionId, $by, $dryRun);
    }

    public function generateSession(int $yearId, string $dueDate, ?int $classId = null, ?int $sectionId = null, ?int $by = null, bool $dryRun = false): array
    {
        $year = AcademicYear::findOrFail($yearId);

        return $this->generate(FeeType::SESSION, $yearId, 'session-' . $year->id, 'Session Charge - ' . $year->name, $dueDate, $classId, $sectionId, $by, $dryRun);
    }

    /**
     * নতুন ভর্তির সময়: ক্লাসের তালিকায় থাকলে ভর্তি ফি ও সেশন চার্জের ইনভয়েস।
     * শেষ তারিখ = ভর্তির তারিখ + fees.admission_due_days (ডিফল্ট ৭ দিন)।
     *
     * @return FeeInvoice[]
     */
    public function chargeOnAdmission(Enrollment $e, ?int $by = null): array
    {
        $e->loadMissing(['section', 'academicYear', 'student']);
        if ($e->student?->isOldStudent()) {
            return [];
        }

        $classId = $e->section->school_class_id;
        $days = max(0, (int) Setting::get('fees.admission_due_days', '7'));
        $base = ($e->student->admitted_on ?? null)?->toDateString() ?? today()->toDateString();
        $due = (new DateTimeImmutable($base))->modify("+{$days} days")->format('Y-m-d');

        $made = [];
        $adm = $this->structureAmount($e->academic_year_id, $classId, FeeType::ADMISSION);
        if ($adm > 0 && ! $this->invoiceFor($e->id, FeeType::ADMISSION, 'admission')) {
            $made[] = $this->createInvoice($e, 'Admission Fee', $adm, $due, $by, FeeType::ADMISSION, 'admission');
        }
        $ses = $this->structureAmount($e->academic_year_id, $classId, FeeType::SESSION);
        $sesPeriod = 'session-' . $e->academic_year_id;
        if ($ses > 0 && ! $this->invoiceFor($e->id, FeeType::SESSION, $sesPeriod)) {
            $made[] = $this->createInvoice($e, 'Session Charge - ' . $e->academicYear->name, $ses, $due, $by, FeeType::SESSION, $sesPeriod);
        }

        return $made;
    }

    // ---------------------------------------------------------------- আদায় ও ছাড়

    /**
     * @return array{method: string, received_account: ?string, transaction_ref: ?string, payer_phone: ?string}
     */
    private function normalizeChannel(
        string $method,
        ?string $receivedAccount,
        ?string $transactionRef,
        ?string $payerPhone
    ): array {
        $normMethod = strtolower(trim($method));
        if ($normMethod === '') {
            $normMethod = 'cash';
        }

        $acc = $receivedAccount !== null ? trim($receivedAccount) : '';
        if ($acc === '') {
            $acc = $normMethod === 'cash' ? 'Cash Counter' : null;
        }

        $trx = $transactionRef !== null ? trim($transactionRef) : '';
        $phone = $payerPhone !== null ? trim($payerPhone) : '';

        return [
            'method' => $normMethod,
            'received_account' => $acc,
            'transaction_ref' => $trx !== '' ? $trx : null,
            'payer_phone' => $phone !== '' ? $phone : null,
        ];
    }

    public function collect(
        FeeInvoice $invoice,
        float $amount,
        ?int $by = null,
        ?string $note = null,
        string $method = 'cash',
        ?string $receivedAccount = null,
        ?string $transactionRef = null,
        ?string $payerPhone = null
    ): FeePayment {
        $ch = $this->normalizeChannel($method, $receivedAccount, $transactionRef, $payerPhone);

        return DB::transaction(function () use ($invoice, $amount, $by, $note, $ch) {
            $inv = FeeInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $s = $this->summary($inv);
            if ($amount <= 0) {
                throw new DomainException('Amount must be greater than zero.');
            }
            if ($amount > $s['due'] + 0.005) {
                throw new DomainException('Amount is more than the due (' . $s['due'] . ').');
            }
            $inv->update(['late_fee_charged' => $s['late_fee']]);
            $receiptNo = 'R' . str_pad((string) UidSequence::next('R'), 6, '0', STR_PAD_LEFT);

            $payment = FeePayment::create([
                'fee_invoice_id' => $inv->id,
                'amount' => $amount,
                'method' => $ch['method'],
                'received_account' => $ch['received_account'],
                'transaction_ref' => $ch['transaction_ref'],
                'payer_phone' => $ch['payer_phone'],
                'receipt_no' => $receiptNo,
                'batch_no' => $receiptNo,
                'paid_at' => now(),
                'received_by' => $by,
                'note' => $note,
            ]);

            AuditLog::record(
                'fees.payment_collected',
                $payment,
                null,
                [
                    'receipt_no' => $payment->receipt_no,
                    'batch_no' => $payment->batch_no,
                    'invoice_id' => $inv->id,
                    'amount' => round((float) $payment->amount, 2),
                    'method' => $payment->method,
                    'received_account' => $payment->received_account,
                    'transaction_ref' => $payment->transaction_ref,
                    'payer_phone' => $payment->payer_phone,
                ],
                $by,
                null,
                "Collected fee payment {$payment->receipt_no} (৳ " . number_format((float) $payment->amount, 2) . " via {$payment->methodLabel()})"
            );

            return $payment;
        });
    }

    /**
     * একাধিক ইনভয়েসের (যেমন স্কুল ফি + সেশন ফি + কোচিং ফি, অথবা বেছে নেওয়া অংশ) টাকা একসাথে গ্রহণ ও একটি যৌথ রসিদ ব্যাচ তৈরি।
     *
     * @param  list<array{invoice_id: int, amount: float}>  $items
     * @return list<FeePayment>
     */
    public function collectBatch(
        array $items,
        ?int $by = null,
        ?string $note = null,
        string $method = 'cash',
        ?string $receivedAccount = null,
        ?string $transactionRef = null,
        ?string $payerPhone = null
    ): array {
        if ($items === []) {
            throw new DomainException('Select at least one fee item to receive payment.');
        }

        $ch = $this->normalizeChannel($method, $receivedAccount, $transactionRef, $payerPhone);

        return DB::transaction(function () use ($items, $by, $note, $ch) {
            $payments = [];
            $studentId = null;
            $batchNo = null;
            $now = now();

            foreach ($items as $item) {
                $inv = FeeInvoice::query()->with('enrollment')->lockForUpdate()->findOrFail((int) $item['invoice_id']);
                $curStudentId = (int) $inv->enrollment->student_id;
                if ($studentId !== null && $studentId !== $curStudentId) {
                    throw new DomainException('All selected invoices must belong to the same student.');
                }
                $studentId = $curStudentId;

                $amount = round((float) $item['amount'], 2);
                $s = $this->summary($inv);
                if ($amount <= 0) {
                    throw new DomainException("Amount for '{$inv->title}' must be greater than zero.");
                }
                if ($amount > $s['due'] + 0.005) {
                    throw new DomainException("Amount for '{$inv->title}' is more than the due ({$s['due']}).");
                }
                $inv->update(['late_fee_charged' => $s['late_fee']]);

                $receiptNo = 'R' . str_pad((string) UidSequence::next('R'), 6, '0', STR_PAD_LEFT);
                $batchNo ??= $receiptNo;

                $payments[] = FeePayment::create([
                    'fee_invoice_id' => $inv->id,
                    'amount' => $amount,
                    'method' => $ch['method'],
                    'received_account' => $ch['received_account'],
                    'transaction_ref' => $ch['transaction_ref'],
                    'payer_phone' => $ch['payer_phone'],
                    'receipt_no' => $receiptNo,
                    'batch_no' => $batchNo,
                    'paid_at' => $now,
                    'received_by' => $by,
                    'note' => $note,
                ]);
            }

            $first = $payments[0];
            $totalAmount = round(array_sum(array_map(fn (FeePayment $p) => (float) $p->amount, $payments)), 2);

            AuditLog::record(
                'fees.payment_collected',
                $first,
                null,
                [
                    'receipt_no' => $first->receipt_no,
                    'batch_no' => $batchNo,
                    'items_count' => count($payments),
                    'invoice_ids' => array_map(fn (FeePayment $p) => $p->fee_invoice_id, $payments),
                    'amount' => $totalAmount,
                    'method' => $first->method,
                    'received_account' => $first->received_account,
                    'transaction_ref' => $first->transaction_ref,
                    'payer_phone' => $first->payer_phone,
                ],
                $by,
                null,
                "Collected batch fee payment {$batchNo} (" . count($payments) . ' item(s), ৳ ' . number_format($totalAmount, 2) . " via {$first->methodLabel()})"
            );

            return $payments;
        });
    }

    /** প্রিন্সিপালের ছাড়/ওয়েভার (কারণ ও অনুমোদনকারীসহ)। দেরির ফিও ছাড় দেওয়া যায়। */
    public function waive(FeeInvoice $invoice, float $amount, string $reason, int $approvedBy): FeeWaiver
    {
        return DB::transaction(function () use ($invoice, $amount, $reason, $approvedBy) {
            $inv = FeeInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $s = $this->summary($inv);
            if ($amount <= 0) {
                throw new DomainException('Waiver amount must be greater than zero.');
            }
            if (trim($reason) === '') {
                throw new DomainException('A reason is required for a waiver.');
            }
            if ($amount > $s['due'] + 0.005) {
                throw new DomainException('Waiver is more than the due (' . $s['due'] . ').');
            }
            $inv->update(['late_fee_charged' => $s['late_fee']]);

            return FeeWaiver::create([
                'fee_invoice_id' => $inv->id, 'amount' => $amount, 'reason' => $reason, 'approved_by' => $approvedBy,
            ]);
        });
    }
}
