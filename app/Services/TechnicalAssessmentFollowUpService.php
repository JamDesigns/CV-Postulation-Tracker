<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\TechnicalAssessmentEventType;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use Carbon\CarbonInterface;

class TechnicalAssessmentFollowUpService
{
    public function __construct(
        private readonly ApplicationFollowUpService $followUp,
        private readonly ApplicationTimelineService $timeline,
    ) {}

    public function synchronize(
        JobApplication $application,
        TechnicalAssessment $assessment,
        TechnicalAssessmentEventType $eventType,
        CarbonInterface $occurredAt,
    ): void {
        if (! $this->canSynchronize(
            $application,
            $assessment,
            $occurredAt,
        )) {
            return;
        }

        match ($eventType) {
            TechnicalAssessmentEventType::Registered => $this->registerFollowUp(
                $application,
                $assessment,
            ),

            TechnicalAssessmentEventType::Rescheduled,
            TechnicalAssessmentEventType::DeadlineChanged => $this->updatePlanning(
                $application,
                $assessment,
            ),

            TechnicalAssessmentEventType::Completed,
            TechnicalAssessmentEventType::WaitingFeedback => $this->completeFollowUp(
                $application,
                $assessment,
            ),

            TechnicalAssessmentEventType::ResultReceived,
            TechnicalAssessmentEventType::Cancelled => $this->finishFollowUp(
                $application,
                $assessment,
            ),

            default => null,
        };
    }

    private function canSynchronize(
        JobApplication $application,
        TechnicalAssessment $assessment,
        CarbonInterface $occurredAt,
    ): bool {
        if (
            ! $this->followUp->belongsToApplication(
                $application,
                $assessment,
            )
            || ! $this->followUp->canSynchronize($application)
            || $this->followUp->hasOtherResourceOwner(
                $application,
                $assessment,
            )
        ) {
            return false;
        }

        if ($application->status === ApplicationStatus::Interview) {
            return false;
        }

        return ! $this->timeline->hasNewerActivity(
            $application,
            $occurredAt,
            $assessment,
            untilAt: now(),
        );
    }

    private function registerFollowUp(
        JobApplication $application,
        TechnicalAssessment $assessment,
    ): void {
        if (
            ! $assessment->isPendingCompletion()
            || $this->followUp->hasIndependentFollowUp($application)
        ) {
            return;
        }

        $candidate = $this->followUp
            ->nextPendingTechnicalAssessment($application);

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
        TechnicalAssessment $assessment,
    ): void {
        if (
            $application->follow_up_technical_assessment_id === null
            || ! $assessment->isPendingCompletion()
        ) {
            return;
        }

        $candidate = $this->followUp
            ->nextPendingTechnicalAssessment($application);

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
        TechnicalAssessment $assessment,
    ): void {
        if (! $this->followUp->ownsFollowUp(
            $application,
            $assessment,
        )) {
            return;
        }

        if ($this->followUp->transferToNextPendingResource(
            $application,
            $assessment,
        )) {
            return;
        }

        if ($this->followUp->assignWaitingFeedback(
            $application,
            $assessment,
        )) {
            return;
        }

        $this->followUp->releaseFollowUp(
            $application,
            $assessment,
            clearPlanning: false,
        );
    }

    private function finishFollowUp(
        JobApplication $application,
        TechnicalAssessment $assessment,
    ): void {
        if (
            ! $assessment->status->isTerminal()
            || ! $this->followUp->ownsFollowUp(
                $application,
                $assessment,
            )
        ) {
            return;
        }

        if ($this->followUp->transferToNextPendingResource(
            $application,
            $assessment,
        )) {
            return;
        }

        $this->followUp->releaseFollowUp(
            $application,
            $assessment,
        );
    }
}
