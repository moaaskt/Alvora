<?php

namespace Tests\Feature;

use App\Services\MercadoPagoService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\TestCase;

/**
 * Fechamento da Fase 08 (tarefa 8.4 reconstruída) + P0 de runtime:
 * score agendado, webhook fail-closed em produção e seeder demo
 * bloqueado em produção sem senha explícita.
 */
class Phase08ClosureAndRuntimeTest extends TestCase
{
    public function test_evasion_risk_recalculation_is_scheduled(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString(
            'recalculo-score-evasao',
            Artisan::output(),
            'O recálculo do score de evasão precisa estar no scheduler.'
        );
    }

    public function test_mercado_pago_webhook_is_fail_closed_in_production_without_secret(): void
    {
        config(['services.mercadopago.webhook_secret' => null]);
        $this->app->detectEnvironment(fn () => 'production');

        $service = new MercadoPagoService;

        $this->assertFalse(
            $service->validateSignature('ts=1,v1=abc', 'req-1', 'pay-1'),
            'Webhook sem secret em produção deve ser recusado, nunca aceito.'
        );
    }

    public function test_demo_seeder_is_blocked_in_production_without_explicit_password(): void
    {
        putenv('SEED_DEMO_PASSWORD=');
        $_ENV['SEED_DEMO_PASSWORD'] = '';
        $_SERVER['SEED_DEMO_PASSWORD'] = '';
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);

        (new DatabaseSeeder)->run();
    }

    public function test_canonical_billing_urls_use_empresa_domain(): void
    {
        $source = file_get_contents(app_path('Services/MercadoPagoService.php'));

        $this->assertStringContainsString("url('/empresa/faturamento/sucesso')", $source);
        $this->assertStringNotContainsString("url('/instrutor/faturamento/", $source);
    }
}
