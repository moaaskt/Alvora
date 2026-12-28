<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $nullableCompanyTables = [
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
    ];

    public function up(): void
    {
        Schema::create('instructor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('headline')->nullable();
            $table->json('specialties')->nullable();
            $table->string('website_url')->nullable();
            $table->string('onboarding_status')->default('pending')->index();
            $table->unsignedSmallInteger('commission_rate_bps')->default(3000);
            $table->boolean('is_public')->default(false)->index();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });

        foreach ($this->nullableCompanyTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['company_id']);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable()->change();
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            });
        }

        Schema::table('courses', function (Blueprint $table) {
            $table->string('ownership_type')->default('corporate')->after('company_id')->index();
            $table->unsignedInteger('price_cents')->default(0)->after('status');
            $table->char('currency', 3)->default('BRL')->after('price_cents');
            $table->unsignedSmallInteger('commission_rate_bps')->nullable()->after('currency');
            $table->string('review_status')->default('not_required')->after('commission_rate_bps')->index();
            $table->foreignId('reviewed_by_id')->nullable()->after('review_status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by_id');
            $table->text('review_notes')->nullable()->after('reviewed_at');
            $table->index(['ownership_type', 'status', 'review_status'], 'courses_ownership_status_review_idx');
            $table->index(['instructor_id', 'ownership_type'], 'courses_instructor_ownership_idx');
        });

        DB::table('courses')
            ->whereNotNull('company_id')
            ->update([
                'ownership_type' => 'corporate',
                'review_status' => 'not_required',
            ]);

        DB::table('courses')
            ->whereNull('company_id')
            ->update([
                'ownership_type' => 'independent',
                'review_status' => 'pending',
            ]);
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropIndex('courses_ownership_status_review_idx');
            $table->dropIndex('courses_instructor_ownership_idx');
            $table->dropForeign(['reviewed_by_id']);
            $table->dropColumn([
                'ownership_type',
                'price_cents',
                'currency',
                'commission_rate_bps',
                'review_status',
                'reviewed_by_id',
                'reviewed_at',
                'review_notes',
            ]);
        });

        foreach (array_reverse($this->nullableCompanyTables) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['company_id']);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable(false)->change();
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            });
        }

        Schema::dropIfExists('instructor_profiles');
    }
};
