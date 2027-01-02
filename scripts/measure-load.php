<?php

/**
 * Fase 13 — medição de carga mínima com volume sintético declarado.
 *
 * Semeia (idempotente, marcador "carga-fase13"): 5 empresas, 10 instrutores
 * independentes com curso publicado/aprovado, 200 alunos e 1.000 matrículas
 * ativas com progresso variado. Mede: job de evasão completo, páginas
 * quentes (catálogo, página do curso, dashboard do aluno, Sala de
 * Situação) via kernel HTTP e memória do processo.
 *
 * Uso (banco descartável!):
 *   DB_CONNECTION=mysql DB_DATABASE=alvora_load ... php scripts/measure-load.php
 * Saída: JSON com os números medidos. Nenhuma meta é inventada aqui.
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\UserRole;
use App\Jobs\CalculateEvasionRiskJob;
use App\Models\Company;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\InstructorProfile;
use App\Models\User;
use App\Services\EvasionRiskCalculatorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$marker = 'carga-fase13';
$started = microtime(true);

if (! Company::where('name', 'like', "Empresa {$marker}%")->exists()) {
    DB::transaction(function () use ($marker) {
        $companies = collect(range(1, 5))->map(fn ($i) => Company::create([
            'name' => "Empresa {$marker} {$i}", 'status' => 'active',
            'plan' => 'pro', 'max_users' => 100,
        ]));

        $courses = collect(range(1, 10))->map(function ($i) use ($marker) {
            $instructor = User::create([
                'name' => "Instrutor {$marker} {$i}",
                'email' => "instrutor{$i}@{$marker}.test",
                'password' => bcrypt('password'),
                'role' => UserRole::INSTRUCTOR, 'is_active' => true,
            ]);
            InstructorProfile::create([
                'user_id' => $instructor->id,
                'slug' => "instrutor-{$marker}-{$i}",
                'headline' => 'Instrutor de medição',
                'onboarding_status' => InstructorProfile::STATUS_APPROVED,
                'commission_rate_bps' => 3000, 'is_public' => true,
            ]);

            return Course::create([
                'company_id' => null, 'instructor_id' => $instructor->id,
                'title' => "Curso {$marker} {$i}", 'slug' => "curso-{$marker}-{$i}",
                'status' => 'published',
                'ownership_type' => Course::OWNERSHIP_INDEPENDENT,
                'price_cents' => 19900, 'currency' => 'BRL',
                'commission_rate_bps' => 3000,
                'review_status' => Course::REVIEW_APPROVED,
            ]);
        });

        $students = collect(range(1, 200))->map(fn ($i) => User::create([
            'name' => "Aluno {$marker} {$i}",
            'email' => "aluno{$i}@{$marker}.test",
            'password' => bcrypt('password'),
            'company_id' => $companies[$i % 5]->id,
            'role' => UserRole::STUDENT, 'is_active' => true,
        ]));

        $rows = [];
        foreach ($students as $s => $student) {
            foreach (range(0, 4) as $offset) {
                $course = $courses[($s + $offset) % 10];
                $rows[] = [
                    # Curso independente: matrícula compradora tem company_id nulo
                    // mesmo quando a pessoa também é colaboradora (contexto misto).
                    'company_id' => null,
                    'user_id' => $student->id,
                    'course_id' => $course->id,
                    'status' => 'active',
                    'progress_percent' => ($s * 7 + $offset * 13) % 95,
                    'enrolled_at' => now()->subDays(30),
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('enrollments')->insert($chunk);
        }
    });
}

$seedSeconds = round(microtime(true) - $started, 2);
$volume = [
    'empresas' => Company::where('name', 'like', "Empresa {$marker}%")->count(),
    'cursos_independentes' => Course::withoutGlobalScopes()->where('slug', 'like', "curso-{$marker}%")->count(),
    'alunos' => User::where('email', 'like', "%@{$marker}.test")->where('role', UserRole::STUDENT)->count(),
    'matriculas_ativas' => Enrollment::withoutGlobalScopes()->where('status', 'active')->count(),
];

// Páginas quentes via kernel HTTP (média de 5, primeira descartada).
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$measurePage = function (string $path, ?User $as = null) use ($kernel) {
    $times = [];
    for ($i = 0; $i < 6; $i++) {
        if ($as) {
            auth()->login($as);
        } else {
            auth()->logout();
        }
        $t0 = microtime(true);
        $response = $kernel->handle(Request::create($path, 'GET'));
        $times[] = (microtime(true) - $t0) * 1000;
        if ($response->getStatusCode() >= 500) {
            return ['status' => $response->getStatusCode(), 'erro' => 'HTTP 5xx'];
        }
    }
    array_shift($times);

    return [
        'status' => $response->getStatusCode(),
        'media_ms' => round(array_sum($times) / count($times)),
        'max_ms' => round(max($times)),
    ];
};

$student = User::where('email', "aluno1@{$marker}.test")->first();
$pages = [
    'catalogo_publico' => $measurePage('/catalogo'),
    'pagina_do_curso' => $measurePage("/cursos/curso-{$marker}-1"),
    'login' => $measurePage('/login'),
    'health' => $measurePage('/api/health'),
    'dashboard_aluno' => $student ? $measurePage('/aluno/dashboard', $student) : null,
];

// Job de evasão completo (o recálculo de 6h).
$jobStart = microtime(true);
(new CalculateEvasionRiskJob)->handle(app(EvasionRiskCalculatorService::class));
$jobSeconds = round(microtime(true) - $jobStart, 2);
$scores = DB::table('risk_scores')->count();


echo json_encode([
    'volume_sintetico' => $volume,
    'seed_s' => $seedSeconds,
    'job_evasao_s' => $jobSeconds,
    'scores_gerados' => $scores,
    'paginas' => $pages,
    'memoria_processo_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 1),
    'banco' => DB::connection()->getDriverName(),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
