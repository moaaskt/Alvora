<?php

namespace App\Livewire\Instructor;

use App\Models\Category;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class CourseEditor extends Component
{
    public ?int $courseId = null;
    public string $title = '';
    public string $slug = '';
    public string $description = '';
    public string $thumbnail = '';
    public string $status = 'draft';
    public ?int $instructor_id = null;
    public ?int $category_id = null;
    public string $ownership_context = 'corporate';
    public string $price = '0,00';
    public string $review_status = 'not_required';
    public string $activeTab = 'basic'; // 'basic' | 'quizzes' | 'publish'
    // Fase 11 — certificado fácil: ligado por padrão, modelo pronto, prévia ao vivo
    public bool $certificate_enabled = true;
    public string $certificate_preset = '';
    public ?int $certificate_template_id = null;
    public string $certificate_workload_hours = '';
    public string $certificate_issuer_name = '';

    protected $queryString = [
        'activeTab' => ['except' => 'basic', 'as' => 'tab'],
    ];

    protected function rules(): array
    {
        return [
            'title' => 'required|string|min:3|max:255',
            'slug' => 'nullable|string|min:3|max:255',
            'description' => 'nullable|string|max:30000',
            'thumbnail' => 'nullable|string|max:2048',
            'status' => 'required|in:draft,published,archived',
            'instructor_id' => 'required|exists:users,id',
            'category_id' => 'nullable|exists:categories,id',
            'ownership_context' => 'required|in:corporate,independent',
            'price' => 'nullable|string|max:30',
            'certificate_enabled' => 'boolean',
            'certificate_preset' => 'nullable|string|max:60',
            'certificate_template_id' => 'nullable|integer',
            'certificate_workload_hours' => 'nullable|numeric|min:0|max:10000',
            'certificate_issuer_name' => 'nullable|string|max:255',
        ];
    }

    protected array $messages = [
        'title.required' => 'O título do treinamento é obrigatório.',
        'title.min' => 'O título deve ter no mínimo 3 caracteres.',
        'instructor_id.required' => 'Selecione o professor/instrutor responsável.',
        'category_id.exists' => 'A categoria selecionada é inválida.',
    ];

    public function mount(?Course $course = null): mixed
    {
        if (Auth::user()?->isAlvoraAdmin() && request()->routeIs('instructor.courses.*')) {
            if ($course && $course->exists) {
                return redirect()->route('admin.courses.edit', $course);
            }
            return redirect()->route('admin.courses.create');
        }

        $requestedTab = request()->query('tab', 'basic');
        $this->activeTab = in_array($requestedTab, ['basic', 'quizzes', 'publish']) ? $requestedTab : 'basic';

        if ($course && $course->exists) {
            $this->authorize('update', $course);
            $this->courseId = $course->id;
            $this->title = $course->title;
            $this->slug = $course->slug;
            $this->description = $course->description ?? '';
            $this->thumbnail = $course->thumbnail ?? '';
            $this->status = $course->status;
            $this->instructor_id = $course->instructor_id;
            $this->category_id = $course->category_id;
            $this->ownership_context = $course->isIndependent() ? 'independent' : 'corporate';
            $this->price = number_format(($course->price_cents ?? 0) / 100, 2, ',', '.');
            $this->review_status = $course->review_status ?? 'not_required';
            $this->certificate_enabled = (bool) ($course->certificate_enabled ?? true);
            $this->certificate_template_id = $course->certificate_template_id;
            $this->certificate_workload_hours = $course->certificate_workload_minutes
                ? rtrim(rtrim(number_format($course->certificate_workload_minutes / 60, 2, '.', ''), '0'), '.')
                : '';
            $this->certificate_issuer_name = $course->certificate_issuer_name ?? '';
        } else {
            $this->instructor_id = Auth::id();
            $this->ownership_context = (Auth::user()?->isAlvoraAdmin() && !Auth::user()?->company_id)
                || (Auth::user()?->isApprovedIndependentInstructor()
                    && !(Auth::user()?->company_id && Auth::user()?->canTeachInContext(Auth::user()->company_id)))
                ? 'independent'
                : 'corporate';
            // Categoria padrão opcional (primeira de desenvolvimento ou vazia)
            $this->category_id = Category::value('id');
        }

        return null;
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['basic', 'quizzes', 'publish'])) {
            $this->activeTab = $tab;
        }
    }

    public function updatedTitle(): void
    {
        if (empty($this->courseId) || empty($this->slug)) {
            $this->slug = Str::slug($this->title);
        }
    }

    public function save()
    {
        try {
            $validated = $this->validate();
        } catch (ValidationException $e) {
            $firstError = collect($e->validator->errors()->all())->first();
            $this->dispatch('toast', message: $firstError ?: 'Corrija os erros do formulário.', type: 'error');
            throw $e;
        }

        $user = Auth::user();
        $existingCourse = $this->courseId ? Course::findOrFail($this->courseId) : null;

        if ($existingCourse) {
            $this->authorize('update', $existingCourse);
            // O contexto de um curso existente nunca muda pelo editor.
            $this->ownership_context = $existingCourse->isIndependent() ? 'independent' : 'corporate';
        }

        $isIndependent = $this->ownership_context === 'independent';
        $companyId = $isIndependent ? null : $user?->company_id;

        if (!$user?->isAlvoraAdmin()) {
            if ($isIndependent) {
                if (!$user?->isApprovedIndependentInstructor()) {
                    throw ValidationException::withMessages([
                        'ownership_context' => 'Seu perfil de instrutor independente ainda não está aprovado.',
                    ]);
                }
                // Curso independente é sempre do próprio autor.
                $validated['instructor_id'] = $user->id;
            } elseif (!$companyId || !$user->canTeachInContext($companyId)) {
                throw ValidationException::withMessages([
                    'ownership_context' => 'Você não tem permissão de instrutor no contexto corporativo ativo.',
                ]);
            }
        }

        if ($isIndependent && $user?->isAlvoraAdmin() && empty($validated['instructor_id'])) {
            $validated['instructor_id'] = $user->id;
        }

        $priceCents = $isIndependent ? $this->parsePriceToCents($validated['price'] ?? '0') : 0;
        $commissionRateBps = null;
        if ($isIndependent) {
            $author = User::with('instructorProfile')->find($validated['instructor_id']);
            $commissionRateBps = $author?->instructorProfile?->commission_rate_bps ?? 3000;
        }

        // Auto-generate slug if empty
        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        // Ensure unique slug in the selected ownership context.
        $slugExists = Course::withoutGlobalScopes()
            ->where('slug', $validated['slug'])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId), fn ($q) => $q->whereNull('company_id'))
            ->when($this->courseId, fn ($q) => $q->where('id', '!=', $this->courseId))
            ->exists();

        if ($slugExists) {
            $validated['slug'] = Course::generateUniqueSlug(Str::slug($validated['slug']), $companyId);
        }

        $sanitizedDescription = HtmlSanitizer::clean($validated['description'] ?? null);

        // Fase 11: modelo pronto vira template do dono, publicado internamente.
        $certificateTemplateId = $this->certificate_template_id;
        if (! empty($this->certificate_preset)) {
            $template = app(\App\Services\CertificateTemplateResolver::class)->applyPreset(
                $this->certificate_preset,
                $isIndependent ? null : $companyId,
                $isIndependent ? $user->id : null,
                $user->id,
            );
            $certificateTemplateId = $template->id;
            $this->certificate_template_id = $template->id;
            $this->certificate_preset = '';
        } elseif ($certificateTemplateId) {
            // Só aceita template do próprio dono/empresa (isolamento).
            $owned = \App\Models\CertificateTemplate::withoutGlobalScopes()
                ->whereKey($certificateTemplateId)
                ->where(function ($q) use ($user, $companyId) {
                    $q->where('owner_user_id', $user->id)
                        ->when($companyId, fn ($sub) => $sub->orWhere('company_id', $companyId));
                })->exists();
            if (! $owned && ! $user->isAlvoraAdmin()) {
                $certificateTemplateId = null;
            }
        }
        $certificateFields = [
            'certificate_enabled' => $this->certificate_enabled,
            'certificate_template_id' => $certificateTemplateId,
            'certificate_workload_minutes' => $this->certificate_workload_hours !== ''
                ? (int) round(((float) str_replace(',', '.', $this->certificate_workload_hours)) * 60)
                : null,
            'certificate_issuer_name' => trim($this->certificate_issuer_name) ?: null,
        ];

        if ($existingCourse) {
            $course = $existingCourse;
            $requestedStatus = $validated['status'];
            $reviewStatus = $course->review_status ?? ($isIndependent ? Course::REVIEW_PENDING : Course::REVIEW_NOT_REQUIRED);
            $status = $requestedStatus;

            if ($isIndependent && !$user?->isAlvoraAdmin()) {
                $commerciallyChanged = $course->title !== $validated['title']
                    || $course->slug !== $validated['slug']
                    || (int) $course->price_cents !== $priceCents
                    || (int) ($course->category_id ?? 0) !== (int) ($validated['category_id'] ?? 0);

                if ($requestedStatus === 'published') {
                    if ($reviewStatus !== Course::REVIEW_APPROVED || $commerciallyChanged) {
                        $status = 'draft';
                        $reviewStatus = Course::REVIEW_PENDING;
                    }
                } elseif ($commerciallyChanged && $reviewStatus === Course::REVIEW_APPROVED) {
                    $reviewStatus = Course::REVIEW_PENDING;
                    if ($course->status === 'published') {
                        $status = 'draft';
                    }
                }
            }

            $course->update([
                'title' => $validated['title'],
                'slug' => $validated['slug'],
                'description' => $sanitizedDescription ?: null,
                'thumbnail' => $validated['thumbnail'] ?: null,
                'status' => $status,
                'instructor_id' => $validated['instructor_id'],
                'category_id' => $validated['category_id'] ?: null,
                'price_cents' => $priceCents,
                'currency' => 'BRL',
                'commission_rate_bps' => $commissionRateBps,
                'review_status' => $reviewStatus,
            ] + $certificateFields);

            $this->status = $status;
            $this->review_status = $reviewStatus;
            $message = $isIndependent && $requestedStatus === 'published' && $status !== 'published'
                ? 'Curso enviado para revisão da Alvora. Ele será publicado após a aprovação.'
                : 'Informações do curso atualizadas com sucesso!';
            $this->dispatch('toast', message: $message, type: 'success');
            return null;
        } else {
            $requestedStatus = $validated['status'];
            $status = $isIndependent && !$user?->isAlvoraAdmin() ? 'draft' : $requestedStatus;
            $course = Course::create([
                'company_id' => $companyId,
                'ownership_type' => $isIndependent ? Course::OWNERSHIP_INDEPENDENT : Course::OWNERSHIP_CORPORATE,
                'title' => $validated['title'],
                'slug' => $validated['slug'],
                'description' => $sanitizedDescription ?: null,
                'thumbnail' => $validated['thumbnail'] ?: null,
                'status' => $status,
                'instructor_id' => $validated['instructor_id'],
                'category_id' => $validated['category_id'] ?: null,
                'price_cents' => $priceCents,
                'currency' => 'BRL',
                'commission_rate_bps' => $commissionRateBps,
                'review_status' => $isIndependent
                    ? ($requestedStatus === 'published' ? Course::REVIEW_PENDING : Course::REVIEW_PENDING)
                    : Course::REVIEW_NOT_REQUIRED,
            ] + $certificateFields);

            $this->dispatch('toast', message: 'Curso criado com sucesso! Agora adicione os módulos e aulas.', type: 'success');
            $redirectRoute = Auth::user()?->isAlvoraAdmin() ? 'admin.courses.curriculum' : 'instructor.courses.curriculum';
            return redirect()->route($redirectRoute, $course);
        }
    }

    public function deleteQuiz(int $quizId): void
    {
        if (!$this->courseId) {
            return;
        }

        $course = Course::findOrFail($this->courseId);
        $this->authorize('update', $course);
        $quiz = Quiz::where('course_id', $this->courseId)->findOrFail($quizId);
        $title = $quiz->title;
        $quiz->delete();

        $this->dispatch('toast', message: "Avaliação '{$title}' removida com sucesso.", type: 'info');
    }

    private function parsePriceToCents(?string $price): int
    {
        $normalized = trim((string) $price);
        $normalized = str_replace(['R$', ' '], '', $normalized);

        if ($normalized === '') {
            return 0;
        }

        if (str_contains($normalized, ',')) {
            $normalized = str_replace('.', '', $normalized);
            $normalized = str_replace(',', '.', $normalized);
        }

        if (!is_numeric($normalized) || (float) $normalized < 0) {
            throw ValidationException::withMessages([
                'price' => 'Informe um preço válido, por exemplo 149,90.',
            ]);
        }

        return (int) round(((float) $normalized) * 100);
    }

    public function render()
    {
        $user = Auth::user();
        if ($user?->isAlvoraAdmin()) {
            $instructors = User::whereIn('role', ['instructor', 'company_admin', 'admin_alvora'])->get();
        } elseif ($this->ownership_context === 'independent') {
            $instructors = collect([$user]);
        } else {
            $instructors = User::where('company_id', $user?->company_id)
                ->whereIn('role', ['instructor', 'company_admin'])
                ->get();
        }

        if ($instructors->isEmpty()) {
            $instructors = collect([$user]);
        }

        // Categorias hierárquicas reais da plataforma
        $categories = Category::with('subcategories')->root()->active()->orderBy('order')->orderBy('name')->get();

        $course = $this->courseId 
            ? Course::withCount(['modules', 'lessons', 'quizzes', 'enrollments'])
                ->with(['quizzes.questions', 'quizzes.module'])
                ->find($this->courseId) 
            : null;

        $layout = Auth::user()?->isAlvoraAdmin() ? 'layouts.admin' : 'layouts.instructor';

        return view('livewire.instructor.course-editor', [
            'instructors' => $instructors,
            'categories' => $categories,
            'course' => $course,
            'canTeachCorporate' => (bool) ($user?->company_id && $user->canTeachInContext($user->company_id)),
            'canTeachIndependent' => (bool) $user?->isApprovedIndependentInstructor(),
            'companyName' => $user?->company?->name,
            'certificatePresets' => app(\App\Services\CertificateTemplateResolver::class)->presets(),
            'ownCertificateTemplates' => \App\Models\CertificateTemplate::withoutGlobalScopes()
                ->where('status', 'active')
                ->where(function ($q) use ($user) {
                    $q->where('owner_user_id', $user?->id)
                        ->when($user?->company_id, fn ($sub) => $sub->orWhere('company_id', $user->company_id));
                })->latest('id')->get(),
            'certificateWorkloadMinutes' => $course?->certificateWorkloadMinutes() ?? 0,
        ])->layout($layout, [
            'title' => ($this->courseId ? 'Atualizar: ' . $this->title : 'Criar Novo Treinamento') . ' — ALVORA',
            'breadcrumb' => $this->courseId ? 'Atualizar Curso' : 'Novo Curso',
        ]);
    }
}
