<?php

use App\Enums\InterviewStatus;
use App\Services\InterviewTransitionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

dataset('interview transition matrix', [
    'confirmed' => [
        InterviewStatus::Confirmed,
        [
            InterviewStatus::InProgress,
            InterviewStatus::Completed,
            InterviewStatus::WaitingFeedback,
            InterviewStatus::Finished,
            InterviewStatus::Cancelled,
        ],
    ],
    'in progress' => [
        InterviewStatus::InProgress,
        [
            InterviewStatus::Completed,
            InterviewStatus::WaitingFeedback,
            InterviewStatus::Finished,
            InterviewStatus::Cancelled,
        ],
    ],
    'completed' => [
        InterviewStatus::Completed,
        [
            InterviewStatus::WaitingFeedback,
            InterviewStatus::Finished,
        ],
    ],
    'waiting feedback' => [
        InterviewStatus::WaitingFeedback,
        [
            InterviewStatus::Finished,
        ],
    ],
    'finished' => [
        InterviewStatus::Finished,
        [],
    ],
    'cancelled' => [
        InterviewStatus::Cancelled,
        [],
    ],
]);

test('it returns the allowed interview transitions', function (
    InterviewStatus $status,
    array $expected,
) {
    $service = new InterviewTransitionService;

    expect($service->allowedTransitions($status))
        ->toBe($expected);
})->with('interview transition matrix');

test('it validates every possible interview transition', function (
    InterviewStatus $status,
    array $allowed,
) {
    $service = new InterviewTransitionService;

    foreach (InterviewStatus::cases() as $target) {
        expect($service->canTransition($status, $target))
            ->toBe(in_array($target, $allowed, true));
    }
})->with('interview transition matrix');

test('it accepts allowed interview transitions', function (
    InterviewStatus $status,
    array $allowed,
) {
    $service = new InterviewTransitionService;

    expect($service->allowedTransitions($status))
        ->toBe($allowed);

    foreach ($allowed as $target) {
        expect(fn () => $service->ensureCanTransition(
            $status,
            $target,
        ))->not->toThrow(ValidationException::class);
    }
})->with('interview transition matrix');

test('it rejects forbidden interview transitions', function (
    InterviewStatus $status,
    array $allowed,
) {
    $service = new InterviewTransitionService;

    foreach (InterviewStatus::cases() as $target) {
        if (in_array($target, $allowed, true)) {
            continue;
        }

        expect(fn () => $service->ensureCanTransition(
            $status,
            $target,
        ))->toThrow(ValidationException::class);
    }
})->with('interview transition matrix');

test('it returns translated options for allowed transitions', function (
    InterviewStatus $status,
    array $allowed,
) {
    $service = new InterviewTransitionService;

    $expected = [];

    foreach ($allowed as $target) {
        $expected[$target->value] = $target->label();
    }

    expect($service->transitionOptions($status))
        ->toBe($expected);
})->with('interview transition matrix');

test('it determines whether an interview can be rescheduled', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canReschedule($status))
        ->toBe($status === InterviewStatus::Confirmed);
})->with(InterviewStatus::cases());

test('it determines whether an interview deadline can be changed', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canChangeDeadline($status))
        ->toBe(in_array($status, [
            InterviewStatus::Confirmed,
            InterviewStatus::InProgress,
        ], true));
})->with(InterviewStatus::cases());

test('it determines whether an interview can be started', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canStart($status))
        ->toBe($status === InterviewStatus::Confirmed);
})->with(InterviewStatus::cases());

test('it determines whether an interview can be completed', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canComplete($status))
        ->toBe(in_array($status, [
            InterviewStatus::Confirmed,
            InterviewStatus::InProgress,
        ], true));
})->with(InterviewStatus::cases());

test('it determines whether an interview can wait for feedback', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canWaitForFeedback($status))
        ->toBe(in_array($status, [
            InterviewStatus::Confirmed,
            InterviewStatus::InProgress,
            InterviewStatus::Completed,
        ], true));
})->with(InterviewStatus::cases());

test('it determines whether an interview result can be registered', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canRegisterResult($status))
        ->toBe(in_array($status, [
            InterviewStatus::Confirmed,
            InterviewStatus::InProgress,
            InterviewStatus::Completed,
            InterviewStatus::WaitingFeedback,
        ], true));
})->with(InterviewStatus::cases());

test('it determines whether an interview can be cancelled', function (
    InterviewStatus $status,
) {
    $service = new InterviewTransitionService;

    expect($service->canCancel($status))
        ->toBe(in_array($status, [
            InterviewStatus::Confirmed,
            InterviewStatus::InProgress,
        ], true));
})->with(InterviewStatus::cases());
