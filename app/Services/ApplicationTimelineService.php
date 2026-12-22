<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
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
            untilAt: now(),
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
            ->whereNotNull('occurred_at');

        if ($excludedRecord instanceof JobApplicationEvent && $excludedRecord->exists) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        if ($excludedRecord instanceof Interview && $excludedRecord->exists) {
            $interviewEventTypes = collect(JobApplicationEventType::cases())
                ->filter(
                    fn (JobApplicationEventType $type): bool => $type->isInterviewEvent(),
                )
                ->map(
                    fn (JobApplicationEventType $type): string => $type->value,
                )
                ->all();

            $query->where(function ($query) use ($excludedRecord, $interviewEventTypes): void {
                $query->whereNull('interview_id')
                    ->orWhere('interview_id', '!=', $excludedRecord->getKey())
                    ->orWhereNotIn('type', $interviewEventTypes);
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
            ->with(['history', 'events']);

        if (
            $excludedRecord instanceof Interview
            && $excludedRecord->exists
        ) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        return $query->get()->flatMap(
            function (Interview $interview): array {
                $activities = [];

                $generalEvents = $interview->events
                    ->filter(
                        fn (JobApplicationEvent $event): bool => $event->isInterviewLifecycleEvent(),
                    );

                if ($interview->history->isNotEmpty()) {
                    foreach ($interview->history as $historyEvent) {
                        $hasGeneralEvent = $generalEvents->contains(
                            fn (JobApplicationEvent $event): bool => $event->occurred_at !== null
                                && $event->occurred_at->equalTo(
                                    $historyEvent->occurred_at,
                                ),
                        );

                        if ($hasGeneralEvent) {
                            continue;
                        }

                        $activities[] = [
                            'source' => 'interview',
                            'id' => $interview->getKey(),
                            'sequence' => $historyEvent->getKey(),
                            'date' => $historyEvent->occurred_at,
                            'status' => null,
                        ];
                    }

                    return $activities;
                }

                $registeredAt = $interview->received_at
                    ?? $interview->created_at;

                if (
                    $registeredAt !== null
                    && $generalEvents->isEmpty()
                ) {
                    $activities[] = [
                        'source' => 'interview',
                        'id' => $interview->getKey(),
                        'sequence' => 1,
                        'date' => $registeredAt,
                        'status' => null,
                    ];
                }

                $effectiveDates = [
                    2 => $interview->started_at,
                    3 => $interview->finished_at,
                    4 => $interview->result_communicated_at,
                    5 => $interview->cancelled_at,
                ];

                foreach ($effectiveDates as $sequence => $date) {
                    if ($date === null) {
                        continue;
                    }

                    $hasGeneralEvent = $generalEvents->contains(
                        fn (JobApplicationEvent $event): bool => $event->occurred_at !== null
                            && $event->occurred_at->equalTo($date),
                    );

                    if ($hasGeneralEvent) {
                        continue;
                    }

                    $activities[] = [
                        'source' => 'interview',
                        'id' => $interview->getKey(),
                        'sequence' => $sequence,
                        'date' => $date,
                        'status' => null,
                    ];
                }

                return $activities;
            },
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
