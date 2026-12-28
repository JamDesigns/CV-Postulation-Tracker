<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\Interviews\Pages\CreateInterview;
use App\Filament\Resources\Interviews\Pages\EditInterview;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());

    Carbon::setTestNow('2026-12-10 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createInterviewFormApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Interview Form Company'),
        'job_title' => 'Senior Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function interviewFormData(
    JobApplication $application,
    array $overrides = [],
): array {
    return array_replace([
        'job_application_id' => $application->getKey(),
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_type' => InterviewType::Hr->value,
        'interview_modality' => InterviewModality::VideoCall->value,
        'received_at' => '2026-12-10 09:00:00',
        'interview_at' => '2026-12-15 11:00:00',
        'platform' => 'Microsoft Teams',
        'meeting_url' => 'https://example.com/interview',
    ], $overrides);
}

test('the interview form defaults to scheduled planning', function () {
    Livewire::test(CreateInterview::class)
        ->assertFormSet([
            'scheduling_type' => InterviewSchedulingType::Scheduled->value,
            'interview_type' => InterviewType::Hr->value,
        ]);
});

test('the interview form displays the corresponding planning field', function (
    InterviewSchedulingType $schedulingType,
    string $visibleField,
    string $hiddenField,
) {
    Livewire::test(CreateInterview::class)
        ->fillForm([
            'scheduling_type' => $schedulingType->value,
        ])
        ->assertFormFieldIsVisible($visibleField)
        ->assertFormFieldIsHidden($hiddenField);
})->with([
    'scheduled' => [
        InterviewSchedulingType::Scheduled,
        'interview_at',
        'deadline_at',
    ],
    'asynchronous' => [
        InterviewSchedulingType::Asynchronous,
        'deadline_at',
        'interview_at',
    ],
]);

test('changing the scheduling type clears the previous planning date', function (
    InterviewSchedulingType $initialType,
    InterviewSchedulingType $destinationType,
    string $initialField,
) {
    Livewire::test(CreateInterview::class)
        ->fillForm([
            'scheduling_type' => $initialType->value,
        ])
        ->fillForm([
            $initialField => '2026-12-15 11:00:00',
        ])
        ->fillForm([
            'scheduling_type' => $destinationType->value,
        ])
        ->assertFormSet([
            $initialField => null,
        ]);
})->with([
    'scheduled to asynchronous' => [
        InterviewSchedulingType::Scheduled,
        InterviewSchedulingType::Asynchronous,
        'interview_at',
    ],
    'asynchronous to scheduled' => [
        InterviewSchedulingType::Asynchronous,
        InterviewSchedulingType::Scheduled,
        'deadline_at',
    ],
]);

test('the interview form requires the corresponding planning date', function (
    InterviewSchedulingType $schedulingType,
    string $requiredField,
) {
    $application = createInterviewFormApplication();

    Livewire::test(CreateInterview::class)
        ->fillForm(interviewFormData($application, [
            'scheduling_type' => $schedulingType->value,
            'interview_at' => null,
            'deadline_at' => null,
        ]))
        ->call('create')
        ->assertHasFormErrors([
            $requiredField => 'required',
        ]);

    expect($application->interviews()->count('*'))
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

test('the interview form registers an interview through the lifecycle service', function (
    InterviewSchedulingType $schedulingType,
    array $planningData,
    string $expectedPlanningDate,
) {
    $application = createInterviewFormApplication();

    Livewire::test(CreateInterview::class)
        ->fillForm(interviewFormData($application, [
            'scheduling_type' => $schedulingType->value,
            ...$planningData,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();
    $history = $interview->history()->sole();

    $application->refresh();

    expect($interview->scheduling_type)
        ->toBe($schedulingType)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->getPlanningDate()?->toDateTimeString())
        ->toBe($expectedPlanningDate)
        ->and($interview->platform)
        ->toBe('Microsoft Teams')
        ->and($interview->meeting_url)
        ->toBe('https://example.com/interview')
        ->and($history->type)
        ->toBe(InterviewEventType::Registered)
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe(Carbon::parse($expectedPlanningDate)->toDateString());
})->with([
    'scheduled' => [
        InterviewSchedulingType::Scheduled,
        [
            'interview_at' => '2026-12-15 11:00:00',
            'deadline_at' => null,
        ],
        '2026-12-15 11:00:00',
    ],
    'asynchronous' => [
        InterviewSchedulingType::Asynchronous,
        [
            'interview_modality' => InterviewModality::Digital->value,
            'interview_at' => null,
            'deadline_at' => '2026-12-18 23:59:00',
        ],
        '2026-12-18 23:59:00',
    ],
]);

test('the interview form rejects a future reception date', function () {
    $application = createInterviewFormApplication();

    Livewire::test(CreateInterview::class)
        ->fillForm(interviewFormData($application, [
            'received_at' => '2026-12-11 10:00:00',
        ]))
        ->call('create')
        ->assertHasFormErrors(['received_at']);

    expect($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('the interview form rejects an invalid meeting url', function () {
    $application = createInterviewFormApplication();

    Livewire::test(CreateInterview::class)
        ->fillForm(interviewFormData($application, [
            'meeting_url' => 'invalid-url',
        ]))
        ->call('create')
        ->assertHasFormErrors([
            'meeting_url' => 'url',
        ]);

    expect($application->interviews()->count('*'))
        ->toBe(0);
});

test('the interview form does not expose lifecycle state or result fields', function () {
    Livewire::test(CreateInterview::class)
        ->assertFormFieldDoesNotExist('status')
        ->assertFormFieldDoesNotExist('result')
        ->assertFormFieldDoesNotExist('started_at')
        ->assertFormFieldDoesNotExist('finished_at')
        ->assertFormFieldDoesNotExist('result_communicated_at')
        ->assertFormFieldDoesNotExist('cancelled_at');
});

function createInterviewFormRecord(
    InterviewSchedulingType $schedulingType = InterviewSchedulingType::Scheduled,
): Interview {
    $application = createInterviewFormApplication();

    return $application->interviews()->create([
        'scheduling_type' => $schedulingType,
        'interview_type' => InterviewType::Hr,
        'interview_modality' => InterviewModality::VideoCall,
        'received_at' => now(),
        'interview_at' => $schedulingType === InterviewSchedulingType::Scheduled
            ? '2026-12-15 11:00:00'
            : null,
        'deadline_at' => $schedulingType === InterviewSchedulingType::Asynchronous
            ? '2026-12-18 23:59:00'
            : null,
        'platform' => 'Microsoft Teams',
        'meeting_url' => 'https://example.com/interview',
    ]);
}

test('editing an interview disables fields managed by lifecycle actions', function (
    InterviewSchedulingType $schedulingType,
    string $planningField,
) {
    $interview = createInterviewFormRecord($schedulingType);

    Livewire::test(EditInterview::class, [
        'record' => $interview->getRouteKey(),
    ])
        ->assertFormFieldIsDisabled('job_application_id')
        ->assertFormFieldIsDisabled('scheduling_type')
        ->assertFormFieldIsDisabled('received_at')
        ->assertFormFieldIsDisabled($planningField)
        ->assertFormFieldDoesNotExist('status')
        ->assertFormFieldDoesNotExist('result');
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

test('editing interview details preserves planning and lifecycle state', function (
    InterviewSchedulingType $schedulingType,
) {
    $interview = createInterviewFormRecord($schedulingType);

    $originalApplicationId = $interview->job_application_id;
    $originalPlanningDate = $interview->getPlanningDate()?->toDateTimeString();
    $originalReceivedAt = $interview->received_at?->toDateTimeString();

    Livewire::test(EditInterview::class, [
        'record' => $interview->getRouteKey(),
    ])
        ->fillForm([
            'platform' => 'Google Meet',
            'meeting_url' => 'https://example.com/updated-interview',
            'notes' => 'Updated interview details.',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $interview->refresh();

    expect($interview->platform)
        ->toBe('Google Meet')
        ->and($interview->meeting_url)
        ->toBe('https://example.com/updated-interview')
        ->and($interview->notes)
        ->toBe('Updated interview details.')
        ->and($interview->job_application_id)
        ->toBe($originalApplicationId)
        ->and($interview->scheduling_type)
        ->toBe($schedulingType)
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
})->with(InterviewSchedulingType::cases());

test('the interview form accepts reception before application creation', function (
    InterviewSchedulingType $schedulingType,
) {
    $application = createInterviewFormApplication();

    $planningData = $schedulingType === InterviewSchedulingType::Scheduled
        ? [
            'interview_modality' => InterviewModality::VideoCall->value,
            'interview_at' => '2026-12-15 11:00:00',
            'deadline_at' => null,
        ]
        : [
            'interview_modality' => InterviewModality::Digital->value,
            'interview_at' => null,
            'deadline_at' => '2026-12-18 23:59:00',
        ];

    Livewire::test(CreateInterview::class)
        ->fillForm(interviewFormData($application, [
            'scheduling_type' => $schedulingType->value,
            'received_at' => '2026-12-09 09:00:00',
            ...$planningData,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();
    $history = $interview->history()->sole();
    $event = $interview->events()->sole();

    $expectedPlanningDate = $schedulingType === InterviewSchedulingType::Scheduled
        ? '2026-12-15'
        : '2026-12-18';

    expect($interview->scheduling_type)
        ->toBe($schedulingType)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->result)
        ->toBe(InterviewResult::Pending)
        ->and($interview->received_at?->toDateTimeString())
        ->toBe('2026-12-09 09:00:00')
        ->and($interview->created_at?->toDateTimeString())
        ->toBe('2026-12-10 10:00:00')
        ->and($history->type)
        ->toBe(InterviewEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-12-09 09:00:00')
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-12-09 09:00:00')
        ->and($application->refresh()->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->created_at?->toDateTimeString())
        ->toBe('2026-12-10 10:00:00')
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($expectedPlanningDate);
})->with(InterviewSchedulingType::cases());

test('editing a retrospectively registered interview preserves its reception date and follow up', function () {
    $application = createInterviewFormApplication();

    Livewire::test(CreateInterview::class)
        ->fillForm(interviewFormData($application, [
            'received_at' => '2026-12-09 09:00:00',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $interview = $application->interviews()->sole();

    $originalAttributes = $application->refresh()->getAttributes();
    $originalCreatedAt = $interview->created_at->toDateTimeString();

    Livewire::test(EditInterview::class, [
        'record' => $interview->getRouteKey(),
    ])
        ->assertFormFieldIsDisabled('received_at')
        ->fillForm([
            'notes' => 'Updated historical interview details.',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($interview->refresh()->notes)
        ->toBe('Updated historical interview details.')
        ->and($interview->received_at?->toDateTimeString())
        ->toBe('2026-12-09 09:00:00')
        ->and($interview->created_at?->toDateTimeString())
        ->toBe($originalCreatedAt)
        ->and($interview->status)
        ->toBe(InterviewStatus::Confirmed)
        ->and($interview->history()->count('*'))
        ->toBe(2)
        ->and($interview->history()->where(
            'type',
            InterviewEventType::DetailsUpdated->value,
        )->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});
