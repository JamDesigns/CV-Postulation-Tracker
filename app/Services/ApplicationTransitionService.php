<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use Illuminate\Validation\ValidationException;

class ApplicationTransitionService
{
    public function allowedTransitions(ApplicationStatus $from): array
    {
        return match ($from) {
            ApplicationStatus::Pending => [
                ApplicationStatus::Sent,
                ApplicationStatus::Responded,
                ApplicationStatus::Interview,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::Paused,
                ApplicationStatus::Rejected,
            ],

            ApplicationStatus::Sent => [
                ApplicationStatus::Responded,
                ApplicationStatus::Interview,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::WaitingFeedback,
                ApplicationStatus::Paused,
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
            ],

            ApplicationStatus::Responded => [
                ApplicationStatus::Interview,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::WaitingFeedback,
                ApplicationStatus::Paused,
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
            ],

            ApplicationStatus::Interview => [
                ApplicationStatus::Responded,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::WaitingFeedback,
                ApplicationStatus::Paused,
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
            ],

            ApplicationStatus::TechnicalTest => [
                ApplicationStatus::Responded,
                ApplicationStatus::Interview,
                ApplicationStatus::WaitingFeedback,
                ApplicationStatus::Paused,
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
            ],

            ApplicationStatus::WaitingFeedback => [
                ApplicationStatus::Responded,
                ApplicationStatus::Interview,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::Paused,
                ApplicationStatus::Rejected,
                ApplicationStatus::Hired,
            ],

            ApplicationStatus::Paused => [
                ApplicationStatus::Pending,
                ApplicationStatus::Sent,
                ApplicationStatus::Responded,
                ApplicationStatus::Interview,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::WaitingFeedback,
                ApplicationStatus::Rejected,
            ],

            ApplicationStatus::Rejected => [
                ApplicationStatus::Pending,
                ApplicationStatus::Sent,
                ApplicationStatus::Responded,
                ApplicationStatus::Interview,
                ApplicationStatus::TechnicalTest,
                ApplicationStatus::WaitingFeedback,
            ],

            ApplicationStatus::Hired,
            ApplicationStatus::FollowUpSent => [],
        };
    }

    public function canTransition(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): bool {
        return in_array(
            $to,
            $this->allowedTransitions($from),
            true,
        );
    }

    public function ensureCanTransition(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): void {
        if ($this->canTransition($from, $to)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => __('job-applications.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => $to->label(),
            ]),
        ]);
    }

    public function canTransitionFromCommunication(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): bool {
        if (in_array($from, [
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
            ApplicationStatus::FollowUpSent,
        ], true)) {
            return false;
        }

        return in_array($to, [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ], true)
            && $this->canTransition($from, $to);
    }

    public function communicationTransitionOptions(
        ApplicationStatus $from,
    ): array {
        return collect($this->allowedTransitions($from))
            ->filter(
                fn (ApplicationStatus $to): bool => $this->canTransitionFromCommunication($from, $to),
            )
            ->mapWithKeys(fn (ApplicationStatus $to): array => [
                $to->value => $to->label(),
            ])
            ->all();
    }

    public function ensureCanTransitionFromCommunication(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): void {
        if ($this->canTransitionFromCommunication($from, $to)) {
            return;
        }

        throw ValidationException::withMessages([
            'status_to' => __('job-applications.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => $to->label(),
            ]),
        ]);
    }

    public function canUpdateCommunicationFollowUp(
        ApplicationStatus $status,
    ): bool {
        return ! in_array($status, [
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
            ApplicationStatus::FollowUpSent,
        ], true);
    }

    public function canMarkAsSent(ApplicationStatus $from): bool
    {
        return $from === ApplicationStatus::Pending
            && $this->canTransition($from, ApplicationStatus::Sent);
    }

    public function canMarkAsTechnicalTest(ApplicationStatus $from): bool
    {
        return ! in_array($from, [
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
        ], true)
            && $this->canTransition(
                $from,
                ApplicationStatus::TechnicalTest,
            );
    }

    public function canMarkFollowUpSent(ApplicationStatus $from): bool
    {
        return in_array($from, [
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ], true);
    }

    public function ensureCanMarkFollowUpSent(
        ApplicationStatus $from,
    ): void {
        if ($this->canMarkFollowUpSent($from)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => __('job-applications.validation.follow_up_not_allowed', [
                'status' => $from->label(),
            ]),
        ]);
    }

    public function canReopen(ApplicationStatus $from): bool
    {
        return in_array($from, [
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
        ], true);
    }

    public function canReopenTo(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): bool {
        return $this->canReopen($from)
            && $to !== ApplicationStatus::Rejected
            && $this->canTransition($from, $to);
    }

    public function reopenOptions(ApplicationStatus $from): array
    {
        return collect(ApplicationStatus::activeCases())
            ->filter(fn (ApplicationStatus $to): bool => $this->canReopenTo($from, $to)
            )
            ->mapWithKeys(fn (ApplicationStatus $to): array => [
                $to->value => $to->label(),
            ])
            ->all();
    }

    public function transitionOptions(ApplicationStatus $from): array
    {
        return collect($this->allowedTransitions($from))
            ->mapWithKeys(fn (ApplicationStatus $status): array => [
                $status->value => $status->label(),
            ])
            ->all();
    }

    public function ensureCanMarkAsSent(ApplicationStatus $from): void
    {
        if ($this->canMarkAsSent($from)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => __('job-applications.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => ApplicationStatus::Sent->label(),
            ]),
        ]);
    }

    public function ensureCanMarkAsTechnicalTest(
        ApplicationStatus $from,
    ): void {
        if ($this->canMarkAsTechnicalTest($from)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => __('job-applications.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => ApplicationStatus::TechnicalTest->label(),
            ]),
        ]);
    }

    public function ensureCanReopenTo(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): void {
        if ($this->canReopenTo($from, $to)) {
            return;
        }

        throw ValidationException::withMessages([
            'status_to' => __('job-applications.validation.invalid_status_transition', [
                'from' => $from->label(),
                'to' => $to->label(),
            ]),
        ]);
    }

    public function ensureHasCvVersion(?int $cvVersionId): void
    {
        if ($cvVersionId !== null) {
            return;
        }

        throw ValidationException::withMessages([
            'cv_version_id' => __('validation.required', [
                'attribute' => __('job-applications.fields.cv_version_id'),
            ]),
        ]);
    }
}
