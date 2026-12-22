<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Concerns\HasTransactionalPersistence;
use App\Services\ApplicationTimelineService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TechnicalAssessment extends Model
{
    use HasTransactionalPersistence;

    protected $fillable = [
        'job_application_id',
        'test_type',
        'modality',
        'direction',
        'status',
        'result',
        'received_at',
        'scheduled_at',
        'deadline_at',
        'finished_at',
        'result_communicated_at',
        'source_url',
        'delivery_url',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'test_type' => TechnicalAssessmentType::class,
            'modality' => TechnicalAssessmentModality::class,
            'direction' => TechnicalAssessmentDirection::class,
            'status' => TechnicalAssessmentStatus::class,
            'result' => TechnicalAssessmentResult::class,
            'received_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'deadline_at' => 'datetime',
            'finished_at' => 'datetime',
            'result_communicated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (TechnicalAssessment $assessment): void {
            $jobApplication = $assessment->jobApplication;

            if ($jobApplication === null) {
                return;
            }

            if (in_array($jobApplication->status, [
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
            ], true)) {
                return;
            }

            if ($assessment->status === TechnicalAssessmentStatus::Cancelled) {
                return;
            }

            $occurredAt = $assessment->status === TechnicalAssessmentStatus::Finished
                ? ($assessment->finished_at
                    ?? $assessment->received_at
                    ?? $assessment->created_at)
                : ($assessment->received_at
                    ?? $assessment->created_at);

            if ($occurredAt === null) {
                return;
            }

            $timeline = app(ApplicationTimelineService::class);

            if ($timeline->hasNewerActivity(
                $jobApplication,
                $occurredAt,
                $assessment,
            )) {
                return;
            }

            $status = $assessment->status === TechnicalAssessmentStatus::Finished
                ? ApplicationStatus::WaitingFeedback
                : ApplicationStatus::TechnicalTest;

            $nextActionAt = $status === ApplicationStatus::TechnicalTest
                ? ($assessment->scheduled_at ?? $assessment->deadline_at)?->toDateString()
                : null;

            $jobApplication->clearInterviewFollowUp();

            $jobApplication->forceFill([
                'status' => $status,
                'next_step' => $status->nextStep(),
                'next_action_at' => $nextActionAt,
            ])->save();
        });

        static::updated(function (TechnicalAssessment $assessment): void {
            if (
                ! $assessment->wasChanged('status')
                || $assessment->status !== TechnicalAssessmentStatus::Finished
            ) {
                return;
            }

            $jobApplication = $assessment->jobApplication;

            if (
                $jobApplication === null
                || $jobApplication->status !== ApplicationStatus::TechnicalTest
            ) {
                return;
            }

            $occurredAt = $assessment->finished_at ?? now();

            $timeline = app(ApplicationTimelineService::class);

            if ($timeline->hasNewerActivity(
                $jobApplication,
                $occurredAt,
                $assessment,
            )) {
                return;
            }

            $status = ApplicationStatus::WaitingFeedback;

            $jobApplication->clearInterviewFollowUp();

            $jobApplication->forceFill([
                'status' => $status,
                'next_step' => $status->nextStep(),
                'next_action_at' => null,
            ])->save();
        });
    }

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }
}
