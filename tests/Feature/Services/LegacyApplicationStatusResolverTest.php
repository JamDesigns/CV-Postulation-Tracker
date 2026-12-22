<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewResult;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Services\LegacyApplicationStatusResolver;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createLegacyStatusApplication(
    ApplicationStatus $status = ApplicationStatus::FollowUpSent,
): JobApplication {
    $attributes = [
        'company_id' => companyId('Legacy Status Test Company'),
        'job_title' => 'Full Stack Developer',
    ];

    if ($status->isLegacy()) {
        return createLegacyApplication($attributes);
    }

    return JobApplication::query()->create([
        ...$attributes,
        'status' => $status,
    ]);
}

function createLegacyStatusEvent(
    JobApplication $application,
    ?ApplicationStatus $statusFrom,
    ?ApplicationStatus $statusTo,
    string $occurredAt,
    JobApplicationEventType $type = JobApplicationEventType::FollowUpSent,
): void {
    $application->events()->make([
        'type' => $type,
        'occurred_at' => $occurredAt,
        'title' => 'Historical application event',
        'status_from' => $statusFrom,
        'status_to' => $statusTo,
    ])->saveQuietly();
}

test('it preserves the current status of an active application', function (
    ApplicationStatus $status,
) {
    $application = createLegacyStatusApplication($status);

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBe($status);
})->with(ApplicationStatus::activeCases());

test('it recovers the status preceding a legacy follow up', function (
    ApplicationStatus $status,
) {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        $status,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBe($status);
})->with([
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
]);

test('it recovers the original status after consecutive follow ups', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Interview,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::FollowUpSent,
        '2026-12-03 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::FollowUpSent,
        '2026-12-04 10:00:00',
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))
        ->toBe(ApplicationStatus::Interview);
});

test('it ignores communications without a status transition', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        null,
        '2026-12-03 10:00:00',
        JobApplicationEventType::CommunicationReceived,
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))
        ->toBe(ApplicationStatus::WaitingFeedback);
});

test('it returns null when no historical events exist', function () {
    $application = createLegacyStatusApplication();

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBeNull();
});

test('it returns null when the original status is unknown', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        null,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBeNull();
});

test('it returns null when the history only contains legacy transitions', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBeNull();
});

test('it returns null when a newer transition contradicts the current status', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Sent,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::Responded,
        '2026-12-03 10:00:00',
        JobApplicationEventType::StatusChanged,
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBeNull();
});

test('it uses the effective event date instead of the insertion order', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Responded,
        ApplicationStatus::FollowUpSent,
        '2026-12-04 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Sent,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))
        ->toBe(ApplicationStatus::Responded);
});

test('it uses the event identifier when effective dates are equal', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Sent,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Responded,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))
        ->toBe(ApplicationStatus::Responded);
});

test('it does not modify the application or its historical events', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Interview,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $applicationBefore = $application->fresh()->getAttributes();

    $eventsBefore = $application->events()
        ->orderBy('id')
        ->get()
        ->map(fn ($event): array => $event->getAttributes())
        ->all();

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))
        ->toBe(ApplicationStatus::Interview)
        ->and($application->fresh()->getAttributes())
        ->toBe($applicationBefore)
        ->and(
            $application->events()
                ->orderBy('id')
                ->get()
                ->map(fn ($event): array => $event->getAttributes())
                ->all()
        )
        ->toBe($eventsBefore);
});

dataset('legacy interview activity', [
    'created before follow up' => [
        '2026-12-01 10:00:00',
        '2026-12-01 10:00:00',
        InterviewStatus::Confirmed,
        InterviewResult::Pending,
        ApplicationStatus::Interview,
    ],

    'created after follow up' => [
        '2026-12-03 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::Confirmed,
        InterviewResult::Pending,
        null,
    ],

    'updated after follow up' => [
        '2026-12-01 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::WaitingFeedback,
        InterviewResult::Pending,
        null,
    ],

    'created at the same time as follow up' => [
        '2026-12-02 10:00:00',
        '2026-12-02 10:00:00',
        InterviewStatus::Confirmed,
        InterviewResult::Pending,
        null,
    ],

    'cancelled after follow up' => [
        '2026-12-03 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::Cancelled,
        InterviewResult::Pending,
        ApplicationStatus::Interview,
    ],

    'started after follow up' => [
        '2026-12-01 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::InProgress,
        InterviewResult::Pending,
        null,
    ],

    'completed after follow up' => [
        '2026-12-01 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::Completed,
        InterviewResult::Pending,
        null,
    ],

    'passed after follow up' => [
        '2026-12-01 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::Finished,
        InterviewResult::Passed,
        null,
    ],

    'rejected after follow up' => [
        '2026-12-01 10:00:00',
        '2026-12-03 10:00:00',
        InterviewStatus::Finished,
        InterviewResult::Rejected,
        null,
    ],
]);

test('it checks potentially conflicting interview activity', function (
    string $createdAt,
    string $updatedAt,
    InterviewStatus $status,
    InterviewResult $result,
    ?ApplicationStatus $expected,
) {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Interview,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $application->interviews()->make([
        'interview_at' => '2026-12-10 10:00:00',
        'interview_type' => InterviewType::Hr,
        'status' => $status,
        'result' => $result,
    ])->forceFill([
        'created_at' => $createdAt,
        'updated_at' => $updatedAt,
    ])->saveQuietly();

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBe($expected);
})->with('legacy interview activity');

dataset('legacy technical assessment activity', [
    'received before follow up' => [
        [
            'received_at' => '2026-12-01 10:00:00',
        ],
        ApplicationStatus::TechnicalTest,
    ],

    'received after follow up' => [
        [
            'received_at' => '2026-12-03 10:00:00',
        ],
        null,
    ],

    'finished after follow up' => [
        [
            'status' => TechnicalAssessmentStatus::Finished,
            'finished_at' => '2026-12-03 10:00:00',
        ],
        null,
    ],

    'result communicated after follow up' => [
        [
            'status' => TechnicalAssessmentStatus::Finished,
            'finished_at' => '2026-12-01 15:00:00',
            'result_communicated_at' => '2026-12-03 10:00:00',
        ],
        null,
    ],

    'created after follow up' => [
        [
            'created_at' => '2026-12-03 10:00:00',
            'updated_at' => '2026-12-03 10:00:00',
        ],
        null,
    ],

    'updated after follow up' => [
        [
            'updated_at' => '2026-12-03 10:00:00',
        ],
        null,
    ],

    'received at the same time as follow up' => [
        [
            'received_at' => '2026-12-02 10:00:00',
        ],
        null,
    ],

    'cancelled after follow up' => [
        [
            'status' => TechnicalAssessmentStatus::Cancelled,
            'received_at' => '2026-12-03 10:00:00',
            'created_at' => '2026-12-03 10:00:00',
            'updated_at' => '2026-12-03 10:00:00',
        ],
        ApplicationStatus::TechnicalTest,
    ],

    'scheduled after follow up' => [
        [
            'scheduled_at' => '2026-12-10 10:00:00',
        ],
        ApplicationStatus::TechnicalTest,
    ],

    'deadline after follow up' => [
        [
            'deadline_at' => '2026-12-15 23:59:00',
        ],
        ApplicationStatus::TechnicalTest,
    ],
]);

test('it checks potentially conflicting technical assessment activity', function (
    array $attributes,
    ?ApplicationStatus $expected,
) {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    $application->technicalAssessments()->make()
        ->forceFill(array_replace([
            'test_type' => TechnicalAssessmentType::AtHome,
            'direction' => TechnicalAssessmentDirection::Received,
            'status' => TechnicalAssessmentStatus::Pending,
            'received_at' => '2026-12-01 10:00:00',
            'created_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
        ], $attributes))
        ->saveQuietly();

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))->toBe($expected);
})->with('legacy technical assessment activity');

test('it uses the latest follow up when checking conflicting activity', function () {
    $application = createLegacyStatusApplication();

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::Interview,
        ApplicationStatus::FollowUpSent,
        '2026-12-02 10:00:00',
    );

    createLegacyStatusEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::FollowUpSent,
        '2026-12-04 10:00:00',
    );

    $application->interviews()->make([
        'interview_at' => '2026-12-10 10:00:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ])->forceFill([
        'created_at' => '2026-12-01 10:00:00',
        'updated_at' => '2026-12-03 10:00:00',
    ])->saveQuietly();

    $resolver = new LegacyApplicationStatusResolver;

    expect($resolver->resolve($application))
        ->toBe(ApplicationStatus::Interview);
});
