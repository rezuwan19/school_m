<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Section;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 80mm Xprinter XP-Q807K POS receipt: payment method/account/TrxID, print prompt, A-to-Z guardian receipt */
class ThermalPosReceiptTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private User $acc;
    private FeeService $fees;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class, BdClassesSeeder::class, StudyGroupsSeeder::class] as $s) {
            $this->seed($s);
        }
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 8')->value('id'), 'name' => 'A']);
        $this->student = (new PersonRegistry())->admitStudent([
            'name' => 'MD. TANVIR AHMED',
            'name_bn' => 'মোঃ তানভীর আহমেদ',
            'father_name' => 'Md. Rafiqul Islam',
            'mother_name' => 'Mst. Nasrin Akter',
            'guardian_phone' => '01712345678',
            'address' => 'College Road, Amtoli, Barguna',
        ], ['academic_year_id' => $y->id, 'section_id' => $sec->id, 'roll_no' => 5]);

        $this->acc = User::create(['name' => 'Md. Kamal Hossain', 'email' => 'kamal@x.test', 'password' => 'secret123', 'is_active' => true]);
        $this->acc->assignRole('accountant');
        $this->fees = new FeeService();
    }

    private function invoice(string $title, float $amount): FeeInvoice
    {
        return $this->fees->createInvoice($this->student->currentEnrollment(), $title, $amount, '2099-12-10', $this->acc->id);
    }

    // ---------------------------------------------------------------- service layer

    public function test_service_collect_stores_method_account_ref_and_defaults_cash_counter(): void
    {
        $cash = $this->fees->collect($this->invoice('Cash item', 100), 100, $this->acc->id);
        $this->assertSame('cash', $cash->method);
        $this->assertSame('Cash Counter', $cash->fresh()->received_account);
        $this->assertSame('Cash', $cash->methodLabel());

        $bk = $this->fees->collect($this->invoice('bKash item', 200), 200, $this->acc->id, 'n', 'bkash', ' 01711002233 ', 'TRX123', '01712345678');
        $bk = $bk->fresh();
        $this->assertSame('bkash', $bk->method);
        $this->assertSame('01711002233', $bk->received_account);
        $this->assertSame('TRX123', $bk->transaction_ref);
        $this->assertSame('01712345678', $bk->payer_phone);
        $this->assertSame('bKash', $bk->methodLabel());
        $this->assertSame(['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'bank' => 'Bank'], FeePayment::METHODS);
    }

    // ---------------------------------------------------------------- HTTP: all 5 methods

    public function test_single_collect_over_http_for_all_five_methods_flashes_print_prompt(): void
    {
        foreach (['cash', 'bkash', 'nagad', 'rocket', 'bank'] as $i => $m) {
            $inv = $this->invoice("Item $m", 300);
            $res = $this->actingAs($this->acc)->post(route('fees.collect', $inv), [
                'amount' => 300, 'method' => $m, 'received_account' => "ACC-$m",
                'transaction_ref' => "TRX-$m", 'payer_phone' => '0171111111' . $i,
            ]);
            $res->assertSessionHas('status')->assertSessionHas('receipt');
            $this->assertDatabaseHas('fee_payments', [
                'fee_invoice_id' => $inv->id, 'method' => $m, 'received_account' => "ACC-$m",
                'transaction_ref' => "TRX-$m", 'payer_phone' => '0171111111' . $i, 'received_by' => $this->acc->id,
            ]);
            $pr = session('prompt_print_receipt');
            $p = FeePayment::where('fee_invoice_id', $inv->id)->firstOrFail();
            $this->assertIsArray($pr);
            $this->assertSame($p->id, $pr['payment_id']);
            $this->assertSame($p->batch_no ?? $p->receipt_no, $pr['receipt_no']);
            $this->assertEquals(300.0, $pr['amount']);
            $this->assertSame(FeePayment::METHODS[$m], $pr['method']);
            $this->assertSame("ACC-$m", $pr['received_account']);
            $this->assertStringContainsString('autoprint=1', $pr['print_url']);
            $this->assertStringContainsString('/receipts/' . $p->id, $pr['print_url']);
        }
    }

    public function test_invalid_method_is_rejected(): void
    {
        $inv = $this->invoice('Bad', 100);
        $this->actingAs($this->acc)->post(route('fees.collect', $inv), ['amount' => 100, 'method' => 'paypal'])
            ->assertSessionHasErrors('method');
        $this->assertSame(0, FeePayment::count());
    }

    public function test_batch_collect_stores_channel_and_print_now_redirects_to_autoprint(): void
    {
        $a = $this->invoice('Monthly Tuition - Dec 2026', 800);
        $b = $this->invoice('Coaching Fee - Dec 2026', 500);
        $payload = [
            'selected' => [$a->id, $b->id], 'amounts' => [$a->id => 800, $b->id => 500],
            'method' => 'bkash', 'received_account' => 'bKash Merchant: 01711002233',
            'transaction_ref' => 'BKS9845120X', 'payer_phone' => '01712345678',
        ];
        $res = $this->actingAs($this->acc)->post(route('fees.collect_batch'), $payload);
        $pr = session('prompt_print_receipt');
        $this->assertEquals(1300.0, $pr['amount']);
        $this->assertSame('bKash', $pr['method']);
        $this->assertSame('bKash Merchant: 01711002233', $pr['received_account']);
        $this->assertStringContainsString('autoprint=1', $pr['print_url']);
        $this->assertSame(2, FeePayment::where('transaction_ref', 'BKS9845120X')->where('method', 'bkash')->count());
        $first = FeePayment::orderBy('id')->first();
        $this->assertSame($first->batch_no ?? $first->receipt_no, $pr['receipt_no']);

        // print_now -> direct to autoprint receipt page
        $c = $this->invoice('Annual Exam Fee', 400);
        $res = $this->actingAs($this->acc)->post(route('fees.collect_batch'), [
            'selected' => [$c->id], 'amounts' => [$c->id => 400], 'method' => 'nagad', 'print_now' => 1,
        ]);
        $p = FeePayment::where('fee_invoice_id', $c->id)->firstOrFail();
        $res->assertRedirect(route('fees.receipt', ['payment' => $p->id, 'autoprint' => 1]));
    }

    public function test_single_collect_print_now_redirects_to_autoprint(): void
    {
        $inv = $this->invoice('Tuition', 500);
        $res = $this->actingAs($this->acc)->post(route('fees.collect', $inv), ['amount' => 500, 'method' => 'rocket', 'print_now' => 1]);
        $p = FeePayment::where('fee_invoice_id', $inv->id)->firstOrFail();
        $res->assertRedirect(route('fees.receipt', ['payment' => $p->id, 'autoprint' => 1]));
    }

    // ---------------------------------------------------------------- UI: prompt modal + form fields

    public function test_profile_shows_method_inputs_and_auto_print_prompt_after_payment(): void
    {
        $inv = $this->invoice('Monthly Tuition - Dec 2026', 800);
        $page = route('scan.show', $this->student->uid);

        $this->actingAs($this->acc)->get($page)->assertOk()
            ->assertSee('Take payment')
            ->assertSee('name="method"', false)
            ->assertSee('name="received_account"', false)
            ->assertSee('name="transaction_ref"', false)
            ->assertSee('name="payer_phone"', false)
            ->assertSee('bKash')->assertSee('Nagad')->assertSee('Rocket')
            ->assertDontSee('autoPrintPromptModal', false);

        $this->actingAs($this->acc)->from($page)->followingRedirects()->post(route('fees.collect_batch'), [
            'selected' => [$inv->id], 'amounts' => [$inv->id => 800],
            'method' => 'bkash', 'received_account' => 'bKash Merchant: 01711002233', 'transaction_ref' => 'BKS9845120X',
        ])->assertOk()
            ->assertSee('autoPrintPromptModal', false)
            ->assertSee('Print Guardian Receipt?')
            ->assertSee('confirmPrintReceiptBtn', false)
            ->assertSee('autoprint=1', false)
            ->assertSee('bKash Merchant: 01711002233');
    }

    // ---------------------------------------------------------------- 80mm thermal receipt

    public function test_thermal_receipt_shows_a_to_z_details_and_autoprints(): void
    {
        $a = $this->invoice('Monthly Tuition - Dec 2026', 800);
        $b = $this->invoice('Coaching Fee - Dec 2026', 500);
        $c = $this->invoice('Annual Exam Fee', 400);
        $payments = $this->fees->collectBatch(
            [['invoice_id' => $a->id, 'amount' => 800], ['invoice_id' => $b->id, 'amount' => 300]],
            $this->acc->id, null, 'bkash', 'bKash Merchant: 01711002233', 'TRX9845120X', '01712345678'
        );
        $p = $payments[0];

        $res = $this->actingAs($this->acc)->get(route('fees.receipt', ['payment' => $p->id, 'autoprint' => 1]));
        $res->assertOk()
            ->assertSee('MD. TANVIR AHMED')
            ->assertSee('মোঃ তানভীর আহমেদ')
            ->assertSee($this->student->uid)
            ->assertSee('Class 8')
            ->assertSee('Md. Rafiqul Islam')
            ->assertSee('Mst. Nasrin Akter')
            ->assertSee('01712345678')
            ->assertSee('bKash')
            ->assertSee('bKash Merchant: 01711002233')
            ->assertSee('TRX9845120X')
            ->assertSee('Md. Kamal Hossain')
            ->assertSee('kamal@x.test')
            ->assertSee('Monthly Tuition - Dec 2026')
            ->assertSee('Coaching Fee - Dec 2026')
            ->assertSee('1,100.00')     // total paid now
            ->assertSee('200.00')       // coaching left
            ->assertSee('600.00')       // overall due: 200 + 400
            ->assertSee($p->batch_no ?? $p->receipt_no)
            ->assertSee('80mm', false)
            ->assertSee('window.print()', false);

        $html = $res->getContent();
        $this->assertMatchesRegularExpression('/@page\s*\{\s*size:\s*80mm\s+auto/', $html);
        $this->assertMatchesRegularExpression('/\b(0?[1-9]|1[0-2]):[0-5]\d\s?(AM|PM)\b/', $html);
        $this->assertMatchesRegularExpression('/Roll[^<]*<\/[^>]+>\s*(<[^>]+>\s*)*5\b|Roll[^0-9]{0,40}5\b/u', $html);
    }

    public function test_cash_receipt_shows_cash_counter_and_no_autoprint_without_flag(): void
    {
        $p = $this->fees->collect($this->invoice('Monthly Tuition - Dec 2026', 800), 800, $this->acc->id);
        $res = $this->actingAs($this->acc)->get(route('fees.receipt', $p));
        $res->assertOk()->assertSee('Cash')->assertSee('Cash Counter')->assertSee('NO DUE');
    }
}
