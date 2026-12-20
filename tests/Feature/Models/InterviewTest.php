<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewResult;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Models\JobApplicationEvent;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Carbon::setTestNow('2026-11-01 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

test('it synchronizes the application when an interview is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-02',
    ]);

    $interview = $jobApplication->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($jobApplication->next_action_at->toDateString())
        ->toBe('2026-11-06');

    $event = $jobApplication->events()
        ->where('type', JobApplicationEventType::InterviewScheduled->value)
        ->first();

    expect($event)->not->toBeNull()
        ->and($event->occurred_at->toDateTimeString())
        ->toBe($interview->created_at->toDateTimeString())
        ->and($event->body)
        ->toBe('06/11/2026 10:30');
});

test('it rejects the application when an interview is created as rejected', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Rejected Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-02',
    ]);

    $jobApplication->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Rejected,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Rejected)
        ->and($jobApplication->next_step)
        ->toBeNull()
        ->and($jobApplication->next_action_at)
        ->toBeNull();
});

test('it preserves the application state when an interview is created as cancelled', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Cancelled Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-02',
    ]);

    $jobApplication->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Cancelled,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($jobApplication->next_step)
        ->toBe('Review response')
        ->and($jobApplication->next_action_at->toDateString())
        ->toBe('2026-11-02');
});

test('it does not synchronize the application when an historical interview is edited', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $jobApplication->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Technical,
    ]);

    $jobApplication->forceFill([
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => 'Complete technical test',
        'next_action_at' => '2026-11-09',
    ])->save();

    $interview->forceFill([
        'interview_at' => '2026-11-10 12:00:00',
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($jobApplication->next_step)
        ->toBe('Complete technical test')
        ->and($jobApplication->next_action_at->toDateString())
        ->toBe('2026-11-09');
});

test('it does not synchronize the application when an older historical interview is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::TechnicalTest,
        'occurred_at' => '2026-11-04 10:00:00',
        'title' => 'Technical test assigned',
        'status_to' => ApplicationStatus::TechnicalTest,
        'next_action_at' => '2026-11-09',
    ]);

    $jobApplication->interviews()->create([
        'interview_at' => '2026-11-03 10:30:00',
        'interview_type' => InterviewType::Hr,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-11-09');
});

test('it does not synchronize the application when a newer interview already exists', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Multiple Interviews Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $jobApplication->interviews()->create([
        'interview_at' => '2026-11-08 10:30:00',
        'interview_type' => InterviewType::Technical,
        'result' => InterviewResult::Pending,
    ]);

    $jobApplication->interviews()->create([
        'interview_at' => '2026-11-05 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-11-08');
});

test('it synchronizes supported interview results', function (
    InterviewResult $result,
    ApplicationStatus $expectedStatus,
) {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Non Final Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $jobApplication->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => $result,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe($expectedStatus)
        ->and($jobApplication->next_step)
        ->toBe($expectedStatus->nextStep())
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe($expectedStatus === ApplicationStatus::Interview ? '2026-11-06' : null);
})->with([
    'pending' => [InterviewResult::Pending, ApplicationStatus::Interview],
    'waiting feedback' => [InterviewResult::WaitingFeedback, ApplicationStatus::WaitingFeedback],
]);

test('it protects the application when an interview precedes assessment completion', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Before Assessment Completion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-11-03 10:00:00',
        'finished_at' => '2026-11-08 17:00:00',
    ]);

    $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it protects the application when updating an interview preceding assessment completion', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Result Before Assessment Completion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-11-03 10:00:00',
        'finished_at' => '2026-11-08 17:00:00',
    ]);

    $application->forceFill([
        'status' => ApplicationStatus::WaitingFeedback,
        'next_step' => ApplicationStatus::WaitingFeedback->nextStep(),
        'next_action_at' => '2026-11-12',
    ])->save();

    $interview->update([
        'result' => InterviewResult::Rejected,
    ]);

    $application->refresh();

    expect($interview->fresh()->result)
        ->toBe(InterviewResult::Rejected)
        ->and($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-12');
});

test('it ignores newer cancelled activities when creating an interview', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview With Cancelled Activities Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $application->interviews()->create([
        'interview_at' => '2026-11-10 10:30:00',
        'interview_type' => InterviewType::Technical,
        'result' => InterviewResult::Cancelled,
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-11-11 10:00:00',
    ]);

    $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-06');
});

test('it preserves the application when creating an interview without an effective date', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Undated Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-05',
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => null,
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $application->refresh();

    expect($interview->interview_at)
        ->toBeNull()
        ->and($application->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->next_step)
        ->toBe('Review response')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-05');
});

test('it preserves the application when updating an interview without an effective date', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Undated Interview Result Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-05',
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => null,
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $interview->update([
        'result' => InterviewResult::WaitingFeedback,
    ]);

    $application->refresh();

    expect($interview->fresh()->result)
        ->toBe(InterviewResult::WaitingFeedback)
        ->and($application->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->next_step)
        ->toBe('Review response')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-05');
});

test('it synchronizes a retrospectively registered interview without newer activity', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Retrospective Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-11-10 10:00:00');

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $application->refresh();

    $event = $application->events()
        ->where('type', JobApplicationEventType::InterviewScheduled->value)
        ->sole();

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-06')
        ->and($event->occurred_at->toDateTimeString())
        ->toBe($interview->created_at->toDateTimeString());
});

test('it synchronizes the result of a retrospectively registered interview without newer independent activity', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Retrospective Interview Result Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-11-10 10:00:00');

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $interview->update([
        'result' => InterviewResult::WaitingFeedback,
    ]);

    $application->refresh();

    expect($interview->fresh()->result)
        ->toBe(InterviewResult::WaitingFeedback)
        ->and($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it rejects changing the application of an interview with associated events', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Original Interview Application Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Destination Interview Application Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $event = $interview->events()->sole();

    expect(fn () => $interview->update([
        'job_application_id' => $otherApplication->getKey(),
    ]))->toThrow(
        ValidationException::class,
        __('interviews.validation.application_change_with_events_not_allowed'),
    );

    expect($interview->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->interview_id)
        ->toBe($interview->getKey())
        ->and($otherApplication->interviews()->count('*'))
        ->toBe(0)
        ->and($otherApplication->events()->count('*'))
        ->toBe(0);
});

test('it allows changing the application of an interview without associated events', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Original Unlinked Interview Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Destination Unlinked Interview Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->make([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $interview->saveQuietly();

    expect($interview->events()->count('*'))
        ->toBe(0);

    $interview->update([
        'job_application_id' => $otherApplication->getKey(),
    ]);

    expect($interview->fresh()->job_application_id)
        ->toBe($otherApplication->getKey())
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($otherApplication->interviews()->count('*'))
        ->toBe(1)
        ->and($interview->events()->count('*'))
        ->toBe(0);
});

test('it allows editing an interview with associated events without changing its application', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Editable Linked Interview Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $event = $interview->events()->sole();
    $originalEventAttributes = $event->getAttributes();

    $interview->update([
        'job_application_id' => $application->getKey(),
        'interview_at' => '2026-11-07 11:30:00',
        'notes' => 'Updated interview notes',
    ]);

    $interview->refresh();

    expect($interview->job_application_id)
        ->toBe($application->getKey())
        ->and($interview->interview_at->format('Y-m-d H:i:s'))
        ->toBe('2026-11-07 11:30:00')
        ->and($interview->notes)
        ->toBe('Updated interview notes')
        ->and($interview->events()->count('*'))
        ->toBe(1)
        ->and($event->fresh()->getAttributes())
        ->toBe($originalEventAttributes);
});

test('it rejects removing the application from an interview with associated events', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Detached Linked Interview Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $event = $interview->events()->sole();

    expect(fn () => $interview->update([
        'job_application_id' => null,
    ]))->toThrow(
        ValidationException::class,
        __('interviews.validation.application_change_with_events_not_allowed'),
    );

    expect($interview->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->interview_id)
        ->toBe($interview->getKey());
});

test('it provides a translated validation message when changing the application of a linked interview', function (
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $key = 'interviews.validation.application_change_with_events_not_allowed';

        expect(app('translator')->hasForLocale($key, $locale))
            ->toBeTrue();

        $application = JobApplication::query()->create([
            'company_id' => companyId('Translated Linked Interview Company'),
            'job_title' => 'Backend Developer',
            'status' => ApplicationStatus::Responded,
        ]);

        $otherApplication = JobApplication::query()->create([
            'company_id' => companyId('Translated Destination Interview Company'),
            'job_title' => 'Frontend Developer',
            'status' => ApplicationStatus::Responded,
        ]);

        $interview = $application->interviews()->create([
            'interview_at' => '2026-11-06 10:30:00',
            'interview_type' => InterviewType::Hr,
            'result' => InterviewResult::Pending,
        ]);

        expect(fn () => $interview->update([
            'job_application_id' => $otherApplication->getKey(),
        ]))->toThrow(
            ValidationException::class,
            __($key),
        );
    } finally {
        app()->setLocale($originalLocale);
    }
})->with(require __DIR__.'/../../../config/locales.php');

test('it rolls back interview creation when event creation fails', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Event Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-02',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    JobApplicationEvent::creating(
        function (JobApplicationEvent $event) use ($application): void {
            if ($event->job_application_id !== $application->getKey()) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview event creation failure.',
            );
        },
    );

    expect(fn () => $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]))->toThrow(
        RuntimeException::class,
        'Simulated interview event creation failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it rolls back interview and event creation when application synchronization fails', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Synchronization Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review response',
        'next_action_at' => '2026-11-02',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() !== $application->getKey()
                || $record->status !== ApplicationStatus::Interview
            ) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview synchronization failure.',
            );
        },
    );

    expect(fn () => $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]))->toThrow(
        RuntimeException::class,
        'Simulated interview synchronization failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it rolls back an interview result update when application synchronization fails', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Result Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_at' => '2026-11-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    $event = $interview->events()->sole();

    $originalApplicationAttributes = $application->refresh()->getAttributes();
    $originalInterviewAttributes = $interview->refresh()->getAttributes();
    $originalEventAttributes = $event->refresh()->getAttributes();

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() !== $application->getKey()
                || $record->status !== ApplicationStatus::WaitingFeedback
            ) {
                return;
            }

            throw new RuntimeException(
                'Simulated interview result synchronization failure.',
            );
        },
    );

    expect(fn () => $interview->update([
        'result' => InterviewResult::WaitingFeedback,
    ]))->toThrow(
        RuntimeException::class,
        'Simulated interview result synchronization failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalApplicationAttributes)
        ->and($interview->fresh()->getAttributes())
        ->toBe($originalInterviewAttributes)
        ->and($event->fresh()->getAttributes())
        ->toBe($originalEventAttributes)
        ->and($application->interviews()->count('*'))
        ->toBe(1)
        ->and($application->events()->count('*'))
        ->toBe(1);
});
