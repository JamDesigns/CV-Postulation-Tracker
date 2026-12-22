<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Widgets\UpcomingInterviewsTable;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    Carbon::setTestNow('2026-09-20 10:00:00');

    $user = new User([
        'name' => 'Upcoming Interviews Test User',
        'email' => 'upcoming-interviews@example.com',
        'password' => 'password',
    ]);

    $user->save();

    Livewire::actingAs($user);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createUpcomingInterviewsApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Upcoming Interviews Test Company'),
        'job_title' => 'Senior Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function createUpcomingWidgetInterview(
    JobApplication $application,
    array $overrides = [],
): Interview {
    return $application->interviews()->create(array_replace([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
        'result' => InterviewResult::Pending,
        'interview_at' => '2026-09-22 10:00:00',
    ], $overrides));
}

test('it shows future scheduled interviews pending completion', function (
    InterviewStatus $status,
) {
    $application = createUpcomingInterviewsApplication();

    $interview = createUpcomingWidgetInterview($application, [
        'status' => $status,
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanSeeTableRecords([$interview]);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

test('it shows asynchronous interviews with future deadlines pending completion', function (
    InterviewStatus $status,
) {
    $application = createUpcomingInterviewsApplication();

    $interview = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'status' => $status,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanSeeTableRecords([$interview]);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

test('it excludes interviews that are no longer pending completion', function (
    InterviewStatus $status,
    InterviewResult $result,
) {
    $application = createUpcomingInterviewsApplication();

    $scheduled = createUpcomingWidgetInterview($application, [
        'status' => $status,
        'result' => $result,
    ]);

    $asynchronous = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'status' => $status,
        'result' => $result,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanNotSeeTableRecords([
            $scheduled,
            $asynchronous,
        ]);
})->with([
    'completed' => [
        InterviewStatus::Completed,
        InterviewResult::Pending,
    ],
    'waiting feedback' => [
        InterviewStatus::WaitingFeedback,
        InterviewResult::Pending,
    ],
    'finished passed' => [
        InterviewStatus::Finished,
        InterviewResult::Passed,
    ],
    'finished rejected' => [
        InterviewStatus::Finished,
        InterviewResult::Rejected,
    ],
    'cancelled' => [
        InterviewStatus::Cancelled,
        InterviewResult::Pending,
    ],
]);

test('it excludes overdue interviews pending completion', function (
    InterviewStatus $status,
) {
    $application = createUpcomingInterviewsApplication();

    $scheduled = createUpcomingWidgetInterview($application, [
        'status' => $status,
        'interview_at' => '2026-09-19 10:00:00',
    ]);

    $asynchronous = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'status' => $status,
        'interview_at' => null,
        'deadline_at' => '2026-09-19 23:59:00',
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanNotSeeTableRecords([
            $scheduled,
            $asynchronous,
        ]);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

test('it excludes interviews without a planning date', function () {
    $application = createUpcomingInterviewsApplication();

    $legacy = createUpcomingWidgetInterview($application, [
        'scheduling_type' => null,
        'interview_at' => null,
    ]);

    $scheduled = createUpcomingWidgetInterview($application, [
        'interview_at' => null,
    ]);

    $asynchronous = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => null,
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanNotSeeTableRecords([
            $legacy,
            $scheduled,
            $asynchronous,
        ]);
});

test('it includes interviews whose planning date matches the current time', function () {
    $application = createUpcomingInterviewsApplication();

    $scheduled = createUpcomingWidgetInterview($application, [
        'interview_at' => now(),
    ]);

    $asynchronous = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'interview_at' => null,
        'deadline_at' => now(),
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanSeeTableRecords([
            $scheduled,
            $asynchronous,
        ]);
});

test('it sorts scheduled and asynchronous interviews by their planning date', function () {
    $application = createUpcomingInterviewsApplication();

    $last = createUpcomingWidgetInterview($application, [
        'interview_at' => '2026-09-25 10:00:00',
    ]);

    $first = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-09-21 23:59:00',
    ]);

    $third = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-09-24 23:59:00',
    ]);

    $second = createUpcomingWidgetInterview($application, [
        'interview_at' => '2026-09-22 10:00:00',
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanSeeTableRecords([
            $first,
            $second,
            $third,
            $last,
        ], inOrder: true);
});

test('it sorts interviews with identical planning dates by ascending id', function () {
    $application = createUpcomingInterviewsApplication();

    $first = createUpcomingWidgetInterview($application, [
        'interview_at' => '2026-09-22 10:00:00',
    ]);

    $second = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-09-22 10:00:00',
    ]);

    $third = createUpcomingWidgetInterview($application, [
        'interview_type' => InterviewType::Technical,
        'interview_at' => '2026-09-22 10:00:00',
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertCanSeeTableRecords([
            $first,
            $second,
            $third,
        ], inOrder: true);
});

test('it displays the planning date according to the interview scheduling type', function () {
    $application = createUpcomingInterviewsApplication();

    $scheduled = createUpcomingWidgetInterview($application, [
        'interview_at' => '2026-09-22 10:30:00',
    ]);

    $asynchronous = createUpcomingWidgetInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    Livewire::test(UpcomingInterviewsTable::class)
        ->assertTableColumnStateSet(
            'planning_date',
            $scheduled->getPlanningDate(),
            record: $scheduled,
        )
        ->assertTableColumnStateSet(
            'planning_date',
            $asynchronous->getPlanningDate(),
            record: $asynchronous,
        );
});
