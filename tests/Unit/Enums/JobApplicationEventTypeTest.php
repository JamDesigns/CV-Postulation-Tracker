<?php

use App\Enums\JobApplicationEventType;

dataset('application event type rules', [
    'manual note' => [
        JobApplicationEventType::ManualNote,
        false,
        false,
        false,
    ],
    'status changed' => [
        JobApplicationEventType::StatusChanged,
        false,
        false,
        false,
    ],
    'application sent' => [
        JobApplicationEventType::ApplicationSent,
        false,
        false,
        false,
    ],
    'communication sent' => [
        JobApplicationEventType::CommunicationSent,
        true,
        true,
        false,
    ],
    'communication received' => [
        JobApplicationEventType::CommunicationReceived,
        true,
        true,
        false,
    ],
    'inquiry sent' => [
        JobApplicationEventType::InquirySent,
        true,
        true,
        false,
    ],
    'response received' => [
        JobApplicationEventType::ResponseReceived,
        true,
        true,
        false,
    ],
    'technical test' => [
        JobApplicationEventType::TechnicalTest,
        true,
        false,
        false,
    ],
    'interview scheduled' => [
        JobApplicationEventType::InterviewScheduled,
        false,
        false,
        true,
    ],
    'interview registered' => [
        JobApplicationEventType::InterviewRegistered,
        false,
        false,
        true,
    ],
    'interview rescheduled' => [
        JobApplicationEventType::InterviewRescheduled,
        false,
        false,
        true,
    ],
    'interview deadline changed' => [
        JobApplicationEventType::InterviewDeadlineChanged,
        false,
        false,
        true,
    ],
    'interview completed' => [
        JobApplicationEventType::InterviewCompleted,
        false,
        false,
        true,
    ],
    'interview result received' => [
        JobApplicationEventType::InterviewResultReceived,
        false,
        false,
        true,
    ],
    'interview cancelled' => [
        JobApplicationEventType::InterviewCancelled,
        false,
        false,
        true,
    ],
    'follow-up sent' => [
        JobApplicationEventType::FollowUpSent,
        true,
        true,
        false,
    ],
    'paused' => [
        JobApplicationEventType::Paused,
        false,
        false,
        false,
    ],
    'rejected' => [
        JobApplicationEventType::Rejected,
        false,
        false,
        false,
    ],
    'reopened' => [
        JobApplicationEventType::Reopened,
        false,
        false,
        false,
    ],
    'hired' => [
        JobApplicationEventType::Hired,
        false,
        false,
        false,
    ],
]);

test('it defines the communication channel rules for every event type', function (
    JobApplicationEventType $type,
    bool $supportsChannel,
    bool $requiresChannel,
    bool $isInterviewEvent,
) {
    expect($type->supportsCommunicationChannel())
        ->toBe($supportsChannel)
        ->and($type->requiresCommunicationChannel())
        ->toBe($requiresChannel);
})->with('application event type rules');

test('it classifies every application event type correctly', function (
    JobApplicationEventType $type,
    bool $supportsChannel,
    bool $requiresChannel,
    bool $isInterviewEvent,
) {
    expect($type->isInterviewEvent())
        ->toBe($isInterviewEvent);
})->with('application event type rules');

test('it never requires a communication channel for an unsupported event type', function (
    JobApplicationEventType $type,
) {
    expect(
        ! $type->requiresCommunicationChannel()
        || $type->supportsCommunicationChannel()
    )->toBeTrue();
})->with(JobApplicationEventType::cases());

test('it identifies exactly the supported interview event types', function () {
    $expected = [
        JobApplicationEventType::InterviewScheduled,
        JobApplicationEventType::InterviewRegistered,
        JobApplicationEventType::InterviewRescheduled,
        JobApplicationEventType::InterviewDeadlineChanged,
        JobApplicationEventType::InterviewCompleted,
        JobApplicationEventType::InterviewResultReceived,
        JobApplicationEventType::InterviewCancelled,
    ];

    $actual = array_values(array_filter(
        JobApplicationEventType::cases(),
        fn (JobApplicationEventType $type): bool => $type->isInterviewEvent(),
    ));

    expect($actual)
        ->toHaveCount(count($expected))
        ->toEqualCanonicalizing($expected);
});

test('it never supports or requires a communication channel for an interview event', function (
    JobApplicationEventType $type,
) {
    if ($type->isInterviewEvent()) {
        expect($type->supportsCommunicationChannel())
            ->toBeFalse()
            ->and($type->requiresCommunicationChannel())
            ->toBeFalse();
    } else {
        expect($type->isInterviewEvent())->toBeFalse();
    }
})->with(JobApplicationEventType::cases());
