<?php

use App\Enums\ApplicationStatus;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\AttachmentsRelationManager;
use App\Filament\Resources\JobApplications\RelationManagers\EventsRelationManager;
use App\Filament\Resources\JobApplications\RelationManagers\InterviewsRelationManager;
use App\Filament\Resources\JobApplications\RelationManagers\TechnicalAssessmentsRelationManager;
use App\Filament\Resources\TechnicalAssessments\Pages\EditTechnicalAssessment;
use App\Filament\Resources\TechnicalAssessments\RelationManagers\AttachmentsRelationManager as TechnicalAssessmentAttachmentsRelationManager;
use App\Models\JobApplication;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());
});

dataset('transactional relation managers', [
    'application events' => [
        EventsRelationManager::class,
        false,
    ],
    'application interviews' => [
        InterviewsRelationManager::class,
        false,
    ],
    'application technical assessments' => [
        TechnicalAssessmentsRelationManager::class,
        false,
    ],
    'application attachments' => [
        AttachmentsRelationManager::class,
        false,
    ],
    'technical assessment attachments' => [
        TechnicalAssessmentAttachmentsRelationManager::class,
        true,
    ],
]);

dataset('transactional relation manager actions', [
    'create' => ['create'],
    'edit' => ['edit'],
    'delete' => ['delete'],
]);

test('relation manager write actions enable database transactions', function (
    string $relationManagerClass,
    bool $usesTechnicalAssessment,
    string $actionName,
) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Transactional Relation Manager Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $owner = $application;
    $pageClass = EditJobApplication::class;

    if ($usesTechnicalAssessment) {
        $owner = $application->technicalAssessments()->create([
            'test_type' => TechnicalAssessmentType::AtHome,
            'direction' => TechnicalAssessmentDirection::Received,
            'status' => TechnicalAssessmentStatus::Pending,
            'received_at' => now(),
        ]);

        $pageClass = EditTechnicalAssessment::class;
    }

    $component = Livewire::test(
        $relationManagerClass,
        [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ],
    );

    $table = $component->instance()->getTable();

    $action = $table->getAction($actionName);

    expect($action)->not->toBeNull();

    expect($action->hasDatabaseTransactions())
        ->toBeTrue();
})->with('transactional relation managers')
    ->with('transactional relation manager actions');
