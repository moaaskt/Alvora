<?php

/**
 * Fase 13 — trabalhador multi-processo dos testes de concorrência.
 *
 * Uso: php tests/Support/concurrency-worker.php <cenario> <json> <barrierDir> <idx>
 * Sinaliza prontidão, aguarda a largada simultânea e executa o cenário
 * contra o mesmo MySQL do teste pai, devolvendo JSON em stdout.
 */

[$script, $scenario, $json, $barrierDir, $idx] = $argv + [null, '', '{}', '', '0'];
$args = json_decode($json, true) ?: [];

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\Api\MercadoPagoWebhookController;
use App\Jobs\CalculateEvasionRiskJob;
use App\Models\AiIntervention;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\TrackEnrollment;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\CourseOrderService;
use App\Services\EvasionInterventionService;
use App\Services\EvasionRiskCalculatorService;
use App\Services\MercadoPagoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Mercado Pago falso: sem rede, com contadores em arquivo compartilhado. */
$fakeMp = new class($args) extends MercadoPagoService
{
    public function __construct(private array $args) {}

    public function validateSignature(?string $xSignature, ?string $xRequestId, ?string $dataId): bool
    {
        return true;
    }

    public function getPayment(string $paymentId): ?array
    {
        return [
            'id' => $paymentId,
            'status' => 'approved',
            'transaction_amount' => 1290.00,
            'payment_method_id' => 'pix',
            'external_reference' => 'company_'.$this->args['company_id'].'_plan_pro',
        ];
    }

    public function getPreapproval(string $preapprovalId): ?array
    {
        return [
            'id' => $preapprovalId,
            'status' => 'authorized',
            'external_reference' => 'company_'.$this->args['company_id'].'_plan_pro',
        ];
    }

    public function refundPayment(string $paymentId): array
    {
        if (! empty($this->args['counter_file'])) {
            file_put_contents($this->args['counter_file'], "refund\n", FILE_APPEND | LOCK_EX);
        }
        usleep(150000); // janela pra corrida acontecer de verdade

        return ['id' => 'refund-'.$paymentId, 'status' => 'approved'];
    }

    public function createCourseCheckoutPreference(CourseOrder $order, Course $course, User $buyer): array
    {
        return ['id' => 'pref-'.$order->id, 'init_point' => 'https://example.test/checkout/'.$order->id];
    }
};

app()->instance(MercadoPagoService::class, $fakeMp);

// Barreira de largada: todos prontos, depois todos juntos.
touch($barrierDir.'/ready_'.$idx.'.signal');
$deadline = microtime(true) + 20;
while (! file_exists($barrierDir.'/start.signal')) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "timeout na barreira\n");
        exit(2);
    }
    usleep(200);
}

try {
    $result = match ($scenario) {
        'webhook-payment' => (function () use ($args, $fakeMp) {
            $controller = new MercadoPagoWebhookController($fakeMp, new CourseOrderService($fakeMp));
            $request = Request::create('/api/webhooks/mercadopago', 'POST', [
                'type' => 'payment',
                'data' => ['id' => $args['payment_id']],
            ]);
            $response = $controller->handle($request);

            return ['status' => $response->getStatusCode()];
        })(),
        'webhook-preapproval' => (function () use ($args, $fakeMp) {
            $controller = new MercadoPagoWebhookController($fakeMp, new CourseOrderService($fakeMp));
            $request = Request::create('/api/webhooks/mercadopago', 'POST', [
                'type' => 'subscription_preapproval',
                'data' => ['id' => $args['preapproval_id']],
            ]);
            $response = $controller->handle($request);

            return ['status' => $response->getStatusCode()];
        })(),
        'track-certificate' => (function () use ($args) {
            $trackEnrollment = TrackEnrollment::withoutGlobalScopes()->findOrFail($args['track_enrollment_id']);
            $certificate = app(CertificateService::class)->issueTrackIfEligible($trackEnrollment);

            return ['certificate_id' => $certificate?->id];
        })(),
        'payout' => (function () use ($args, $idx, $fakeMp) {
            $service = new CourseOrderService($fakeMp);
            $paid = $service->markPayoutPaid((int) $args['order_id'], 'pix-ref-'.$idx);

            return ['paid' => $paid];
        })(),
        'refund' => (function () use ($args, $fakeMp) {
            $service = new CourseOrderService($fakeMp);
            $buyer = User::withoutGlobalScopes()->findOrFail($args['buyer_id']);
            $order = CourseOrder::findOrFail($args['order_id']);
            $refunded = $service->requestRefund($buyer, $order);

            return ['status' => $refunded->status];
        })(),
        'checkout' => (function () use ($args, $fakeMp) {
            $service = new CourseOrderService($fakeMp);
            $buyer = User::withoutGlobalScopes()->findOrFail($args['buyer_id']);
            $course = Course::withoutGlobalScopes()->findOrFail($args['course_id']);
            $result = $service->startCheckout($buyer, $course);

            return ['order_id' => $result['order']->id];
        })(),
        'enroll-free' => (function () use ($args, $fakeMp) {
            $service = new CourseOrderService($fakeMp);
            $buyer = User::withoutGlobalScopes()->findOrFail($args['buyer_id']);
            $course = Course::withoutGlobalScopes()->findOrFail($args['course_id']);
            $enrollment = $service->enrollFree($buyer, $course);

            return ['enrollment_id' => $enrollment->id];
        })(),
        'intervention-email' => (function () use ($args) {
            Mail::fake();
            $intervention = AiIntervention::withoutGlobalScopes()->findOrFail($args['intervention_id']);
            app(EvasionInterventionService::class)->deliverEmail($intervention);
            $sent = Mail::sent(\App\Mail\InterventionMail::class)->count();
            if ($sent > 0 && ! empty($args['counter_file'])) {
                file_put_contents($args['counter_file'], "email\n", FILE_APPEND | LOCK_EX);
            }

            return ['sent' => $sent];
        })(),
        'evasion-job' => (function () {
            (new CalculateEvasionRiskJob)->handle(app(EvasionRiskCalculatorService::class));

            return ['done' => true];
        })(),
        default => throw new InvalidArgumentException("Cenário desconhecido: {$scenario}"),
    };

    echo json_encode(['ok' => true] + $result)."\n";
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e).': '.$e->getMessage()])."\n";
    exit(1);
}
