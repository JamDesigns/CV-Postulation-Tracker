<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Services\ApplicationFollowUpService;
use App\Services\InterviewFollowUpService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-11-10 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function createInterviewFollowUpApplication(
    array $overrides = [],
): JobApplication {
    $attributes = array_replace([
        'company_id' => companyId('Interview Follow Up Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => null,
        'next_action_at' => null,
    ], $overrides);

    if ($attributes['status'] === ApplicationStatus::FollowUpSent) {
        return createLegacyApplication($attributes);
    }

    return JobApplication::query()->create($attributes);
}

function createFollowUpInterview(
    JobApplication $application,
    array $overrides = [],
): Interview {
    return $application->interviews()->create(array_replace([
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Confirmed,
        'result' => InterviewResult::Pending,
        'received_at' => now(),
        'interview_at' => '2026-11-15 10:00:00',
    ], $overrides));
}

function synchronizeInterviewFollowUp(
    JobApplication $application,
    Interview $interview,
    InterviewEventType $type = InterviewEventType::Registered,
    ?string $occurredAt = null,
): JobApplication {
    app(InterviewFollowUpService::class)->synchronize(
        $application->refresh(),
        $interview->refresh(),
        $type,
        $occurredAt === null
            ? now()
            : Carbon::parse($occurredAt),
    );

    return $application->refresh();
}

test('it assigns a scheduled interview as the application follow up', function () {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-15');
});

test('it uses the asynchronous interview deadline as the follow up date', function () {
    $application = createInterviewFollowUpApplication();

    $interview = createFollowUpInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-11-18 23:59:00',
    ]);

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-18');
});

test('it assigns interview follow up from eligible application statuses', function (
    ApplicationStatus $status,
) {
    $application = createInterviewFollowUpApplication([
        'status' => $status,
    ]);

    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey());
})->with([
    'pending' => ApplicationStatus::Pending,
    'sent' => ApplicationStatus::Sent,
    'responded' => ApplicationStatus::Responded,
    'interview' => ApplicationStatus::Interview,
    'waiting feedback' => ApplicationStatus::WaitingFeedback,
]);

test('it preserves protected application statuses', function (
    ApplicationStatus $status,
) {
    $application = createInterviewFollowUpApplication([
        'status' => $status,
    ]);

    $interview = createFollowUpInterview($application);
    $originalAttributes = $application->refresh()->getAttributes();

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'paused' => ApplicationStatus::Paused,
    'rejected' => ApplicationStatus::Rejected,
    'hired' => ApplicationStatus::Hired,
    'technical test' => ApplicationStatus::TechnicalTest,
    'legacy follow up sent' => ApplicationStatus::FollowUpSent,
]);

test('it preserves an independently scheduled application follow up', function () {
    $application = createInterviewFollowUpApplication([
        'next_step' => 'Contact recruiter',
        'next_action_at' => '2026-11-12',
    ]);

    $interview = createFollowUpInterview($application);
    $originalAttributes = $application->refresh()->getAttributes();

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_interview_id)
        ->toBeNull();
});

test('it preserves an independent follow up date without a custom next step', function () {
    $application = createInterviewFollowUpApplication([
        'next_action_at' => '2026-11-12',
    ]);

    $interview = createFollowUpInterview($application);
    $originalAttributes = $application->refresh()->getAttributes();

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->getAttributes())
        ->toBe($originalAttributes);
});

test('it preserves an independent next step without a follow up date', function () {
    $application = createInterviewFollowUpApplication([
        'next_step' => 'Request additional information',
    ]);

    $interview = createFollowUpInterview($application);
    $originalAttributes = $application->refresh()->getAttributes();

    synchronizeInterviewFollowUp($application, $interview);

    expect($application->getAttributes())
        ->toBe($originalAttributes);
});

test('it prioritizes the earliest pending interview', function () {
    $application = createInterviewFollowUpApplication();

    $first = createFollowUpInterview($application, [
        'interview_at' => '2026-11-18 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $first);

    $second = createFollowUpInterview($application, [
        'interview_at' => '2026-11-14 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $second);

    expect($application->follow_up_interview_id)
        ->toBe($second->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-14');
});

test('it preserves an earlier interview when a later interview is registered', function () {
    $application = createInterviewFollowUpApplication();

    $first = createFollowUpInterview($application, [
        'interview_at' => '2026-11-14 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $first);

    $second = createFollowUpInterview($application, [
        'interview_at' => '2026-11-18 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $second);

    expect($application->follow_up_interview_id)
        ->toBe($first->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-14');
});

test('it compares scheduled interviews and asynchronous deadlines', function () {
    $application = createInterviewFollowUpApplication();

    $scheduled = createFollowUpInterview($application, [
        'interview_at' => '2026-11-18 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $scheduled);

    $asynchronous = createFollowUpInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-11-14 23:59:00',
    ]);

    synchronizeInterviewFollowUp($application, $asynchronous);

    expect($application->follow_up_interview_id)
        ->toBe($asynchronous->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-14');
});

test('it prioritizes the lowest interview id when planning dates match', function () {
    $application = createInterviewFollowUpApplication();

    $first = createFollowUpInterview($application);

    $second = createFollowUpInterview($application, [
        'interview_type' => InterviewType::Technical,
    ]);

    synchronizeInterviewFollowUp($application, $second);

    expect($application->follow_up_interview_id)
        ->toBe($first->getKey());
});

test('it includes overdue interviews pending completion', function () {
    $application = createInterviewFollowUpApplication();

    $overdue = createFollowUpInterview($application, [
        'received_at' => '2026-11-09 08:00:00',
        'interview_at' => '2026-11-09 10:00:00',
    ]);

    $upcoming = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $upcoming);

    expect($application->follow_up_interview_id)
        ->toBe($overdue->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-09');
});

test('it excludes interviews that are not pending completion', function (
    InterviewStatus $status,
) {
    $application = createInterviewFollowUpApplication();

    createFollowUpInterview($application, [
        'status' => $status,
        'interview_at' => '2026-11-12 10:00:00',
    ]);

    $pending = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $pending);

    expect($application->follow_up_interview_id)
        ->toBe($pending->getKey());
})->with([
    'completed' => InterviewStatus::Completed,
    'waiting feedback' => InterviewStatus::WaitingFeedback,
    'finished' => InterviewStatus::Finished,
    'cancelled' => InterviewStatus::Cancelled,
]);

test('it excludes undated interviews from follow up selection', function () {
    $application = createInterviewFollowUpApplication();

    createFollowUpInterview($application, [
        'scheduling_type' => null,
        'interview_at' => null,
    ]);

    $pending = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $pending);

    expect($application->follow_up_interview_id)
        ->toBe($pending->getKey());
});

test('it updates the follow up date when its interview is rescheduled', function () {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $interview->forceFill([
        'interview_at' => '2026-11-20 12:00:00',
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        InterviewEventType::Rescheduled,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-20');
});

test('it updates the follow up date when its asynchronous deadline changes', function () {
    $application = createInterviewFollowUpApplication();

    $interview = createFollowUpInterview($application, [
        'scheduling_type' => InterviewSchedulingType::Asynchronous,
        'interview_at' => null,
        'deadline_at' => '2026-11-15 23:59:00',
    ]);

    synchronizeInterviewFollowUp($application, $interview);

    $interview->forceFill([
        'deadline_at' => '2026-11-20 23:59:00',
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        InterviewEventType::DeadlineChanged,
    );

    expect($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-20');
});

test('it reassigns follow up when rescheduling changes interview priority', function () {
    $application = createInterviewFollowUpApplication();

    $first = createFollowUpInterview($application, [
        'interview_at' => '2026-11-14 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $first);

    $second = createFollowUpInterview($application, [
        'interview_at' => '2026-11-16 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $second);

    $first->forceFill([
        'interview_at' => '2026-11-20 10:00:00',
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $first,
        InterviewEventType::Rescheduled,
    );

    expect($application->follow_up_interview_id)
        ->toBe($second->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-16');
});

test('it moves the application to waiting feedback when its interview is completed', function () {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $interview->forceFill([
        'status' => InterviewStatus::Completed,
        'finished_at' => now(),
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        InterviewEventType::Completed,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it prioritizes another pending interview after completing the follow up owner', function () {
    $application = createInterviewFollowUpApplication();

    $first = createFollowUpInterview($application, [
        'interview_at' => '2026-11-14 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $first);

    $second = createFollowUpInterview($application, [
        'interview_at' => '2026-11-18 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $second);

    $first->forceFill([
        'status' => InterviewStatus::Completed,
        'finished_at' => now(),
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $first,
        InterviewEventType::Completed,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($second->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-18');
});

test('it preserves the follow up when a non owning interview changes state', function (
    InterviewStatus $status,
    InterviewEventType $type,
) {
    $application = createInterviewFollowUpApplication();

    $owner = createFollowUpInterview($application, [
        'interview_at' => '2026-11-14 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $owner);

    $other = createFollowUpInterview($application, [
        'interview_at' => '2026-11-18 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $other);

    $originalAttributes = $application->getAttributes();

    $other->forceFill([
        'status' => $status,
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $other,
        $type,
    );

    expect($application->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'completed' => [
        InterviewStatus::Completed,
        InterviewEventType::Completed,
    ],
    'waiting feedback' => [
        InterviewStatus::WaitingFeedback,
        InterviewEventType::WaitingFeedback,
    ],
    'finished' => [
        InterviewStatus::Finished,
        InterviewEventType::ResultReceived,
    ],
    'cancelled' => [
        InterviewStatus::Cancelled,
        InterviewEventType::Cancelled,
    ],
]);

test('it does not reject or hire an application based on an interview result', function (
    InterviewResult $result,
) {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $interview->forceFill([
        'status' => InterviewStatus::Finished,
        'result' => $result,
        'result_communicated_at' => now(),
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        InterviewEventType::ResultReceived,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
})->with([
    'passed' => InterviewResult::Passed,
    'rejected' => InterviewResult::Rejected,
]);

test('it clears the automatic follow up when its interview is cancelled', function () {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $interview->forceFill([
        'status' => InterviewStatus::Cancelled,
        'cancelled_at' => now(),
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        InterviewEventType::Cancelled,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it reassigns follow up to another pending interview after cancellation', function () {
    $application = createInterviewFollowUpApplication();

    $first = createFollowUpInterview($application, [
        'interview_at' => '2026-11-14 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $first);

    $second = createFollowUpInterview($application, [
        'interview_at' => '2026-11-18 10:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $second);

    $first->forceFill([
        'status' => InterviewStatus::Cancelled,
        'cancelled_at' => now(),
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $first,
        InterviewEventType::Cancelled,
    );

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($second->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-18');
});

test('it preserves manual follow up changes during subsequent interview operations', function (
    InterviewEventType $type,
    InterviewStatus $status,
) {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $application->forceFill([
        'next_step' => 'Contact hiring manager',
        'next_action_at' => '2026-11-25',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $interview->forceFill([
        'status' => $status,
        'interview_at' => '2026-11-20 10:00:00',
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        $type,
    );

    expect($application->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_interview_id)
        ->toBeNull();
})->with([
    'rescheduled' => [
        InterviewEventType::Rescheduled,
        InterviewStatus::Confirmed,
    ],
    'completed' => [
        InterviewEventType::Completed,
        InterviewStatus::Completed,
    ],
    'waiting feedback' => [
        InterviewEventType::WaitingFeedback,
        InterviewStatus::WaitingFeedback,
    ],
    'result received' => [
        InterviewEventType::ResultReceived,
        InterviewStatus::Finished,
    ],
    'cancelled' => [
        InterviewEventType::Cancelled,
        InterviewStatus::Cancelled,
    ],
]);

test('it preserves application state when newer independent activity exists', function () {
    $application = createInterviewFollowUpApplication();

    $interview = createFollowUpInterview($application, [
        'received_at' => '2026-11-10 08:00:00',
    ]);

    synchronizeInterviewFollowUp($application, $interview);

    $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'occurred_at' => '2026-11-10 09:30:00',
        'title' => 'Additional application response',
        'communication_channel' => 'email',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $interview->forceFill([
        'status' => InterviewStatus::Completed,
        'finished_at' => '2026-11-10 09:00:00',
    ])->save();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        InterviewEventType::Completed,
        '2026-11-10 09:00:00',
    );

    expect($application->getAttributes())
        ->toBe($originalAttributes);
});

test('it does not synchronize non follow up lifecycle events', function (
    InterviewEventType $type,
) {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $originalAttributes = $application->getAttributes();

    synchronizeInterviewFollowUp(
        $application,
        $interview,
        $type,
    );

    expect($application->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'started' => InterviewEventType::Started,
    'comment added' => InterviewEventType::CommentAdded,
    'details updated' => InterviewEventType::DetailsUpdated,
]);

function createInterviewFollowUpAssessment(
    JobApplication $application,
): TechnicalAssessment {
    return $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => now(),
        'deadline_at' => '2026-11-12 23:59:00',
    ]);
}

dataset('interview follow up ending events', [
    'completed' => [InterviewStatus::Completed, InterviewEventType::Completed],
    'waiting feedback' => [InterviewStatus::WaitingFeedback, InterviewEventType::WaitingFeedback],
    'result received' => [InterviewStatus::Finished, InterviewEventType::ResultReceived],
    'cancelled' => [InterviewStatus::Cancelled, InterviewEventType::Cancelled],
]);

test('it transfers interview follow up to a pending technical assessment', function (
    InterviewStatus $status,
    InterviewEventType $type,
) {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $assessment = createInterviewFollowUpAssessment($application);

    $interview->forceFill(['status' => $status])->save();

    synchronizeInterviewFollowUp($application, $interview, $type);

    expect($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-12');
})->with('interview follow up ending events');

test('it prioritizes another pending interview over a technical assessment', function (
    InterviewStatus $status,
    InterviewEventType $type,
) {
    $application = createInterviewFollowUpApplication();
    $owner = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $owner);

    $candidate = createFollowUpInterview($application, [
        'interview_at' => '2026-11-20 10:00:00',
    ]);

    createInterviewFollowUpAssessment($application);

    $owner->forceFill(['status' => $status])->save();

    synchronizeInterviewFollowUp($application, $owner, $type);

    expect($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->follow_up_interview_id)
        ->toBe($candidate->getKey())
        ->and($application->follow_up_technical_assessment_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-20');
})->with('interview follow up ending events');

test('it preserves technical assessment ownership during interview operations', function (
    InterviewEventType $type,
    bool $waitingFeedback,
) {
    $application = createInterviewFollowUpApplication();
    $assessment = createInterviewFollowUpAssessment($application);
    $service = app(ApplicationFollowUpService::class);

    expect($service->assignPlanningFollowUp($application, $assessment))
        ->toBeTrue();

    if ($waitingFeedback) {
        $assessment->forceFill([
            'status' => TechnicalAssessmentStatus::Completed,
        ])->save();

        expect($service->assignWaitingFeedback($application, $assessment))
            ->toBeTrue();
    }

    $interview = createFollowUpInterview($application);
    $before = $application->refresh()->getAttributes();

    synchronizeInterviewFollowUp($application, $interview, $type);

    expect($application->getAttributes())
        ->toBe($before)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull();
})->with(InterviewEventType::cases())->with([false, true]);

test('it releases interview ownership after a result received while waiting for feedback', function () {
    $application = createInterviewFollowUpApplication();
    $interview = createFollowUpInterview($application);

    synchronizeInterviewFollowUp($application, $interview);

    $interview->forceFill([
        'status' => InterviewStatus::WaitingFeedback,
    ])->save();

    synchronizeInterviewFollowUp($application, $interview, InterviewEventType::WaitingFeedback);

    expect($application->status)->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->follow_up_interview_id)->toBe($interview->getKey());

    $interview->forceFill([
        'status' => InterviewStatus::Finished,
        'result' => InterviewResult::Passed,
        'result_communicated_at' => now(),
    ])->save();

    synchronizeInterviewFollowUp($application, $interview, InterviewEventType::ResultReceived);

    expect($application->status)->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->follow_up_interview_id)->toBeNull()
        ->and($application->follow_up_technical_assessment_id)->toBeNull()
        ->and($application->next_step)->toBeNull()
        ->and($application->next_action_at)->toBeNull();
});
