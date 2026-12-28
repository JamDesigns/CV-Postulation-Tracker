<?php

use App\Enums\ApplicationRejectionReason;
use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\JobApplications\Pages\ListJobApplications;
use App\Models\Contact;
use App\Models\CvVersion;
use App\Models\InterviewEvent;
use App\Models\JobApplication;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\withExceptionHandling;
use function Pest\Laravel\withoutExceptionHandling;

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
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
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

test('register communication stores follow up details without changing application status', function (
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
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::FollowUpSent->value,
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

test('unified communication action is available for every application status', function (
    ApplicationStatus $status,
) {
    $application = createQuickActionApplication(
        'Communication Visibility Company',
        $status,
    );

    Livewire::test(ListJobApplications::class)
        ->assertActionVisible(
            TestAction::make('registerCommunication')->table($application),
        )
        ->assertActionDoesNotExist(
            TestAction::make('markFollowUpSent')->table($application),
        );
})->with(ApplicationStatus::cases());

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

dataset('transactional quick application actions', [
    'register communication' => [
        'registerCommunication',
        ApplicationStatus::Sent,
        ApplicationStatus::Sent,
    ],
    'mark as sent' => [
        'markAsSent',
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
    ],
    'mark as technical test' => [
        'markAsTechnicalTest',
        ApplicationStatus::Responded,
        ApplicationStatus::TechnicalTest,
    ],
    'pause application' => [
        'pauseApplication',
        ApplicationStatus::Sent,
        ApplicationStatus::Paused,
    ],
    'reject application' => [
        'rejectApplication',
        ApplicationStatus::Sent,
        ApplicationStatus::Rejected,
    ],
    'mark as hired' => [
        'markAsHired',
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::Hired,
    ],
    'reopen application' => [
        'reopenApplication',
        ApplicationStatus::Paused,
        ApplicationStatus::Sent,
    ],
]);

function transactionalQuickActionData(string $actionName): array
{
    $followUpData = [
        'next_step' => 'Updated next step',
        'next_action_at' => '2026-09-25',
    ];

    $communicationData = [
        'communication_channel' => CommunicationChannel::Email->value,
        'communication_detail' => 'Transactional communication test.',
    ];

    $notesData = [
        'notes_to_append' => 'Transactional action notes.',
    ];

    return match ($actionName) {
        'registerCommunication' => [
            ...$followUpData,
            ...$communicationData,
            'communication_type' => JobApplicationEventType::CommunicationReceived->value,
        ],
        'markAsSent' => [],
        'markAsTechnicalTest' => [
            ...$followUpData,
            ...$communicationData,
            ...$notesData,
        ],
        'pauseApplication' => [
            ...$followUpData,
            ...$notesData,
        ],
        'rejectApplication' => [
            ...$notesData,
            'rejection_reason' => ApplicationRejectionReason::cases()[0]->value,
        ],
        'markAsHired' => $notesData,
        'reopenApplication' => [
            ...$followUpData,
            ...$notesData,
            'status_to' => ApplicationStatus::Sent->value,
        ],
    };
}

test('it rolls back quick action changes when event insertion fails', function (
    string $actionName,
    ApplicationStatus $source,
    ApplicationStatus $destination,
) {
    $application = createQuickActionApplication(
        'Transactional Quick Action Company',
        $source,
        $source === ApplicationStatus::Pending
            ? null
            : '2026-09-10',
    );

    $cvVersion = CvVersion::query()->create([
        'name' => 'Transactional Quick Action CV',
        'language' => 'spanish',
    ]);

    $application->forceFill([
        'cv_version_id' => $cvVersion->id,
        'next_step' => 'Original next step',
        'next_action_at' => '2026-09-18',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $originalEvents = $application->events()
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

    $action = TestAction::make($actionName)
        ->table($application);

    $component = Livewire::test(ListJobApplications::class)
        ->assertActionVisible($action);

    withoutExceptionHandling();

    $applicationId = (int) $application->getKey();

    DB::unprepared(
        <<<SQL
        CREATE TEMP TRIGGER fail_quick_action_event_insert
        BEFORE INSERT ON job_application_events
        WHEN NEW.job_application_id = {$applicationId}
        BEGIN
            SELECT RAISE(
                ABORT,
                'Simulated quick action event insertion failure.'
            );
        END;
        SQL,
    );

    try {
        expect(fn () => $component->callAction(
            $action,
            data: transactionalQuickActionData($actionName),
        ))->toThrow(
            QueryException::class,
            'Simulated quick action event insertion failure.',
        );

        expect($application->refresh()->getAttributes())
            ->toBe($originalAttributes)
            ->and($application->status)
            ->toBe($source)
            ->and(
                $application->events()
                    ->orderBy('id', 'asc')
                    ->get()
                    ->toArray(),
            )
            ->toBe($originalEvents);
    } finally {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS fail_quick_action_event_insert',
        );
    }

    withExceptionHandling();

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make($actionName)->table($application),
            data: transactionalQuickActionData($actionName),
        )
        ->assertHasNoFormErrors();

    expect($application->refresh()->status)
        ->toBe($destination)
        ->and($application->events()->count('*'))
        ->toBe(count($originalEvents) + 1);
})->with('transactional quick application actions');

dataset('stale communication follow up fields', [
    'changed status' => [
        ['status' => ApplicationStatus::Responded],
    ],
    'changed next step' => [
        ['next_step' => 'Externally updated next step'],
    ],
    'changed next action date' => [
        ['next_action_at' => '2026-09-28'],
    ],
]);

test('register communication rejects stale follow up data without overwriting newer changes', function (
    array $externalChanges,
) {
    $application = createQuickActionApplication(
        'Stale Communication Company',
        ApplicationStatus::Sent,
        '2026-09-10',
    );

    $application->forceFill([
        'next_step' => 'Original next step',
        'next_action_at' => '2026-09-18',
    ])->save();

    $action = TestAction::make('registerCommunication')
        ->table($application);

    $component = Livewire::test(ListJobApplications::class)
        ->mountAction($action);

    $externalApplication = JobApplication::query()
        ->findOrFail($application->getKey());

    $externalApplication->forceFill($externalChanges)->save();

    $expectedAttributes = $externalApplication
        ->refresh()
        ->getAttributes();

    $component
        ->fillForm(
            transactionalQuickActionData('registerCommunication'),
        )
        ->callMountedAction();

    $component->assertHasErrors(['next_step']);

    $component->assertNotified(
        __('job-applications.validation.stale_follow_up'),
    );

    expect($component->instance()->getErrorBag()->first('next_step'))
        ->toBe(__('job-applications.validation.stale_follow_up'));

    expect($application->refresh()->getAttributes())
        ->toBe($expectedAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with('stale communication follow up fields');

dataset('quick actions with communication contacts', [
    'register communication' => ['registerCommunication'],
    'mark as technical test' => ['markAsTechnicalTest'],
]);

test('communication quick actions reject contacts not attached to the application', function (
    string $actionName,
) {
    $application = createQuickActionApplication(
        'Invalid Communication Contact Company',
        ApplicationStatus::Sent,
        '2026-09-10',
    );

    $application->forceFill([
        'next_step' => 'Original next step',
        'next_action_at' => '2026-09-18',
    ])->save();

    $contact = createQuickActionContact(
        'Detached Communication Contact',
    );

    $application->contacts()->attach($contact->id, [
        'is_primary' => true,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $action = TestAction::make($actionName)
        ->table($application);

    $component = Livewire::test(ListJobApplications::class)
        ->mountAction($action);

    $component->fillForm([
        ...transactionalQuickActionData($actionName),
        'contact_id' => $contact->id,
    ]);

    $application->contacts()->detach($contact->id);

    $component
        ->callMountedAction()
        ->assertHasFormErrors(['contact_id']);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0)
        ->and($application->contacts()->count('*'))
        ->toBe(0)
        ->and(Contact::query()->whereKey($contact->id)->exists())
        ->toBeTrue();
})->with('quick actions with communication contacts');

test('mark as technical test rolls back changes when the current date precedes application creation', function () {
    $application = createQuickActionApplication(
        'Invalid Quick Action Event Date Company',
        ApplicationStatus::Sent,
        '2026-09-10',
    );

    $application->forceFill([
        'created_at' => '2026-09-14 10:00:00',
        'next_step' => 'Original next step',
        'next_action_at' => '2026-09-18',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $component = Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('markAsTechnicalTest')->table($application),
            data: transactionalQuickActionData('markAsTechnicalTest'),
        );

    $component->assertHasErrors(['occurred_at']);

    $component->assertNotified(
        __('job-application-events.validation.occurred_at_min_date'),
    );

    expect($component->instance()->getErrorBag()->first('occurred_at'))
        ->toBe(__('job-application-events.validation.occurred_at_min_date'));

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('register communication defaults to received without selecting a channel or destination status', function () {
    $application = createQuickActionApplication(
        'Communication Defaults Company',
        ApplicationStatus::Sent,
    );

    $application->forceFill([
        'next_step' => 'Original next step',
        'next_action_at' => '2026-09-18',
    ])->save();

    Livewire::test(ListJobApplications::class)
        ->mountAction(
            TestAction::make('registerCommunication')->table($application),
        )
        ->assertActionDataSet([
            'communication_type' => JobApplicationEventType::CommunicationReceived->value,
            'communication_channel' => null,
            'occurred_at' => null,
            'status_to' => null,
            'next_step' => 'Original next step',
            'next_action_at' => '2026-09-18',
        ]);
});

dataset('quick action communication types', [
    JobApplicationEventType::CommunicationReceived,
    JobApplicationEventType::CommunicationSent,
    JobApplicationEventType::InquirySent,
    JobApplicationEventType::ResponseReceived,
    JobApplicationEventType::FollowUpSent,
]);

test('register communication supports every communication type without automatic status transitions', function (
    JobApplicationEventType $type,
) {
    $application = createQuickActionApplication(
        'Unified Communication Type Company',
        ApplicationStatus::Sent,
        '2026-09-10',
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => $type->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Communication content.',
                'next_step' => 'Wait for feedback',
                'next_action_at' => '2026-09-20',
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($application->refresh()->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->type)
        ->toBe($type)
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-09-13 10:00:00');
})->with('quick action communication types');

test('register communication requires a communication channel', function () {
    $application = createQuickActionApplication(
        'Missing Communication Channel Company',
        ApplicationStatus::Sent,
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => null,
                'communication_detail' => 'Communication without a channel.',
            ],
        )
        ->assertHasFormErrors([
            'communication_channel' => 'required',
        ]);

    expect($application->events()->count('*'))->toBe(0);
});

test('register communication requires communication content', function () {
    $application = createQuickActionApplication(
        'Missing Communication Content Company',
        ApplicationStatus::Sent,
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => null,
            ],
        )
        ->assertHasFormErrors([
            'communication_detail' => 'required',
        ]);

    expect($application->events()->count('*'))->toBe(0);
});

test('register communication applies an explicitly selected destination status', function (
    ApplicationStatus $destination,
) {
    $application = createQuickActionApplication(
        'Explicit Communication Transition Company',
        ApplicationStatus::Sent,
        '2026-09-10',
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::ResponseReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Selection process update.',
                'status_to' => $destination->value,
                'next_step' => 'Prepare the next stage',
                'next_action_at' => '2026-09-20',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()->sole();

    expect($application->status)
        ->toBe($destination)
        ->and($application->next_step)
        ->toBe('Prepare the next stage')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-20')
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBe($destination);
})->with([
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
]);

test('register communication rejects unsupported destination statuses', function (
    ApplicationStatus $destination,
) {
    $application = createQuickActionApplication(
        'Invalid Communication Transition Company',
        ApplicationStatus::Sent,
    );

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::ResponseReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Invalid status transition.',
                'status_to' => $destination->value,
            ],
        )
        ->assertHasFormErrors(['status_to']);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
    ApplicationStatus::FollowUpSent,
]);

test('register communication preserves an explicitly supplied effective date and time', function () {
    $application = createQuickActionApplication(
        'Effective Communication Date Company',
        ApplicationStatus::Sent,
    );

    Carbon::setTestNow('2026-09-16 15:30:00');

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Previously received communication.',
                'occurred_at' => '2026-09-14 11:25:00',
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->occurred_at?->toDateTimeString())
        ->toBe('2026-09-14 11:25:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-09-16 15:30:00');
});

test('register communication rejects a future effective date', function () {
    $application = createQuickActionApplication(
        'Future Communication Date Company',
        ApplicationStatus::Sent,
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Invalid future communication.',
                'occurred_at' => '2026-09-14 10:00:00',
            ],
        )
        ->assertHasErrors();

    expect($application->events()->count('*'))->toBe(0);
});

test('register communication preserves current follow up when recording historical activity', function () {
    $application = createQuickActionApplication(
        'Historical Communication Company',
        ApplicationStatus::Sent,
    );

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-09-16 10:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Interview scheduled',
        'status_to' => ApplicationStatus::Interview,
    ]);

    $application->forceFill([
        'next_step' => 'Prepare interview',
        'next_action_at' => '2026-09-22',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Historical communication.',
                'occurred_at' => '2026-09-14 12:00:00',
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()
        ->where(
            'type',
            JobApplicationEventType::CommunicationReceived->value,
        )
        ->sole();

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull();
});

test('register communication records terminal application activity without restoring follow up', function (
    ApplicationStatus $status,
) {
    $application = createQuickActionApplication(
        'Terminal Communication Company',
        $status,
    );

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Communication after the process ended.',
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($event->status_from)
        ->toBe($status)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull();
})->with([
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('register communication updates paused application follow up without reopening it', function () {
    $application = createQuickActionApplication(
        'Paused Communication Company',
        ApplicationStatus::Paused,
    );

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'The process remains paused.',
                'next_step' => 'Review paused application',
                'next_action_at' => '2026-09-30',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()->sole();

    expect($application->status)
        ->toBe(ApplicationStatus::Paused)
        ->and($application->next_step)
        ->toBe('Review paused application')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-09-30')
        ->and($event->status_to)
        ->toBeNull();
});

test('register communication does not automatically assign the primary contact', function () {
    $application = createQuickActionApplication(
        'Optional Communication Contact Company',
        ApplicationStatus::Sent,
    );

    $contact = createQuickActionContact('Primary Recruiter');

    $application->contacts()->attach($contact->id, [
        'is_primary' => true,
    ]);

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                'communication_channel' => CommunicationChannel::Email->value,
                'communication_detail' => 'Communication without an identified contact.',
                'contact_id' => null,
            ],
        )
        ->assertHasNoFormErrors();

    expect($application->events()->sole()->contact_id)
        ->toBeNull();
});

function quickInterviewData(InterviewSchedulingType $type = InterviewSchedulingType::Scheduled): array
{
    return [
        'scheduling_type' => $type->value,
        'interview_type' => InterviewType::Hr->value,
        'interview_modality' => ($type === InterviewSchedulingType::Scheduled
            ? InterviewModality::VideoCall : InterviewModality::Digital)->value,
        'received_at' => '2026-09-13 09:00:00',
        'interview_at' => $type === InterviewSchedulingType::Scheduled ? '2026-09-22 10:00:00' : null,
        'deadline_at' => $type === InterviewSchedulingType::Asynchronous ? '2026-09-23 23:59:00' : null,
        'platform' => 'Test platform',
        'meeting_url' => 'https://example.com/interview',
        'notes' => 'Interview instructions.',
    ];
}

test('register interview is only visible for active supported application statuses', function (ApplicationStatus $status) {
    $application = createQuickActionApplication('Interview Visibility Company', $status);
    $component = Livewire::test(ListJobApplications::class);
    $action = TestAction::make('registerInterview')->table($application);

    if (in_array($status, [
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
    ], true)) {
        $component->assertActionVisible($action);
    } else {
        $component->assertActionHidden($action);
    }
})->with(ApplicationStatus::cases());

test('register interview persists planning history and application follow up', function (InterviewSchedulingType $type) {
    $application = createQuickActionApplication('Quick Interview Company', ApplicationStatus::Responded);
    $data = quickInterviewData($type);

    Livewire::test(ListJobApplications::class)
        ->callAction(TestAction::make('registerInterview')->table($application), data: $data)
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();
    $history = $interview->history()->sole();
    $event = $application->events()->sole();
    $application->refresh();

    expect($interview->scheduling_type)->toBe($type)
        ->and($interview->status)->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)->toBe(InterviewResult::Pending)
        ->and($interview->received_at?->toDateTimeString())->toBe($data['received_at'])
        ->and($interview->interview_at?->toDateTimeString())->toBe($data['interview_at'])
        ->and($interview->deadline_at?->toDateTimeString())->toBe($data['deadline_at'])
        ->and($interview->platform)->toBe($data['platform'])
        ->and($interview->meeting_url)->toBe($data['meeting_url'])
        ->and($interview->notes)->toBe($data['notes'])
        ->and($history->type)->toBe(InterviewEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())->toBe($data['received_at'])
        ->and($event->type)->toBe($type === InterviewSchedulingType::Scheduled
            ? JobApplicationEventType::InterviewScheduled : JobApplicationEventType::InterviewRegistered)
        ->and($event->interview_id)->toBe($interview->getKey())
        ->and($event->occurred_at?->toDateTimeString())->toBe($data['received_at'])
        ->and($application->status)->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())->toBe($interview->getPlanningDate()?->toDateString());
})->with(InterviewSchedulingType::cases());

test('register interview requires the appropriate planning date', function (InterviewSchedulingType $type, string $field) {
    $application = createQuickActionApplication('Missing Interview Date Company', ApplicationStatus::Responded);
    $original = $application->refresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->callAction(TestAction::make('registerInterview')->table($application), data: [
            ...quickInterviewData($type),
            $field => null,
        ])
        ->assertHasFormErrors([$field]);

    expect($application->refresh()->getAttributes())->toBe($original)
        ->and($application->interviews()->count('*'))->toBe(0)
        ->and($application->events()->count('*'))->toBe(0);
})->with([
    [InterviewSchedulingType::Scheduled, 'interview_at'],
    [InterviewSchedulingType::Asynchronous, 'deadline_at'],
]);

test('register interview preserves independent follow up', function (ApplicationStatus $status) {
    $application = createQuickActionApplication('Independent Interview Follow Up Company', $status);
    $application->forceFill([
        'next_step' => 'Independent selection activity',
        'next_action_at' => '2026-09-19',
    ])->save();

    Livewire::test(ListJobApplications::class)
        ->callAction(TestAction::make('registerInterview')->table($application), data: quickInterviewData())
        ->assertHasNoFormErrors();

    expect($application->refresh()->status)->toBe($status)
        ->and($application->next_step)->toBe('Independent selection activity')
        ->and($application->next_action_at?->toDateString())->toBe('2026-09-19')
        ->and($application->follow_up_interview_id)->toBeNull()
        ->and($application->interviews()->count('*'))->toBe(1)
        ->and($application->events()->count('*'))->toBe(1);
})->with([ApplicationStatus::Responded, ApplicationStatus::TechnicalTest]);

test('independent quick actions release interview follow up ownership', function (string $actionName, ApplicationStatus $destination) {
    $application = createQuickActionApplication('Quick Interview Ownership Company', ApplicationStatus::Interview);
    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'received_at' => now(),
        'interview_at' => '2026-09-22 10:00:00',
    ]);
    $application->saveInterviewFollowUp($interview, ApplicationStatus::Interview, ApplicationStatus::Interview->nextStep(), '2026-09-22');

    Livewire::test(ListJobApplications::class)
        ->callAction(TestAction::make($actionName)->table($application), data: transactionalQuickActionData($actionName))
        ->assertHasNoFormErrors();

    expect($application->refresh()->status)->toBe($destination)
        ->and($application->follow_up_interview_id)->toBeNull()
        ->and($interview->refresh()->status)->toBe(InterviewStatus::Confirmed)
        ->and($application->events()->count('*'))->toBe(1);
})->with([
    ['registerCommunication', ApplicationStatus::Interview],
    ['markAsTechnicalTest', ApplicationStatus::TechnicalTest],
    ['pauseApplication', ApplicationStatus::Paused],
    ['rejectApplication', ApplicationStatus::Rejected],
    ['markAsHired', ApplicationStatus::Hired],
]);

test('register interview rolls back all changes when general event insertion fails', function () {
    $application = createQuickActionApplication('Transactional Interview Company', ApplicationStatus::Responded);
    $original = $application->refresh()->getAttributes();
    $component = Livewire::test(ListJobApplications::class);
    withoutExceptionHandling();

    DB::unprepared(<<<'SQL'
        CREATE TEMP TRIGGER fail_quick_interview_event_insert
        BEFORE INSERT ON job_application_events
        BEGIN
            SELECT RAISE(ABORT, 'Simulated interview event insertion failure.');
        END;
        SQL);

    try {
        expect(fn () => $component->callAction(
            TestAction::make('registerInterview')->table($application),
            data: quickInterviewData(),
        ))->toThrow(QueryException::class, 'Simulated interview event insertion failure.');

        expect($application->refresh()->getAttributes())->toBe($original)
            ->and($application->interviews()->count('*'))->toBe(0)
            ->and($application->events()->count('*'))->toBe(0)
            ->and(InterviewEvent::query()->count('*'))->toBe(0);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS fail_quick_interview_event_insert');
        withExceptionHandling();
    }
});

test('register communication accepts effective dates before application creation', function (
    JobApplicationEventType $type,
) {
    $application = createQuickActionApplication(
        'Historical Communication Registration Company',
        ApplicationStatus::Responded,
    );

    $application->forceFill([
        'next_step' => 'Review job offer',
        'next_action_at' => '2026-09-18',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerCommunication')->table($application),
            data: [
                'communication_type' => $type->value,
                'communication_channel' => CommunicationChannel::Linkedin->value,
                'communication_detail' => 'Communication before application registration.',
                'occurred_at' => '2026-09-12 11:25:00',
            ],
        )
        ->assertHasNoFormErrors();

    $event = $application->events()->sole();

    expect($event->type)
        ->toBe($type)
        ->and($event->communication_channel)
        ->toBe(CommunicationChannel::Linkedin)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-09-12 11:25:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-09-13 10:00:00')
        ->and($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    JobApplicationEventType::CommunicationReceived,
    JobApplicationEventType::CommunicationSent,
    JobApplicationEventType::InquirySent,
    JobApplicationEventType::ResponseReceived,
    JobApplicationEventType::FollowUpSent,
]);

test('register communication updates follow up visibility according to the effective date', function () {
    $application = createQuickActionApplication(
        'Historical Communication Visibility Company',
        ApplicationStatus::Sent,
    );

    Livewire::test(ListJobApplications::class)
        ->mountAction(
            TestAction::make('registerCommunication')->table($application),
        )
        ->assertFormFieldIsVisible('status_to')
        ->assertFormFieldIsVisible('next_step')
        ->assertFormFieldIsVisible('next_action_at')
        ->fillForm([
            'status_to' => ApplicationStatus::Responded->value,
        ])
        ->fillForm([
            'occurred_at' => '2026-09-12 10:00:00',
        ])
        ->assertFormFieldIsHidden('status_to')
        ->assertFormFieldIsHidden('next_step')
        ->assertFormFieldIsHidden('next_action_at')
        ->assertActionDataSet([
            'status_to' => null,
        ])
        ->fillForm([
            'occurred_at' => '2026-09-13 10:00:00',
        ])
        ->assertFormFieldIsVisible('status_to')
        ->assertFormFieldIsVisible('next_step')
        ->assertFormFieldIsVisible('next_action_at');
});

test('register communication preserves recruiter messages received before identifying the job offer', function () {
    $application = createQuickActionApplication(
        'Recruiter Offer Identification Company',
        ApplicationStatus::Responded,
    );

    $application->forceFill([
        'next_step' => 'Review identified job offer',
        'next_action_at' => '2026-09-18',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $communications = [
        [
            'occurred_at' => '2026-09-13 09:00:00',
            'communication_detail' => 'Recruiter identifies the specific job offer.',
        ],
        [
            'occurred_at' => '2026-09-12 15:30:00',
            'communication_detail' => 'Initial recruiter contact without specific job offer details.',
        ],
    ];

    foreach ($communications as $communication) {
        Livewire::test(ListJobApplications::class)
            ->callAction(
                TestAction::make('registerCommunication')->table($application),
                data: [
                    'communication_type' => JobApplicationEventType::CommunicationReceived->value,
                    'communication_channel' => CommunicationChannel::Linkedin->value,
                    ...$communication,
                ],
            )
            ->assertHasNoFormErrors();
    }

    $events = $application->events()
        ->orderBy('occurred_at')
        ->get();

    expect($events)
        ->toHaveCount(2)
        ->and($events[0]->occurred_at?->toDateTimeString())
        ->toBe('2026-09-12 15:30:00')
        ->and($events[0]->body)
        ->toBe('Initial recruiter contact without specific job offer details.')
        ->and($events[0]->status_from)
        ->toBeNull()
        ->and($events[1]->occurred_at?->toDateTimeString())
        ->toBe('2026-09-13 09:00:00')
        ->and($events[1]->body)
        ->toBe('Recruiter identifies the specific job offer.')
        ->and($events[1]->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('register interview accepts reception before application creation', function (
    InterviewSchedulingType $type,
) {
    $application = createQuickActionApplication(
        'Historical Quick Interview Company',
        ApplicationStatus::Responded,
    );

    $data = array_replace(quickInterviewData($type), [
        'received_at' => '2026-09-12 09:00:00',
    ]);

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerInterview')->table($application),
            data: $data,
        )
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();
    $history = $interview->history()->sole();
    $event = $application->events()->sole();

    expect($interview->scheduling_type)
        ->toBe($type)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->received_at?->toDateTimeString())
        ->toBe('2026-09-12 09:00:00')
        ->and($interview->created_at?->toDateTimeString())
        ->toBe('2026-09-13 10:00:00')
        ->and($history->type)
        ->toBe(InterviewEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-09-12 09:00:00')
        ->and($event->type)
        ->toBe($type === InterviewSchedulingType::Scheduled
            ? JobApplicationEventType::InterviewScheduled
            : JobApplicationEventType::InterviewRegistered)
        ->and($event->interview_id)
        ->toBe($interview->getKey())
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-09-12 09:00:00')
        ->and($application->refresh()->created_at?->toDateTimeString())
        ->toBe('2026-09-13 10:00:00')
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($interview->getPlanningDate()?->toDateString());
})->with(InterviewSchedulingType::cases());

test('register technical assessment accepts reception before application creation', function (
    TechnicalAssessmentType $type,
) {
    $application = createQuickActionApplication(
        'Historical Quick Assessment Company',
        ApplicationStatus::Responded,
    );

    $planningData = $type === TechnicalAssessmentType::Live
        ? [
            'modality' => TechnicalAssessmentModality::cases()[0]->value,
            'scheduled_at' => '2026-09-22 10:00:00',
        ]
        : [
            'deadline_at' => '2026-09-23 23:59:00',
        ];

    Livewire::test(ListJobApplications::class)
        ->callAction(
            TestAction::make('registerTechnicalAssessment')->table($application),
            data: [
                'test_type' => $type->value,
                'direction' => TechnicalAssessmentDirection::Received->value,
                'received_at' => '2026-09-12 09:00:00',
                'source_url' => 'https://example.com/assessment',
                'notes' => 'Assessment received before application registration.',
                ...$planningData,
            ],
        )
        ->assertHasNoFormErrors();

    $assessment = $application->technicalAssessments()->sole();
    $history = $assessment->history()->sole();
    $event = $application->events()->sole();

    expect($assessment->test_type)
        ->toBe($type)
        ->and($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->received_at?->toDateTimeString())
        ->toBe('2026-09-12 09:00:00')
        ->and($assessment->created_at?->toDateTimeString())
        ->toBe('2026-09-13 10:00:00')
        ->and($history->type)
        ->toBe(TechnicalAssessmentEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-09-12 09:00:00')
        ->and($event->type)
        ->toBe(JobApplicationEventType::TechnicalAssessmentRegistered)
        ->and($event->technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-09-12 09:00:00')
        ->and($application->refresh()->created_at?->toDateTimeString())
        ->toBe('2026-09-13 10:00:00')
        ->and($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($assessment->getPlanningDate()?->toDateString());
})->with(TechnicalAssessmentType::cases());
