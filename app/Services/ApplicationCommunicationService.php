<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\JobApplicationEventType;
use App\Models\JobApplication;
use App\Models\JobApplicationContact;
use App\Models\JobApplicationEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ApplicationCommunicationService
{
    public function __construct(
        private readonly ApplicationTransitionService $transitions,
        private readonly ApplicationTimelineService $timeline,
    ) {}

    public function communicationTypeOptions(): array
    {
        return collect(JobApplicationEventType::cases())
            ->filter(
                fn (JobApplicationEventType $type): bool => $type->requiresCommunicationChannel(),
            )
            ->mapWithKeys(fn (JobApplicationEventType $type): array => [
                $type->value => $type->label(),
            ])
            ->all();
    }

    public function followUpSnapshot(JobApplication $application): string
    {
        return hash('sha256', serialize([
            $application->status->value,
            $application->next_step,
            $application->next_action_at?->toDateString(),
            $application->follow_up_interview_id,
            $application->follow_up_technical_assessment_id,
        ]));
    }

    public function isHistorical(
        JobApplication $application,
        CarbonInterface $occurredAt,
    ): bool {
        return $this->timeline->hasNewerActivity(
            $application,
            $occurredAt,
            untilAt: now(),
        );
    }

    public function canUpdateFollowUp(
        JobApplication $application,
        CarbonInterface $occurredAt,
    ): bool {
        return $this->transitions->canUpdateCommunicationFollowUp(
            $application->status,
        ) && ! $this->isHistorical($application, $occurredAt);
    }

    public function register(
        JobApplication $application,
        array $data,
    ): JobApplicationEvent {
        return $application->getConnection()->transaction(
            function () use ($application, $data): JobApplicationEvent {
                $application->refresh();

                $validated = $this->validateData($data);

                $type = JobApplicationEventType::from(
                    $validated['communication_type'],
                );

                $channel = CommunicationChannel::from(
                    $validated['communication_channel'],
                );

                $occurredAt = filled($validated['occurred_at'] ?? null)
                    ? Carbon::parse($validated['occurred_at'])
                    : now();

                $this->validateOccurredAt(
                    $application,
                    $occurredAt,
                );

                $contactId = $validated['contact_id'] ?? null;

                $this->validateContact(
                    $application,
                    $contactId,
                );

                $historical = $this->isHistorical(
                    $application,
                    $occurredAt,
                );

                $statusFrom = $historical
                    ? $this->timeline->previousStatus(
                        $application,
                        $occurredAt,
                    )
                    : $application->status;

                $statusTo = null;
                $nextActionAt = null;

                $canUpdateFollowUp = ! $historical
                    && $this->transitions->canUpdateCommunicationFollowUp(
                        $application->status,
                    );

                if ($canUpdateFollowUp) {
                    $this->validateFollowUpSnapshot(
                        $application,
                        $validated['follow_up_snapshot'] ?? null,
                    );

                    if (filled($validated['status_to'] ?? null)) {
                        $statusTo = ApplicationStatus::from(
                            $validated['status_to'],
                        );

                        $this->transitions->ensureCanTransitionFromCommunication(
                            $application->status,
                            $statusTo,
                        );
                    }

                    $attributes = [];

                    if ($statusTo !== null) {
                        $attributes['status'] = $statusTo;
                    }

                    if (array_key_exists('next_step', $validated)) {
                        $nextStep = trim(
                            (string) $validated['next_step'],
                        );

                        $attributes['next_step'] = $nextStep !== ''
                            ? $nextStep
                            : null;
                    }

                    if (array_key_exists('next_action_at', $validated)) {
                        $attributes['next_action_at'] = $validated['next_action_at'];
                    }

                    if ($attributes !== []) {
                        $application->forceFill($attributes);

                        if ($application->isDirty([
                            'status',
                            'next_step',
                            'next_action_at',
                        ])) {
                            $application->clearAutomaticFollowUp();
                        }

                        $application->save();
                    }

                    $nextActionAt = $application->next_action_at;
                } elseif (filled($validated['status_to'] ?? null)) {
                    throw ValidationException::withMessages([
                        'status_to' => __('job-applications.validation.communication_status_change_not_allowed'),
                    ]);
                }

                $event = $application->events()->make([
                    'type' => $type,
                    'communication_channel' => $channel,
                    'occurred_at' => $occurredAt,
                    'title' => $type->label(),
                    'body' => trim($validated['communication_detail']),
                    'contact_id' => $contactId,
                    'status_from' => $statusFrom,
                    'status_to' => $statusTo,
                    'next_action_at' => $nextActionAt,
                ]);

                $event->saveQuietly();

                return $event;
            },
        );
    }

    private function validateData(array $data): array
    {
        if (is_string($data['communication_detail'] ?? null)) {
            $data['communication_detail'] = trim(
                $data['communication_detail'],
            );
        }

        return Validator::make(
            $data,
            [
                'communication_type' => [
                    'required',
                    Rule::in(array_keys(
                        $this->communicationTypeOptions(),
                    )),
                ],
                'communication_channel' => [
                    'required',
                    Rule::enum(CommunicationChannel::class),
                ],
                'occurred_at' => [
                    'nullable',
                    'date',
                ],
                'contact_id' => [
                    'nullable',
                    'integer',
                ],
                'communication_detail' => [
                    'required',
                    'string',
                ],
                'status_to' => [
                    'nullable',
                    Rule::enum(ApplicationStatus::class),
                ],
                'next_step' => [
                    'nullable',
                    'string',
                ],
                'next_action_at' => [
                    'nullable',
                    'date',
                ],
                'follow_up_snapshot' => [
                    'nullable',
                    'string',
                ],
            ],
            [
                'communication_channel.required' => __('job-application-events.validation.communication_channel_required'),
            ],
            [
                'communication_type' => __('job-applications.quick_actions.fields.communication_type'),
                'communication_channel' => __('job-applications.quick_actions.fields.communication_channel'),
                'occurred_at' => __('job-application-events.fields.occurred_at'),
                'contact_id' => __('contacts.model_label'),
                'communication_detail' => __('job-applications.quick_actions.fields.communication_detail'),
                'status_to' => __('job-applications.quick_actions.fields.status_to'),
                'next_step' => __('job-applications.quick_actions.fields.next_step'),
                'next_action_at' => __('job-applications.quick_actions.fields.next_action_at'),
            ],
        )->validate();
    }

    private function validateOccurredAt(
        JobApplication $application,
        CarbonInterface $occurredAt,
    ): void {
        if (
            $application->created_at !== null
            && $occurredAt->copy()->startOfDay()->lt(
                $application->created_at->copy()->startOfDay(),
            )
        ) {
            throw ValidationException::withMessages([
                'occurred_at' => __('job-application-events.validation.occurred_at_min_date'),
            ]);
        }

        if ($occurredAt->gt(now())) {
            throw ValidationException::withMessages([
                'occurred_at' => __('job-applications.validation.communication_occurred_at_max_date'),
            ]);
        }
    }

    private function validateContact(
        JobApplication $application,
        int|string|null $contactId,
    ): void {
        if ($contactId === null) {
            return;
        }

        if (JobApplicationContact::query()
            ->where('job_application_id', $application->getKey())
            ->where('contact_id', $contactId)
            ->exists()) {
            return;
        }

        throw ValidationException::withMessages([
            'contact_id' => __('contacts.validation.not_attached_to_application'),
        ]);
    }

    private function validateFollowUpSnapshot(
        JobApplication $application,
        ?string $snapshot,
    ): void {
        if ($snapshot === $this->followUpSnapshot($application)) {
            return;
        }

        throw ValidationException::withMessages([
            'next_step' => __('job-applications.validation.stale_follow_up'),
        ]);
    }
}
