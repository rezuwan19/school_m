<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use App\Support\QrSvg;
use App\Support\ReceiptConfig;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptDomainQrPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class, BdClassesSeeder::class] as $s) {
            $this->seed($s);
        }
        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'sa-qr@school.test',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole('super_admin');
    }

    public function test_admin_can_configure_receipt_domain_visible_fields_qr_code_and_public_pdf_verification(): void
    {
        // 1. Admin configures domain (bare domain auto-prefixed with https://) & hides parents + barcode
        $this->actingAs($this->superAdmin)->post(route('settings.update'), [
            'school_name' => 'Amtoli Model High School',
            'receipt_domain' => 'ams.amtolischool.edu.bd/',
            'receipt_qr_direct_pdf' => '0',
            'receipt_footer_note' => 'Verified Digital Receipt',
            'receipt_show_school_contact' => '1',
            'receipt_show_student_bn' => '1',
            'receipt_show_admission_no' => '1',
            'receipt_show_academic_year' => '1',
            'receipt_show_parents' => '0',
            'receipt_show_guardian_mobile' => '1',
            'receipt_show_overall_due' => '1',
            'receipt_show_payment_account' => '1',
            'receipt_show_receiver_details' => '1',
            'receipt_show_barcode' => '0',
            'receipt_show_qr' => '1',
            'receipt_show_signatures' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('https://ams.amtolischool.edu.bd', ReceiptConfig::domain());
        $this->assertFalse(ReceiptConfig::isVisible('receipt.show_parents'));
        $this->assertFalse(ReceiptConfig::isVisible('receipt.show_barcode'));
        $this->assertTrue(ReceiptConfig::isVisible('receipt.show_qr'));

        // 2. Create student, invoice & collect payment
        $year = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 8')->value('id'), 'name' => 'A']);
        $student = (new PersonRegistry())->admitStudent([
            'name' => 'MD. TANVIR AHMED',
            'father_name' => 'Secret Father Name',
            'mother_name' => 'Secret Mother Name',
            'guardian_phone' => '01712345678',
        ], ['academic_year_id' => $year->id, 'section_id' => $sec->id, 'roll_no' => 5]);

        $feeSvc = new FeeService();
        $inv = $feeSvc->createInvoice($student->currentEnrollment(), 'Monthly Tuition - Dec 2026', 800, today()->addDays(5)->toDateString(), $this->superAdmin->id, FeeType::MONTHLY, '2026-12');
        $pay = $feeSvc->collect($inv, 800, $this->superAdmin->id, 'Paid online', 'bkash', 'bKash Merchant: 01711002233', 'TRX998877', '01712345678');

        $receiptNo = $pay->batch_no ?? $pay->receipt_no;
        $verifyUrl = ReceiptConfig::verificationUrl($receiptNo, false);
        $pdfUrl = ReceiptConfig::verificationUrl($receiptNo, true);

        $this->assertStringStartsWith('https://ams.amtolischool.edu.bd/verify/receipt/' . $receiptNo . '?sig=', $verifyUrl);
        $this->assertStringStartsWith('https://ams.amtolischool.edu.bd/verify/receipt/' . $receiptNo . '/pdf?sig=', $pdfUrl);

        // 3. Receipt view renders QR SVG, configured domain, hides parents & barcode as configured
        $rcptHtml = $this->actingAs($this->superAdmin)->get(route('fees.receipt', $pay))
            ->assertOk()
            ->assertSee('MD. TANVIR AHMED')
            ->assertSee('https://ams.amtolischool.edu.bd')
            ->assertSee('aria-label="QR Code"', false)
            ->assertSee('Verified Digital Receipt')
            ->assertDontSee('Secret Father Name')
            ->assertDontSee('aria-label="Barcode', false)
            ->getContent();

        $this->assertStringContainsString('<svg', $rcptHtml);

        // 4. Public guardian verification URL works WITHOUT authentication!
        auth()->logout();
        $sig = ReceiptConfig::signatureFor($receiptNo);

        $this->get("/verify/receipt/{$receiptNo}?sig=wrongsig")->assertForbidden();

        $this->get("/verify/receipt/{$receiptNo}?sig={$sig}")
            ->assertOk()
            ->assertSee('Verified Official Money Receipt')
            ->assertSee('MD. TANVIR AHMED')
            ->assertSee('TRX998877')
            ->assertSee('Download PDF Receipt')
            ->assertDontSee('Secret Father Name');

        // 5. Direct PDF endpoint returns valid PDF 1.4 binary!
        $pdfRes = $this->get("/verify/receipt/{$receiptNo}/pdf?sig={$sig}");
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $pdfBody = $pdfRes->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdfBody);
        $this->assertStringContainsString('%%EOF', $pdfBody);
        $this->assertStringContainsString('MD. TANVIR AHMED', $pdfBody);

        // 6. Toggle QR to direct PDF mode
        Setting::put('receipt.qr_direct_pdf', '1');
        $this->assertStringContainsString('/pdf?sig=', ReceiptConfig::qrTargetUrl($receiptNo));

        // 7. Verify QR matrix finder pattern (top-left 7x7 dark border)
        $mat = QrSvg::encode($pdfUrl);
        $this->assertGreaterThanOrEqual(21, count($mat));
        $this->assertTrue($mat[0][0]);
        $this->assertTrue($mat[0][6]);
        $this->assertTrue($mat[6][0]);
        $this->assertFalse($mat[1][1]);
        $this->assertTrue($mat[3][3]);
    }
}
