<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Models\Concerns\HasTransactionalPersistence;
use App\Services\ApplicationTimelineService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Interview extends Model
{
    use HasTransactionalPersistence;

    protected $fillable = [
        'job_application_id',
        'interview_at',
        'interview_type',
        'interview_modality',
        'people',
        'expected_questions',
        'strengths_to_defend',
        'risks_to_clarify',
        'result',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'interview_at' => 'datetime',
            'interview_type' => InterviewType::class,
            'interview_modality' => InterviewModality::class,
            'result' => InterviewResult::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Interview $interview): void {
            if (! $interview->isDirty('job_application_id')) {
                return;
            }

            if ($interview->events()->exists()) {
                throw ValidationException::withMessages([
                    'job_application_id' => __('interviews.validation.application_change_with_events_not_allowed'),
                ]);
            }
        });

        static::created(function (Interview $interview): void {
            $jobApplication = $interview->jobApplication;

            if ($jobApplication === null) {
                return;
            }

            $timeline = app(ApplicationTimelineService::class);

            $hasNewerActivity = $interview->interview_at !== null
                && $timeline->hasNewerActivity(
                    $jobApplication,
                    $interview->interview_at,
                    $interview,
                );

            $jobApplication->events()->create([
                'interview_id' => $interview->getKey(),
                'type' => JobApplicationEventType::InterviewScheduled,
                'occurred_at' => $interview->created_at,
                'title' => __('job-application-events.types.interview_scheduled'),
                'body' => $interview->interview_at?->format('d/m/Y H:i'),
            ]);

            if ($interview->interview_at === null) {
                return;
            }

            if (in_array($jobApplication->status, [
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
                ApplicationStatus::TechnicalTest,
            ], true)) {
                return;
            }

            if (! in_array($interview->result, [
                InterviewResult::Pending,
                InterviewResult::WaitingFeedback,
                InterviewResult::Rejected,
            ], true)) {
                return;
            }

            if ($hasNewerActivity) {
                return;
            }

            $status = match ($interview->result) {
                InterviewResult::Rejected => ApplicationStatus::Rejected,
                InterviewResult::WaitingFeedback => ApplicationStatus::WaitingFeedback,
                default => ApplicationStatus::Interview,
            };

            $jobApplication->forceFill([
                'status' => $status,
                'next_step' => $status->nextStep(),
                'next_action_at' => $status === ApplicationStatus::Interview
                    ? $interview->interview_at->toDateString()
                    : null,
            ])->save();
        });

        static::updated(function (Interview $interview): void {
            if (
                ! $interview->wasChanged('result')
                || ! in_array($interview->result, [
                    InterviewResult::WaitingFeedback,
                    InterviewResult::Rejected,
                ], true)
            ) {
                return;
            }

            $jobApplication = $interview->jobApplication;

            if (
                $jobApplication === null
                || $interview->interview_at === null
            ) {
                return;
            }

            if (in_array($jobApplication->status, [
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
                ApplicationStatus::TechnicalTest,
            ], true)) {
                return;
            }

            $timeline = app(ApplicationTimelineService::class);

            if ($timeline->hasNewerActivity(
                $jobApplication,
                $interview->interview_at,
                $interview,
            )) {
                return;
            }

            $status = $interview->result === InterviewResult::Rejected
                ? ApplicationStatus::Rejected
                : ApplicationStatus::WaitingFeedback;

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

    public function events(): HasMany
    {
        return $this->hasMany(JobApplicationEvent::class);
    }
}
