<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewResult;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentStatus;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use App\Models\TechnicalAssessment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ApplicationTimelineService
{
    public function hasNewerActivity(
        JobApplication $application,
        CarbonInterface $referenceAt,
        ?Model $excludedRecord = null,
        ?CarbonInterface $untilAt = null,
    ): bool {
        return $this->activities($application, $excludedRecord)
            ->contains(
                fn (array $activity): bool => $activity['date']->gt($referenceAt)
                    && (
                        $untilAt === null
                        || $activity['date']->lte($untilAt)
                    ),
            );
    }

    public function previousStatus(
        JobApplication $application,
        CarbonInterface $referenceAt,
        ?Model $excludedRecord = null,
    ): ?ApplicationStatus {
        $transitions = $this->activities($application, $excludedRecord)
            ->filter(
                fn (array $activity): bool => $activity['status'] instanceof ApplicationStatus
                    && $activity['date']->lt($referenceAt),
            );

        if ($transitions->isEmpty()) {
            return null;
        }

        $latestDate = $transitions
            ->sortByDesc('date')
            ->first()['date'];

        $latestTransitions = $transitions->filter(
            fn (array $activity): bool => $activity['date']->equalTo($latestDate),
        );

        $latestBySource = $latestTransitions
            ->groupBy('source')
            ->map(
                fn (Collection $activities): array => $activities
                    ->sortBy([
                        ['id', 'desc'],
                        ['sequence', 'desc'],
                    ])
                    ->first(),
            );

        if ($latestBySource->has('event')) {
            return $latestBySource->get('event')['status'];
        }

        $statuses = $latestBySource
            ->pluck('status')
            ->unique(
                fn (ApplicationStatus $status): string => $status->value,
            )
            ->values();

        return $statuses->count() === 1
            ? $statuses->first()
            : null;
    }

    public function resolveStatusFrom(
        JobApplication $application,
        CarbonInterface $referenceAt,
        ?ApplicationStatus $explicitStatus = null,
        ?Model $excludedRecord = null,
    ): ?ApplicationStatus {
        if ($explicitStatus !== null) {
            return $explicitStatus;
        }

        if (! $this->hasNewerActivity(
            $application,
            $referenceAt,
            $excludedRecord,
        )) {
            return $application->status;
        }

        return $this->previousStatus(
            $application,
            $referenceAt,
            $excludedRecord,
        );
    }

    private function activities(
        JobApplication $application,
        ?Model $excludedRecord = null,
    ): Collection {
        return $this->eventActivities($application, $excludedRecord)
            ->concat(
                $this->interviewActivities($application, $excludedRecord),
            )
            ->concat(
                $this->assessmentActivities($application, $excludedRecord),
            );
    }

    private function eventActivities(
        JobApplication $application,
        ?Model $excludedRecord,
    ): Collection {
        $query = $application->events()
            ->whereNotNull('occurred_at')
            ->where(function ($query): void {
                $query->where('type', '!=', JobApplicationEventType::InterviewScheduled->value)
                    ->orWhereDoesntHave('interview', function ($query): void {
                        $query->where('result', InterviewResult::Cancelled->value);
                    });
            });

        if ($excludedRecord instanceof JobApplicationEvent && $excludedRecord->exists) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        if ($excludedRecord instanceof Interview && $excludedRecord->exists) {
            $query->where(function ($query) use ($excludedRecord): void {
                $query->whereNull('interview_id')
                    ->orWhere('interview_id', '!=', $excludedRecord->getKey())
                    ->orWhere('type', '!=', JobApplicationEventType::InterviewScheduled->value);
            });
        }

        return $query->get()
            ->map(fn (JobApplicationEvent $event): array => [
                'source' => 'event',
                'id' => $event->getKey(),
                'sequence' => 1,
                'date' => $event->occurred_at,
                'status' => $event->status_to,
            ]);
    }

    private function interviewActivities(
        JobApplication $application,
        ?Model $excludedRecord,
    ): Collection {
        $query = $application->interviews()
            ->whereNotNull('interview_at')
            ->where('result', '!=', InterviewResult::Cancelled->value);

        if (
            $excludedRecord instanceof Interview
            && $excludedRecord->exists
        ) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        return $query->get()->map(
            fn (Interview $interview): array => [
                'source' => 'interview',
                'id' => $interview->getKey(),
                'sequence' => 1,
                'date' => $interview->interview_at,
                'status' => match ($interview->result) {
                    InterviewResult::Rejected => ApplicationStatus::Rejected,
                    InterviewResult::WaitingFeedback => ApplicationStatus::WaitingFeedback,
                    default => ApplicationStatus::Interview,
                },
            ],
        );
    }

    private function assessmentActivities(
        JobApplication $application,
        ?Model $excludedRecord,
    ): Collection {
        $query = $application->technicalAssessments()
            ->where('status', '!=', TechnicalAssessmentStatus::Cancelled->value);

        if (
            $excludedRecord instanceof TechnicalAssessment
            && $excludedRecord->exists
        ) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        return $query->get()->flatMap(
            function (TechnicalAssessment $assessment): array {
                $activities = [];

                $receivedAt = $assessment->received_at
                    ?? $assessment->created_at;

                if ($receivedAt !== null) {
                    $activities[] = [
                        'source' => 'assessment',
                        'id' => $assessment->getKey(),
                        'sequence' => 1,
                        'date' => $receivedAt,
                        'status' => ApplicationStatus::TechnicalTest,
                    ];
                }

                if (
                    $assessment->status === TechnicalAssessmentStatus::Finished
                    && $assessment->finished_at !== null
                ) {
                    $activities[] = [
                        'source' => 'assessment',
                        'id' => $assessment->getKey(),
                        'sequence' => 2,
                        'date' => $assessment->finished_at,
                        'status' => ApplicationStatus::WaitingFeedback,
                    ];
                }

                return $activities;
            },
        );
    }
}
