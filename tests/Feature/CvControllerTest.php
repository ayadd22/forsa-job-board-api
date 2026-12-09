<?php

namespace Tests\Feature;

use App\Contracts\FileScannerInterface;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeFileScanner;
use Tests\TestCase;

class CvControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $candidate;
    private User $employer;
    private Job $job;
    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(
            FileScannerInterface::class,
            new FakeFileScanner()
        );

        Storage::fake('private');

        $candidateRole = Role::create([
            'name' => 'Candidate',
            'slug' => 'candidate',
        ]);

        $employerRole = Role::create([
            'name' => 'Employer',
            'slug' => 'employer',
        ]);

        $this->candidate = User::factory()->create();
        $this->candidate->roles()->attach($candidateRole);

        $this->employer = User::factory()->create();
        $this->employer->roles()->attach($employerRole);

        $company = Company::create([
            'name' => 'Test Company',
            'slug' => 'test-company',
            'verification_status' => 'verified',
        ]);

        $company->users()->attach($this->employer->id, [
            'role' => 'owner',
        ]);

        $this->job = Job::create([
            'company_id' => $company->id,
            'created_by' => $this->employer->id,
            'title' => 'Laravel Developer',
            'slug' => 'laravel-developer',
            'description' => 'Laravel backend position.',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $this->application = Application::create([
            'user_id' => $this->candidate->id,
            'job_id' => $this->job->id,
            'status' => 'submitted',
            'applied_at' => now(),
        ]);
    }

    public function test_candidate_can_upload_a_valid_pdf_cv(): void
    {
        Sanctum::actingAs($this->candidate);

        $file = UploadedFile::fake()->createWithContent(
            'my-cv.pdf',
            "%PDF-1.4\nTest PDF content"
        );

        $response = $this->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertCreated()
            ->assertJsonPath('message', 'CV uploaded successfully.')
            ->assertJsonMissingPath('cv.path')
            ->assertJsonMissingPath('cv.disk');

        $this->assertDatabaseHas('attachments', [
            'attachable_id' => $this->application->id,
            'collection' => 'cv',
            'disk' => 'private',
            'mime_type' => 'application/pdf',
        ]);

        $attachment = $this->application->attachments()->first();

        $this->assertNotNull($attachment);

        $this->assertTrue(
            Storage::disk('private')->exists($attachment->path)
        );
    }

    public function test_candidate_cannot_upload_a_non_pdf_file(): void
    {
        Sanctum::actingAs($this->candidate);

        $file = UploadedFile::fake()->createWithContent(
            'my-cv.pdf',
            'This is not a PDF file.'
        );
        $response = $this->withHeaders([
            'Accept' => 'application/json',
        ])->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('cv');

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_candidate_cannot_upload_a_file_larger_than_5_mb(): void
    {
        Sanctum::actingAs($this->candidate);

        $file = UploadedFile::fake()->create('my-cv.pdf', 5121);
        $response = $this->withHeaders([
            'Accept' => 'application/json',
        ])->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('cv');

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_candidate_cannot_upload_cv_for_another_candidates_application(): void
    {
        $anotherCandidate = User::factory()->create();

        Sanctum::actingAs($anotherCandidate);

        $file = UploadedFile::fake()->createWithContent(
            'my-cv.pdf',
            "%PDF-1.4\nTest PDF content"
        );

        $response = $this->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertForbidden();

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_company_member_can_download_candidate_cv(): void
    {
        $path = "cvs/{$this->application->id}/test-cv.pdf";

        Storage::disk('private')->put(
            $path,
            "%PDF-1.4\nTest PDF content"
        );

        $this->application->attachments()->create([
            'uploaded_by' => $this->candidate->id,
            'collection' => 'cv',
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'my-cv.pdf',
            'mime_type' => 'application/pdf',
            'size' => 25,
        ]);

        Sanctum::actingAs($this->employer);

        $response = $this->get(
            "/api/applications/{$this->application->id}/cv"
        );

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition');
    }

    public function test_candidate_cannot_download_cv_through_company_endpoint(): void
    {
        Sanctum::actingAs($this->candidate);

        $response = $this->get(
            "/api/applications/{$this->application->id}/cv"
        );

        $response->assertForbidden();
    }

    public function test_candidate_cannot_upload_a_cv_that_fails_security_scan(): void
    {
        $this->app->instance(
            \App\Contracts\FileScannerInterface::class,
            new \Tests\Support\FakeFileScanner(false)
        );

        Sanctum::actingAs($this->candidate);

        $file = UploadedFile::fake()->createWithContent(
            'my-cv.pdf',
            "%PDF-1.4\nTest PDF content"
        );

        $response = $this->withHeaders([
            'Accept' => 'application/json',
        ])->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('cv');

        $this->assertDatabaseCount('attachments', 0);

        $this->assertEmpty(
            Storage::disk('private')->allFiles()
        );
    }

    /**
     * Scenario 9 — An executable file disguised as a PDF must be rejected.
     *
     * FileUploadService checks str_starts_with(file_contents, '%PDF-').
     * A file crafted with Windows PE magic bytes (MZ header) as its content
     * but carrying a .pdf extension and application/pdf MIME type will pass
     * the extension and MIME checks but fail the magic-byte check, resulting
     * in HTTP 422 with a validation error on the 'cv' field.
     */
    public function test_executable_file_disguised_as_pdf_is_rejected(): void
    {
        Sanctum::actingAs($this->candidate);

        // Windows PE (MZ) magic bytes — clearly not a PDF despite the name/MIME.
        $executableContent = "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF";

        $file = UploadedFile::fake()->createWithContent(
            'malicious.pdf',
            $executableContent
        );

        $response = $this->withHeaders([
            'Accept' => 'application/json',
        ])->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('cv');

        $this->assertDatabaseCount('attachments', 0);

        $this->assertEmpty(
            Storage::disk('private')->allFiles()
        );
    }

    /**
     * Scenario 9 (variant) — ELF binary disguised as PDF is also rejected.
     *
     * Linux ELF magic bytes (\x7fELF) likewise fail the '%PDF-' check.
     */
    public function test_elf_binary_disguised_as_pdf_is_rejected(): void
    {
        Sanctum::actingAs($this->candidate);

        $elfContent = "\x7fELF\x02\x01\x01\x00\x00\x00\x00\x00\x00\x00\x00\x00";

        $file = UploadedFile::fake()->createWithContent(
            'malicious.pdf',
            $elfContent
        );

        $response = $this->withHeaders([
            'Accept' => 'application/json',
        ])->post(
            "/api/candidate/applications/{$this->application->id}/cv",
            ['cv' => $file]
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('cv');

        $this->assertDatabaseCount('attachments', 0);
    }

    /**
     * Scenario 7 (explicit other-candidate variant) — A second candidate
     * who did not submit the application must not be able to download the
     * CV through the company download endpoint.
     *
     * ApplicationPolicy::downloadCv() permits only admins and company
     * reviewers — it never permits any candidate, including the owner of
     * the application. This test makes the scenario explicit by using a
     * candidate account that is entirely unrelated to the application.
     */
    public function test_unrelated_candidate_cannot_download_another_candidates_cv(): void
    {
        $path = "cvs/{$this->application->id}/test-cv.pdf";

        Storage::disk('private')->put($path, "%PDF-1.4\nTest PDF content");

        $this->application->attachments()->create([
            'uploaded_by'  => $this->candidate->id,
            'collection'   => 'cv',
            'disk'         => 'private',
            'path'         => $path,
            'original_name' => 'my-cv.pdf',
            'mime_type'    => 'application/pdf',
            'size'         => 25,
        ]);

        // A completely different candidate — not the applicant.
        $unrelatedCandidate = User::factory()->create();
        $unrelatedCandidate->roles()->attach(
            Role::where('slug', 'candidate')->first()
        );

        Sanctum::actingAs($unrelatedCandidate);

        $response = $this->get(
            "/api/applications/{$this->application->id}/cv"
        );

        $response->assertForbidden();
    }

    /**
     * Scenario 16 — A CV stored on the private disk must not be reachable
     * through the public storage URL without a valid signed URL.
     *
     * The 'private' filesystem disk has 'serve' => false and its root
     * maps to storage/app/private, which is not in the public symlink.
     *
     * Laravel 12 registers a /storage/* route for local disks. Access
     * to private files on that route requires a signed URL
     * (hasValidRelativeSignature()). Without a signature the framework
     * calls abort_unless(..., $isProduction ? 404 : 403).
     *
     * In the testing environment (APP_ENV=testing, isProduction=false)
     * an unsigned request returns HTTP 403. In production it would return
     * 404. Either way the file is not served — this test asserts the
     * framework actively blocks the request (not 2xx) when no valid
     * signature is present.
     */
    public function test_private_cv_file_is_not_accessible_through_public_storage_url(): void
    {
        $filename = 'secret-cv.pdf';
        $path     = "cvs/{$this->application->id}/{$filename}";

        // Store the file on the faked private disk.
        Storage::disk('private')->put($path, "%PDF-1.4\nSensitive CV content");

        // Confirm it exists on the private disk.
        $this->assertTrue(Storage::disk('private')->exists($path));

        // Attempt to reach it via the /storage/* URL with no signature.
        // ServeFile requires a valid signed URL for private-visibility files.
        // Without one it aborts: 403 in non-production, 404 in production.
        $response = $this->get("/storage/{$path}");

        // The file must not be served (not a 2xx response).
        $this->assertTrue(
            in_array($response->getStatusCode(), [403, 404], true),
            "Expected 403 or 404 for an unsigned private file request, got {$response->getStatusCode()}."
        );

        // In the testing environment specifically, the framework returns 403.
        $response->assertForbidden();
    }
}
