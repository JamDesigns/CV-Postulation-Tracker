<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Models\Interview;
use App\Models\InterviewEvent;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use App\Services\InterviewLifecycleService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Carbon::setTestNow('2026-11-10 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function createLifecycleTestApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Interview Lifecycle Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function lifecycleInterviewData(array $overrides = []): array
{
    return array_replace([
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_type' => InterviewType::Hr->value,
        'interview_modality' => InterviewModality::VideoCall->value,
        'interview_at' => '2026-11-12 10:00:00',
        'received_at' => '2026-11-10 08:00:00',
    ], $overrides);
}

function registerLifecycleTestInterview(
    JobApplication $application,
    array $overrides = [],
): Interview {
    return app(InterviewLifecycleService::class)->register(
        $application,
        lifecycleInterviewData($overrides),
    );
}

test('it registers a scheduled interview with its lifecycle history', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application);

    $history = $interview->history()->sole();
    $event = $interview->events()->sole();

    expect($interview->scheduling_type)
        ->toBe(InterviewSchedulingType::Scheduled)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->received_at->toDateTimeString())
        ->toBe('2026-11-10 08:00:00')
        ->and($interview->interview_at->toDateTimeString())
        ->toBe('2026-11-12 10:00:00')
        ->and($interview->deadline_at)
        ->toBeNull()
        ->and($history->type)
        ->toBe(InterviewEventType::Registered)
        ->and($history->status_from)
        ->toBeNull()
        ->and($history->status_to)
        ->toBe(InterviewStatus::Confirmed)
        ->and($history->result_to)
        ->toBe(InterviewResult::Pending)
        ->and($history->occurred_at->toDateTimeString())
        ->toBe('2026-11-10 08:00:00')
        ->and($event->type)
        ->toBe(JobApplicationEventType::InterviewScheduled)
        ->and($event->interview_id)
        ->toBe($interview->getKey());
});

test('it registers an asynchronous interview with a deadline', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'interview_modality' => InterviewModality::Digital->value,
        'deadline_at' => '2026-11-15 23:59:00',
    ]);

    expect($interview->scheduling_type)
        ->toBe(InterviewSchedulingType::Asynchronous)
        ->and($interview->interview_at)
        ->toBeNull()
        ->and($interview->deadline_at->toDateTimeString())
        ->toBe('2026-11-15 23:59:00')
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::Registered)
        ->and($interview->events()->sole()->type)
        ->toBe(JobApplicationEventType::InterviewRegistered);
});

test('it uses the current time when the registration date is omitted', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application, [
        'received_at' => null,
    ]);

    expect($interview->received_at->toDateTimeString())
        ->toBe(now()->toDateTimeString())
        ->and($interview->history()->sole()->occurred_at->toDateTimeString())
        ->toBe(now()->toDateTimeString());
});

test('it rejects invalid interview registration data', function (
    array $overrides,
) {
    $application = createLifecycleTestApplication();

    expect(fn () => registerLifecycleTestInterview(
        $application,
        $overrides,
    ))->toThrow(ValidationException::class);

    expect($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with([
    'missing scheduling type' => [[
        'scheduling_type' => null,
    ]],
    'invalid scheduling type' => [[
        'scheduling_type' => 'invalid',
    ]],
    'missing scheduled date' => [[
        'interview_at' => null,
    ]],
    'missing asynchronous deadline' => [[
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'deadline_at' => null,
    ]],
    'missing interview type' => [[
        'interview_type' => null,
    ]],
    'missing modality' => [[
        'interview_modality' => null,
    ]],
    'future registration' => [[
        'received_at' => '2026-11-11 08:00:00',
    ]],
    'planning before registration' => [[
        'interview_at' => '2026-11-10 07:00:00',
    ]],
    'deadline before registration' => [[
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'deadline_at' => '2026-11-10 07:00:00',
    ]],
    'invalid meeting url' => [[
        'meeting_url' => 'invalid-url',
    ]],
]);

test('it rejects duplicate scheduled interviews', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application);

    expect(fn () => registerLifecycleTestInterview($application))
        ->toThrow(ValidationException::class);

    expect($application->interviews()->count('*'))
        ->toBe(1)
        ->and($interview->history()->count('*'))
        ->toBe(1)
        ->and($application->events()->count('*'))
        ->toBe(1);
});

test('it rejects duplicate asynchronous interviews', function () {
    $application = createLifecycleTestApplication();

    $data = [
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'deadline_at' => '2026-11-15 23:59:00',
    ];

    registerLifecycleTestInterview($application, $data);

    expect(fn () => registerLifecycleTestInterview(
        $application,
        $data,
    ))->toThrow(ValidationException::class);

    expect($application->interviews()->count('*'))->toBe(1);
});

test('it reschedules an interview without modifying its previous history', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $registered = $interview->history()->sole();
    $originalAttributes = $registered->getAttributes();

    $interview = $service->reschedule(
        $interview,
        '2026-11-14 12:00:00',
        '2026-11-10 09:00:00',
        'Recruiter requested a new date',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::Rescheduled->value)
        ->sole();

    expect($interview->interview_at->toDateTimeString())
        ->toBe('2026-11-14 12:00:00')
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($history->changes['interview_at']['old'])
        ->toBe('2026-11-12 10:00:00')
        ->and($history->changes['interview_at']['new'])
        ->toBe('2026-11-14 12:00:00')
        ->and($history->notes)
        ->toBe('Recruiter requested a new date')
        ->and($registered->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($interview->history()->count('*'))
        ->toBe(2)
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewRescheduled->value,
        )->count('*'))
        ->toBe(1);
});

test('it changes the deadline of an asynchronous interview', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'deadline_at' => '2026-11-15 23:59:00',
    ]);

    $service = app(InterviewLifecycleService::class);

    $interview = $service->changeDeadline(
        $interview,
        '2026-11-18 23:59:00',
        '2026-11-10 09:00:00',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::DeadlineChanged->value)
        ->sole();

    expect($interview->deadline_at->toDateTimeString())
        ->toBe('2026-11-18 23:59:00')
        ->and($history->changes['deadline_at']['old'])
        ->toBe('2026-11-15 23:59:00')
        ->and($history->changes['deadline_at']['new'])
        ->toBe('2026-11-18 23:59:00')
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewDeadlineChanged->value,
        )->count('*'))
        ->toBe(1);
});

test('it rejects planning operations for incompatible scheduling types', function () {
    $application = createLifecycleTestApplication();
    $service = app(InterviewLifecycleService::class);

    $scheduled = registerLifecycleTestInterview($application);

    $asynchronous = registerLifecycleTestInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'deadline_at' => '2026-11-15 23:59:00',
    ]);

    expect(fn () => $service->changeDeadline(
        $scheduled,
        '2026-11-18 23:59:00',
    ))->toThrow(ValidationException::class);

    expect(fn () => $service->reschedule(
        $asynchronous,
        '2026-11-14 10:00:00',
    ))->toThrow(ValidationException::class);

    expect($scheduled->history()->count('*'))
        ->toBe(1)
        ->and($asynchronous->history()->count('*'))
        ->toBe(1);
});

test('it does not create history when the planning date is unchanged', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    app(InterviewLifecycleService::class)->reschedule(
        $interview,
        '2026-11-12 10:00:00',
    );

    expect($interview->history()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it starts an interview and records its effective start date', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $interview = app(InterviewLifecycleService::class)->start(
        $interview,
        '2026-11-10 09:00:00',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::Started->value)
        ->sole();

    expect($interview->status)
        ->toBe(InterviewStatus::InProgress)
        ->and($interview->started_at->toDateTimeString())
        ->toBe('2026-11-10 09:00:00')
        ->and($history->status_from)
        ->toBe(InterviewStatus::Confirmed)
        ->and($history->status_to)
        ->toBe(InterviewStatus::InProgress)
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it completes an interview and records its effective completion date', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $interview = $service->start(
        $interview,
        '2026-11-10 08:30:00',
    );

    $interview = $service->complete(
        $interview,
        '2026-11-10 09:30:00',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::Completed->value)
        ->sole();

    expect($interview->status)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->finished_at->toDateTimeString())
        ->toBe('2026-11-10 09:30:00')
        ->and($history->status_from)
        ->toBe(InterviewStatus::InProgress)
        ->and($history->status_to)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewCompleted->value,
        )->count('*'))
        ->toBe(1);
});

test('it supports completing an interview without a recorded start date', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $interview = app(InterviewLifecycleService::class)->complete(
        $interview,
        '2026-11-10 09:30:00',
    );

    expect($interview->status)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->started_at)
        ->toBeNull()
        ->and($interview->finished_at->toDateTimeString())
        ->toBe('2026-11-10 09:30:00');
});

test('it supports completing an asynchronous interview after its deadline', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous->value,
        'deadline_at' => '2026-11-10 09:00:00',
    ]);

    $interview = app(InterviewLifecycleService::class)->complete(
        $interview,
        '2026-11-10 09:30:00',
    );

    expect($interview->status)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->finished_at->gt($interview->deadline_at))
        ->toBeTrue();
});

test('it records waiting for feedback without duplicating completion events', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $interview = $service->complete(
        $interview,
        '2026-11-10 09:00:00',
    );

    $interview = $service->waitForFeedback(
        $interview,
        '2026-11-10 09:30:00',
    );

    expect($interview->status)
        ->toBe(InterviewStatus::WaitingFeedback)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->history()->where(
            'type',
            InterviewEventType::WaitingFeedback->value,
        )->count('*'))
        ->toBe(1)
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewCompleted->value,
        )->count('*'))
        ->toBe(1);
});

test('it registers a final interview result without rejecting or hiring the application', function (
    InterviewResult $result,
) {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $interview = $service->registerResult(
        $interview,
        $result,
        '2026-11-10 09:30:00',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::ResultReceived->value)
        ->sole();

    expect($interview->status)
        ->toBe(InterviewStatus::Finished)
        ->and($interview->result)
        ->toBe($result)
        ->and($interview->result_communicated_at->toDateTimeString())
        ->toBe('2026-11-10 09:30:00')
        ->and($interview->started_at)
        ->toBeNull()
        ->and($interview->finished_at)
        ->toBeNull()
        ->and($history->result_from)
        ->toBe(InterviewResult::Pending)
        ->and($history->result_to)
        ->toBe($result)
        ->and($application->fresh()->status)
        ->not->toBe(ApplicationStatus::Rejected)
        ->and($application->fresh()->status)
        ->not->toBe(ApplicationStatus::Hired)
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewResultReceived->value,
        )->count('*'))
        ->toBe(1);
})->with([
    'passed' => InterviewResult::Passed,
    'rejected' => InterviewResult::Rejected,
]);

test('it rejects registering a pending result as final', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    expect(fn () => app(InterviewLifecycleService::class)->registerResult(
        $interview,
        InterviewResult::Pending,
    ))->toThrow(ValidationException::class);

    expect($interview->fresh()->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->history()->count('*'))
        ->toBe(1);
});

test('it cancels an interview without rejecting its application', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $interview = app(InterviewLifecycleService::class)->cancel(
        $interview,
        '2026-11-10 09:00:00',
        'Interview cancelled by recruiter',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::Cancelled->value)
        ->sole();

    expect($interview->status)
        ->toBe(InterviewStatus::Cancelled)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->cancelled_at->toDateTimeString())
        ->toBe('2026-11-10 09:00:00')
        ->and($history->notes)
        ->toBe('Interview cancelled by recruiter')
        ->and($application->fresh()->status)
        ->not->toBe(ApplicationStatus::Rejected)
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewCancelled->value,
        )->count('*'))
        ->toBe(1);
});

test('it rejects lifecycle transitions from terminal interview states', function (
    InterviewStatus $status,
) {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $interview = $status === InterviewStatus::Cancelled
        ? $service->cancel($interview)
        : $service->registerResult($interview, InterviewResult::Passed);

    $originalAttributes = $interview->getAttributes();

    $operations = [
        fn () => $service->start($interview),
        fn () => $service->complete($interview),
        fn () => $service->waitForFeedback($interview),
        fn () => $service->registerResult(
            $interview,
            InterviewResult::Rejected,
        ),
        fn () => $service->cancel($interview),
        fn () => $service->reschedule(
            $interview,
            '2026-11-14 10:00:00',
        ),
    ];

    foreach ($operations as $operation) {
        expect($operation)->toThrow(ValidationException::class);
    }

    expect($interview->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($interview->history()->count('*'))
        ->toBe(2);
})->with([
    'finished' => InterviewStatus::Finished,
    'cancelled' => InterviewStatus::Cancelled,
]);

test('it rejects invalid lifecycle chronology', function (
    string $date,
) {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    expect(fn () => app(InterviewLifecycleService::class)->start(
        $interview,
        $date,
    ))->toThrow(ValidationException::class);

    expect($interview->fresh()->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->history()->count('*'))
        ->toBe(1);
})->with([
    'before registration' => '2026-11-10 07:00:00',
    'previous day before interview reception' => '2026-11-09 10:00:00',
    'future date' => '2026-11-11 10:00:00',
]);

test('it rejects completing an interview before its recorded start', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $interview = $service->start(
        $interview,
        '2026-11-10 09:00:00',
    );

    expect(fn () => $service->complete(
        $interview,
        '2026-11-10 08:30:00',
    ))->toThrow(ValidationException::class);

    expect($interview->fresh()->status)
        ->toBe(InterviewStatus::InProgress)
        ->and($interview->fresh()->finished_at)
        ->toBeNull()
        ->and($interview->history()->count('*'))
        ->toBe(2);
});

test('it rejects a lifecycle operation preceding the latest lifecycle event', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);
    $service = app(InterviewLifecycleService::class);

    $interview = $service->reschedule(
        $interview,
        '2026-11-14 10:00:00',
        '2026-11-10 09:30:00',
    );

    expect(fn () => $service->start(
        $interview,
        '2026-11-10 09:00:00',
    ))->toThrow(ValidationException::class);

    expect($interview->fresh()->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->history()->count('*'))
        ->toBe(2);
});

test('it records comments without changing interview or application attributes', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $originalInterview = $interview->refresh()->getAttributes();
    $originalApplication = $application->refresh()->getAttributes();

    app(InterviewLifecycleService::class)->addComment(
        $interview,
        '  Additional recruiter information  ',
        '2026-11-10 09:00:00',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::CommentAdded->value)
        ->sole();

    expect($history->notes)
        ->toBe('Additional recruiter information')
        ->and($history->changes)
        ->toBeNull()
        ->and($interview->fresh()->getAttributes())
        ->toBe($originalInterview)
        ->and($application->fresh()->getAttributes())
        ->toBe($originalApplication)
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it rejects empty interview comments', function (string $notes) {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    expect(fn () => app(InterviewLifecycleService::class)->addComment(
        $interview,
        $notes,
    ))->toThrow(ValidationException::class);

    expect($interview->history()->count('*'))->toBe(1);
})->with([
    'empty' => '',
    'whitespace' => '   ',
]);

test('it records changes to interview details', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application, [
        'platform' => 'Google Meet',
    ]);

    $interview = app(InterviewLifecycleService::class)->updateDetails(
        $interview,
        [
            'platform' => 'Microsoft Teams',
            'meeting_url' => 'https://teams.microsoft.com/example',
            'notes' => 'Updated preparation notes',
        ],
        '2026-11-10 09:00:00',
    );

    $history = $interview->history()
        ->where('type', InterviewEventType::DetailsUpdated->value)
        ->sole();

    expect($interview->platform)
        ->toBe('Microsoft Teams')
        ->and($interview->notes)
        ->toBe('Updated preparation notes')
        ->and($history->changes['platform']['old'])
        ->toBe('Google Meet')
        ->and($history->changes['platform']['new'])
        ->toBe('Microsoft Teams')
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it prevents editing lifecycle attributes through interview details', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $interview = app(InterviewLifecycleService::class)->updateDetails(
        $interview,
        [
            'status' => InterviewStatus::Finished->value,
            'result' => InterviewResult::Rejected->value,
            'interview_at' => '2026-11-20 10:00:00',
            'deadline_at' => '2026-11-21 23:59:00',
        ],
    );

    expect($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->interview_at->toDateTimeString())
        ->toBe('2026-11-12 10:00:00')
        ->and($interview->deadline_at)
        ->toBeNull()
        ->and($interview->history()->count('*'))
        ->toBe(1);
});

test('it does not create history when interview details remain unchanged', function () {
    $application = createLifecycleTestApplication();

    $interview = registerLifecycleTestInterview($application, [
        'platform' => 'Google Meet',
    ]);

    app(InterviewLifecycleService::class)->updateDetails(
        $interview,
        ['platform' => 'Google Meet'],
    );

    expect($interview->history()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it rolls back interview registration when lifecycle history creation fails', function () {
    $application = createLifecycleTestApplication();
    $originalAttributes = $application->refresh()->getAttributes();

    InterviewEvent::creating(function (): void {
        throw new RuntimeException(
            'Simulated interview history creation failure.',
        );
    });

    expect(fn () => registerLifecycleTestInterview($application))
        ->toThrow(
            RuntimeException::class,
            'Simulated interview history creation failure.',
        );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0)
        ->and(InterviewEvent::query()->count('*'))
        ->toBe(0);
});

test('it rolls back interview registration when application event creation fails', function () {
    $application = createLifecycleTestApplication();
    $originalAttributes = $application->refresh()->getAttributes();

    JobApplicationEvent::creating(
        function (JobApplicationEvent $event) use ($application): void {
            if ($event->job_application_id !== $application->getKey()) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview application event failure.',
            );
        },
    );

    expect(fn () => registerLifecycleTestInterview($application))
        ->toThrow(
            RuntimeException::class,
            'Simulated interview application event failure.',
        );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0)
        ->and(InterviewEvent::query()->count('*'))
        ->toBe(0);
});

test('it rolls back interview registration when application synchronization fails', function () {
    $application = createLifecycleTestApplication();
    $originalAttributes = $application->refresh()->getAttributes();

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() !== $application->getKey()
                || $record->status !== ApplicationStatus::Interview
            ) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview synchronization failure.',
            );
        },
    );

    expect(fn () => registerLifecycleTestInterview($application))
        ->toThrow(
            RuntimeException::class,
            'Simulated interview synchronization failure.',
        );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0)
        ->and(InterviewEvent::query()->count('*'))
        ->toBe(0);
});

test('it rolls back lifecycle changes when application event creation fails', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $originalInterview = $interview->refresh()->getAttributes();
    $originalApplication = $application->refresh()->getAttributes();

    JobApplicationEvent::creating(
        function (JobApplicationEvent $event) use ($interview): void {
            if ($event->interview_id !== $interview->getKey()) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview result event failure.',
            );
        },
    );

    expect(fn () => app(InterviewLifecycleService::class)->registerResult(
        $interview,
        InterviewResult::Rejected,
    ))->toThrow(
        RuntimeException::class,
        'Simulated interview result event failure.',
    );

    expect($interview->fresh()->getAttributes())
        ->toBe($originalInterview)
        ->and($application->fresh()->getAttributes())
        ->toBe($originalApplication)
        ->and($interview->history()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it rolls back lifecycle changes when application synchronization fails', function () {
    $application = createLifecycleTestApplication();
    $interview = registerLifecycleTestInterview($application);

    $originalInterview = $interview->refresh()->getAttributes();
    $originalApplication = $application->refresh()->getAttributes();

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() !== $application->getKey()
                || $record->status !== ApplicationStatus::WaitingFeedback
            ) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview completion synchronization failure.',
            );
        },
    );

    expect(fn () => app(InterviewLifecycleService::class)->complete(
        $interview,
    ))->toThrow(
        RuntimeException::class,
        'Simulated interview completion synchronization failure.',
    );

    expect($interview->fresh()->getAttributes())
        ->toBe($originalInterview)
        ->and($application->fresh()->getAttributes())
        ->toBe($originalApplication)
        ->and($interview->history()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1);
});

test('it registers an interview received before application creation with automatic follow up', function (
    InterviewSchedulingType $type,
) {
    $application = createLifecycleTestApplication();

    $originalCreatedAt = $application->created_at->toDateTimeString();

    $interview = registerLifecycleTestInterview($application, [
        'scheduling_type' => $type->value,
        'received_at' => '2026-11-09 08:00:00',
        'interview_modality' => $type === InterviewSchedulingType::Scheduled
            ? InterviewModality::VideoCall->value
            : InterviewModality::Digital->value,
        'interview_at' => '2026-11-12 10:00:00',
        'deadline_at' => '2026-11-15 23:59:00',
    ]);

    $history = $interview->history()->sole();
    $event = $interview->events()->sole();

    $expectedPlanningDate = $type === InterviewSchedulingType::Scheduled
        ? '2026-11-12'
        : '2026-11-15';

    expect($interview->received_at?->toDateTimeString())
        ->toBe('2026-11-09 08:00:00')
        ->and($interview->created_at?->toDateTimeString())
        ->toBe('2026-11-10 10:00:00')
        ->and($history->type)
        ->toBe(InterviewEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-11-09 08:00:00')
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-11-09 08:00:00')
        ->and($event->interview_id)
        ->toBe($interview->getKey())
        ->and($application->refresh()->created_at->toDateTimeString())
        ->toBe($originalCreatedAt)
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe($expectedPlanningDate);
})->with([
    InterviewSchedulingType::Scheduled,
    InterviewSchedulingType::Asynchronous,
]);

test('it preserves independent follow up when registering an interview received before application creation', function () {
    $application = createLifecycleTestApplication();

    $application->forceFill([
        'next_step' => 'Review recruiter information',
        'next_action_at' => '2026-11-14',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $interview = registerLifecycleTestInterview($application, [
        'received_at' => '2026-11-09 08:00:00',
    ]);

    expect($interview->received_at?->toDateTimeString())
        ->toBe('2026-11-09 08:00:00')
        ->and($interview->history()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it preserves newer application activity when registering an interview received before application creation', function () {
    $application = createLifecycleTestApplication();

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Newer application activity',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $interview = registerLifecycleTestInterview($application, [
        'received_at' => '2026-11-09 08:00:00',
    ]);

    expect($interview->received_at?->toDateTimeString())
        ->toBe('2026-11-09 08:00:00')
        ->and($interview->history()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_interview_id)
        ->toBeNull();
});

test('it records interview lifecycle transitions before application creation', function () {
    $application = createLifecycleTestApplication();
    $service = app(InterviewLifecycleService::class);

    $interview = registerLifecycleTestInterview($application, [
        'received_at' => '2026-11-09 08:00:00',
        'interview_at' => '2026-11-09 10:00:00',
    ]);

    $interview = $service->start(
        $interview,
        '2026-11-09 10:00:00',
    );

    $interview = $service->complete(
        $interview,
        '2026-11-09 11:00:00',
    );

    expect($interview->status)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->started_at?->toDateTimeString())
        ->toBe('2026-11-09 10:00:00')
        ->and($interview->finished_at?->toDateTimeString())
        ->toBe('2026-11-09 11:00:00')
        ->and($interview->history()->count('*'))
        ->toBe(3)
        ->and($interview->history()->orderBy('occurred_at')->get()
            ->map(fn (InterviewEvent $event): string => $event->occurred_at->toDateTimeString())
            ->all())
        ->toBe([
            '2026-11-09 08:00:00',
            '2026-11-09 10:00:00',
            '2026-11-09 11:00:00',
        ])
        ->and($interview->events()->where(
            'type',
            JobApplicationEventType::InterviewCompleted->value,
        )->sole()->occurred_at->toDateTimeString())
        ->toBe('2026-11-09 11:00:00')
        ->and($application->refresh()->created_at->toDateTimeString())
        ->toBe('2026-11-10 10:00:00');
});
