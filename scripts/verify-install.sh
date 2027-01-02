#!/usr/bin/env bash
# Fase 13 — prova de instalação limpa em MySQL 8.
#
# Sem argumentos: banco vazio -> todas as migrations -> status.
# Com --pre09: base no formato pré-Fase 09 com dado corporativo semeado
# -> migrations 09-13 -> dado preservado conferido (empresa, usuário,
# curso e matrícula continuam lá, com company_id intacto).
#
# Uso:
#   DB_PASSWORD=... ./scripts/verify-install.sh [--pre09]
# Variáveis: DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD
# O banco alvo é DESTRUÍDO (migrate:fresh): use um banco descartável.
set -euo pipefail

export DB_CONNECTION=mysql
export DB_HOST="${DB_HOST:-127.0.0.1}"
export DB_PORT="${DB_PORT:-3307}"
export DB_DATABASE="${DB_DATABASE:-alvora_testing}"
export DB_USERNAME="${DB_USERNAME:-alvora}"
export DB_PASSWORD="${DB_PASSWORD:?Defina DB_PASSWORD}"

if [[ "${1:-}" == "--pre09" ]]; then
  echo "==> Base pré-Fase 09 em ${DB_DATABASE} (migrations anteriores a 2026_12_26)"
  first=1
  for migration in $(ls database/migrations/*.php | sort); do
    name="$(basename "${migration}")"
    if [[ "${name}" > "2026_12_25" ]]; then
      break
    fi
    if [[ ${first} -eq 1 ]]; then
      php artisan migrate:fresh --force --path="${migration}" >/dev/null
      first=0
    else
      php artisan migrate --force --path="${migration}" >/dev/null
    fi
  done

  echo "==> Semeando dado corporativo no formato antigo"
  php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $db = Illuminate\Support\Facades\DB::class;
    $companyId = $db::table("companies")->insertGetId(["name" => "Empresa Pre09", "status" => "active", "plan" => "pro", "max_users" => 50, "created_at" => now(), "updated_at" => now()]);
    $instructorId = $db::table("users")->insertGetId(["name" => "Instrutor Pre09", "email" => "instrutor@pre09.test", "password" => bcrypt("password"), "company_id" => $companyId, "role" => "instructor", "created_at" => now(), "updated_at" => now()]);
    $studentId = $db::table("users")->insertGetId(["name" => "Aluno Pre09", "email" => "aluno@pre09.test", "password" => bcrypt("password"), "company_id" => $companyId, "role" => "student", "created_at" => now(), "updated_at" => now()]);
    $courseId = $db::table("courses")->insertGetId(["company_id" => $companyId, "instructor_id" => $instructorId, "title" => "Curso Pre09", "slug" => "curso-pre09", "status" => "published", "created_at" => now(), "updated_at" => now()]);
    $db::table("enrollments")->insert(["company_id" => $companyId, "user_id" => $studentId, "course_id" => $courseId, "status" => "active", "progress_percent" => 40, "created_at" => now(), "updated_at" => now()]);
    echo "semeado: company={$companyId} course={$courseId}\n";
  '

  echo "==> Migrando 09-13 sobre a base com dados"
  time php artisan migrate --force

  echo "==> Conferindo dado preservado"
  php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $db = Illuminate\Support\Facades\DB::class;
    $checks = [
      "empresa" => $db::table("companies")->where("name", "Empresa Pre09")->count() === 1,
      "usuarios" => $db::table("users")->whereIn("email", ["instrutor@pre09.test", "aluno@pre09.test"])->count() === 2,
      "curso com company_id" => $db::table("courses")->where("slug", "curso-pre09")->whereNotNull("company_id")->count() === 1,
      "matricula 40%" => $db::table("enrollments")->where("progress_percent", 40)->count() === 1,
    ];
    foreach ($checks as $name => $ok) {
      echo ($ok ? "OK  " : "FALHOU  ") . $name . "\n";
      if (! $ok) exit(1);
    }
  '
  echo "Cenário pré-09 OK: migrations 09-13 preservaram o dado corporativo."
  exit 0
fi

echo "==> Instalação limpa: migrate:fresh em ${DB_DATABASE}"
time php artisan migrate:fresh --force
php artisan migrate:status | tail -5
echo "Instalação limpa OK."
