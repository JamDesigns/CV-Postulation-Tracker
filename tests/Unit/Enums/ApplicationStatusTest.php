<?php

use App\Enums\ApplicationStatus;
use Tests\TestCase;

uses(TestCase::class);

test('it identifies follow up sent as a legacy status', function () {
    expect(ApplicationStatus::FollowUpSent->isLegacy())->toBeTrue();
});

test('it identifies all other statuses as active', function () {
    foreach (ApplicationStatus::cases() as $status) {
        if ($status === ApplicationStatus::FollowUpSent) {
            continue;
        }

        expect($status->isLegacy())->toBeFalse();
    }
});

test('it returns only active application statuses', function () {
    expect(ApplicationStatus::activeCases())->toBe([
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::Rejected,
        ApplicationStatus::Paused,
        ApplicationStatus::Hired,
    ]);
});

test('it excludes legacy statuses from active options', function () {
    $options = ApplicationStatus::activeOptions();

    expect($options)
        ->toHaveCount(9)
        ->not->toHaveKey(ApplicationStatus::FollowUpSent->value);

    foreach (ApplicationStatus::activeCases() as $status) {
        expect($options[$status->value])->toBe($status->label());
    }
});

test('it preserves legacy statuses in all options', function () {
    $options = ApplicationStatus::options();

    expect($options)
        ->toHaveCount(10)
        ->toHaveKey(ApplicationStatus::FollowUpSent->value);

    foreach (ApplicationStatus::cases() as $status) {
        expect($options[$status->value])->toBe($status->label());
    }
});

test('it resolves persisted legacy status values', function () {
    expect(ApplicationStatus::from('follow_up_sent'))
        ->toBe(ApplicationStatus::FollowUpSent);
});
