<?php

namespace App\Livewire\Certificates;

use App\Mail\CertificateIssuedMail;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\CertificateService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Fase 11 — central de certificados emitidos.
 * Escopo por dono: admin vê tudo, empresa só o tenant, instrutor só os
 * próprios cursos. Lote, ZIP/CSV, reenvio, revogação e reemissão auditadas.
 */
class IssuedCertificates extends Component
{
    public string $search = '';

    public string $statusFilter = '';

    /** @var array<int, int> */
    public array $selected = [];

    public ?string $feedback = null;

    public ?string $error = null;

    public string $revokeReason = '';

    public ?int $revokingId = null;

    public string $reissueName = '';

    public ?int $reissuingId = null;

    protected function scopedQuery(): Builder
    {
        $user = Auth::user();
        $query = Certificate::withoutGlobalScopes()->with(['user', 'course', 'learningTrack']);

        if ($user->isAlvoraAdmin()) {
            return $query;
        }

        if (request()->routeIs('company.certificates') && $user->company_id
            && $user->canManageCompany($user->company_id)) {
            return $query->where('company_id', $user->company_id);
        }

        // Instrutor: só certificados dos próprios cursos.
        return $query->whereHas('course', fn ($q) => $q->withoutGlobalScopes()
            ->where('instructor_id', $user->id));
    }

    protected function findScoped(int $id): Certificate
    {
        return $this->scopedQuery()->whereKey($id)->firstOrFail();
    }

    public function issueEligible(CertificateService $service): void
    {
        $user = Auth::user();
        $result = match (true) {
            $user->isAlvoraAdmin() => $service->reconcileEligible(),
            request()->routeIs('company.certificates') => $service->reconcileEligible(companyId: $user->company_id),
            default => $service->reconcileEligible(instructorId: $user->id),
        };

        $this->feedback = $result['issued'] > 0
            ? "{$result['issued']} certificado(s) emitido(s) para alunos elegíveis. 🎓"
            : 'Nenhum aluno elegível aguardando emissão — está tudo em dia.';
        if ($result['errors'] !== []) {
            $this->error = 'Alguns itens falharam e podem ser tentados de novo: '.implode(' ', array_slice($result['errors'], 0, 3));
        }
    }

    public function resend(int $id): void
    {
        $certificate = $this->findScoped($id);
        if (! $certificate->isValid() || blank($certificate->user?->email)) {
            $this->error = 'Não foi possível reenviar: certificado inválido ou aluno sem e-mail.';

            return;
        }

        Mail::to($certificate->user->email)->send(new CertificateIssuedMail($certificate));
        $this->feedback = "Link do certificado reenviado para {$certificate->student_name}.";
    }

    public function startRevoke(int $id): void
    {
        $this->revokingId = $id;
        $this->revokeReason = '';
    }

    public function confirmRevoke(CertificateService $service): void
    {
        $this->validate(['revokeReason' => 'required|string|min:3|max:255'], [
            'revokeReason.required' => 'Informe o motivo da revogação (fica na auditoria).',
        ]);

        $certificate = $this->findScoped($this->revokingId);
        $service->revoke($certificate, $this->revokeReason, Auth::user());
        $this->revokingId = null;
        $this->feedback = 'Certificado revogado. A verificação pública já mostra o novo status.';
    }

    public function startReissue(int $id): void
    {
        $certificate = $this->findScoped($id);
        $this->reissuingId = $id;
        $this->reissueName = $certificate->student_name ?? '';
    }

    public function confirmReissue(CertificateService $service): void
    {
        $this->validate(['reissueName' => 'required|string|min:3|max:255'], [
            'reissueName.required' => 'Informe o nome correto para o novo certificado.',
        ]);

        try {
            $certificate = $this->findScoped($this->reissuingId);
            $new = $service->reissue($certificate, trim($this->reissueName), Auth::user(), 'Correção de nome/reemissão pela central');
            $this->reissuingId = null;
            $this->feedback = "Novo certificado emitido ({$new->validation_code}). O anterior ficou como substituído.";
        } catch (\DomainException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function exportCsv(): StreamedResponse
    {
        $certificates = $this->filteredQuery()->get();

        return response()->streamDownload(function () use ($certificates) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Aluno', 'Curso/Trilha', 'Emissor', 'Status', 'Código', 'Emitido em', 'Carga horária', 'Verificação'], ';');
            foreach ($certificates as $certificate) {
                fputcsv($out, [
                    $certificate->student_name,
                    $certificate->course_title,
                    $certificate->issuer_name,
                    $certificate->statusLabel(),
                    $certificate->validation_code,
                    $certificate->issued_at?->format('d/m/Y'),
                    $certificate->formattedWorkload(),
                    $certificate->verificationUrl(),
                ], ';');
            }
            fclose($out);
        }, 'certificados-alvora.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function downloadZip(CertificateService $service)
    {
        $ids = array_map('intval', $this->selected);
        $certificates = $this->scopedQuery()
            ->where('status', Certificate::STATUS_ISSUED)
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->get();

        if ($certificates->isEmpty()) {
            $this->error = 'Nenhum certificado válido para baixar em lote.';

            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'alvora-certificados-').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $failures = 0;
        foreach ($certificates as $certificate) {
            try {
                $pdf = $service->generatePdf($certificate)->output();
                $name = Str::slug($certificate->student_name ?? 'aluno').'-'.$certificate->validation_code.'.pdf';
                $zip->addFromString($name, $pdf);
            } catch (\Throwable) {
                $failures++; // um aluno com problema não derruba o lote
            }
        }
        $zip->close();

        if ($failures > 0) {
            $this->error = "{$failures} PDF(s) falharam e ficaram fora do ZIP — tente de novo depois.";
        }

        return response()->download($path, 'certificados-alvora.zip')->deleteFileAfterSend();
    }

    protected function filteredQuery(): Builder
    {
        return $this->scopedQuery()
            ->when($this->statusFilter, fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->search, function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('validation_code', 'like', $term)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term))
                        ->orWhereHas('course', fn ($c) => $c->withoutGlobalScopes()->where('title', 'like', $term));
                });
            })
            ->latest('issued_at');
    }

    public function render(): View
    {
        $user = Auth::user();
        $certificates = $this->filteredQuery()->paginate(25);

        $pendingEligible = Enrollment::withoutGlobalScopes()
            ->whereIn('status', ['active', 'completed'])
            ->where('progress_percent', '>=', 100)
            ->when(! $user->isAlvoraAdmin() && request()->routeIs('company.certificates'),
                fn ($q) => $q->where('company_id', $user->company_id))
            ->when(! $user->isAlvoraAdmin() && ! request()->routeIs('company.certificates'),
                fn ($q) => $q->whereHas('course', fn ($c) => $c->withoutGlobalScopes()->where('instructor_id', $user->id)))
            ->whereDoesntHave('certificates', fn ($q) => $q->where('status', Certificate::STATUS_ISSUED))
            ->count();

        $layout = $user->isAlvoraAdmin() ? 'layouts.admin' : 'layouts.instructor';

        return view('livewire.certificates.issued-certificates', [
            'certificates' => $certificates,
            'pendingEligible' => $pendingEligible,
        ])->layout($layout, [
            'title' => 'Certificados Emitidos — ALVORA',
            'breadcrumb' => 'Certificados Emitidos',
        ]);
    }
}
