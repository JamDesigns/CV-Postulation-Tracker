<?php

use App\Enums\JobApplicationEventType;

test('it defines the communication channel rules for every event type', function (
    JobApplicationEventType $type,
    bool $supportsChannel,
    bool $requiresChannel,
) {
    expect($type->supportsCommunicationChannel())
        ->toBe($supportsChannel)
        ->and($type->requiresCommunicationChannel())
        ->toBe($requiresChannel);
})->with([
    'manual note' => [
        JobApplicationEventType::ManualNote,
        false,
        false,
    ],
    'status changed' => [
        JobApplicationEventType::StatusChanged,
        false,
        false,
    ],
    'application sent' => [
        JobApplicationEventType::ApplicationSent,
        false,
        false,
    ],
    'communication sent' => [
        JobApplicationEventType::CommunicationSent,
        true,
        true,
    ],
    'communication received' => [
        JobApplicationEventType::CommunicationReceived,
        true,
        true,
    ],
    'inquiry sent' => [
        JobApplicationEventType::InquirySent,
        true,
        true,
    ],
    'response received' => [
        JobApplicationEventType::ResponseReceived,
        true,
        true,
    ],
    'technical test' => [
        JobApplicationEventType::TechnicalTest,
        true,
        false,
    ],
    'interview scheduled' => [
        JobApplicationEventType::InterviewScheduled,
        false,
        false,
    ],
    'interview completed' => [
        JobApplicationEventType::InterviewCompleted,
        false,
        false,
    ],
    'follow-up sent' => [
        JobApplicationEventType::FollowUpSent,
        true,
        true,
    ],
    'paused' => [
        JobApplicationEventType::Paused,
        false,
        false,
    ],
    'rejected' => [
        JobApplicationEventType::Rejected,
        false,
        false,
    ],
    'reopened' => [
        JobApplicationEventType::Reopened,
        false,
        false,
    ],
    'hired' => [
        JobApplicationEventType::Hired,
        false,
        false,
    ],
]);

test('it never requires a communication channel for an unsupported event type', function (
    JobApplicationEventType $type,
) {
    expect(
        ! $type->requiresCommunicationChannel()
        || $type->supportsCommunicationChannel()
    )->toBeTrue();
})->with(JobApplicationEventType::cases());
