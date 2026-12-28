<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\TechnicalAssessmentsRelationManager;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Models\User;
use App\Services\TechnicalAssessmentLifecycleService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $user = new User([
        'name' => 'Technical Assessments Relation Manager Test User',
        'email' => 'technical-assessments-relation-manager@example.com',
        'password' => 'password',
    ]);
    $user->save();
    Livewire::actingAs($user);
    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createAssessmentRelationApplication(string $company = 'Technical Assessments Relation Manager Test Company'): JobApplication
{
    $application = JobApplication::query()->create([
        'company_id' => companyId($company),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
    Carbon::setTestNow('2026-08-31 09:00:00');

    return $application;
}

function assessmentRelationComponent(JobApplication $application)
{
    return Livewire::test(TechnicalAssessmentsRelationManager::class, [
        'ownerRecord' => $application->refresh(),
        'pageClass' => EditJobApplication::class,
    ]);
}

function registerRelationAssessment(JobApplication $application, array $attributes = []): TechnicalAssessment
{
    return app(TechnicalAssessmentLifecycleService::class)->register($application, array_replace([
        'test_type' => TechnicalAssessmentType::AtHome->value,
        'direction' => TechnicalAssessmentDirection::Received->value,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ], $attributes));
}

test('it can load the technical assessments relation manager', function () {
    $application = createAssessmentRelationApplication();
    assessmentRelationComponent($application)->assertOk()->assertCountTableRecords(0);
});

test('it only shows technical assessments from the owner job application', function () {
    $application = createAssessmentRelationApplication('Owner Technical Assessment Company');
    Carbon::setTestNow('2026-08-01 09:00:00');
    $other = createAssessmentRelationApplication('Other Technical Assessment Company');
    $assessment = registerRelationAssessment($application);
    $otherAssessment = registerRelationAssessment($other);

    assessmentRelationComponent($application)
        ->assertCanSeeTableRecords([$assessment])
        ->assertCanNotSeeTableRecords([$otherAssessment]);
});

test('it can create a technical assessment for the owner job application', function () {
    $application = createAssessmentRelationApplication('Create Technical Assessment Company');
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('create')->table(), data: [
            'test_type' => TechnicalAssessmentType::AtHome->value,
            'direction' => TechnicalAssessmentDirection::Received->value,
            'received_at' => '2026-08-15 09:00:00',
            'deadline_at' => '2026-08-25 23:59:00',
            'notes' => 'Technical assessment created from relation manager test.',
        ])->assertHasNoFormErrors();

    $assessment = $application->technicalAssessments()->sole();
    expect($assessment->job_application_id)->toBe($application->id)
        ->and($assessment->test_type)->toBe(TechnicalAssessmentType::AtHome)
        ->and($assessment->direction)->toBe(TechnicalAssessmentDirection::Received)
        ->and($assessment->status)->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->result)->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->received_at?->format('Y-m-d H:i'))->toBe('2026-08-15 09:00')
        ->and($assessment->deadline_at?->format('Y-m-d H:i'))->toBe('2026-08-25 23:59')
        ->and($assessment->notes)->toBe('Technical assessment created from relation manager test.')
        ->and($assessment->history()->sole()->type)->toBe(TechnicalAssessmentEventType::Registered)
        ->and($assessment->events()->sole()->type)->toBe(JobApplicationEventType::TechnicalAssessmentRegistered)
        ->and($application->refresh()->status)->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_technical_assessment_id)->toBe($assessment->getKey())
        ->and($application->next_action_at?->toDateString())->toBe('2026-08-25');
});

test('it requires a modality for live technical assessments', function () {
    $application = createAssessmentRelationApplication('Live Technical Assessment Company');
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('create')->table(), data: [
            'test_type' => TechnicalAssessmentType::Live->value,
            'modality' => null,
            'direction' => TechnicalAssessmentDirection::Received->value,
        ])->assertHasFormErrors(['modality' => 'required']);
    expect($application->technicalAssessments()->count())->toBe(0);
});

test('it requires a result when registering the final technical assessment result', function () {
    $application = createAssessmentRelationApplication('Finished Technical Assessment Validation Company');
    $assessment = registerRelationAssessment($application);
    $original = $assessment->getAttributes();
    $originalApplication = $application->refresh()->getAttributes();
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('registerTechnicalAssessmentResult')->table($assessment), data: [
            'result' => null,
            'occurred_at' => '2026-08-20 17:00:00',
        ])->assertHasFormErrors(['result' => 'required']);
    expect($assessment->refresh()->getAttributes())->toBe($original)
        ->and($application->refresh()->getAttributes())->toBe($originalApplication)
        ->and($assessment->history()->count())->toBe(1)
        ->and($assessment->events()->count())->toBe(1)
        ->and($application->technicalAssessments()->count())->toBe(1);
});

test('it rejects completing a technical assessment before it was received', function () {
    $application = createAssessmentRelationApplication('Invalid Assessment Dates Company');
    $assessment = registerRelationAssessment($application, ['received_at' => '2026-08-20 09:00:00']);
    $original = $assessment->getAttributes();
    $originalApplication = $application->refresh()->getAttributes();
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('completeTechnicalAssessment')->table($assessment), data: [
            'occurred_at' => '2026-08-19 17:00:00',
        ])->assertHasErrors(['occurred_at']);
    expect($assessment->refresh()->getAttributes())->toBe($original)
        ->and($application->refresh()->getAttributes())->toBe($originalApplication)
        ->and($assessment->history()->count())->toBe(1)
        ->and($assessment->events()->count())->toBe(1)
        ->and($application->technicalAssessments()->count())->toBe(1);
});

test('it can edit a technical assessment from the relation manager', function () {
    $application = createAssessmentRelationApplication('Edit Technical Assessment Company');
    $assessment = registerRelationAssessment($application, ['notes' => 'Original assessment notes.']);
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('edit')->table($assessment), data: [
            'notes' => 'Updated assessment notes.',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->notes)->toBe('Updated assessment notes.')
        ->and($assessment->job_application_id)->toBe($application->id)
        ->and($application->technicalAssessments()->count())->toBe(1)
        ->and($assessment->history()->where('type', TechnicalAssessmentEventType::DetailsUpdated->value)->count())->toBe(1);
});

test('it can delete a technical assessment from the relation manager', function () {
    $application = createAssessmentRelationApplication('Delete Technical Assessment Company');
    $assessment = registerRelationAssessment($application);
    assessmentRelationComponent($application)
        ->assertCanSeeTableRecords([$assessment])
        ->callAction(TestAction::make('delete')->table($assessment))
        ->assertHasNoActionErrors()
        ->assertCanNotSeeTableRecords([$assessment]);
    expect($application->technicalAssessments()->count())->toBe(0)
        ->and($assessment->fresh())->toBeNull()
        ->and($application->refresh()->follow_up_technical_assessment_id)->toBeNull();
});

test('it reschedules a live technical assessment through the relation manager', function () {
    $application = createAssessmentRelationApplication();
    $assessment = registerRelationAssessment($application, [
        'test_type' => TechnicalAssessmentType::Live->value,
        'modality' => TechnicalAssessmentModality::cases()[0]->value,
        'scheduled_at' => '2026-08-25 11:00:00',
    ]);
    assessmentRelationComponent($application)
        ->assertActionHidden(TestAction::make('changeTechnicalAssessmentDeadline')->table($assessment))
        ->callAction(TestAction::make('rescheduleTechnicalAssessment')->table($assessment), data: [
            'scheduled_at' => '2026-09-02 11:00:00',
            'occurred_at' => '2026-08-20 10:00:00',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->scheduled_at?->format('Y-m-d H:i'))->toBe('2026-09-02 11:00')
        ->and($assessment->history()->where('type', TechnicalAssessmentEventType::Rescheduled->value)->count())->toBe(1)
        ->and($application->refresh()->next_action_at?->toDateString())->toBe('2026-09-02');
});

test('it changes the deadline of an at home assessment through the relation manager', function () {
    $application = createAssessmentRelationApplication();
    $assessment = registerRelationAssessment($application);
    assessmentRelationComponent($application)
        ->assertActionHidden(TestAction::make('rescheduleTechnicalAssessment')->table($assessment))
        ->callAction(TestAction::make('changeTechnicalAssessmentDeadline')->table($assessment), data: [
            'deadline_at' => '2026-09-03 23:59:00',
            'occurred_at' => '2026-08-20 10:00:00',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->deadline_at?->format('Y-m-d H:i'))->toBe('2026-09-03 23:59')
        ->and($assessment->history()->where('type', TechnicalAssessmentEventType::DeadlineChanged->value)->count())->toBe(1)
        ->and($application->refresh()->next_action_at?->toDateString())->toBe('2026-09-03');
});

test('it manages the assessment lifecycle from start to final result through the relation manager', function () {
    $application = createAssessmentRelationApplication();
    $assessment = registerRelationAssessment($application);
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('startTechnicalAssessment')->table($assessment), data: [
            'occurred_at' => '2026-08-16 10:00:00',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->status)->toBe(TechnicalAssessmentStatus::InProgress)
        ->and($assessment->started_at?->format('Y-m-d H:i'))->toBe('2026-08-16 10:00');

    assessmentRelationComponent($application)
        ->callAction(TestAction::make('completeTechnicalAssessment')->table($assessment), data: [
            'occurred_at' => '2026-08-17 10:00:00',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->status)->toBe(TechnicalAssessmentStatus::Completed)
        ->and($assessment->finished_at?->format('Y-m-d H:i'))->toBe('2026-08-17 10:00')
        ->and($assessment->result)->toBe(TechnicalAssessmentResult::Pending)
        ->and($application->refresh()->status)->toBe(ApplicationStatus::WaitingFeedback);

    assessmentRelationComponent($application)
        ->callAction(TestAction::make('waitForTechnicalAssessmentFeedback')->table($assessment), data: [
            'occurred_at' => '2026-08-18 10:00:00',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->status)->toBe(TechnicalAssessmentStatus::WaitingFeedback);

    assessmentRelationComponent($application)
        ->callAction(TestAction::make('registerTechnicalAssessmentResult')->table($assessment), data: [
            'result' => TechnicalAssessmentResult::from('passed')->value,
            'occurred_at' => '2026-08-19 10:00:00',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->status)->toBe(TechnicalAssessmentStatus::Finished)
        ->and($assessment->result)->toBe(TechnicalAssessmentResult::from('passed'))
        ->and($assessment->result_communicated_at?->format('Y-m-d H:i'))->toBe('2026-08-19 10:00')
        ->and($application->refresh()->follow_up_technical_assessment_id)->toBeNull()
        ->and($assessment->history()->orderBy('id')->get()->pluck('type')->all())->toBe([
            TechnicalAssessmentEventType::Registered,
            TechnicalAssessmentEventType::Started,
            TechnicalAssessmentEventType::Completed,
            TechnicalAssessmentEventType::WaitingFeedback,
            TechnicalAssessmentEventType::ResultReceived,
        ]);
});

test('it cancels a technical assessment through the relation manager', function () {
    $application = createAssessmentRelationApplication();
    $assessment = registerRelationAssessment($application);
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('cancelTechnicalAssessment')->table($assessment), data: [
            'occurred_at' => '2026-08-20 10:00:00',
            'notes' => 'Assessment cancelled.',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->status)->toBe(TechnicalAssessmentStatus::Cancelled)
        ->and($assessment->cancelled_at?->format('Y-m-d H:i'))->toBe('2026-08-20 10:00')
        ->and($assessment->history()->where('type', TechnicalAssessmentEventType::Cancelled->value)->sole()->notes)->toBe('Assessment cancelled.')
        ->and($application->refresh()->follow_up_technical_assessment_id)->toBeNull();
});

test('it adds an assessment comment without changing its state', function () {
    $application = createAssessmentRelationApplication();
    $assessment = registerRelationAssessment($application);
    $original = $assessment->getAttributes();
    assessmentRelationComponent($application)
        ->callAction(TestAction::make('addTechnicalAssessmentComment')->table($assessment), data: [
            'occurred_at' => '2026-08-20 10:00:00',
            'notes' => 'Additional assessment comment.',
        ])->assertHasNoFormErrors();
    expect($assessment->refresh()->getAttributes())->toBe($original)
        ->and($assessment->history()->where('type', TechnicalAssessmentEventType::CommentAdded->value)->sole()->notes)->toBe('Additional assessment comment.');
});

test('it hides lifecycle transitions for terminal assessments while allowing comments', function (TechnicalAssessmentStatus $status) {
    $application = createAssessmentRelationApplication();
    $assessment = registerRelationAssessment($application);
    $service = app(TechnicalAssessmentLifecycleService::class);
    $assessment = $status === TechnicalAssessmentStatus::Cancelled
        ? $service->cancel($assessment, '2026-08-20 10:00:00')
        : $service->registerResult($assessment, TechnicalAssessmentResult::from('passed'), '2026-08-20 10:00:00');
    $component = assessmentRelationComponent($application);
    foreach ([
        'rescheduleTechnicalAssessment', 'changeTechnicalAssessmentDeadline',
        'startTechnicalAssessment', 'completeTechnicalAssessment',
        'waitForTechnicalAssessmentFeedback', 'registerTechnicalAssessmentResult',
        'cancelTechnicalAssessment',
    ] as $action) {
        $component->assertActionHidden(TestAction::make($action)->table($assessment));
    }
    $component->assertActionVisible(TestAction::make('addTechnicalAssessmentComment')->table($assessment));
})->with([TechnicalAssessmentStatus::Finished, TechnicalAssessmentStatus::Cancelled]);

test('it creates technical assessments received before application creation through the relation manager', function (
    TechnicalAssessmentType $type,
) {
    $application = createAssessmentRelationApplication();

    $planningData = $type === TechnicalAssessmentType::Live
        ? [
            'modality' => TechnicalAssessmentModality::cases()[0]->value,
            'scheduled_at' => '2026-09-10 10:00:00',
        ]
        : [
            'deadline_at' => '2026-09-15 23:59:00',
        ];

    assessmentRelationComponent($application)
        ->callAction(
            TestAction::make('create')->table(),
            data: [
                'test_type' => $type->value,
                'direction' => TechnicalAssessmentDirection::Received->value,
                'received_at' => '2026-07-31 10:00:00',
                ...$planningData,
            ],
        )
        ->assertHasNoFormErrors();

    $assessment = $application->technicalAssessments()->sole();
    $history = $assessment->history()->sole();
    $event = $assessment->events()->sole();

    $expectedPlanningDate = $type === TechnicalAssessmentType::Live
        ? '2026-09-10'
        : '2026-09-15';

    expect($assessment->test_type)
        ->toBe($type)
        ->and($assessment->status)
        ->toBe(TechnicalAssessmentStatus::Pending)
        ->and($assessment->result)
        ->toBe(TechnicalAssessmentResult::Pending)
        ->and($assessment->received_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($assessment->created_at?->toDateTimeString())
        ->toBe('2026-08-31 09:00:00')
        ->and($history->type)
        ->toBe(TechnicalAssessmentEventType::Registered)
        ->and($history->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->type)
        ->toBe(JobApplicationEventType::TechnicalAssessmentRegistered)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($application->refresh()->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe($expectedPlanningDate);
})->with(TechnicalAssessmentType::cases());

test('it completes a technical assessment before application creation through the relation manager', function () {
    $application = createAssessmentRelationApplication();

    $assessment = registerRelationAssessment($application, [
        'received_at' => '2026-07-29 09:00:00',
        'deadline_at' => '2026-07-31 23:59:00',
    ]);

    assessmentRelationComponent($application)
        ->callAction(
            TestAction::make('completeTechnicalAssessment')->table($assessment),
            data: [
                'occurred_at' => '2026-07-31 17:00:00',
                'notes' => 'Assessment completed before application registration.',
            ],
        )
        ->assertHasNoFormErrors();

    expect($assessment->refresh()->status)
        ->toBe(TechnicalAssessmentStatus::Completed)
        ->and($assessment->finished_at?->toDateTimeString())
        ->toBe('2026-07-31 17:00:00')
        ->and($assessment->history()->count('*'))
        ->toBe(2)
        ->and($assessment->history()->where(
            'type',
            TechnicalAssessmentEventType::Completed->value,
        )->sole()->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 17:00:00')
        ->and($assessment->events()->count('*'))
        ->toBe(2)
        ->and($application->refresh()->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00');
});

test('it registers a technical assessment result before application creation through the relation manager', function () {
    $application = createAssessmentRelationApplication();

    $assessment = registerRelationAssessment($application, [
        'received_at' => '2026-07-29 09:00:00',
        'deadline_at' => '2026-07-31 23:59:00',
    ]);

    $assessment = app(TechnicalAssessmentLifecycleService::class)
        ->complete(
            $assessment,
            '2026-07-30 17:00:00',
        );

    assessmentRelationComponent($application)
        ->callAction(
            TestAction::make('registerTechnicalAssessmentResult')->table($assessment),
            data: [
                'result' => TechnicalAssessmentResult::Passed->value,
                'occurred_at' => '2026-07-31 12:00:00',
                'notes' => 'Assessment result received before application registration.',
            ],
        )
        ->assertHasNoFormErrors();

    expect($assessment->refresh()->status)
        ->toBe(TechnicalAssessmentStatus::Finished)
        ->and($assessment->result)
        ->toBe(TechnicalAssessmentResult::Passed)
        ->and($assessment->result_communicated_at?->toDateTimeString())
        ->toBe('2026-07-31 12:00:00')
        ->and($assessment->history()->count('*'))
        ->toBe(3)
        ->and($assessment->events()->where(
            'type',
            JobApplicationEventType::TechnicalAssessmentResultReceived->value,
        )->sole()->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 12:00:00')
        ->and($application->refresh()->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull();
});
