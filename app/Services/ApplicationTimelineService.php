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
    public function isHistorical(
        JobApplication $application,
        CarbonInterface $referenceAt,
        ?Model $excludedRecord = null,
    ): bool {
        if (
            $application->created_at !== null
            && $referenceAt->copy()->startOfDay()->lt(
                $application->created_at->copy()->startOfDay(),
            )
        ) {
            return true;
        }

        return $this->hasNewerActivity(
            $application,
            $referenceAt,
            $excludedRecord,
            untilAt: now(),
        );
    }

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

        if (! $this->isHistorical(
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
            ->whereNotNull('occurred_at');

        if (
            $excludedRecord instanceof JobApplicationEvent
            && $excludedRecord->exists
        ) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        if (
            $excludedRecord instanceof Interview
            && $excludedRecord->exists
        ) {
            $interviewEventTypes = collect(JobApplicationEventType::cases())
                ->filter(
                    fn (JobApplicationEventType $type): bool => $type->isInterviewEvent(),
                )
                ->map(
                    fn (JobApplicationEventType $type): string => $type->value,
                )
                ->all();

            $query->where(function ($query) use (
                $excludedRecord,
                $interviewEventTypes,
            ): void {
                $query->whereNull('interview_id')
                    ->orWhere('interview_id', '!=', $excludedRecord->getKey())
                    ->orWhereNotIn('type', $interviewEventTypes);
            });
        }

        if (
            $excludedRecord instanceof TechnicalAssessment
            && $excludedRecord->exists
        ) {
            $assessmentEventTypes = collect(JobApplicationEventType::cases())
                ->filter(
                    fn (JobApplicationEventType $type): bool => $type->isTechnicalAssessmentEvent(),
                )
                ->map(
                    fn (JobApplicationEventType $type): string => $type->value,
                )
                ->all();

            $query->where(function ($query) use (
                $excludedRecord,
                $assessmentEventTypes,
            ): void {
                $query->whereNull('technical_assessment_id')
                    ->orWhere(
                        'technical_assessment_id',
                        '!=',
                        $excludedRecord->getKey(),
                    )
                    ->orWhereNotIn('type', $assessmentEventTypes);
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
            fn (Interview $interview): array => $this->resourceActivities(
                $interview,
                'interview',
                $interview->events->filter(
                    fn (JobApplicationEvent $event): bool => $event->isInterviewLifecycleEvent(),
                ),
            ),
        );
    }

    private function assessmentActivities(
        JobApplication $application,
        ?Model $excludedRecord,
    ): Collection {
        $query = $application->technicalAssessments()
            ->with(['history', 'events']);

        if (
            $excludedRecord instanceof TechnicalAssessment
            && $excludedRecord->exists
        ) {
            $query->where('id', '!=', $excludedRecord->getKey());
        }

        return $query->get()->flatMap(
            fn (TechnicalAssessment $assessment): array => $this->resourceActivities(
                $assessment,
                'assessment',
                $assessment->events->filter(
                    fn (JobApplicationEvent $event): bool => $event->isTechnicalAssessmentLifecycleEvent(),
                ),
            ),
        );
    }

    private function resourceActivities(
        Interview|TechnicalAssessment $resource,
        string $source,
        Collection $generalEvents,
    ): array {
        $activities = [];

        // Preserve the historical inference only for assessments without
        // evidence of the explicit lifecycle introduced for new records.
        $legacyAssessment = $resource instanceof TechnicalAssessment
            && $resource->history->isEmpty()
            && $generalEvents->isEmpty()
            && $resource->started_at === null
            && $resource->result_communicated_at === null
            && $resource->cancelled_at === null
            && in_array($resource->status, [
                TechnicalAssessmentStatus::Pending,
                TechnicalAssessmentStatus::Finished,
                TechnicalAssessmentStatus::Cancelled,
            ], true);

        if ($legacyAssessment && $resource->status === TechnicalAssessmentStatus::Cancelled) {
            return [];
        }

        foreach ($resource->history as $historyEvent) {
            if ($historyEvent->occurred_at === null) {
                continue;
            }

            if ($this->containsActivityAt(
                $generalEvents,
                $historyEvent->occurred_at,
            )) {
                continue;
            }

            $activities[] = [
                'source' => $source,
                'id' => $resource->getKey(),
                'sequence' => $historyEvent->getKey(),
                'date' => $historyEvent->occurred_at,
                'status' => null,
            ];
        }

        $registeredAt = $resource->received_at
            ?? $resource->created_at;

        if (
            $registeredAt !== null
            && ! $this->containsActivityAt(
                $generalEvents,
                $registeredAt,
            )
            && ! $this->containsActivityAt(
                $resource->history,
                $registeredAt,
            )
            && (
                $resource->received_at !== null
                || (
                    $generalEvents->isEmpty()
                    && ! $resource->history->contains(
                        fn ($event): bool => $event->type->value === 'registered',
                    )
                )
            )
        ) {
            $activities[] = [
                'source' => $source,
                'id' => $resource->getKey(),
                'sequence' => 1,
                'date' => $registeredAt,
                'status' => $legacyAssessment
                    ? ApplicationStatus::TechnicalTest
                    : null,
            ];
        }

        $effectiveDates = [
            2 => $resource->started_at,
            3 => $resource->finished_at,
            4 => $resource->result_communicated_at,
            5 => $resource->cancelled_at,
        ];

        foreach ($effectiveDates as $sequence => $date) {
            if ($date === null) {
                continue;
            }

            if (
                $this->containsActivityAt($generalEvents, $date)
                || $this->containsActivityAt($resource->history, $date)
            ) {
                continue;
            }

            $activities[] = [
                'source' => $source,
                'id' => $resource->getKey(),
                'sequence' => $sequence,
                'date' => $date,
                'status' => $legacyAssessment
                    && $sequence === 3
                    && $resource->status === TechnicalAssessmentStatus::Finished
                        ? ApplicationStatus::WaitingFeedback
                        : null,
            ];
        }

        return $activities;
    }

    private function containsActivityAt(
        Collection $events,
        CarbonInterface $date,
    ): bool {
        return $events->contains(
            fn (Model $event): bool => $event->occurred_at !== null
                && $event->occurred_at->equalTo($date),
        );
    }
}
