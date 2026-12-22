<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Carbon::setTestNow('2026-11-01 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function createInterviewTestApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Interview Test Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

test('it assigns the default interview status and result', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    expect($interview->fresh()->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->fresh()->result)
        ->toBe(InterviewResult::Pending);
});

test('it persists the interview scheduling information', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Technical,
        'received_at' => '2026-11-01 09:00:00',
        'interview_at' => '2026-11-06 10:30:00',
        'platform' => 'Google Meet',
        'meeting_url' => 'https://meet.google.com/example',
    ])->fresh();

    expect($interview->scheduling_type)
        ->toBe(InterviewSchedulingType::Scheduled)
        ->and($interview->received_at->toDateTimeString())
        ->toBe('2026-11-01 09:00:00')
        ->and($interview->interview_at->toDateTimeString())
        ->toBe('2026-11-06 10:30:00')
        ->and($interview->platform)
        ->toBe('Google Meet')
        ->and($interview->meeting_url)
        ->toBe('https://meet.google.com/example')
        ->and($interview->deadline_at)
        ->toBeNull();
});

test('it persists asynchronous interview information', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Hr,
        'received_at' => '2026-11-01 09:00:00',
        'deadline_at' => '2026-11-06 23:59:00',
    ])->fresh();

    expect($interview->scheduling_type)
        ->toBe(InterviewSchedulingType::Asynchronous)
        ->and($interview->deadline_at->toDateTimeString())
        ->toBe('2026-11-06 23:59:00')
        ->and($interview->interview_at)
        ->toBeNull();
});

test('it persists lifecycle dates', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Technical,
        'status' => InterviewStatus::Finished,
        'result' => InterviewResult::Passed,
        'started_at' => '2026-10-29 10:00:00',
        'finished_at' => '2026-10-29 11:00:00',
        'result_communicated_at' => '2026-10-30 12:00:00',
    ])->fresh();

    expect($interview->started_at->toDateTimeString())
        ->toBe('2026-10-29 10:00:00')
        ->and($interview->finished_at->toDateTimeString())
        ->toBe('2026-10-29 11:00:00')
        ->and($interview->result_communicated_at->toDateTimeString())
        ->toBe('2026-10-30 12:00:00')
        ->and($interview->cancelled_at)
        ->toBeNull();
});

test('it persists the cancellation date', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Cancelled,
        'result' => InterviewResult::Pending,
        'cancelled_at' => '2026-11-01 09:30:00',
    ])->fresh();

    expect($interview->status)
        ->toBe(InterviewStatus::Cancelled)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->cancelled_at->toDateTimeString())
        ->toBe('2026-11-01 09:30:00');
});

test('it persists interview status independently of its result', function (
    InterviewStatus $status,
    InterviewResult $result,
) {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'status' => $status,
        'result' => $result,
    ])->fresh();

    expect($interview->status)
        ->toBe($status)
        ->and($interview->result)
        ->toBe($result);
})->with([
    'confirmed' => [
        InterviewStatus::Confirmed,
        InterviewResult::Pending,
    ],
    'in progress' => [
        InterviewStatus::InProgress,
        InterviewResult::Pending,
    ],
    'completed' => [
        InterviewStatus::Completed,
        InterviewResult::Pending,
    ],
    'waiting feedback' => [
        InterviewStatus::WaitingFeedback,
        InterviewResult::Pending,
    ],
    'finished and passed' => [
        InterviewStatus::Finished,
        InterviewResult::Passed,
    ],
    'finished and rejected' => [
        InterviewStatus::Finished,
        InterviewResult::Rejected,
    ],
    'cancelled' => [
        InterviewStatus::Cancelled,
        InterviewResult::Pending,
    ],
]);

test('it returns the planning date for a scheduled interview', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'interview_at' => '2026-11-06 10:30:00',
    ]);

    expect($interview->getPlanningDate()?->toDateTimeString())
        ->toBe('2026-11-06 10:30:00');
});

test('it returns the planning date for an asynchronous interview', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Hr,
        'deadline_at' => '2026-11-06 23:59:00',
    ]);

    expect($interview->getPlanningDate()?->toDateTimeString())
        ->toBe('2026-11-06 23:59:00');
});

test('it preserves the planning date of a legacy interview', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'scheduling_type' => null,
        'interview_type' => InterviewType::Hr,
        'interview_at' => '2026-11-06 10:30:00',
    ]);

    expect($interview->getPlanningDate()?->toDateTimeString())
        ->toBe('2026-11-06 10:30:00');
});

test('it returns no planning date for an undated legacy interview', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'scheduling_type' => null,
        'interview_type' => InterviewType::Hr,
        'interview_at' => null,
    ]);

    expect($interview->getPlanningDate())->toBeNull();
});

test('it identifies interviews pending completion', function (
    InterviewStatus $status,
    bool $expected,
) {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'status' => $status,
    ]);

    expect($interview->isPendingCompletion())->toBe($expected);
})->with([
    'confirmed' => [InterviewStatus::Confirmed, true],
    'in progress' => [InterviewStatus::InProgress, true],
    'completed' => [InterviewStatus::Completed, false],
    'waiting feedback' => [InterviewStatus::WaitingFeedback, false],
    'finished' => [InterviewStatus::Finished, false],
    'cancelled' => [InterviewStatus::Cancelled, false],
]);

test('it scopes interviews pending completion', function () {
    $application = createInterviewTestApplication();

    $expectedIds = [];

    foreach (InterviewStatus::cases() as $status) {
        $interview = $application->interviews()->create([
            'interview_type' => InterviewType::Hr,
            'status' => $status,
        ]);

        if (in_array($status, [
            InterviewStatus::Confirmed,
            InterviewStatus::InProgress,
        ], true)) {
            $expectedIds[] = $interview->getKey();
        }
    }

    expect(
        $application->interviews()
            ->pendingCompletion()
            ->orderBy('id', 'asc')
            ->pluck('id')
            ->all()
    )->toBe($expectedIds);
});

test('it scopes upcoming scheduled and asynchronous interviews', function () {
    $application = createInterviewTestApplication();

    $scheduled = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
        'interview_at' => '2026-11-06 10:30:00',
    ]);

    $asynchronous = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'status' => InterviewStatus::InProgress,
        'deadline_at' => '2026-11-07 23:59:00',
    ]);

    $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
        'interview_at' => '2026-10-30 10:30:00',
    ]);

    $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'status' => InterviewStatus::InProgress,
        'deadline_at' => '2026-10-31 23:59:00',
    ]);

    foreach ([
        InterviewStatus::Completed,
        InterviewStatus::WaitingFeedback,
        InterviewStatus::Finished,
        InterviewStatus::Cancelled,
    ] as $index => $status) {
        $application->interviews()->create([
            'scheduling_type' => InterviewSchedulingType::Scheduled,
            'interview_type' => InterviewType::Hr,
            'status' => $status,
            'interview_at' => Carbon::parse('2026-11-10 10:00:00')
                ->addDays($index),
        ]);
    }

    $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
    ]);

    expect(
        $application->interviews()
            ->upcoming()
            ->orderBy('id', 'asc')
            ->pluck('id')
            ->all()
    )->toBe([
        $scheduled->getKey(),
        $asynchronous->getKey(),
    ]);
});

test('it does not synchronize the application when an interview is created directly', function () {
    $application = createInterviewTestApplication();

    $originalAttributes = $application
        ->refresh()
        ->getAttributes();

    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'interview_at' => '2026-11-06 10:30:00',
    ]);

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($interview->events()->count('*'))
        ->toBe(0)
        ->and($interview->history()->count('*'))
        ->toBe(0);
});

test('it does not synchronize the application when an interview is updated directly', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $originalAttributes = $application
        ->refresh()
        ->getAttributes();

    $interview->update([
        'status' => InterviewStatus::Finished,
        'result' => InterviewResult::Rejected,
    ]);

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($interview->fresh()->status)
        ->toBe(InterviewStatus::Finished)
        ->and($interview->fresh()->result)
        ->toBe(InterviewResult::Rejected)
        ->and($interview->events()->count('*'))
        ->toBe(0)
        ->and($interview->history()->count('*'))
        ->toBe(0);
});

test('it belongs to a job application', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    expect($interview->jobApplication->getKey())
        ->toBe($application->getKey());
});

test('it exposes its application events and lifecycle history', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $event = $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewRegistered,
        'occurred_at' => now(),
        'title' => 'Interview registered',
    ]);

    $history = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
        'status_to' => InterviewStatus::Confirmed,
        'result_to' => InterviewResult::Pending,
    ]);

    expect($interview->events()->sole()->getKey())
        ->toBe($event->getKey())
        ->and($interview->history()->sole()->getKey())
        ->toBe($history->getKey());
});

test('it rejects changing the application of an interview with associated events', function () {
    $application = createInterviewTestApplication();

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Destination Interview Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $event = $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewRegistered,
        'occurred_at' => now(),
        'title' => 'Interview registered',
    ]);

    expect(fn () => $interview->update([
        'job_application_id' => $otherApplication->getKey(),
    ]))->toThrow(
        ValidationException::class,
        __('interviews.validation.application_change_with_events_not_allowed'),
    );

    expect($interview->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->interview_id)
        ->toBe($interview->getKey())
        ->and($otherApplication->interviews()->count('*'))
        ->toBe(0)
        ->and($otherApplication->events()->count('*'))
        ->toBe(0);
});

test('it rejects changing the application of an interview with lifecycle history', function () {
    $application = createInterviewTestApplication();

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('History Destination Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $history = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
        'status_to' => InterviewStatus::Confirmed,
    ]);

    expect(fn () => $interview->update([
        'job_application_id' => $otherApplication->getKey(),
    ]))->toThrow(
        ValidationException::class,
        __('interviews.validation.application_change_with_events_not_allowed'),
    );

    expect($interview->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($history->fresh()->interview_id)
        ->toBe($interview->getKey())
        ->and($otherApplication->interviews()->count('*'))
        ->toBe(0);
});

test('it allows changing the application of an interview without associated events or history', function () {
    $application = createInterviewTestApplication();

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Unlinked Destination Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $interview->update([
        'job_application_id' => $otherApplication->getKey(),
    ]);

    expect($interview->fresh()->job_application_id)
        ->toBe($otherApplication->getKey())
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($otherApplication->interviews()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(0)
        ->and($interview->history()->count('*'))
        ->toBe(0);
});

test('it allows editing interview details without modifying associated events or history', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $event = $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewRegistered,
        'occurred_at' => now(),
        'title' => 'Interview registered',
    ]);

    $history = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
        'status_to' => InterviewStatus::Confirmed,
    ]);

    $originalEventAttributes = $event->refresh()->getAttributes();
    $originalHistoryAttributes = $history->refresh()->getAttributes();

    $interview->update([
        'job_application_id' => $application->getKey(),
        'platform' => 'Microsoft Teams',
        'notes' => 'Updated interview notes',
    ]);

    $interview->refresh();

    expect($interview->job_application_id)
        ->toBe($application->getKey())
        ->and($interview->platform)
        ->toBe('Microsoft Teams')
        ->and($interview->notes)
        ->toBe('Updated interview notes')
        ->and($interview->events()->count('*'))
        ->toBe(1)
        ->and($interview->history()->count('*'))
        ->toBe(1)
        ->and($event->fresh()->getAttributes())
        ->toBe($originalEventAttributes)
        ->and($history->fresh()->getAttributes())
        ->toBe($originalHistoryAttributes);
});

test('it rejects removing the application from an interview with associated events', function () {
    $application = createInterviewTestApplication();

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $event = $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::InterviewRegistered,
        'occurred_at' => now(),
        'title' => 'Interview registered',
    ]);

    expect(fn () => $interview->update([
        'job_application_id' => null,
    ]))->toThrow(
        ValidationException::class,
        __('interviews.validation.application_change_with_events_not_allowed'),
    );

    expect($interview->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->interview_id)
        ->toBe($interview->getKey());
});

test('it provides a translated validation message when changing the application of a linked interview', function (
    string $locale,
) {
    $application = createInterviewTestApplication();

    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $key = 'interviews.validation.application_change_with_events_not_allowed';

        expect(app('translator')->hasForLocale($key, $locale))
            ->toBeTrue();

        $otherApplication = JobApplication::query()->create([
            'company_id' => companyId('Translated Destination Company'),
            'job_title' => 'Frontend Developer',
            'status' => ApplicationStatus::Responded,
        ]);

        $interview = $application->interviews()->create([
            'interview_type' => InterviewType::Hr,
        ]);

        $interview->history()->create([
            'type' => InterviewEventType::Registered,
            'occurred_at' => now(),
            'status_to' => InterviewStatus::Confirmed,
        ]);

        expect(fn () => $interview->update([
            'job_application_id' => $otherApplication->getKey(),
        ]))->toThrow(
            ValidationException::class,
            __($key),
        );
    } finally {
        app()->setLocale($originalLocale);
    }
})->with(require __DIR__.'/../../../config/locales.php');
