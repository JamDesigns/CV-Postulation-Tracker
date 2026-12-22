<?php

namespace App\Services;

use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Models\Interview;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InterviewLifecycleService
{
    public function __construct(
        private readonly InterviewTransitionService $transitions,
        private readonly InterviewFollowUpService $followUp,
    ) {}

    public function register(JobApplication $application, array $data): Interview
    {
        return $application->getConnection()->transaction(function () use ($application, $data): Interview {
            $application->refresh();
            $data = Validator::make($data, array_merge($this->detailRules(), [
                'scheduling_type' => ['required', Rule::enum(InterviewSchedulingType::class)],
                'interview_at' => ['nullable', 'date', 'required_if:scheduling_type,scheduled'],
                'deadline_at' => ['nullable', 'date', 'required_if:scheduling_type,asynchronous'],
                'received_at' => ['nullable', 'date'],
                'interview_type' => ['required', Rule::enum(InterviewType::class)],
                'interview_modality' => ['required', Rule::enum(InterviewModality::class)],
            ]))->validate();

            $type = InterviewSchedulingType::from($data['scheduling_type']);
            $receivedAt = $this->effectiveDate($data['received_at'] ?? null);
            $this->validateEffectiveDate($application, $receivedAt);
            $data['received_at'] = $receivedAt;
            $data['interview_at'] = $type === InterviewSchedulingType::Scheduled ? $data['interview_at'] : null;
            $data['deadline_at'] = $type === InterviewSchedulingType::Asynchronous ? $data['deadline_at'] : null;
            $interview = $application->interviews()->make($data);
            $this->validatePlanning($interview);
            $interview->save();
            $this->record($interview, InterviewEventType::Registered, $receivedAt, [], null);

            return $interview->refresh();
        });
    }

    public function reschedule(Interview $interview, string $date, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        return $this->change($interview, InterviewEventType::Rescheduled, $occurredAt, $notes, function (Interview $record) use ($date): void {
            $this->ensure($this->transitions->canReschedule($record->status), 'status', 'action_not_allowed');
            $this->ensure($record->scheduling_type === InterviewSchedulingType::Scheduled, 'scheduling_type', 'action_not_allowed');
            $record->interview_at = $this->parseDate($date, 'interview_at');
            $this->validatePlanning($record);
        });
    }

    public function changeDeadline(Interview $interview, string $date, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        return $this->change($interview, InterviewEventType::DeadlineChanged, $occurredAt, $notes, function (Interview $record) use ($date): void {
            $this->ensure($this->transitions->canChangeDeadline($record->status), 'status', 'action_not_allowed');
            $this->ensure($record->scheduling_type === InterviewSchedulingType::Asynchronous, 'scheduling_type', 'action_not_allowed');
            $record->deadline_at = $this->parseDate($date, 'deadline_at');
            $this->validatePlanning($record);
        });
    }

    public function start(Interview $interview, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        return $this->transition($interview, InterviewStatus::InProgress, InterviewEventType::Started, $occurredAt, $notes, 'started_at');
    }

    public function complete(Interview $interview, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        return $this->transition($interview, InterviewStatus::Completed, InterviewEventType::Completed, $occurredAt, $notes, 'finished_at');
    }

    public function waitForFeedback(Interview $interview, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        return $this->transition($interview, InterviewStatus::WaitingFeedback, InterviewEventType::WaitingFeedback, $occurredAt, $notes);
    }

    public function registerResult(Interview $interview, InterviewResult $result, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        $this->ensure($result->isFinal(), 'result', 'final_result_required');

        return $this->transition($interview, InterviewStatus::Finished, InterviewEventType::ResultReceived, $occurredAt, $notes, 'result_communicated_at', $result);
    }

    public function cancel(Interview $interview, ?string $occurredAt = null, ?string $notes = null): Interview
    {
        return $this->transition($interview, InterviewStatus::Cancelled, InterviewEventType::Cancelled, $occurredAt, $notes, 'cancelled_at');
    }

    public function addComment(Interview $interview, string $notes, ?string $occurredAt = null): Interview
    {
        $this->ensure(trim($notes) !== '', 'notes', 'comment_required');

        return $this->change($interview, InterviewEventType::CommentAdded, $occurredAt, $notes, static function (): void {});
    }

    public function updateDetails(Interview $interview, array $data, ?string $occurredAt = null): Interview
    {
        $data = Validator::make($data, $this->detailRules())->validate();

        return $this->change($interview, InterviewEventType::DetailsUpdated, $occurredAt, null, function (Interview $record) use ($data): void {
            $record->fill($data);
            $this->validatePlanning($record);
        });
    }

    private function transition(Interview $interview, InterviewStatus $status, InterviewEventType $type, ?string $occurredAt, ?string $notes, ?string $dateField = null, ?InterviewResult $result = null): Interview
    {
        return $this->change($interview, $type, $occurredAt, $notes, function (Interview $record, Carbon $date) use ($status, $dateField, $result): void {
            $this->transitions->ensureCanTransition($record->status, $status);
            $record->status = $status;

            if ($dateField !== null) {
                $record->setAttribute($dateField, $date);
            }

            if ($result !== null) {
                $record->result = $result;
            }
        });
    }

    private function change(Interview $interview, InterviewEventType $type, ?string $occurredAt, ?string $notes, callable $mutate): Interview
    {
        return $interview->getConnection()->transaction(function () use ($interview, $type, $occurredAt, $notes, $mutate): Interview {
            $interview->refresh();
            $date = $this->effectiveDate($occurredAt);
            $this->validateEffectiveDate($interview->jobApplication, $date);
            $this->ensure($interview->received_at === null || $date->gte($interview->received_at), 'occurred_at', 'invalid_chronology');
            $before = $interview->getAttributes();
            $mutate($interview, $date);
            $this->validateChronology($interview);
            if (! in_array($type, [InterviewEventType::CommentAdded, InterviewEventType::DetailsUpdated], true)) {
                $latest = $interview->history()->whereNotIn('type', [InterviewEventType::CommentAdded->value, InterviewEventType::DetailsUpdated->value])->max('occurred_at');
                $this->ensure($latest === null || $date->gte(Carbon::parse($latest)), 'occurred_at', 'invalid_chronology');
            }
            $changes = [];
            foreach ($interview->getDirty() as $field => $value) {
                $changes[$field] = ['old' => $before[$field] ?? null, 'new' => $value];
            }
            if ($changes === [] && $type !== InterviewEventType::CommentAdded) {
                return $interview;
            }
            if ($changes !== []) {
                $interview->save();
            }
            $this->record($interview, $type, $date, $changes, $notes);

            return $interview->refresh();
        });
    }

    private function record(Interview $interview, InterviewEventType $type, Carbon $date, array $changes, ?string $notes): void
    {
        $registration = $type === InterviewEventType::Registered;
        $interview->history()->create([
            'type' => $type,
            'occurred_at' => $date,
            'status_from' => $changes['status']['old'] ?? null,
            'status_to' => $registration ? $interview->status : ($changes['status']['new'] ?? null),
            'result_from' => $changes['result']['old'] ?? null,
            'result_to' => $registration ? $interview->result : ($changes['result']['new'] ?? null),
            'changes' => $changes === [] ? null : $changes,
            'notes' => filled($notes) ? trim($notes) : null,
        ]);

        $generalType = match ($type) {
            InterviewEventType::Registered => $interview->scheduling_type === InterviewSchedulingType::Scheduled
                ? JobApplicationEventType::InterviewScheduled : JobApplicationEventType::InterviewRegistered,
            InterviewEventType::Rescheduled => JobApplicationEventType::InterviewRescheduled,
            InterviewEventType::DeadlineChanged => JobApplicationEventType::InterviewDeadlineChanged,
            InterviewEventType::Completed, InterviewEventType::WaitingFeedback => JobApplicationEventType::InterviewCompleted,
            InterviewEventType::ResultReceived => JobApplicationEventType::InterviewResultReceived,
            InterviewEventType::Cancelled => JobApplicationEventType::InterviewCancelled,
            default => null,
        };
        $application = $interview->jobApplication()->firstOrFail();
        $statusFrom = $application->status;
        $this->followUp->synchronize($application, $interview, $type, $date);
        $application->refresh();
        if ($generalType === null || ($type === InterviewEventType::WaitingFeedback && ($changes['status']['old'] ?? null) === InterviewStatus::Completed->value && $statusFrom === $application->status)) {
            return;
        }
        $application->events()->create([
            'interview_id' => $interview->getKey(),
            'type' => $generalType,
            'occurred_at' => $date,
            'title' => $generalType->label(),
            'body' => filled($notes) ? trim($notes) : $interview->getPlanningDate()?->format('d/m/Y H:i'),
            'status_from' => $statusFrom === $application->status ? null : $statusFrom,
            'status_to' => $statusFrom === $application->status ? null : $application->status,
            'next_action_at' => $statusFrom !== $application->status || (int) $application->follow_up_interview_id === (int) $interview->getKey() ? $application->next_action_at : null,
        ]);
    }

    private function detailRules(): array
    {
        return [
            'interview_type' => ['sometimes', 'required', Rule::enum(InterviewType::class)],
            'interview_modality' => ['sometimes', 'required', Rule::enum(InterviewModality::class)],
            'platform' => ['nullable', 'string', 'max:255'],
            'meeting_url' => ['nullable', 'url:http,https'],
            'people' => ['nullable', 'string'],
            'expected_questions' => ['nullable', 'string'],
            'strengths_to_defend' => ['nullable', 'string'],
            'risks_to_clarify' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }

    private function validatePlanning(Interview $interview): void
    {
        $date = $interview->getPlanningDate();
        if ($date === null) {
            return;
        }
        $field = $interview->scheduling_type === InterviewSchedulingType::Asynchronous ? 'deadline_at' : 'interview_at';
        $this->ensure($interview->received_at === null || $date->gte($interview->received_at), $field, 'invalid_chronology');
        $duplicate = Interview::query()->where('job_application_id', $interview->job_application_id)
            ->where('interview_type', $interview->interview_type->value)
            ->where($field, $date->format('Y-m-d H:i:s'))
            ->when($interview->exists, fn ($query) => $query->where('id', '<>', $interview->getKey()))
            ->exists();
        $this->ensure(! $duplicate, $field, 'duplicate');
    }

    private function validateChronology(Interview $interview): void
    {
        $previous = null;
        foreach (['received_at', 'started_at', 'finished_at', 'result_communicated_at', 'cancelled_at'] as $field) {
            $date = $interview->getAttribute($field);
            if ($date === null) {
                continue;
            }
            $this->ensure($date->lte(now()) && ($previous === null || $date->gte($previous)), $field, 'invalid_chronology');
            $previous = $date;
        }
    }

    private function validateEffectiveDate(JobApplication $application, Carbon $date): void
    {
        $this->ensure($date->lte(now()) && ($application->created_at === null || $date->gte($application->created_at->copy()->startOfDay())), 'occurred_at', 'invalid_chronology');
    }

    private function effectiveDate(?string $date): Carbon
    {
        return filled($date) ? $this->parseDate($date, 'occurred_at') : now();
    }

    private function parseDate(string $date, string $field): Carbon
    {
        Validator::make([$field => $date], [$field => ['required', 'date']])->validate();

        return Carbon::parse($date);
    }

    private function ensure(bool $condition, string $field, string $key): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => __('interviews.validation.'.$key)]);
        }
    }
}
