<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technical_assessment_events', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('technical_assessment_id')
                ->constrained('technical_assessments')
                ->cascadeOnDelete();

            $table->string('type');
            $table->dateTime('occurred_at');

            $table->string('status_from')->nullable();
            $table->string('status_to')->nullable();

            $table->string('result_from')->nullable();
            $table->string('result_to')->nullable();

            $table->json('changes')->nullable();
            $table->longText('notes')->nullable();

            $table->timestamps();

            $table->index(['technical_assessment_id', 'occurred_at']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technical_assessment_events');
    }
};
