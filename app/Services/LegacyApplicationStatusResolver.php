<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Enums\TechnicalAssessmentStatus;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;

class LegacyApplicationStatusResolver
{
    public function resolve(JobApplication $application): ?ApplicationStatus
    {
        if (! $application->status->isLegacy()) {
            return $application->status;
        }

        $events = $application->events()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();

        $latestFollowUpAt = null;

        foreach ($events as $event) {
            $statusTo = $event->status_to;
            $statusFrom = $event->status_from;

            if ($statusTo === ApplicationStatus::FollowUpSent) {
                if ($event->occurred_at === null) {
                    return null;
                }

                $latestFollowUpAt ??= $event->occurred_at;

                if (
                    $statusFrom instanceof ApplicationStatus
                    && ! $statusFrom->isLegacy()
                ) {
                    if ($this->hasPotentiallyConflictingActivity(
                        $application,
                        $latestFollowUpAt,
                    )) {
                        return null;
                    }

                    return $statusFrom;
                }

                continue;
            }

            if (
                $statusTo instanceof ApplicationStatus
                && ! $statusTo->isLegacy()
            ) {
                return null;
            }
        }

        return null;
    }

    private function hasPotentiallyConflictingActivity(
        JobApplication $application,
        Carbon $referenceAt,
    ): bool {
        return $this->hasPotentiallyConflictingInterview(
            $application,
            $referenceAt,
        ) || $this->hasPotentiallyConflictingAssessment(
            $application,
            $referenceAt,
        );
    }

    private function hasPotentiallyConflictingInterview(
        JobApplication $application,
        Carbon $referenceAt,
    ): bool {
        return $application->interviews()
            ->where(function ($query): void {
                $query->whereNull('status')
                    ->orWhere(
                        'status',
                        '!=',
                        InterviewStatus::Cancelled->value,
                    );
            })
            ->where(function ($query) use ($referenceAt): void {
                $query->where('received_at', '>=', $referenceAt)
                    ->orWhere('started_at', '>=', $referenceAt)
                    ->orWhere('finished_at', '>=', $referenceAt)
                    ->orWhere('result_communicated_at', '>=', $referenceAt)
                    ->orWhere('created_at', '>=', $referenceAt)
                    ->orWhere('updated_at', '>=', $referenceAt)
                    ->orWhereHas(
                        'history',
                        function ($query) use ($referenceAt): void {
                            $query->where(
                                'occurred_at',
                                '>=',
                                $referenceAt,
                            );
                        },
                    );
            })
            ->exists();
    }

    private function hasPotentiallyConflictingAssessment(
        JobApplication $application,
        Carbon $referenceAt,
    ): bool {
        return $application->technicalAssessments()
            ->where(function ($query): void {
                $query->whereNull('status')
                    ->orWhere(
                        'status',
                        '!=',
                        TechnicalAssessmentStatus::Cancelled->value,
                    );
            })
            ->where(function ($query) use ($referenceAt): void {
                $query->where('received_at', '>=', $referenceAt)
                    ->orWhere('started_at', '>=', $referenceAt)
                    ->orWhere('finished_at', '>=', $referenceAt)
                    ->orWhere('result_communicated_at', '>=', $referenceAt)
                    ->orWhere('created_at', '>=', $referenceAt)
                    ->orWhere('updated_at', '>=', $referenceAt)
                    ->orWhereHas(
                        'history',
                        function ($query) use ($referenceAt): void {
                            $query->where(
                                'occurred_at',
                                '>=',
                                $referenceAt,
                            );
                        },
                    );
            })
            ->exists();
    }
}
