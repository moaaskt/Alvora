<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onda 1 do pós-roadmap — snapshot do cupom no pedido.
 * amount_cents continua sendo o valor efetivamente pago (é ele que o
 * webhook confere); o snapshot guarda código/desconto/valor original pra
 * extrato e auditoria mesmo se o cupom mudar ou sumir depois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_orders', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('instructor_id')
                ->constrained('coupons')->nullOnDelete();
            $table->string('coupon_code_snapshot', 40)->nullable()->after('coupon_id');
            $table->unsignedInteger('discount_cents')->default(0)->after('coupon_code_snapshot');
            $table->unsignedInteger('original_amount_cents')->nullable()->after('discount_cents');

            $table->index(['coupon_id', 'status']);
            $table->index(['buyer_id', 'coupon_id']);
        });
    }

    public function down(): void
    {
        Schema::table('course_orders', function (Blueprint $table) {
            $table->dropForeign(['coupon_id']);
            $table->dropColumn(['coupon_id', 'coupon_code_snapshot', 'discount_cents', 'original_amount_cents']);
        });
    }
};
