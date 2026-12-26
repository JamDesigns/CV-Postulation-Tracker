<?php

use App\Enums\ApplicationStatus;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Models\TechnicalAssessmentEvent;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-10 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createTechnicalAssessmentEventTestRecord(): TechnicalAssessment
{
    $application = JobApplication::query()->create([
        'company_id' => companyId('Technical Assessment Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    return $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => now(),
        'deadline_at' => '2026-08-20 23:59:00',
    ]);
}

test('it persists a technical assessment lifecycle event', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
        'status_to' => TechnicalAssessmentStatus::Pending,
        'result_to' => TechnicalAssessmentResult::Pending,
        'notes' => 'Technical assessment registered',
    ])->refresh();

    expect($event)
        ->toBeInstanceOf(TechnicalAssessmentEvent::class)
        ->and($event->technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($event->type)
        ->toBe(TechnicalAssessmentEventType::Registered)
        ->and($event->occurred_at)
        ->toBeInstanceOf(Carbon::class)
        ->and($event->occurred_at->toDateTimeString())
        ->toBe('2026-08-10 10:00:00')
        ->and($event->status_to)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($event->result_to)
        ->toBe(TechnicalAssessmentResult::Pending)
        ->and($event->notes)
        ->toBe('Technical assessment registered');
});

test('it casts every technical assessment event type', function (
    TechnicalAssessmentEventType $type,
) {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => $type,
        'occurred_at' => now(),
    ]);

    expect($event->fresh()->type)->toBe($type);
})->with(TechnicalAssessmentEventType::cases());

test('it casts previous and subsequent assessment statuses', function (
    TechnicalAssessmentStatus $status,
) {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::DetailsUpdated,
        'occurred_at' => now(),
        'status_from' => $status,
        'status_to' => $status,
    ])->refresh();

    expect($event->status_from)
        ->toBe($status)
        ->and($event->status_to)
        ->toBe($status);
})->with(TechnicalAssessmentStatus::cases());

test('it casts previous and subsequent assessment results', function (
    TechnicalAssessmentResult $result,
) {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::DetailsUpdated,
        'occurred_at' => now(),
        'result_from' => $result,
        'result_to' => $result,
    ])->refresh();

    expect($event->result_from)
        ->toBe($result)
        ->and($event->result_to)
        ->toBe($result);
})->with(TechnicalAssessmentResult::cases());

test('it preserves previous and subsequent status values', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Started,
        'occurred_at' => now(),
        'status_from' => TechnicalAssessmentStatus::Pending,
        'status_to' => TechnicalAssessmentStatus::InProgress,
    ])->refresh();

    expect($event->status_from)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($event->status_to)
        ->toBe(TechnicalAssessmentStatus::InProgress);
});

test('it persists structured changes as an array', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $changes = [
        'deadline_at' => [
            'old' => '2026-08-20 23:59:00',
            'new' => '2026-08-25 23:59:00',
        ],
        'notes' => [
            'old' => null,
            'new' => 'Deadline extended',
        ],
    ];

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::DeadlineChanged,
        'occurred_at' => now(),
        'changes' => $changes,
    ])->refresh();

    expect($event->changes)
        ->toBeArray()
        ->toBe($changes);
});

test('it preserves nullable event fields', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::CommentAdded,
        'occurred_at' => now(),
    ])->refresh();

    expect($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->result_from)
        ->toBeNull()
        ->and($event->result_to)
        ->toBeNull()
        ->and($event->changes)
        ->toBeNull()
        ->and($event->notes)
        ->toBeNull();
});

test('it belongs to a technical assessment', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
    ]);

    expect($event->technicalAssessment->is($assessment))
        ->toBeTrue()
        ->and(
            $assessment->history()
                ->whereKey($event->getKey())
                ->exists(),
        )
        ->toBeTrue();
});

test('it isolates lifecycle history between technical assessments', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $otherAssessment = $assessment->jobApplication
        ->technicalAssessments()
        ->create([
            'test_type' => TechnicalAssessmentType::AtHome,
            'direction' => TechnicalAssessmentDirection::Received,
            'status' => TechnicalAssessmentStatus::Pending,
            'result' => TechnicalAssessmentResult::Pending,
            'received_at' => now(),
            'deadline_at' => '2026-08-25 23:59:00',
        ]);

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
    ]);

    $otherEvent = $otherAssessment->history()->create([
        'type' => TechnicalAssessmentEventType::CommentAdded,
        'occurred_at' => now(),
        'notes' => 'Independent assessment comment',
    ]);

    expect($assessment->history()->count('*'))
        ->toBe(1)
        ->and($otherAssessment->history()->count('*'))
        ->toBe(1)
        ->and(
            $assessment->history()
                ->whereKey($otherEvent->getKey())
                ->exists(),
        )
        ->toBeFalse()
        ->and(
            $otherAssessment->history()
                ->whereKey($event->getKey())
                ->exists(),
        )
        ->toBeFalse();
});

test('it preserves previous events when adding lifecycle history', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $registeredEvent = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
        'status_to' => TechnicalAssessmentStatus::Pending,
        'notes' => 'Original registration',
    ]);

    $originalAttributes = $registeredEvent
        ->refresh()
        ->getAttributes();

    Carbon::setTestNow('2026-08-11 10:00:00');

    $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Started,
        'occurred_at' => now(),
        'status_from' => TechnicalAssessmentStatus::Pending,
        'status_to' => TechnicalAssessmentStatus::InProgress,
    ]);

    $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::CommentAdded,
        'occurred_at' => now(),
        'notes' => 'Implementation started',
    ]);

    expect($assessment->history()->count('*'))
        ->toBe(3)
        ->and($registeredEvent->fresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it does not synchronize records when creating history directly', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();
    $application = $assessment->jobApplication;

    $originalAssessmentAttributes = $assessment
        ->refresh()
        ->getAttributes();

    $originalApplicationAttributes = $application
        ->refresh()
        ->getAttributes();

    $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Completed,
        'occurred_at' => now(),
        'status_from' => TechnicalAssessmentStatus::Pending,
        'status_to' => TechnicalAssessmentStatus::Completed,
    ]);

    expect($assessment->fresh()->getAttributes())
        ->toBe($originalAssessmentAttributes)
        ->and($application->fresh()->getAttributes())
        ->toBe($originalApplicationAttributes)
        ->and($assessment->history()->count('*'))
        ->toBe(1)
        ->and($assessment->events()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it deletes lifecycle history when its assessment is deleted', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
    ]);

    $applicationId = $assessment->job_application_id;
    $assessmentId = $assessment->getKey();
    $eventId = $event->getKey();

    TechnicalAssessment::destroy($assessmentId);

    expect(
        TechnicalAssessment::query()
            ->whereKey($assessmentId)
            ->exists(),
    )->toBeFalse()
        ->and(
            TechnicalAssessmentEvent::query()
                ->whereKey($eventId)
                ->exists(),
        )
        ->toBeFalse()
        ->and(
            JobApplication::query()
                ->whereKey($applicationId)
                ->exists(),
        )
        ->toBeTrue();
});

test('it deletes lifecycle history when its application is deleted', function () {
    $assessment = createTechnicalAssessmentEventTestRecord();

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
    ]);

    $applicationId = $assessment->job_application_id;
    $assessmentId = $assessment->getKey();
    $eventId = $event->getKey();

    JobApplication::destroy($applicationId);

    expect(
        JobApplication::query()
            ->whereKey($applicationId)
            ->exists(),
    )->toBeFalse()
        ->and(
            TechnicalAssessment::query()
                ->whereKey($assessmentId)
                ->exists(),
        )
        ->toBeFalse()
        ->and(
            TechnicalAssessmentEvent::query()
                ->whereKey($eventId)
                ->exists(),
        )
        ->toBeFalse();
});
