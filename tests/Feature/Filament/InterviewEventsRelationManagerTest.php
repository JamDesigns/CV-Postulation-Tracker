<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\Interviews\Pages\ViewInterview;
use App\Filament\Resources\Interviews\RelationManagers\InterviewEventsRelationManager;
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

function createInterviewHistoryRecord(
    ?JobApplication $application = null,
    InterviewType $type = InterviewType::Hr,
): Interview {
    $application ??= JobApplication::query()->create([
        'company_id' => companyId('Interview History Company'),
        'job_title' => 'Senior Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    return $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => $type,
        'status' => InterviewStatus::Confirmed,
        'result' => InterviewResult::Pending,
        'received_at' => '2026-12-10 08:00:00',
        'interview_at' => '2026-12-15 11:00:00',
    ]);
}

test('the interview history relation manager is read only', function () {
    $manager = new InterviewEventsRelationManager;

    expect($manager->isReadOnly())->toBeTrue();
});

test('the interview history only displays events belonging to its owner interview', function () {
    $interview = createInterviewHistoryRecord();

    $otherInterview = createInterviewHistoryRecord(
        $interview->jobApplication,
        InterviewType::Technical,
    );

    $registered = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:00:00',
        'status_to' => InterviewStatus::Confirmed,
        'result_to' => InterviewResult::Pending,
    ]);

    $comment = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 09:00:00',
        'notes' => 'Additional interview information.',
    ]);

    $unrelatedEvent = $otherInterview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:30:00',
        'status_to' => InterviewStatus::Confirmed,
        'result_to' => InterviewResult::Pending,
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->assertCanSeeTableRecords([
            $registered,
            $comment,
        ])
        ->assertCanNotSeeTableRecords([
            $unrelatedEvent,
        ])
        ->assertCountTableRecords(2);
});

test('the interview history displays the newest effective events first', function () {
    $interview = createInterviewHistoryRecord();

    $first = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:00:00',
    ]);

    $latest = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 09:45:00',
        'notes' => 'Latest comment.',
    ]);

    $historical = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 08:30:00',
        'notes' => 'Historical comment registered later.',
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->assertCanSeeTableRecords([
            $latest,
            $historical,
            $first,
        ], inOrder: true);
});

test('the interview history sorts events with identical effective dates by descending id', function () {
    $interview = createInterviewHistoryRecord();

    $first = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:00:00',
    ]);

    $second = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 08:00:00',
        'notes' => 'Second event.',
    ]);

    $third = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 08:00:00',
        'notes' => 'Third event.',
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->assertCanSeeTableRecords([
            $third,
            $second,
            $first,
        ], inOrder: true);
});

test('the interview history displays an empty table when no events exist', function () {
    $interview = createInterviewHistoryRecord();

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->assertCountTableRecords(0)
        ->assertSee(__('interviews.history.empty'));
});

test('the interview history exposes the expected traceability columns', function () {
    $interview = createInterviewHistoryRecord();

    $component = Livewire::test(
        InterviewEventsRelationManager::class,
        [
            'ownerRecord' => $interview,
            'pageClass' => ViewInterview::class,
        ],
    );

    foreach ([
        'occurred_at',
        'type',
        'status_from',
        'status_to',
        'result_from',
        'result_to',
        'changes',
        'notes',
        'created_at',
    ] as $column) {
        $component->assertTableColumnExists($column);
    }
});

test('the interview history can be filtered by event type', function () {
    $interview = createInterviewHistoryRecord();

    $registered = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:00:00',
    ]);

    $comment = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 09:00:00',
        'notes' => 'Interview comment.',
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->filterTable(
            'type',
            InterviewEventType::CommentAdded->value,
        )
        ->assertCanSeeTableRecords([$comment])
        ->assertCanNotSeeTableRecords([$registered])
        ->assertCountTableRecords(1);
});

test('the interview history can be filtered by destination status', function () {
    $interview = createInterviewHistoryRecord();

    $registered = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:00:00',
        'status_to' => InterviewStatus::Confirmed,
    ]);

    $started = $interview->history()->create([
        'type' => InterviewEventType::Started,
        'occurred_at' => '2026-12-10 09:00:00',
        'status_from' => InterviewStatus::Confirmed,
        'status_to' => InterviewStatus::InProgress,
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->filterTable(
            'status_to',
            InterviewStatus::InProgress->value,
        )
        ->assertCanSeeTableRecords([$started])
        ->assertCanNotSeeTableRecords([$registered])
        ->assertCountTableRecords(1);
});

test('the interview history can be filtered by destination result', function (
    InterviewResult $result,
) {
    $interview = createInterviewHistoryRecord();

    $registered = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-12-10 08:00:00',
        'status_to' => InterviewStatus::Confirmed,
        'result_to' => InterviewResult::Pending,
    ]);

    $resultEvent = $interview->history()->create([
        'type' => InterviewEventType::ResultReceived,
        'occurred_at' => '2026-12-10 09:00:00',
        'status_from' => InterviewStatus::Confirmed,
        'status_to' => InterviewStatus::Finished,
        'result_from' => InterviewResult::Pending,
        'result_to' => $result,
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->filterTable('result_to', $result->value)
        ->assertCanSeeTableRecords([$resultEvent])
        ->assertCanNotSeeTableRecords([$registered])
        ->assertCountTableRecords(1);
})->with([
    InterviewResult::Passed,
    InterviewResult::Rejected,
]);

test('the interview history does not expose record modification actions', function () {
    $interview = createInterviewHistoryRecord();

    $event = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => '2026-12-10 09:00:00',
        'notes' => 'Protected history entry.',
    ]);

    Livewire::test(InterviewEventsRelationManager::class, [
        'ownerRecord' => $interview,
        'pageClass' => ViewInterview::class,
    ])
        ->assertActionDoesNotExist(TestAction::make('create')->table())
        ->assertActionDoesNotExist(TestAction::make('edit')->table($event))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($event))
        ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk());
});
