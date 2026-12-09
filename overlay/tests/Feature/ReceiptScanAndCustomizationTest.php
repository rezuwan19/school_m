<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use App\Services\Domain\EnrollmentService;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use App\Support\ReceiptConfig;
use Database\Seeders\BdClassesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReceiptScanAndCustomizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BdClassesSeeder::class);

        foreach (['scan.use', 'management.settings', 'fees.collect', 'fees.invoice'] as $perm) {
            Permission::findOrCreate($perm);
        }

        $saRole = Role::findOrCreate('super_admin');
        $saRole->syncPermissions(Permission::all());

        $accRole = Role::findOrCreate('accountant');
        $accRole->syncPermissions(['scan.use', 'fees.collect']);

        $this->admin = User::factory()->create(['name' => 'Super Admin', 'is_active' => true]);
        $this->admin->assignRole($saRole);

        [$accUser] = (new PersonRegistry())->hireTeacher(
            ['name' => 'Md Abdul Hannan Akonda', 'email' => 'hannan@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'EMP-ACC-67', 'designation' => 'Accountant', 'phone' => '01711000067']
        );
        $accUser->assignRole($accRole);
        $this->accountant = $accUser->fresh(['teacher', 'roles']);
    }

    public function test_main_scan_opens_money_receipt_by_code_and_by_qr_url_and_honors_collector_toggles(): void
    {
        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $class = SchoolClass::firstOrFail();
        $section = Section::firstOrCreate(['school_class_id' => $class->id, 'name' => 'A']);

        $student = (new PersonRegistry())->admitStudent([
            'name' => 'Rafiqul Islam',
            'father_name' => 'Karim Islam',
            'mother_name' => 'Salma Begum',
            'guardian_phone' => '01799887766',
        ], [
            'academic_year_id' => $year->id,
            'section_id' => $section->id,
            'roll_no' => 5,
        ]);
        $enrollment = $student->currentEnrollment();

        $feeService = new FeeService();
        $invoice = $feeService->createInvoice($enrollment, 'Monthly Tuition Dec', 1200, '2026-12-10', $this->accountant->id);
        $payment = $feeService->collect($invoice, 1200, $this->accountant->id, 'cash');
        $receiptNo = (string) ($payment->batch_no ?? $payment->receipt_no);

        // 1) Main Scan by raw receipt number
        $this->actingAs($this->admin)
            ->post(route('scan.lookup'), ['uid' => $receiptNo])
            ->assertRedirect(route('scan.show', $receiptNo));

        // 2) Main Scan by full QR verification URL
        $qrUrl = ReceiptConfig::verificationUrl($receiptNo, false);
        $this->actingAs($this->admin)
            ->post(route('scan.lookup'), ['uid' => $qrUrl])
            ->assertRedirect(route('scan.show', $receiptNo));

        // 3) Main Scan show page displays verified receipt + student + collector name & employee no
        $this->actingAs($this->admin)
            ->get(route('scan.show', $receiptNo))
            ->assertOk()
            ->assertSee($receiptNo)
            ->assertSee('Rafiqul Islam')
            ->assertSee('Md Abdul Hannan Akonda')
            ->assertSee('EMP-ACC-67')
            ->assertSee('1,200.00');

        // 4) Settings page displays grouped A-to-Z receipt fields including collector variations
        $this->actingAs($this->admin)
            ->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Collected By (Staff / Employee Info)')
            ->assertSee('Collector Name (Staff Full Name)')
            ->assertSee('Collector Employee No.')
            ->assertSee('Collector Staff UID');

        // 5) Customize collector variations: show Name + Employee No + Phone, hide UID + Role + Email
        $this->actingAs($this->admin)
            ->post(route('settings.update'), [
                'receipt_show_receiver_details' => '1',
                'receipt_show_collector_name' => '1',
                'receipt_show_collector_employee_no' => '1',
                'receipt_show_collector_phone' => '1',
                'receipt_show_collector_uid' => '0',
                'receipt_show_collector_role' => '0',
                'receipt_show_collector_email' => '0',
            ])
            ->assertRedirect();

        // 80mm POS receipt reflects exact selected collector variations
        $this->actingAs($this->admin)
            ->get(route('fees.receipt', $payment->id))
            ->assertOk()
            ->assertSee('Md Abdul Hannan Akonda')
            ->assertSee('EMP-ACC-67')
            ->assertSee('01711000067')
            ->assertDontSee('hannan@school.test')
            ->assertDontSee($this->accountant->teacher->uid);

        // Public verification page & PDF also succeed cleanly
        $sig = ReceiptConfig::signatureFor($receiptNo);
        $this->get(route('receipts.verify', ['receiptNo' => $receiptNo, 'sig' => $sig]))
            ->assertOk()
            ->assertSee('Md Abdul Hannan Akonda')
            ->assertSee('EMP-ACC-67');

        $this->get(route('receipts.verify.pdf', ['receiptNo' => $receiptNo, 'sig' => $sig]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
