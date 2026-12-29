<?php

namespace App\Livewire\Student;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\TrackEnrollment;
use App\Services\CertificateService;
use App\Services\QrCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Fase 11 — carteira "Meus Certificados": prontos, quase lá e revogados,
 * B2B e B2C juntos sem o aluno precisar entender contextos.
 */
#[Layout('layouts.student', ['bandHeight' => 240, 'active' => 'certificates', 'title' => 'Alvora — Meus Certificados'])]
class Certificates extends Component
{
    public ?string $feedback = null;

    /** Confirmação leve do nome antes da primeira emissão. */
    public function confirmNameAndIssue(int $enrollmentId, CertificateService $service): void
    {
        $enrollment = Enrollment::withoutGlobalScopes()
            ->where('user_id', Auth::id())->findOrFail($enrollmentId);

        $certificate = $service->issueIfEligible(Auth::user(), $enrollment->course);
        $this->feedback = $certificate
            ? 'Certificado emitido! Já pode baixar e compartilhar. 🎓'
            : 'Ainda falta algum requisito — veja o que falta no card do curso.';
    }

    public function render(CertificateService $service, QrCodeService $qr): View
    {
        $user = Auth::user();

        // Reconciliação leve: quem já era elegível recebe sem pedir.
        $enrollments = Enrollment::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->with(['course.instructor', 'course.company'])
            ->latest('updated_at')->get();

        foreach ($enrollments as $enrollment) {
            if ($enrollment->course && $enrollment->hasActiveAccess() && $enrollment->progress_percent >= 100) {
                try {
                    $service->issueIfEligible($user, $enrollment->course);
                } catch (\Throwable) {
                    // Carteira nunca quebra por um curso.
                }
            }
        }

        $trackEnrollments = TrackEnrollment::withoutGlobalScopes()
            ->where('user_id', $user->id)->with('track')->get();
        foreach ($trackEnrollments as $trackEnrollment) {
            if ($trackEnrollment->progress_percent >= 100) {
                try {
                    $service->issueTrackIfEligible($trackEnrollment);
                } catch (\Throwable) {
                }
            }
        }

        $certificates = Certificate::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->with(['course', 'learningTrack'])
            ->latest('issued_at')->get();

        $valid = $certificates->where('status', Certificate::STATUS_ISSUED)->values();
        $inactive = $certificates->whereIn('status', [Certificate::STATUS_REVOKED, Certificate::STATUS_SUPERSEDED])->values();

        $validEnrollmentIds = $valid->pluck('enrollment_id')->filter()->all();
        $almostThere = $enrollments
            ->filter(fn ($enrollment) => $enrollment->course
                && $enrollment->hasActiveAccess()
                && ($enrollment->course->certificate_enabled ?? true)
                && ! in_array($enrollment->id, $validEnrollmentIds, true))
            ->map(fn ($enrollment) => [
                'enrollment' => $enrollment,
                'requirements' => $service->requirements($user, $enrollment->course),
            ])
            ->sortByDesc(fn ($item) => $item['requirements']['progress_percent'])
            ->values();

        $qrByCertificate = $valid->mapWithKeys(fn (Certificate $certificate) => [
            $certificate->id => $qr->dataUri($certificate->verificationUrl(), 120),
        ]);

        $nameLooksIncomplete = ! str_contains(trim((string) $user->name), ' ');

        return view('livewire.student.certificates', [
            'valid' => $valid,
            'inactive' => $inactive,
            'almostThere' => $almostThere,
            'qrByCertificate' => $qrByCertificate,
            'nameLooksIncomplete' => $nameLooksIncomplete,
            'userName' => $user->name,
        ]);
    }
}
