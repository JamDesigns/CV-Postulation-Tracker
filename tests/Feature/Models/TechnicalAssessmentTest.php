<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('it synchronizes the application when a technical assessment is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Technical Assessment Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-08-18',
    ]);

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it sets the application to waiting feedback when a finished assessment is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Finished Assessment Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => 'Complete technical assessment',
        'next_action_at' => '2026-08-25',
    ]);

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-15 09:00:00',
        'finished_at' => '2026-08-20 17:00:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($jobApplication->next_action_at)
        ->toBeNull();
});

test('it preserves the application state when a cancelled assessment is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Cancelled Assessment Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-08-18',
    ]);

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-08-15 09:00:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($jobApplication->next_step)
        ->toBe('Review response')
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-08-18');
});

test('it preserves final application statuses when a technical assessment is created', function (ApplicationStatus $status) {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Final Status Assessment Company'),
        'job_title' => 'Backend Developer',
        'status' => $status,
    ]);

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe($status)
        ->and($jobApplication->next_step)
        ->toBeNull()
        ->and($jobApplication->next_action_at)
        ->toBeNull();
})->with([
    'rejected' => ApplicationStatus::Rejected,
    'hired' => ApplicationStatus::Hired,
]);

test('it sets the application to waiting feedback when an assessment is finished', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Updated Assessment Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $assessment = $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    expect($jobApplication->fresh()->status)
        ->toBe(ApplicationStatus::TechnicalTest);

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-20 17:00:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($jobApplication->next_action_at)
        ->toBeNull();
});

test('it does not override the application when a newer interview exists', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Assessment With Newer Interview Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-08-22 09:00:00');

    $jobApplication->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'received_at' => '2026-08-20 09:00:00',
        'interview_at' => '2026-08-25 10:00:00',
    ]);

    $statusBeforeAssessment = $jobApplication->fresh()->status;

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    expect($jobApplication->fresh()->status)
        ->toBe($statusBeforeAssessment);
});

test('it does not override the application when a newer event exists', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Assessment With Newer Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $jobApplication->events()->create([
        'title' => 'Follow-up after technical assessment',
        'occurred_at' => '2026-08-20 10:00:00',
    ]);

    $statusBeforeAssessment = $jobApplication->fresh()->status;

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    expect($jobApplication->fresh()->status)
        ->toBe($statusBeforeAssessment);
});

test('it does not override the application when a newer technical assessment exists', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Multiple Assessments Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-20 09:00:00',
        'deadline_at' => '2026-08-30 23:59:00',
    ]);

    $statusBeforeOlderAssessment = $jobApplication->fresh()->status;
    $nextActionBeforeOlderAssessment = $jobApplication->fresh()->next_action_at?->toDateString();

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe($statusBeforeOlderAssessment)
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe($nextActionBeforeOlderAssessment);
});

test('it does not override the application when an older assessment is finished', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Older Finished Assessment Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $olderAssessment = $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-20 09:00:00',
        'deadline_at' => '2026-08-30 23:59:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest);

    $nextStepBeforeUpdate = $jobApplication->next_step;
    $nextActionBeforeUpdate = $jobApplication->next_action_at?->toDateString();

    $olderAssessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-18 17:00:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($jobApplication->next_step)
        ->toBe($nextStepBeforeUpdate)
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe($nextActionBeforeUpdate);
});

test('it does not override the application when an assessment is finished after a newer interview', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Finished Assessment With Newer Interview Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $assessment = $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    Carbon::setTestNow('2026-08-22 09:00:00');

    $jobApplication->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'received_at' => '2026-08-20 09:00:00',
        'interview_at' => '2026-08-25 10:00:00',
    ]);

    $statusBeforeUpdate = $jobApplication->fresh()->status;

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-18 17:00:00',
    ]);

    expect($jobApplication->fresh()->status)
        ->toBe($statusBeforeUpdate);
});

test('it does not override the application when an assessment is finished after a newer event', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Finished Assessment With Newer Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $assessment = $jobApplication->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $jobApplication->events()->create([
        'title' => 'Follow-up after technical assessment',
        'occurred_at' => '2026-08-20 10:00:00',
    ]);

    $jobApplication->refresh();

    $statusBeforeUpdate = $jobApplication->status;
    $nextStepBeforeUpdate = $jobApplication->next_step;
    $nextActionBeforeUpdate = $jobApplication->next_action_at?->toDateString();

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-18 17:00:00',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe($statusBeforeUpdate)
        ->and($jobApplication->next_step)
        ->toBe($nextStepBeforeUpdate)
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe($nextActionBeforeUpdate);
});

test('it protects the application when an assessment precedes another assessment completion', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Completion Protection Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-05 09:00:00',
        'finished_at' => '2026-08-20 17:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it protects the application when updating an assessment preceding another assessment completion', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Updated Assessment Completion Protection Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherAssessment = $application->technicalAssessments()->make([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-05 09:00:00',
        'finished_at' => '2026-08-20 17:00:00',
    ]);

    $otherAssessment->saveQuietly();

    $assessment = $application->technicalAssessments()->make([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-10 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $assessment->saveQuietly();

    $application->forceFill([
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => 'Preserved next step',
        'next_action_at' => '2026-08-30',
    ])->save();

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-15 17:00:00',
    ]);

    $application->refresh();

    expect($assessment->fresh()->status)
        ->toBe(TechnicalAssessmentStatus::Finished)
        ->and($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->next_step)
        ->toBe('Preserved next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-30');
});

test('it uses the completion date when creating a finished assessment', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Effective Assessment Completion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Intermediate activity',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-10 09:00:00',
        'finished_at' => '2026-08-20 17:00:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it ignores cancelled assessment activity and later interview planning when creating an assessment', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Cancelled Activities Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $application->interviews()->create([
        'interview_at' => '2026-08-20 10:00:00',
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Cancelled,
        'received_at' => '2026-08-10 08:00:00',
        'cancelled_at' => '2026-08-12 09:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-08-21 09:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it ignores cancelled assessment activity and later interview planning when finishing an assessment', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Finished Assessment Cancelled Activities Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $assessment = $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-10 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $application->interviews()->create([
        'interview_at' => '2026-08-20 10:00:00',
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Cancelled,
        'received_at' => '2026-08-10 08:00:00',
        'cancelled_at' => '2026-08-12 09:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-08-21 09:00:00',
    ]);

    $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-15 17:00:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it uses the creation date instead of the scheduled date when reception is missing', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Missing Reception Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Preserved next step',
        'next_action_at' => '2026-08-18',
    ]);

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Newer independent activity',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => null,
        'scheduled_at' => '2026-08-20 10:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->next_step)
        ->toBe('Preserved next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-18');
});

test('it uses the reception date when a finished assessment has no completion date', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Missing Completion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Preserved next step',
        'next_action_at' => '2026-08-25',
    ]);

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Newer independent activity',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-15 09:00:00',
        'finished_at' => null,
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->next_step)
        ->toBe('Preserved next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it preserves the scheduled date as the next action without treating it as an effective activity date', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Scheduled Next Action Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-10 09:00:00',
        'scheduled_at' => '2026-08-20 10:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-20');
});

test('it rolls back technical assessment creation when application synchronization fails', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Creation Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-08-18',
    ]);

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'received_at' => '2026-08-10 09:00:00',
        'interview_at' => '2026-08-25 10:00:00',
    ]);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-08-25',
    );

    Carbon::setTestNow('2026-08-22 09:00:00');

    $originalAttributes = $application->refresh()->getAttributes();

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() !== $application->getKey()
                || $record->status !== ApplicationStatus::TechnicalTest
            ) {
                return;
            }

            throw new RuntimeException(
                'Simulated technical assessment synchronization failure.',
            );
        },
    );

    expect(fn () => $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]))->toThrow(
        RuntimeException::class,
        'Simulated technical assessment synchronization failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->fresh()->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->technicalAssessments()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it rolls back technical assessment completion when application synchronization fails', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Completion Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $assessment = $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $originalApplicationAttributes = $application->refresh()->getAttributes();
    $originalAssessmentAttributes = $assessment->refresh()->getAttributes();

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest);

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() !== $application->getKey()
                || $record->status !== ApplicationStatus::WaitingFeedback
            ) {
                return;
            }

            throw new RuntimeException(
                'Simulated technical assessment completion failure.',
            );
        },
    );

    expect(fn () => $assessment->update([
        'status' => TechnicalAssessmentStatus::Finished,
        'finished_at' => '2026-08-20 17:00:00',
    ]))->toThrow(
        RuntimeException::class,
        'Simulated technical assessment completion failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalApplicationAttributes)
        ->and($assessment->fresh()->getAttributes())
        ->toBe($originalAssessmentAttributes)
        ->and($application->technicalAssessments()->count('*'))
        ->toBe(1)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it releases interview follow up ownership when a newer assessment is created', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Interview Ownership Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'received_at' => '2026-08-10 09:00:00',
        'interview_at' => '2026-08-25 10:00:00',
    ]);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-08-25',
    );

    Carbon::setTestNow('2026-08-22 09:00:00');

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-20 09:00:00',
        'deadline_at' => '2026-08-30 23:59:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-30');
});

test('it protects application state when an interview cancellation is newer than an assessment', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Assessment Effective Cancellation Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-08-22 09:00:00');

    $application->interviews()->create([
        'interview_at' => '2026-08-20 10:00:00',
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Cancelled,
        'received_at' => '2026-08-10 08:00:00',
        'cancelled_at' => '2026-08-19 09:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-08-21 09:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-15 09:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Responded);
});
