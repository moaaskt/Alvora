<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class TenantScope implements Scope
{
    /** Tabelas que também existem no contexto independente (company_id nulo). */
    private const INDEPENDENT_CAPABLE_TABLES = [
        'courses',
        'modules',
        'lessons',
        'lesson_attachments',
        'enrollments',
        'lesson_progress',
        'lesson_notes',
        'quizzes',
        'quiz_questions',
        'quiz_attempts',
        'certificates',
        'certificate_templates',
    ];

    /**
     * Apply the scope to a given Eloquent query builder.
     * D-01: Transparent tenant filtering by session company_id.
     * D-03: admin_alvora bypasses tenant isolation completely.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (!Auth::hasUser()) {
            return;
        }

        $user = Auth::user();

        // D-03: admin_alvora has unrestricted global visibility
        if (method_exists($user, 'isAlvoraAdmin') && $user->isAlvoraAdmin()) {
            return;
        }

        $table = $model->getTable();
        $independentCapable = in_array($table, self::INDEPENDENT_CAPABLE_TABLES, true);

        // Fase 11: template global (sem empresa e sem dono) nunca aparece em
        // consulta de tenant/instrutor — só via resolver sem scope.
        if ($table === 'certificate_templates') {
            $builder->where(function (Builder $query) use ($user) {
                $query->where('certificate_templates.owner_user_id', $user->id)
                    ->when(! empty($user->company_id), fn (Builder $sub) => $sub
                        ->orWhere('certificate_templates.company_id', $user->company_id));
            });

            return;
        }

        if (!empty($user->company_id)) {
            if ($independentCapable) {
                // Tenant corporativo + contexto independente. A visibilidade
                // fina (autor/publicado/matriculado) continua nas policies e
                // no CourseAccessScope; aqui só não vazamos outro tenant.
                $builder->where(function (Builder $query) use ($table, $user) {
                    $query->where($table . '.company_id', $user->company_id)
                        ->orWhereNull($table . '.company_id');
                });
            } else {
                $builder->where($table . '.company_id', $user->company_id);
            }
        } elseif ($independentCapable) {
            // Instrutor/aluno sem empresa só enxerga o contexto independente.
            $builder->whereNull($table . '.company_id');
        } else {
            $builder->whereRaw('1 = 0');
        }
    }
}
