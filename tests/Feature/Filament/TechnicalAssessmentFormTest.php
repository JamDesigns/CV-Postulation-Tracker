<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\TechnicalAssessments\Pages\CreateTechnicalAssessment;
use App\Filament\Resources\TechnicalAssessments\Pages\EditTechnicalAssessment;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());

    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createAssessmentFormApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Technical Assessment Form Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function assessmentFormData(
    JobApplication $application,
    array $overrides = [],
): array {
    return array_replace([
        'job_application_id' => $application->getKey(),
        'test_type' => TechnicalAssessmentType::AtHome->value,
        'direction' => TechnicalAssessmentDirection::Received->value,
        'received_at' => '2026-08-01 08:00:00',
        'deadline_at' => '2026-08-15 23:59:00',
        'source_url' => 'https://example.com/assessment',
        'notes' => 'Technical assessment instructions.',
    ], $overrides);
}

test('the technical assessment form accepts reception before application creation', function (
    TechnicalAssessmentType $type,
) {
    $application = createAssessmentFormApplication();

    $planningData = $type === TechnicalAssessmentType::Live
        ? [
            'modality' => TechnicalAssessmentModality::cases()[0]->value,
            'scheduled_at' => '2026-08-10 10:00:00',
            'deadline_at' => null,
        ]
        : [
            'modality' => null,
            'scheduled_at' => null,
            'deadline_at' => '2026-08-15 23:59:00',
        ];

    Livewire::test(CreateTechnicalAssessment::class)
        ->fillForm(assessmentFormData($application, [
            'test_type' => $type->value,
            'received_at' => '2026-07-31 10:00:00',
            ...$planningData,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $assessment = $application->technicalAssessments()->sole();
    $history = $assessment->history()->sole();
    $event = $assessment->events()->sole();

    $expectedPlanningDate = $type === TechnicalAssessmentType::Live
        ? '2026-08-10'
        : '2026-08-15';

    expect($assessment->test_type)
        ->toBe($type)
        ->and($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->result)
        ->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->received_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($history->type)
        ->toBe(TechnicalAssessmentEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->type)
        ->toBe(JobApplicationEventType::TechnicalAssessmentRegistered)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($application->refresh()->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($expectedPlanningDate);
})->with(TechnicalAssessmentType::cases());

test('the technical assessment form rejects future reception dates', function (
    string $receivedAt,
) {
    $application = createAssessmentFormApplication();

    $originalAttributes = $application->refresh()->getAttributes();

    Livewire::test(CreateTechnicalAssessment::class)
        ->fillForm(assessmentFormData($application, [
            'received_at' => $receivedAt,
        ]))
        ->call('create')
        ->assertHasFormErrors(['received_at']);

    expect($application->technicalAssessments()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'future time on the same day' => '2026-08-01 10:00:00',
    'future day' => '2026-08-02 09:00:00',
]);

test('editing a retrospectively registered technical assessment preserves its reception date and follow up', function (
    TechnicalAssessmentType $type,
) {
    $application = createAssessmentFormApplication();

    $planningData = $type === TechnicalAssessmentType::Live
        ? [
            'modality' => TechnicalAssessmentModality::cases()[0]->value,
            'scheduled_at' => '2026-08-10 10:00:00',
            'deadline_at' => null,
        ]
        : [
            'modality' => null,
            'scheduled_at' => null,
            'deadline_at' => '2026-08-15 23:59:00',
        ];

    Livewire::test(CreateTechnicalAssessment::class)
        ->fillForm(assessmentFormData($application, [
            'test_type' => $type->value,
            'received_at' => '2026-07-31 10:00:00',
            ...$planningData,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $assessment = $application->technicalAssessments()->sole();

    $originalAttributes = $application->refresh()->getAttributes();
    $originalCreatedAt = $assessment->created_at->toDateTimeString();
    $originalPlanningDate = $assessment->getPlanningDate()?->toDateTimeString();

    $planningField = $type === TechnicalAssessmentType::Live
        ? 'scheduled_at'
        : 'deadline_at';

    Livewire::test(EditTechnicalAssessment::class, [
        'record' => $assessment->getRouteKey(),
    ])
        ->assertFormFieldIsDisabled('job_application_id')
        ->assertFormFieldIsDisabled('test_type')
        ->assertFormFieldIsDisabled('received_at')
        ->assertFormFieldIsDisabled($planningField)
        ->fillForm([
            'notes' => 'Updated historical assessment details.',
            'delivery_url' => 'https://example.com/delivery',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($assessment->refresh()->notes)
        ->toBe('Updated historical assessment details.')
        ->and($assessment->delivery_url)
        ->toBe('https://example.com/delivery')
        ->and($assessment->received_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->created_at?->toDateTimeString())
        ->toBe($originalCreatedAt)
        ->and($assessment->getPlanningDate()?->toDateTimeString())
        ->toBe($originalPlanningDate)
        ->and($assessment->test_type)
        ->toBe($type)
        ->and($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->result)
        ->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->history()->count('*'))
        ->toBe(2)
        ->and($assessment->history()->where(
            'type',
            TechnicalAssessmentEventType::DetailsUpdated->value,
        )->count('*'))
        ->toBe(1)
        ->and($assessment->events()->count('*'))
        ->toBe(1)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with(TechnicalAssessmentType::cases());
