<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentFieldConfigLog;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\BdSecondarySubjectsSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentRegistrationEnhancementTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year2026;
    private AcademicYear $year2027;
    private Section $section;
    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        foreach ([
            RolesSeeder::class,
            PermissionsSeeder::class,
            CoreAccessSeeder::class,
            BdClassesSeeder::class,
            StudyGroupsSeeder::class,
            BdSecondarySubjectsSeeder::class,
            GradingSeeder::class,
        ] as $seeder) {
            $this->seed($seeder);
        }

        $this->year2026 = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $this->year2027 = AcademicYear::create([
            'name' => '2027',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-12-31',
            'is_current' => false,
        ]);

        $classId = SchoolClass::where('name', 'Class 8')->value('id');
        $this->section = Section::firstOrCreate(['school_class_id' => $classId, 'name' => 'A']);
        $this->principal = $this->makeStaff('principal', 'principal@test.local');
    }

    private function makeStaff(string $role, string $email): User
    {
        $u = User::create([
            'name' => ucfirst($role),
            'email' => $email,
            'password' => 'secret123',
            'is_active' => true,
        ]);
        $u->assignRole($role);

        return $u;
    }

    /**
     * Scenarios 1, 2 & 3: Guardian = Father, Guardian = Mother, and Guardian = Others
     */
    public function test_guardian_father_mother_and_others_auto_population_and_storage(): void
    {
        // Scenario 1: Guardian = Father -> auto-populates Father's info without duplicate entry
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Tanvir Ahmed',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 11,
            'father_name' => 'Kamal Ahmed',
            'father_nid' => '1980123456789',
            'father_dob' => '1980-05-12',
            'father_mobile' => '01711000111',
            'father_occupation' => 'Engineer',
            'mother_name' => 'Salma Begum',
            'mother_mobile' => '01811000222',
            'guardian_type' => 'father',
        ])->assertRedirect();

        $sFather = Student::where('name', 'Tanvir Ahmed')->firstOrFail();
        $this->assertSame('father', $sFather->guardian_type);
        $this->assertSame('Kamal Ahmed', $sFather->guardian_name);
        $this->assertSame('Father', $sFather->guardian_relation);
        $this->assertSame('1980123456789', $sFather->guardian_nid);
        $this->assertSame('1980-05-12', $sFather->guardian_dob?->toDateString());
        $this->assertSame('01711000111', $sFather->guardian_phone);
        $this->assertSame('Engineer', $sFather->guardian_occupation);

        // Scenario 2: Guardian = Mother -> auto-populates Mother's info
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Nusrat Jahan',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 12,
            'father_name' => 'Rafiq Islam',
            'mother_name' => 'Roksana Parvin',
            'mother_nid' => '1985987654321',
            'mother_dob' => '1985-08-20',
            'mother_mobile' => '01911000333',
            'mother_occupation' => 'Doctor',
            'guardian_type' => 'mother',
        ])->assertRedirect();

        $sMother = Student::where('name', 'Nusrat Jahan')->firstOrFail();
        $this->assertSame('mother', $sMother->guardian_type);
        $this->assertSame('Roksana Parvin', $sMother->guardian_name);
        $this->assertSame('Mother', $sMother->guardian_relation);
        $this->assertSame('1985987654321', $sMother->guardian_nid);
        $this->assertSame('01911000333', $sMother->guardian_phone);
        $this->assertSame('Doctor', $sMother->guardian_occupation);

        // Scenario 3: Guardian = Others -> stores Other Guardian details + custom relationship + Guardian NID scans
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Arif Hossain',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 13,
            'guardian_type' => 'others',
            'guardian_name' => 'Mahbub Alam',
            'guardian_relation' => 'Other',
            'guardian_relation_custom' => 'Maternal Cousin',
            'guardian_nid' => '1978111222333',
            'guardian_dob' => '1978-02-10',
            'guardian_phone' => '01611000444',
            'guardian_occupation' => 'Banker',
            'guardian_address' => 'Uttara, Dhaka',
            'documents' => [
                'guardian_nid' => UploadedFile::fake()->create('guardian_nid.pdf', 120, 'application/pdf'),
            ],
        ])->assertRedirect();

        $sOther = Student::where('name', 'Arif Hossain')->firstOrFail();
        $this->assertSame('others', $sOther->guardian_type);
        $this->assertSame('Mahbub Alam', $sOther->guardian_name);
        $this->assertSame('Other', $sOther->guardian_relation);
        $this->assertSame('Maternal Cousin', $sOther->guardian_relation_custom);
        $this->assertSame('1978111222333', $sOther->guardian_nid);
        $this->assertSame('01611000444', $sOther->guardian_phone);
        $this->assertCount(1, $sOther->documents);
    }

    /**
     * Scenarios 4 & 5: Religion strictly allows only Islam and Hindu, saves, displays, and filters
     */
    public function test_religion_strictly_islam_and_hindu_saves_displays_and_filters(): void
    {
        // Reject any other religion option
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Invalid Religion Student',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 21,
            'religion' => 'Other',
        ])->assertSessionHasErrors('religion');

        // Scenario 4: Religion = Islam
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Farhan Islam',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 22,
            'religion' => 'Islam',
        ])->assertRedirect();

        // Scenario 5: Religion = Hindu
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Ayan Roy',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 23,
            'religion' => 'Hindu',
        ])->assertRedirect();

        // Verify form HTML contains Islam and Hindu options only for religion
        $formHtml = $this->actingAs($this->principal)->get(route('students.create'))->assertOk()->getContent();
        $this->assertStringContainsString('<option value="Islam"', $formHtml);
        $this->assertStringContainsString('<option value="Hindu"', $formHtml);

        // Filter by Islam
        $this->actingAs($this->principal)
            ->get(route('students.index', ['religion' => 'Islam']))
            ->assertOk()
            ->assertSee('Farhan Islam')
            ->assertDontSee('Ayan Roy');

        // Filter by Hindu
        $this->actingAs($this->principal)
            ->get(route('students.index', ['religion' => 'Hindu']))
            ->assertOk()
            ->assertSee('Ayan Roy')
            ->assertDontSee('Farhan Islam');
    }

    /**
     * Scenarios 6, 7, 8 & 9: Academic-Year Dynamic Field Configuration (Mandatory, Optional, Disabled, Year Isolation, Copy & History, Editable)
     */
    public function test_academic_year_dynamic_field_configuration_rules_isolation_and_copy(): void
    {
        // Configure 2026: birth_certificate_no = Enabled + Mandatory + Read-Only after submit;
        // father_email = Enabled + Optional; previous_school = Disabled!
        $fields2026 = [
            'birth_certificate_no' => ['enabled' => '1', 'mandatory' => '1', 'editable' => '0'],
            'father_email' => ['enabled' => '1', 'editable' => '1'],
            'previous_school' => [], // Disabled!
            'religion' => ['enabled' => '1', 'editable' => '1'],
        ];

        $this->actingAs($this->principal)->post(route('students.field_config.update'), [
            'academic_year_id' => $this->year2026->id,
            'fields' => $fields2026,
        ])->assertRedirect();

        // Scenario 8: Disabled field (previous_school) does NOT appear in 2026 registration form
        $this->actingAs($this->principal)
            ->get(route('students.create', ['year_id' => $this->year2026->id]))
            ->assertOk()
            ->assertSee('name="birth_certificate_no"', false)
            ->assertDontSee('name="previous_school"', false);

        // Scenario 9: Academic Year 2027 was NOT affected — previous_school still appears in 2027 form and birth_certificate_no is optional in 2027!
        $this->actingAs($this->principal)
            ->get(route('students.create', ['year_id' => $this->year2027->id]))
            ->assertOk()
            ->assertSee('name="previous_school"', false);

        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Student 2027 Optional BCN',
            'academic_year_id' => $this->year2027->id,
            'section_id' => $this->section->id,
            'roll_no' => 31,
        ])->assertSessionHasNoErrors();

        // Scenario 6: Enabled + Mandatory field missing in 2026 -> submission blocked!
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Missing Mandatory BCN',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 32,
        ])->assertSessionHasErrors('birth_certificate_no');

        // Save as Draft bypasses mandatory non-core fields so incomplete drafts can be saved and completed later
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Draft Student',
            'academic_year_id' => $this->year2026->id,
            'save_draft' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $draft = Student::where('name', 'Draft Student')->firstOrFail();
        $this->assertSame('draft', $draft->registration_status);
        $this->assertSame('inactive', $draft->status);
        $this->assertCount(0, $draft->enrollments);

        // Complete and submit the Draft -> creates enrollment & transitions to submitted + active
        $this->actingAs($this->principal)->put(route('students.update', $draft->uid), [
            'name' => 'Draft Student Completed',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 30,
            'birth_certificate_no' => '20121112223334445',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $draft->refresh();
        $this->assertSame('submitted', $draft->registration_status);
        $this->assertSame('active', $draft->status);
        $this->assertCount(1, $draft->enrollments);

        // Scenario 7: Enabled + Optional field (father_email) missing while Mandatory field (birth_certificate_no) provided -> succeeds!
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Valid 2026 Student',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 33,
            'birth_certificate_no' => '20129998887776665',
            'religion' => 'Islam',
        ])->assertSessionHasNoErrors();

        // Read-Only after submit: attempting to overwrite birth_certificate_no on update keeps original value
        $valid2026 = Student::where('name', 'Valid 2026 Student')->firstOrFail();
        $this->actingAs($this->principal)->put(route('students.update', $valid2026->uid), [
            'name' => 'Valid 2026 Student',
            'academic_year_id' => $this->year2026->id,
            'birth_certificate_no' => '00000000000000000',
            'religion' => 'Hindu',
        ])->assertSessionHasNoErrors();
        $valid2026->refresh();
        $this->assertSame('20129998887776665', $valid2026->birth_certificate_no);
        $this->assertSame('Hindu', $valid2026->religion);

        // Copy configuration from 2026 to 2027 and verify history log
        $this->actingAs($this->principal)->post(route('students.field_config.copy'), [
            'from_year_id' => $this->year2026->id,
            'to_year_id' => $this->year2027->id,
        ])->assertRedirect();

        $this->assertTrue(StudentFieldConfigLog::where('academic_year_id', $this->year2027->id)->where('action', 'copied')->exists());
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Now 2027 Requires BCN',
            'academic_year_id' => $this->year2027->id,
            'section_id' => $this->section->id,
            'roll_no' => 34,
        ])->assertSessionHasErrors('birth_certificate_no');
    }

    /**
     * Scenarios 10 & 11: Document Upload, Preview, Replace, Remove + Blood Group Verification + Separate Registration vs Document Status
     */
    public function test_document_upload_preview_replace_remove_and_blood_group_verification(): void
    {
        $photo = UploadedFile::fake()->image('passport.jpg', 300, 360);
        $birthCert = UploadedFile::fake()->create('birth_cert.pdf', 250, 'application/pdf');
        $bloodReport = UploadedFile::fake()->create('blood_report.pdf', 180, 'application/pdf');

        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Sadia Rahman',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 41,
            'religion' => 'Islam',
            'blood_group' => 'O+',
            'blood_hospital_name' => 'Square Hospital',
            'blood_test_date' => '2026-01-15',
            'present_address' => [
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'upazila' => 'Dhanmondi',
                'post_office' => 'Jigatola',
                'village' => 'Road 9A',
                'postal_code' => '1209',
                'full_address' => 'House 14, Road 9A, Dhanmondi',
            ],
            'permanent_same_as_present' => '1',
            'emergency_contact_name' => 'Anisur Rahman',
            'emergency_contact_relation' => 'Uncle',
            'emergency_contact_mobile' => '01755667788',
            'documents' => [
                'student_photo' => $photo,
                'birth_certificate' => $birthCert,
                'blood_group_report' => $bloodReport,
            ],
        ])->assertRedirect();

        $student = Student::where('name', 'Sadia Rahman')->firstOrFail();
        $this->assertSame('O+', $student->blood_group);
        $this->assertSame('Square Hospital', $student->blood_hospital_name);
        $this->assertTrue($student->permanent_same_as_present);
        $this->assertSame('Dhanmondi', $student->permanent_address['upazila']);
        $this->assertSame('submitted', $student->registration_status);
        $this->assertNotNull($student->photo_path);

        // Stored privately on local disk, NOT in public/
        $bloodDoc = StudentDocument::where('student_id', $student->id)->where('doc_type', 'blood_group_report')->firstOrFail();
        Storage::disk('local')->assertExists($bloodDoc->file_path);
        $this->assertStringStartsWith('private/student-docs/', $bloodDoc->file_path);

        // Admin previews blood group report inline
        $this->actingAs($this->principal)
            ->get(route('students.documents.show', [$student->uid, $bloodDoc->id]))
            ->assertOk();

        // Admin verifies blood group report independently of overall registration status
        $this->actingAs($this->principal)
            ->post(route('students.documents.verify', [$student->uid, $bloodDoc->id]), [
                'verification_status' => 'approved',
                'remarks' => 'Verified against Square Hospital lab report',
            ])->assertRedirect();

        $bloodDoc->refresh();
        $student->refresh();
        $this->assertSame('approved', $bloodDoc->verification_status);
        $this->assertSame('submitted', $student->registration_status); // Still submitted until overall registration is changed!

        // Admin updates overall registration status to correction_required, then approved
        $this->actingAs($this->principal)
            ->post(route('students.verify_registration', $student->uid), [
                'registration_status' => 'correction_required',
                'remarks' => 'Please upload Father NID front & back',
            ])->assertRedirect();
        $this->assertSame('correction_required', $student->fresh()->registration_status);

        $this->actingAs($this->principal)
            ->post(route('students.verify_registration', $student->uid), [
                'registration_status' => 'approved',
                'remarks' => 'All checks passed',
            ])->assertRedirect();
        $this->assertSame('approved', $student->fresh()->registration_status);

        // Replace birth certificate document and confirm old file is deleted
        $birthDoc = StudentDocument::where('student_id', $student->id)->where('doc_type', 'birth_certificate')->firstOrFail();
        $oldBirthPath = $birthDoc->file_path;
        $this->actingAs($this->principal)->post(route('students.documents.store', $student->uid), [
            'doc_type' => 'birth_certificate',
            'file' => UploadedFile::fake()->create('birth_cert_v2.pdf', 210, 'application/pdf'),
        ])->assertRedirect();

        Storage::disk('local')->assertMissing($oldBirthPath);
        $birthDoc->refresh();
        $this->assertSame('birth_cert_v2.pdf', $birthDoc->original_name);

        // Remove birth certificate document
        $this->actingAs($this->principal)
            ->delete(route('students.documents.destroy', [$student->uid, $birthDoc->id]))
            ->assertRedirect();
        $this->assertDatabaseMissing('student_documents', ['id' => $birthDoc->id]);
    }

    /**
     * Scenarios 12, 13 & 14: Backward Compatibility, Search/Filtering/Exports, Encryption at Rest & RBAC 403 Protection
     */
    public function test_backward_compatibility_search_exports_encryption_and_unauthorized_403(): void
    {
        // Scenario 12: Legacy student created with minimal fields continues working across profile, scan & ID card
        $legacy = (new PersonRegistry())->admitStudent(
            ['name' => 'Legacy Rahim', 'guardian_phone' => '01700000000'],
            ['academic_year_id' => $this->year2026->id, 'section_id' => $this->section->id, 'roll_no' => 1]
        );
        $this->actingAs($this->principal)->get(route('students.show', $legacy->uid))->assertOk()->assertSee('Legacy Rahim');
        $this->actingAs($this->principal)->get(route('scan.show', $legacy->uid))->assertOk()->assertSee('Legacy Rahim');
        $this->actingAs($this->principal)->get(route('students.idcard', $legacy->uid))->assertOk()->assertSee('Legacy Rahim');

        // Create enhanced student with encrypted NIDs and private birth certificate
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Mehedi Hasan',
            'admission_no' => 'ADM-2026-999',
            'birth_certificate_no' => '20115556667778889',
            'religion' => 'Islam',
            'blood_group' => 'AB-',
            'father_name' => 'belal Hossain',
            'father_nid' => '9988776655443',
            'guardian_type' => 'father',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 55,
            'status' => 'active',
            'documents' => [
                'birth_certificate' => UploadedFile::fake()->create('secret_bcn.pdf', 100, 'application/pdf'),
            ],
        ])->assertRedirect();

        $mehedi = Student::where('name', 'Mehedi Hasan')->firstOrFail();

        // Encryption at rest check: raw DB value is ciphertext, Eloquent value is plaintext
        $rawNid = DB::table('students')->where('id', $mehedi->id)->value('father_nid');
        $this->assertNotSame('9988776655443', $rawNid);
        $this->assertSame('9988776655443', $mehedi->father_nid);

        // Scenario 13: Search by Admission No., Birth Certificate No., Blood Group, Class, Section, Academic Year + Exports
        $this->actingAs($this->principal)
            ->get(route('students.index', ['q' => 'ADM-2026-999']))
            ->assertOk()
            ->assertSee('Mehedi Hasan')
            ->assertDontSee('Legacy Rahim');

        $this->actingAs($this->principal)
            ->get(route('students.index', ['q' => '20115556667778889']))
            ->assertOk()
            ->assertSee('Mehedi Hasan');

        $this->actingAs($this->principal)
            ->get(route('students.index', [
                'year_id' => $this->year2026->id,
                'class_id' => $this->section->school_class_id,
                'section_id' => $this->section->id,
                'blood_group' => 'AB-',
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertSee('Mehedi Hasan')
            ->assertDontSee('Legacy Rahim');

        // CSV Export & Printable PDF view
        $csvResp = $this->actingAs($this->principal)->get(route('students.index', ['export' => 'csv', 'blood_group' => 'AB-']));
        $csvResp->assertOk();
        $this->assertStringContainsString('Mehedi Hasan', $csvResp->getContent());
        $this->assertStringContainsString('20115556667778889', $csvResp->getContent());

        $this->actingAs($this->principal)
            ->get(route('students.index', ['export' => 'print', 'blood_group' => 'AB-']))
            ->assertOk()
            ->assertSee('Mehedi Hasan');

        // Scenario 14: Unauthorized roles (accountant, teacher, attendance_scanner) get 403 on private documents & verification endpoints,
        // and sensitive NIDs/Birth Cert are hidden on scan/profile & masked in CSV!
        $bcnDoc = StudentDocument::where('student_id', $mehedi->id)->where('doc_type', 'birth_certificate')->firstOrFail();
        $accountant = $this->makeStaff('accountant', 'acc@test.local');
        $teacher = $this->makeStaff('teacher', 'tch@test.local');
        $scanner = $this->makeStaff('attendance_scanner', 'scan@test.local');

        foreach ([$accountant, $teacher, $scanner] as $unauthUser) {
            $this->actingAs($unauthUser)
                ->get(route('students.documents.show', [$mehedi->uid, $bcnDoc->id]))
                ->assertForbidden();

            $this->actingAs($unauthUser)
                ->post(route('students.documents.verify', [$mehedi->uid, $bcnDoc->id]), ['verification_status' => 'approved'])
                ->assertForbidden();

            $this->actingAs($unauthUser)
                ->post(route('students.verify_registration', $mehedi->uid), ['registration_status' => 'approved'])
                ->assertForbidden();

            $this->actingAs($unauthUser)
                ->get(route('students.field_config'))
                ->assertForbidden();
        }

        // Accountant can view student directory/CSV for fee work, but NID and Birth Certificate No. are never exposed to Accountant
        $accCsv = $this->actingAs($accountant)->get(route('students.index', ['export' => 'csv', 'q' => 'Mehedi']))->getContent();
        $this->assertStringNotContainsString('20115556667778889', $accCsv);
        $this->assertStringContainsString('Restricted', $accCsv);

        $accScan = $this->actingAs($accountant)->get(route('scan.show', $mehedi->uid))->assertOk()->getContent();
        $this->assertStringNotContainsString('9988776655443', $accScan);
        $this->assertStringNotContainsString('20115556667778889', $accScan);
        $this->assertStringNotContainsString('Contact details', $accScan);
        $this->assertStringNotContainsString('Religion:', $accScan);
        $this->assertStringContainsString('Take payment', $accScan);
    }

    public function test_role_scoped_visibility_for_scanner_accountant_and_unrelated_teacher(): void
    {
        $photo = UploadedFile::fake()->image('avatar.jpg', 200, 240);
        $this->actingAs($this->principal)->post(route('students.store'), [
            'name' => 'Rafiul Islam',
            'religion' => 'Islam',
            'blood_group' => 'B+',
            'father_name' => 'Jahangir Islam',
            'guardian_phone' => '01722334455',
            'academic_year_id' => $this->year2026->id,
            'section_id' => $this->section->id,
            'roll_no' => 77,
            'documents' => [
                'student_photo' => $photo,
            ],
        ])->assertRedirect();

        $student = Student::where('name', 'Rafiul Islam')->firstOrFail();
        $photoDoc = StudentDocument::where('student_id', $student->id)->where('doc_type', 'student_photo')->firstOrFail();

        // 1. Attendance Scanner: sees photo, name, class/year on kiosk; no fees/parents/contact
        $scanner = $this->makeStaff('attendance_scanner', 'gate@test.local');
        $this->actingAs($scanner)->post(route('attendance.scan'), ['uid' => $student->uid])
            ->assertRedirect(route('attendance.kiosk'));
        $scanBanner = session('scan');
        $this->assertTrue($scanBanner['ok']);
        $this->assertSame('Rafiul Islam', $scanBanner['name']);
        $this->assertStringContainsString('Class 8 - A', (string) $scanBanner['detail']);
        $this->assertStringContainsString('2026', (string) $scanBanner['detail']);
        $this->assertNotNull($scanBanner['photo_url']);

        $this->actingAs($scanner)->get(route('attendance.kiosk'))
            ->assertOk()
            ->assertSee('Rafiul Islam')
            ->assertSee('Class 8 - A')
            ->assertSee($photoDoc->id);

        $this->actingAs($scanner)->get(route('students.documents.show', [$student->uid, $photoDoc->id]))
            ->assertOk();

        // 2. Unrelated Teacher: sees name, class/year, and read-only Attendance ONLY; cannot edit/mark or view another teacher
        $reg = new PersonRegistry();
        [$uT1, $t1] = $reg->hireTeacher(['name' => 'Teacher One', 'email' => 't1@test.local', 'password' => 'secret123'], ['employee_no' => 'T-101']);
        $uT1->assignRole('teacher');
        [$uT2, $t2] = $reg->hireTeacher(['name' => 'Teacher Two', 'email' => 't2@test.local', 'password' => 'secret123'], ['employee_no' => 'T-102']);
        $uT2->assignRole('teacher');

        $t1View = $this->actingAs($uT1)->get(route('scan.show', $student->uid))->assertOk()->getContent();
        $this->assertStringContainsString('Rafiul Islam', $t1View);
        $this->assertStringContainsString('Class 8 - A', $t1View);
        $this->assertStringContainsString('Attendance', $t1View);
        $this->assertStringNotContainsString('Contact details', $t1View);
        $this->assertStringNotContainsString('Jahangir Islam', $t1View);
        $this->assertStringNotContainsString('Take payment', $t1View);

        // Teacher cannot view another teacher's scan/history page, only their own
        $this->actingAs($uT1)->get(route('scan.show', $t2->uid))->assertForbidden();
        $this->actingAs($uT1)->get(route('scan.show', $t1->uid))->assertOk()->assertSee('Teacher One');
    }

    public function test_student_photo_and_document_uploads_enforce_size_and_format_limits(): void
    {
        Storage::fake('local');
        $reg = new PersonRegistry();
        $student = $reg->admitStudent(
            [
                'name' => 'Limit Test Student',
                'guardian_type' => 'father',
                'father_name' => 'Father Name',
                'father_mobile' => '01711111111',
                'registration_status' => 'draft',
            ],
            [
                'academic_year_id' => $this->year2026->id,
                'section_id' => $this->section->id,
                'roll_no' => 99,
            ]
        );

        // Unsupported image format (GIF / WEBP) rejected for student_photo
        $this->actingAs($this->principal)->post(route('students.documents.store', $student->uid), [
            'doc_type' => 'student_photo',
            'file' => UploadedFile::fake()->create('avatar.gif', 100, 'image/gif'),
        ])->assertSessionHasErrors('file');

        // PDF rejected for student_photo (only JPG/JPEG/PNG allowed)
        $this->actingAs($this->principal)->post(route('students.documents.store', $student->uid), [
            'doc_type' => 'student_photo',
            'file' => UploadedFile::fake()->create('photo.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('file');

        // Oversized (> 5 MB / 5120 KB) image rejected
        $this->actingAs($this->principal)->post(route('students.documents.store', $student->uid), [
            'doc_type' => 'student_photo',
            'file' => UploadedFile::fake()->image('huge.jpg', 100, 100)->size(5121),
        ])->assertSessionHasErrors('file');

        // Valid PNG within 5 MB accepted
        $this->actingAs($this->principal)->post(route('students.documents.store', $student->uid), [
            'doc_type' => 'student_photo',
            'file' => UploadedFile::fake()->image('valid.png', 200, 200)->size(1024),
        ])->assertSessionHasNoErrors()->assertRedirect();
    }
}
