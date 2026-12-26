<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Services\ApplicationFollowUpService;
use App\Services\TechnicalAssessmentFollowUpService;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-10 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createAssessmentFollowUpApplication(
    array $attributes = [],
): JobApplication {
    return JobApplication::query()->create(array_replace([
        'company_id' => companyId('Assessment Follow Up Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => null,
        'next_action_at' => null,
    ], $attributes));
}

function createAssessmentFollowUpRecord(
    JobApplication $application,
    array $attributes = [],
): TechnicalAssessment {
    return $application->technicalAssessments()->create(array_replace([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => now(),
        'deadline_at' => '2026-08-20 23:59:00',
    ], $attributes));
}

function createAssessmentFollowUpInterview(
    JobApplication $application,
    array $attributes = [],
): Interview {
    return $application->interviews()->create(array_replace([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
        'received_at' => now(),
        'interview_at' => '2026-08-18 10:00:00',
    ], $attributes));
}

function synchronizeAssessmentFollowUp(
    JobApplication $application,
    TechnicalAssessment $assessment,
    TechnicalAssessmentEventType $type = TechnicalAssessmentEventType::Registered,
    ?string $occurredAt = null,
): void {
    app(TechnicalAssessmentFollowUpService::class)->synchronize(
        $application->refresh(),
        $assessment->refresh(),
        $type,
        $occurredAt === null
            ? now()
            : Carbon::parse($occurredAt),
    );

    $application->refresh();
}

function assertAssessmentPlanningFollowUp(
    JobApplication $application,
    TechnicalAssessment $assessment,
    string $date,
): void {
    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe($date);
}

test('it assigns assessment follow-up from eligible application statuses', function (
    ApplicationStatus $status,
) {
    $application = createAssessmentFollowUpApplication([
        'status' => $status,
    ]);

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    assertAssessmentPlanningFollowUp(
        $application,
        $assessment,
        '2026-08-20',
    );
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
]);

test('it protects application statuses that cannot be synchronized', function (
    ApplicationStatus $status,
) {
    $application = createAssessmentFollowUpApplication([
        'status' => $status,
    ]);

    $assessment = createAssessmentFollowUpRecord($application);
    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($application->getAttributes())->toBe($before);
})->with([
    ApplicationStatus::Interview,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it assigns follow-up using the relevant assessment planning date', function (
    TechnicalAssessmentType $type,
    ?string $scheduledAt,
    ?string $deadlineAt,
    string $expected,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application, [
        'test_type' => $type,
        'scheduled_at' => $scheduledAt,
        'deadline_at' => $deadlineAt,
    ]);

    synchronizeAssessmentFollowUp($application, $assessment);

    assertAssessmentPlanningFollowUp(
        $application,
        $assessment,
        $expected,
    );
})->with([
    'live' => [
        TechnicalAssessmentType::Live,
        '2026-08-15 10:00:00',
        null,
        '2026-08-15',
    ],
    'at home' => [
        TechnicalAssessmentType::AtHome,
        null,
        '2026-08-20 23:59:00',
        '2026-08-20',
    ],
]);

test('it does not assign an undated assessment as follow-up owner', function (
    TechnicalAssessmentType $type,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application, [
        'test_type' => $type,
        'scheduled_at' => null,
        'deadline_at' => null,
    ]);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($application->getAttributes())->toBe($before);
})->with(TechnicalAssessmentType::cases());

test('it does not assign completed or terminal assessments on registration', function (
    TechnicalAssessmentStatus $status,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application, [
        'status' => $status,
    ]);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($application->getAttributes())->toBe($before);
})->with([
    TechnicalAssessmentStatus::Completed,
    TechnicalAssessmentStatus::WaitingFeedback,
    TechnicalAssessmentStatus::Finished,
    TechnicalAssessmentStatus::Cancelled,
]);

test('it preserves independently managed follow-up', function (
    array $attributes,
) {
    $application = createAssessmentFollowUpApplication($attributes);

    $assessment = createAssessmentFollowUpRecord($application);
    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($application->getAttributes())->toBe($before);
})->with([
    'manual next step' => [[
        'next_step' => 'Contact recruiter',
    ]],
    'manual next action date' => [[
        'next_action_at' => '2026-08-25',
    ]],
    'manual step and date' => [[
        'next_step' => 'Contact recruiter',
        'next_action_at' => '2026-08-25',
    ]],
]);

test('it allows automatic follow-up when the existing step is the status default', function () {
    $application = createAssessmentFollowUpApplication([
        'next_step' => ApplicationStatus::Responded->nextStep(),
    ]);

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    assertAssessmentPlanningFollowUp(
        $application,
        $assessment,
        '2026-08-20',
    );
});

test('it prioritizes the earliest pending assessment', function () {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $first);

    $second = createAssessmentFollowUpRecord($application, [
        'deadline_at' => '2026-08-15 23:59:00',
    ]);

    synchronizeAssessmentFollowUp($application, $second);

    assertAssessmentPlanningFollowUp(
        $application,
        $second,
        '2026-08-15',
    );
});

test('it preserves the earliest assessment when registering a later one', function () {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application, [
        'deadline_at' => '2026-08-15 23:59:00',
    ]);

    synchronizeAssessmentFollowUp($application, $first);

    $second = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $second);

    assertAssessmentPlanningFollowUp(
        $application,
        $first,
        '2026-08-15',
    );
});

test('it prioritizes the lowest identifier when planning dates match', function () {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application);
    $second = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $second);

    assertAssessmentPlanningFollowUp(
        $application,
        $first,
        '2026-08-20',
    );
});

test('it prioritizes overdue pending assessments', function () {
    $application = createAssessmentFollowUpApplication();

    $overdue = createAssessmentFollowUpRecord($application, [
        'received_at' => '2026-08-10 09:00:00',
        'deadline_at' => '2026-08-10 09:30:00',
    ]);

    $future = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $future);

    assertAssessmentPlanningFollowUp(
        $application,
        $overdue,
        '2026-08-10',
    );
});

test('it excludes undated and completed assessments from planning candidates', function () {
    $application = createAssessmentFollowUpApplication();

    createAssessmentFollowUpRecord($application, [
        'deadline_at' => null,
    ]);

    createAssessmentFollowUpRecord($application, [
        'status' => TechnicalAssessmentStatus::Completed,
        'deadline_at' => '2026-08-12 23:59:00',
    ]);

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    assertAssessmentPlanningFollowUp(
        $application,
        $assessment,
        '2026-08-20',
    );
});

test('it preserves interview follow-up ownership', function (
    ApplicationStatus $status,
) {
    $application = createAssessmentFollowUpApplication();

    $interview = createAssessmentFollowUpInterview($application);

    $application->saveInterviewFollowUp(
        $interview,
        $status,
        $status->nextStep(),
        $status === ApplicationStatus::Interview
            ? '2026-08-18'
            : null,
    );

    $assessment = createAssessmentFollowUpRecord($application);
    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($application->getAttributes())->toBe($before);
})->with([
    ApplicationStatus::Interview,
    ApplicationStatus::WaitingFeedback,
]);

test('it rejects synchronization with an assessment from another application', function () {
    $application = createAssessmentFollowUpApplication();

    $otherApplication = createAssessmentFollowUpApplication([
        'job_title' => 'Frontend Developer',
    ]);

    $assessment = createAssessmentFollowUpRecord($otherApplication);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($application->getAttributes())->toBe($before);
});

test('it updates planning when the owning assessment is rescheduled', function (
    TechnicalAssessmentType $type,
    TechnicalAssessmentEventType $eventType,
    string $field,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application, [
        'test_type' => $type,
        'scheduled_at' => $type === TechnicalAssessmentType::Live
            ? '2026-08-20 10:00:00'
            : null,
        'deadline_at' => $type === TechnicalAssessmentType::AtHome
            ? '2026-08-20 23:59:00'
            : null,
    ]);

    synchronizeAssessmentFollowUp($application, $assessment);

    $assessment->update([
        $field => '2026-08-25 10:00:00',
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        $eventType,
    );

    assertAssessmentPlanningFollowUp(
        $application,
        $assessment,
        '2026-08-25',
    );
})->with([
    'reschedule live assessment' => [
        TechnicalAssessmentType::Live,
        TechnicalAssessmentEventType::Rescheduled,
        'scheduled_at',
    ],
    'change at home deadline' => [
        TechnicalAssessmentType::AtHome,
        TechnicalAssessmentEventType::DeadlineChanged,
        'deadline_at',
    ],
]);

test('it transfers planning when the current deadline becomes later', function () {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application, [
        'deadline_at' => '2026-08-15 23:59:00',
    ]);

    $second = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $first);

    $first->update([
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $first,
        TechnicalAssessmentEventType::DeadlineChanged,
    );

    assertAssessmentPlanningFollowUp(
        $application,
        $second,
        '2026-08-20',
    );
});

test('it recalculates planning when a non-owning assessment becomes earlier', function () {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application);
    $second = createAssessmentFollowUpRecord($application, [
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    synchronizeAssessmentFollowUp($application, $first);

    $second->update([
        'deadline_at' => '2026-08-15 23:59:00',
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $second,
        TechnicalAssessmentEventType::DeadlineChanged,
    );

    assertAssessmentPlanningFollowUp(
        $application,
        $second,
        '2026-08-15',
    );
});

test('it does not establish ownership through a planning change alone', function () {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        TechnicalAssessmentEventType::DeadlineChanged,
    );

    expect($application->getAttributes())->toBe($before);
});

test('it moves the owning assessment to waiting feedback', function (
    TechnicalAssessmentStatus $status,
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $assessment->update([
        'status' => $status,
        'finished_at' => now(),
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        $eventType,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
})->with([
    'completed' => [
        TechnicalAssessmentStatus::Completed,
        TechnicalAssessmentEventType::Completed,
    ],
    'waiting feedback' => [
        TechnicalAssessmentStatus::WaitingFeedback,
        TechnicalAssessmentEventType::WaitingFeedback,
    ],
]);

dataset('assessment follow-up completion events', [
    'completed' => [
        TechnicalAssessmentStatus::Completed,
        TechnicalAssessmentEventType::Completed,
    ],
    'waiting feedback' => [
        TechnicalAssessmentStatus::WaitingFeedback,
        TechnicalAssessmentEventType::WaitingFeedback,
    ],
    'result received' => [
        TechnicalAssessmentStatus::Finished,
        TechnicalAssessmentEventType::ResultReceived,
    ],
    'cancelled' => [
        TechnicalAssessmentStatus::Cancelled,
        TechnicalAssessmentEventType::Cancelled,
    ],
]);

test('it transfers follow-up to another pending assessment', function (
    TechnicalAssessmentStatus $status,
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application, [
        'deadline_at' => '2026-08-15 23:59:00',
    ]);

    $second = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $first);

    $first->update([
        'status' => $status,
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $first,
        $eventType,
    );

    assertAssessmentPlanningFollowUp(
        $application,
        $second,
        '2026-08-20',
    );
})->with('assessment follow-up completion events');

test('it transfers follow-up to a pending interview when no assessment remains', function (
    TechnicalAssessmentStatus $status,
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $interview = createAssessmentFollowUpInterview($application);

    $assessment->update([
        'status' => $status,
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        $eventType,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-18');
})->with('assessment follow-up completion events');

test('it prioritizes another assessment over an earlier pending interview', function () {
    $application = createAssessmentFollowUpApplication();

    $first = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $first);

    $second = createAssessmentFollowUpRecord($application, [
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    createAssessmentFollowUpInterview($application, [
        'interview_at' => '2026-08-15 10:00:00',
    ]);

    $first->update([
        'status' => TechnicalAssessmentStatus::Completed,
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $first,
        TechnicalAssessmentEventType::Completed,
    );

    assertAssessmentPlanningFollowUp(
        $application,
        $second,
        '2026-08-25',
    );
});

test('it releases ownership after a terminal assessment event without another candidate', function (
    TechnicalAssessmentStatus $status,
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $assessment->update([
        'status' => $status,
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        $eventType,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
})->with([
    'result received' => [
        TechnicalAssessmentStatus::Finished,
        TechnicalAssessmentEventType::ResultReceived,
    ],
    'cancelled' => [
        TechnicalAssessmentStatus::Cancelled,
        TechnicalAssessmentEventType::Cancelled,
    ],
]);

test('it releases waiting feedback ownership without changing application status', function () {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Completed,
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        TechnicalAssessmentEventType::Completed,
    );

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
    ]);

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        TechnicalAssessmentEventType::ResultReceived,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it preserves ownership when another assessment completes or terminates', function (
    TechnicalAssessmentStatus $status,
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $owner = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $owner);

    $other = createAssessmentFollowUpRecord($application, [
        'status' => $status,
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp(
        $application,
        $other,
        $eventType,
    );

    expect($application->getAttributes())->toBe($before);
})->with('assessment follow-up completion events');

test('it does not release ownership for a non-terminal result event', function () {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        TechnicalAssessmentEventType::ResultReceived,
    );

    expect($application->getAttributes())->toBe($before);
});

test('it preserves manual follow-up after automatic ownership is removed', function (
    TechnicalAssessmentStatus $status,
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $application->clearAutomaticFollowUp();

    $application->forceFill([
        'next_step' => 'Manual recruiter follow-up',
        'next_action_at' => '2026-08-28',
    ])->save();

    $assessment->update([
        'status' => $status,
    ]);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        $eventType,
    );

    expect($application->getAttributes())->toBe($before);
})->with('assessment follow-up completion events');

test('it preserves follow-up for retrospective assessment activity', function () {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    Carbon::setTestNow('2026-08-12 10:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Newer independent activity',
        'body' => 'Application reviewed independently',
    ]);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        TechnicalAssessmentEventType::Registered,
        '2026-08-11 10:00:00',
    );

    expect($application->getAttributes())->toBe($before);
});

test('it does not synchronize follow-up for informational lifecycle events', function (
    TechnicalAssessmentEventType $eventType,
) {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    $before = $application->refresh()->getAttributes();

    synchronizeAssessmentFollowUp(
        $application,
        $assessment,
        $eventType,
    );

    expect($application->getAttributes())->toBe($before);
})->with([
    TechnicalAssessmentEventType::Started,
    TechnicalAssessmentEventType::CommentAdded,
    TechnicalAssessmentEventType::DetailsUpdated,
]);

test('it does not create history or application events during follow-up synchronization', function () {
    $application = createAssessmentFollowUpApplication();

    $assessment = createAssessmentFollowUpRecord($application);

    synchronizeAssessmentFollowUp($application, $assessment);

    expect($assessment->history()->count('*'))
        ->toBe(0)
        ->and($assessment->events()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it protects the legacy application status from automatic follow-up', function () {
    $application = new JobApplication;

    $application->forceFill([
        'status' => ApplicationStatus::FollowUpSent,
    ]);

    expect(
        app(ApplicationFollowUpService::class)
            ->canSynchronize($application),
    )->toBeFalse();
});
