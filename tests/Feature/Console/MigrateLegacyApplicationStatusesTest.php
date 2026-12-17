<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobApplicationEventType;
use App\Models\JobApplication;
use App\Services\LegacyApplicationStatusResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;
use function Pest\Laravel\mock;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createLegacyMigrationApplication(
    string $jobTitle,
    ApplicationStatus $status = ApplicationStatus::FollowUpSent,
): JobApplication {
    $attributes = [
        'company_id' => companyId('Legacy Migration Test Company'),
        'job_title' => $jobTitle,
        'sent_at' => '2026-12-01',
        'next_step' => 'Wait for follow up response',
        'next_action_at' => '2026-12-09',
    ];

    if ($status->isLegacy()) {
        return createLegacyApplication($attributes);
    }

    return JobApplication::query()->create([
        ...$attributes,
        'status' => $status,
    ]);
}

function createLegacyMigrationFollowUp(
    JobApplication $application,
    ApplicationStatus $previousStatus,
): void {
    $application->events()->make([
        'type' => JobApplicationEventType::FollowUpSent,
        'occurred_at' => '2026-12-02 10:00:00',
        'title' => 'Historical follow up',
        'status_from' => $previousStatus,
        'status_to' => ApplicationStatus::FollowUpSent,
    ])->saveQuietly();
}

test('it requires explicit authorization to migrate legacy statuses', function () {
    $application = createLegacyMigrationApplication('Legacy application');

    createLegacyMigrationFollowUp(
        $application,
        ApplicationStatus::Sent,
    );

    artisan('applications:migrate-legacy-statuses')
        ->expectsOutput(
            'Migration requires the explicit --apply option.'
        )
        ->expectsOutput(
            'Run applications:audit-legacy-statuses to review the proposed changes.'
        )
        ->assertFailed();

    expect($application->fresh()->status)
        ->toBe(ApplicationStatus::FollowUpSent);
});

test('it succeeds when no legacy applications exist', function () {
    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput('No applications with legacy statuses found.')
        ->assertSuccessful();
});

test('it ignores applications with active statuses', function () {
    $applications = [];

    foreach (ApplicationStatus::activeCases() as $status) {
        $application = createLegacyMigrationApplication(
            'Active application '.$status->value,
            $status,
        );

        $applications[] = [
            'application' => $application,
            'attributes' => $application->fresh()->getAttributes(),
        ];
    }

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput('No applications with legacy statuses found.')
        ->assertSuccessful();

    foreach ($applications as $item) {
        expect($item['application']->fresh()->getAttributes())
            ->toBe($item['attributes']);
    }
});

test('it migrates a legacy application to its recovered status', function (
    ApplicationStatus $status,
) {
    $application = createLegacyMigrationApplication('Legacy application');

    createLegacyMigrationFollowUp($application, $status);

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput('Migrated status distribution')
        ->expectsTable([
            'Status',
            'Applications',
        ], [
            [$status->value, 1],
        ])
        ->expectsOutput('1 legacy applications migrated.')
        ->assertSuccessful();

    expect($application->fresh()->status)->toBe($status);
})->with([
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
]);

test('it migrates multiple applications and reports the correct distribution', function () {
    $first = createLegacyMigrationApplication('First application');
    $second = createLegacyMigrationApplication('Second application');
    $third = createLegacyMigrationApplication('Third application');

    createLegacyMigrationFollowUp($first, ApplicationStatus::Sent);
    createLegacyMigrationFollowUp($second, ApplicationStatus::Interview);
    createLegacyMigrationFollowUp($third, ApplicationStatus::Sent);

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput('Migrated status distribution')
        ->expectsTable([
            'Status',
            'Applications',
        ], [
            ['interview', 1],
            ['sent', 2],
        ])
        ->expectsOutput('3 legacy applications migrated.')
        ->assertSuccessful();

    expect($first->fresh()->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($second->fresh()->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($third->fresh()->status)
        ->toBe(ApplicationStatus::Sent)
        ->and(
            JobApplication::query()
                ->where('status', ApplicationStatus::FollowUpSent->value)
                ->count('*')
        )
        ->toBe(0);
});

test('it cancels the entire migration when an application cannot be resolved', function () {
    $resolved = createLegacyMigrationApplication('Resolved application');
    $unresolved = createLegacyMigrationApplication('Unresolved application');

    createLegacyMigrationFollowUp(
        $resolved,
        ApplicationStatus::Responded,
    );

    $resolvedBefore = $resolved->fresh()->getAttributes();
    $unresolvedBefore = $unresolved->fresh()->getAttributes();

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput(
            'Migration cancelled. Some applications require manual review.'
        )
        ->expectsOutput(
            'Unresolved application IDs: '.$unresolved->getKey()
        )
        ->expectsOutput('No data has been modified.')
        ->assertFailed();

    expect($resolved->fresh()->getAttributes())
        ->toBe($resolvedBefore)
        ->and($unresolved->fresh()->getAttributes())
        ->toBe($unresolvedBefore);
});

test('it preserves all application attributes except the migrated status', function () {
    $application = createLegacyMigrationApplication('Legacy application');

    createLegacyMigrationFollowUp(
        $application,
        ApplicationStatus::Interview,
    );

    $expectedAttributes = $application->fresh()->getAttributes();

    $expectedAttributes['status'] = ApplicationStatus::Interview->value;

    Carbon::setTestNow('2026-12-15 12:00:00');

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])->assertSuccessful();

    expect($application->fresh()->getAttributes())
        ->toBe($expectedAttributes);
});

test('it preserves historical events without creating new ones', function () {
    $application = createLegacyMigrationApplication('Legacy application');

    createLegacyMigrationFollowUp(
        $application,
        ApplicationStatus::TechnicalTest,
    );

    $eventsBefore = $application->events()
        ->orderBy('id', 'asc')
        ->get()
        ->map(fn ($event): array => $event->getAttributes())
        ->all();

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])->assertSuccessful();

    expect(
        $application->events()
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($event): array => $event->getAttributes())
            ->all()
    )->toBe($eventsBefore);
});

test('it rolls back changes when an exception occurs during migration', function () {
    $first = createLegacyMigrationApplication('First application');
    $second = createLegacyMigrationApplication('Second application');

    createLegacyMigrationFollowUp($first, ApplicationStatus::Sent);
    createLegacyMigrationFollowUp($second, ApplicationStatus::Responded);

    $firstBefore = $first->fresh()->getAttributes();
    $secondBefore = $second->fresh()->getAttributes();

    $connection = DB::connection();
    $originalDispatcher = $connection->getEventDispatcher();

    $dispatcher = clone $originalDispatcher;

    $connection->setEventDispatcher($dispatcher);

    $updates = 0;

    $connection->listen(function ($query) use (&$updates): void {
        if (
            ! str_starts_with(
                strtolower(ltrim($query->sql)),
                'update',
            )
            || ! str_contains(
                strtolower($query->sql),
                'job_applications',
            )
        ) {
            return;
        }

        $updates++;

        if ($updates === 2) {
            throw new RuntimeException('Simulated migration failure');
        }
    });

    try {
        artisan('applications:migrate-legacy-statuses', [
            '--apply' => true,
        ])
            ->expectsOutput(
                'Migration failed. All changes have been rolled back.'
            )
            ->expectsOutput('Simulated migration failure')
            ->assertFailed();
    } finally {
        $connection->setEventDispatcher($originalDispatcher);
    }

    expect($updates)
        ->toBe(2)
        ->and($first->fresh()->getAttributes())
        ->toBe($firstBefore)
        ->and($second->fresh()->getAttributes())
        ->toBe($secondBefore);
});

test('it rejects a legacy status returned by the resolver', function () {
    $application = createLegacyMigrationApplication('Legacy application');

    mock(LegacyApplicationStatusResolver::class)
        ->shouldReceive('resolve')
        ->once()
        ->andReturn(ApplicationStatus::FollowUpSent);

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput(
            'Migration cancelled. Some applications require manual review.'
        )
        ->assertFailed();

    expect($application->fresh()->status)
        ->toBe(ApplicationStatus::FollowUpSent);
});

test('it can be executed repeatedly without modifying migrated applications', function () {
    $application = createLegacyMigrationApplication('Legacy application');

    createLegacyMigrationFollowUp(
        $application,
        ApplicationStatus::WaitingFeedback,
    );

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])->assertSuccessful();

    $attributesAfterMigration = $application->fresh()->getAttributes();

    artisan('applications:migrate-legacy-statuses', [
        '--apply' => true,
    ])
        ->expectsOutput('No applications with legacy statuses found.')
        ->assertSuccessful();

    expect($application->fresh()->getAttributes())
        ->toBe($attributesAfterMigration)
        ->and($application->fresh()->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->events()->count())
        ->toBe(1);
});
