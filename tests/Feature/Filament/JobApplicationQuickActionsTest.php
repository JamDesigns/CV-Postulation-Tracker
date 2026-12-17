<?php

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\JobApplicationEventType;
use App\Filament\Resources\JobApplications\Pages\ListJobApplications;
use App\Models\Contact;
use App\Models\CvVersion;
use App\Models\JobApplication;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user);

    Carbon::setTestNow('2026-09-13 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createQuickActionApplication(
    string $company,
    ApplicationStatus $status = ApplicationStatus::Pending,
    ?string $sentAt = null,
): JobApplication {
    $attributes = [
        'company_id' => companyId($company),
        'job_title' => 'Full Stack Developer',
        'sent_at' => $sentAt,
    ];

    if ($status->isLegacy()) {
        return createLegacyApplication($attributes);
    }

    return JobApplication::query()->create([
        ...$attributes,
        'status' => $status,
    ]);
}

function createQuickActionContact(string $name): Contact
{
    return Contact::query()->create([
        'name' => $name,
    ]);
}

test('register communication creates a received communication without changing application status', function () {
    $application = createQuickActionApplication(
        'Generic Communication Company',
        ApplicationStatus::Pending,
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_direction' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'We have received your message and will review it shortly.',
                'next_step' => 'Wait for the recruiter response',
                'next_action_at' => '2026-09-17',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()
        ->latest('id')
        ->firstOrFail();

    expect($application->status)
        ->toBe(ApplicationStatus::Pending)
        ->and($application->next_step)
        ->toBe('Wait for the recruiter response')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-17')
        ->and($event->type)
        ->toBe(JobApplicationEventType::CommunicationReceived)
        ->and($event->communication_channel)
        ->toBe(CommunicationChannel::Email)
        ->and($event->contact_id)
        ->toBeNull()
        ->and($event->body)
        ->toBe('We have received your message and will review it shortly.')
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Pending)
        ->and($event->status_to)
        ->toBeNull();
});

test('mark as technical test stores communication details and changes application status', function () {
    $application = createQuickActionApplication(
        'Technical Test Company',
        ApplicationStatus::Responded,
        '2026-09-10',
    );

    $contact = createQuickActionContact('Technical Recruiter');

    $application->contacts()->attach($contact->id, [
        'is_primary' => true,
    ]);

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('markAsTechnicalTest')->table($application),
            data: [
                'contact_id' => $contact->id,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'We are sending you the technical test. Please complete it before the deadline.',
                'next_step' => 'Complete the technical test',
                'next_action_at' => '2026-09-20',
                'notes_to_append' => 'Repository access received.',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()
        ->latest('id')
        ->firstOrFail();

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->next_step)
        ->toBe('Complete the technical test')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-20')
        ->and($event->type)
        ->toBe(JobApplicationEventType::TechnicalTest)
        ->and($event->contact_id)
        ->toBe($contact->id)
        ->and($event->communication_channel)
        ->toBe(CommunicationChannel::Email)
        ->and($event->body)
        ->toBe(
            "We are sending you the technical test. Please complete it before the deadline.\n\nRepository access received.",
        )
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::TechnicalTest);
});

test('mark follow up sent stores communication details without changing application status', function (
    ApplicationStatus $status,
) {
    $application = createQuickActionApplication(
        'Follow Up Company',
        $status,
        '2026-09-10',
    );

    $contact = createQuickActionContact('Recruiter');

    $application->contacts()->attach($contact->id, [
        'is_primary' => true,
    ]);

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('markFollowUpSent')->table($application),
            data: [
                'contact_id' => $contact->id,
                'communication_channel' => CommunicationChannel::Linkedin->value,
                'communication_detail' => 'Hello, I wanted to follow up on the status of the selection process.',
                'next_step' => 'Wait for follow-up response',
                'next_action_at' => '2026-09-21',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()
        ->latest('id')
        ->firstOrFail();

    expect($application->status)
        ->toBe($status)
        ->and($application->next_step)
        ->toBe('Wait for follow-up response')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-21')
        ->and($application->sent_at?->toDateString())
        ->toBe('2026-09-10')
        ->and($event->type)
        ->toBe(JobApplicationEventType::FollowUpSent)
        ->and($event->contact_id)
        ->toBe($contact->id)
        ->and($event->communication_channel)
        ->toBe(CommunicationChannel::Linkedin)
        ->and($event->body)
        ->toBe('Hello, I wanted to follow up on the status of the selection process.')
        ->and($event->status_from)
        ->toBe($status)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at?->toDateString())
        ->toBe('2026-09-21')
        ->and($application->events()->count('*'))
        ->toBe(1);
})->with([
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
]);

test('mark follow up sent is hidden for unsupported application statuses', function (
    ApplicationStatus $status,
) {
    $application = createQuickActionApplication(
        'Unsupported Follow Up Company',
        $status,
    );

    Livewire::test(ListJobApplications::class)
        ->assertActionHidden(
            TestAction::make('markFollowUpSent')->table($application),
        );
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::FollowUpSent,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

dataset('application transition action visibility', [
    'pending' => [
        ApplicationStatus::Pending,
        true, true, true, false,
    ],
    'sent' => [
        ApplicationStatus::Sent,
        true, true, true, true,
    ],
    'responded' => [
        ApplicationStatus::Responded,
        true, true, true, true,
    ],
    'interview' => [
        ApplicationStatus::Interview,
        true, true, true, true,
    ],
    'technical test' => [
        ApplicationStatus::TechnicalTest,
        false, true, true, true,
    ],
    'waiting feedback' => [
        ApplicationStatus::WaitingFeedback,
        true, true, true, true,
    ],
    'legacy follow up sent' => [
        ApplicationStatus::FollowUpSent,
        false, false, false, false,
    ],
    'paused' => [
        ApplicationStatus::Paused,
        false, false, true, false,
    ],
    'rejected' => [
        ApplicationStatus::Rejected,
        false, false, false, false,
    ],
    'hired' => [
        ApplicationStatus::Hired,
        false, false, false, false,
    ],
]);

test('application transition actions are only visible for supported statuses', function (
    ApplicationStatus $status,
    bool $technicalTest,
    bool $pause,
    bool $reject,
    bool $hired,
) {
    $application = createQuickActionApplication(
        'Application Transition Visibility Company',
        $status,
    );

    $component = Livewire::test(ListJobApplications::class);

    $actions = [
        'markAsTechnicalTest' => $technicalTest,
        'pauseApplication' => $pause,
        'rejectApplication' => $reject,
        'markAsHired' => $hired,
    ];

    foreach ($actions as $actionName => $visible) {
        $action = TestAction::make($actionName)
            ->table($application);

        if ($visible) {
            $component->assertActionVisible($action);
        } else {
            $component->assertActionHidden($action);
        }
    }
})->with('application transition action visibility');

test('reopen application is only visible for paused or rejected applications', function (
    ApplicationStatus $status,
) {
    $application = createQuickActionApplication(
        'Reopen Visibility Company',
        $status,
    );

    $component = Livewire::test(ListJobApplications::class);

    $action = TestAction::make('reopenApplication')
        ->table($application);

    if (in_array($status, [
        ApplicationStatus::Paused,
        ApplicationStatus::Rejected,
    ], true)) {
        $component->assertActionVisible($action);
    } else {
        $component->assertActionHidden($action);
    }
})->with(ApplicationStatus::cases());

dataset('reopen application source statuses', [
    'paused' => [ApplicationStatus::Paused],
    'rejected' => [ApplicationStatus::Rejected],
]);

dataset('valid reopen destination statuses', [
    'pending' => [ApplicationStatus::Pending],
    'sent' => [ApplicationStatus::Sent],
    'responded' => [ApplicationStatus::Responded],
    'interview' => [ApplicationStatus::Interview],
    'technical test' => [ApplicationStatus::TechnicalTest],
    'waiting feedback' => [ApplicationStatus::WaitingFeedback],
]);

dataset('invalid reopen destination statuses', [
    'legacy follow up sent' => [ApplicationStatus::FollowUpSent],
    'paused' => [ApplicationStatus::Paused],
    'rejected' => [ApplicationStatus::Rejected],
    'hired' => [ApplicationStatus::Hired],
]);

test('reopen application defaults to sent', function (
    ApplicationStatus $status,
) {
    $application = createQuickActionApplication(
        'Reopen Default Status Company',
        $status,
    );

    Livewire::test(ListJobApplications::class)
        ->mountAction(
            TestAction::make('reopenApplication')->table($application),
        )
        ->assertActionDataSet([
            'status_to' => ApplicationStatus::Sent->value,
        ]);
})->with('reopen application source statuses');

test('reopen application changes the status and creates a reopened event', function (
    ApplicationStatus $source,
    ApplicationStatus $destination,
) {
    $application = createQuickActionApplication(
        'Reopen Application Company',
        $source,
        '2026-09-10',
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('reopenApplication')->table($application),
            data: [
                'status_to' => $destination->value,
                'next_step' => 'Resume the selection process',
                'next_action_at' => '2026-09-15',
                'notes_to_append' => 'The selection process has resumed.',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()->sole();

    expect($application->status)
        ->toBe($destination)
        ->and($application->sent_at?->toDateString())
        ->toBe('2026-09-10')
        ->and($application->next_step)
        ->toBe('Resume the selection process')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-15')
        ->and($event->type)
        ->toBe(JobApplicationEventType::Reopened)
        ->and($event->status_from)
        ->toBe($source)
        ->and($event->status_to)
        ->toBe($destination)
        ->and($event->body)
        ->toBe('The selection process has resumed.')
        ->and($event->next_action_at?->toDateString())
        ->toBe('2026-09-15');
})->with('reopen application source statuses')
    ->with('valid reopen destination statuses');

test('reopen application rejects unsupported destination statuses without modifying the application', function (
    ApplicationStatus $source,
    ApplicationStatus $destination,
) {
    $application = createQuickActionApplication(
        'Invalid Reopen Destination Company',
        $source,
        '2026-09-10',
    );

    $originalAttributes = $application->fresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('reopenApplication')->table($application),
            data: [
                'status_to' => $destination->value,
                'next_step' => 'Invalid reopening attempt',
                'next_action_at' => '2026-09-15',
                'notes_to_append' => 'This change must not be persisted.',
            ],
        )
        ->assertHasFormErrors(['status_to']);

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with('reopen application source statuses')
    ->with('invalid reopen destination statuses');

test('mark as sent is only visible for pending applications with a CV version', function (
    ApplicationStatus $status,
    bool $hasCvVersion,
) {
    $application = createQuickActionApplication(
        'Initial Sending Visibility Company',
        $status,
    );

    if ($hasCvVersion) {
        $cvVersion = CvVersion::query()->create([
            'name' => 'CV Full Stack ES',
            'language' => 'spanish',
        ]);

        $application->forceFill([
            'cv_version_id' => $cvVersion->id,
        ])->save();
    }

    $component = Livewire::test(ListJobApplications::class);

    $action = TestAction::make('markAsSent')
        ->table($application);

    if ($status === ApplicationStatus::Pending && $hasCvVersion) {
        $component->assertActionVisible($action);
    } else {
        $component->assertActionHidden($action);
    }
})->with(ApplicationStatus::cases())
    ->with([true, false]);

test('mark as sent updates the application and creates an application sent event', function () {
    $application = createQuickActionApplication(
        'Initial Sending Company',
    );

    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    $application->forceFill([
        'cv_version_id' => $cvVersion->id,
    ])->save();

    $expectedNextStep = __(
        'job-applications.quick_actions.next_steps.send_follow_up',
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('markAsSent')->table($application),
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()
        ->latest('id')
        ->firstOrFail();

    expect($application->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->sent_at?->toDateString())
        ->toBe('2026-09-13')
        ->and($application->cv_version_id)
        ->toBe($cvVersion->id)
        ->and($application->next_step)
        ->toBe($expectedNextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-20')
        ->and($event->type)
        ->toBe(JobApplicationEventType::ApplicationSent)
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Pending)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->body)
        ->toBe($expectedNextStep)
        ->and($event->next_action_at?->toDateString())
        ->toBe('2026-09-20')
        ->and($application->events()->count('*'))
        ->toBe(1);
});

test('mark as sent cannot modify a pending application without a CV version', function () {
    $application = createQuickActionApplication(
        'Initial Sending Without CV Company',
    );

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->call('mountAction', 'markAsSent', [
            'record' => (string) $application->getKey(),
        ])
        ->call('callMountedAction');

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
});
