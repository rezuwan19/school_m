<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\TeacherDocument;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeacherEnhancementTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class] as $s) {
            $this->seed($s);
        }
        $this->principal = $this->makeStaff('principal', 'pr-teacher@test.local');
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

    public function test_teacher_create_edit_nid_encryption_address_emergency_and_private_documents(): void
    {
        $photo = UploadedFile::fake()->image('teacher.jpg', 300, 350);
        $nidDocFile = UploadedFile::fake()->create('nid.pdf', 150, 'application/pdf');

        $this->actingAs($this->principal)->post(route('teachers.store'), [
            'name' => 'Mahmudul Hasan',
            'name_bn' => 'মাহমুদুল হাসান',
            'email' => 'mahmudul@school.test',
            'password' => 'SecretPass123!',
            'employee_no' => 'EMP-901',
            'designation' => 'Senior Teacher',
            'phone' => '01711223344',
            'joined_on' => '2026-01-05',
            'nid_no' => '19881234567890123',
            'birth_certificate_no' => '19885556667778889',
            'date_of_birth' => '1988-03-14',
            'gender' => 'male',
            'religion' => 'Islam',
            'blood_group' => 'A+',
            'father_name' => 'Abdur Rahim',
            'mother_name' => 'Amina Khatun',
            'marital_status' => 'married',
            'qualification' => 'M.Sc. in Mathematics',
            'present_address' => [
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'upazila' => 'Mirpur',
                'post_office' => 'Mirpur-10',
                'village' => 'Block C',
                'postal_code' => '1216',
                'full_address' => 'House 22, Block C, Mirpur-10',
            ],
            'permanent_same_as_present' => '1',
            'emergency_contact_name' => 'Nusrat Hasan',
            'emergency_contact_relation' => 'Spouse',
            'emergency_contact_mobile' => '01811223344',
            'emergency_contact_alt_mobile' => '01911223344',
            'documents' => [
                'teacher_photo' => $photo,
                'nid' => $nidDocFile,
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $teacher = Teacher::where('employee_no', 'EMP-901')->firstOrFail();
        $this->assertSame('19881234567890123', $teacher->nid_no);
        $this->assertSame('19885556667778889', $teacher->birth_certificate_no);
        $this->assertTrue($teacher->permanent_same_as_present);
        $this->assertSame('Mirpur', $teacher->permanent_address['upazila']);
        $this->assertSame('Nusrat Hasan', $teacher->emergency_contact_name);
        $this->assertNotNull($teacher->photo_path);

        // Verify NID is encrypted at rest in raw DB
        $rawNid = DB::table('teachers')->where('id', $teacher->id)->value('nid_no');
        $this->assertNotSame('19881234567890123', $rawNid);

        // Edit teacher & replace NID
        $this->actingAs($this->principal)->put(route('teachers.update', $teacher->uid), [
            'name' => 'Mahmudul Hasan Updated',
            'email' => 'mahmudul@school.test',
            'employee_no' => 'EMP-901',
            'designation' => 'Assistant Headmaster',
            'nid_no' => '19881234567890123',
            'emergency_contact_name' => 'Karim Hasan',
            'documents' => [
                'nid' => UploadedFile::fake()->create('nid_v2.pdf', 120, 'application/pdf'),
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $teacher->refresh();
        $this->assertSame('Mahmudul Hasan Updated', $teacher->user->name);
        $this->assertSame('Karim Hasan', $teacher->emergency_contact_name);

        // Photo shows on attendance kiosk scan for attendance_scanner, while private NID doc returns 403
        $photoDoc = TeacherDocument::where('teacher_id', $teacher->id)->where('doc_type', 'teacher_photo')->firstOrFail();
        $nidDoc = TeacherDocument::where('teacher_id', $teacher->id)->where('doc_type', 'nid')->firstOrFail();
        $scanner = $this->makeStaff('attendance_scanner', 'scanner-t@test.local');

        $this->actingAs($scanner)->post(route('attendance.scan'), ['uid' => $teacher->uid])->assertRedirect(route('attendance.kiosk'));
        $this->assertNotNull(session('scan')['photo_url']);

        $this->actingAs($scanner)->get(route('teachers.documents.show', [$teacher->uid, $photoDoc->id]))->assertOk();
        $this->actingAs($scanner)->get(route('teachers.documents.show', [$teacher->uid, $nidDoc->id]))->assertForbidden();

        // Teacher ID card loads cleanly with photo
        $this->actingAs($this->principal)->get(route('teachers.idcard', $teacher->uid))
            ->assertOk()
            ->assertSee('Mahmudul Hasan Updated');
    }

    public function test_teacher_photo_and_document_uploads_enforce_size_and_format_limits(): void
    {
        Storage::fake('local');
        $reg = new PersonRegistry();
        [, $teacher] = $reg->hireTeacher(
            ['name' => 'Limit Test Teacher', 'email' => 'limit-teacher@test.local', 'password' => 'secret123'],
            ['employee_no' => 'T-901']
        );

        // Unsupported image format rejected for teacher_photo
        $this->actingAs($this->principal)->post(route('teachers.documents.store', $teacher->uid), [
            'doc_type' => 'teacher_photo',
            'file' => UploadedFile::fake()->create('avatar.webp', 100, 'image/webp'),
        ])->assertSessionHasErrors('file');

        // Oversized (> 5 MB / 5120 KB) image rejected
        $this->actingAs($this->principal)->post(route('teachers.documents.store', $teacher->uid), [
            'doc_type' => 'teacher_photo',
            'file' => UploadedFile::fake()->image('huge.png', 100, 100)->size(5121),
        ])->assertSessionHasErrors('file');

        // Valid JPEG within 5 MB accepted
        $this->actingAs($this->principal)->post(route('teachers.documents.store', $teacher->uid), [
            'doc_type' => 'teacher_photo',
            'file' => UploadedFile::fake()->image('valid.jpg', 200, 200)->size(1024),
        ])->assertSessionHasNoErrors()->assertRedirect();
    }
}
