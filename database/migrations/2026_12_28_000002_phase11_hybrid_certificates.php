<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 11 — certificados híbridos com ciclo de vida.
 *
 * Um certificado válido por matrícula/conclusão (active_key), histórico de
 * revogados/substituídos preservado, emissor híbrido (empresa, instrutor ou
 * plataforma) e configuração simples por curso/trilha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('certificate_templates', 'owner_user_id')) {
                $table->foreignId('owner_user_id')->nullable()->after('company_id')
                    ->constrained('users')->nullOnDelete();
                $table->index(['owner_user_id', 'status']);
            }
        });

        Schema::table('courses', function (Blueprint $table) {
            if (! Schema::hasColumn('courses', 'certificate_enabled')) {
                $table->boolean('certificate_enabled')->default(true);
            }
            if (! Schema::hasColumn('courses', 'certificate_template_id')) {
                $table->foreignId('certificate_template_id')->nullable()
                    ->constrained('certificate_templates')->nullOnDelete();
            }
            if (! Schema::hasColumn('courses', 'certificate_workload_minutes')) {
                $table->unsignedInteger('certificate_workload_minutes')->nullable();
            }
            if (! Schema::hasColumn('courses', 'certificate_issuer_name')) {
                $table->string('certificate_issuer_name')->nullable();
            }
        });

        Schema::table('learning_tracks', function (Blueprint $table) {
            if (! Schema::hasColumn('learning_tracks', 'certificate_enabled')) {
                $table->boolean('certificate_enabled')->default(true);
            }
            if (! Schema::hasColumn('learning_tracks', 'certificate_template_id')) {
                $table->foreignId('certificate_template_id')->nullable()
                    ->constrained('certificate_templates')->nullOnDelete();
            }
        });

        Schema::table('certificates', function (Blueprint $table) {
            if (! Schema::hasColumn('certificates', 'enrollment_id')) {
                $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            }
            if (! Schema::hasColumn('certificates', 'course_order_id')) {
                $table->foreignId('course_order_id')->nullable()->constrained('course_orders')->nullOnDelete();
            }
            if (! Schema::hasColumn('certificates', 'learning_track_id')) {
                $table->foreignId('learning_track_id')->nullable()->constrained('learning_tracks')->nullOnDelete();
            }
            if (! Schema::hasColumn('certificates', 'track_enrollment_id')) {
                $table->foreignId('track_enrollment_id')->nullable()->constrained('track_enrollments')->nullOnDelete();
            }
            if (! Schema::hasColumn('certificates', 'status')) {
                $table->string('status', 32)->default('issued')->index();
            }
            if (! Schema::hasColumn('certificates', 'active_key')) {
                $table->unsignedTinyInteger('active_key')->nullable()->default(1);
            }
            if (! Schema::hasColumn('certificates', 'issuer_type')) {
                $table->string('issuer_type', 32)->nullable();
            }
            if (! Schema::hasColumn('certificates', 'issuer_name')) {
                $table->string('issuer_name')->nullable();
            }
            if (! Schema::hasColumn('certificates', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable();
            }
            if (! Schema::hasColumn('certificates', 'revoked_by_id')) {
                $table->foreignId('revoked_by_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('certificates', 'revocation_reason')) {
                $table->string('revocation_reason')->nullable();
            }
            if (! Schema::hasColumn('certificates', 'superseded_by_id')) {
                $table->foreignId('superseded_by_id')->nullable()->constrained('certificates')->nullOnDelete();
            }
        });

        // Certificado de trilha não tem curso; curso independente não tem empresa.
        Schema::table('certificates', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->change();
            $table->foreignId('course_id')->nullable()->change();
        });

        // Sai a unicidade rígida aluno+curso; entra um válido por matrícula.
        // Fase 13: no MySQL o índice único também sustenta as FKs de
        // user_id/course_id, então o drop falhava em silêncio (try/catch) e
        // a reemissão quebrava só em MySQL. Índices simples primeiro.
        Schema::table('certificates', function (Blueprint $table) {
            $table->index('user_id', 'certificates_user_id_index');
            $table->index('course_id', 'certificates_course_id_index');
        });
        try {
            Schema::table('certificates', function (Blueprint $table) {
                $table->dropUnique(['user_id', 'course_id']);
            });
        } catch (\Throwable) {
            // Índice já removido em execução anterior (migration idempotente).
        }

        Schema::table('certificates', function (Blueprint $table) {
            $table->unique(['enrollment_id', 'active_key'], 'certificates_one_valid_per_enrollment');
            // Um válido por aluno+curso mesmo sem enrollment_id (legado/concorrência);
            // revogado/substituído tem active_key nulo e vira histórico.
            $table->unique(['user_id', 'course_id', 'active_key'], 'certificates_one_valid_per_user_course');
            $table->unique(['track_enrollment_id', 'active_key'], 'certificates_one_valid_per_track_enrollment');
            $table->index(['user_id', 'status']);
            $table->index(['course_id', 'status']);
        });

        // Backfill: existentes viram issued, ligados à matrícula e ao emissor.
        DB::table('certificates')->whereNull('status')->update(['status' => 'issued']);
        DB::table('certificates')->where('status', 'issued')->whereNull('active_key')->update(['active_key' => 1]);

        foreach (DB::table('certificates')->whereNull('enrollment_id')->whereNotNull('course_id')->get() as $certificate) {
            $enrollment = DB::table('enrollments')
                ->where('user_id', $certificate->user_id)
                ->where('course_id', $certificate->course_id)
                ->first();

            $companyName = $certificate->company_id
                ? DB::table('companies')->where('id', $certificate->company_id)->value('name')
                : null;

            DB::table('certificates')->where('id', $certificate->id)->update([
                'enrollment_id' => $enrollment?->id,
                'course_order_id' => $enrollment?->course_order_id ?? null,
                'issuer_type' => $certificate->issuer_type ?? ($certificate->company_id ? 'company' : 'platform'),
                'issuer_name' => $certificate->issuer_name ?? $companyName ?? 'Alvora',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropUnique('certificates_one_valid_per_enrollment');
            // Fase 13: este unique faltava no down() e ficava órfão no rollback.
            $table->dropUnique('certificates_one_valid_per_user_course');
            $table->dropUnique('certificates_one_valid_per_track_enrollment');
            $table->dropConstrainedForeignId('enrollment_id');
            $table->dropConstrainedForeignId('course_order_id');
            $table->dropConstrainedForeignId('learning_track_id');
            $table->dropConstrainedForeignId('track_enrollment_id');
            $table->dropConstrainedForeignId('revoked_by_id');
            $table->dropConstrainedForeignId('superseded_by_id');
            $table->dropColumn(['status', 'active_key', 'issuer_type', 'issuer_name', 'revoked_at', 'revocation_reason']);
        });

        Schema::table('learning_tracks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('certificate_template_id');
            $table->dropColumn('certificate_enabled');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('certificate_template_id');
            $table->dropColumn(['certificate_enabled', 'certificate_workload_minutes', 'certificate_issuer_name']);
        });

        Schema::table('certificate_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
        });
    }
};
