<?php

use App\Enums\TechnicalAssessmentStatus;
use App\Services\TechnicalAssessmentTransitionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

dataset('technical assessment transition matrix', [
    'pending' => [
        TechnicalAssessmentStatus::Pending,
        [
            TechnicalAssessmentStatus::InProgress,
            TechnicalAssessmentStatus::Completed,
            TechnicalAssessmentStatus::WaitingFeedback,
            TechnicalAssessmentStatus::Finished,
            TechnicalAssessmentStatus::Cancelled,
        ],
    ],
    'in progress' => [
        TechnicalAssessmentStatus::InProgress,
        [
            TechnicalAssessmentStatus::Completed,
            TechnicalAssessmentStatus::WaitingFeedback,
            TechnicalAssessmentStatus::Finished,
            TechnicalAssessmentStatus::Cancelled,
        ],
    ],
    'completed' => [
        TechnicalAssessmentStatus::Completed,
        [
            TechnicalAssessmentStatus::WaitingFeedback,
            TechnicalAssessmentStatus::Finished,
        ],
    ],
    'waiting feedback' => [
        TechnicalAssessmentStatus::WaitingFeedback,
        [
            TechnicalAssessmentStatus::Finished,
        ],
    ],
    'finished' => [
        TechnicalAssessmentStatus::Finished,
        [],
    ],
    'cancelled' => [
        TechnicalAssessmentStatus::Cancelled,
        [],
    ],
]);

test('it returns the allowed technical assessment transitions', function (
    TechnicalAssessmentStatus $status,
    array $expected,
) {
    $service = new TechnicalAssessmentTransitionService;

    expect($service->allowedTransitions($status))
        ->toBe($expected);
})->with('technical assessment transition matrix');

test('it validates every possible technical assessment transition', function (
    TechnicalAssessmentStatus $from,
    array $allowed,
) {
    $service = new TechnicalAssessmentTransitionService;

    foreach (TechnicalAssessmentStatus::cases() as $to) {
        expect($service->canTransition($from, $to))
            ->toBe(in_array($to, $allowed, true));
    }
})->with('technical assessment transition matrix');

test('it accepts allowed technical assessment transitions', function (
    TechnicalAssessmentStatus $from,
    array $allowed,
) {
    $service = new TechnicalAssessmentTransitionService;

    expect($service->allowedTransitions($from))
        ->toBe($allowed);

    foreach ($allowed as $to) {
        $service->ensureCanTransition($from, $to);

        expect($service->canTransition($from, $to))
            ->toBeTrue();
    }
})->with('technical assessment transition matrix');

test('it rejects forbidden technical assessment transitions', function (
    TechnicalAssessmentStatus $from,
    array $allowed,
) {
    $service = new TechnicalAssessmentTransitionService;

    foreach (TechnicalAssessmentStatus::cases() as $to) {
        if (in_array($to, $allowed, true)) {
            continue;
        }

        expect(fn () => $service->ensureCanTransition($from, $to))
            ->toThrow(ValidationException::class);
    }
})->with('technical assessment transition matrix');

test('it returns translated options for allowed assessment transitions', function (
    TechnicalAssessmentStatus $status,
    array $allowed,
) {
    $service = new TechnicalAssessmentTransitionService;

    $expected = [];

    foreach ($allowed as $target) {
        $expected[$target->value] = $target->label();
    }

    expect($service->transitionOptions($status))
        ->toBe($expected);
})->with('technical assessment transition matrix');

dataset('technical assessment lifecycle action availability', [
    'pending' => [
        TechnicalAssessmentStatus::Pending,
        true,
        true,
        true,
        true,
        true,
        true,
        true,
    ],
    'in progress' => [
        TechnicalAssessmentStatus::InProgress,
        false,
        true,
        false,
        true,
        true,
        true,
        true,
    ],
    'completed' => [
        TechnicalAssessmentStatus::Completed,
        false,
        false,
        false,
        false,
        true,
        true,
        false,
    ],
    'waiting feedback' => [
        TechnicalAssessmentStatus::WaitingFeedback,
        false,
        false,
        false,
        false,
        false,
        true,
        false,
    ],
    'finished' => [
        TechnicalAssessmentStatus::Finished,
        false,
        false,
        false,
        false,
        false,
        false,
        false,
    ],
    'cancelled' => [
        TechnicalAssessmentStatus::Cancelled,
        false,
        false,
        false,
        false,
        false,
        false,
        false,
    ],
]);

test('it determines the available technical assessment lifecycle actions', function (
    TechnicalAssessmentStatus $status,
    bool $canReschedule,
    bool $canChangeDeadline,
    bool $canStart,
    bool $canComplete,
    bool $canWaitForFeedback,
    bool $canRegisterResult,
    bool $canCancel,
) {
    $service = new TechnicalAssessmentTransitionService;

    expect($service->canReschedule($status))
        ->toBe($canReschedule)
        ->and($service->canChangeDeadline($status))
        ->toBe($canChangeDeadline)
        ->and($service->canStart($status))
        ->toBe($canStart)
        ->and($service->canComplete($status))
        ->toBe($canComplete)
        ->and($service->canWaitForFeedback($status))
        ->toBe($canWaitForFeedback)
        ->and($service->canRegisterResult($status))
        ->toBe($canRegisterResult)
        ->and($service->canCancel($status))
        ->toBe($canCancel);
})->with('technical assessment lifecycle action availability');

test('it prevents transitions from terminal technical assessment statuses', function (
    TechnicalAssessmentStatus $status,
) {
    $service = new TechnicalAssessmentTransitionService;

    expect($service->allowedTransitions($status))
        ->toBeEmpty()
        ->and($service->transitionOptions($status))
        ->toBeEmpty();

    foreach (TechnicalAssessmentStatus::cases() as $target) {
        expect($service->canTransition($status, $target))
            ->toBeFalse();
    }
})->with([
    TechnicalAssessmentStatus::Finished,
    TechnicalAssessmentStatus::Cancelled,
]);

test('it prevents transitions to the current technical assessment status', function (
    TechnicalAssessmentStatus $status,
) {
    $service = new TechnicalAssessmentTransitionService;

    expect($service->canTransition($status, $status))
        ->toBeFalse();

    expect(fn () => $service->ensureCanTransition($status, $status))
        ->toThrow(ValidationException::class);
})->with(TechnicalAssessmentStatus::cases());

test('it reports forbidden transitions as status validation errors', function () {
    $service = new TechnicalAssessmentTransitionService;

    $from = TechnicalAssessmentStatus::Finished;
    $to = TechnicalAssessmentStatus::Pending;

    try {
        $service->ensureCanTransition($from, $to);
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('status')
            ->and($exception->errors()['status'])
            ->toBe([
                __('technical-assessments.validation.invalid_status_transition', [
                    'from' => $from->label(),
                    'to' => $to->label(),
                ]),
            ]);

        return;
    }

    throw new RuntimeException(
        'The forbidden technical assessment transition was not rejected.',
    );
});
