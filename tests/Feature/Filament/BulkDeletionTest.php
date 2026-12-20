<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewResult;
use App\Enums\InterviewType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Interviews\Pages\ListInterviews;
use App\Filament\Resources\JobApplications\Pages\ListJobApplications;
use App\Filament\Resources\TechnicalAssessments\Pages\ListTechnicalAssessments;
use App\Models\Contact;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\withoutExceptionHandling;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());

    Carbon::setTestNow('2026-09-13 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createBulkDeletionApplication(string $title): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Bulk Deletion Company'),
        'job_title' => $title,
        'status' => ApplicationStatus::Responded,
    ]);
}

function createBulkDeletionRecord(
    string $modelClass,
    int $sequence,
): Model {
    if ($modelClass === JobApplication::class) {
        return createBulkDeletionApplication(
            'Bulk Application '.$sequence,
        );
    }

    if ($modelClass === Contact::class) {
        return Contact::query()->create([
            'name' => 'Bulk Contact '.$sequence,
        ]);
    }

    $application = createBulkDeletionApplication(
        'Related Application '.$sequence,
    );

    return match ($modelClass) {
        Interview::class => Interview::query()->create([
            'job_application_id' => $application->getKey(),
            'interview_at' => '2026-09-20 10:00:00',
            'interview_type' => InterviewType::Hr,
            'result' => InterviewResult::Pending,
        ]),
        TechnicalAssessment::class => TechnicalAssessment::query()->create([
            'job_application_id' => $application->getKey(),
            'test_type' => TechnicalAssessmentType::AtHome,
            'direction' => TechnicalAssessmentDirection::Received,
            'status' => TechnicalAssessmentStatus::Pending,
            'result' => TechnicalAssessmentResult::Pending,
        ]),
        default => throw new InvalidArgumentException(
            'Unsupported bulk deletion model.',
        ),
    };
}

dataset('transactional bulk deletion resources', [
    'job applications' => [
        JobApplication::class,
        ListJobApplications::class,
    ],
    'interviews' => [
        Interview::class,
        ListInterviews::class,
    ],
    'technical assessments' => [
        TechnicalAssessment::class,
        ListTechnicalAssessments::class,
    ],
    'contacts' => [
        Contact::class,
        ListContacts::class,
    ],
]);

test('it rolls back every selected record when a bulk deletion fails', function (
    string $modelClass,
    string $pageClass,
) {
    $records = collect([
        createBulkDeletionRecord($modelClass, 1),
        createBulkDeletionRecord($modelClass, 2),
        createBulkDeletionRecord($modelClass, 3),
    ]);

    $recordIds = $records
        ->map(fn (Model $record) => $record->getKey())
        ->all();

    $originalRecords = $modelClass::query()
        ->whereKey($recordIds)
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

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
                    'Simulated bulk deletion failure.',
                );
            }
        },
    );

    withoutExceptionHandling();

    expect(fn () => Livewire::test($pageClass)
        ->selectTableRecords($recordIds)
        ->callAction(
            TestAction::make('delete')->table()->bulk(),
        ))->toThrow(
            RuntimeException::class,
            'Simulated bulk deletion failure.',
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
        ->toBe($originalRecords);
})->with('transactional bulk deletion resources');

test('it deletes every selected record when a bulk deletion succeeds', function (
    string $modelClass,
    string $pageClass,
) {
    $firstRecord = createBulkDeletionRecord($modelClass, 1);
    $secondRecord = createBulkDeletionRecord($modelClass, 2);
    $unselectedRecord = createBulkDeletionRecord($modelClass, 3);

    $selectedIds = [
        $firstRecord->getKey(),
        $secondRecord->getKey(),
    ];

    $originalUnselectedRecord = $unselectedRecord
        ->refresh()
        ->getAttributes();

    Livewire::test($pageClass)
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
        ->toBe($originalUnselectedRecord);
})->with('transactional bulk deletion resources');
