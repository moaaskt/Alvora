<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AiIntervention;
use App\Models\Company;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\Enrollment;
use App\Models\InstructorPayoutProfile;
use App\Models\InstructorProfile;
use App\Models\LearningTrack;
use App\Models\TrackEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fase 13 — concorrência multi-processo real em MySQL 8 (InnoDB), no molde
 * do CertificateConcurrencyTest: subprocessos PHP com barreira de largada
 * disputando o mesmo registro. Cada cenário prova o critério do brief:
 * 1 fatura/assinatura, 1 certificado de trilha, 1 baixa de repasse,
 * 1 chamada de reembolso, 0 pedidos pendentes duplicados, 1 matrícula
 * gratuita, 1 e-mail de intervenção, dedupe de score sem duplicar.
 *
 * Fora do MySQL o arquivo inteiro é skipped (SQLite não prova trava de
 * linha); a prova oficial roda com `php artisan test -c phpunit.mysql.xml`.
 */
class Phase13ConcurrencyTest extends TestCase
{
    private string $suffix;

    /** @var array<int, array{0: string, 1: int}> */
    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Concorrência multi-processo real requer MySQL 8: php artisan test -c phpunit.mysql.xml');
        }

        $this->suffix = uniqid();
    }

    protected function tearDown(): void
    {
        // Limpeza em ordem reversa de criação (FKs).
        foreach (array_reverse($this->cleanup) as [$table, $id]) {
            try {
                DB::table($table)->where('id', $id)->delete();
            } catch (\Throwable) {
                // Registro já removido por cascade; segue a limpeza.
            }
        }

        parent::tearDown();
    }

    private function track(string $table, int $id): int
    {
        $this->cleanup[] = [$table, $id];

        return $id;
    }

    /** Dispara $n subprocessos sincronizados e devolve os JSONs decodificados. */
    private function runParallel(string $scenario, array $args, int $n = 5): array
    {
        $barrierDir = storage_path('framework/testing/barrier13_'.uniqid());
        mkdir($barrierDir, 0777, true);

        $db = DB::connection()->getConfig();
        $env = [];
        foreach (array_merge($_SERVER, $_ENV) as $k => $v) {
            if (is_scalar($v)) {
                $env[(string) $k] = (string) $v;
            }
        }
        $env = array_merge($env, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) ($db['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($db['port'] ?? 3306),
            'DB_DATABASE' => (string) $db['database'],
            'DB_USERNAME' => (string) $db['username'],
            'DB_PASSWORD' => (string) $db['password'],
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array',
            'BROADCAST_CONNECTION' => 'null',
        ]);

        $processes = [];
        $pipes = [];
        for ($i = 0; $i < $n; $i++) {
            $cmd = [
                PHP_BINARY,
                base_path('tests/Support/concurrency-worker.php'),
                $scenario,
                json_encode($args),
                $barrierDir,
                (string) $i,
            ];
            $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path(), $env);
            $this->assertIsResource($proc, "Falha ao iniciar processo {$i} ({$scenario})");
            $processes[$i] = $proc;
        }

        $deadline = microtime(true) + 30;
        while (count(glob($barrierDir.'/ready_*.signal') ?: []) < $n) {
            if (microtime(true) > $deadline) {
                $this->fail("Subprocessos não atingiram a barreira ({$scenario})");
            }
            usleep(1000);
        }
        touch($barrierDir.'/start.signal');

        $results = [];
        foreach ($processes as $i => $proc) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            fclose($pipes[$i][0]);
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            $exit = proc_close($proc);

            $decoded = json_decode(trim((string) $out), true);
            $this->assertSame(0, $exit, "Processo {$i} ({$scenario}) falhou: ".($err ?: $out));
            $this->assertIsArray($decoded, "Processo {$i} ({$scenario}) sem JSON: {$out} {$err}");
            $this->assertTrue($decoded['ok'] ?? false, "Processo {$i} ({$scenario}): ".json_encode($decoded));
            $results[] = $decoded;
        }

        foreach (glob($barrierDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($barrierDir);

        return $results;
    }

    private function company(): Company
    {
        $company = Company::create([
            'name' => 'Empresa Fase13 '.$this->suffix,
            'status' => 'trial',
            'plan' => 'starter',
            'max_users' => 10,
        ]);
        $this->track('companies', $company->id);

        return $company;
    }

    private function user(UserRole $role, ?int $companyId = null, array $extra = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Usuário Fase13 '.uniqid(),
            'email' => 'fase13.'.uniqid().'@exemplo.com',
            'password' => bcrypt('password'),
            'company_id' => $companyId,
            'role' => $role,
            'is_active' => true,
        ], $extra));
        $this->track('users', $user->id);

        return $user;
    }

    private function instructorWithPayout(): User
    {
        $instructor = $this->user(UserRole::INSTRUCTOR);
        $profile = InstructorProfile::create([
            'user_id' => $instructor->id,
            'slug' => 'instrutor-fase13-'.$this->suffix.'-'.uniqid(),
            'headline' => 'Instrutor Fase 13',
            'onboarding_status' => InstructorProfile::STATUS_APPROVED,
            'commission_rate_bps' => 3000,
            'is_public' => true,
        ]);
        $this->track('instructor_profiles', $profile->id);
        $payout = InstructorPayoutProfile::create([
            'instructor_profile_id' => $profile->id,
            'user_id' => $instructor->id,
            'pix_key_type' => 'email',
            'pix_key' => 'fase13@pix.exemplo.com',
            'pix_key_masked' => InstructorPayoutProfile::maskPixKey('email', 'fase13@pix.exemplo.com'),
            'holder_name' => 'Instrutor Fase 13',
            'status' => 'active',
        ]);
        $this->track('instructor_payout_profiles', $payout->id);

        return $instructor;
    }

    private function independentCourse(User $instructor, int $priceCents = 19900): Course
    {
        $course = Course::create([
            'company_id' => null,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Fase13 '.uniqid(),
            'slug' => 'curso-fase13-'.uniqid(),
            'status' => 'published',
            'ownership_type' => Course::OWNERSHIP_INDEPENDENT,
            'price_cents' => $priceCents,
            'currency' => 'BRL',
            'commission_rate_bps' => 3000,
            'review_status' => Course::REVIEW_APPROVED,
        ]);
        $this->track('courses', $course->id);

        return $course;
    }

    private function paidOrder(User $buyer, Course $course): CourseOrder
    {
        $order = CourseOrder::create([
            'buyer_id' => $buyer->id,
            'course_id' => $course->id,
            'instructor_id' => $course->instructor_id,
            'status' => CourseOrder::STATUS_PAID,
            'amount_cents' => 19900,
            'commission_rate_bps' => 3000,
            'commission_cents' => 5970,
            'instructor_net_cents' => 13930,
            'currency' => 'BRL',
            'external_reference' => 'course_order_'.uniqid(),
            'mp_payment_id' => 'pay-fase13-'.$this->suffix.'-'.uniqid(),
            'paid_at' => now(),
            'payout_status' => CourseOrder::PAYOUT_PENDING,
        ]);
        $this->track('course_orders', $order->id);

        return $order;
    }

    public function test_b2b_payment_webhook_simultaneous_creates_one_invoice_and_one_subscription(): void
    {
        $company = $this->company();
        $paymentId = 'pay-b2b-'.$this->suffix;

        $results = $this->runParallel('webhook-payment', [
            'company_id' => $company->id,
            'payment_id' => $paymentId,
        ]);

        $this->assertSame([200, 200, 200, 200, 200], array_column($results, 'status'));
        $this->assertSame(1, DB::table('invoices')->where('mp_payment_id', $paymentId)->count());
        $this->assertSame(1, DB::table('subscriptions')->where('company_id', $company->id)->where('status', 'active')->count());

        $invoice = DB::table('invoices')->where('mp_payment_id', $paymentId)->first();
        $this->track('invoices', $invoice->id);
        $this->track('subscriptions', $invoice->subscription_id);
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->subscription_id);

        // Repetição sequencial também é no-op: período não estende de novo.
        $periodEnd = DB::table('subscriptions')->where('id', $invoice->subscription_id)->value('current_period_end');
        $this->runParallel('webhook-payment', [
            'company_id' => $company->id,
            'payment_id' => $paymentId,
        ], 1);
        $this->assertSame($periodEnd, DB::table('subscriptions')->where('id', $invoice->subscription_id)->value('current_period_end'));
    }

    public function test_preapproval_webhook_simultaneous_creates_one_subscription(): void
    {
        $company = $this->company();
        $preapprovalId = 'pre-fase13-'.$this->suffix;

        $this->runParallel('webhook-preapproval', [
            'company_id' => $company->id,
            'preapproval_id' => $preapprovalId,
        ]);

        $this->assertSame(1, DB::table('subscriptions')->where('mp_preapproval_id', $preapprovalId)->count());
        $sub = DB::table('subscriptions')->where('mp_preapproval_id', $preapprovalId)->first();
        $this->track('subscriptions', $sub->id);
    }

    public function test_track_certificate_simultaneous_issues_one(): void
    {
        $company = $this->company();
        $instructor = $this->user(UserRole::INSTRUCTOR, $company->id);
        $student = $this->user(UserRole::STUDENT, $company->id);

        $course = Course::create([
            'company_id' => $company->id,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Trilha Fase13 '.uniqid(),
            'slug' => 'trilha-fase13-'.uniqid(),
            'status' => 'published',
        ]);
        $this->track('courses', $course->id);

        $enrollment = Enrollment::create([
            'company_id' => $company->id,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'completed',
            'progress_percent' => 100,
            'completed_at' => now(),
        ]);
        $this->track('enrollments', $enrollment->id);

        $track = LearningTrack::create([
            'company_id' => $company->id,
            'title' => 'Trilha Fase13 '.$this->suffix,
            'slug' => 'trilha-fase13-'.$this->suffix,
            'certificate_enabled' => true,
        ]);
        $this->track('learning_tracks', $track->id);
        DB::table('track_courses')->insert([
            'track_id' => $track->id,
            'course_id' => $course->id,
            'order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $trackEnrollment = TrackEnrollment::create([
            'company_id' => $company->id,
            'user_id' => $student->id,
            'track_id' => $track->id,
            'status' => 'completed',
            'progress_percent' => 100,
            'completed_at' => now(),
        ]);
        $this->track('track_enrollments', $trackEnrollment->id);

        $results = $this->runParallel('track-certificate', [
            'track_enrollment_id' => $trackEnrollment->id,
        ]);

        $ids = array_unique(array_column($results, 'certificate_id'));
        $this->assertCount(1, $ids);
        $this->assertSame(1, DB::table('certificates')->where('track_enrollment_id', $trackEnrollment->id)->count());
        $this->track('certificates', (int) reset($ids));
    }

    public function test_payout_settlement_double_click_registers_once(): void
    {
        $instructor = $this->instructorWithPayout();
        $buyer = $this->user(UserRole::STUDENT);
        $course = $this->independentCourse($instructor);
        $order = $this->paidOrder($buyer, $course);

        $results = $this->runParallel('payout', ['order_id' => $order->id]);

        $this->assertSame(1, count(array_filter(array_column($results, 'paid'))));
        $fresh = CourseOrder::findOrFail($order->id);
        $this->assertSame(CourseOrder::PAYOUT_PAID, $fresh->payout_status);
        $this->assertMatchesRegularExpression('/^pix-ref-\d$/', (string) $fresh->payout_reference);
    }

    public function test_refund_double_click_calls_provider_once(): void
    {
        $instructor = $this->instructorWithPayout();
        $buyer = $this->user(UserRole::STUDENT);
        $course = $this->independentCourse($instructor);
        $order = $this->paidOrder($buyer, $course);

        $counter = storage_path('framework/testing/refund-counter-'.uniqid().'.txt');
        $results = $this->runParallel('refund', [
            'buyer_id' => $buyer->id,
            'order_id' => $order->id,
            'counter_file' => $counter,
        ]);

        $this->assertSame(['refunded'], array_values(array_unique(array_column($results, 'status'))));
        $calls = file_exists($counter) ? count(file($counter)) : 0;
        @unlink($counter);
        $this->assertSame(1, $calls, 'Provedor de reembolso deve ser chamado uma vez só');
        $this->assertSame(CourseOrder::STATUS_REFUNDED, CourseOrder::findOrFail($order->id)->status);
    }

    public function test_checkout_double_click_creates_one_pending_order(): void
    {
        $instructor = $this->instructorWithPayout();
        $buyer = $this->user(UserRole::STUDENT);
        $course = $this->independentCourse($instructor);

        $results = $this->runParallel('checkout', [
            'buyer_id' => $buyer->id,
            'course_id' => $course->id,
        ]);

        $ids = array_unique(array_column($results, 'order_id'));
        $this->assertCount(1, $ids);
        $this->assertSame(1, CourseOrder::where('buyer_id', $buyer->id)->where('course_id', $course->id)->count());
        $this->track('course_orders', (int) reset($ids));
    }

    public function test_free_enrollment_double_click_creates_one_enrollment(): void
    {
        $instructor = $this->instructorWithPayout();
        $buyer = $this->user(UserRole::STUDENT);
        $course = $this->independentCourse($instructor, 0);

        $results = $this->runParallel('enroll-free', [
            'buyer_id' => $buyer->id,
            'course_id' => $course->id,
        ]);

        $ids = array_unique(array_column($results, 'enrollment_id'));
        $this->assertCount(1, $ids);
        $this->assertSame(1, Enrollment::withoutGlobalScopes()->where('user_id', $buyer->id)->where('course_id', $course->id)->count());
        $this->track('enrollments', (int) reset($ids));
    }

    public function test_intervention_email_simultaneous_sends_once(): void
    {
        $instructor = $this->instructorWithPayout();
        $student = $this->user(UserRole::STUDENT, null, [
            'notification_preferences' => ['email_interventions' => true],
        ]);
        $course = $this->independentCourse($instructor);
        $enrollment = Enrollment::create([
            'company_id' => null,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'progress_percent' => 10,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->track('enrollments', $enrollment->id);

        $intervention = AiIntervention::create([
            'company_id' => null,
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'instructor_id' => $instructor->id,
            'context_type' => 'independent',
            'dedupe_key' => 'fase13-email-'.$this->suffix,
            'kind' => 'auto',
            'message' => 'Continue de onde parou.',
            'status' => 'pending',
            'delivered_at' => now(),
        ]);
        $this->track('ai_interventions', $intervention->id);

        $counter = storage_path('framework/testing/email-counter-'.uniqid().'.txt');
        $results = $this->runParallel('intervention-email', [
            'intervention_id' => $intervention->id,
            'counter_file' => $counter,
        ]);

        $this->assertSame(1, array_sum(array_column($results, 'sent')));
        $calls = file_exists($counter) ? count(file($counter)) : 0;
        @unlink($counter);
        $this->assertSame(1, $calls);
        $this->assertNotNull(AiIntervention::withoutGlobalScopes()->findOrFail($intervention->id)->email_sent_at);
    }

    public function test_evasion_job_simultaneous_does_not_duplicate_scores(): void
    {
        $company = $this->company();
        $instructor = $this->user(UserRole::INSTRUCTOR, $company->id);
        $student = $this->user(UserRole::STUDENT, $company->id);
        $course = Course::create([
            'company_id' => $company->id,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Evasão Fase13 '.uniqid(),
            'slug' => 'evasao-fase13-'.uniqid(),
            'status' => 'published',
        ]);
        $this->track('courses', $course->id);
        $enrollment = Enrollment::create([
            'company_id' => $company->id,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'progress_percent' => 5,
            'enrolled_at' => now()->subDays(30),
        ]);
        $this->track('enrollments', $enrollment->id);

        $this->runParallel('evasion-job', [], 3);

        $scores = DB::table('risk_scores')->where('enrollment_id', $enrollment->id)->get();
        $this->assertGreaterThanOrEqual(1, $scores->count());
        $this->assertSame(
            $scores->count(),
            $scores->pluck('dedupe_key')->unique()->count(),
            'Score duplicado na mesma janela'
        );
        foreach ($scores as $score) {
            $this->track('risk_scores', $score->id);
        }
        foreach (DB::table('ai_interventions')->where('enrollment_id', $enrollment->id)->pluck('id') as $id) {
            $this->track('ai_interventions', $id);
        }
    }
}
