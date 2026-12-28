<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use App\Models\TechnicalAssessment;
use App\Services\ApplicationTimelineService;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createTimelineApplication(
    ApplicationStatus $status = ApplicationStatus::Responded,
): JobApplication {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Timeline Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => $status,
    ]);

    $application->forceFill([
        'created_at' => '2026-12-01 08:00:00',
    ])->saveQuietly();

    return $application;
}

function createTimelineEvent(
    JobApplication $application,
    string $occurredAt,
    ?ApplicationStatus $statusTo = null,
): JobApplicationEvent {
    $event = $application->events()->make([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => $occurredAt,
        'title' => 'Timeline event',
        'status_to' => $statusTo,
    ]);

    $event->saveQuietly();

    return $event;
}

function createTimelineInterview(
    JobApplication $application,
    ?string $interviewAt,
    InterviewResult $result = InterviewResult::Pending,
    InterviewStatus $status = InterviewStatus::Confirmed,
): Interview {
    $interview = $application->interviews()->make([
        'interview_at' => $interviewAt,
        'received_at' => $interviewAt ?? '2026-12-01 09:00:00',
        'status' => $status,
        'interview_type' => InterviewType::Hr,
        'result' => $result,
    ]);

    $interview->saveQuietly();

    return $interview;
}

function createTimelineAssessment(
    JobApplication $application,
    ?string $receivedAt,
    TechnicalAssessmentStatus $status = TechnicalAssessmentStatus::Pending,
    ?string $finishedAt = null,
): TechnicalAssessment {
    $assessment = $application->technicalAssessments()->make([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => $status,
        'received_at' => $receivedAt,
        'finished_at' => $finishedAt,
    ]);

    $assessment->saveQuietly();

    return $assessment;
}

test('it detects no newer activity for an empty timeline', function () {
    $application = createTimelineApplication();
    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeFalse();
});

test('it detects a newer event with or without a destination status', function (
    ?ApplicationStatus $status,
) {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-06 10:00:00',
        $status,
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeTrue();
})->with([
    'with destination' => [ApplicationStatus::Responded],
    'without destination' => [null],
]);

test('it detects a newer interview', function () {
    $application = createTimelineApplication();

    createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeTrue();
});

test('it detects a newer technical assessment reception', function () {
    $application = createTimelineApplication();

    createTimelineAssessment(
        $application,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeTrue();
});

test('it detects a newer technical assessment completion', function () {
    $application = createTimelineApplication();

    createTimelineAssessment(
        $application,
        '2026-12-03 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeTrue();
});

test('it uses the creation date when an assessment reception date is missing', function () {
    $application = createTimelineApplication();

    createTimelineAssessment($application, null);

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-10 08:00:00'),
    ))->toBeTrue()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-10 10:00:00'),
        ))->toBe(ApplicationStatus::TechnicalTest);
});

test('it does not treat an equal activity date as newer', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-05 10:00:00',
        ApplicationStatus::Sent,
    );

    createTimelineInterview(
        $application,
        '2026-12-05 10:00:00',
    );

    createTimelineAssessment(
        $application,
        '2026-12-05 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeFalse();
});

test('it preserves cancelled interview activity but ignores cancelled assessments', function () {
    $application = createTimelineApplication();

    createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
        InterviewResult::Pending,
        InterviewStatus::Cancelled,
    );

    createTimelineAssessment(
        $application,
        '2026-12-07 10:00:00',
        TechnicalAssessmentStatus::Cancelled,
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeTrue()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-08 10:00:00'),
        ))->toBeNull();
});

test('it detects reception activity for interviews without a scheduled date', function () {
    $application = createTimelineApplication();

    createTimelineInterview($application, null);

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-01 08:00:00'),
    ))->toBeTrue()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-05 10:00:00'),
        ))->toBeNull();
});

test('it ignores assessment scheduling and deadline dates as transitions', function () {
    $application = createTimelineApplication();

    $assessment = createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
    );

    $assessment->forceFill([
        'scheduled_at' => '2026-12-06 10:00:00',
        'deadline_at' => '2026-12-08 10:00:00',
    ])->saveQuietly();

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeFalse()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-09 10:00:00'),
        ))->toBe(ApplicationStatus::TechnicalTest);
});

test('it excludes the event being processed', function () {
    $application = createTimelineApplication();

    $event = createTimelineEvent(
        $application,
        '2026-12-06 10:00:00',
        ApplicationStatus::Sent,
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
        $event,
    ))->toBeFalse()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-07 10:00:00'),
            $event,
        ))->toBeNull();
});

test('it excludes the interview being processed', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
        $interview,
    ))->toBeFalse()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-07 10:00:00'),
            $interview,
        ))->toBeNull();
});

test('it excludes both transitions of the assessment being processed', function () {
    $application = createTimelineApplication();

    $assessment = createTimelineAssessment(
        $application,
        '2026-12-06 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-07 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
        $assessment,
    ))->toBeFalse()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-08 10:00:00'),
            $assessment,
        ))->toBeNull();
});

test('it does not include activity from another application', function () {
    $application = createTimelineApplication();

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Other Timeline Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    createTimelineEvent(
        $otherApplication,
        '2026-12-06 10:00:00',
        ApplicationStatus::Sent,
    );

    createTimelineInterview(
        $otherApplication,
        '2026-12-07 10:00:00',
    );

    createTimelineAssessment(
        $otherApplication,
        '2026-12-08 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeFalse()
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-09 10:00:00'),
        ))->toBeNull();
});

test('it returns null when no previous transition exists', function () {
    $application = createTimelineApplication();
    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeNull();
});

test('it ignores events without a destination when resolving previous status', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-02 10:00:00',
        ApplicationStatus::Sent,
    );

    createTimelineEvent(
        $application,
        '2026-12-04 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBe(ApplicationStatus::Sent);
});

test('it does not derive previous application status from an interview result', function (
    InterviewResult $result,
) {
    $application = createTimelineApplication();

    createTimelineInterview(
        $application,
        '2026-12-03 10:00:00',
        $result,
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeNull();
})->with(InterviewResult::cases());

test('it distinguishes assessment reception from completion', function () {
    $application = createTimelineApplication();

    createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
    ))->toBe(ApplicationStatus::TechnicalTest)
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-07 10:00:00'),
        ))->toBe(ApplicationStatus::WaitingFeedback);
});

test('it selects the latest transition across all activity sources', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-02 10:00:00',
        ApplicationStatus::Sent,
    );

    createTimelineInterview(
        $application,
        '2026-12-04 10:00:00',
    );

    createTimelineAssessment(
        $application,
        '2026-12-06 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-08 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-03 10:00:00'),
    ))->toBe(ApplicationStatus::Sent)
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-05 10:00:00'),
        ))->toBe(ApplicationStatus::Sent)
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-07 10:00:00'),
        ))->toBe(ApplicationStatus::TechnicalTest)
        ->and($service->previousStatus(
            $application,
            Carbon::parse('2026-12-09 10:00:00'),
        ))->toBe(ApplicationStatus::WaitingFeedback);
});

test('it excludes transitions at the exact reference date', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-05 10:00:00',
        ApplicationStatus::Sent,
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeNull();
});

test('it uses the highest event identifier to resolve equal dates', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-05 10:00:00',
        ApplicationStatus::Sent,
    );

    createTimelineEvent(
        $application,
        '2026-12-05 10:00:00',
        ApplicationStatus::Responded,
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::Responded);
});

test('it prioritizes an explicit event transition over other sources at the same date', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-05 10:00:00',
        ApplicationStatus::Responded,
    );

    createTimelineInterview(
        $application,
        '2026-12-05 10:00:00',
    );

    createTimelineAssessment(
        $application,
        '2026-12-05 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::Responded);
});

test('it uses assessment transitions when interview activity has no destination status', function () {
    $application = createTimelineApplication();

    createTimelineInterview(
        $application,
        '2026-12-05 10:00:00',
    );

    createTimelineAssessment(
        $application,
        '2026-12-05 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::TechnicalTest);
});

test('it preserves assessment completion alongside interview activity', function () {
    $application = createTimelineApplication();

    createTimelineInterview(
        $application,
        '2026-12-05 10:00:00',
        InterviewResult::Pending,
        InterviewStatus::WaitingFeedback,
    );

    createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-05 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::WaitingFeedback);
});

test('it preserves a historical legacy destination when resolving previous status', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-05 10:00:00',
        ApplicationStatus::FollowUpSent,
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::FollowUpSent);
});

test('it resolves the current application status when no newer activity exists', function () {
    $application = createTimelineApplication(
        ApplicationStatus::TechnicalTest,
    );

    createTimelineEvent(
        $application,
        '2026-12-02 10:00:00',
        ApplicationStatus::Sent,
    );

    $service = new ApplicationTimelineService;

    expect($service->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBe(ApplicationStatus::TechnicalTest);
});

test('it resolves the historical status when newer activity exists', function () {
    $application = createTimelineApplication(
        ApplicationStatus::TechnicalTest,
    );

    createTimelineEvent(
        $application,
        '2026-12-02 10:00:00',
        ApplicationStatus::Sent,
    );

    createTimelineAssessment(
        $application,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
    ))->toBe(ApplicationStatus::Sent);
});

test('it returns null for a historical event without a previous transition', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-06 10:00:00',
        ApplicationStatus::Responded,
    );

    $service = new ApplicationTimelineService;

    expect($service->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
    ))->toBeNull();
});

test('it preserves an explicitly provided previous status', function (
    ApplicationStatus $status,
) {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-06 10:00:00',
        ApplicationStatus::Responded,
    );

    $service = new ApplicationTimelineService;

    expect($service->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
        $status,
    ))->toBe($status);
})->with(ApplicationStatus::cases());

test('it excludes the processed record when resolving previous status', function () {
    $application = createTimelineApplication(
        ApplicationStatus::Responded,
    );

    $event = createTimelineEvent(
        $application,
        '2026-12-06 10:00:00',
        ApplicationStatus::TechnicalTest,
    );

    $service = new ApplicationTimelineService;

    expect($service->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
        excludedRecord: $event,
    ))->toBe(ApplicationStatus::Responded);
});

test('it does not modify the application or its timeline records', function () {
    $application = createTimelineApplication();

    $event = createTimelineEvent(
        $application,
        '2026-12-02 10:00:00',
        ApplicationStatus::Sent,
    );

    $interview = createTimelineInterview(
        $application,
        '2026-12-04 10:00:00',
    );

    $assessment = createTimelineAssessment(
        $application,
        '2026-12-06 10:00:00',
    );

    $records = collect([
        $application,
        $event,
        $interview,
        $assessment,
    ]);

    $originalAttributes = $records->map(
        fn ($record): array => $record->refresh()->getAttributes(),
    );

    $service = new ApplicationTimelineService;
    $referenceAt = Carbon::parse('2026-12-05 10:00:00');
    $originalReference = $referenceAt->copy();

    $service->hasNewerActivity($application, $referenceAt);
    $service->previousStatus($application, $referenceAt);
    $service->resolveStatusFrom($application, $referenceAt);

    $currentAttributes = $records->map(
        fn ($record): array => $record->refresh()->getAttributes(),
    );

    expect($currentAttributes->all())
        ->toBe($originalAttributes->all())
        ->and($referenceAt->equalTo($originalReference))
        ->toBeTrue();
});

test('it prioritizes assessment completion when reception and completion dates are equal', function () {
    $application = createTimelineApplication();

    createTimelineAssessment(
        $application,
        '2026-12-05 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-05 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::WaitingFeedback);
});

test('it prioritizes the highest assessment identifier before its internal sequence', function () {
    $application = createTimelineApplication();

    createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-05 10:00:00',
    );

    createTimelineAssessment(
        $application,
        '2026-12-05 10:00:00',
    );

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBe(ApplicationStatus::TechnicalTest);
});

test('it does not infer application transitions from interviews with equal dates', function () {
    $application = createTimelineApplication();

    createTimelineInterview(
        $application,
        '2026-12-05 10:00:00',
        InterviewResult::Pending,
    );

    $interview = $application->interviews()->make([
        'interview_at' => '2026-12-05 10:00:00',
        'interview_type' => InterviewType::Technical,
        'result' => InterviewResult::Pending,
        'status' => InterviewStatus::WaitingFeedback,
    ]);

    $interview->saveQuietly();

    $service = new ApplicationTimelineService;

    expect($service->previousStatus(
        $application,
        Carbon::parse('2026-12-06 10:00:00'),
    ))->toBeNull();
});

test('it excludes the scheduled event linked to the interview being processed', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Retrospectively scheduled interview',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);
    $referenceAt = Carbon::parse('2026-12-02 10:00:00');

    expect($timeline->hasNewerActivity(
        $application,
        $referenceAt,
    ))->toBeTrue()
        ->and($timeline->hasNewerActivity(
            $application,
            $referenceAt,
            $interview,
        ))->toBeFalse();
});

test('it preserves scheduled events linked to other interviews', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
    );

    $otherInterview = createTimelineInterview(
        $application,
        '2026-12-01 10:00:00',
    );

    $event = $application->events()->make([
        'interview_id' => $otherInterview->getKey(),
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Other interview scheduled',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-02 10:00:00'),
        $interview,
    ))->toBeTrue();
});

test('it preserves historical scheduled events without an interview association', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
    );

    $event = $application->events()->make([
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Historical scheduled interview',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-02 10:00:00'),
        $interview,
    ))->toBeTrue();
});

test('it preserves other event types linked to the interview being processed', function (
    JobApplicationEventType $type,
) {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => $type,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Independent interview activity',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-02 10:00:00'),
        $interview,
    ))->toBeTrue();
})->with([
    'manual note' => [JobApplicationEventType::ManualNote],
    'communication sent' => [JobApplicationEventType::CommunicationSent],
    'communication received' => [JobApplicationEventType::CommunicationReceived],
    'status changed' => [JobApplicationEventType::StatusChanged],
]);

test('it preserves newer independent activity when excluding the own scheduled event', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Retrospectively scheduled interview',
    ]);

    $event->saveQuietly();

    createTimelineEvent(
        $application,
        '2026-12-04 10:00:00',
    );

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-02 10:00:00'),
        $interview,
    ))->toBeTrue();
});

test('it preserves the previous transition from another event linked to the excluded interview', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::StatusChanged,
        'occurred_at' => '2026-12-03 10:00:00',
        'title' => 'Interview completed',
        'status_to' => ApplicationStatus::WaitingFeedback,
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->previousStatus(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
        $interview,
    ))->toBe(ApplicationStatus::WaitingFeedback);
});

test('it preserves the scheduled event linked to a cancelled interview', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
        InterviewResult::Pending,
        InterviewStatus::Cancelled,
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Cancelled interview scheduling event',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-03 10:00:00'),
    ))->toBeTrue();
});

test('it preserves other event types linked to a cancelled interview', function (
    JobApplicationEventType $type,
) {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
        InterviewResult::Pending,
        InterviewStatus::Cancelled,
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => $type,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Independent cancelled interview activity',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-03 10:00:00'),
    ))->toBeTrue();
})->with([
    'manual note' => JobApplicationEventType::ManualNote,
    'communication sent' => JobApplicationEventType::CommunicationSent,
    'communication received' => JobApplicationEventType::CommunicationReceived,
    'interview completed' => JobApplicationEventType::InterviewCompleted,
    'status changed' => JobApplicationEventType::StatusChanged,
]);

test('it preserves scheduled events linked to non cancelled interviews', function (
    InterviewResult $result,
) {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-02 10:00:00',
        $result,
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Non cancelled interview scheduling event',
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-03 10:00:00'),
    ))->toBeTrue();
})->with([
    'pending' => InterviewResult::Pending,
    'passed' => InterviewResult::Passed,
    'rejected' => InterviewResult::Rejected,
]);

test('it preserves cancelled interview scheduling transitions when resolving previous status', function () {
    $application = createTimelineApplication();

    createTimelineEvent(
        $application,
        '2026-12-02 10:00:00',
        ApplicationStatus::Responded,
    );

    $interview = createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
        InterviewResult::Pending,
        InterviewStatus::Cancelled,
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewScheduled,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Cancelled interview scheduling transition',
        'status_to' => ApplicationStatus::Interview,
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->previousStatus(
        $application,
        Carbon::parse('2026-12-07 10:00:00'),
    ))->toBe(ApplicationStatus::Interview);
});

test('it preserves independent transitions linked to cancelled interviews when resolving previous status', function () {
    $application = createTimelineApplication();

    $interview = createTimelineInterview(
        $application,
        '2026-12-06 10:00:00',
        InterviewResult::Pending,
        InterviewStatus::Cancelled,
    );

    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::StatusChanged,
        'occurred_at' => '2026-12-05 10:00:00',
        'title' => 'Independent application transition',
        'status_to' => ApplicationStatus::WaitingFeedback,
    ]);

    $event->saveQuietly();

    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->previousStatus(
        $application,
        Carbon::parse('2026-12-07 10:00:00'),
    ))->toBe(ApplicationStatus::WaitingFeedback);
});

test('it does not treat interview planning dates as effective activity', function () {
    $application = createTimelineApplication();
    $interview = createTimelineInterview($application, '2026-12-08 10:00:00');
    $interview->forceFill([
        'received_at' => '2026-12-02 10:00:00',
        'scheduling_type' => InterviewSchedulingType::Scheduled,
    ])->saveQuietly();

    expect(app(ApplicationTimelineService::class)->hasNewerActivity(
        $application,
        Carbon::parse('2026-12-05 10:00:00'),
    ))->toBeFalse();
});

test('it detects effective interview lifecycle dates without inferring application status', function (string $field) {
    $application = createTimelineApplication();
    $interview = createTimelineInterview($application, '2026-12-02 10:00:00');
    $interview->forceFill([$field => '2026-12-06 10:00:00'])->saveQuietly();
    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity($application, Carbon::parse('2026-12-05 10:00:00')))
        ->toBeTrue()
        ->and($timeline->previousStatus($application, Carbon::parse('2026-12-07 10:00:00')))
        ->toBeNull();
})->with(['started_at', 'finished_at', 'result_communicated_at', 'cancelled_at']);

test('it detects interview history and excludes it when processing that interview', function () {
    $application = createTimelineApplication();
    $interview = createTimelineInterview($application, '2026-12-02 10:00:00');
    $interview->history()->create([
        'type' => InterviewEventType::Completed,
        'occurred_at' => '2026-12-06 10:00:00',
        'status_to' => InterviewStatus::Completed,
    ]);
    $timeline = app(ApplicationTimelineService::class);
    $reference = Carbon::parse('2026-12-05 10:00:00');

    expect($timeline->hasNewerActivity($application, $reference))->toBeTrue()
        ->and($timeline->hasNewerActivity($application, $reference, $interview))->toBeFalse()
        ->and($timeline->previousStatus($application, Carbon::parse('2026-12-07 10:00:00')))->toBeNull();
});

test('it excludes all general lifecycle events linked to the processed interview', function (JobApplicationEventType $type) {
    $application = createTimelineApplication();
    $interview = createTimelineInterview($application, '2026-12-02 10:00:00');
    $event = $application->events()->make([
        'interview_id' => $interview->getKey(),
        'type' => $type,
        'occurred_at' => '2026-12-06 10:00:00',
        'title' => 'Interview lifecycle event',
    ]);
    $event->saveQuietly();
    $timeline = app(ApplicationTimelineService::class);
    $reference = Carbon::parse('2026-12-05 10:00:00');

    expect($timeline->hasNewerActivity($application, $reference))->toBeTrue()
        ->and($timeline->hasNewerActivity($application, $reference, $interview))->toBeFalse();
})->with([
    JobApplicationEventType::InterviewRegistered,
    JobApplicationEventType::InterviewScheduled,
    JobApplicationEventType::InterviewRescheduled,
    JobApplicationEventType::InterviewDeadlineChanged,
    JobApplicationEventType::InterviewCompleted,
    JobApplicationEventType::InterviewResultReceived,
    JobApplicationEventType::InterviewCancelled,
]);

test('it does not infer application transitions from assessments with lifecycle history', function () {
    $application = createTimelineApplication();
    $assessment = createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-06 10:00:00',
    );
    $assessment->history()->create([
        'type' => TechnicalAssessmentEventType::Registered,
        'occurred_at' => '2026-12-02 10:00:00',
        'status_to' => TechnicalAssessmentStatus::Pending,
    ]);
    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity($application, Carbon::parse('2026-12-05 10:00:00')))
        ->toBeTrue()
        ->and($timeline->previousStatus($application, Carbon::parse('2026-12-07 10:00:00')))
        ->toBeNull();
});

test('it does not infer assessment transitions when a linked lifecycle event exists without a destination', function () {
    $application = createTimelineApplication();
    $assessment = createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-06 10:00:00',
    );
    $event = $application->events()->make([
        'technical_assessment_id' => $assessment->getKey(),
        'type' => JobApplicationEventType::TechnicalAssessmentRegistered,
        'occurred_at' => '2026-12-02 10:00:00',
        'title' => 'Assessment registered without application transition',
    ]);
    $event->saveQuietly();
    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity($application, Carbon::parse('2026-12-05 10:00:00')))
        ->toBeTrue()
        ->and($timeline->previousStatus($application, Carbon::parse('2026-12-07 10:00:00')))
        ->toBeNull();
});

test('it preserves explicitly recorded assessment application transitions without inferring completion', function () {
    $application = createTimelineApplication();
    $assessment = createTimelineAssessment(
        $application,
        '2026-12-02 10:00:00',
        TechnicalAssessmentStatus::Finished,
        '2026-12-06 10:00:00',
    );
    $event = $application->events()->make([
        'technical_assessment_id' => $assessment->getKey(),
        'type' => JobApplicationEventType::TechnicalAssessmentRegistered,
        'occurred_at' => '2026-12-02 10:00:00',
        'title' => 'Assessment registered',
        'status_to' => ApplicationStatus::TechnicalTest,
    ]);
    $event->saveQuietly();

    expect(app(ApplicationTimelineService::class)->previousStatus(
        $application,
        Carbon::parse('2026-12-07 10:00:00'),
    ))->toBe(ApplicationStatus::TechnicalTest);
});

test('it ignores legacy cancelled assessments without effective lifecycle records', function () {
    $application = createTimelineApplication();
    createTimelineAssessment($application, '2026-12-06 10:00:00', TechnicalAssessmentStatus::Cancelled);
    $timeline = app(ApplicationTimelineService::class);

    expect($timeline->hasNewerActivity($application, Carbon::parse('2026-12-05 10:00:00')))
        ->toBeFalse()
        ->and($timeline->previousStatus($application, Carbon::parse('2026-12-07 10:00:00')))
        ->toBeNull();
});

test('it classifies activity relative to application creation day', function (
    string $referenceAt,
    bool $expected,
) {
    $application = createTimelineApplication();

    $application->forceFill([
        'created_at' => '2026-12-05 10:00:00',
    ])->saveQuietly();

    expect((new ApplicationTimelineService)->isHistorical(
        $application,
        Carbon::parse($referenceAt),
    ))->toBe($expected);
})->with([
    'previous day' => ['2026-12-04 23:59:59', true],
    'same day before creation' => ['2026-12-05 08:00:00', false],
    'exact creation time' => ['2026-12-05 10:00:00', false],
    'same day after creation' => ['2026-12-05 12:00:00', false],
    'following day' => ['2026-12-06 08:00:00', false],
]);

test('it does not treat application creation as an effective timeline activity', function () {
    $application = createTimelineApplication();

    $application->forceFill([
        'created_at' => '2026-12-05 10:00:00',
    ])->saveQuietly();

    $service = new ApplicationTimelineService;
    $referenceAt = Carbon::parse('2026-12-04 10:00:00');

    expect($service->isHistorical($application, $referenceAt))
        ->toBeTrue()
        ->and($service->hasNewerActivity($application, $referenceAt))
        ->toBeFalse()
        ->and($service->previousStatus($application, $referenceAt))
        ->toBeNull();
});

test('it does not infer the current status for activity before application creation', function () {
    $application = createTimelineApplication(
        ApplicationStatus::Responded,
    );

    $application->forceFill([
        'created_at' => '2026-12-05 10:00:00',
    ])->saveQuietly();

    expect((new ApplicationTimelineService)->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
    ))->toBeNull();
});

test('it resolves a known historical status before application creation', function () {
    $application = createTimelineApplication(
        ApplicationStatus::Responded,
    );

    $application->forceFill([
        'created_at' => '2026-12-05 10:00:00',
    ])->saveQuietly();

    createTimelineEvent(
        $application,
        '2026-12-03 10:00:00',
        ApplicationStatus::Sent,
    );

    expect((new ApplicationTimelineService)->resolveStatusFrom(
        $application,
        Carbon::parse('2026-12-04 10:00:00'),
    ))->toBe(ApplicationStatus::Sent);
});

test('it classifies activity as historical when newer effective activity exists', function () {
    $application = createTimelineApplication();

    $event = createTimelineEvent(
        $application,
        '2026-12-06 10:00:00',
    );

    $service = new ApplicationTimelineService;
    $referenceAt = Carbon::parse('2026-12-05 10:00:00');

    expect($service->isHistorical($application, $referenceAt))
        ->toBeTrue()
        ->and($service->isHistorical(
            $application,
            $referenceAt,
            excludedRecord: $event,
        ))
        ->toBeFalse();
});
