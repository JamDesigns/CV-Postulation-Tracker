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
        private readonly ApplicationFollowUpService $followUp,
        private readonly ApplicationTimelineService $timeline,
    ) {}

    public function synchronize(
        JobApplication $application,
        Interview $interview,
        InterviewEventType $eventType,
        CarbonInterface $occurredAt,
    ): void {
        if (! $this->canSynchronize(
            $application,
            $interview,
            $occurredAt,
        )) {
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
            InterviewEventType::WaitingFeedback => $this->completeFollowUp(
                $application,
                $interview,
            ),

            InterviewEventType::ResultReceived,
            InterviewEventType::Cancelled => $this->finishFollowUp(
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
        if (
            ! $this->followUp->belongsToApplication(
                $application,
                $interview,
            )
            || ! $this->followUp->canSynchronize($application)
            || $this->followUp->hasOtherResourceOwner(
                $application,
                $interview,
            )
        ) {
            return false;
        }

        if ($application->status === ApplicationStatus::TechnicalTest) {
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
        if (
            ! $interview->isPendingCompletion()
            || $this->followUp->hasIndependentFollowUp($application)
        ) {
            return;
        }

        $candidate = $this->followUp
            ->nextPendingInterview($application);

        if ($candidate === null) {
            return;
        }

        $this->followUp->assignPlanningFollowUp(
            $application,
            $candidate,
        );
    }

    private function updatePlanning(
        JobApplication $application,
        Interview $interview,
    ): void {
        if (
            $application->follow_up_interview_id === null
            || ! $interview->isPendingCompletion()
        ) {
            return;
        }

        $candidate = $this->followUp
            ->nextPendingInterview($application);

        if ($candidate === null) {
            return;
        }

        $this->followUp->assignPlanningFollowUp(
            $application,
            $candidate,
        );
    }

    private function completeFollowUp(
        JobApplication $application,
        Interview $interview,
    ): void {
        if (! $this->followUp->ownsFollowUp(
            $application,
            $interview,
        )) {
            return;
        }

        if ($this->followUp->transferToNextPendingResource(
            $application,
            $interview,
        )) {
            return;
        }

        if ($this->followUp->assignWaitingFeedback(
            $application,
            $interview,
        )) {
            return;
        }

        $this->followUp->releaseFollowUp(
            $application,
            $interview,
            clearPlanning: false,
        );
    }

    private function finishFollowUp(
        JobApplication $application,
        Interview $interview,
    ): void {
        if (
            ! $interview->status->isTerminal()
            || ! $this->followUp->ownsFollowUp(
                $application,
                $interview,
            )
        ) {
            return;
        }

        if ($this->followUp->transferToNextPendingResource(
            $application,
            $interview,
        )) {
            return;
        }

        $this->followUp->releaseFollowUp(
            $application,
            $interview,
        );
    }
}
