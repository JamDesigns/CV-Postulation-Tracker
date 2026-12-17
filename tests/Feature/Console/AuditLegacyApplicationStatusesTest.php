<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobApplicationEventType;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;

use function Pest\Laravel\artisan;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createLegacyAuditApplication(
    string $jobTitle,
    ApplicationStatus $status = ApplicationStatus::FollowUpSent,
): JobApplication {
    $attributes = [
        'company_id' => companyId('Legacy Audit Test Company'),
        'job_title' => $jobTitle,
    ];

    if ($status->isLegacy()) {
        return createLegacyApplication($attributes);
    }

    return JobApplication::query()->create([
        ...$attributes,
        'status' => $status,
    ]);
}

function createLegacyAuditFollowUp(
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

test('it reports when no legacy applications exist', function () {
    artisan('applications:audit-legacy-statuses')
        ->expectsOutput('No applications with legacy statuses found.')
        ->assertSuccessful();
});

test('it ignores applications with active statuses', function () {
    foreach (ApplicationStatus::activeCases() as $status) {
        createLegacyAuditApplication(
            'Active application '.$status->value,
            $status,
        );
    }

    artisan('applications:audit-legacy-statuses')
        ->expectsOutput('No applications with legacy statuses found.')
        ->assertSuccessful();
});

test('it reports resolved legacy applications', function () {
    $application = createLegacyAuditApplication('Resolved application');

    createLegacyAuditFollowUp(
        $application,
        ApplicationStatus::Responded,
    );

    artisan('applications:audit-legacy-statuses')
        ->expectsTable([
            'ID',
            'Company',
            'Job title',
            'Current status',
            'Proposed status',
            'Resolution',
        ], [
            [
                $application->getKey(),
                'Legacy Audit Test Company',
                'Resolved application',
                'follow_up_sent',
                'responded',
                'Resolved',
            ],
        ])
        ->expectsOutput('Audit summary')
        ->expectsTable([
            'Metric',
            'Total',
        ], [
            ['Legacy applications', 1],
            ['Resolved', 1],
            ['Manual review required', 0],
        ])
        ->expectsOutput('Proposed status distribution')
        ->expectsTable([
            'Status',
            'Applications',
        ], [
            ['responded', 1],
        ])
        ->expectsOutput('Audit completed. No data has been modified.')
        ->assertSuccessful();
});

test('it reports applications requiring manual review', function () {
    $application = createLegacyAuditApplication('Unresolved application');

    artisan('applications:audit-legacy-statuses')
        ->expectsTable([
            'ID',
            'Company',
            'Job title',
            'Current status',
            'Proposed status',
            'Resolution',
        ], [
            [
                $application->getKey(),
                'Legacy Audit Test Company',
                'Unresolved application',
                'follow_up_sent',
                '-',
                'Manual review required',
            ],
        ])
        ->expectsOutput('Audit summary')
        ->expectsTable([
            'Metric',
            'Total',
        ], [
            ['Legacy applications', 1],
            ['Resolved', 0],
            ['Manual review required', 1],
        ])
        ->doesntExpectOutput('Proposed status distribution')
        ->expectsOutput(
            'Some applications require manual review before migration.'
        )
        ->expectsOutput('Audit completed. No data has been modified.')
        ->assertSuccessful();
});

test('it reports the correct distribution for mixed legacy applications', function () {
    $first = createLegacyAuditApplication('First resolved application');
    $second = createLegacyAuditApplication('Second resolved application');
    $third = createLegacyAuditApplication('Third resolved application');
    $unresolved = createLegacyAuditApplication('Unresolved application');

    createLegacyAuditFollowUp($first, ApplicationStatus::Sent);
    createLegacyAuditFollowUp($second, ApplicationStatus::Interview);
    createLegacyAuditFollowUp($third, ApplicationStatus::Sent);

    createLegacyAuditApplication(
        'Active application',
        ApplicationStatus::Responded,
    );

    artisan('applications:audit-legacy-statuses')
        ->expectsTable([
            'ID',
            'Company',
            'Job title',
            'Current status',
            'Proposed status',
            'Resolution',
        ], [
            [
                $first->getKey(),
                'Legacy Audit Test Company',
                'First resolved application',
                'follow_up_sent',
                'sent',
                'Resolved',
            ],
            [
                $second->getKey(),
                'Legacy Audit Test Company',
                'Second resolved application',
                'follow_up_sent',
                'interview',
                'Resolved',
            ],
            [
                $third->getKey(),
                'Legacy Audit Test Company',
                'Third resolved application',
                'follow_up_sent',
                'sent',
                'Resolved',
            ],
            [
                $unresolved->getKey(),
                'Legacy Audit Test Company',
                'Unresolved application',
                'follow_up_sent',
                '-',
                'Manual review required',
            ],
        ])
        ->expectsOutput('Audit summary')
        ->expectsTable([
            'Metric',
            'Total',
        ], [
            ['Legacy applications', 4],
            ['Resolved', 3],
            ['Manual review required', 1],
        ])
        ->expectsOutput('Proposed status distribution')
        ->expectsTable([
            'Status',
            'Applications',
        ], [
            ['interview', 1],
            ['sent', 2],
        ])
        ->expectsOutput(
            'Some applications require manual review before migration.'
        )
        ->expectsOutput('Audit completed. No data has been modified.')
        ->assertSuccessful();
});

test('it does not modify applications or historical events', function () {
    $resolved = createLegacyAuditApplication('Resolved application');
    $unresolved = createLegacyAuditApplication('Unresolved application');

    createLegacyAuditFollowUp(
        $resolved,
        ApplicationStatus::TechnicalTest,
    );

    $resolvedBefore = $resolved->fresh()->getAttributes();
    $unresolvedBefore = $unresolved->fresh()->getAttributes();

    $eventsBefore = $resolved->events()
        ->orderBy('id')
        ->get()
        ->map(fn ($event): array => $event->getAttributes())
        ->all();

    artisan('applications:audit-legacy-statuses')
        ->assertSuccessful();

    expect($resolved->fresh()->getAttributes())
        ->toBe($resolvedBefore)
        ->and($unresolved->fresh()->getAttributes())
        ->toBe($unresolvedBefore)
        ->and(
            $resolved->events()
                ->orderBy('id')
                ->get()
                ->map(fn ($event): array => $event->getAttributes())
                ->all()
        )
        ->toBe($eventsBefore)
        ->and($unresolved->events()->count())
        ->toBe(0);
});

test('it can be executed repeatedly without changing legacy statuses', function () {
    $application = createLegacyAuditApplication('Repeated audit application');

    createLegacyAuditFollowUp(
        $application,
        ApplicationStatus::WaitingFeedback,
    );

    artisan('applications:audit-legacy-statuses')
        ->assertSuccessful();

    artisan('applications:audit-legacy-statuses')
        ->assertSuccessful();

    expect($application->fresh()->status)
        ->toBe(ApplicationStatus::FollowUpSent)
        ->and($application->events()->count())
        ->toBe(1);
});
