<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table): void {
            $table->string('scheduling_type')->nullable();
            $table->string('status')->default('confirmed');
            $table->dateTime('received_at')->nullable();
            $table->dateTime('deadline_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('result_communicated_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('platform')->nullable();
            $table->text('meeting_url')->nullable();

            $table->index('scheduling_type');
            $table->index('status');
            $table->index('deadline_at');
        });

        DB::table('interviews')
            ->whereNotNull('interview_at')
            ->update([
                'scheduling_type' => 'scheduled',
            ]);

        DB::table('interviews')
            ->where('result', 'pending')
            ->update([
                'status' => 'confirmed',
            ]);

        DB::table('interviews')
            ->where('result', 'waiting_feedback')
            ->update([
                'status' => 'waiting_feedback',
                'result' => 'pending',
            ]);

        DB::table('interviews')
            ->whereIn('result', ['passed', 'rejected'])
            ->update([
                'status' => 'finished',
            ]);

        DB::table('interviews')
            ->where('result', 'cancelled')
            ->update([
                'status' => 'cancelled',
                'result' => 'pending',
            ]);
    }

    public function down(): void
    {
        DB::table('interviews')
            ->where('status', 'waiting_feedback')
            ->update([
                'result' => 'waiting_feedback',
            ]);

        DB::table('interviews')
            ->where('status', 'cancelled')
            ->update([
                'result' => 'cancelled',
            ]);

        Schema::table('interviews', function (Blueprint $table): void {
            $table->dropIndex(['scheduling_type']);
            $table->dropIndex(['status']);
            $table->dropIndex(['deadline_at']);

            $table->dropColumn([
                'scheduling_type',
                'status',
                'received_at',
                'deadline_at',
                'started_at',
                'finished_at',
                'result_communicated_at',
                'cancelled_at',
                'platform',
                'meeting_url',
            ]);
        });
    }
};
