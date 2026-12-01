<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Support\AssessmentReportPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AssessmentReportPhotosV3Test extends TestCase
{
    use RefreshDatabase;

    private function setupStudent(): array
    {
        config(['student-photos.disk' => 'student_photos_local']);
        Storage::fake('student_photos_local');
        $actor = User::factory()->create(['role' => UserRole::Evaluator, 'active' => true]);
        $student = Student::create([
            'name' => 'Aluno fictício para teste', 'birth_date' => '1990-01-01',
            'active' => true, 'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
        Sanctum::actingAs($actor);
        return [$actor, $student];
    }

    private function assessment(User $actor, Student $student, string $date, bool $external = true): Assessment
    {
        $a = Assessment::create([
            'student_id' => $student->id, 'evaluator_id' => $actor->id,
            'evaluation_date' => $date, 'status' => 'completed', 'completed_at' => now(),
            'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
        $a->photoConsent()->create([
            'purpose' => 'Teste fictício', 'consent_date' => $date, 'storage_authorized' => true,
            'external_use_allowed' => $external, 'registered_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
        return $a;
    }

    private function photo(Assessment $a, User $actor, string $position): void
    {
        $image = imagecreatetruecolor(32, 48);
        $color = imagecolorallocate($image, 60, 100, 130);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $path = 'assessments/'.$a->uuid.'/progress/'.$position.'/'.Str::uuid().'.jpg';
        Storage::disk('student_photos_local')->put($path, $bytes);
        $a->progressPhotos()->create([
            'position' => $position, 'photo_path' => $path, 'captured_at' => now(),
            'uploaded_at' => now(), 'uploaded_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
    }

    public function test_matches_positions_and_requires_independent_photo_authorizations(): void
    {
        [$actor, $student] = $this->setupStudent();
        $old = $this->assessment($actor, $student, '2025-01-10');
        $current = $this->assessment($actor, $student, '2025-02-10');
        $this->photo($old, $actor, 'front');
        $this->photo($current, $actor, 'front');
        $this->photo($current, $actor, 'side');
        $service = new AssessmentReportPhotos();
        $data = $service->build($current, $old, $actor);
        $this->assertSame(3, $data['count']);
        $this->assertSame('10/01/2025', $data['previous_date']);
        $this->assertSame('front', $data['rows'][0]['position']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $data['rows'][0]['previous']['src']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $data['rows'][0]['current']['src']);
        $this->assertNull($data['rows'][1]['previous']);

        $old->photoConsent()->update(['external_use_allowed' => false]);
        $data = $service->build($current, $old, $actor);
        $this->assertSame(2, $data['count']);
        $this->assertNull($data['previous_date']);
        $this->assertNull($data['rows'][0]['previous']);
        $current->photoConsent()->update(['revoked_at' => now()]);
        $data = $service->build($current, $old, $actor);
        $this->assertSame(0, $data['count']);
        $this->assertSame([], $data['rows']);
    }

    public function test_pdf_embeds_photos_only_when_explicitly_requested_and_authorized(): void
    {
        [$actor, $student] = $this->setupStudent();
        $assessment = $this->assessment($actor, $student, '2025-02-10');
        $this->photo($assessment, $actor, 'front');
        $url = "/api/v1/students/{$student->uuid}/assessment-reports/{$assessment->uuid}/pdf";
        $response = $this->get($url)->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $log = AuditLog::query()->where('action', 'assessment.report_pdf.download')->latest('id')->firstOrFail();
        $this->assertFalse($log->metadata['photos_included']);
        $response = $this->get($url.'?profile=student&include_photos=1')->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $log = AuditLog::query()->where('action', 'assessment.report_pdf.download')->latest('id')->firstOrFail();
        $this->assertTrue($log->metadata['photos_included']);
        $this->assertSame(1, $log->metadata['photo_count']);
        $this->assertStringNotContainsString('data:image', (string) $log->getRawOriginal('metadata'));
        $this->assertStringNotContainsString('/progress/', (string) $log->getRawOriginal('metadata'));
        $assessment->photoConsent()->update(['external_use_allowed' => false]);
        $this->get($url.'?profile=student&include_photos=1')->assertOk();
        $log = AuditLog::query()->where('action', 'assessment.report_pdf.download')->latest('id')->firstOrFail();
        $this->assertFalse($log->metadata['photos_included']);
    }

    public function test_bad_image_is_omitted_instead_of_breaking_the_report(): void
    {
        $this->assertNull(AssessmentReportPhotos::normalizeJpeg('not an image'));
        $this->assertNull(AssessmentReportPhotos::normalizeJpeg(str_repeat('x', 5 * 1024 * 1024 + 1)));
    }
}
