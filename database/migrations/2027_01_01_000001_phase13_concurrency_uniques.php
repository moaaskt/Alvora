<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 13 — uniques que faltavam pra concorrência ser garantida no banco:
 *
 * 1. `subscriptions.mp_preapproval_id` único: notificações simultâneas de
 *    preapproval não duplicam assinatura (antes era só index).
 * 2. `course_orders.pending_key` único: no máximo UM pedido pendente por
 *    comprador+curso (`pending_key = "buyer:course"` enquanto pendente,
 *    nulo nos demais estados — nulo não colide em índice único nem no
 *    MySQL nem no SQLite). Checkout duplo reaproveita o mesmo pedido.
 *
 * Duplicados pré-existentes são saneados antes do unique: preapproval
 * repetido mantém o registro mais antigo e anula os demais; pedidos
 * pendentes repetidos mantêm o mais recente e cancelam os antigos
 * (nenhum foi pago — pedido pago nunca está pendente).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 0. Reparo (Fase 13): em bases que migraram a Fase 11 em MySQL, a
        // unique rígida certificates(user_id, course_id) sobreviveu porque
        // sustentava as FKs — reemissão de certificado quebrava. Índices
        // simples de apoio primeiro, depois o drop.
        $certificateIndexes = collect(Schema::getIndexes('certificates'))->pluck('name');
        if ($certificateIndexes->contains('certificates_user_id_course_id_unique')) {
            Schema::table('certificates', function (Blueprint $table) use ($certificateIndexes) {
                if (! $certificateIndexes->contains('certificates_user_id_index')) {
                    $table->index('user_id', 'certificates_user_id_index');
                }
                if (! $certificateIndexes->contains('certificates_course_id_index')) {
                    $table->index('course_id', 'certificates_course_id_index');
                }
            });
            Schema::table('certificates', function (Blueprint $table) {
                $table->dropUnique('certificates_user_id_course_id_unique');
            });
        }

        // 1. Preapproval duplicado: mantém o mais antigo.
        $duplicates = DB::table('subscriptions')
            ->select('mp_preapproval_id')
            ->whereNotNull('mp_preapproval_id')
            ->groupBy('mp_preapproval_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('mp_preapproval_id');

        foreach ($duplicates as $preapprovalId) {
            $keepId = DB::table('subscriptions')
                ->where('mp_preapproval_id', $preapprovalId)
                ->min('id');

            DB::table('subscriptions')
                ->where('mp_preapproval_id', $preapprovalId)
                ->where('id', '!=', $keepId)
                ->update(['mp_preapproval_id' => null]);
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unique('mp_preapproval_id', 'subscriptions_mp_preapproval_unique');
        });

        // 2. Pedido pendente único por comprador+curso.
        Schema::table('course_orders', function (Blueprint $table) {
            $table->string('pending_key')->nullable()->after('status');
        });

        $pendingGroups = DB::table('course_orders')
            ->select('buyer_id', 'course_id')
            ->where('status', 'pending')
            ->groupBy('buyer_id', 'course_id')
            ->get();

        foreach ($pendingGroups as $group) {
            $keepId = DB::table('course_orders')
                ->where('buyer_id', $group->buyer_id)
                ->where('course_id', $group->course_id)
                ->where('status', 'pending')
                ->max('id');

            DB::table('course_orders')
                ->where('buyer_id', $group->buyer_id)
                ->where('course_id', $group->course_id)
                ->where('status', 'pending')
                ->where('id', '!=', $keepId)
                ->update(['status' => 'cancelled', 'updated_at' => now()]);

            DB::table('course_orders')
                ->where('id', $keepId)
                ->update(['pending_key' => $group->buyer_id.':'.$group->course_id]);
        }

        Schema::table('course_orders', function (Blueprint $table) {
            $table->unique('pending_key', 'course_orders_pending_unique');
        });
    }

    public function down(): void
    {
        Schema::table('course_orders', function (Blueprint $table) {
            $table->dropUnique('course_orders_pending_unique');
            $table->dropColumn('pending_key');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropUnique('subscriptions_mp_preapproval_unique');
        });
    }
};
