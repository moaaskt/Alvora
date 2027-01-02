<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onda 1 do pós-roadmap — cupons de desconto.
 * Dono: plataforma (instructor_id nulo) ou instrutor (só vale nos cursos
 * dele). used_count é a reserva atômica feita na criação do pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique(); // sempre maiúsculas, sem espaços
            $table->foreignId('instructor_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('discount_type', 10); // percent | fixed
            // percent: 1..90 (por cento). fixed: valor em centavos.
            $table->unsignedInteger('discount_value');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable(); // nulo = sem limite total
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['instructor_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
