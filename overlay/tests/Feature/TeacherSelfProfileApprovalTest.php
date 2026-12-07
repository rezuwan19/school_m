<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\TeacherProfileUpdateRequest;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeacherSelfProfileApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $principal;
    private User $headmaster;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class] as $s) {
            $this->seed($s);
        }

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'sa@school.test',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole('super_admin');

        $this->principal = User::create([
            'name' => 'Principal Director',
            'email' => 'principal@school.test',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
        $this->principal->assignRole('principal');

        [$this->headmaster] = (new PersonRegistry())->hireTeacher(
            ['name' => 'Headmaster Sir', 'email' => 'head@school.test', 'password' => 'Secret123!'],
            ['employee_no' => '10001', 'designation' => 'Headmaster']
        );
        $this->headmaster->assignRole('head_teacher');
    }

    public function test_teacher_a_to_z_profile_and_photo_updates_remain_hidden_until_approved_by_head_principal_or_super_admin(): void
    {
        $reg = new PersonRegistry();

        [$teacherUser, $teacher] = $reg->hireTeacher(
            ['name' => 'ORIGINAL TEACHER NAME', 'email' => 'orig@ams.local', 'password' => '01755556666', 'phone' => '01755556666'],
            ['employee_no' => '10050', 'designation' => 'Assistant Teacher', 'phone' => '01755556666']
        );
        $teacherUser->assignRole('teacher');

        [$colleagueUser] = $reg->hireTeacher(
            ['name' => 'Colleague Teacher', 'email' => 'colleague@ams.local', 'password' => '01755557777'],
            ['employee_no' => '10051', 'designation' => 'Assistant Teacher']
        );
        $colleagueUser->assignRole('teacher');

        // 1. Teacher opens /my-profile and submits A-to-Z update + passport photo + NID PDF
        $this->actingAs($teacherUser)->get(route('my_profile.edit'))->assertOk();

        $validPngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $photo = UploadedFile::fake()->createWithContent('passport.png', $validPngBytes);
        $nidPdf = UploadedFile::fake()->createWithContent('my-nid.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

        $this->actingAs($teacherUser)->post(route('my_profile.submit'), [
            'name' => 'MD UPDATED RAHMAN',
            'name_bn' => 'মোঃ আপডেটেড রহমান',
            'email' => 'rahman.real@gmail.com',
            'phone' => '01788889999',
            'designation' => 'Senior Assistant Teacher',
            'joined_on' => '2022-03-01',
            'nid_no' => '1992123456789',
            'birth_certificate_no' => '19929998887776665',
            'date_of_birth' => '1992-05-15',
            'gender' => 'male',
            'religion' => 'Islam',
            'blood_group' => 'O+',
            'marital_status' => 'married',
            'qualification' => 'M.Sc. in Physics, B.Ed.',
            'father_name' => 'Late Abdur Rahman',
            'mother_name' => 'Fatema Begum',
            'present_address' => [
                'division' => 'Barishal',
                'district' => 'Barguna',
                'upazila' => 'Amtali',
                'post_office' => 'Amtali Sadar',
                'village' => 'Ward 4',
                'postal_code' => '8710',
                'full_address' => 'College Road, Amtali',
            ],
            'permanent_same_as_present' => '1',
            'emergency_contact_name' => 'Salma Rahman',
            'emergency_contact_relation' => 'Spouse',
            'emergency_contact_mobile' => '01811223344',
            'teacher_note' => 'Added my photo, NID, qualification and address',
            'documents' => [
                'teacher_photo' => $photo,
                'nid' => $nidPdf,
            ],
        ])->assertRedirect(route('my_profile.edit'))->assertSessionHasNoErrors();

        $req = TeacherProfileUpdateRequest::where('teacher_id', $teacher->id)->where('status', 'pending')->firstOrFail();

        // 2. BEFORE APPROVAL: Live profile, Staff Directory, and ID Card MUST STILL SHOW OLD DATA & NO PHOTO!
        $teacher->refresh();
        $this->assertSame('ORIGINAL TEACHER NAME', $teacher->user->name);
        $this->assertSame('orig@ams.local', $teacher->user->email);
        $this->assertSame('01755556666', $teacher->phone);
        $this->assertNull($teacher->qualification);
        $this->assertNull($teacher->photo_path);
        $this->assertSame(0, $teacher->documents()->count());

        $staffListBefore = $this->actingAs($this->principal)->get(route('teachers.index'))->assertOk()->getContent();
        $this->assertStringContainsString('ORIGINAL TEACHER NAME', $staffListBefore);
        $this->assertStringNotContainsString('MD UPDATED RAHMAN', $staffListBefore);

        // Colleague teacher CANNOT preview staged photo or approve the request (403 Forbidden)
        $this->actingAs($colleagueUser)->get(route('my_profile.request_doc', [$req->id, 'teacher_photo']))->assertForbidden();
        $this->actingAs($colleagueUser)->post(route('my_profile.review', $req->id), ['decision' => 'approve'])->assertForbidden();

        // 3. Headmaster previews staged photo (200 OK) and sees pending request on Approvals page
        $this->actingAs($this->headmaster)->get(route('my_profile.request_doc', [$req->id, 'teacher_photo']))->assertOk();
        $this->actingAs($this->headmaster)->get(route('fees.approvals'))
            ->assertOk()
            ->assertSee('MD UPDATED RAHMAN')
            ->assertSee('M.Sc. in Physics, B.Ed.');

        // 4. Headmaster approves the request -> ALL A-to-Z fields & documents immediately go LIVE!
        $this->actingAs($this->headmaster)->post(route('my_profile.review', $req->id), [
            'decision' => 'approve',
            'review_remarks' => 'Verified and approved by Headmaster',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $req->refresh();
        $this->assertSame('approved', $req->status);
        $this->assertSame($this->headmaster->id, $req->reviewed_by);

        $teacher->refresh();
        $this->assertSame('MD UPDATED RAHMAN', $teacher->user->name);
        $this->assertSame('rahman.real@gmail.com', $teacher->user->email);
        $this->assertSame('01788889999', $teacher->phone);
        $this->assertSame('মোঃ আপডেটেড রহমান', $teacher->name_bn);
        $this->assertSame('1992123456789', $teacher->nid_no);
        $this->assertSame('O+', $teacher->blood_group);
        $this->assertSame('M.Sc. in Physics, B.Ed.', $teacher->qualification);
        $this->assertSame('Amtali', $teacher->present_address['upazila']);
        $this->assertTrue($teacher->permanent_same_as_present);
        $this->assertSame('Amtali', $teacher->permanent_address['upazila']);
        $this->assertSame('Salma Rahman', $teacher->emergency_contact_name);
        $this->assertNotNull($teacher->photo_path);
        $this->assertSame(2, $teacher->documents()->count());

        // Staff Directory now visibly shows the newly approved name!
        $staffListAfter = $this->actingAs($this->principal)->get(route('teachers.index'))->assertOk()->getContent();
        $this->assertStringContainsString('MD UPDATED RAHMAN', $staffListAfter);

        // 5. Teacher editing via /account/profile also queues for approval instead of mutating live user directly
        $this->actingAs($teacherUser->fresh())->post(route('account.profile'), [
            'name' => 'UNAPPROVED QUICK EDIT',
            'email' => 'rahman.real@gmail.com',
            'phone' => '01788889999',
        ])->assertRedirect(route('my_profile.edit'));

        $this->assertSame('MD UPDATED RAHMAN', $teacherUser->fresh()->name);

        // Principal rejects that unapproved edit -> name stays 'MD UPDATED RAHMAN'
        $req2 = TeacherProfileUpdateRequest::where('teacher_id', $teacher->id)->where('status', 'pending')->firstOrFail();
        $this->actingAs($this->principal)->post(route('my_profile.review', $req2->id), [
            'decision' => 'reject',
            'review_remarks' => 'Keep official certificate spelling',
        ])->assertRedirect();

        $this->assertSame('rejected', $req2->fresh()->status);
        $this->assertSame('MD UPDATED RAHMAN', $teacherUser->fresh()->name);
    }
}
