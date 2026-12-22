<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\Interviews\Pages\ListInterviews;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());

    Carbon::setTestNow('2026-12-10 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createInterviewLifecycleActionRecord(
    InterviewStatus $status = InterviewStatus::Confirmed,
    InterviewSchedulingType $schedulingType = InterviewSchedulingType::Scheduled,
): Interview {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Lifecycle Action Company'),
        'job_title' => 'Senior Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    return $application->interviews()->create([
        'scheduling_type' => $schedulingType,
        'interview_type' => InterviewType::Hr,
        'modality' => $schedulingType === InterviewSchedulingType::Scheduled
            ? InterviewModality::VideoCall
            : InterviewModality::Digital,
        'status' => $status,
        'result' => $status === InterviewStatus::Finished
            ? InterviewResult::Passed
            : InterviewResult::Pending,
        'received_at' => '2026-12-10 09:00:00',
        'interview_at' => $schedulingType === InterviewSchedulingType::Scheduled
            ? '2026-12-15 11:00:00'
            : null,
        'deadline_at' => $schedulingType === InterviewSchedulingType::Asynchronous
            ? '2026-12-18 23:59:00'
            : null,
    ]);
}

dataset('interview lifecycle action visibility', [
    'confirmed' => [
        InterviewStatus::Confirmed,
        true, true, true, true, true, true, true,
    ],
    'in progress' => [
        InterviewStatus::InProgress,
        false, true, false, true, true, true, true,
    ],
    'completed' => [
        InterviewStatus::Completed,
        false, false, false, false, true, true, false,
    ],
    'waiting feedback' => [
        InterviewStatus::WaitingFeedback,
        false, false, false, false, false, true, false,
    ],
    'finished' => [
        InterviewStatus::Finished,
        false, false, false, false, false, false, false,
    ],
    'cancelled' => [
        InterviewStatus::Cancelled,
        false, false, false, false, false, false, false,
    ],
]);

test('interview lifecycle actions are visible only when permitted', function (
    InterviewStatus $status,
    bool $reschedule,
    bool $changeDeadline,
    bool $start,
    bool $complete,
    bool $waitForFeedback,
    bool $registerResult,
    bool $cancel,
    InterviewSchedulingType $schedulingType,
) {
    $interview = createInterviewLifecycleActionRecord(
        $status,
        $schedulingType,
    );

    $component = Livewire::test(ListInterviews::class);

    $actions = [
        'rescheduleInterview' => $reschedule
            && $schedulingType === InterviewSchedulingType::Scheduled,
        'changeInterviewDeadline' => $changeDeadline
            && $schedulingType === InterviewSchedulingType::Asynchronous,
        'startInterview' => $start,
        'completeInterview' => $complete,
        'waitForInterviewFeedback' => $waitForFeedback,
        'registerInterviewResult' => $registerResult,
        'cancelInterview' => $cancel,
        'addInterviewComment' => true,
    ];

    foreach ($actions as $actionName => $visible) {
        $action = TestAction::make($actionName)
            ->table($interview);

        if ($visible) {
            $component->assertActionVisible($action);
        } else {
            $component->assertActionHidden($action);
        }
    }
})->with('interview lifecycle action visibility')
    ->with(InterviewSchedulingType::cases());

test('rescheduling an interview updates its planning date and history', function () {
    $interview = createInterviewLifecycleActionRecord();

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('rescheduleInterview')->table($interview),
            data: [
                'interview_at' => '2026-12-17 12:00:00',
                'notes' => 'The recruiter requested a new date.',
            ],
        )
        ->assertHasNoFormErrors();

    $interview->refresh();

    $event = $interview->history()->sole();

    expect($interview->interview_at?->toDateTimeString())
        ->toBe('2026-12-17 12:00:00')
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($event->type)
        ->toBe(InterviewEventType::Rescheduled)
        ->and($event->notes)
        ->toBe('The recruiter requested a new date.');
});

test('changing an asynchronous interview deadline updates its planning date and history', function (
    InterviewStatus $status,
) {
    $interview = createInterviewLifecycleActionRecord(
        $status,
        InterviewSchedulingType::Asynchronous,
    );

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('changeInterviewDeadline')->table($interview),
            data: [
                'deadline_at' => '2026-12-21 23:59:00',
                'notes' => 'The deadline has been extended.',
            ],
        )
        ->assertHasNoFormErrors();

    $interview->refresh();

    $event = $interview->history()->sole();

    expect($interview->deadline_at?->toDateTimeString())
        ->toBe('2026-12-21 23:59:00')
        ->and($interview->interview_at)
        ->toBeNull()
        ->and($interview->status)
        ->toBe($status)
        ->and($event->type)
        ->toBe(InterviewEventType::DeadlineChanged)
        ->and($event->notes)
        ->toBe('The deadline has been extended.');
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

dataset('interview lifecycle transition actions', [
    'start' => [
        'startInterview',
        InterviewStatus::Confirmed,
        InterviewStatus::InProgress,
        InterviewEventType::Started,
        'started_at',
    ],
    'complete confirmed' => [
        'completeInterview',
        InterviewStatus::Confirmed,
        InterviewStatus::Completed,
        InterviewEventType::Completed,
        'finished_at',
    ],
    'complete in progress' => [
        'completeInterview',
        InterviewStatus::InProgress,
        InterviewStatus::Completed,
        InterviewEventType::Completed,
        'finished_at',
    ],
    'wait from confirmed' => [
        'waitForInterviewFeedback',
        InterviewStatus::Confirmed,
        InterviewStatus::WaitingFeedback,
        InterviewEventType::WaitingFeedback,
        null,
    ],
    'wait from in progress' => [
        'waitForInterviewFeedback',
        InterviewStatus::InProgress,
        InterviewStatus::WaitingFeedback,
        InterviewEventType::WaitingFeedback,
        null,
    ],
    'wait from completed' => [
        'waitForInterviewFeedback',
        InterviewStatus::Completed,
        InterviewStatus::WaitingFeedback,
        InterviewEventType::WaitingFeedback,
        null,
    ],
    'cancel confirmed' => [
        'cancelInterview',
        InterviewStatus::Confirmed,
        InterviewStatus::Cancelled,
        InterviewEventType::Cancelled,
        'cancelled_at',
    ],
    'cancel in progress' => [
        'cancelInterview',
        InterviewStatus::InProgress,
        InterviewStatus::Cancelled,
        InterviewEventType::Cancelled,
        'cancelled_at',
    ],
]);

test('interview transition actions persist the new state and history', function (
    string $actionName,
    InterviewStatus $source,
    InterviewStatus $destination,
    InterviewEventType $eventType,
    ?string $dateField,
) {
    $interview = createInterviewLifecycleActionRecord($source);

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make($actionName)->table($interview),
            data: [
                'occurred_at' => '2026-12-10 09:30:00',
                'notes' => 'Interview lifecycle update.',
            ],
        )
        ->assertHasNoFormErrors();

    $interview->refresh();

    $event = $interview->history()->sole();

    expect($interview->status)
        ->toBe($destination)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($event->type)
        ->toBe($eventType)
        ->and($event->status_from)
        ->toBe($source)
        ->and($event->status_to)
        ->toBe($destination)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-12-10 09:30:00')
        ->and($event->notes)
        ->toBe('Interview lifecycle update.');

    if ($dateField !== null) {
        expect($interview->getAttribute($dateField)?->toDateTimeString())
            ->toBe('2026-12-10 09:30:00');
    }
})->with('interview lifecycle transition actions');

test('registering an interview result finishes the interview without automatically rejecting the application', function (
    InterviewStatus $source,
    InterviewResult $result,
) {
    $interview = createInterviewLifecycleActionRecord($source);

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('registerInterviewResult')->table($interview),
            data: [
                'result' => $result->value,
                'occurred_at' => '2026-12-10 09:45:00',
                'notes' => 'Interview result received.',
            ],
        )
        ->assertHasNoFormErrors();

    $interview->refresh();

    $event = $interview->history()->sole();

    expect($interview->status)
        ->toBe(InterviewStatus::Finished)
        ->and($interview->result)
        ->toBe($result)
        ->and($interview->result_communicated_at?->toDateTimeString())
        ->toBe('2026-12-10 09:45:00')
        ->and($event->type)
        ->toBe(InterviewEventType::ResultReceived)
        ->and($event->status_from)
        ->toBe($source)
        ->and($event->status_to)
        ->toBe(InterviewStatus::Finished)
        ->and($event->result_from)
        ->toBe(InterviewResult::Pending)
        ->and($event->result_to)
        ->toBe($result)
        ->and($interview->jobApplication->status)
        ->toBe(ApplicationStatus::Responded);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
    InterviewStatus::Completed,
    InterviewStatus::WaitingFeedback,
])->with([
    InterviewResult::Passed,
    InterviewResult::Rejected,
]);

test('registering an interview result rejects a pending result', function () {
    $interview = createInterviewLifecycleActionRecord();

    $originalAttributes = $interview->refresh()->getAttributes();

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('registerInterviewResult')->table($interview),
            data: [
                'result' => InterviewResult::Pending->value,
            ],
        )
        ->assertHasFormErrors(['result']);

    expect($interview->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($interview->history()->count('*'))
        ->toBe(0);
});

test('lifecycle actions reject future effective dates', function () {
    $interview = createInterviewLifecycleActionRecord();

    $originalAttributes = $interview->refresh()->getAttributes();

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('startInterview')->table($interview),
            data: [
                'occurred_at' => '2026-12-11 10:00:00',
            ],
        )
        ->assertHasFormErrors(['occurred_at']);

    expect($interview->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($interview->history()->count('*'))
        ->toBe(0);
});

test('adding an interview comment preserves the current lifecycle state', function (
    InterviewStatus $status,
) {
    $interview = createInterviewLifecycleActionRecord($status);

    $originalResult = $interview->result;
    $originalPlanningDate = $interview->getPlanningDate()?->toDateTimeString();

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('addInterviewComment')->table($interview),
            data: [
                'notes' => 'Additional information about the interview.',
            ],
        )
        ->assertHasNoFormErrors();

    $interview->refresh();

    $event = $interview->history()->sole();

    expect($interview->status)
        ->toBe($status)
        ->and($interview->result)
        ->toBe($originalResult)
        ->and($interview->getPlanningDate()?->toDateTimeString())
        ->toBe($originalPlanningDate)
        ->and($event->type)
        ->toBe(InterviewEventType::CommentAdded)
        ->and($event->notes)
        ->toBe('Additional information about the interview.')
        ->and($interview->events()->count('*'))
        ->toBe(0);
})->with(InterviewStatus::cases());

test('adding an interview comment requires comment content', function () {
    $interview = createInterviewLifecycleActionRecord();

    Livewire::test(ListInterviews::class)
        ->callAction(
            TestAction::make('addInterviewComment')->table($interview),
            data: [
                'notes' => null,
            ],
        )
        ->assertHasFormErrors([
            'notes' => 'required',
        ]);

    expect($interview->history()->count('*'))->toBe(0);
});
