<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 12 — evasão multi-contexto e idempotência.
 *
 * Score e intervenção passam a ser por matrícula/contexto (corporativo ou
 * independente), com chave de deduplicação única no banco, estado de entrega
 * e medição de retorno. Preferências de notificação do aluno e interruptores
 * da plataforma ganham persistência real.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['risk_scores', 'ai_interventions'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                if (! Schema::hasColumn($table, 'enrollment_id')) {
                    $blueprint->foreignId('enrollment_id')->nullable()->after('user_id')
                        ->constrained('enrollments')->nullOnDelete();
                }
                if (! Schema::hasColumn($table, 'instructor_id')) {
                    $blueprint->foreignId('instructor_id')->nullable()->after('enrollment_id')
                        ->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($table, 'context_type')) {
                    $blueprint->string('context_type', 20)->default('corporate')->after('instructor_id');
                }
                if (! Schema::hasColumn($table, 'dedupe_key')) {
                    $blueprint->string('dedupe_key')->nullable()->unique()->after('context_type');
                }
            });

            // company_id anulável: contexto independente não tem empresa.
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('company_id')->nullable()->change();
            });
        }

        Schema::table('risk_scores', function (Blueprint $table) {
            if (! Schema::hasColumn('risk_scores', 'alerted_at')) {
                $table->timestamp('alerted_at')->nullable();
            }
            $table->index(['enrollment_id', 'calculated_at'], 'risk_scores_enrollment_calc_idx');
            $table->index(['context_type', 'level'], 'risk_scores_context_level_idx');
        });

        Schema::table('ai_interventions', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_interventions', 'kind')) {
                $table->string('kind', 20)->default('auto');
            }
            if (! Schema::hasColumn('ai_interventions', 'sender_id')) {
                $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('ai_interventions', 'delivered_at')) {
                $table->timestamp('delivered_at')->nullable();
            }
            if (! Schema::hasColumn('ai_interventions', 'email_sent_at')) {
                $table->timestamp('email_sent_at')->nullable();
            }
            if (! Schema::hasColumn('ai_interventions', 'returned_at')) {
                $table->timestamp('returned_at')->nullable();
            }
            $table->index(['enrollment_id', 'created_at'], 'ai_interventions_enrollment_idx');
            $table->index(['context_type', 'status'], 'ai_interventions_context_status_idx');
        });

        // Histórico legado é corporativo por construção.
        DB::table('risk_scores')->whereNull('context_type')->update(['context_type' => 'corporate']);
        DB::table('ai_interventions')->whereNull('context_type')->update(['context_type' => 'corporate']);
        DB::table('ai_interventions')->whereNull('delivered_at')->update(['delivered_at' => DB::raw('created_at')]);

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable();
            }
        });

        Schema::table('certificates', function (Blueprint $table) {
            if (! Schema::hasColumn('certificates', 'email_sent_at')) {
                $table->timestamp('email_sent_at')->nullable();
            }
        });

        if (! Schema::hasTable('platform_settings')) {
            Schema::create('platform_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->json('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');

        Schema::table('certificates', function (Blueprint $table) {
            if (Schema::hasColumn('certificates', 'email_sent_at')) {
                $table->dropColumn('email_sent_at');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'notification_preferences')) {
                $table->dropColumn('notification_preferences');
            }
        });

        Schema::table('ai_interventions', function (Blueprint $table) {
            $table->dropIndex('ai_interventions_enrollment_idx');
            $table->dropIndex('ai_interventions_context_status_idx');
            foreach (['kind', 'sender_id', 'delivered_at', 'email_sent_at', 'returned_at'] as $column) {
                if (Schema::hasColumn('ai_interventions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('risk_scores', function (Blueprint $table) {
            $table->dropIndex('risk_scores_enrollment_calc_idx');
            $table->dropIndex('risk_scores_context_level_idx');
            if (Schema::hasColumn('risk_scores', 'alerted_at')) {
                $table->dropColumn('alerted_at');
            }
        });

        foreach (['risk_scores', 'ai_interventions'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                foreach (['dedupe_key', 'context_type', 'instructor_id', 'enrollment_id'] as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $blueprint->dropColumn($column);
                    }
                }
            });
        }
    }
};
