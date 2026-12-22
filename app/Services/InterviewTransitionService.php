<?php

namespace App\Services;

use App\Enums\InterviewStatus;
use Illuminate\Validation\ValidationException;

class InterviewTransitionService
{
    /**
     * @return array<InterviewStatus>
     */
    public function allowedTransitions(InterviewStatus $status): array
    {
        return match ($status) {
            InterviewStatus::Confirmed => [
                InterviewStatus::InProgress,
                InterviewStatus::Completed,
                InterviewStatus::WaitingFeedback,
                InterviewStatus::Finished,
                InterviewStatus::Cancelled,
            ],

            InterviewStatus::InProgress => [
                InterviewStatus::Completed,
                InterviewStatus::WaitingFeedback,
                InterviewStatus::Finished,
                InterviewStatus::Cancelled,
            ],

            InterviewStatus::Completed => [
                InterviewStatus::WaitingFeedback,
                InterviewStatus::Finished,
            ],

            InterviewStatus::WaitingFeedback => [
                InterviewStatus::Finished,
            ],

            InterviewStatus::Finished,
            InterviewStatus::Cancelled => [],
        };
    }

    public function canTransition(
        InterviewStatus $from,
        InterviewStatus $to,
    ): bool {
        return in_array(
            $to,
            $this->allowedTransitions($from),
            true,
        );
    }

    public function ensureCanTransition(
        InterviewStatus $from,
        InterviewStatus $to,
    ): void {
        if ($this->canTransition($from, $to)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => __('interviews.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => $to->label(),
            ]),
        ]);
    }

    public function transitionOptions(InterviewStatus $status): array
    {
        return collect($this->allowedTransitions($status))
            ->mapWithKeys(fn (InterviewStatus $target): array => [
                $target->value => $target->label(),
            ])
            ->all();
    }

    public function canReschedule(InterviewStatus $status): bool
    {
        return $status === InterviewStatus::Confirmed;
    }

    public function canChangeDeadline(InterviewStatus $status): bool
    {
        return $status->isPendingCompletion();
    }

    public function canStart(InterviewStatus $status): bool
    {
        return $this->canTransition(
            $status,
            InterviewStatus::InProgress,
        );
    }

    public function canComplete(InterviewStatus $status): bool
    {
        return $this->canTransition(
            $status,
            InterviewStatus::Completed,
        );
    }

    public function canWaitForFeedback(InterviewStatus $status): bool
    {
        return $this->canTransition(
            $status,
            InterviewStatus::WaitingFeedback,
        );
    }

    public function canRegisterResult(InterviewStatus $status): bool
    {
        return $this->canTransition(
            $status,
            InterviewStatus::Finished,
        );
    }

    public function canCancel(InterviewStatus $status): bool
    {
        return $this->canTransition(
            $status,
            InterviewStatus::Cancelled,
        );
    }
}
