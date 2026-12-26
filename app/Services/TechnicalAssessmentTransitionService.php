<?php

namespace App\Services;

use App\Enums\TechnicalAssessmentStatus;
use Illuminate\Validation\ValidationException;

class TechnicalAssessmentTransitionService
{
    /**
     * @return array<TechnicalAssessmentStatus>
     */
    public function allowedTransitions(TechnicalAssessmentStatus $status): array
    {
        return match ($status) {
            TechnicalAssessmentStatus::Pending => [
                TechnicalAssessmentStatus::InProgress,
                TechnicalAssessmentStatus::Completed,
                TechnicalAssessmentStatus::WaitingFeedback,
                TechnicalAssessmentStatus::Finished,
                TechnicalAssessmentStatus::Cancelled,
            ],

            TechnicalAssessmentStatus::InProgress => [
                TechnicalAssessmentStatus::Completed,
                TechnicalAssessmentStatus::WaitingFeedback,
                TechnicalAssessmentStatus::Finished,
                TechnicalAssessmentStatus::Cancelled,
            ],

            TechnicalAssessmentStatus::Completed => [
                TechnicalAssessmentStatus::WaitingFeedback,
                TechnicalAssessmentStatus::Finished,
            ],

            TechnicalAssessmentStatus::WaitingFeedback => [
                TechnicalAssessmentStatus::Finished,
            ],

            TechnicalAssessmentStatus::Finished,
            TechnicalAssessmentStatus::Cancelled => [],
        };
    }

    public function canTransition(
        TechnicalAssessmentStatus $from,
        TechnicalAssessmentStatus $to,
    ): bool {
        return in_array(
            $to,
            $this->allowedTransitions($from),
            true,
        );
    }

    public function ensureCanTransition(
        TechnicalAssessmentStatus $from,
        TechnicalAssessmentStatus $to,
    ): void {
        if ($this->canTransition($from, $to)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => __('technical-assessments.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => $to->label(),
            ]),
        ]);
    }

    public function transitionOptions(TechnicalAssessmentStatus $status): array
    {
        return collect($this->allowedTransitions($status))
            ->mapWithKeys(fn (TechnicalAssessmentStatus $target): array => [
                $target->value => $target->label(),
            ])
            ->all();
    }

    public function canReschedule(TechnicalAssessmentStatus $status): bool
    {
        return $status === TechnicalAssessmentStatus::Pending;
    }

    public function canChangeDeadline(TechnicalAssessmentStatus $status): bool
    {
        return $status->isPendingCompletion();
    }

    public function canStart(TechnicalAssessmentStatus $status): bool
    {
        return $this->canTransition(
            $status,
            TechnicalAssessmentStatus::InProgress,
        );
    }

    public function canComplete(TechnicalAssessmentStatus $status): bool
    {
        return $this->canTransition(
            $status,
            TechnicalAssessmentStatus::Completed,
        );
    }

    public function canWaitForFeedback(TechnicalAssessmentStatus $status): bool
    {
        return $this->canTransition(
            $status,
            TechnicalAssessmentStatus::WaitingFeedback,
        );
    }

    public function canRegisterResult(TechnicalAssessmentStatus $status): bool
    {
        return $this->canTransition(
            $status,
            TechnicalAssessmentStatus::Finished,
        );
    }

    public function canCancel(TechnicalAssessmentStatus $status): bool
    {
        return $this->canTransition(
            $status,
            TechnicalAssessmentStatus::Cancelled,
        );
    }
}
