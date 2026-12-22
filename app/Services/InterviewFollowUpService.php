<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Models\Interview;
use App\Models\JobApplication;
use Carbon\CarbonInterface;

class InterviewFollowUpService
{
    public function __construct(
        private readonly ApplicationTransitionService $transitions,
        private readonly ApplicationTimelineService $timeline,
    ) {}

    public function synchronize(
        JobApplication $application,
        Interview $interview,
        InterviewEventType $eventType,
        CarbonInterface $occurredAt,
    ): void {
        if ((int) $interview->job_application_id !== (int) $application->getKey()) {
            return;
        }

        if (! $this->canSynchronize($application, $interview, $occurredAt)) {
            return;
        }

        match ($eventType) {
            InterviewEventType::Registered => $this->registerFollowUp(
                $application,
                $interview,
            ),

            InterviewEventType::Rescheduled,
            InterviewEventType::DeadlineChanged => $this->updatePlanning(
                $application,
                $interview,
            ),

            InterviewEventType::Completed,
            InterviewEventType::WaitingFeedback,
            InterviewEventType::ResultReceived => $this->completeFollowUp(
                $application,
                $interview,
            ),

            InterviewEventType::Cancelled => $this->cancelFollowUp(
                $application,
                $interview,
            ),

            default => null,
        };
    }

    private function canSynchronize(
        JobApplication $application,
        Interview $interview,
        CarbonInterface $occurredAt,
    ): bool {
        if (in_array($application->status, [
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
            ApplicationStatus::FollowUpSent,
            ApplicationStatus::TechnicalTest,
        ], true)) {
            return false;
        }

        return ! $this->timeline->hasNewerActivity(
            $application,
            $occurredAt,
            $interview,
            untilAt: now(),
        );
    }

    private function registerFollowUp(
        JobApplication $application,
        Interview $interview,
    ): void {
        if (! $interview->isPendingCompletion()) {
            return;
        }

        if (! $this->canSetInterviewStatus($application)) {
            return;
        }

        if ($this->hasIndependentFollowUp($application)) {
            return;
        }

        $candidate = $this->nextPendingInterview($application);

        if ($candidate === null) {
            return;
        }

        $this->assignPlanningFollowUp($application, $candidate);
    }

    private function updatePlanning(
        JobApplication $application,
        Interview $interview,
    ): void {
        if ($application->follow_up_interview_id === null) {
            return;
        }

        if (! $this->canSetInterviewStatus($application)) {
            return;
        }

        $candidate = $this->nextPendingInterview($application);

        if ($candidate === null) {
            return;
        }

        $this->assignPlanningFollowUp($application, $candidate);
    }

    private function completeFollowUp(
        JobApplication $application,
        Interview $interview,
    ): void {
        if (! $this->ownsFollowUp($application, $interview)) {
            return;
        }

        $candidate = $this->nextPendingInterview($application);

        if (
            $candidate !== null
            && $this->canSetInterviewStatus($application)
        ) {
            $this->assignPlanningFollowUp($application, $candidate);

            return;
        }

        if (
            $application->status !== ApplicationStatus::WaitingFeedback
            && ! $this->transitions->canTransition(
                $application->status,
                ApplicationStatus::WaitingFeedback,
            )
        ) {
            $application->clearInterviewFollowUp();
            $application->save();

            return;
        }

        $application->saveInterviewFollowUp(
            $interview,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::WaitingFeedback->nextStep(),
            null,
        );
    }

    private function cancelFollowUp(
        JobApplication $application,
        Interview $interview,
    ): void {
        if (! $this->ownsFollowUp($application, $interview)) {
            return;
        }

        $candidate = $this->nextPendingInterview($application);

        if (
            $candidate !== null
            && $application->status === ApplicationStatus::Interview
        ) {
            $this->assignPlanningFollowUp($application, $candidate);

            return;
        }

        $application->clearInterviewFollowUp();

        $application->forceFill([
            'next_step' => null,
            'next_action_at' => null,
        ])->save();
    }

    private function assignPlanningFollowUp(
        JobApplication $application,
        Interview $interview,
    ): void {
        $application->saveInterviewFollowUp(
            $interview,
            ApplicationStatus::Interview,
            ApplicationStatus::Interview->nextStep(),
            $interview->getPlanningDate()?->toDateString(),
        );
    }

    private function nextPendingInterview(
        JobApplication $application,
    ): ?Interview {
        return $application->interviews()
            ->pendingCompletion()
            ->get()
            ->filter(
                fn (Interview $interview): bool => $interview->getPlanningDate() !== null,
            )
            ->sortBy([
                fn (Interview $first, Interview $second): int => $first->getPlanningDate()->getTimestamp()
                    <=> $second->getPlanningDate()->getTimestamp(),

                fn (Interview $first, Interview $second): int => (int) $first->getKey() <=> (int) $second->getKey(),
            ])
            ->first();
    }

    private function canSetInterviewStatus(
        JobApplication $application,
    ): bool {
        return $application->status === ApplicationStatus::Interview
            || $this->transitions->canTransition(
                $application->status,
                ApplicationStatus::Interview,
            );
    }

    private function ownsFollowUp(
        JobApplication $application,
        Interview $interview,
    ): bool {
        return $application->follow_up_interview_id !== null
            && (int) $application->follow_up_interview_id === (int) $interview->getKey();
    }

    private function hasIndependentFollowUp(
        JobApplication $application,
    ): bool {
        if ($application->follow_up_interview_id !== null) {
            return false;
        }

        return $application->next_action_at !== null
            || (
                filled($application->next_step)
                && $application->next_step !== $application->status->nextStep()
            );
    }
}
