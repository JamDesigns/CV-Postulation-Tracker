<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_application_events', function (Blueprint $table): void {
            $table->foreignId('technical_assessment_id')
                ->nullable()
                ->constrained('technical_assessments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_application_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('technical_assessment_id');
        });
    }
};
