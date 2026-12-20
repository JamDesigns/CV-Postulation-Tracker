<?php

use App\Enums\ApplicationStatus;
use App\Enums\AttachmentCategory;
use App\Enums\AttachmentDirection;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\AttachmentsRelationManager;
use App\Filament\Resources\JobApplications\RelationManagers\EventsRelationManager;
use App\Filament\Resources\TechnicalAssessments\Pages\EditTechnicalAssessment;
use App\Filament\Resources\TechnicalAssessments\RelationManagers\AttachmentsRelationManager as TechnicalAssessmentAttachmentsRelationManager;
use App\Models\Attachment;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\withoutExceptionHandling;

beforeEach(function (): void {
    Storage::fake('local');

    Livewire::actingAs(User::factory()->create());

    Carbon::setTestNow('2026-09-13 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

dataset('transactional relation manager bulk deletions', [
    'application events' => [
        'events',
        EventsRelationManager::class,
        EditJobApplication::class,
        JobApplicationEvent::class,
    ],
    'application attachments' => [
        'application_attachments',
        AttachmentsRelationManager::class,
        EditJobApplication::class,
        Attachment::class,
    ],
    'technical assessment attachments' => [
        'assessment_attachments',
        TechnicalAssessmentAttachmentsRelationManager::class,
        EditTechnicalAssessment::class,
        Attachment::class,
    ],
]);

function createRelationManagerBulkDeletionScenario(
    string $resource,
): array {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Relation Manager Bulk Deletion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'sent_at' => '2026-09-10',
    ]);

    $owner = $application;

    if ($resource === 'assessment_attachments') {
        $owner = $application->technicalAssessments()->create([
            'test_type' => TechnicalAssessmentType::AtHome,
            'direction' => TechnicalAssessmentDirection::Received,
            'status' => TechnicalAssessmentStatus::Pending,
            'received_at' => now(),
        ]);
    }

    $records = collect();

    for ($sequence = 1; $sequence <= 3; $sequence++) {
        if ($resource === 'events') {
            $event = $application->events()->create([
                'type' => JobApplicationEventType::ManualNote,
                'occurred_at' => now(),
                'title' => 'Bulk Event '.$sequence,
                'body' => 'Original event content '.$sequence,
            ]);

            $records->push($event);

            continue;
        }

        $filePath = 'attachments/bulk-deletion/document-'
            .$sequence
            .'.txt';

        Storage::disk('local')->put(
            $filePath,
            'Original attachment content '.$sequence,
        );

        $attachment = $owner->attachments()->create([
            'job_application_id' => $application->getKey(),
            'name' => 'Bulk Attachment '.$sequence,
            'category' => $resource === 'assessment_attachments'
                ? AttachmentCategory::TechnicalTest
                : AttachmentCategory::Application,
            'direction' => AttachmentDirection::Internal,
            'file_path' => $filePath,
            'original_name' => basename($filePath),
        ]);

        $records->push($attachment);
    }

    return [
        'application' => $application->refresh(),
        'owner' => $owner->refresh(),
        'records' => $records,
    ];
}

test('it restores every selected related record when a bulk deletion fails', function (
    string $resource,
    string $relationManagerClass,
    string $pageClass,
    string $modelClass,
) {
    $scenario = createRelationManagerBulkDeletionScenario(
        $resource,
    );

    $application = $scenario['application'];
    $owner = $scenario['owner'];
    $records = $scenario['records'];

    $recordIds = $records
        ->map(fn (Model $record) => $record->getKey())
        ->all();

    $originalApplication = $application->getAttributes();
    $originalOwner = $owner->getAttributes();

    $originalRecords = $modelClass::query()
        ->whereKey($recordIds)
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

    $originalFiles = [];

    if ($modelClass === Attachment::class) {
        foreach ($records as $record) {
            /** @var Attachment $record */
            $originalFiles[$record->file_path] = Storage::disk('local')
                ->get($record->file_path);
        }
    }

    $deletedRecords = 0;

    $modelClass::deleted(
        function (Model $record) use (
            $recordIds,
            &$deletedRecords,
        ): void {
            if (! in_array($record->getKey(), $recordIds, true)) {
                return;
            }

            $deletedRecords++;

            if ($deletedRecords === 2) {
                throw new RuntimeException(
                    'Simulated related record bulk deletion failure.',
                );
            }
        },
    );

    withoutExceptionHandling();

    expect(fn () => Livewire::test(
        $relationManagerClass,
        [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ],
    )
        ->assertCanSeeTableRecords($records)
        ->selectTableRecords($recordIds)
        ->callAction(
            TestAction::make('delete')->table()->bulk(),
        ))->toThrow(
            RuntimeException::class,
            'Simulated related record bulk deletion failure.',
        );

    expect($deletedRecords)
        ->toBe(2)
        ->and(
            $modelClass::query()
                ->whereKey($recordIds)
                ->orderBy('id', 'asc')
                ->get()
                ->toArray(),
        )
        ->toBe($originalRecords)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplication)
        ->and($owner->refresh()->getAttributes())
        ->toBe($originalOwner);

    foreach ($originalFiles as $filePath => $content) {
        expect(Storage::disk('local')->exists($filePath))
            ->toBeTrue()
            ->and(Storage::disk('local')->get($filePath))
            ->toBe($content);
    }
})->with('transactional relation manager bulk deletions');

test('it deletes only selected related records when a bulk deletion succeeds', function (
    string $resource,
    string $relationManagerClass,
    string $pageClass,
    string $modelClass,
) {
    $scenario = createRelationManagerBulkDeletionScenario(
        $resource,
    );

    $application = $scenario['application'];
    $owner = $scenario['owner'];
    $records = $scenario['records'];

    $firstRecord = $records->get(0);
    $secondRecord = $records->get(1);
    $unselectedRecord = $records->get(2);

    $selectedIds = [
        $firstRecord->getKey(),
        $secondRecord->getKey(),
    ];

    $originalApplication = $application->getAttributes();
    $originalOwner = $owner->getAttributes();

    $originalUnselectedRecord = $unselectedRecord
        ->refresh()
        ->getAttributes();

    $selectedFilePaths = [];
    $unselectedFilePath = null;
    $unselectedFileContent = null;

    if ($modelClass === Attachment::class) {
        /** @var Attachment $firstRecord */
        /** @var Attachment $secondRecord */
        /** @var Attachment $unselectedRecord */
        $selectedFilePaths = [
            $firstRecord->file_path,
            $secondRecord->file_path,
        ];

        $unselectedFilePath = $unselectedRecord->file_path;

        $unselectedFileContent = Storage::disk('local')
            ->get($unselectedFilePath);
    }

    Livewire::test(
        $relationManagerClass,
        [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ],
    )
        ->assertCanSeeTableRecords($records)
        ->selectTableRecords($selectedIds)
        ->callAction(
            TestAction::make('delete')->table()->bulk(),
        )
        ->assertHasNoFormErrors();

    expect(
        $modelClass::query()
            ->whereKey($selectedIds)
            ->count('*'),
    )->toBe(0)
        ->and($unselectedRecord->refresh()->getAttributes())
        ->toBe($originalUnselectedRecord)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplication)
        ->and($owner->refresh()->getAttributes())
        ->toBe($originalOwner);

    foreach ($selectedFilePaths as $filePath) {
        expect(Storage::disk('local')->exists($filePath))
            ->toBeFalse();
    }

    if ($unselectedFilePath !== null) {
        expect(Storage::disk('local')->exists($unselectedFilePath))
            ->toBeTrue()
            ->and(Storage::disk('local')->get($unselectedFilePath))
            ->toBe($unselectedFileContent);
    }
})->with('transactional relation manager bulk deletions');
