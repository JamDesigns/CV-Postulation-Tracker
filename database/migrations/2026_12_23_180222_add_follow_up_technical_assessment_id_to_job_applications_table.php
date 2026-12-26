<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'DROP INDEX IF EXISTS job_applications_company_title_without_url_unique'
        );

        Schema::table('job_applications', function (Blueprint $table): void {
            $table->foreignId('follow_up_technical_assessment_id')
                ->nullable()
                ->constrained('technical_assessments')
                ->nullOnDelete();
        });

        DB::statement(
            'CREATE INDEX job_applications_follow_up_technical_assessment_id_index
            ON job_applications (follow_up_technical_assessment_id)'
        );

        DB::statement(
            'CREATE UNIQUE INDEX job_applications_company_title_without_url_unique
            ON job_applications (company_id, job_title)
            WHERE job_url IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement(
            'DROP INDEX IF EXISTS job_applications_follow_up_technical_assessment_id_index'
        );

        DB::statement(
            'DROP INDEX IF EXISTS job_applications_company_title_without_url_unique'
        );

        Schema::table('job_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('follow_up_technical_assessment_id');
        });

        DB::statement(
            'CREATE UNIQUE INDEX job_applications_company_title_without_url_unique
            ON job_applications (company_id, job_title)
            WHERE job_url IS NULL'
        );
    }
};
