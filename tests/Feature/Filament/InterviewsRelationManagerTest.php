<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\JobApplications\Pages\ViewJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\InterviewsRelationManager;
use App\Models\Interview;
use App\Models\InterviewEvent;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\InterviewLifecycleService;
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

function createInterviewRelationApplication(
    string $company = 'Interview Relation Company',
): JobApplication {
    return JobApplication::query()->create([
        'company_id' => companyId($company),
        'job_title' => 'Senior Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function createInterviewRelationRecord(
    JobApplication $application,
    array $overrides = [],
): Interview {
    return $application->interviews()->create(array_replace([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'interview_modality' => InterviewModality::VideoCall,
        'status' => InterviewStatus::Confirmed,
        'result' => InterviewResult::Pending,
        'received_at' => '2026-12-10 09:00:00',
        'interview_at' => '2026-12-15 11:00:00',
    ], $overrides));
}

test('the interviews relation manager only displays interviews belonging to its application', function () {
    $application = createInterviewRelationApplication();

    $otherApplication = createInterviewRelationApplication(
        'Unrelated Interview Company',
    );

    $first = createInterviewRelationRecord($application);

    $second = createInterviewRelationRecord($application, [
        'interview_type' => InterviewType::Technical,
        'interview_at' => '2026-12-17 12:00:00',
    ]);

    $unrelated = createInterviewRelationRecord($otherApplication);

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->assertCanSeeTableRecords([$first, $second])
        ->assertCanNotSeeTableRecords([$unrelated])
        ->assertCountTableRecords(2);
});

test('the interviews relation manager exposes the lifecycle columns', function () {
    $application = createInterviewRelationApplication();

    $component = Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ]);

    foreach ([
        'scheduling_type',
        'interview_at',
        'deadline_at',
        'interview_type',
        'interview_modality',
        'status',
        'result',
        'received_at',
        'started_at',
        'finished_at',
        'result_communicated_at',
        'cancelled_at',
        'platform',
    ] as $column) {
        $component->assertTableColumnExists($column);
    }
});

test('creating an interview from an application registers its lifecycle and follow up', function (
    InterviewSchedulingType $schedulingType,
    array $planningData,
    string $expectedDate,
) {
    $application = createInterviewRelationApplication();

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'scheduling_type' => $schedulingType->value,
                'interview_type' => InterviewType::Hr->value,
                'received_at' => '2026-12-10 09:30:00',
                ...$planningData,
            ],
        )
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();

    $application->refresh();

    expect($interview->job_application_id)
        ->toBe($application->getKey())
        ->and($interview->scheduling_type)
        ->toBe($schedulingType)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->getPlanningDate()?->toDateTimeString())
        ->toBe($expectedDate)
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::Registered)
        ->and($interview->events()->count('*'))
        ->toBe(1)
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe(Carbon::parse($expectedDate)->toDateString());
})->with([
    'scheduled' => [
        InterviewSchedulingType::Scheduled,
        [
            'interview_modality' => InterviewModality::VideoCall->value,
            'interview_at' => '2026-12-15 11:00:00',
        ],
        '2026-12-15 11:00:00',
    ],
    'asynchronous' => [
        InterviewSchedulingType::Asynchronous,
        [
            'interview_modality' => InterviewModality::Digital->value,
            'deadline_at' => '2026-12-18 23:59:00',
        ],
        '2026-12-18 23:59:00',
    ],
]);

test('creating an interview requires the corresponding planning date', function (
    InterviewSchedulingType $schedulingType,
    string $requiredField,
) {
    $application = createInterviewRelationApplication();

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'scheduling_type' => $schedulingType->value,
                'interview_type' => InterviewType::Hr->value,
                'interview_modality' => InterviewModality::VideoCall->value,
                'interview_at' => null,
                'deadline_at' => null,
            ],
        )
        ->assertHasFormErrors([
            $requiredField => 'required',
        ]);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with([
    'scheduled' => [
        InterviewSchedulingType::Scheduled,
        'interview_at',
    ],
    'asynchronous' => [
        InterviewSchedulingType::Asynchronous,
        'deadline_at',
    ],
]);

test('editing interview details from an application preserves lifecycle fields', function () {
    $application = createInterviewRelationApplication();

    $interview = createInterviewRelationRecord($application);

    $originalPlanningDate = $interview->getPlanningDate()?->toDateTimeString();
    $originalReceivedAt = $interview->received_at?->toDateTimeString();

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('edit')->table($interview),
            data: [
                'platform' => 'Google Meet',
                'meeting_url' => 'https://example.com/interview',
                'notes' => 'Updated interview details.',
            ],
        )
        ->assertHasNoFormErrors();

    $interview->refresh();

    expect($interview->platform)
        ->toBe('Google Meet')
        ->and($interview->meeting_url)
        ->toBe('https://example.com/interview')
        ->and($interview->notes)
        ->toBe('Updated interview details.')
        ->and($interview->job_application_id)
        ->toBe($application->getKey())
        ->and($interview->scheduling_type)
        ->toBe(InterviewSchedulingType::Scheduled)
        ->and($interview->getPlanningDate()?->toDateTimeString())
        ->toBe($originalPlanningDate)
        ->and($interview->received_at?->toDateTimeString())
        ->toBe($originalReceivedAt)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::DetailsUpdated);
});

test('rescheduling an interview from an application updates its automatic follow up', function () {
    $application = createInterviewRelationApplication();

    $interview = createInterviewRelationRecord($application);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-12-15',
    );

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('rescheduleInterview')->table($interview),
            data: [
                'interview_at' => '2026-12-17 12:00:00',
                'notes' => 'Interview rescheduled.',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();
    $interview->refresh();

    expect($interview->interview_at?->toDateTimeString())
        ->toBe('2026-12-17 12:00:00')
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::Rescheduled)
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-12-17');
});

test('completing an interview from an application updates its lifecycle and follow up', function () {
    $application = createInterviewRelationApplication();

    $interview = createInterviewRelationRecord($application);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-12-15',
    );

    Carbon::setTestNow('2026-12-15 12:00:00');

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('completeInterview')->table($interview),
            data: [
                'occurred_at' => '2026-12-15 11:45:00',
                'notes' => 'Interview completed.',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();
    $interview->refresh();

    expect($interview->status)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->finished_at?->toDateTimeString())
        ->toBe('2026-12-15 11:45:00')
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::Completed)
        ->and($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('cancelling an interview from an application releases its automatic follow up', function () {
    $application = createInterviewRelationApplication();

    $interview = createInterviewRelationRecord($application);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-12-15',
    );

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('cancelInterview')->table($interview),
            data: [
                'notes' => 'Interview cancelled by the recruiter.',
            ],
        )
        ->assertHasNoFormErrors();

    $application->refresh();
    $interview->refresh();

    expect($interview->status)
        ->toBe(InterviewStatus::Cancelled)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->cancelled_at?->toDateTimeString())
        ->toBe('2026-12-10 10:00:00')
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::Cancelled)
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
});

test('deleting an interview removes its specific history but preserves application events', function () {
    $application = createInterviewRelationApplication();

    $interview = app(InterviewLifecycleService::class)
        ->register($application, [
            'scheduling_type' => InterviewSchedulingType::Scheduled->value,
            'interview_type' => InterviewType::Hr->value,
            'interview_modality' => InterviewModality::VideoCall->value,
            'interview_at' => '2026-12-15 11:00:00',
        ]);

    $application->refresh();

    $interviewId = $interview->getKey();
    $historyId = $interview->history()->sole()->getKey();
    $eventId = $interview->events()->sole()->getKey();

    $originalStatus = $application->status;
    $originalNextStep = $application->next_step;
    $originalNextActionAt = $application->next_action_at?->toDateString();

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('delete')->table($interview),
        )
        ->assertHasNoFormErrors();

    $application->refresh();

    $event = $application->events()->findOrFail($eventId);

    expect(Interview::query()->whereKey($interviewId)->exists())
        ->toBeFalse()
        ->and(
            InterviewEvent::query()
                ->whereKey($historyId)
                ->exists(),
        )
        ->toBeFalse()
        ->and($event->interview_id)
        ->toBeNull()
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->status)
        ->toBe($originalStatus)
        ->and($application->next_step)
        ->toBe($originalNextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($originalNextActionAt);
});

test('creating an interview from an application accepts reception before application creation', function (
    InterviewSchedulingType $schedulingType,
) {
    $application = createInterviewRelationApplication();

    $planningData = $schedulingType === InterviewSchedulingType::Scheduled
        ? [
            'interview_modality' => InterviewModality::VideoCall->value,
            'interview_at' => '2026-12-15 11:00:00',
        ]
        : [
            'interview_modality' => InterviewModality::Digital->value,
            'deadline_at' => '2026-12-18 23:59:00',
        ];

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application,
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'scheduling_type' => $schedulingType->value,
                'interview_type' => InterviewType::Hr->value,
                'received_at' => '2026-12-09 09:30:00',
                ...$planningData,
            ],
        )
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();

    $expectedPlanningDate = $schedulingType === InterviewSchedulingType::Scheduled
        ? '2026-12-15'
        : '2026-12-18';

    expect($interview->scheduling_type)
        ->toBe($schedulingType)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->received_at?->toDateTimeString())
        ->toBe('2026-12-09 09:30:00')
        ->and($interview->created_at?->toDateTimeString())
        ->toBe('2026-12-10 10:00:00')
        ->and($interview->history()->sole()->type)
        ->toBe(InterviewEventType::Registered)
        ->and($interview->history()->sole()->occurred_at?->toDateTimeString())
        ->toBe('2026-12-09 09:30:00')
        ->and($interview->events()->sole()->occurred_at?->toDateTimeString())
        ->toBe('2026-12-09 09:30:00')
        ->and($application->refresh()->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($expectedPlanningDate);
})->with([
    InterviewSchedulingType::Scheduled,
    InterviewSchedulingType::Asynchronous,
]);

test('completing an interview from an application accepts dates before application creation', function () {
    $application = createInterviewRelationApplication();

    $interview = app(InterviewLifecycleService::class)->register(
        $application,
        [
            'scheduling_type' => InterviewSchedulingType::Scheduled->value,
            'interview_type' => InterviewType::Hr->value,
            'interview_modality' => InterviewModality::VideoCall->value,
            'received_at' => '2026-12-08 09:00:00',
            'interview_at' => '2026-12-09 11:00:00',
        ],
    );

    Livewire::test(InterviewsRelationManager::class, [
        'ownerRecord' => $application->refresh(),
        'pageClass' => ViewJobApplication::class,
    ])
        ->callAction(
            TestAction::make('completeInterview')->table($interview),
            data: [
                'occurred_at' => '2026-12-09 11:45:00',
                'notes' => 'Interview completed before application registration.',
            ],
        )
        ->assertHasNoFormErrors();

    expect($interview->refresh()->status)
        ->toBe(InterviewStatus::Completed)
        ->and($interview->finished_at?->toDateTimeString())
        ->toBe('2026-12-09 11:45:00')
        ->and($interview->history()->count('*'))
        ->toBe(2)
        ->and($interview->history()->where(
            'type',
            InterviewEventType::Completed->value,
        )->sole()->occurred_at?->toDateTimeString())
        ->toBe('2026-12-09 11:45:00')
        ->and($interview->events()->count('*'))
        ->toBe(2)
        ->and($application->refresh()->created_at?->toDateTimeString())
        ->toBe('2026-12-10 10:00:00');
});
