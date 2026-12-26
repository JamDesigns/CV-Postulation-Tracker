<?php

use App\Enums\ApplicationStatus;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createTechnicalAssessmentTestApplication(
    array $attributes = [],
): JobApplication {
    return JobApplication::query()->create(array_replace([
        'company_id' => companyId('Technical Assessment Model Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ], $attributes));
}

function createTechnicalAssessmentTestRecord(
    JobApplication $application,
    array $attributes = [],
): TechnicalAssessment {
    return $application->technicalAssessments()->create(array_replace([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => '2026-08-01 09:00:00',
        'deadline_at' => '2026-08-15 23:59:00',
    ], $attributes));
}

test('it persists a technical assessment', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'source_url' => 'https://example.com/assessment',
        'delivery_url' => 'https://example.com/delivery',
        'notes' => 'Technical assessment instructions',
    ])->refresh();

    expect($assessment->job_application_id)
        ->toBe($application->getKey())
        ->and($assessment->test_type)
        ->toBe(TechnicalAssessmentType::AtHome)
        ->and($assessment->direction)
        ->toBe(TechnicalAssessmentDirection::Received)
        ->and($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->result)
        ->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->source_url)
        ->toBe('https://example.com/assessment')
        ->and($assessment->delivery_url)
        ->toBe('https://example.com/delivery')
        ->and($assessment->notes)
        ->toBe('Technical assessment instructions');
});

test('it persists every technical assessment status', function (
    TechnicalAssessmentStatus $status,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'status' => $status,
    ]);

    expect($assessment->fresh()->status)->toBe($status);
})->with(TechnicalAssessmentStatus::cases());

test('it persists every technical assessment result', function (
    TechnicalAssessmentResult $result,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'result' => $result,
    ]);

    expect($assessment->fresh()->result)->toBe($result);
})->with(TechnicalAssessmentResult::cases());

test('it casts all lifecycle dates', function () {
    $application = createTechnicalAssessmentTestApplication();

    $dates = [
        'received_at' => '2026-08-01 09:00:00',
        'scheduled_at' => '2026-08-03 10:00:00',
        'deadline_at' => '2026-08-10 23:59:00',
        'started_at' => '2026-08-03 10:00:00',
        'finished_at' => '2026-08-03 11:00:00',
        'result_communicated_at' => '2026-08-04 09:00:00',
        'cancelled_at' => '2026-08-05 09:00:00',
    ];

    $assessment = createTechnicalAssessmentTestRecord(
        $application,
        $dates,
    )->refresh();

    foreach ($dates as $field => $date) {
        expect($assessment->getAttribute($field))
            ->toBeInstanceOf(Carbon::class)
            ->and($assessment->getAttribute($field)->toDateTimeString())
            ->toBe($date);
    }
});

test('it preserves unknown historical dates', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'received_at' => null,
        'scheduled_at' => null,
        'deadline_at' => null,
        'started_at' => null,
        'finished_at' => null,
        'result_communicated_at' => null,
        'cancelled_at' => null,
    ])->refresh();

    foreach ([
        'received_at',
        'scheduled_at',
        'deadline_at',
        'started_at',
        'finished_at',
        'result_communicated_at',
        'cancelled_at',
    ] as $field) {
        expect($assessment->getAttribute($field))->toBeNull();
    }
});

test('it returns the scheduled date for a live assessment', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'test_type' => TechnicalAssessmentType::Live,
        'scheduled_at' => '2026-08-10 10:00:00',
        'deadline_at' => null,
    ]);

    expect($assessment->getPlanningDate()?->toDateTimeString())
        ->toBe('2026-08-10 10:00:00');
});

test('it returns the deadline for an at home assessment', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application);

    expect($assessment->getPlanningDate()?->toDateTimeString())
        ->toBe('2026-08-15 23:59:00');
});

test('it returns no planning date when the relevant date is unknown', function (
    TechnicalAssessmentType $type,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'test_type' => $type,
        'scheduled_at' => null,
        'deadline_at' => null,
    ]);

    expect($assessment->getPlanningDate())->toBeNull();
})->with(TechnicalAssessmentType::cases());

dataset('technical assessment pending completion statuses', [
    'pending' => [TechnicalAssessmentStatus::Pending, true],
    'in progress' => [TechnicalAssessmentStatus::InProgress, true],
    'completed' => [TechnicalAssessmentStatus::Completed, false],
    'waiting feedback' => [TechnicalAssessmentStatus::WaitingFeedback, false],
    'finished' => [TechnicalAssessmentStatus::Finished, false],
    'cancelled' => [TechnicalAssessmentStatus::Cancelled, false],
]);

test('it identifies assessments pending completion', function (
    TechnicalAssessmentStatus $status,
    bool $expected,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'status' => $status,
    ]);

    expect($assessment->isPendingCompletion())->toBe($expected);
})->with('technical assessment pending completion statuses');

test('it filters assessments pending completion', function (
    TechnicalAssessmentStatus $status,
    bool $expected,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'status' => $status,
    ]);

    expect(
        TechnicalAssessment::query()
            ->pendingCompletion()
            ->whereKey($assessment->getKey())
            ->exists(),
    )->toBe($expected);
})->with('technical assessment pending completion statuses');

test('it includes upcoming assessments only when pending completion', function (
    TechnicalAssessmentStatus $status,
    bool $expected,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'status' => $status,
    ]);

    expect(
        TechnicalAssessment::query()
            ->upcoming()
            ->whereKey($assessment->getKey())
            ->exists(),
    )->toBe($expected);
})->with('technical assessment pending completion statuses');

test('it filters upcoming assessments by their relevant planning date', function (
    TechnicalAssessmentType $type,
    ?string $date,
    bool $expected,
) {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'test_type' => $type,
        'scheduled_at' => $type === TechnicalAssessmentType::Live
            ? $date
            : null,
        'deadline_at' => $type === TechnicalAssessmentType::AtHome
            ? $date
            : null,
    ]);

    expect(
        TechnicalAssessment::query()
            ->upcoming()
            ->whereKey($assessment->getKey())
            ->exists(),
    )->toBe($expected);
})->with([
    'future live' => [
        TechnicalAssessmentType::Live,
        '2026-08-10 10:00:00',
        true,
    ],
    'future at home' => [
        TechnicalAssessmentType::AtHome,
        '2026-08-10 23:59:00',
        true,
    ],
    'overdue live' => [
        TechnicalAssessmentType::Live,
        '2026-07-31 10:00:00',
        false,
    ],
    'overdue at home' => [
        TechnicalAssessmentType::AtHome,
        '2026-07-31 23:59:00',
        false,
    ],
    'live without planning' => [
        TechnicalAssessmentType::Live,
        null,
        false,
    ],
    'at home without planning' => [
        TechnicalAssessmentType::AtHome,
        null,
        false,
    ],
    'live at current time' => [
        TechnicalAssessmentType::Live,
        '2026-08-01 09:00:00',
        true,
    ],
    'at home at current time' => [
        TechnicalAssessmentType::AtHome,
        '2026-08-01 09:00:00',
        true,
    ],
]);

test('it belongs to a job application', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application);

    expect($assessment->jobApplication->is($application))
        ->toBeTrue()
        ->and(
            $application->technicalAssessments()
                ->whereKey($assessment->getKey())
                ->exists(),
        )
        ->toBeTrue();
});

test('it exposes its attachments relationship', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application);

    expect($assessment->attachments()->count('*'))->toBe(0);
});

test('it does not synchronize the application on direct creation', function (
    TechnicalAssessmentStatus $status,
) {
    $application = createTechnicalAssessmentTestApplication([
        'next_step' => 'Preserved next step',
        'next_action_at' => '2026-08-20',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $assessment = createTechnicalAssessmentTestRecord($application, [
        'status' => $status,
    ]);

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($assessment->history()->count('*'))
        ->toBe(0)
        ->and($assessment->events()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with(TechnicalAssessmentStatus::cases());

test('it does not synchronize the application on direct update', function (
    TechnicalAssessmentStatus $status,
) {
    $application = createTechnicalAssessmentTestApplication([
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => 'Preserved next step',
        'next_action_at' => '2026-08-20',
    ]);

    $assessment = createTechnicalAssessmentTestRecord($application);

    $originalAttributes = $application->refresh()->getAttributes();

    $assessment->update([
        'status' => $status,
    ]);

    expect($assessment->fresh()->status)
        ->toBe($status)
        ->and($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($assessment->history()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with([
    TechnicalAssessmentStatus::InProgress,
    TechnicalAssessmentStatus::Completed,
    TechnicalAssessmentStatus::WaitingFeedback,
    TechnicalAssessmentStatus::Finished,
    TechnicalAssessmentStatus::Cancelled,
]);

test('it preserves final application statuses on direct persistence', function (
    ApplicationStatus $status,
) {
    $application = createTechnicalAssessmentTestApplication([
        'status' => $status,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $assessment = createTechnicalAssessmentTestRecord($application);

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
    ]);

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it exposes its specific lifecycle history', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application);

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
        'status_to' => TechnicalAssessmentStatus::Pending,
        'result_to' => TechnicalAssessmentResult::Pending,
    ]);

    expect($assessment->history()->count('*'))
        ->toBe(1)
        ->and(
            $assessment->history()
                ->whereKey($event->getKey())
                ->exists(),
        )
        ->toBeTrue();
});

test('it prevents reassignment when lifecycle history exists', function () {
    $application = createTechnicalAssessmentTestApplication();

    $otherApplication = createTechnicalAssessmentTestApplication([
        'job_title' => 'Frontend Developer',
    ]);

    $assessment = createTechnicalAssessmentTestRecord($application);

    $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
        'status_to' => TechnicalAssessmentStatus::Pending,
    ]);

    expect(fn () => $assessment->update([
        'job_application_id' => $otherApplication->getKey(),
    ]))->toThrow(ValidationException::class);

    expect($assessment->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($assessment->history()->count('*'))
        ->toBe(1);
});

test('it allows reassignment when no related records exist', function () {
    $application = createTechnicalAssessmentTestApplication();

    $otherApplication = createTechnicalAssessmentTestApplication([
        'job_title' => 'Frontend Developer',
    ]);

    $assessment = createTechnicalAssessmentTestRecord($application);

    $assessment->update([
        'job_application_id' => $otherApplication->getKey(),
    ]);

    expect($assessment->fresh()->job_application_id)
        ->toBe($otherApplication->getKey())
        ->and($application->technicalAssessments()->count('*'))
        ->toBe(0)
        ->and($otherApplication->technicalAssessments()->count('*'))
        ->toBe(1);
});

test('it preserves lifecycle history when updating assessment details', function () {
    $application = createTechnicalAssessmentTestApplication();

    $assessment = createTechnicalAssessmentTestRecord($application);

    $event = $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => now(),
        'status_to' => TechnicalAssessmentStatus::Pending,
        'notes' => 'Original registration',
    ]);

    $originalEventAttributes = $event->refresh()->getAttributes();

    $assessment->update([
        'notes' => 'Updated assessment details',
        'source_url' => 'https://example.com/updated-assessment',
    ]);

    expect($assessment->fresh()->notes)
        ->toBe('Updated assessment details')
        ->and($assessment->history()->count('*'))
        ->toBe(1)
        ->and($event->fresh()->getAttributes())
        ->toBe($originalEventAttributes);
});
