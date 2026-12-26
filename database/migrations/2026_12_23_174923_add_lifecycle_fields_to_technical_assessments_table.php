<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technical_assessments', function (Blueprint $table): void {
            $table->dateTime('started_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
        });

        DB::table('technical_assessments')
            ->where('status', 'finished')
            ->where(function ($query): void {
                $query->where('result', 'pending')
                    ->orWhereNull('result');
            })
            ->update([
                'status' => 'completed',
            ]);
    }

    public function down(): void
    {
        DB::table('technical_assessments')
            ->whereIn('status', [
                'completed',
                'waiting_feedback',
            ])
            ->update([
                'status' => 'finished',
            ]);

        Schema::table('technical_assessments', function (Blueprint $table): void {
            $table->dropColumn([
                'started_at',
                'cancelled_at',
            ]);
        });
    }
};
