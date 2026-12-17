<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobApplicationEventType;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\EventsRelationManager;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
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
