<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Widgets\ApplicationStatsOverview;
use App\Models\Interview;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-09-20 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createStatisticsInterviewApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Upcoming Interview Statistics Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
}

function createStatisticsInterview(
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

function upcomingInterviewStatisticsCount(): int
{
    $widget = new class extends ApplicationStatsOverview
    {
        public function statistics(): array
        {
            return $this->getStats();
        }
    };

    foreach ($widget->statistics() as $stat) {
        if ($stat->getLabel() === __('dashboard.stats.upcoming_interviews')) {
            return (int) $stat->getValue();
        }
    }

    throw new RuntimeException(
        'Upcoming interviews statistic not found.',
    );
}

test('it reports zero upcoming interviews when no interviews exist', function () {
    expect(upcomingInterviewStatisticsCount())->toBe(0);
});

test('it counts scheduled interviews pending completion', function (
    InterviewStatus $status,
) {
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'status' => $status,
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(1);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

test('it counts asynchronous interviews pending completion', function (
    InterviewStatus $status,
) {
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'status' => $status,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(1);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

test('it excludes interviews that are no longer pending completion', function (
    InterviewStatus $status,
    InterviewResult $result,
) {
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'status' => $status,
        'result' => $result,
    ]);

    createStatisticsInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'status' => $status,
        'result' => $result,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(0);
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
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'status' => $status,
        'interview_at' => '2026-09-19 10:00:00',
    ]);

    createStatisticsInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'status' => $status,
        'interview_at' => null,
        'deadline_at' => '2026-09-19 23:59:00',
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(0);
})->with([
    InterviewStatus::Confirmed,
    InterviewStatus::InProgress,
]);

test('it excludes interviews without a planning date', function () {
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'scheduling_type' => null,
        'interview_at' => null,
    ]);

    createStatisticsInterview($application, [
        'interview_at' => null,
    ]);

    createStatisticsInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => null,
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(0);
});

test('it counts interviews whose planning date matches the current time', function () {
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'interview_at' => now(),
    ]);

    createStatisticsInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'interview_at' => null,
        'deadline_at' => now(),
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(2);
});

test('it counts individual upcoming interviews across applications', function () {
    $firstApplication = createStatisticsInterviewApplication();

    $secondApplication = JobApplication::query()->create([
        'company_id' => companyId('Second Interview Statistics Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    createStatisticsInterview($firstApplication);

    createStatisticsInterview($firstApplication, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    createStatisticsInterview($secondApplication, [
        'status' => InterviewStatus::InProgress,
        'interview_at' => '2026-09-24 10:00:00',
    ]);

    createStatisticsInterview($secondApplication, [
        'status' => InterviewStatus::Cancelled,
        'interview_at' => '2026-09-25 10:00:00',
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(3);
});

test('it updates the upcoming interview count when an interview is completed', function () {
    $application = createStatisticsInterviewApplication();

    $interview = createStatisticsInterview($application);

    expect(upcomingInterviewStatisticsCount())->toBe(1);

    $interview->forceFill([
        'status' => InterviewStatus::Completed,
        'finished_at' => now(),
    ])->save();

    expect(upcomingInterviewStatisticsCount())->toBe(0);
});

test('it updates the upcoming interview count as planning dates expire', function () {
    $application = createStatisticsInterviewApplication();

    createStatisticsInterview($application, [
        'interview_at' => '2026-09-22 10:00:00',
    ]);

    createStatisticsInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_type' => InterviewType::Technical,
        'interview_at' => null,
        'deadline_at' => '2026-09-23 23:59:00',
    ]);

    expect(upcomingInterviewStatisticsCount())->toBe(2);

    Carbon::setTestNow('2026-09-22 10:00:01');

    expect(upcomingInterviewStatisticsCount())->toBe(1);

    Carbon::setTestNow('2026-09-24 00:00:00');

    expect(upcomingInterviewStatisticsCount())->toBe(0);
});
