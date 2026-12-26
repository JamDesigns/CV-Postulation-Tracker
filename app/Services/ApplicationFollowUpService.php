<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;

class ApplicationFollowUpService
{
    public function __construct(
        private readonly ApplicationTransitionService $transitions,
    ) {}

    public function canSynchronize(JobApplication $application): bool
    {
        return ! in_array($application->status, [
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
            ApplicationStatus::FollowUpSent,
        ], true);
    }

    public function canSetStatus(
        JobApplication $application,
        ApplicationStatus $status,
    ): bool {
        return $this->canSynchronize($application)
            && (
                $application->status === $status
                || $this->transitions->canTransition(
                    $application->status,
                    $status,
                )
            );
    }

    public function hasIndependentFollowUp(
        JobApplication $application,
    ): bool {
        if ($application->hasAutomaticFollowUp()) {
            return false;
        }

        return $application->next_action_at !== null
            || (
                filled($application->next_step)
                && $application->next_step !== $application->status->nextStep()
            );
    }

    public function ownsFollowUp(
        JobApplication $application,
        Interview|TechnicalAssessment $resource,
    ): bool {
        if (! $this->belongsToApplication($application, $resource)) {
            return false;
        }

        $ownerId = $resource instanceof Interview
            ? $application->follow_up_interview_id
            : $application->follow_up_technical_assessment_id;

        return $ownerId !== null
            && (int) $ownerId === (int) $resource->getKey();
    }

    public function hasOtherResourceOwner(
        JobApplication $application,
        Interview|TechnicalAssessment $resource,
    ): bool {
        return $resource instanceof Interview
            ? $application->follow_up_technical_assessment_id !== null
            : $application->follow_up_interview_id !== null;
    }

    public function belongsToApplication(
        JobApplication $application,
        Interview|TechnicalAssessment $resource,
    ): bool {
        return $application->exists
            && $resource->exists
            && (int) $resource->job_application_id === (int) $application->getKey();
    }

    public function nextPendingInterview(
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

                fn (Interview $first, Interview $second): int => (int) $first->getKey()
                    <=> (int) $second->getKey(),
            ])
            ->first();
    }

    public function nextPendingTechnicalAssessment(
        JobApplication $application,
    ): ?TechnicalAssessment {
        return $application->technicalAssessments()
            ->pendingCompletion()
            ->get()
            ->filter(
                fn (TechnicalAssessment $assessment): bool => $assessment->getPlanningDate() !== null,
            )
            ->sortBy([
                fn (TechnicalAssessment $first, TechnicalAssessment $second): int => $first->getPlanningDate()->getTimestamp()
                    <=> $second->getPlanningDate()->getTimestamp(),

                fn (TechnicalAssessment $first, TechnicalAssessment $second): int => (int) $first->getKey()
                    <=> (int) $second->getKey(),
            ])
            ->first();
    }

    public function assignPlanningFollowUp(
        JobApplication $application,
        Interview|TechnicalAssessment $resource,
    ): bool {
        if (
            ! $this->belongsToApplication($application, $resource)
            || ! $resource->isPendingCompletion()
            || $this->hasIndependentFollowUp($application)
        ) {
            return false;
        }

        $planningDate = $resource->getPlanningDate();

        if ($planningDate === null) {
            return false;
        }

        $status = $resource instanceof Interview
            ? ApplicationStatus::Interview
            : ApplicationStatus::TechnicalTest;

        if (! $this->canSetStatus($application, $status)) {
            return false;
        }

        if ($resource instanceof Interview) {
            $application->saveInterviewFollowUp(
                $resource,
                $status,
                $status->nextStep(),
                $planningDate->toDateString(),
            );
        } else {
            $application->saveTechnicalAssessmentFollowUp(
                $resource,
                $status,
                $status->nextStep(),
                $planningDate->toDateString(),
            );
        }

        return true;
    }

    public function transferToNextPendingResource(
        JobApplication $application,
        Interview|TechnicalAssessment $currentOwner,
    ): bool {
        if (
            ! $this->canSynchronize($application)
            || ! $this->ownsFollowUp($application, $currentOwner)
            || $currentOwner->isPendingCompletion()
        ) {
            return false;
        }

        $candidates = $currentOwner instanceof Interview
            ? [
                $this->nextPendingInterview($application),
                $this->nextPendingTechnicalAssessment($application),
            ]
            : [
                $this->nextPendingTechnicalAssessment($application),
                $this->nextPendingInterview($application),
            ];

        foreach ($candidates as $candidate) {
            if (
                $candidate !== null
                && $this->assignPlanningFollowUp(
                    $application,
                    $candidate,
                )
            ) {
                return true;
            }
        }

        return false;
    }

    public function assignWaitingFeedback(
        JobApplication $application,
        Interview|TechnicalAssessment $resource,
    ): bool {
        if (
            ! $this->ownsFollowUp($application, $resource)
            || $resource->status->isTerminal()
            || $resource->isPendingCompletion()
            || ! $this->canSetStatus(
                $application,
                ApplicationStatus::WaitingFeedback,
            )
        ) {
            return false;
        }

        $status = ApplicationStatus::WaitingFeedback;

        if ($resource instanceof Interview) {
            $application->saveInterviewFollowUp(
                $resource,
                $status,
                $status->nextStep(),
                null,
            );
        } else {
            $application->saveTechnicalAssessmentFollowUp(
                $resource,
                $status,
                $status->nextStep(),
                null,
            );
        }

        return true;
    }

    public function releaseFollowUp(
        JobApplication $application,
        Interview|TechnicalAssessment $resource,
        bool $clearPlanning = true,
    ): bool {
        if (
            ! $this->canSynchronize($application)
            || ! $this->ownsFollowUp($application, $resource)
        ) {
            return false;
        }

        $application->clearAutomaticFollowUp();

        if ($clearPlanning) {
            $application->forceFill([
                'next_step' => null,
                'next_action_at' => null,
            ]);
        }

        $application->save();

        return true;
    }
}
