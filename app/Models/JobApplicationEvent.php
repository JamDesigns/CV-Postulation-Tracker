<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\JobApplicationEventType;
use App\Models\Concerns\HasTransactionalPersistence;
use App\Services\ApplicationTimelineService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class JobApplicationEvent extends Model
{
    use HasTransactionalPersistence;

    protected $fillable = [
        'job_application_id',
        'interview_id',
        'technical_assessment_id',
        'contact_id',
        'type',
        'occurred_at',
        'title',
        'body',
        'status_from',
        'status_to',
        'next_action_at',
        'communication_channel',
    ];

    protected function casts(): array
    {
        return [
            'type' => JobApplicationEventType::class,
            'occurred_at' => 'datetime',
            'status_from' => ApplicationStatus::class,
            'status_to' => ApplicationStatus::class,
            'next_action_at' => 'date',
            'communication_channel' => CommunicationChannel::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (JobApplicationEvent $event): void {
            $event->validateCommunicationChannel();

            if (
                $event->status_to === ApplicationStatus::FollowUpSent
                && (
                    ! $event->exists
                    || $event->isDirty('status_to')
                )
            ) {
                throw ValidationException::withMessages([
                    'status_to' => __('job-application-events.validation.legacy_status_not_allowed'),
                ]);
            }

            $jobApplication = $event->jobApplication;

            if (
                $jobApplication !== null
                && $jobApplication->created_at !== null
                && $event->occurred_at !== null
                && $event->occurred_at->copy()->startOfDay()->lt(
                    $jobApplication->created_at->copy()->startOfDay()
                )
            ) {
                throw ValidationException::withMessages([
                    'occurred_at' => __('job-application-events.validation.occurred_at_min_date'),
                ]);
            }

            $event->validateResourceAssociations();

            if (blank($event->contact_id)) {
                return;
            }

            $shouldValidateContact = ! $event->exists
                || $event->isDirty('contact_id')
                || $event->isDirty('job_application_id');

            if (! $shouldValidateContact) {
                return;
            }

            if (blank($event->job_application_id)) {
                return;
            }

            $contactIsAttached = JobApplicationContact::query()
                ->where('job_application_id', $event->job_application_id)
                ->where('contact_id', $event->contact_id)
                ->exists();

            if ($contactIsAttached) {
                return;
            }

            throw ValidationException::withMessages([
                'contact_id' => __('contacts.validation.not_attached_to_application'),
            ]);
        });

        static::creating(function (JobApplicationEvent $event): void {
            if ($event->isResourceLifecycleEvent()) {
                return;
            }

            $jobApplication = $event->jobApplication;

            if (
                $jobApplication === null
                || $event->occurred_at === null
            ) {
                return;
            }

            $timeline = app(ApplicationTimelineService::class);

            $event->status_from = $timeline->resolveStatusFrom(
                $jobApplication,
                $event->occurred_at,
                $event->status_from,
                $event,
            );
        });

        static::created(function (JobApplicationEvent $event): void {
            if ($event->isResourceLifecycleEvent()) {
                return;
            }

            $jobApplication = $event->jobApplication;

            if (
                $jobApplication === null
                || $event->occurred_at === null
            ) {
                return;
            }

            $timeline = app(ApplicationTimelineService::class);

            if ($timeline->hasNewerActivity(
                $jobApplication,
                $event->occurred_at,
                $event,
                untilAt: now(),
            )) {
                return;
            }

            $attributes = [];

            if ($event->next_action_at !== null) {
                $attributes['next_action_at'] = $event->next_action_at;
            }

            if ($event->status_to instanceof ApplicationStatus) {
                $attributes['status'] = $event->status_to;
                $attributes['next_step'] = $event->status_to->nextStep();

                if (
                    $event->status_to === ApplicationStatus::Sent
                    && $jobApplication->sent_at === null
                ) {
                    $attributes['sent_at'] = $event->occurred_at->toDateString();
                }

                if (in_array($event->status_to, [
                    ApplicationStatus::Rejected,
                    ApplicationStatus::Hired,
                ], true)) {
                    $attributes['next_action_at'] = null;
                }
            }

            if ($attributes === []) {
                return;
            }

            $jobApplication->clearAutomaticFollowUp();

            $jobApplication->forceFill($attributes)->save();
        });
    }

    public function isInterviewLifecycleEvent(): bool
    {
        return $this->interview_id !== null
            && $this->type instanceof JobApplicationEventType
            && $this->type->isInterviewEvent();
    }

    public function isTechnicalAssessmentLifecycleEvent(): bool
    {
        return $this->technical_assessment_id !== null
            && $this->type instanceof JobApplicationEventType
            && $this->type->isTechnicalAssessmentEvent();
    }

    public function isResourceLifecycleEvent(): bool
    {
        return $this->isInterviewLifecycleEvent()
            || $this->isTechnicalAssessmentLifecycleEvent();
    }

    private function validateResourceAssociations(): void
    {
        if (
            $this->interview_id !== null
            && $this->technical_assessment_id !== null
        ) {
            throw ValidationException::withMessages([
                'technical_assessment_id' => __('job-application-events.validation.multiple_resource_associations_not_allowed'),
            ]);
        }

        if (
            $this->interview_id !== null
            && (
                ! $this->exists
                || $this->isDirty('interview_id')
                || $this->isDirty('job_application_id')
            )
        ) {
            $interviewBelongsToApplication = Interview::query()
                ->where('id', $this->interview_id)
                ->where('job_application_id', $this->job_application_id)
                ->exists();

            if (! $interviewBelongsToApplication) {
                throw ValidationException::withMessages([
                    'interview_id' => __('job-application-events.validation.interview_not_attached_to_application'),
                ]);
            }
        }

        if (
            $this->technical_assessment_id !== null
            && (
                ! $this->exists
                || $this->isDirty('technical_assessment_id')
                || $this->isDirty('job_application_id')
            )
        ) {
            $assessmentBelongsToApplication = TechnicalAssessment::query()
                ->where('id', $this->technical_assessment_id)
                ->where('job_application_id', $this->job_application_id)
                ->exists();

            if (! $assessmentBelongsToApplication) {
                throw ValidationException::withMessages([
                    'technical_assessment_id' => __('job-application-events.validation.technical_assessment_not_attached_to_application'),
                ]);
            }
        }
    }

    private function validateCommunicationChannel(): void
    {
        $type = $this->type;

        if (! $type instanceof JobApplicationEventType) {
            return;
        }

        $shouldValidate = ! $this->exists
            || $this->isDirty('type')
            || $this->isDirty('communication_channel');

        if (! $shouldValidate) {
            return;
        }

        if (! $type->supportsCommunicationChannel()) {
            $this->communication_channel = null;

            return;
        }

        if (
            $type->requiresCommunicationChannel()
            && $this->communication_channel === null
        ) {
            throw ValidationException::withMessages([
                'communication_channel' => __('job-application-events.validation.communication_channel_required'),
            ]);
        }
    }

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    public function technicalAssessment(): BelongsTo
    {
        return $this->belongsTo(TechnicalAssessment::class);
    }
}
