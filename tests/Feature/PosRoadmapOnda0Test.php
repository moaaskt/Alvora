<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Onda 0 do pós-roadmap: modelo do tutor IA vigente e centralizado,
 * welcome de template removido e vitrine demo só com configuração explícita.
 */
class PosRoadmapOnda0Test extends TestCase
{
    use RefreshDatabase;

    public function test_groq_default_model_is_current_free_tier_and_centralized(): void
    {
        // Padrão vigente do plano grátis, definido num lugar só (config/ai.php).
        // (Lê o arquivo: o .env local pode sobrescrever de propósito.)
        $config = file_get_contents(config_path('ai.php'));
        $this->assertStringContainsString("env('GROQ_MODEL', 'openai/gpt-oss-120b')", $config);

        $service = file_get_contents(app_path('Services/GroqAiService.php'));
        $this->assertStringNotContainsString('llama-3.3-70b-versatile', $service);
        $this->assertStringNotContainsString('gpt-oss', $service, 'Nome de modelo não pode ficar espalhado no serviço.');
    }

    public function test_welcome_template_with_dark_classes_is_gone(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/welcome.blade.php'));
    }

    public function test_landing_without_demo_config_shows_honest_empty_state_and_no_company(): void
    {
        config(['app.demo_tenant_cnpj' => null]);

        // Mesmo existindo empresa com o antigo CNPJ hardcoded e curso publicado…
        $company = Company::create([
            'name' => 'Empresa Qualquer Brasil',
            'cnpj' => '12.345.678/0001-90',
            'status' => 'active',
        ]);
        $instructor = User::create([
            'name' => 'Professora Vitrine',
            'email' => 'vitrine'.uniqid().'@exemplo.com',
            'password' => bcrypt('password'),
            'company_id' => $company->id,
            'role' => UserRole::INSTRUCTOR,
        ]);
        Course::create([
            'company_id' => $company->id,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Que Nao Pode Virar Vitrine',
            'slug' => 'curso-sem-vitrine-'.uniqid(),
            'status' => 'published',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('Curso Que Nao Pode Virar Vitrine');
        $response->assertDontSee('Professora Vitrine');
        $response->assertSee('Catálogo em Atualização Curatorial');
    }

    public function test_landing_with_demo_config_shows_only_that_company(): void
    {
        $company = Company::create([
            'name' => 'Empresa Demo Configurada',
            'cnpj' => '98.765.432/0001-10',
            'status' => 'active',
        ]);
        config(['app.demo_tenant_cnpj' => '98.765.432/0001-10']);

        $instructor = User::create([
            'name' => 'Professora Demo',
            'email' => 'demo'.uniqid().'@exemplo.com',
            'password' => bcrypt('password'),
            'company_id' => $company->id,
            'role' => UserRole::INSTRUCTOR,
        ]);
        Course::create([
            'company_id' => $company->id,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Da Vitrine Configurada',
            'slug' => 'curso-vitrine-configurada-'.uniqid(),
            'status' => 'published',
        ]);

        $this->get('/')->assertOk()->assertSee('Curso Da Vitrine Configurada');
    }
}
