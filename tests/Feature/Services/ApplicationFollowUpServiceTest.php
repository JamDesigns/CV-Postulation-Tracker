<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewModality;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Services\ApplicationFollowUpService;
use App\Services\InterviewLifecycleService;
use App\Services\TechnicalAssessmentLifecycleService;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-10 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createSharedFollowUpApplication(
    array $attributes = [],
): JobApplication {
    return JobApplication::query()->create(array_replace([
        'company_id' => companyId('Shared Follow Up Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => null,
        'next_action_at' => null,
    ], $attributes));
}

function createSharedFollowUpInterview(
    JobApplication $application,
    array $attributes = [],
): Interview {
    return $application->interviews()->create(array_replace([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
        'received_at' => now(),
        'interview_at' => '2026-08-20 10:00:00',
    ], $attributes));
}

function createSharedFollowUpAssessment(
    JobApplication $application,
    array $attributes = [],
): TechnicalAssessment {
    return $application->technicalAssessments()->create(array_replace([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => now(),
        'deadline_at' => '2026-08-25 23:59:00',
    ], $attributes));
}

function createSharedFollowUpResource(
    JobApplication $application,
    string $type,
    bool $second = false,
): Interview|TechnicalAssessment {
    return match ($type) {
        'interview' => createSharedFollowUpInterview($application, $second ? [
            'interview_type' => InterviewType::Technical,
        ] : []),
        'assessment' => createSharedFollowUpAssessment($application),
    };
}

function completeSharedFollowUpResource(
    Interview|TechnicalAssessment $resource,
): void {
    $resource->forceFill([
        'status' => $resource instanceof Interview
            ? InterviewStatus::Completed
            : TechnicalAssessmentStatus::Completed,
        'finished_at' => now(),
    ])->save();
}

function assertSharedFollowUpOwner(
    JobApplication $application,
    Interview|TechnicalAssessment $resource,
): void {
    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe(
            $resource instanceof Interview
                ? $resource->getKey()
                : null,
        )
        ->and($application->follow_up_technical_assessment_id)
        ->toBe(
            $resource instanceof TechnicalAssessment
                ? $resource->getKey()
                : null,
        )
        ->and($application->hasAutomaticFollowUp())
        ->toBeTrue();
}

dataset('shared follow-up resource types', [
    'interview',
    'assessment',
]);

dataset('shared follow-up application statuses', [
    'pending' => [ApplicationStatus::Pending, true],
    'sent' => [ApplicationStatus::Sent, true],
    'responded' => [ApplicationStatus::Responded, true],
    'interview' => [ApplicationStatus::Interview, true],
    'technical test' => [ApplicationStatus::TechnicalTest, true],
    'waiting feedback' => [ApplicationStatus::WaitingFeedback, true],
    'paused' => [ApplicationStatus::Paused, false],
    'rejected' => [ApplicationStatus::Rejected, false],
    'hired' => [ApplicationStatus::Hired, false],
    'legacy follow up sent' => [
        ApplicationStatus::FollowUpSent,
        false,
    ],
]);

test('it determines which application statuses allow synchronization', function (
    ApplicationStatus $status,
    bool $expected,
) {
    $application = new JobApplication;

    $application->forceFill([
        'status' => $status,
    ]);

    expect(
        app(ApplicationFollowUpService::class)
            ->canSynchronize($application),
    )->toBe($expected);
})->with('shared follow-up application statuses');

test('it determines whether an application status can be assigned', function (
    ApplicationStatus $from,
    ApplicationStatus $to,
    bool $expected,
) {
    $application = new JobApplication;

    $application->forceFill([
        'status' => $from,
    ]);

    expect(
        app(ApplicationFollowUpService::class)
            ->canSetStatus($application, $to),
    )->toBe($expected);
})->with([
    'same active status' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Responded,
        true,
    ],
    'responded to interview' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        true,
    ],
    'responded to technical test' => [
        ApplicationStatus::Responded,
        ApplicationStatus::TechnicalTest,
        true,
    ],
    'interview to technical test' => [
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
        true,
    ],
    'technical test to interview' => [
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::Interview,
        true,
    ],
    'technical test to waiting feedback' => [
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
        true,
    ],
    'pending to waiting feedback' => [
        ApplicationStatus::Pending,
        ApplicationStatus::WaitingFeedback,
        false,
    ],
    'responded to pending' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Pending,
        false,
    ],
    'paused to interview' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Interview,
        false,
    ],
    'rejected to technical test' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::TechnicalTest,
        false,
    ],
    'same terminal status' => [
        ApplicationStatus::Hired,
        ApplicationStatus::Hired,
        false,
    ],
    'legacy status' => [
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::Interview,
        false,
    ],
]);

test('it identifies independently managed follow-up', function (
    array $attributes,
    bool $expected,
) {
    $application = createSharedFollowUpApplication($attributes);

    expect(
        app(ApplicationFollowUpService::class)
            ->hasIndependentFollowUp($application),
    )->toBe($expected);
})->with([
    'no follow-up' => [
        [],
        false,
    ],
    'manual next step' => [
        [
            'next_step' => 'Contact recruiter',
        ],
        true,
    ],
    'manual next action date' => [
        [
            'next_action_at' => '2026-08-28',
        ],
        true,
    ],
    'manual step and date' => [
        [
            'next_step' => 'Contact recruiter',
            'next_action_at' => '2026-08-28',
        ],
        true,
    ],
]);

test('it does not classify the default next step as independent follow-up', function () {
    $application = createSharedFollowUpApplication([
        'next_step' => ApplicationStatus::Responded->nextStep(),
    ]);

    expect(
        app(ApplicationFollowUpService::class)
            ->hasIndependentFollowUp($application),
    )->toBeFalse();
});

test('it does not classify automatic follow-up as independent', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();
    $resource = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    expect($service->assignPlanningFollowUp($application, $resource))
        ->toBeTrue()
        ->and($service->hasIndependentFollowUp($application->refresh()))
        ->toBeFalse();
})->with('shared follow-up resource types');

test('it recognizes resources belonging to the application', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $resource = createSharedFollowUpResource(
        $application,
        $type,
    );

    expect(
        app(ApplicationFollowUpService::class)
            ->belongsToApplication($application, $resource),
    )->toBeTrue();
})->with('shared follow-up resource types');

test('it rejects resources belonging to another application', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $otherApplication = createSharedFollowUpApplication([
        'job_title' => 'Frontend Developer',
    ]);

    $resource = createSharedFollowUpResource(
        $otherApplication,
        $type,
    );

    $service = app(ApplicationFollowUpService::class);

    expect($service->belongsToApplication($application, $resource))
        ->toBeFalse()
        ->and($service->ownsFollowUp($application, $resource))
        ->toBeFalse()
        ->and($service->assignPlanningFollowUp($application, $resource))
        ->toBeFalse()
        ->and($service->assignWaitingFeedback($application, $resource))
        ->toBeFalse()
        ->and($service->releaseFollowUp($application, $resource))
        ->toBeFalse()
        ->and($service->transferToNextPendingResource($application, $resource))
        ->toBeFalse();
})->with('shared follow-up resource types');

test('it rejects unsaved resources', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $resource = $type === 'interview'
        ? new Interview
        : new TechnicalAssessment;

    $resource->forceFill([
        'job_application_id' => $application->getKey(),
    ]);

    $service = app(ApplicationFollowUpService::class);

    expect($service->belongsToApplication($application, $resource))
        ->toBeFalse()
        ->and($service->assignPlanningFollowUp($application, $resource))
        ->toBeFalse();
})->with('shared follow-up resource types');

test('it rejects unsaved applications', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $resource = createSharedFollowUpResource(
        $application,
        $type,
    );

    $unsaved = new JobApplication;

    expect(
        app(ApplicationFollowUpService::class)
            ->belongsToApplication($unsaved, $resource),
    )->toBeFalse();
})->with('shared follow-up resource types');

test('it assigns planning follow-up to either resource type', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();
    $resource = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $expectedStatus = $resource instanceof Interview
        ? ApplicationStatus::Interview
        : ApplicationStatus::TechnicalTest;

    expect($service->assignPlanningFollowUp($application, $resource))
        ->toBeTrue();

    assertSharedFollowUpOwner($application, $resource);

    expect($application->status)
        ->toBe($expectedStatus)
        ->and($application->next_step)
        ->toBe($expectedStatus->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe($resource->getPlanningDate()?->toDateString())
        ->and($service->ownsFollowUp($application, $resource))
        ->toBeTrue();
})->with('shared follow-up resource types');

test('it distinguishes ownership from another resource of the same type', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $other = createSharedFollowUpResource($application, $type, second: true);

    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $application->refresh();

    expect($service->ownsFollowUp($application, $owner))
        ->toBeTrue()
        ->and($service->ownsFollowUp($application, $other))
        ->toBeFalse()
        ->and($service->hasOtherResourceOwner($application, $other))
        ->toBeFalse();
})->with('shared follow-up resource types');

test('it detects ownership by another resource type', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);

    $other = createSharedFollowUpResource(
        $application,
        $type === 'interview' ? 'assessment' : 'interview',
    );

    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $application->refresh();

    expect($service->hasOtherResourceOwner($application, $owner))
        ->toBeFalse()
        ->and($service->hasOtherResourceOwner($application, $other))
        ->toBeTrue()
        ->and($service->ownsFollowUp($application, $other))
        ->toBeFalse();
})->with('shared follow-up resource types');

test('it rejects planning assignment when independent follow-up exists', function (
    string $type,
) {
    $application = createSharedFollowUpApplication([
        'next_step' => 'Manual recruiter follow-up',
        'next_action_at' => '2026-08-30',
    ]);

    $resource = createSharedFollowUpResource($application, $type);
    $before = $application->refresh()->getAttributes();

    expect(
        app(ApplicationFollowUpService::class)
            ->assignPlanningFollowUp($application, $resource),
    )->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it rejects planning assignment for undated resources', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $resource = $type === 'interview'
        ? createSharedFollowUpInterview($application, [
            'interview_at' => null,
        ])
        : createSharedFollowUpAssessment($application, [
            'deadline_at' => null,
        ]);

    $before = $application->refresh()->getAttributes();

    expect(
        app(ApplicationFollowUpService::class)
            ->assignPlanningFollowUp($application, $resource),
    )->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it rejects planning assignment for completed resources', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();
    $resource = createSharedFollowUpResource($application, $type);

    completeSharedFollowUpResource($resource);

    $before = $application->refresh()->getAttributes();

    expect(
        app(ApplicationFollowUpService::class)
            ->assignPlanningFollowUp($application, $resource),
    )->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it rejects planning assignment for protected applications', function (
    ApplicationStatus $status,
    string $type,
) {
    $application = createSharedFollowUpApplication([
        'status' => $status,
    ]);

    $resource = createSharedFollowUpResource($application, $type);
    $before = $application->refresh()->getAttributes();

    expect(
        app(ApplicationFollowUpService::class)
            ->assignPlanningFollowUp($application, $resource),
    )->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with([
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
])->with('shared follow-up resource types');

test('it selects the earliest pending interview across scheduling types', function () {
    $application = createSharedFollowUpApplication();

    createSharedFollowUpInterview($application);

    $earliest = createSharedFollowUpInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-08-15 23:59:00',
        'status' => InterviewStatus::InProgress,
    ]);

    createSharedFollowUpInterview($application, [
        'status' => InterviewStatus::Completed,
        'interview_at' => '2026-08-12 10:00:00',
    ]);

    createSharedFollowUpInterview($application, [
        'interview_at' => null,
    ]);

    expect(
        app(ApplicationFollowUpService::class)
            ->nextPendingInterview($application)?->getKey(),
    )->toBe($earliest->getKey());
});

test('it selects the earliest pending assessment across assessment types', function () {
    $application = createSharedFollowUpApplication();

    createSharedFollowUpAssessment($application);

    $earliest = createSharedFollowUpAssessment($application, [
        'test_type' => TechnicalAssessmentType::Live,
        'scheduled_at' => '2026-08-15 10:00:00',
        'deadline_at' => null,
        'status' => TechnicalAssessmentStatus::InProgress,
    ]);

    createSharedFollowUpAssessment($application, [
        'status' => TechnicalAssessmentStatus::Completed,
        'deadline_at' => '2026-08-12 23:59:00',
    ]);

    createSharedFollowUpAssessment($application, [
        'deadline_at' => null,
    ]);

    expect(
        app(ApplicationFollowUpService::class)
            ->nextPendingTechnicalAssessment($application)?->getKey(),
    )->toBe($earliest->getKey());
});

test('it uses the lowest identifier when planning dates match', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $first = createSharedFollowUpResource($application, $type);

    createSharedFollowUpResource($application, $type, second: true);

    $service = app(ApplicationFollowUpService::class);

    $candidate = $type === 'interview'
        ? $service->nextPendingInterview($application)
        : $service->nextPendingTechnicalAssessment($application);

    expect($candidate?->getKey())->toBe($first->getKey());
})->with('shared follow-up resource types');

test('it includes overdue resources among pending candidates', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    createSharedFollowUpResource($application, $type);

    $overdue = $type === 'interview'
        ? createSharedFollowUpInterview($application, [
            'interview_at' => '2026-08-10 09:00:00',
        ])
        : createSharedFollowUpAssessment($application, [
            'deadline_at' => '2026-08-10 09:00:00',
        ]);

    $service = app(ApplicationFollowUpService::class);

    $candidate = $type === 'interview'
        ? $service->nextPendingInterview($application)
        : $service->nextPendingTechnicalAssessment($application);

    expect($candidate?->getKey())->toBe($overdue->getKey());
})->with('shared follow-up resource types');

test('it returns no pending candidates when only completed or undated resources exist', function () {
    $application = createSharedFollowUpApplication();

    createSharedFollowUpInterview($application, [
        'status' => InterviewStatus::Finished,
    ]);

    createSharedFollowUpInterview($application, [
        'interview_at' => null,
    ]);

    createSharedFollowUpAssessment($application, [
        'status' => TechnicalAssessmentStatus::Cancelled,
    ]);

    createSharedFollowUpAssessment($application, [
        'deadline_at' => null,
    ]);

    $service = app(ApplicationFollowUpService::class);

    expect($service->nextPendingInterview($application))
        ->toBeNull()
        ->and($service->nextPendingTechnicalAssessment($application))
        ->toBeNull();
});

test('it restricts pending candidates to the current application', function () {
    $application = createSharedFollowUpApplication();

    $otherApplication = createSharedFollowUpApplication([
        'job_title' => 'Frontend Developer',
    ]);

    createSharedFollowUpInterview($otherApplication);
    createSharedFollowUpAssessment($otherApplication);

    $service = app(ApplicationFollowUpService::class);

    expect($service->nextPendingInterview($application))
        ->toBeNull()
        ->and($service->nextPendingTechnicalAssessment($application))
        ->toBeNull();
});

test('it transfers follow-up to another resource of the same type first', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $candidate = createSharedFollowUpResource(
        $application,
        $type,
        second: true,
    );

    if ($type === 'interview') {
        createSharedFollowUpAssessment($application, [
            'deadline_at' => '2026-08-12 23:59:00',
        ]);
    } else {
        createSharedFollowUpInterview($application, [
            'interview_at' => '2026-08-12 10:00:00',
        ]);
    }

    completeSharedFollowUpResource($owner);

    expect(
        $service->transferToNextPendingResource(
            $application->refresh(),
            $owner,
        ),
    )->toBeTrue();

    assertSharedFollowUpOwner($application, $candidate);
})->with('shared follow-up resource types');

test('it transfers follow-up between different resource types', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $candidate = createSharedFollowUpResource(
        $application,
        $type === 'interview' ? 'assessment' : 'interview',
    );

    completeSharedFollowUpResource($owner);

    expect(
        $service->transferToNextPendingResource(
            $application->refresh(),
            $owner,
        ),
    )->toBeTrue();

    assertSharedFollowUpOwner($application, $candidate);

    $expectedStatus = $candidate instanceof Interview
        ? ApplicationStatus::Interview
        : ApplicationStatus::TechnicalTest;

    expect($application->status)
        ->toBe($expectedStatus)
        ->and($application->next_step)
        ->toBe($expectedStatus->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe($candidate->getPlanningDate()?->toDateString());
})->with('shared follow-up resource types');

test('it does not transfer follow-up while the owner remains pending', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    createSharedFollowUpResource(
        $application,
        $type === 'interview' ? 'assessment' : 'interview',
    );

    expect(
        $service->transferToNextPendingResource(
            $application->refresh(),
            $owner,
        ),
    )->toBeFalse();

    assertSharedFollowUpOwner($application, $owner);
})->with('shared follow-up resource types');

test('it does not transfer follow-up from a non-owning resource', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $other = createSharedFollowUpResource($application, $type, second: true);

    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    completeSharedFollowUpResource($other);

    expect(
        $service->transferToNextPendingResource(
            $application->refresh(),
            $other,
        ),
    )->toBeFalse();

    assertSharedFollowUpOwner($application, $owner);
})->with('shared follow-up resource types');

test('it preserves ownership when no pending transfer candidate exists', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    completeSharedFollowUpResource($owner);

    $before = $application->refresh()->getAttributes();

    expect(
        $service->transferToNextPendingResource(
            $application,
            $owner,
        ),
    )->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it assigns waiting feedback while preserving resource ownership', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    completeSharedFollowUpResource($owner);

    expect(
        $service->assignWaitingFeedback(
            $application->refresh(),
            $owner,
        ),
    )->toBeTrue();

    assertSharedFollowUpOwner($application, $owner);

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
})->with('shared follow-up resource types');

test('it rejects waiting feedback for pending owners', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $before = $application->refresh()->getAttributes();

    expect($service->assignWaitingFeedback($application, $owner))
        ->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it rejects waiting feedback for terminal owners', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $owner->forceFill([
        'status' => $owner instanceof Interview
            ? InterviewStatus::Finished
            : TechnicalAssessmentStatus::Finished,
    ])->save();

    $before = $application->refresh()->getAttributes();

    expect($service->assignWaitingFeedback($application, $owner))
        ->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it rejects waiting feedback for non-owning resources', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $other = createSharedFollowUpResource($application, $type, second: true);

    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    completeSharedFollowUpResource($other);

    expect(
        $service->assignWaitingFeedback(
            $application->refresh(),
            $other,
        ),
    )->toBeFalse();

    assertSharedFollowUpOwner($application, $owner);
})->with('shared follow-up resource types');

test('it releases ownership and clears planning without changing application status', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $status = $application->refresh()->status;

    expect($service->releaseFollowUp($application, $owner))
        ->toBeTrue();

    $application->refresh();

    expect($application->status)
        ->toBe($status)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->hasAutomaticFollowUp())
        ->toBeFalse()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
})->with('shared follow-up resource types');

test('it can release ownership while preserving planning', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $application->refresh();

    $status = $application->status;
    $nextStep = $application->next_step;
    $nextActionAt = $application->next_action_at?->toDateString();

    expect(
        $service->releaseFollowUp(
            $application,
            $owner,
            clearPlanning: false,
        ),
    )->toBeTrue();

    $application->refresh();

    expect($application->status)
        ->toBe($status)
        ->and($application->hasAutomaticFollowUp())
        ->toBeFalse()
        ->and($application->next_step)
        ->toBe($nextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($nextActionAt)
        ->and($service->hasIndependentFollowUp($application))
        ->toBeTrue();
})->with('shared follow-up resource types');

test('it does not release follow-up belonging to another resource', function (
    string $type,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource($application, $type);
    $other = createSharedFollowUpResource($application, $type, second: true);

    $service = app(ApplicationFollowUpService::class);

    $service->assignPlanningFollowUp($application, $owner);

    $before = $application->refresh()->getAttributes();

    expect($service->releaseFollowUp($application, $other))
        ->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it preserves independently managed planning when no automatic owner exists', function (
    string $type,
) {
    $application = createSharedFollowUpApplication([
        'next_step' => 'Manual follow-up',
        'next_action_at' => '2026-08-30',
    ]);

    $resource = createSharedFollowUpResource($application, $type);
    $before = $application->refresh()->getAttributes();

    expect(
        app(ApplicationFollowUpService::class)
            ->releaseFollowUp($application, $resource),
    )->toBeFalse();

    expect($application->refresh()->getAttributes())
        ->toBe($before);
})->with('shared follow-up resource types');

test('it does not generate events while assigning transferring or releasing follow-up', function () {
    $application = createSharedFollowUpApplication();

    $interview = createSharedFollowUpInterview($application);
    $assessment = createSharedFollowUpAssessment($application);

    $service = app(ApplicationFollowUpService::class);

    expect($service->assignPlanningFollowUp($application, $interview))
        ->toBeTrue();

    completeSharedFollowUpResource($interview);

    expect(
        $service->transferToNextPendingResource(
            $application->refresh(),
            $interview,
        ),
    )->toBeTrue();

    completeSharedFollowUpResource($assessment);

    expect(
        $service->assignWaitingFeedback(
            $application->refresh(),
            $assessment,
        ),
    )->toBeTrue()
        ->and($service->releaseFollowUp($application, $assessment))
        ->toBeTrue();

    expect($application->events()->count('*'))
        ->toBe(0)
        ->and($interview->history()->count('*'))
        ->toBe(0)
        ->and($assessment->history()->count('*'))
        ->toBe(0);
});

test('it preserves automatic follow up ownership when another resource is registered retrospectively', function (
    string $ownerType,
) {
    $application = createSharedFollowUpApplication();

    $owner = createSharedFollowUpResource(
        $application,
        $ownerType,
    );

    $service = app(ApplicationFollowUpService::class);

    expect($service->assignPlanningFollowUp($application, $owner))
        ->toBeTrue();

    assertSharedFollowUpOwner($application, $owner);

    $originalAttributes = $application->refresh()->getAttributes();
    $originalOwnerAttributes = $owner->refresh()->getAttributes();

    if ($ownerType === 'interview') {
        $resource = app(TechnicalAssessmentLifecycleService::class)
            ->register($application, [
                'test_type' => TechnicalAssessmentType::AtHome->value,
                'direction' => TechnicalAssessmentDirection::Received->value,
                'received_at' => '2026-08-09 09:00:00',
                'deadline_at' => '2026-08-18 23:59:00',
            ]);
    } else {
        $resource = app(InterviewLifecycleService::class)
            ->register($application, [
                'scheduling_type' => InterviewSchedulingType::Scheduled->value,
                'interview_type' => InterviewType::Hr->value,
                'interview_modality' => InterviewModality::VideoCall->value,
                'received_at' => '2026-08-09 09:00:00',
                'interview_at' => '2026-08-18 10:00:00',
            ]);
    }

    expect($resource->received_at?->toDateTimeString())
        ->toBe('2026-08-09 09:00:00')
        ->and($resource->history()->count('*'))
        ->toBe(1)
        ->and($resource->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($owner->refresh()->getAttributes())
        ->toBe($originalOwnerAttributes);

    assertSharedFollowUpOwner($application, $owner);

    expect($service->ownsFollowUp($application, $resource))
        ->toBeFalse();
})->with('shared follow-up resource types');
