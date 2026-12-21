<?php

use App\Enums\ApplicationStatus;
use App\Services\ApplicationTransitionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

dataset('application status transitions', [
    'pending' => [
        ApplicationStatus::Pending,
        [
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
        ],
    ],

    'sent' => [
        ApplicationStatus::Sent,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],

    'responded' => [
        ApplicationStatus::Responded,
        [
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],

    'interview' => [
        ApplicationStatus::Interview,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],

    'technical test' => [
        ApplicationStatus::TechnicalTest,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],

    'waiting feedback' => [
        ApplicationStatus::WaitingFeedback,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::Paused,
            ApplicationStatus::Rejected,
            ApplicationStatus::Hired,
        ],
    ],

    'paused' => [
        ApplicationStatus::Paused,
        [
            ApplicationStatus::Pending,
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
            ApplicationStatus::Rejected,
        ],
    ],

    'rejected' => [
        ApplicationStatus::Rejected,
        [
            ApplicationStatus::Pending,
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ],
    ],

    'hired' => [
        ApplicationStatus::Hired,
        [],
    ],

    'legacy follow up sent' => [
        ApplicationStatus::FollowUpSent,
        [],
    ],
]);

test('it returns the expected allowed transitions', function (
    ApplicationStatus $from,
    array $expected,
) {
    $service = new ApplicationTransitionService;

    expect($service->allowedTransitions($from))->toBe($expected);
})->with('application status transitions');

test('it validates every possible destination status', function (
    ApplicationStatus $from,
    array $expected,
) {
    $service = new ApplicationTransitionService;

    foreach (ApplicationStatus::cases() as $to) {
        expect($service->canTransition($from, $to))
            ->toBe(in_array($to, $expected, true));
    }
})->with('application status transitions');

test('it returns translated options for allowed transitions', function (
    ApplicationStatus $from,
    array $expected,
) {
    $service = new ApplicationTransitionService;

    $expectedOptions = [];

    foreach ($expected as $status) {
        $expectedOptions[$status->value] = $status->label();
    }

    expect($service->transitionOptions($from))
        ->toBe($expectedOptions);
})->with('application status transitions');

test('it never allows a transition to a legacy status', function () {
    $service = new ApplicationTransitionService;

    foreach (ApplicationStatus::cases() as $from) {
        expect($service->canTransition(
            $from,
            ApplicationStatus::FollowUpSent,
        ))->toBeFalse();
    }
});

test('it never treats an unchanged status as a transition', function () {
    $service = new ApplicationTransitionService;

    foreach (ApplicationStatus::cases() as $status) {
        expect($service->canTransition($status, $status))
            ->toBeFalse();
    }
});

dataset('allowed execution transitions', [
    'pending to sent' => [
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
    ],
    'sent to responded' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
    ],
    'responded to interview' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
    ],
    'interview to technical test' => [
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
    ],
    'technical test to waiting feedback' => [
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
    ],
    'waiting feedback to hired' => [
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::Hired,
    ],
    'paused to sent' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Sent,
    ],
    'rejected to responded' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Responded,
    ],
]);

test('ensure can transition accepts allowed transitions', function (
    ApplicationStatus $from,
    ApplicationStatus $to,
) {
    $service = new ApplicationTransitionService;

    $service->ensureCanTransition($from, $to);

    expect($service->canTransition($from, $to))->toBeTrue();
})->with('allowed execution transitions');

dataset('forbidden execution transitions', [
    'pending to hired' => [
        ApplicationStatus::Pending,
        ApplicationStatus::Hired,
    ],
    'sent to pending' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Pending,
    ],
    'responded to legacy follow up sent' => [
        ApplicationStatus::Responded,
        ApplicationStatus::FollowUpSent,
    ],
    'legacy follow up sent to responded' => [
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::Responded,
    ],
    'hired to pending' => [
        ApplicationStatus::Hired,
        ApplicationStatus::Pending,
    ],
    'paused to hired' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Hired,
    ],
    'rejected to hired' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Hired,
    ],
    'interview to interview' => [
        ApplicationStatus::Interview,
        ApplicationStatus::Interview,
    ],
]);

test('ensure can transition rejects forbidden transitions', function (
    ApplicationStatus $from,
    ApplicationStatus $to,
) {
    $service = new ApplicationTransitionService;

    expect(fn () => $service->ensureCanTransition($from, $to))
        ->toThrow(ValidationException::class);
})->with('forbidden execution transitions');

test('invalid transition validation message is correctly translated', function (
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $service = new ApplicationTransitionService;

        $from = ApplicationStatus::Hired;
        $to = ApplicationStatus::Pending;

        $translationKey = 'job-applications.validation.invalid_status_transition';

        expect(app('translator')->hasForLocale($translationKey, $locale))
            ->toBeTrue();

        $expectedMessage = __($translationKey, [
            'from' => $from->label(),
            'to' => $to->label(),
        ]);

        try {
            $service->ensureCanTransition($from, $to);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe([
                'status' => [$expectedMessage],
            ]);
        }
    } finally {
        app()->setLocale($originalLocale);
    }
})->with(require __DIR__.'/../../../config/locales.php');

dataset('specific application action permissions', [
    'pending' => [
        ApplicationStatus::Pending,
        true, true, false,
    ],
    'sent' => [
        ApplicationStatus::Sent,
        false, true, false,
    ],
    'responded' => [
        ApplicationStatus::Responded,
        false, true, false,
    ],
    'interview' => [
        ApplicationStatus::Interview,
        false, true, false,
    ],
    'technical test' => [
        ApplicationStatus::TechnicalTest,
        false, false, false,
    ],
    'waiting feedback' => [
        ApplicationStatus::WaitingFeedback,
        false, true, false,
    ],
    'legacy follow up sent' => [
        ApplicationStatus::FollowUpSent,
        false, false, false,
    ],
    'paused' => [
        ApplicationStatus::Paused,
        false, false, true,
    ],
    'rejected' => [
        ApplicationStatus::Rejected,
        false, false, true,
    ],
    'hired' => [
        ApplicationStatus::Hired,
        false, false, false,
    ],
]);

test('specific application actions respect their source status restrictions', function (
    ApplicationStatus $status,
    bool $canMarkAsSent,
    bool $canMarkAsTechnicalTest,
    bool $canReopen,
) {
    $service = new ApplicationTransitionService;

    expect($service->canMarkAsSent($status))
        ->toBe($canMarkAsSent)
        ->and($service->canMarkAsTechnicalTest($status))
        ->toBe($canMarkAsTechnicalTest)
        ->and($service->canReopen($status))
        ->toBe($canReopen);
})->with('specific application action permissions');

test('reopen destinations respect source and destination restrictions', function (
    ApplicationStatus $from,
) {
    $service = new ApplicationTransitionService;

    $expectedDestinations = in_array($from, [
        ApplicationStatus::Paused,
        ApplicationStatus::Rejected,
    ], true)
        ? [
            ApplicationStatus::Pending,
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ]
        : [];

    foreach (ApplicationStatus::cases() as $to) {
        expect($service->canReopenTo($from, $to))
            ->toBe(in_array($to, $expectedDestinations, true));
    }
})->with(ApplicationStatus::cases());

test('reopen options contain only translated supported destinations', function (
    ApplicationStatus $from,
) {
    $service = new ApplicationTransitionService;

    $expectedOptions = in_array($from, [
        ApplicationStatus::Paused,
        ApplicationStatus::Rejected,
    ], true)
        ? [
            ApplicationStatus::Pending->value => ApplicationStatus::Pending->label(),
            ApplicationStatus::Sent->value => ApplicationStatus::Sent->label(),
            ApplicationStatus::Responded->value => ApplicationStatus::Responded->label(),
            ApplicationStatus::Interview->value => ApplicationStatus::Interview->label(),
            ApplicationStatus::TechnicalTest->value => ApplicationStatus::TechnicalTest->label(),
            ApplicationStatus::WaitingFeedback->value => ApplicationStatus::WaitingFeedback->label(),
        ]
        : [];

    expect($service->reopenOptions($from))
        ->toBe($expectedOptions);
})->with(ApplicationStatus::cases());

test('ensure can mark as sent enforces the initial sending restrictions', function (
    ApplicationStatus $from,
) {
    $service = new ApplicationTransitionService;

    if ($from === ApplicationStatus::Pending) {
        expect(fn () => $service->ensureCanMarkAsSent($from))
            ->not->toThrow(ValidationException::class);

        return;
    }

    expect(fn () => $service->ensureCanMarkAsSent($from))
        ->toThrow(ValidationException::class);
})->with(ApplicationStatus::cases());

test('ensure can mark as technical test enforces the technical test restrictions', function (
    ApplicationStatus $from,
) {
    $service = new ApplicationTransitionService;

    $allowed = in_array($from, [
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        ApplicationStatus::WaitingFeedback,
    ], true);

    if ($allowed) {
        expect(fn () => $service->ensureCanMarkAsTechnicalTest($from))
            ->not->toThrow(ValidationException::class);

        return;
    }

    expect(fn () => $service->ensureCanMarkAsTechnicalTest($from))
        ->toThrow(ValidationException::class);
})->with(ApplicationStatus::cases());

test('ensure can reopen to enforces the reopening restrictions', function (
    ApplicationStatus $from,
    ApplicationStatus $to,
) {
    $service = new ApplicationTransitionService;

    $allowed = in_array($from, [
        ApplicationStatus::Paused,
        ApplicationStatus::Rejected,
    ], true) && in_array($to, [
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
    ], true);

    if ($allowed) {
        expect(fn () => $service->ensureCanReopenTo($from, $to))
            ->not->toThrow(ValidationException::class);

        return;
    }

    expect(fn () => $service->ensureCanReopenTo($from, $to))
        ->toThrow(ValidationException::class);
})->with(ApplicationStatus::cases())
    ->with(ApplicationStatus::cases());

test('ensure has cv version accepts an associated cv version', function () {
    $service = new ApplicationTransitionService;

    expect(fn () => $service->ensureHasCvVersion(1))
        ->not->toThrow(ValidationException::class);
});

test('ensure has cv version rejects a missing cv version', function () {
    $service = new ApplicationTransitionService;

    expect(fn () => $service->ensureHasCvVersion(null))
        ->toThrow(ValidationException::class);
});

test('missing cv version validation returns the correct field and translated message', function (
    string $locale,
) {
    app()->setLocale($locale);

    $service = new ApplicationTransitionService;

    try {
        $service->ensureHasCvVersion(null);

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'cv_version_id' => [
                __('validation.required', [
                    'attribute' => __('job-applications.fields.cv_version_id'),
                ]),
            ],
        ]);
    }
})->with(require __DIR__.'/../../../config/locales.php');

test('it allows follow-up registration only for supported application statuses', function (
    ApplicationStatus $status,
) {
    $service = new ApplicationTransitionService;

    $expected = in_array($status, [
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
    ], true);

    expect($service->canMarkFollowUpSent($status))
        ->toBe($expected);
})->with(ApplicationStatus::cases());

test('ensure can mark follow up sent enforces the source status restrictions', function (
    ApplicationStatus $status,
) {
    $service = new ApplicationTransitionService;

    $allowed = in_array($status, [
        ApplicationStatus::Sent,
        ApplicationStatus::Responded,
        ApplicationStatus::Interview,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::WaitingFeedback,
    ], true);

    if ($allowed) {
        expect(fn () => $service->ensureCanMarkFollowUpSent($status))
            ->not->toThrow(ValidationException::class);

        return;
    }

    expect(fn () => $service->ensureCanMarkFollowUpSent($status))
        ->toThrow(ValidationException::class);
})->with(ApplicationStatus::cases());

test('follow up validation returns the correct field and translated message', function (
    ApplicationStatus $status,
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $service = new ApplicationTransitionService;

        $translationKey = 'job-applications.validation.follow_up_not_allowed';

        expect(app('translator')->hasForLocale($translationKey, $locale))
            ->toBeTrue();

        $expectedMessage = __($translationKey, [
            'status' => $status->label(),
        ]);

        try {
            $service->ensureCanMarkFollowUpSent($status);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe([
                'status' => [$expectedMessage],
            ]);
        }
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
    ApplicationStatus::FollowUpSent,
])->with(require __DIR__.'/../../../config/locales.php');

dataset('communication status transitions', [
    'pending' => [
        ApplicationStatus::Pending,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
        ],
        true,
    ],

    'sent' => [
        ApplicationStatus::Sent,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ],
        true,
    ],

    'responded' => [
        ApplicationStatus::Responded,
        [
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ],
        true,
    ],

    'interview' => [
        ApplicationStatus::Interview,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ],
        true,
    ],

    'technical test' => [
        ApplicationStatus::TechnicalTest,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::WaitingFeedback,
        ],
        true,
    ],

    'waiting feedback' => [
        ApplicationStatus::WaitingFeedback,
        [
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
        ],
        true,
    ],

    'paused' => [
        ApplicationStatus::Paused,
        [],
        true,
    ],

    'rejected' => [
        ApplicationStatus::Rejected,
        [],
        false,
    ],

    'hired' => [
        ApplicationStatus::Hired,
        [],
        false,
    ],

    'legacy follow up sent' => [
        ApplicationStatus::FollowUpSent,
        [],
        false,
    ],
]);

test('communication transitions respect every source and destination status', function (
    ApplicationStatus $from,
    array $expectedDestinations,
    bool $canUpdateFollowUp,
) {
    $service = new ApplicationTransitionService;

    foreach (ApplicationStatus::cases() as $to) {
        expect($service->canTransitionFromCommunication($from, $to))
            ->toBe(in_array($to, $expectedDestinations, true));
    }
})->with('communication status transitions');

test('communication transition options contain only allowed translated destinations', function (
    ApplicationStatus $from,
    array $expectedDestinations,
    bool $canUpdateFollowUp,
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $service = new ApplicationTransitionService;

        $expectedOptions = [];

        foreach ($expectedDestinations as $status) {
            $expectedOptions[$status->value] = $status->label();
        }

        expect($service->communicationTransitionOptions($from))
            ->toBe($expectedOptions);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('communication status transitions')
    ->with(require __DIR__.'/../../../config/locales.php');

test('ensure can transition from communication enforces every destination restriction', function (
    ApplicationStatus $from,
    array $expectedDestinations,
    bool $canUpdateFollowUp,
    ApplicationStatus $to,
) {
    $service = new ApplicationTransitionService;

    if (in_array($to, $expectedDestinations, true)) {
        expect(fn () => $service->ensureCanTransitionFromCommunication($from, $to))
            ->not->toThrow(ValidationException::class);

        return;
    }

    expect(fn () => $service->ensureCanTransitionFromCommunication($from, $to))
        ->toThrow(ValidationException::class);
})->with('communication status transitions')
    ->with(ApplicationStatus::cases());

test('communication follow up updates respect application status restrictions', function (
    ApplicationStatus $from,
    array $expectedDestinations,
    bool $canUpdateFollowUp,
) {
    $service = new ApplicationTransitionService;

    expect($service->canUpdateCommunicationFollowUp($from))
        ->toBe($canUpdateFollowUp);
})->with('communication status transitions');

dataset('forbidden communication transitions', [
    'initial sending requires its dedicated action' => [
        ApplicationStatus::Pending,
        ApplicationStatus::Sent,
    ],

    'pausing requires its dedicated action' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Paused,
    ],

    'rejection requires its dedicated action' => [
        ApplicationStatus::Responded,
        ApplicationStatus::Rejected,
    ],

    'hiring requires its dedicated action' => [
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::Hired,
    ],

    'paused application requires reopening' => [
        ApplicationStatus::Paused,
        ApplicationStatus::Responded,
    ],

    'rejected application requires reopening' => [
        ApplicationStatus::Rejected,
        ApplicationStatus::Responded,
    ],

    'hired application cannot transition' => [
        ApplicationStatus::Hired,
        ApplicationStatus::Responded,
    ],

    'legacy destination is forbidden' => [
        ApplicationStatus::Sent,
        ApplicationStatus::FollowUpSent,
    ],

    'legacy source is forbidden' => [
        ApplicationStatus::FollowUpSent,
        ApplicationStatus::Responded,
    ],

    'unchanged status is not a transition' => [
        ApplicationStatus::Sent,
        ApplicationStatus::Sent,
    ],
]);

test('communication transition validation returns the correct field and translated message', function (
    ApplicationStatus $from,
    ApplicationStatus $to,
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $service = new ApplicationTransitionService;

        $translationKey = 'job-applications.validation.invalid_status_transition';

        expect(app('translator')->hasForLocale($translationKey, $locale))
            ->toBeTrue();

        $expectedMessage = __($translationKey, [
            'from' => $from->label(),
            'to' => $to->label(),
        ]);

        try {
            $service->ensureCanTransitionFromCommunication($from, $to);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe([
                'status_to' => [$expectedMessage],
            ]);
        }
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('forbidden communication transitions')
    ->with(require __DIR__.'/../../../config/locales.php');
