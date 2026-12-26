<?php

namespace App\Services;

use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TechnicalAssessmentLifecycleService
{
    public function __construct(
        private readonly TechnicalAssessmentTransitionService $transitions,
        private readonly TechnicalAssessmentFollowUpService $followUp,
    ) {}

    public function register(
        JobApplication $application,
        array $data,
    ): TechnicalAssessment {
        return $application->getConnection()->transaction(
            function () use ($application, $data): TechnicalAssessment {
                $application->refresh();

                $data = Validator::make($data, array_merge(
                    $this->detailRules(),
                    [
                        'test_type' => [
                            'required',
                            Rule::enum(TechnicalAssessmentType::class),
                        ],
                        'modality' => [
                            'nullable',
                            'required_if:test_type,live',
                            Rule::enum(TechnicalAssessmentModality::class),
                        ],
                        'direction' => [
                            'required',
                            Rule::enum(TechnicalAssessmentDirection::class),
                        ],
                        'received_at' => ['nullable', 'date'],
                        'scheduled_at' => ['nullable', 'date'],
                        'deadline_at' => ['nullable', 'date'],
                    ],
                ))->validate();

                $type = TechnicalAssessmentType::from($data['test_type']);
                $receivedAt = $this->effectiveDate(
                    $data['received_at'] ?? null,
                );

                $this->validateEffectiveDate($application, $receivedAt);

                $data['received_at'] = $receivedAt;
                $data['status'] = TechnicalAssessmentStatus::Pending;
                $data['result'] = TechnicalAssessmentResult::Pending;

                $data['scheduled_at'] = $type === TechnicalAssessmentType::Live
                    ? ($data['scheduled_at'] ?? null)
                    : null;

                $data['deadline_at'] = $type === TechnicalAssessmentType::AtHome
                    ? ($data['deadline_at'] ?? null)
                    : null;

                if ($type === TechnicalAssessmentType::AtHome) {
                    $data['modality'] = null;
                }

                $assessment = $application->technicalAssessments()->make($data);

                $this->validatePlanning($assessment);
                $assessment->save();

                $this->record(
                    $assessment,
                    TechnicalAssessmentEventType::Registered,
                    $receivedAt,
                    [],
                    null,
                );

                return $assessment->refresh();
            },
        );
    }

    public function reschedule(
        TechnicalAssessment $assessment,
        string $date,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        return $this->change(
            $assessment,
            TechnicalAssessmentEventType::Rescheduled,
            $occurredAt,
            $notes,
            function (TechnicalAssessment $record) use ($date): void {
                $this->ensure(
                    $this->transitions->canReschedule($record->status),
                    'status',
                    'action_not_allowed',
                );

                $this->ensure(
                    $record->test_type === TechnicalAssessmentType::Live,
                    'test_type',
                    'action_not_allowed',
                );

                $record->scheduled_at = $this->parseDate(
                    $date,
                    'scheduled_at',
                );

                $this->validatePlanning($record);
            },
        );
    }

    public function changeDeadline(
        TechnicalAssessment $assessment,
        string $date,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        return $this->change(
            $assessment,
            TechnicalAssessmentEventType::DeadlineChanged,
            $occurredAt,
            $notes,
            function (TechnicalAssessment $record) use ($date): void {
                $this->ensure(
                    $this->transitions->canChangeDeadline($record->status),
                    'status',
                    'action_not_allowed',
                );

                $this->ensure(
                    $record->test_type === TechnicalAssessmentType::AtHome,
                    'test_type',
                    'action_not_allowed',
                );

                $record->deadline_at = $this->parseDate(
                    $date,
                    'deadline_at',
                );

                $this->validatePlanning($record);
            },
        );
    }

    public function start(
        TechnicalAssessment $assessment,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        return $this->transition(
            $assessment,
            TechnicalAssessmentStatus::InProgress,
            TechnicalAssessmentEventType::Started,
            $occurredAt,
            $notes,
            'started_at',
        );
    }

    public function complete(
        TechnicalAssessment $assessment,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        return $this->transition(
            $assessment,
            TechnicalAssessmentStatus::Completed,
            TechnicalAssessmentEventType::Completed,
            $occurredAt,
            $notes,
            'finished_at',
        );
    }

    public function waitForFeedback(
        TechnicalAssessment $assessment,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        return $this->transition(
            $assessment,
            TechnicalAssessmentStatus::WaitingFeedback,
            TechnicalAssessmentEventType::WaitingFeedback,
            $occurredAt,
            $notes,
        );
    }

    public function registerResult(
        TechnicalAssessment $assessment,
        TechnicalAssessmentResult $result,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        $this->ensure(
            $result !== TechnicalAssessmentResult::Pending,
            'result',
            'final_result_required',
        );

        return $this->transition(
            $assessment,
            TechnicalAssessmentStatus::Finished,
            TechnicalAssessmentEventType::ResultReceived,
            $occurredAt,
            $notes,
            'result_communicated_at',
            $result,
        );
    }

    public function cancel(
        TechnicalAssessment $assessment,
        ?string $occurredAt = null,
        ?string $notes = null,
    ): TechnicalAssessment {
        return $this->transition(
            $assessment,
            TechnicalAssessmentStatus::Cancelled,
            TechnicalAssessmentEventType::Cancelled,
            $occurredAt,
            $notes,
            'cancelled_at',
        );
    }

    public function addComment(
        TechnicalAssessment $assessment,
        string $notes,
        ?string $occurredAt = null,
    ): TechnicalAssessment {
        $this->ensure(
            trim($notes) !== '',
            'notes',
            'comment_required',
        );

        return $this->change(
            $assessment,
            TechnicalAssessmentEventType::CommentAdded,
            $occurredAt,
            $notes,
            static function (): void {},
        );
    }

    public function updateDetails(
        TechnicalAssessment $assessment,
        array $data,
        ?string $occurredAt = null,
    ): TechnicalAssessment {
        $data = Validator::make(
            $data,
            $this->detailRules(),
        )->validate();

        return $this->change(
            $assessment,
            TechnicalAssessmentEventType::DetailsUpdated,
            $occurredAt,
            null,
            function (TechnicalAssessment $record) use ($data): void {
                $record->fill($data);

                if ($record->test_type === TechnicalAssessmentType::AtHome) {
                    $record->modality = null;
                }

                if (
                    $record->test_type === TechnicalAssessmentType::Live
                    && array_key_exists('modality', $data)
                ) {
                    $this->ensure(
                        $record->modality !== null,
                        'modality',
                        'modality_required',
                    );
                }
            },
        );
    }

    private function transition(
        TechnicalAssessment $assessment,
        TechnicalAssessmentStatus $status,
        TechnicalAssessmentEventType $type,
        ?string $occurredAt,
        ?string $notes,
        ?string $dateField = null,
        ?TechnicalAssessmentResult $result = null,
    ): TechnicalAssessment {
        return $this->change(
            $assessment,
            $type,
            $occurredAt,
            $notes,
            function (
                TechnicalAssessment $record,
                Carbon $date,
            ) use ($status, $dateField, $result): void {
                $this->transitions->ensureCanTransition(
                    $record->status,
                    $status,
                );

                $record->status = $status;

                if ($dateField !== null) {
                    $record->setAttribute($dateField, $date);
                }

                if ($result !== null) {
                    $record->result = $result;
                }
            },
        );
    }

    private function change(
        TechnicalAssessment $assessment,
        TechnicalAssessmentEventType $type,
        ?string $occurredAt,
        ?string $notes,
        callable $mutate,
    ): TechnicalAssessment {
        return $assessment->getConnection()->transaction(
            function () use (
                $assessment,
                $type,
                $occurredAt,
                $notes,
                $mutate,
            ): TechnicalAssessment {
                $assessment->refresh();

                $date = $this->effectiveDate($occurredAt);

                $this->validateEffectiveDate(
                    $assessment->jobApplication,
                    $date,
                );

                $this->ensure(
                    $assessment->received_at === null
                        || $date->gte($assessment->received_at),
                    'occurred_at',
                    'invalid_chronology',
                );

                $before = $assessment->getAttributes();

                $mutate($assessment, $date);

                if (! in_array($type, [
                    TechnicalAssessmentEventType::CommentAdded,
                    TechnicalAssessmentEventType::DetailsUpdated,
                ], true)) {
                    $this->validateChronology($assessment);
                    $this->validateEventChronology($assessment, $date);
                }

                $changes = [];

                foreach ($assessment->getDirty() as $field => $value) {
                    $changes[$field] = [
                        'old' => $before[$field] ?? null,
                        'new' => $value,
                    ];
                }

                if (
                    $changes === []
                    && $type !== TechnicalAssessmentEventType::CommentAdded
                ) {
                    return $assessment;
                }

                if ($changes !== []) {
                    $assessment->save();
                }

                $this->record(
                    $assessment,
                    $type,
                    $date,
                    $changes,
                    $notes,
                );

                return $assessment->refresh();
            },
        );
    }

    private function record(
        TechnicalAssessment $assessment,
        TechnicalAssessmentEventType $type,
        Carbon $date,
        array $changes,
        ?string $notes,
    ): void {
        $registration = $type === TechnicalAssessmentEventType::Registered;

        $assessment->history()->create([
            'type' => $type,
            'occurred_at' => $date,
            'status_from' => $changes['status']['old'] ?? null,
            'status_to' => $registration
                ? $assessment->status
                : ($changes['status']['new'] ?? null),
            'result_from' => $changes['result']['old'] ?? null,
            'result_to' => $registration
                ? $assessment->result
                : ($changes['result']['new'] ?? null),
            'changes' => $changes === [] ? null : $changes,
            'notes' => filled($notes) ? trim($notes) : null,
        ]);

        $generalType = match ($type) {
            TechnicalAssessmentEventType::Registered => JobApplicationEventType::TechnicalAssessmentRegistered,

            TechnicalAssessmentEventType::Rescheduled => JobApplicationEventType::TechnicalAssessmentRescheduled,

            TechnicalAssessmentEventType::DeadlineChanged => JobApplicationEventType::TechnicalAssessmentDeadlineChanged,

            TechnicalAssessmentEventType::Completed,
            TechnicalAssessmentEventType::WaitingFeedback => JobApplicationEventType::TechnicalAssessmentCompleted,

            TechnicalAssessmentEventType::ResultReceived => JobApplicationEventType::TechnicalAssessmentResultReceived,

            TechnicalAssessmentEventType::Cancelled => JobApplicationEventType::TechnicalAssessmentCancelled,

            default => null,
        };

        $application = $assessment->jobApplication()->firstOrFail();

        $statusFrom = $application->status;
        $previousNextActionAt = $application->next_action_at?->toDateString();
        $previousInterviewOwner = $application->follow_up_interview_id;
        $previousAssessmentOwner = $application->follow_up_technical_assessment_id;

        $this->followUp->synchronize(
            $application,
            $assessment,
            $type,
            $date,
        );

        $application->refresh();

        $statusChanged = $statusFrom !== $application->status;

        $followUpChanged = $previousNextActionAt
            !== $application->next_action_at?->toDateString()
            || $previousInterviewOwner !== $application->follow_up_interview_id
            || $previousAssessmentOwner !== $application->follow_up_technical_assessment_id;

        if ($generalType === null) {
            return;
        }

        if (
            $type === TechnicalAssessmentEventType::WaitingFeedback
            && ($changes['status']['old'] ?? null)
                === TechnicalAssessmentStatus::Completed->value
            && ! $statusChanged
            && ! $followUpChanged
        ) {
            return;
        }

        $application->events()->create([
            'technical_assessment_id' => $assessment->getKey(),
            'type' => $generalType,
            'occurred_at' => $date,
            'title' => $generalType->label(),
            'body' => filled($notes)
                ? trim($notes)
                : $assessment->getPlanningDate()?->format('d/m/Y H:i'),
            'status_from' => $statusChanged ? $statusFrom : null,
            'status_to' => $statusChanged ? $application->status : null,
            'next_action_at' => $statusChanged
                || $followUpChanged
                || (int) $application->follow_up_technical_assessment_id
                    === (int) $assessment->getKey()
                        ? $application->next_action_at
                        : null,
        ]);
    }

    private function detailRules(): array
    {
        return [
            'modality' => [
                'nullable',
                Rule::enum(TechnicalAssessmentModality::class),
            ],
            'direction' => [
                'sometimes',
                'required',
                Rule::enum(TechnicalAssessmentDirection::class),
            ],
            'source_url' => ['nullable', 'url:http,https', 'max:2048'],
            'delivery_url' => ['nullable', 'url:http,https', 'max:2048'],
            'notes' => ['nullable', 'string'],
        ];
    }

    private function validatePlanning(
        TechnicalAssessment $assessment,
    ): void {
        $date = $assessment->getPlanningDate();

        if ($date === null) {
            return;
        }

        $field = $assessment->test_type === TechnicalAssessmentType::Live
            ? 'scheduled_at'
            : 'deadline_at';

        $this->ensure(
            $assessment->received_at === null
                || $date->gte($assessment->received_at),
            $field,
            'invalid_chronology',
        );
    }

    private function validateChronology(
        TechnicalAssessment $assessment,
    ): void {
        $previous = null;

        foreach ([
            'received_at',
            'started_at',
            'finished_at',
            'result_communicated_at',
            'cancelled_at',
        ] as $field) {
            $date = $assessment->getAttribute($field);

            if ($date === null) {
                continue;
            }

            $this->ensure(
                $date->lte(now())
                    && ($previous === null || $date->gte($previous)),
                $field,
                'invalid_chronology',
            );

            $previous = $date;
        }
    }

    private function validateEventChronology(
        TechnicalAssessment $assessment,
        Carbon $date,
    ): void {
        $latest = $assessment->history()
            ->whereNotIn('type', [
                TechnicalAssessmentEventType::CommentAdded->value,
                TechnicalAssessmentEventType::DetailsUpdated->value,
            ])
            ->max('occurred_at');

        $this->ensure(
            $latest === null || $date->gte(Carbon::parse($latest)),
            'occurred_at',
            'invalid_chronology',
        );

        foreach ([
            'started_at',
            'finished_at',
            'result_communicated_at',
            'cancelled_at',
        ] as $field) {
            $effectiveDate = $assessment->getAttribute($field);

            $this->ensure(
                $effectiveDate === null || $date->gte($effectiveDate),
                'occurred_at',
                'invalid_chronology',
            );
        }
    }

    private function validateEffectiveDate(
        JobApplication $application,
        Carbon $date,
    ): void {
        $this->ensure(
            $date->lte(now())
                && (
                    $application->created_at === null
                    || $date->gte(
                        $application->created_at->copy()->startOfDay(),
                    )
                ),
            'occurred_at',
            'invalid_chronology',
        );
    }

    private function effectiveDate(?string $date): Carbon
    {
        return filled($date)
            ? $this->parseDate($date, 'occurred_at')
            : now();
    }

    private function parseDate(string $date, string $field): Carbon
    {
        Validator::make(
            [$field => $date],
            [$field => ['required', 'date']],
        )->validate();

        return Carbon::parse($date);
    }

    private function ensure(
        bool $condition,
        string $field,
        string $key,
    ): void {
        if (! $condition) {
            throw ValidationException::withMessages([
                $field => __('technical-assessments.validation.'.$key),
            ]);
        }
    }
}
