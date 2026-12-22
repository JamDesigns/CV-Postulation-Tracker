<?php

use App\Enums\ApplicationStatus;
use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Models\Interview;
use App\Models\InterviewEvent;
use App\Models\JobApplication;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-11-10 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function createInterviewEventTestInterview(): Interview
{
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Event Test Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    return $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);
}

test('it persists an interview lifecycle event', function () {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-11-10 09:00:00',
        'status_to' => InterviewStatus::Confirmed,
        'result_to' => InterviewResult::Pending,
        'notes' => 'Interview invitation received',
    ])->fresh();

    expect($event->interview_id)
        ->toBe($interview->getKey())
        ->and($event->type)
        ->toBe(InterviewEventType::Registered)
        ->and($event->occurred_at->toDateTimeString())
        ->toBe('2026-11-10 09:00:00')
        ->and($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBe(InterviewStatus::Confirmed)
        ->and($event->result_from)
        ->toBeNull()
        ->and($event->result_to)
        ->toBe(InterviewResult::Pending)
        ->and($event->notes)
        ->toBe('Interview invitation received');
});

test('it casts every interview event type', function (
    InterviewEventType $type,
) {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => $type,
        'occurred_at' => now(),
    ])->fresh();

    expect($event->type)->toBe($type);
})->with(InterviewEventType::cases());

test('it persists interview status transitions', function (
    InterviewStatus $from,
    InterviewStatus $to,
    InterviewEventType $type,
) {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => $type,
        'occurred_at' => now(),
        'status_from' => $from,
        'status_to' => $to,
    ])->fresh();

    expect($event->status_from)
        ->toBe($from)
        ->and($event->status_to)
        ->toBe($to);
})->with([
    'started' => [
        InterviewStatus::Confirmed,
        InterviewStatus::InProgress,
        InterviewEventType::Started,
    ],
    'completed' => [
        InterviewStatus::InProgress,
        InterviewStatus::Completed,
        InterviewEventType::Completed,
    ],
    'waiting feedback' => [
        InterviewStatus::Completed,
        InterviewStatus::WaitingFeedback,
        InterviewEventType::WaitingFeedback,
    ],
    'finished' => [
        InterviewStatus::WaitingFeedback,
        InterviewStatus::Finished,
        InterviewEventType::ResultReceived,
    ],
    'cancelled' => [
        InterviewStatus::Confirmed,
        InterviewStatus::Cancelled,
        InterviewEventType::Cancelled,
    ],
]);

test('it persists interview result transitions', function (
    InterviewResult $result,
) {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => InterviewEventType::ResultReceived,
        'occurred_at' => now(),
        'status_from' => InterviewStatus::WaitingFeedback,
        'status_to' => InterviewStatus::Finished,
        'result_from' => InterviewResult::Pending,
        'result_to' => $result,
    ])->fresh();

    expect($event->result_from)
        ->toBe(InterviewResult::Pending)
        ->and($event->result_to)
        ->toBe($result);
})->with([
    'passed' => InterviewResult::Passed,
    'rejected' => InterviewResult::Rejected,
]);

test('it persists structured interview changes', function () {
    $interview = createInterviewEventTestInterview();

    $changes = [
        'interview_at' => [
            'old' => '2026-11-12 10:00:00',
            'new' => '2026-11-13 12:00:00',
        ],
        'platform' => [
            'old' => 'Google Meet',
            'new' => 'Microsoft Teams',
        ],
    ];

    $event = $interview->history()->create([
        'type' => InterviewEventType::Rescheduled,
        'occurred_at' => now(),
        'changes' => $changes,
    ])->fresh();

    expect($event->changes)->toBe($changes);
});

test('it supports nullable event attributes', function () {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => InterviewEventType::CommentAdded,
        'occurred_at' => now(),
    ])->fresh();

    expect($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->result_from)
        ->toBeNull()
        ->and($event->result_to)
        ->toBeNull()
        ->and($event->changes)
        ->toBeNull()
        ->and($event->notes)
        ->toBeNull();
});

test('it belongs to an interview', function () {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
    ]);

    expect($event->interview->getKey())
        ->toBe($interview->getKey());
});

test('it associates lifecycle events with the correct interview', function () {
    $interview = createInterviewEventTestInterview();

    $otherInterview = $interview->jobApplication
        ->interviews()
        ->create([
            'interview_type' => InterviewType::Technical,
        ]);

    $event = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
    ]);

    $otherEvent = $otherInterview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
    ]);

    expect($interview->history()->sole()->getKey())
        ->toBe($event->getKey())
        ->and($otherInterview->history()->sole()->getKey())
        ->toBe($otherEvent->getKey());
});

test('it preserves previous events when adding new lifecycle events', function () {
    $interview = createInterviewEventTestInterview();

    $registered = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => '2026-11-10 08:00:00',
        'status_to' => InterviewStatus::Confirmed,
    ]);

    $originalAttributes = $registered->refresh()->getAttributes();

    $started = $interview->history()->create([
        'type' => InterviewEventType::Started,
        'occurred_at' => '2026-11-10 09:00:00',
        'status_from' => InterviewStatus::Confirmed,
        'status_to' => InterviewStatus::InProgress,
    ]);

    expect($interview->history()->count('*'))
        ->toBe(2)
        ->and($registered->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($started->fresh()->status_to)
        ->toBe(InterviewStatus::InProgress);
});

test('it does not modify the interview or application when creating a history event directly', function () {
    $interview = createInterviewEventTestInterview();

    $originalInterviewAttributes = $interview
        ->refresh()
        ->getAttributes();

    $originalApplicationAttributes = $interview
        ->jobApplication
        ->refresh()
        ->getAttributes();

    $interview->history()->create([
        'type' => InterviewEventType::ResultReceived,
        'occurred_at' => now(),
        'status_from' => InterviewStatus::WaitingFeedback,
        'status_to' => InterviewStatus::Finished,
        'result_from' => InterviewResult::Pending,
        'result_to' => InterviewResult::Rejected,
    ]);

    expect($interview->fresh()->getAttributes())
        ->toBe($originalInterviewAttributes)
        ->and($interview->jobApplication->fresh()->getAttributes())
        ->toBe($originalApplicationAttributes)
        ->and($interview->events()->count('*'))
        ->toBe(0);
});

test('it deletes lifecycle history when its interview is deleted', function () {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
    ]);

    $applicationId = $interview->job_application_id;
    $interviewId = $interview->getKey();
    $eventId = $event->getKey();

    Interview::destroy($interviewId);

    expect(Interview::query()->find($interviewId))
        ->toBeNull()
        ->and(InterviewEvent::query()->find($eventId))
        ->toBeNull()
        ->and(JobApplication::query()->find($applicationId))
        ->not->toBeNull();
});

test('it deletes lifecycle history when its application is deleted', function () {
    $interview = createInterviewEventTestInterview();

    $event = $interview->history()->create([
        'type' => InterviewEventType::Registered,
        'occurred_at' => now(),
    ]);

    $applicationId = $interview->job_application_id;
    $interviewId = $interview->getKey();
    $eventId = $event->getKey();

    JobApplication::destroy($applicationId);

    expect(JobApplication::query()->find($applicationId))
        ->toBeNull()
        ->and(Interview::query()->find($interviewId))
        ->toBeNull()
        ->and(InterviewEvent::query()->find($eventId))
        ->toBeNull();
});
