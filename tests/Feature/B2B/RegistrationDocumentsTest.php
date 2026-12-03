<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use App\Notifications\B2BRegistrationOtpNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RegistrationDocumentsTest extends TestCase
{
    use DatabaseTransactions;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aCb0AAAAASUVORK5CYII=';
    private const PDF = "%PDF-1.4\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Notification::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public static function businesses(): array
    {
        return [['travel_agency'], ['corporate']];
    }

    #[DataProvider('businesses')]
    public function test_registration_documents_are_private_and_admin_can_view_and_download(string $business): void
    {
        $body = $this->registration($business);
        $id = $this->submit($body)->assertCreated()->assertJsonPath('status', 'pending_admin_approval')->assertJsonPath('documents_saved', $business === 'travel_agency' ? 5 : 4)->json('company_id');
        $this->assertTrue(Str::isUuid($id));
        $owner = User::where('email', strtolower($body['contact_email']))->firstOrFail();
        Notification::assertNothingSent();

        $this->actingAsAdmin();
        $page = $this->get(route('admin.companies.show', $id))->assertOk()->assertSee('Registration Documents');
        $documents = DB::table('rt_company_documents as d')->join('rt_files as f', 'f.id', '=', 'd.file_id')
            ->where('d.company_id', $id)->get(['d.id', 'd.document_type', 'f.path', 'f.original_name', 'f.visibility']);
        $this->assertCount($business === 'travel_agency' ? 5 : 4, $documents);
        $labels = [
            'company_logo' => 'Company Logo', 'contact_id' => 'ID Document',
            'commercial_registration' => 'Commercial Registration', 'tourism_license' => 'Tourism Licence',
            'tax_certificate' => 'Tax Certificate',
        ];

        foreach ($documents as $document) {
            $page->assertSee($labels[$document->document_type])->assertSee($document->original_name)->assertDontSee($document->path);
            $this->assertSame('private', $document->visibility);
            $url = route('admin.companies.documents.show', [$id, $document->id]);
            $contents = $document->document_type === 'company_logo' ? base64_decode(self::PNG) : self::PDF;
            $view = $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('inline;', $view->headers->get('Content-Disposition'));
            $this->assertSame($contents, $view->streamedContent());
            $download = $this->get($url . '?download=1')->assertOk();
            $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
            $this->assertSame($contents, $download->streamedContent());
        }

        $this->patch(route('admin.companies.approve', $id))->assertRedirect();
        $notification = Notification::sent($owner, B2BRegistrationOtpNotification::class)->first();
        $this->assertNotNull($notification);
        preg_match('/\*\*([0-9]{6})\*\*/', implode(' ', $notification->toMail($owner)->introLines), $matches);
        $this->postJson('/api/v1/b2b/auth/verify-otp', [
            'company_id' => $id,
            'email' => $owner->email,
            'otp' => $matches[1],
        ])->assertOk();
        $this->assertTrue($owner->fresh()->hasVerifiedEmail());
    }

    public function test_legacy_empty_missing_unknown_and_cross_company_documents(): void
    {
        $company = $this->legacyCompany();
        $empty = $this->legacyCompany();
        $available = $this->legacyDocument($company, 'contact_id', 'legacy-id.pdf', true);
        $unknown = $this->legacyDocument($company, 'old_custom_type', 'unclassified.pdf', true);
        $missing = $this->legacyDocument($company, 'tax_certificate', 'missing.pdf', false);
        $url = route('admin.companies.documents.show', [$company, $available]);

        $this->get($url)->assertRedirect();
        $this->actingAsAdmin(false);
        $this->get($url)->assertForbidden();
        $this->actingAsAdmin();

        $this->get(route('admin.companies.show', $empty))->assertOk()->assertSee('No documents uploaded');
        $this->get(route('admin.companies.show', $company))->assertOk()
            ->assertSee('ID Document')->assertSee('legacy-id.pdf')
            ->assertSee('Registration Document')->assertSee('unclassified.pdf')
            ->assertSee('File unavailable')->assertSee('missing.pdf');
        $this->get($url)->assertOk();
        $this->get(route('admin.companies.documents.show', [$company, $unknown]))->assertOk();
        $this->get(route('admin.companies.documents.show', [$company, $missing]))->assertNotFound();
        $this->get(route('admin.companies.documents.show', [$empty, $available]))->assertNotFound();
    }

    public function test_invalid_upload_rejected_and_partial_write_rolls_back_before_retry(): void
    {
        $invalid = $this->registration();
        $temp = tmpfile();
        fwrite($temp, '<html>invalid</html>');
        $invalid['contact_id_document'] = new UploadedFile(stream_get_meta_data($temp)['uri'], 'fake.pdf', 'application/pdf', null, true);
        $this->submit($invalid)->assertUnprocessable()->assertJsonValidationErrors('contact_id_document');
        $this->assertDatabaseMissing('rt_companies', ['registration_no' => $invalid['registration_no']]);

        $body = $this->registration();
        $disk = Storage::disk('local');
        $failingDisk = Mockery::mock($disk);
        $failingDisk->shouldReceive('putFileAs')->twice()->andReturnUsing(
            function ($directory, $file, $name, $options) use ($disk) {
                $saved = $disk->putFileAs($directory, $file, $name, $options);
                return $file->getClientOriginalName() === 'id.pdf' ? false : $saved;
            }
        );
        Storage::set('local', $failingDisk);
        $this->submit($body)->assertUnprocessable()->assertJsonValidationErrors('contact_id_document');
        $this->assertDatabaseMissing('rt_companies', ['registration_no' => $body['registration_no']]);
        $this->assertDatabaseMissing('users', ['email' => $body['contact_email']]);
        $this->assertSame([], $disk->allFiles());

        Storage::set('local', $disk);
        $id = $this->submit($body)->assertCreated()->json('company_id');
        $this->submit($body)->assertUnprocessable();
        $this->assertSame(1, DB::table('rt_companies')->where('registration_no', $body['registration_no'])->count());
        $this->assertSame(4, DB::table('rt_company_documents')->where('company_id', $id)->count());
    }

    public function test_multipart_requires_attachments_and_json_clients_can_still_register(): void
    {
        $body = array_filter($this->registration('travel_agency'), fn ($value) => !$value instanceof UploadedFile);
        $this->submit($body)->assertUnprocessable()->assertJsonValidationErrors([
            'company_logo', 'contact_id_document', 'commercial_registration', 'tourism_license', 'tax_certificate',
        ]);
        $id = $this->postJson('/api/v1/b2b/auth/register', $body)->assertCreated()->json('company_id');
        $this->assertDatabaseMissing('rt_company_documents', ['company_id' => $id]);
    }

    public function test_document_size_limits_and_corporate_licence_rule(): void
    {
        $body = $this->registration();
        $body['contact_id_document'] = UploadedFile::fake()->create('oversized.pdf', 5121, 'application/pdf');
        $body['tourism_license'] = UploadedFile::fake()->createWithContent('licence.pdf', self::PDF);
        $this->submit($body)->assertUnprocessable()->assertJsonValidationErrors(['contact_id_document', 'tourism_license']);
        $this->assertDatabaseMissing('rt_companies', ['registration_no' => $body['registration_no']]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_can_upload_missing_documents_without_replacing_available_legacy_files(): void
    {
        $company = $this->legacyCompany();
        $available = $this->legacyDocument($company, 'commercial_registration', 'legacy-registration.pdf', true);
        $url = route('admin.companies.documents.store', $company);
        $files = ['contact_id_document' => UploadedFile::fake()->createWithContent('recovered-id.pdf', self::PDF)];

        $this->actingAsAdmin(false);
        $this->post($url, $files)->assertForbidden();
        $this->actingAsAdmin();
        $this->get(route('admin.companies.edit', $company))->assertOk()
            ->assertSee('name="contact_id_document"', false)
            ->assertDontSee('name="commercial_registration"', false);
        $this->post($url, $files)->assertRedirect(route('admin.companies.show', $company));
        $this->post($url, $files)->assertSessionHasErrors('contact_id_document');

        $this->assertSame(2, DB::table('rt_company_documents')->where('company_id', $company)->count());
        $this->get(route('admin.companies.documents.show', [$company, $available]))->assertOk();
        $this->get(route('admin.companies.show', $company))->assertOk()
            ->assertSee('legacy-registration.pdf')->assertSee('recovered-id.pdf');
    }

    public function test_attachment_client_cannot_silently_register_without_files(): void
    {
        $body = array_filter($this->registration('travel_agency'), fn ($value) => !$value instanceof UploadedFile);
        $this->postJson('/api/v1/b2b/auth/register', $body + ['registration_documents_required' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_logo', 'contact_id_document', 'commercial_registration', 'tourism_license', 'tax_certificate']);
        $this->assertDatabaseMissing('rt_companies', ['registration_no' => $body['registration_no']]);
    }

    private function registration(string $business = 'corporate'): array
    {
        $body = [
            'legal_name' => 'Sample Travel Company', 'business_type' => $business,
            'registration_no' => (string) Str::uuid(), 'country_code' => 'EG', 'city' => 'Cairo',
            'address' => '1 Example Street', 'contact_name' => 'Sample Owner',
            'contact_email' => strtolower(Str::random(10)) . '@example.test', 'contact_phone' => '+201000000000',
            'contact_nationality' => 'Egypt', 'contact_id_number' => '12345',
            'password' => 'Example-Password4', 'password_confirmation' => 'Example-Password4',
            'company_logo' => UploadedFile::fake()->createWithContent('sample-logo.png', base64_decode(self::PNG)),
            'contact_id_document' => UploadedFile::fake()->createWithContent('id.pdf', self::PDF),
            'commercial_registration' => UploadedFile::fake()->createWithContent('commercial-registration-' . str_repeat('long-', 15) . '.pdf', self::PDF),
            'tax_certificate' => UploadedFile::fake()->createWithContent('tax.pdf', self::PDF),
        ];
        if ($business === 'travel_agency') {
            $body['tourism_license'] = UploadedFile::fake()->createWithContent('licence.pdf', self::PDF);
        }

        return $body;
    }

    private function submit(array $body)
    {
        return $this->post('/api/v1/b2b/auth/register', $body, [
            'Accept' => 'application/json', 'Content-Type' => 'multipart/form-data',
        ]);
    }

    private function actingAsAdmin(bool $allowed = true): void
    {
        $admin = User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        if ($allowed) {
            DB::table('rt_user_roles')->insert([
                'user_id' => $admin->id,
                'role_id' => DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id'),
            ]);
        }
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin);
    }

    private function legacyCompany(): string
    {
        $id = (string) Str::uuid();
        DB::table('rt_companies')->insert(['id' => $id, 'legal_name' => 'Old Company', 'status' => 'pending']);
        return $id;
    }

    private function legacyDocument(string $company, string $type, string $name, bool $exists): string
    {
        $file = (string) Str::uuid();
        $path = "companies/{$company}/documents/{$file}.pdf";
        if ($exists) {
            Storage::disk('local')->put($path, self::PDF);
        }
        DB::table('rt_files')->insert([
            'id' => $file, 'company_id' => $company, 'disk' => 'local', 'path' => $path,
            'original_name' => $name, 'mime_type' => 'application/pdf', 'byte_size' => strlen(self::PDF),
        ]);
        return DB::table('rt_company_documents')->insertGetId([
            'company_id' => $company, 'file_id' => $file, 'document_type' => $type,
        ]);
    }
}
