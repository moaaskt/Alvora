<?php

namespace Tests\Feature;

use App\Models\CourseOrder;
use App\Services\MercadoPagoService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fase 13 — estabilização que não precisa de MySQL: health enxuto, falha
 * visível, fail-closed em produção, pending_key, compose com e-mail e
 * configs órfãs neutralizadas.
 */
class Phase13StabilizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_is_slim_and_reports_failed_jobs(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'boom',
            'failed_at' => now(),
        ]);

        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('failed_jobs', 1)
            ->assertJsonMissingPath('system')
            ->assertJsonMissingPath('database.error');
        $this->assertStringNotContainsString('php_version', $response->getContent());
    }

    public function test_ops_status_command_flags_failed_jobs(): void
    {
        $this->assertSame(0, Artisan::call('alvora:ops-status'));

        DB::table('failed_jobs')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'boom',
            'failed_at' => now(),
        ]);

        $this->assertSame(1, Artisan::call('alvora:ops-status'));
    }

    public function test_webhook_signature_fails_closed_in_production_without_secret(): void
    {
        config(['services.mercadopago.webhook_secret' => '']);
        $this->app['env'] = 'production';

        $service = new MercadoPagoService;

        $this->assertFalse($service->validateSignature(null, 'req-1', '123'));
    }

    public function test_demo_seeder_is_blocked_in_production_without_password(): void
    {
        $this->app['env'] = 'production';
        putenv('SEED_DEMO_PASSWORD=');
        $_ENV['SEED_DEMO_PASSWORD'] = '';
        $_SERVER['SEED_DEMO_PASSWORD'] = '';

        $this->expectException(\RuntimeException::class);
        (new DatabaseSeeder)->run();
    }

    public function test_pending_key_is_maintained_by_order_status(): void
    {
        $buyer = \App\Models\User::create([
            'name' => 'Comprador Fase13', 'email' => 'comprador13@exemplo.com',
            'password' => bcrypt('password'), 'role' => \App\Enums\UserRole::STUDENT,
        ]);
        $course = \App\Models\Course::create([
            'company_id' => null, 'instructor_id' => $buyer->id,
            'title' => 'Curso Fase13', 'slug' => 'curso-fase13-pending',
            'status' => 'published',
        ]);
        $order = new CourseOrder([
            'buyer_id' => $buyer->id,
            'course_id' => $course->id,
            'instructor_id' => $buyer->id,
            'status' => CourseOrder::STATUS_PENDING,
            'amount_cents' => 1000, 'commission_rate_bps' => 3000, 'commission_cents' => 300,
            'instructor_net_cents' => 700,
            'external_reference' => 'course_order_fase13',
        ]);
        $order->save();
        $this->assertSame($buyer->id.':'.$course->id, $order->fresh()->pending_key);

        $order->update(['status' => CourseOrder::STATUS_PAID]);
        $this->assertNull($order->fresh()->pending_key);
    }

    public function test_compose_passes_mail_and_log_to_all_php_services(): void
    {
        $compose = file_get_contents(base_path('docker-compose.yml'));

        $this->assertStringContainsString('x-php-env: &php-env', $compose);
        $this->assertSame(3, substr_count($compose, '<<: *php-env'));
        $this->assertStringContainsString('MAIL_MAILER:', $compose);
        $this->assertStringContainsString('LOG_CHANNEL:', $compose);
        $this->assertStringContainsString('MERCADO_PAGO_WEBHOOK_SECRET:', $compose);
    }

    public function test_orphan_observability_configs_do_not_fake_coverage(): void
    {
        $this->assertFalse(config('sentry.enabled'));
        $this->assertFalse(config('telescope.enabled'));
        $this->assertFalse(config('horizon.enabled'));
    }

    public function test_backup_and_restore_scripts_and_runbook_exist(): void
    {
        $this->assertFileExists(base_path('scripts/backup.sh'));
        $this->assertFileExists(base_path('scripts/restore.sh'));
        $this->assertFileExists(base_path('docs/OPERACAO.md'));
        $this->assertStringContainsString('APP_KEY', file_get_contents(base_path('docs/OPERACAO.md')));
    }
}
