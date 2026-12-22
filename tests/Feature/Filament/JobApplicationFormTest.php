<?php

use App\Enums\ApplicationRejectionReason;
use App\Enums\ApplicationStatus;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewType;
use App\Filament\Resources\JobApplications\Pages\CreateJobApplication;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Models\CvVersion;
use App\Models\JobApplication;
use App\Models\User;
use Filament\Forms\Components\Select;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());
});

test('the application status selector only contains active statuses', function () {
    Livewire::test(CreateJobApplication::class)
        ->assertFormFieldExists(
            'status',
            fn (Select $field): bool => $field->getOptions()
                === ApplicationStatus::activeOptions(),
        );
});

test('the application status selector excludes the legacy follow up status', function () {
    Livewire::test(CreateJobApplication::class)
        ->assertFormFieldExists(
            'status',
            fn (Select $field): bool => ! array_key_exists(
                ApplicationStatus::FollowUpSent->value,
                $field->getOptions(),
            ),
        );
});

test('the application status defaults to pending', function () {
    Livewire::test(CreateJobApplication::class)
        ->assertFormSet([
            'status' => ApplicationStatus::Pending->value,
        ]);
});

dataset('application status cv requirements', [
    'pending' => [
        ApplicationStatus::Pending,
        false,
    ],

    'sent' => [
        ApplicationStatus::Sent,
        true,
    ],

    'responded' => [
        ApplicationStatus::Responded,
        true,
    ],

    'interview' => [
        ApplicationStatus::Interview,
        true,
    ],

    'technical test' => [
        ApplicationStatus::TechnicalTest,
        true,
    ],

    'waiting feedback' => [
        ApplicationStatus::WaitingFeedback,
        true,
    ],

    'paused' => [
        ApplicationStatus::Paused,
        false,
    ],

    'rejected' => [
        ApplicationStatus::Rejected,
        false,
    ],

    'hired' => [
        ApplicationStatus::Hired,
        true,
    ],
]);

test('the cv requirement depends on the application status when no sent date exists', function (
    ApplicationStatus $status,
    bool $required,
) {
    Livewire::test(CreateJobApplication::class)
        ->fillForm([
            'status' => $status->value,
            'sent_at' => null,
        ])
        ->assertFormFieldExists(
            'cv_version_id',
            fn (Select $field): bool => $field->isRequired()
                === $required,
        );
})->with('application status cv requirements');

test('the cv is required whenever a sent date exists', function (
    ApplicationStatus $status,
) {
    Livewire::test(CreateJobApplication::class)
        ->fillForm([
            'status' => $status->value,
            'sent_at' => '2026-12-10',
        ])
        ->assertFormFieldExists(
            'cv_version_id',
            fn (Select $field): bool => $field->isRequired(),
        );
})->with(ApplicationStatus::activeCases());

test('the form rejects the legacy follow up status', function () {
    Livewire::test(CreateJobApplication::class)
        ->fillForm([
            'company_id' => companyId('Legacy Status Form Company'),
            'job_title' => 'Full Stack Developer',
            'status' => ApplicationStatus::FollowUpSent->value,
        ])
        ->call('create')
        ->assertHasFormErrors(['status']);

    expect(
        JobApplication::query()
            ->where('status', ApplicationStatus::FollowUpSent->value)
            ->exists()
    )->toBeFalse();
});

test('editing an application only offers its current status and allowed transitions', function (
    ApplicationStatus $currentStatus,
    array $allowedDestinations,
) {
    $attributes = [
        'company_id' => companyId('Edit Status Company'),
        'job_title' => 'Senior Developer',
        'status' => $currentStatus,
    ];

    $application = $currentStatus->isLegacy()
        ? createLegacyApplication($attributes)
        : JobApplication::query()->create($attributes);

    $expectedOptions = collect([
        $currentStatus,
        ...$allowedDestinations,
    ])->mapWithKeys(fn (ApplicationStatus $status): array => [
        $status->value => $status->label(),
    ])->all();

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])->assertFormFieldExists(
        'status',
        fn (Select $field): bool => $field->getOptions() === $expectedOptions,
    );
})->with([
    'pending' => [
        ApplicationStatus::Pending,
        [
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
        ],
    ],
    'sent' => [
        ApplicationStatus::Sent,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],
    'responded' => [
        ApplicationStatus::Responded,
        [
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],
    'interview' => [
        ApplicationStatus::Interview,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],
    'technical test' => [
        ApplicationStatus::TechnicalTest,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],
    'waiting feedback' => [
        ApplicationStatus::WaitingFeedback,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],
    'paused' => [
        ApplicationStatus::Paused,
        [],
    ],
    'rejected' => [
        ApplicationStatus::Rejected,
        [],
    ],
    'hired' => [
        ApplicationStatus::Hired,
        [],
    ],
    'legacy follow up sent' => [
        ApplicationStatus::FollowUpSent,
        [],
    ],
]);

test('editing an application rejects forbidden status transitions without modifying the record', function (
    ApplicationStatus $currentStatus,
    ApplicationStatus $destination,
) {
    $attributes = [
        'company_id' => companyId('Forbidden Transition Company'),
        'job_title' => 'Senior Developer',
        'status' => $currentStatus,
    ];

    $application = $currentStatus->isLegacy()
        ? createLegacyApplication($attributes)
        : JobApplication::query()->create($attributes);

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm([
            'status' => $destination->value,
        ])
        ->call('save')
        ->assertHasFormErrors(['status']);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with([
    'pending to hired' => [
        ApplicationStatus::Pending,
        ApplicationStatus::Hired,
    ],
    'sent to pending' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Pending,
    ],
    'responded to sent' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Sent,
    ],
    'interview to pending' => [
        ApplicationStatus::Interview,
        ApplicationStatus::Pending,
    ],
    'technical test to sent' => [
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::Sent,
    ],
    'waiting feedback to pending' => [
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::Pending,
    ],
    'paused to hired' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Hired,
    ],
    'rejected to hired' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Hired,
    ],
    'hired to pending' => [
        ApplicationStatus::Hired,
        ApplicationStatus::Pending,
    ],
    'legacy follow up sent to responded' => [
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::Responded,
    ],
    'sent to legacy follow up sent' => [
        ApplicationStatus::Sent,
        ApplicationStatus::FollowUpSent,
    ],
    'paused to pending' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Pending,
    ],
    'paused to sent' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Sent,
    ],
    'paused to responded' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Responded,
    ],
    'paused to interview' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Interview,
    ],
    'paused to technical test' => [
        ApplicationStatus::Paused,
        ApplicationStatus::TechnicalTest,
    ],
    'paused to waiting feedback' => [
        ApplicationStatus::Paused,
        ApplicationStatus::WaitingFeedback,
    ],
    'paused to rejected' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Rejected,
    ],
    'rejected to pending' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Pending,
    ],
    'rejected to sent' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Sent,
    ],
    'rejected to responded' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Responded,
    ],
    'rejected to interview' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Interview,
    ],
    'rejected to technical test' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::TechnicalTest,
    ],
    'rejected to waiting feedback' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::WaitingFeedback,
    ],
]);

test('editing an application persists allowed status transitions', function (
    ApplicationStatus $currentStatus,
    ApplicationStatus $destination,
) {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Allowed Transition Company'),
        'job_title' => 'Senior Developer',
        'status' => $currentStatus,
        'cv_version_id' => $cvVersion->getKey(),
    ]);

    $data = [
        'status' => $destination->value,
    ];

    if ($destination === ApplicationStatus::Rejected) {
        $data['rejection_reason'] = ApplicationRejectionReason::cases()[0]->value;
    }

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm($data)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($application->refresh()->status)
        ->toBe($destination)
        ->and($application->cv_version_id)
        ->toBe($cvVersion->getKey());
})->with([
    'pending to sent' => [
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
    ],
    'sent to responded' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
    ],
    'responded to interview' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
    ],
    'interview to technical test' => [
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
    ],
    'technical test to waiting feedback' => [
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
    ],
    'waiting feedback to hired' => [
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::Hired,
    ],
    'sent to paused' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Paused,
    ],
    'responded to rejected' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Rejected,
    ],
]);

test('editing application details preserves the current status', function (
    ApplicationStatus $currentStatus,
) {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    $data = [
        'company_id' => companyId('Unchanged Status Company'),
        'job_title' => 'Senior Developer',
        'status' => $currentStatus,
        'cv_version_id' => $cvVersion->getKey(),
    ];

    if ($currentStatus === ApplicationStatus::Rejected) {
        $data['rejection_reason'] = ApplicationRejectionReason::cases()[0]->value;
    }

    $application = $currentStatus->isLegacy()
    ? createLegacyApplication($data)
    : JobApplication::query()->create($data);

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm([
            'job_title' => 'Senior Full Stack Developer',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $application->refresh();

    expect($application->job_title)
        ->toBe('Senior Full Stack Developer')
        ->and($application->status)
        ->toBe($currentStatus)
        ->and($application->cv_version_id)
        ->toBe($cvVersion->getKey())
        ->and($application->events()->count('*'))
        ->toBe(0);
})->with(ApplicationStatus::cases());

function createFormApplicationWithInterviewFollowUp(): JobApplication
{
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Follow Up Form Company'),
        'job_title' => 'Senior Developer',
        'status' => ApplicationStatus::Interview,
        'cv_version_id' => $cvVersion->getKey(),
    ]);

    $interview = $application->interviews()->create([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'received_at' => now(),
        'interview_at' => now()->addDays(7),
    ]);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        now()->addDays(7)->toDateString(),
    );

    return $application->refresh();
}

test('editing unrelated application details preserves interview follow up ownership', function () {
    $application = createFormApplicationWithInterviewFollowUp();

    $interviewId = $application->follow_up_interview_id;
    $nextStep = $application->next_step;
    $nextActionAt = $application->next_action_at?->toDateString();

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm([
            'job_title' => 'Senior Full Stack Developer',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $application->refresh();

    expect($application->job_title)
        ->toBe('Senior Full Stack Developer')
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interviewId)
        ->and($application->next_step)
        ->toBe($nextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($nextActionAt);
});

test('saving unchanged follow up values preserves interview follow up ownership', function () {
    $application = createFormApplicationWithInterviewFollowUp();

    $interviewId = $application->follow_up_interview_id;
    $nextStep = $application->next_step;
    $nextActionAt = $application->next_action_at?->toDateString();

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm([
            'status' => $application->status->value,
            'next_step' => $nextStep,
            'next_action_at' => $nextActionAt,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe($interviewId)
        ->and($application->next_step)
        ->toBe($nextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($nextActionAt);
});

test('editing application follow up manually releases interview follow up ownership', function (
    string $field,
    ?string $value,
) {
    $application = createFormApplicationWithInterviewFollowUp();

    $interviewId = $application->follow_up_interview_id;

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm([
            $field => $value,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->interviews()->whereKey($interviewId)->exists())
        ->toBeTrue();

    if ($field === 'next_action_at') {
        expect($application->next_action_at?->toDateString())
            ->toBe($value);
    } else {
        expect($application->next_step)->toBe($value);
    }
})->with([
    'change next step' => [
        'next_step',
        'Contact the recruiter manually',
    ],
    'clear next step' => [
        'next_step',
        null,
    ],
    'change next action date' => [
        'next_action_at',
        '2030-01-15',
    ],
    'clear next action date' => [
        'next_action_at',
        null,
    ],
]);

test('changing application status manually releases interview follow up ownership', function (
    ApplicationStatus $destination,
) {
    $application = createFormApplicationWithInterviewFollowUp();

    $interviewId = $application->follow_up_interview_id;

    $data = [
        'status' => $destination->value,
    ];

    if ($destination === ApplicationStatus::Rejected) {
        $data['rejection_reason'] = ApplicationRejectionReason::cases()[0]->value;
    }

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm($data)
        ->call('save')
        ->assertHasNoFormErrors();

    $application->refresh();

    expect($application->status)
        ->toBe($destination)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->interviews()->whereKey($interviewId)->exists())
        ->toBeTrue();
})->with([
    ApplicationStatus::Responded,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('a forbidden application status transition preserves interview follow up ownership', function () {
    $application = createFormApplicationWithInterviewFollowUp();

    $originalAttributes = $application->getAttributes();

    Livewire::test(EditJobApplication::class, [
        'record' => $application->getRouteKey(),
    ])
        ->fillForm([
            'status' => ApplicationStatus::Pending->value,
        ])
        ->call('save')
        ->assertHasFormErrors(['status']);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});
