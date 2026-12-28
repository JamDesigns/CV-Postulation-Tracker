<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Services\TechnicalAssessmentLifecycleService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createAssessmentLifecycleApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Assessment Lifecycle Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function assessmentLifecycleData(array $overrides = []): array
{
    return array_replace([
        'test_type' => TechnicalAssessmentType::AtHome->value,
        'direction' => TechnicalAssessmentDirection::Received->value,
        'deadline_at' => '2026-08-15 23:59:00',
        'source_url' => 'https://example.com/test',
        'notes' => 'Original instructions',
    ], $overrides);
}

function assessmentLifecycleService(): TechnicalAssessmentLifecycleService
{
    return app(TechnicalAssessmentLifecycleService::class);
}

function registerLifecycleAssessment(array $overrides = []): TechnicalAssessment
{
    return assessmentLifecycleService()->register(
        createAssessmentLifecycleApplication(),
        assessmentLifecycleData($overrides),
    );
}

function assertAssessmentLifecycleValidation(callable $operation, string $field): void
{
    try {
        $operation();
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);

        return;
    }

    throw new RuntimeException('Expected validation error for '.$field);
}

function assertAssessmentLifecycleUnchanged(TechnicalAssessment $assessment, callable $operation, string $field): void
{
    $before = $assessment->refresh()->getAttributes();
    $application = $assessment->jobApplication;
    $applicationBefore = $application->refresh()->getAttributes();
    $history = $assessment->history()->count('*');
    $events = $application->events()->count('*');

    assertAssessmentLifecycleValidation($operation, $field);

    expect($assessment->refresh()->getAttributes())->toBe($before)
        ->and($application->refresh()->getAttributes())->toBe($applicationBefore)
        ->and($assessment->history()->count('*'))->toBe($history)
        ->and($application->events()->count('*'))->toBe($events);
}

test('it registers an at home assessment and its linked events', function () {
    $assessment = registerLifecycleAssessment([
        'scheduled_at' => '2026-08-10 10:00:00',
        'modality' => TechnicalAssessmentModality::cases()[0]->value,
        'status' => TechnicalAssessmentStatus::Finished->value,
    ]);

    expect($assessment->status)->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->result)->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->received_at->toDateTimeString())->toBe('2026-08-01 09:00:00')
        ->and($assessment->deadline_at->toDateTimeString())->toBe('2026-08-15 23:59:00')
        ->and($assessment->scheduled_at)->toBeNull()
        ->and($assessment->modality)->toBeNull()
        ->and($assessment->history()->count('*'))->toBe(1)
        ->and($assessment->events()->count('*'))->toBe(1);

    $history = $assessment->history()->firstOrFail();
    $event = $assessment->events()->firstOrFail();

    expect($history->type)->toBe(TechnicalAssessmentEventType::Registered)
        ->and($history->status_from)->toBeNull()
        ->and($history->status_to)->toBe(TechnicalAssessmentStatus::Pending)
        ->and($history->result_to)->toBe(TechnicalAssessmentResult::Pending)
        ->and($history->changes)->toBeNull()
        ->and($event->type)->toBe(JobApplicationEventType::TechnicalAssessmentRegistered)
        ->and($event->technical_assessment_id)->toBe($assessment->getKey())
        ->and($event->occurred_at->toDateTimeString())->toBe('2026-08-01 09:00:00');
});

test('it registers a live assessment with its modality and scheduled date', function () {
    $modality = TechnicalAssessmentModality::cases()[0];
    $assessment = registerLifecycleAssessment([
        'test_type' => TechnicalAssessmentType::Live->value,
        'modality' => $modality->value,
        'scheduled_at' => '2026-08-10 10:00:00',
    ]);

    expect($assessment->test_type)->toBe(TechnicalAssessmentType::Live)
        ->and($assessment->modality)->toBe($modality)
        ->and($assessment->scheduled_at->toDateTimeString())->toBe('2026-08-10 10:00:00')
        ->and($assessment->deadline_at)->toBeNull();
});

test('it accepts registration without a planning date', function (TechnicalAssessmentType $type) {
    $assessment = registerLifecycleAssessment([
        'test_type' => $type->value,
        'modality' => TechnicalAssessmentModality::cases()[0]->value,
        'scheduled_at' => null,
        'deadline_at' => null,
    ]);

    expect($assessment->getPlanningDate())->toBeNull()
        ->and($assessment->history()->count('*'))->toBe(1);
})->with(TechnicalAssessmentType::cases());

test('it rejects invalid registration without persisting records', function (array $data, string $field) {
    $application = createAssessmentLifecycleApplication();
    $before = $application->refresh()->getAttributes();

    assertAssessmentLifecycleValidation(fn () => assessmentLifecycleService()->register(
        $application,
        assessmentLifecycleData($data),
    ), $field);

    expect($application->technicalAssessments()->count('*'))->toBe(0)
        ->and($application->events()->count('*'))->toBe(0)
        ->and($application->refresh()->getAttributes())->toBe($before);
})->with([
    'missing type' => [['test_type' => null], 'test_type'],
    'invalid type' => [['test_type' => 'invalid'], 'test_type'],
    'missing direction' => [['direction' => null], 'direction'],
    'invalid direction' => [['direction' => 'invalid'], 'direction'],
    'missing live modality' => [['test_type' => 'live', 'modality' => null], 'modality'],
    'invalid modality' => [['modality' => 'invalid'], 'modality'],
    'invalid source' => [['source_url' => 'invalid'], 'source_url'],
    'invalid delivery' => [['delivery_url' => 'invalid'], 'delivery_url'],
    'future receipt' => [['received_at' => '2026-08-02'], 'occurred_at'],
    'deadline before receipt' => [['deadline_at' => '2026-07-31'], 'deadline_at'],
    'invalid deadline' => [['deadline_at' => 'invalid'], 'deadline_at'],
]);

test('it records a historical receipt on the application creation day', function () {
    $assessment = registerLifecycleAssessment(['received_at' => '2026-08-01 08:00:00']);

    expect($assessment->received_at->toDateTimeString())->toBe('2026-08-01 08:00:00')
        ->and($assessment->history()->firstOrFail()->occurred_at->toDateTimeString())->toBe('2026-08-01 08:00:00');
});

test('it reschedules a live assessment and records the previous date', function () {
    $assessment = registerLifecycleAssessment([
        'test_type' => 'live',
        'modality' => TechnicalAssessmentModality::cases()[0]->value,
        'scheduled_at' => '2026-08-10 10:00:00',
    ]);
    Carbon::setTestNow('2026-08-02 10:00:00');
    $assessment = assessmentLifecycleService()->reschedule($assessment, '2026-08-12 11:00:00', notes: '  Rescheduled  ');
    $history = $assessment->history()->where('type', TechnicalAssessmentEventType::Rescheduled->value)->firstOrFail();

    expect($assessment->scheduled_at->toDateTimeString())->toBe('2026-08-12 11:00:00')
        ->and($assessment->status)->toBe(TechnicalAssessmentStatus::Pending)
        ->and($history->changes['scheduled_at'])->toBe(['old' => '2026-08-10 10:00:00', 'new' => '2026-08-12 11:00:00'])
        ->and($history->notes)->toBe('Rescheduled')
        ->and($assessment->events()->where('type', JobApplicationEventType::TechnicalAssessmentRescheduled->value)->count('*'))->toBe(1);
});

test('it changes the deadline of a pending or started at home assessment', function (bool $started) {
    $assessment = registerLifecycleAssessment();
    Carbon::setTestNow('2026-08-02 10:00:00');
    if ($started) {
        $assessment = assessmentLifecycleService()->start($assessment);
    }
    $assessment = assessmentLifecycleService()->changeDeadline($assessment, '2026-08-20 23:59:00');
    $history = $assessment->history()->where('type', TechnicalAssessmentEventType::DeadlineChanged->value)->firstOrFail();

    expect($assessment->deadline_at->toDateTimeString())->toBe('2026-08-20 23:59:00')
        ->and($history->changes['deadline_at'])->toBe(['old' => '2026-08-15 23:59:00', 'new' => '2026-08-20 23:59:00'])
        ->and($assessment->events()->where('type', JobApplicationEventType::TechnicalAssessmentDeadlineChanged->value)->count('*'))->toBe(1);
})->with([false, true]);

test('it records the full lifecycle without duplicating completion events', function () {
    $assessment = registerLifecycleAssessment();
    $service = assessmentLifecycleService();
    Carbon::setTestNow('2026-08-02 10:00:00');
    $assessment = $service->start($assessment);
    expect($assessment->status)->toBe(TechnicalAssessmentStatus::InProgress)
        ->and($assessment->started_at->toDateTimeString())->toBe('2026-08-02 10:00:00')
        ->and($assessment->events()->count('*'))->toBe(1);

    Carbon::setTestNow('2026-08-16 10:00:00');
    $assessment = $service->complete($assessment);
    expect($assessment->status)->toBe(TechnicalAssessmentStatus::Completed)
        ->and($assessment->finished_at->toDateTimeString())->toBe('2026-08-16 10:00:00');

    $assessment = $service->waitForFeedback($assessment);
    expect($assessment->status)->toBe(TechnicalAssessmentStatus::WaitingFeedback)
        ->and($assessment->events()->where('type', JobApplicationEventType::TechnicalAssessmentCompleted->value)->count('*'))->toBe(1);

    Carbon::setTestNow('2026-08-17 10:00:00');
    $result = collect(TechnicalAssessmentResult::cases())->first(fn ($case) => $case !== TechnicalAssessmentResult::Pending);
    $assessment = $service->registerResult($assessment, $result);
    $history = $assessment->history()->where('type', TechnicalAssessmentEventType::ResultReceived->value)->firstOrFail();

    expect($assessment->status)->toBe(TechnicalAssessmentStatus::Finished)
        ->and($assessment->result)->toBe($result)
        ->and($assessment->result_communicated_at->toDateTimeString())->toBe('2026-08-17 10:00:00')
        ->and($history->status_from)->toBe(TechnicalAssessmentStatus::WaitingFeedback)
        ->and($history->status_to)->toBe(TechnicalAssessmentStatus::Finished)
        ->and($history->result_from)->toBe(TechnicalAssessmentResult::Pending)
        ->and($history->result_to)->toBe($result)
        ->and($assessment->history()->count('*'))->toBe(5)
        ->and($assessment->events()->count('*'))->toBe(3);
});

test('it registers a final result without inventing missing effective dates', function (TechnicalAssessmentResult $result) {
    $assessment = registerLifecycleAssessment();
    $assessment = assessmentLifecycleService()->registerResult($assessment, $result);

    expect($assessment->status)->toBe(TechnicalAssessmentStatus::Finished)
        ->and($assessment->result)->toBe($result)
        ->and($assessment->started_at)->toBeNull()
        ->and($assessment->finished_at)->toBeNull()
        ->and($assessment->result_communicated_at->toDateTimeString())->toBe('2026-08-01 09:00:00')
        ->and($assessment->events()->where('type', JobApplicationEventType::TechnicalAssessmentResultReceived->value)->count('*'))->toBe(1);
})->with(array_values(array_filter(TechnicalAssessmentResult::cases(), fn (TechnicalAssessmentResult $result): bool => $result !== TechnicalAssessmentResult::Pending)));

test('it cancels a pending or started assessment', function (bool $started) {
    $assessment = registerLifecycleAssessment();
    if ($started) {
        $assessment = assessmentLifecycleService()->start($assessment);
    }
    Carbon::setTestNow('2026-08-02 10:00:00');
    $assessment = assessmentLifecycleService()->cancel($assessment, notes: 'Cancelled by company');

    expect($assessment->status)->toBe(TechnicalAssessmentStatus::Cancelled)
        ->and($assessment->result)->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->cancelled_at->toDateTimeString())->toBe('2026-08-02 10:00:00')
        ->and($assessment->finished_at)->toBeNull()
        ->and($assessment->events()->where('type', JobApplicationEventType::TechnicalAssessmentCancelled->value)->count('*'))->toBe(1);
})->with([false, true]);

test('it rejects invalid lifecycle operations without side effects', function (string $operation, array $arguments, string $field) {
    $assessment = registerLifecycleAssessment();
    assertAssessmentLifecycleUnchanged($assessment, fn () => assessmentLifecycleService()->{$operation}($assessment, ...$arguments), $field);
})->with([
    'reschedule at home' => ['reschedule', ['2026-08-10'], 'test_type'],
    'pending result' => ['registerResult', [TechnicalAssessmentResult::Pending], 'result'],
    'future start' => ['start', ['2026-08-02'], 'occurred_at'],
    'start before receipt' => ['start', ['2026-08-01 08:00:00'], 'occurred_at'],
    'deadline before receipt' => ['changeDeadline', ['2026-07-31'], 'deadline_at'],
    'invalid deadline' => ['changeDeadline', ['invalid'], 'deadline_at'],
    'blank comment' => ['addComment', ['   '], 'notes'],
]);

test('it rejects a lifecycle event preceding a later planning event', function () {
    $assessment = registerLifecycleAssessment();
    Carbon::setTestNow('2026-08-03 10:00:00');
    $assessment = assessmentLifecycleService()->changeDeadline($assessment, '2026-08-20');
    assertAssessmentLifecycleUnchanged($assessment, fn () => assessmentLifecycleService()->start($assessment, '2026-08-02 10:00:00'), 'occurred_at');
});

test('it rejects completion before the actual start', function () {
    $assessment = registerLifecycleAssessment();
    Carbon::setTestNow('2026-08-03 10:00:00');
    $assessment = assessmentLifecycleService()->start($assessment);
    assertAssessmentLifecycleUnchanged($assessment, fn () => assessmentLifecycleService()->complete($assessment, '2026-08-02 10:00:00'), 'finished_at');
});

test('it rejects cancellation after completion', function () {
    $assessment = assessmentLifecycleService()->complete(registerLifecycleAssessment());
    assertAssessmentLifecycleUnchanged($assessment, fn () => assessmentLifecycleService()->cancel($assessment), 'status');
});

test('it rejects starting a cancelled assessment', function () {
    $assessment = assessmentLifecycleService()->cancel(registerLifecycleAssessment());
    assertAssessmentLifecycleUnchanged($assessment, fn () => assessmentLifecycleService()->start($assessment), 'status');
});

test('it records comments without changing assessment details or creating general events', function () {
    $assessment = registerLifecycleAssessment();
    $before = $assessment->getAttributes();
    $assessment = assessmentLifecycleService()->addComment($assessment, '  Additional information  ');
    $history = $assessment->history()->where('type', TechnicalAssessmentEventType::CommentAdded->value)->firstOrFail();

    expect($assessment->getAttributes())->toBe($before)
        ->and($history->notes)->toBe('Additional information')
        ->and($history->changes)->toBeNull()
        ->and($assessment->events()->count('*'))->toBe(1);
});

test('it updates details without allowing lifecycle fields to be overwritten', function () {
    $assessment = registerLifecycleAssessment();
    $assessment = assessmentLifecycleService()->updateDetails($assessment, [
        'notes' => 'Updated instructions',
        'delivery_url' => 'https://example.com/delivery',
        'status' => 'finished',
        'deadline_at' => '2026-09-01',
    ]);
    $history = $assessment->history()->where('type', TechnicalAssessmentEventType::DetailsUpdated->value)->firstOrFail();

    expect($assessment->notes)->toBe('Updated instructions')
        ->and($assessment->delivery_url)->toBe('https://example.com/delivery')
        ->and($assessment->status)->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->deadline_at->toDateTimeString())->toBe('2026-08-15 23:59:00')
        ->and($history->changes['notes'])->toBe(['old' => 'Original instructions', 'new' => 'Updated instructions'])
        ->and($assessment->events()->count('*'))->toBe(1);
});

test('it does not create history for unchanged details or planning', function () {
    $assessment = registerLifecycleAssessment();
    $service = assessmentLifecycleService();
    $assessment = $service->updateDetails($assessment, ['notes' => 'Original instructions']);
    $assessment = $service->changeDeadline($assessment, '2026-08-15 23:59:00');

    expect($assessment->history()->count('*'))->toBe(1)
        ->and($assessment->events()->count('*'))->toBe(1);
});

test('it allows retrospective comments and does not let comments block lifecycle chronology', function () {
    $assessment = registerLifecycleAssessment();
    Carbon::setTestNow('2026-08-05 10:00:00');
    $service = assessmentLifecycleService();
    $assessment = $service->addComment($assessment, 'Later comment');
    $assessment = $service->start($assessment, '2026-08-03 10:00:00');
    $assessment = $service->addComment($assessment, 'Earlier comment', '2026-08-02 10:00:00');

    expect($assessment->started_at->toDateTimeString())->toBe('2026-08-03 10:00:00')
        ->and($assessment->history()->count('*'))->toBe(4);
});

test('it rolls back registration when the general event cannot be inserted', function () {
    $application = createAssessmentLifecycleApplication();
    $before = $application->refresh()->getAttributes();
    DB::unprepared("CREATE TEMP TRIGGER fail_assessment_registration BEFORE INSERT ON job_application_events WHEN NEW.type = 'technical_assessment_registered' BEGIN SELECT RAISE(ABORT, 'Registration failure'); END");
    try {
        expect(fn () => assessmentLifecycleService()->register($application, assessmentLifecycleData()))->toThrow(QueryException::class);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS fail_assessment_registration');
    }

    expect($application->technicalAssessments()->count('*'))->toBe(0)
        ->and($application->events()->count('*'))->toBe(0)
        ->and(DB::table('technical_assessment_events')->count('*'))->toBe(0)
        ->and($application->refresh()->getAttributes())->toBe($before);
});

test('it rolls back completion when the general event cannot be inserted', function () {
    $assessment = registerLifecycleAssessment();
    $application = $assessment->jobApplication;
    $before = $assessment->getAttributes();
    $applicationBefore = $application->refresh()->getAttributes();
    DB::unprepared("CREATE TEMP TRIGGER fail_assessment_completion BEFORE INSERT ON job_application_events WHEN NEW.type = 'technical_assessment_completed' BEGIN SELECT RAISE(ABORT, 'Completion failure'); END");
    try {
        expect(fn () => assessmentLifecycleService()->complete($assessment))->toThrow(QueryException::class);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS fail_assessment_completion');
    }

    expect($assessment->refresh()->getAttributes())->toBe($before)
        ->and($application->refresh()->getAttributes())->toBe($applicationBefore)
        ->and($assessment->history()->count('*'))->toBe(1)
        ->and($assessment->events()->count('*'))->toBe(1);
});

test('it registers an assessment received before application creation with automatic follow up', function (
    TechnicalAssessmentType $type,
) {
    $application = createAssessmentLifecycleApplication();

    $originalCreatedAt = $application->created_at->toDateTimeString();

    $assessment = assessmentLifecycleService()->register(
        $application,
        assessmentLifecycleData([
            'test_type' => $type->value,
            'received_at' => '2026-07-31 10:00:00',
            'modality' => TechnicalAssessmentModality::cases()[0]->value,
            'scheduled_at' => '2026-08-10 10:00:00',
            'deadline_at' => '2026-08-15 23:59:00',
        ]),
    );

    $history = $assessment->history()->sole();
    $event = $assessment->events()->sole();

    $expectedPlanningDate = $type === TechnicalAssessmentType::Live
        ? '2026-08-10'
        : '2026-08-15';

    expect($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->received_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($history->type)
        ->toBe(TechnicalAssessmentEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->type)
        ->toBe(JobApplicationEventType::TechnicalAssessmentRegistered)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->refresh()->created_at->toDateTimeString())
        ->toBe($originalCreatedAt)
        ->and($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($expectedPlanningDate);
})->with(TechnicalAssessmentType::cases());

test('it preserves independent follow up when registering an assessment received before application creation', function () {
    $application = createAssessmentLifecycleApplication();

    $application->forceFill([
        'next_step' => 'Review recruiter information',
        'next_action_at' => '2026-08-05',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $assessment = assessmentLifecycleService()->register(
        $application,
        assessmentLifecycleData([
            'received_at' => '2026-07-31 10:00:00',
        ]),
    );

    expect($assessment->received_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->history()->count('*'))
        ->toBe(1)
        ->and($assessment->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it preserves newer application activity when registering an assessment received before application creation', function () {
    $application = createAssessmentLifecycleApplication();

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Newer application activity',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $assessment = assessmentLifecycleService()->register(
        $application,
        assessmentLifecycleData([
            'received_at' => '2026-07-31 10:00:00',
        ]),
    );

    expect($assessment->received_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->history()->count('*'))
        ->toBe(1)
        ->and($assessment->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull();
});

test('it records assessment lifecycle transitions before application creation', function () {
    $application = createAssessmentLifecycleApplication();
    $service = assessmentLifecycleService();

    $assessment = $service->register(
        $application,
        assessmentLifecycleData([
            'received_at' => '2026-07-30 10:00:00',
            'deadline_at' => '2026-07-31 23:59:00',
        ]),
    );

    $assessment = $service->start(
        $assessment,
        '2026-07-31 10:00:00',
    );

    $assessment = $service->complete(
        $assessment,
        '2026-07-31 12:00:00',
    );

    $assessment = $service->registerResult(
        $assessment,
        TechnicalAssessmentResult::Passed,
        '2026-07-31 15:00:00',
    );

    expect($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Finished)
        ->and($assessment->result)
        ->toBe(TechnicalAssessmentResult::Passed)
        ->and($assessment->started_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->finished_at?->toDateTimeString())
        ->toBe('2026-07-31 12:00:00')
        ->and($assessment->result_communicated_at?->toDateTimeString())
        ->toBe('2026-07-31 15:00:00')
        ->and($assessment->history()->count('*'))
        ->toBe(4)
        ->and($assessment->history()->orderBy('occurred_at')->get()
            ->map(fn ($event): string => $event->occurred_at->toDateTimeString())
            ->all())
        ->toBe([
            '2026-07-30 10:00:00',
            '2026-07-31 10:00:00',
            '2026-07-31 12:00:00',
            '2026-07-31 15:00:00',
        ])
        ->and($assessment->events()->count('*'))
        ->toBe(3)
        ->and($assessment->events()->where(
            'type',
            JobApplicationEventType::TechnicalAssessmentResultReceived->value,
        )->sole()->occurred_at->toDateTimeString())
        ->toBe('2026-07-31 15:00:00')
        ->and($application->refresh()->created_at->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull();
});

test('it preserves assessment follow up ownership when creating an event before application creation', function () {
    $application = createAssessmentLifecycleApplication();

    $assessment = assessmentLifecycleService()->register(
        $application,
        assessmentLifecycleData(),
    );

    expect($application->refresh()->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey());

    $originalAttributes = $application->getAttributes();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-07-31 10:00:00',
        'title' => 'Historical application activity',
        'status_to' => ApplicationStatus::Sent,
        'next_action_at' => '2026-08-05',
    ]);

    expect($event->refresh()->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull();
});

test('it rejects lifecycle operations preceding a historical assessment receipt', function () {
    $assessment = registerLifecycleAssessment([
        'received_at' => '2026-07-31 10:00:00',
    ]);

    assertAssessmentLifecycleUnchanged(
        $assessment,
        fn () => assessmentLifecycleService()->start(
            $assessment,
            '2026-07-31 09:00:00',
        ),
        'occurred_at',
    );
});
