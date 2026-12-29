<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Course;
use App\Services\CertificateService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CertificateController extends Controller
{
    /**
     * Rota antiga compatível: emite se elegível e baixa o PDF.
     */
    public function download(Course $course, CertificateService $service)
    {
        $user = Auth::user();

        try {
            $certificate = $service->getOrCreateCertificate($user, $course);

            return $service->generatePdf($certificate)
                ->download("certificado-{$course->slug}.pdf");
        } catch (DomainException $e) {
            session()->flash('warning', 'Colaborador não atingiu os requisitos de 100% de conclusão ou aprovação nos quizzes para emissão do certificado.');

            return redirect()->route('student.player', $course->slug);
        }
    }

    /** Download em 1 clique a partir da carteira (só o dono, só válido). */
    public function downloadById(Certificate $certificate, CertificateService $service)
    {
        $certificate = Certificate::withoutGlobalScopes()->findOrFail($certificate->id);

        abort_unless((int) $certificate->user_id === (int) Auth::id(), 404);
        abort_unless($certificate->isValid(), 410, 'Este certificado não está mais válido.');

        $slug = Str::slug($certificate->course_title ?? 'certificado');

        return $service->generatePdf($certificate)->download("certificado-{$slug}.pdf");
    }

    /**
     * Verificação pública mínima: válido, revogado, substituído ou não
     * localizado — sem e-mail, nota ou dado desnecessário. noindex sempre.
     */
    public function verify(string $code)
    {
        $certificate = Certificate::withoutGlobalScopes()
            ->where('validation_code', $code)
            ->first();

        return response()
            ->view('certificates.verify', [
                'certificate' => $certificate,
                'code' => $code,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
