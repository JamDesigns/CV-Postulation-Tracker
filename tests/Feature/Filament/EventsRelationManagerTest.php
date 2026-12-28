<?php

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\InterviewResult;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\EventsRelationManager;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());

    Carbon::setTestNow('2026-12-15 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createEventRelationManagerApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Events Relation Manager Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'sent_at' => '2026-12-10',
    ]);
}

function createHistoricalRelationManagerEvent(
    JobApplication $application,
    ApplicationStatus $statusFrom = ApplicationStatus::Responded,
    ApplicationStatus $statusTo = ApplicationStatus::FollowUpSent,
): JobApplicationEvent {
    $event = $application->events()->make([
        'type' => JobApplicationEventType::FollowUpSent,
        'occurred_at' => now(),
        'title' => 'Historical follow up',
        'body' => 'Original historical communication.',
        'status_from' => $statusFrom,
        'status_to' => $statusTo,
    ]);

    $event->saveQuietly();

    return $event;
}

test('it can load the events relation manager with historical events', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent($application);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$event])
        ->assertCountTableRecords(1);
});

test('it can create an event with an active destination status', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => JobApplicationEventType::StatusChanged->value,
                'occurred_at' => '2026-12-15 10:00:00',
                'title' => 'Waiting for feedback',
                'status_to' => ApplicationStatus::WaitingFeedback->value,
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::WaitingFeedback);
});

test('it rejects the legacy destination status when creating an event', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => JobApplicationEventType::FollowUpSent->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'occurred_at' => '2026-12-15 10:00:00',
                'title' => 'Invalid legacy transition',
                'status_to' => ApplicationStatus::FollowUpSent->value,
            ],
        )
        ->assertHasFormErrors(['status_to']);

    expect($application->events()->count('*'))
        ->toBe(0)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it can view an event with a historical legacy destination status', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent($application);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(
            TestAction::make('view')->table($event),
        )
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Responded->value,
            'status_to' => ApplicationStatus::FollowUpSent->value,
        ]);
});

test('it preserves the legacy destination status when editing historical event details', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent($application);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'body' => 'Updated historical communication.',
            ],
        )
        ->assertHasNoFormErrors();

    $event->refresh();

    expect($event->body)
        ->toBe('Updated historical communication.')
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::FollowUpSent)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->events()->count('*'))
        ->toBe(1);
});

test('it rejects changing an active event destination to a legacy status', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent(
        $application,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
    );

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'status_to' => ApplicationStatus::FollowUpSent->value,
            ],
        )
        ->assertHasFormErrors(['status_to']);

    expect($event->fresh()->status_to)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it preserves a historical legacy source status when editing event details', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent(
        $application,
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::Responded,
    );

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'body' => 'Updated historical event details.',
            ],
        )
        ->assertHasNoFormErrors();

    $event->refresh();

    expect($event->body)
        ->toBe('Updated historical event details.')
        ->and($event->status_from)
        ->toBe(ApplicationStatus::FollowUpSent)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it resolves the previous status from assessment reception when changing the event date', function () {
    $application = createEventRelationManagerApplication();

    Carbon::setTestNow('2026-12-15 18:00:00');

    $assessment = $application->technicalAssessments()->make([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-12-15 11:00:00',
        'finished_at' => '2026-12-15 15:00:00',
    ]);

    $assessment->saveQuietly();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'occurred_at' => '2026-12-15 13:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::TechnicalTest->value,
        ])
        ->fillForm([
            'type' => JobApplicationEventType::ManualNote->value,
            'title' => 'Historical assessment note',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->status_from)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it resolves the previous status from assessment completion when changing the event date', function () {
    $application = createEventRelationManagerApplication();

    Carbon::setTestNow('2026-12-15 18:00:00');

    $assessment = $application->technicalAssessments()->make([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-12-15 11:00:00',
        'finished_at' => '2026-12-15 13:00:00',
    ]);

    $assessment->saveQuietly();

    $application->events()->create([
        'type' => JobApplicationEventType::Hired,
        'occurred_at' => '2026-12-15 17:00:00',
        'title' => 'Application hired',
        'status_to' => ApplicationStatus::Hired,
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application->refresh(),
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'occurred_at' => '2026-12-15 15:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::WaitingFeedback->value,
        ])
        ->fillForm([
            'type' => JobApplicationEventType::ManualNote->value,
            'title' => 'Historical completion note',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()
        ->where('title', 'Historical completion note')
        ->sole();

    expect($event->status_from)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Hired);
});

test('it does not infer a transition from cancelled interview planning or cancelled assessments', function () {
    $application = createEventRelationManagerApplication();

    $interview = $application->interviews()->make([
        'interview_at' => '2026-12-15 15:00:00',
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Cancelled,
        'result' => InterviewResult::Pending,
    ]);

    $interview->saveQuietly();

    $assessment = $application->technicalAssessments()->make([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-12-15 16:00:00',
    ]);

    $assessment->saveQuietly();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'occurred_at' => '2026-12-15 12:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Responded->value,
        ]);
});

test('it clears the previous status when no historical transition can be resolved', function () {
    $application = createEventRelationManagerApplication();

    Carbon::setTestNow('2026-12-15 18:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-12-15 15:00:00',
        'title' => 'Newer activity without transition',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'occurred_at' => '2026-12-15 12:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => null,
        ])
        ->fillForm([
            'type' => JobApplicationEventType::ManualNote->value,
            'title' => 'Historical note without previous status',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()
        ->where('title', 'Historical note without previous status')
        ->sole();

    expect($event->status_from)
        ->toBeNull()
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it excludes the event being edited when resolving the previous status', function () {
    $application = createEventRelationManagerApplication();

    Carbon::setTestNow('2026-12-15 18:00:00');

    $event = $application->events()->make([
        'type' => JobApplicationEventType::StatusChanged,
        'occurred_at' => '2026-12-15 15:00:00',
        'title' => 'Event being edited',
        'status_from' => ApplicationStatus::Sent,
        'status_to' => ApplicationStatus::Responded,
    ]);

    $event->saveQuietly();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('edit')->table($event))
        ->fillForm([
            'occurred_at' => '2026-12-15 12:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Responded->value,
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->occurred_at->format('Y-m-d H:i:s'))
        ->toBe('2026-12-15 12:00:00')
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it clears the previous status when the event date is removed', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Responded->value,
        ])
        ->fillForm([
            'occurred_at' => null,
        ])
        ->assertActionDataSet([
            'status_from' => null,
        ]);
});

test('it initializes the previous status from the current application when no newer activity exists', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Responded->value,
        ])
        ->fillForm([
            'title' => 'Current application note',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->occurred_at->format('Y-m-d H:i:s'))
        ->toBe('2026-12-15 10:00:00');
});

test('it resolves the previous status chronologically when newer activity exists', function () {
    $application = createEventRelationManagerApplication();

    Carbon::setTestNow('2026-12-15 12:00:00');

    $previousEvent = $application->events()->make([
        'type' => JobApplicationEventType::StatusChanged,
        'occurred_at' => '2026-12-15 09:00:00',
        'title' => 'Previous application transition',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $previousEvent->saveQuietly();

    $newerEvent = $application->events()->make([
        'type' => JobApplicationEventType::StatusChanged,
        'occurred_at' => '2026-12-15 11:00:00',
        'title' => 'Newer application transition',
        'status_to' => ApplicationStatus::WaitingFeedback,
    ]);

    $newerEvent->saveQuietly();

    $application->forceFill([
        'status' => ApplicationStatus::WaitingFeedback,
        'next_step' => 'Preserved next step',
        'next_action_at' => '2026-12-20',
    ])->save();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm(['occurred_at' => '2026-12-15 10:00:00'])
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Sent->value,
        ])
        ->fillForm([
            'title' => 'Historical application note',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()
        ->where('title', 'Historical application note')
        ->sole();

    $application->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->occurred_at->format('Y-m-d H:i:s'))
        ->toBe('2026-12-15 10:00:00')
        ->and($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe('Preserved next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-12-20');
});

test('it resolves the previous status as null when historical status cannot be resolved', function () {
    $application = createEventRelationManagerApplication();

    Carbon::setTestNow('2026-12-15 12:00:00');

    $newerEvent = $application->events()->make([
        'type' => JobApplicationEventType::StatusChanged,
        'occurred_at' => '2026-12-15 11:00:00',
        'title' => 'Newer application transition',
        'status_to' => ApplicationStatus::WaitingFeedback,
    ]);

    $newerEvent->saveQuietly();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm(['occurred_at' => '2026-12-15 10:00:00'])
        ->assertActionDataSet([
            'status_from' => null,
        ])
        ->fillForm([
            'title' => 'Historical note without previous status',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()
        ->where('title', 'Historical note without previous status')
        ->sole();

    expect($event->status_from)
        ->toBeNull()
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it preserves the recorded previous status when editing an event without changing its date', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent(
        $application,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
    );

    $originalOccurredAt = $event->occurred_at->format('Y-m-d H:i:s');

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('edit')->table($event))
        ->assertActionDataSet([
            'status_from' => ApplicationStatus::Sent->value,
        ])
        ->fillForm([
            'body' => 'Updated event details without changing its date.',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->occurred_at->format('Y-m-d H:i:s'))
        ->toBe($originalOccurredAt)
        ->and($event->body)
        ->toBe('Updated event details without changing its date.')
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it displays the communication channel according to the event type', function (
    JobApplicationEventType $type,
    bool $visible,
) {
    $application = createEventRelationManagerApplication();

    $component = Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ]);

    if ($type->isAutomaticallyManagedEvent()) {
        $event = createProtectedRelationManagerEvent($application, $type);

        $component->mountAction(TestAction::make('view')->table($event));
    } else {
        $component->mountAction(TestAction::make('create')->table())
            ->fillForm(['type' => $type->value]);
    }

    if ($visible) {
        $component->assertFormFieldIsVisible('communication_channel');
    } else {
        $component->assertFormFieldIsHidden('communication_channel');
    }
})->with([
    'manual note' => [JobApplicationEventType::ManualNote, false],
    'status changed' => [JobApplicationEventType::StatusChanged, false],
    'application sent' => [JobApplicationEventType::ApplicationSent, false],
    'communication sent' => [JobApplicationEventType::CommunicationSent, true],
    'communication received' => [JobApplicationEventType::CommunicationReceived, true],
    'inquiry sent' => [JobApplicationEventType::InquirySent, true],
    'response received' => [JobApplicationEventType::ResponseReceived, true],
    'technical test' => [JobApplicationEventType::TechnicalTest, true],
    'assessment registered' => [JobApplicationEventType::TechnicalAssessmentRegistered, false],
    'assessment rescheduled' => [JobApplicationEventType::TechnicalAssessmentRescheduled, false],
    'assessment deadline changed' => [JobApplicationEventType::TechnicalAssessmentDeadlineChanged, false],
    'assessment completed' => [JobApplicationEventType::TechnicalAssessmentCompleted, false],
    'assessment result received' => [JobApplicationEventType::TechnicalAssessmentResultReceived, false],
    'assessment cancelled' => [JobApplicationEventType::TechnicalAssessmentCancelled, false],
    'interview scheduled' => [JobApplicationEventType::InterviewScheduled, false],
    'interview completed' => [JobApplicationEventType::InterviewCompleted, false],
    'follow-up sent' => [JobApplicationEventType::FollowUpSent, true],
    'paused' => [JobApplicationEventType::Paused, false],
    'rejected' => [JobApplicationEventType::Rejected, false],
    'reopened' => [JobApplicationEventType::Reopened, false],
    'hired' => [JobApplicationEventType::Hired, false],
]);

test('it requires a communication channel when creating a communication event through the form', function (
    JobApplicationEventType $type,
) {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => $type->value,
                'occurred_at' => '2026-12-15 10:00:00',
                'title' => 'Communication event',
                'communication_channel' => null,
            ],
        )
        ->assertHasFormErrors([
            'communication_channel' => 'required',
        ]);

    expect($application->events()->count('*'))
        ->toBe(0);
})->with([
    JobApplicationEventType::CommunicationSent,
    JobApplicationEventType::CommunicationReceived,
    JobApplicationEventType::InquirySent,
    JobApplicationEventType::ResponseReceived,
    JobApplicationEventType::FollowUpSent,
]);

test('it creates communication events with the selected channel', function (
    JobApplicationEventType $type,
) {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => $type->value,
                'occurred_at' => '2026-12-15 10:00:00',
                'title' => 'Communication event',
                'communication_channel' => CommunicationChannel::Linkedin->value,
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->type)
        ->toBe($type)
        ->and($event->communication_channel)
        ->toBe(CommunicationChannel::Linkedin);
})->with([
    JobApplicationEventType::CommunicationSent,
    JobApplicationEventType::CommunicationReceived,
    JobApplicationEventType::InquirySent,
    JobApplicationEventType::ResponseReceived,
    JobApplicationEventType::FollowUpSent,
]);

test('it creates a technical test event without a communication channel', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => JobApplicationEventType::TechnicalTest->value,
                'occurred_at' => '2026-12-15 10:00:00',
                'title' => 'Technical test',
                'communication_channel' => null,
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->type)
        ->toBe(JobApplicationEventType::TechnicalTest)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it creates a technical test event with a communication channel', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => JobApplicationEventType::TechnicalTest->value,
                'occurred_at' => '2026-12-15 10:00:00',
                'title' => 'Technical test',
                'communication_channel' => CommunicationChannel::Email->value,
            ],
        )
        ->assertHasNoFormErrors();

    expect($application->events()->sole()->communication_channel)
        ->toBe(CommunicationChannel::Email);
});

test('it does not assign a default communication channel', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'type' => JobApplicationEventType::CommunicationReceived->value,
        ])
        ->assertActionDataSet([
            'communication_channel' => null,
        ]);
});

test('it clears the selected communication channel when changing to an unsupported event type', function () {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'type' => JobApplicationEventType::CommunicationReceived->value,
        ])
        ->fillForm([
            'communication_channel' => CommunicationChannel::Email->value,
        ])
        ->fillForm([
            'type' => JobApplicationEventType::ManualNote->value,
        ])
        ->assertFormFieldIsHidden('communication_channel')
        ->assertActionDataSet([
            'communication_channel' => null,
        ])
        ->fillForm([
            'title' => 'Manual note',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->type)
        ->toBe(JobApplicationEventType::ManualNote)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it displays the persisted communication channel when editing an event', function () {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('edit')->table($event))
        ->assertFormFieldIsVisible('communication_channel')
        ->assertActionDataSet([
            'communication_channel' => CommunicationChannel::Linkedin->value,
        ]);
});

test('it updates the communication channel when editing an event', function () {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'communication_channel' => CommunicationChannel::Whatsapp->value,
            ],
        )
        ->assertHasNoFormErrors();

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Whatsapp);
});

test('it prevents removing a required communication channel through the edit form', function () {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'communication_channel' => null,
            ],
        )
        ->assertHasFormErrors([
            'communication_channel' => 'required',
        ]);

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Email);
});

test('it allows editing historical communication details without a channel', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent($application);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'body' => 'Updated historical details.',
            ],
        )
        ->assertHasNoFormErrors();

    expect($event->refresh()->communication_channel)
        ->toBeNull()
        ->and($event->body)
        ->toBe('Updated historical details.');
});

test('it allows adding a communication channel to a historical event through the edit form', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent($application);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'communication_channel' => CommunicationChannel::Phone->value,
            ],
        )
        ->assertHasNoFormErrors();

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Phone)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::FollowUpSent);
});

test('it requires a channel when changing a historical communication event type through the edit form', function () {
    $application = createEventRelationManagerApplication();

    $event = createHistoricalRelationManagerEvent(
        $application,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
    );

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'type' => JobApplicationEventType::ResponseReceived->value,
                'communication_channel' => null,
            ],
        )
        ->assertHasFormErrors([
            'communication_channel' => 'required',
        ]);

    expect($event->refresh()->type)
        ->toBe(JobApplicationEventType::FollowUpSent)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it clears the persisted communication channel when editing an event to an unsupported type', function () {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('edit')->table($event))
        ->fillForm([
            'type' => JobApplicationEventType::ManualNote->value,
        ])
        ->assertFormFieldIsHidden('communication_channel')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($event->refresh()->type)
        ->toBe(JobApplicationEventType::ManualNote)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it displays the communication channel in the events table', function () {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->assertCanSeeTableRecords([$event])
        ->assertTableColumnFormattedStateSet(
            'communication_channel',
            CommunicationChannel::Linkedin->label(),
            record: $event,
        );
});

function createProtectedRelationManagerEvent(
    JobApplication $application,
    JobApplicationEventType $type,
    bool $linked = true,
): JobApplicationEvent {
    $interview = $linked && $type->isInterviewEvent()
        ? $application->interviews()->create([
            'interview_type' => InterviewType::Hr,
            'interview_at' => '2026-12-18 11:00:00',
        ])
        : null;

    $assessment = $linked && $type->isTechnicalAssessmentEvent()
        ? $application->technicalAssessments()->create([
            'test_type' => TechnicalAssessmentType::AtHome,
            'direction' => TechnicalAssessmentDirection::Received,
            'status' => TechnicalAssessmentStatus::Pending,
            'received_at' => now(),
        ])
        : null;

    return $application->events()->create([
        'interview_id' => $interview?->getKey(),
        'technical_assessment_id' => $assessment?->getKey(),
        'type' => $type,
        'occurred_at' => now(),
        'title' => 'Protected resource event',
    ]);
}

dataset('protected resource relation event types', [
    JobApplicationEventType::TechnicalAssessmentRegistered,
    JobApplicationEventType::TechnicalAssessmentRescheduled,
    JobApplicationEventType::TechnicalAssessmentDeadlineChanged,
    JobApplicationEventType::TechnicalAssessmentCompleted,
    JobApplicationEventType::TechnicalAssessmentResultReceived,
    JobApplicationEventType::TechnicalAssessmentCancelled,
    JobApplicationEventType::InterviewScheduled,
    JobApplicationEventType::InterviewRegistered,
    JobApplicationEventType::InterviewRescheduled,
    JobApplicationEventType::InterviewDeadlineChanged,
    JobApplicationEventType::InterviewCompleted,
    JobApplicationEventType::InterviewResultReceived,
    JobApplicationEventType::InterviewCancelled,
]);

test('it excludes automatically managed resource event types from the creation selector', function () {
    $application = createEventRelationManagerApplication();

    $expected = collect([
        JobApplicationEventType::ManualNote,
        JobApplicationEventType::StatusChanged,
        JobApplicationEventType::ApplicationSent,
        JobApplicationEventType::CommunicationSent,
        JobApplicationEventType::CommunicationReceived,
        JobApplicationEventType::InquirySent,
        JobApplicationEventType::ResponseReceived,
        JobApplicationEventType::TechnicalTest,
        JobApplicationEventType::FollowUpSent,
        JobApplicationEventType::Paused,
        JobApplicationEventType::Rejected,
        JobApplicationEventType::Reopened,
        JobApplicationEventType::Hired,
    ])
        ->mapWithKeys(fn (JobApplicationEventType $type): array => [$type->value => $type->label()])
        ->all();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->assertFormFieldExists('type', fn (Select $field): bool => $field->getOptions() === $expected);
});

test('it rejects manually creating an automatically managed resource event', function (JobApplicationEventType $type) {
    $application = createEventRelationManagerApplication();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(TestAction::make('create')->table(), data: [
            'type' => $type->value,
            'title' => 'Invalid manual resource event',
            'occurred_at' => now()->toDateTimeString(),
        ])
        ->assertHasFormErrors(['type']);

    expect($application->events()->count('*'))->toBe(0);
})->with('protected resource relation event types');

test('it protects resource events while allowing consultation', function (JobApplicationEventType $type, bool $linked) {
    $application = createEventRelationManagerApplication();
    $event = createProtectedRelationManagerEvent($application, $type, $linked);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->assertCanSeeTableRecords([$event])
        ->assertActionVisible(TestAction::make('view')->table($event))
        ->assertActionHidden(TestAction::make('edit')->table($event))
        ->assertActionHidden(TestAction::make('delete')->table($event));
})->with('protected resource relation event types')->with([true, false]);

test('it rejects converting a manual event into an automatically managed resource event', function (JobApplicationEventType $type) {
    $application = createEventRelationManagerApplication();
    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Manual note',
    ]);
    $original = $event->refresh()->getAttributes();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(TestAction::make('edit')->table($event), data: [
            'type' => $type->value,
        ])
        ->assertHasFormErrors(['type']);

    expect($event->refresh()->getAttributes())->toBe($original);
})->with('protected resource relation event types');

test('it prevents selecting protected resource events for bulk deletion', function (JobApplicationEventType $type) {
    $application = createEventRelationManagerApplication();
    $protected = createProtectedRelationManagerEvent($application, $type);
    $manual = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Manual note',
    ]);

    $component = Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ]);

    $table = $component->instance()->getTable();

    expect($table->isRecordSelectable($protected))->toBeFalse()
        ->and($table->isRecordSelectable($manual))->toBeTrue();
})->with('protected resource relation event types');

test('it permits bulk deletion of manual events without deleting protected resource events', function (JobApplicationEventType $type) {
    $application = createEventRelationManagerApplication();
    $protected = createProtectedRelationManagerEvent($application, $type);
    $manual = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Manual note',
    ]);

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->selectTableRecords([$manual])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertHasNoFormErrors();

    expect($application->events()->whereKey($manual->getKey())->exists())->toBeFalse()
        ->and($application->events()->whereKey($protected->getKey())->exists())->toBeTrue();
})->with('protected resource relation event types');

test('it creates events before application creation through the form', function (
    JobApplicationEventType $type,
    ?CommunicationChannel $channel,
) {
    $application = createEventRelationManagerApplication();

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'occurred_at' => '2026-12-14 10:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => null,
        ])
        ->fillForm([
            'type' => $type->value,
            'title' => 'Historical application activity',
            'communication_channel' => $channel?->value,
            'status_to' => ApplicationStatus::Sent->value,
            'next_action_at' => '2026-12-20',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->type)
        ->toBe($type)
        ->and($event->communication_channel)
        ->toBe($channel)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-12-14 10:00:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-12-15 10:00:00')
        ->and($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'manual note' => [
        JobApplicationEventType::ManualNote,
        null,
    ],
    'communication sent' => [
        JobApplicationEventType::CommunicationSent,
        CommunicationChannel::Email,
    ],
    'communication received' => [
        JobApplicationEventType::CommunicationReceived,
        CommunicationChannel::Linkedin,
    ],
    'inquiry sent' => [
        JobApplicationEventType::InquirySent,
        CommunicationChannel::Email,
    ],
    'response received' => [
        JobApplicationEventType::ResponseReceived,
        CommunicationChannel::Linkedin,
    ],
    'follow up sent' => [
        JobApplicationEventType::FollowUpSent,
        CommunicationChannel::Email,
    ],
]);

test('it allows moving an existing event before application creation through the form', function () {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => now(),
        'title' => 'Initial recruiter contact',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();
    $originalCreatedAt = $event->created_at->toDateTimeString();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->mountAction(TestAction::make('edit')->table($event))
        ->fillForm([
            'occurred_at' => '2026-12-14 10:00:00',
        ])
        ->assertActionDataSet([
            'status_from' => null,
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-12-14 10:00:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe($originalCreatedAt)
        ->and($event->status_from)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it rejects future effective dates when creating an event through the form', function (
    string $occurredAt,
) {
    $application = createEventRelationManagerApplication();

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'type' => JobApplicationEventType::ManualNote->value,
                'occurred_at' => $occurredAt,
                'title' => 'Invalid future event',
            ],
        )
        ->assertHasFormErrors(['occurred_at']);

    expect($application->events()->count('*'))
        ->toBe(0)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'future time on the same day' => '2026-12-15 11:00:00',
    'future day' => '2026-12-16 10:00:00',
]);

test('it rejects future effective dates when editing an event through the form', function (
    string $occurredAt,
) {
    $application = createEventRelationManagerApplication();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Existing application event',
    ]);

    $originalEventAttributes = $event->refresh()->getAttributes();
    $originalApplicationAttributes = $application->refresh()->getAttributes();

    Livewire::test(EventsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => EditJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($event),
            data: [
                'occurred_at' => $occurredAt,
            ],
        )
        ->assertHasFormErrors(['occurred_at']);

    expect($event->refresh()->getAttributes())
        ->toBe($originalEventAttributes)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplicationAttributes);
})->with([
    'future time on the same day' => '2026-12-15 11:00:00',
    'future day' => '2026-12-16 10:00:00',
]);
