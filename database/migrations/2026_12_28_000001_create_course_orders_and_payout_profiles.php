<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instructor_payout_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_profile_id')->unique()->constrained('instructor_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('pix_key_type', 20); // cpf, cnpj, email, phone, random
            // Chave Pix criptografada em repouso (cast encrypted, APP_KEY).
            $table->text('pix_key');
            $table->string('pix_key_masked', 80);
            $table->string('holder_name');
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });

        Schema::create('course_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->string('status', 20)->default('pending')->index(); // pending, paid, failed, cancelled, refunded
            $table->unsignedInteger('amount_cents');
            $table->unsignedSmallInteger('commission_rate_bps');
            $table->unsignedInteger('commission_cents');
            $table->unsignedInteger('instructor_net_cents');
            $table->char('currency', 3)->default('BRL');
            $table->string('payment_provider', 30)->default('mercado_pago');
            $table->string('mp_preference_id')->nullable();
            $table->string('mp_payment_id')->nullable()->unique();
            $table->string('payment_method')->nullable();
            $table->string('external_reference')->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('payout_status', 20)->default('pending')->index(); // pending, paid, not_applicable
            $table->timestamp('payout_paid_at')->nullable();
            $table->string('payout_reference')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index(['instructor_id', 'status']);
            $table->index(['course_id', 'status']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('source', 20)->default('corporate')->index(); // corporate, purchase, free
            $table->foreignId('course_order_id')->nullable()->unique()->constrained('course_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign(['course_order_id']);
            $table->dropColumn(['source', 'course_order_id']);
        });

        Schema::dropIfExists('course_orders');
        Schema::dropIfExists('instructor_payout_profiles');
    }
};
