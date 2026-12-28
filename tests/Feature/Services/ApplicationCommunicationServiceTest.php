<?php

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\JobApplication;
use App\Services\ApplicationCommunicationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function createCommunicationApplication(
    ApplicationStatus $status = ApplicationStatus::Sent,
): JobApplication {
    return JobApplication::query()->create([
        'company_id' => companyId('Communication Test Company'),
        'job_title' => 'Backend Developer',
        'status' => $status,
        'next_step' => 'Original next step',
        'next_action_at' => '2026-08-20',
    ]);
}

function communicationData(
    JobApplication $application,
    array $overrides = [],
): array {
    return array_replace([
        'communication_type' => JobApplicationEventType::CommunicationReceived->value,
        'communication_channel' => CommunicationChannel::Email->value,
        'communication_detail' => 'Communication content',
        'follow_up_snapshot' => app(ApplicationCommunicationService::class)
            ->followUpSnapshot($application),
    ], $overrides);
}

dataset('unified communication types', [
    JobApplicationEventType::CommunicationReceived,
    JobApplicationEventType::CommunicationSent,
    JobApplicationEventType::InquirySent,
    JobApplicationEventType::ResponseReceived,
    JobApplicationEventType::FollowUpSent,
]);

test('it exposes exactly the supported communication types', function () {
    $service = app(ApplicationCommunicationService::class);

    $expected = collect([
        JobApplicationEventType::CommunicationReceived,
        JobApplicationEventType::CommunicationSent,
        JobApplicationEventType::InquirySent,
        JobApplicationEventType::ResponseReceived,
        JobApplicationEventType::FollowUpSent,
    ])->mapWithKeys(fn (JobApplicationEventType $type): array => [
        $type->value => $type->label(),
    ])->all();

    expect($service->communicationTypeOptions())
        ->toEqual($expected);
});

test('it registers every communication type without automatically changing the status', function (
    JobApplicationEventType $type,
) {
    $application = createCommunicationApplication();
    $service = app(ApplicationCommunicationService::class);

    $event = $service->register(
        $application,
        communicationData($application, [
            'communication_type' => $type->value,
        ]),
    );

    $application->refresh();
    $event->refresh();

    expect($event->type)
        ->toBe($type)
        ->and($event->communication_channel)
        ->toBe(CommunicationChannel::Email)
        ->and($event->title)
        ->toBe($type->label())
        ->and($event->body)
        ->toBe('Communication content')
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBeNull()
        ->and($application->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->next_step)
        ->toBe('Original next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-20');
})->with('unified communication types');

test('it accepts every supported communication channel', function (
    CommunicationChannel $channel,
) {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'communication_channel' => $channel->value,
        ]),
    );

    expect($event->refresh()->communication_channel)
        ->toBe($channel);
})->with(CommunicationChannel::cases());

test('it uses the actual registration time when the effective date is omitted', function () {
    $application = createCommunicationApplication();

    Carbon::setTestNow('2026-08-02 14:35:20');

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application),
    );

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-08-02 14:35:20')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-08-02 14:35:20');
});

test('it uses the actual registration time when the effective date is null', function () {
    $application = createCommunicationApplication();

    Carbon::setTestNow('2026-08-02 14:35:20');

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'occurred_at' => null,
        ]),
    );

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-08-02 14:35:20');
});

test('it preserves an explicitly supplied effective date and time', function () {
    $application = createCommunicationApplication();

    Carbon::setTestNow('2026-08-05 15:00:00');

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-08-03 10:25:30',
        ]),
    );

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-08-03 10:25:30')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-08-05 15:00:00');
});

test('it accepts an effective time earlier on the application creation day', function () {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-08-01 08:00:00',
        ]),
    );

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-08-01 08:00:00');
});

dataset('invalid communication dates', [
    'future date and time' => [
        '2026-08-01 09:00:01',
        'job-applications.validation.communication_occurred_at_max_date',
    ],
]);

test('it rejects invalid effective dates without persisting an event', function (
    string $occurredAt,
    string $translationKey,
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $application = createCommunicationApplication();
        $eventCount = $application->events()->count('*');

        expect(app('translator')->hasForLocale($translationKey, $locale))
            ->toBeTrue();

        try {
            app(ApplicationCommunicationService::class)->register(
                $application,
                communicationData($application, [
                    'occurred_at' => $occurredAt,
                ]),
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe([
                'occurred_at' => [__($translationKey)],
            ]);
        }

        expect($application->events()->count('*'))
            ->toBe($eventCount);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('invalid communication dates')
    ->with(require __DIR__.'/../../../config/locales.php');

test('it applies an explicitly selected status transition and follow up', function (
    ApplicationStatus $destination,
) {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'status_to' => $destination->value,
            'next_step' => 'Updated next step',
            'next_action_at' => '2026-08-25',
        ]),
    );

    $application->refresh();
    $event->refresh();

    expect($application->status)
        ->toBe($destination)
        ->and($application->next_step)
        ->toBe('Updated next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25')
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBe($destination)
        ->and($event->next_action_at?->toDateString())
        ->toBe('2026-08-25');
})->with([
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
]);

test('it rejects forbidden explicit status transitions', function (
    ApplicationStatus $destination,
) {
    $application = createCommunicationApplication();
    $eventCount = $application->events()->count('*');

    expect(fn () => app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'status_to' => $destination->value,
            'next_step' => 'Unauthorized update',
        ]),
    ))->toThrow(ValidationException::class);

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->next_step)
        ->toBe('Original next step')
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
    ApplicationStatus::FollowUpSent,
]);

test('it updates follow up without changing the application status', function () {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'next_step' => '  Wait for feedback  ',
            'next_action_at' => '2026-08-26',
        ]),
    );

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->next_step)
        ->toBe('Wait for feedback')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-26')
        ->and($event->status_to)
        ->toBeNull();
});

test('it allows explicitly clearing follow up fields', function () {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'next_step' => '   ',
            'next_action_at' => null,
        ]),
    );

    $application->refresh();

    expect($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull();
});

test('it preserves follow up fields that are not supplied', function () {
    $application = createCommunicationApplication();

    app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application),
    );

    $application->refresh();

    expect($application->next_step)
        ->toBe('Original next step')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-20');
});

test('it trims communication content before persistence', function () {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'communication_detail' => '  Received a response.  ',
        ]),
    );

    expect($event->refresh()->body)
        ->toBe('Received a response.');
});

dataset('invalid communication data', [
    'missing type' => [
        ['communication_type' => null],
        'communication_type',
    ],
    'unsupported type' => [
        ['communication_type' => JobApplicationEventType::ManualNote->value],
        'communication_type',
    ],
    'invalid type' => [
        ['communication_type' => 'invalid'],
        'communication_type',
    ],
    'missing channel' => [
        ['communication_channel' => null],
        'communication_channel',
    ],
    'invalid channel' => [
        ['communication_channel' => 'invalid'],
        'communication_channel',
    ],
    'missing content' => [
        ['communication_detail' => null],
        'communication_detail',
    ],
    'blank content' => [
        ['communication_detail' => '   '],
        'communication_detail',
    ],
    'invalid content' => [
        ['communication_detail' => ['invalid']],
        'communication_detail',
    ],
    'invalid status' => [
        ['status_to' => 'invalid'],
        'status_to',
    ],
    'invalid effective date' => [
        ['occurred_at' => 'invalid'],
        'occurred_at',
    ],
    'invalid next action date' => [
        ['next_action_at' => 'invalid'],
        'next_action_at',
    ],
    'invalid next step' => [
        ['next_step' => ['invalid']],
        'next_step',
    ],
    'invalid contact' => [
        ['contact_id' => 'invalid'],
        'contact_id',
    ],
]);

test('it rejects invalid communication data without changing the application', function (
    array $overrides,
    string $field,
) {
    $application = createCommunicationApplication();
    $eventCount = $application->events()->count('*');

    try {
        app(ApplicationCommunicationService::class)->register(
            $application,
            communicationData($application, $overrides),
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->next_step)
        ->toBe('Original next step')
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
})->with('invalid communication data');

test('it rejects a contact that is not attached to the application', function () {
    $application = createCommunicationApplication();
    $eventCount = $application->events()->count('*');

    try {
        app(ApplicationCommunicationService::class)->register(
            $application,
            communicationData($application, [
                'contact_id' => 999999,
            ]),
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'contact_id' => [
                __('contacts.validation.not_attached_to_application'),
            ],
        ]);
    }

    expect($application->events()->count('*'))
        ->toBe($eventCount);
});

test('it registers a communication without assigning a contact automatically', function () {
    $application = createCommunicationApplication();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application),
    );

    expect($event->refresh()->contact_id)->toBeNull();
});

dataset('stale communication follow up changes', [
    'status changed' => [
        ['status' => ApplicationStatus::Responded],
    ],
    'next step changed' => [
        ['next_step' => 'Newer next step'],
    ],
    'next action date changed' => [
        ['next_action_at' => '2026-08-28'],
    ],
]);

test('it rejects stale follow up data without overwriting newer changes', function (
    array $changes,
) {
    $application = createCommunicationApplication();
    $service = app(ApplicationCommunicationService::class);

    $data = communicationData($application, [
        'next_step' => 'Stale next step',
        'next_action_at' => '2026-08-30',
    ]);

    $application->forceFill($changes)->save();

    $expectedSnapshot = $service->followUpSnapshot(
        $application->refresh(),
    );

    $eventCount = $application->events()->count('*');

    try {
        $service->register($application, $data);

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'next_step' => [
                __('job-applications.validation.stale_follow_up'),
            ],
        ]);
    }

    expect($service->followUpSnapshot($application->refresh()))
        ->toBe($expectedSnapshot)
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
})->with('stale communication follow up changes');

test('it rejects current communication updates without a follow up snapshot', function () {
    $application = createCommunicationApplication();

    expect(fn () => app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'follow_up_snapshot' => null,
        ]),
    ))->toThrow(ValidationException::class);
});

test('it preserves the current application when registering a historical communication', function () {
    $application = createCommunicationApplication(
        ApplicationStatus::Pending,
    );

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    Carbon::setTestNow('2026-08-05 10:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Interview scheduled',
        'status_to' => ApplicationStatus::Interview,
    ]);

    $application->forceFill([
        'next_step' => 'Prepare interview',
        'next_action_at' => '2026-08-22',
    ])->save();

    $service = app(ApplicationCommunicationService::class);

    expect($service->isHistorical(
        $application,
        Carbon::parse('2026-08-03 12:00:00'),
    ))->toBeTrue();

    $event = $service->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-08-03 12:00:00',
            'next_step' => 'Historical next step',
            'next_action_at' => '2026-08-10',
            'follow_up_snapshot' => 'stale-snapshot',
        ]),
    );

    $application->refresh();
    $event->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull()
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->next_step)
        ->toBe('Prepare interview')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-22');
});

test('it does not invent an unknown historical source status', function () {
    $application = createCommunicationApplication();

    Carbon::setTestNow('2026-08-05 10:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Recent activity',
    ]);

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-08-02 10:00:00',
        ]),
    );

    expect($event->refresh()->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull();
});

test('it rejects an explicit status change on a historical communication', function () {
    $application = createCommunicationApplication();

    Carbon::setTestNow('2026-08-05 10:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Recent activity',
    ]);

    $eventCount = $application->events()->count('*');

    try {
        app(ApplicationCommunicationService::class)->register(
            $application,
            communicationData($application, [
                'occurred_at' => '2026-08-02 10:00:00',
                'status_to' => ApplicationStatus::Responded->value,
            ]),
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'status_to' => [
                __('job-applications.validation.communication_status_change_not_allowed'),
            ],
        ]);
    }

    expect($application->refresh()->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
});

test('it records communications on terminal applications without restoring follow up', function (
    ApplicationStatus $status,
) {
    $application = createCommunicationApplication($status);

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'next_step' => 'Unauthorized next step',
            'next_action_at' => '2026-08-30',
        ]),
    );

    $application->refresh();

    expect($application->status)
        ->toBe($status)
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull()
        ->and($event->status_from)
        ->toBe($status)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull();
})->with([
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it rejects explicit transitions from terminal applications', function (
    ApplicationStatus $status,
) {
    $application = createCommunicationApplication($status);

    expect(fn () => app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'status_to' => ApplicationStatus::Responded->value,
        ]),
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->status)->toBe($status);
})->with([
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it updates the follow up of a paused application without reopening it', function () {
    $application = createCommunicationApplication(
        ApplicationStatus::Paused,
    );

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'next_step' => 'Review paused application',
            'next_action_at' => '2026-08-30',
        ]),
    );

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::Paused)
        ->and($application->next_step)
        ->toBe('Review paused application')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-30')
        ->and($event->status_to)
        ->toBeNull();
});

test('it rejects reopening a paused application through a communication', function () {
    $application = createCommunicationApplication(
        ApplicationStatus::Paused,
    );

    expect(fn () => app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'status_to' => ApplicationStatus::Responded->value,
        ]),
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->status)
        ->toBe(ApplicationStatus::Paused);
});

test('it permits follow up updates when an interview is scheduled in the future', function () {
    $application = createCommunicationApplication(
        ApplicationStatus::Interview,
    );

    $application->interviews()->create([
        'interview_type' => InterviewType::Technical,
        'result' => InterviewResult::Pending,
        'interview_at' => '2026-08-15 10:00:00',
    ]);

    $application->refresh();

    $service = app(ApplicationCommunicationService::class);

    expect($service->isHistorical($application, now()))
        ->toBeFalse()
        ->and($service->canUpdateFollowUp($application, now()))
        ->toBeTrue();

    $service->register(
        $application,
        communicationData($application, [
            'next_step' => 'Review interview instructions',
            'next_action_at' => '2026-08-14',
        ]),
    );

    expect($application->refresh()->next_step)
        ->toBe('Review interview instructions')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-14');
});

test('it rolls back application changes when event persistence fails', function () {
    $application = createCommunicationApplication();
    $service = app(ApplicationCommunicationService::class);

    $originalSnapshot = $service->followUpSnapshot($application);
    $eventCount = $application->events()->count('*');

    $connection = $application->getConnection();

    $connection->unprepared(
        "CREATE TEMP TRIGGER fail_communication_event_insert
        BEFORE INSERT ON job_application_events
        BEGIN
            SELECT RAISE(ABORT, 'Forced communication event failure');
        END"
    );

    try {
        expect(fn () => $service->register(
            $application,
            communicationData($application, [
                'status_to' => ApplicationStatus::Responded->value,
                'next_step' => 'Updated next step',
                'next_action_at' => '2026-08-30',
            ]),
        ))->toThrow(QueryException::class);

        expect($service->followUpSnapshot($application->refresh()))
            ->toBe($originalSnapshot)
            ->and($application->events()->count('*'))
            ->toBe($eventCount);
    } finally {
        $connection->unprepared(
            'DROP TRIGGER IF EXISTS fail_communication_event_insert'
        );
    }
});

function createCommunicationApplicationWithInterviewFollowUp(): JobApplication
{
    $application = createCommunicationApplication(
        ApplicationStatus::Interview,
    );

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Technical,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'received_at' => now(),
        'interview_at' => '2026-08-15 10:00:00',
    ]);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-08-15',
    );

    return $application->refresh();
}

test('it preserves interview follow up ownership when registering a communication without follow up changes', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $originalSnapshot = $service->followUpSnapshot($application);
    $interviewId = $application->follow_up_interview_id;
    $eventCount = $application->events()->count('*');

    $service->register(
        $application,
        communicationData($application),
    );

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe($interviewId)
        ->and($service->followUpSnapshot($application))
        ->toBe($originalSnapshot)
        ->and($application->events()->count('*'))
        ->toBe($eventCount + 1);
});

test('it preserves interview follow up ownership when submitted follow up values remain unchanged', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $originalSnapshot = $service->followUpSnapshot($application);
    $interviewId = $application->follow_up_interview_id;

    $service->register(
        $application,
        communicationData($application, [
            'next_step' => $application->next_step,
            'next_action_at' => $application->next_action_at?->toDateString(),
        ]),
    );

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe($interviewId)
        ->and($service->followUpSnapshot($application))
        ->toBe($originalSnapshot);
});

test('it clears interview follow up ownership when communication follow up values change', function (
    array $changes,
) {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $eventCount = $application->events()->count('*');

    $service->register(
        $application,
        communicationData($application, $changes),
    );

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->events()->count('*'))
        ->toBe($eventCount + 1);

    if (array_key_exists('status_to', $changes)) {
        expect($application->status)
            ->toBe(ApplicationStatus::from($changes['status_to']));
    }

    if (array_key_exists('next_step', $changes)) {
        expect($application->next_step)
            ->toBe($changes['next_step']);
    }

    if (array_key_exists('next_action_at', $changes)) {
        expect($application->next_action_at?->toDateString())
            ->toBe($changes['next_action_at']);
    }
})->with([
    'status changed' => [[
        'status_to' => ApplicationStatus::WaitingFeedback->value,
    ]],
    'next step changed' => [[
        'next_step' => 'Contact recruiter',
    ]],
    'next action date changed' => [[
        'next_action_at' => '2026-08-25',
    ]],
    'next step cleared' => [[
        'next_step' => null,
    ]],
    'next action date cleared' => [[
        'next_action_at' => null,
    ]],
    'all follow up values changed' => [[
        'status_to' => ApplicationStatus::TechnicalTest->value,
        'next_step' => 'Complete technical assessment',
        'next_action_at' => '2026-08-28',
    ]],
]);

test('it preserves interview follow up ownership when registering a historical communication', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    Carbon::setTestNow('2026-08-05 10:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Recent independent activity',
    ]);

    $application->refresh();

    $originalSnapshot = $service->followUpSnapshot($application);
    $interviewId = $application->follow_up_interview_id;

    expect($service->isHistorical(
        $application,
        Carbon::parse('2026-08-03 10:00:00'),
    ))->toBeTrue();

    $event = $service->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-08-03 10:00:00',
            'next_step' => 'Historical next step',
            'next_action_at' => '2026-08-10',
        ]),
    );

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe($interviewId)
        ->and($service->followUpSnapshot($application))
        ->toBe($originalSnapshot)
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull();
});

test('it detects stale communication data when interview follow up ownership changes independently', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $data = communicationData($application, [
        'next_step' => 'Stale communication follow up',
        'next_action_at' => '2026-08-25',
    ]);

    $originalStatus = $application->status;
    $originalNextStep = $application->next_step;
    $originalNextActionAt = $application->next_action_at?->toDateString();

    $application->clearInterviewFollowUp();
    $application->save();
    $application->refresh();

    expect($application->status)
        ->toBe($originalStatus)
        ->and($application->next_step)
        ->toBe($originalNextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($originalNextActionAt)
        ->and($application->follow_up_interview_id)
        ->toBeNull();

    $expectedSnapshot = $service->followUpSnapshot($application);
    $eventCount = $application->events()->count('*');

    try {
        $service->register($application, $data);

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'next_step' => [
                __('job-applications.validation.stale_follow_up'),
            ],
        ]);
    }

    expect($service->followUpSnapshot($application->refresh()))
        ->toBe($expectedSnapshot)
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
});

test('it detects stale communication data when interview follow up ownership is transferred', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $data = communicationData($application, [
        'next_step' => 'Stale communication follow up',
        'next_action_at' => '2026-08-25',
    ]);

    $secondInterview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'received_at' => now(),
        'interview_at' => '2026-08-15 10:00:00',
    ]);

    $application->saveInterviewFollowUp(
        $secondInterview,
        $application->status,
        $application->next_step,
        $application->next_action_at?->toDateString(),
    );

    $application->refresh();

    $expectedSnapshot = $service->followUpSnapshot($application);
    $eventCount = $application->events()->count('*');

    expect(fn () => $service->register(
        $application,
        $data,
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->follow_up_interview_id)
        ->toBe($secondInterview->getKey())
        ->and($service->followUpSnapshot($application))
        ->toBe($expectedSnapshot)
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
});

test('it preserves interview follow up ownership when communication event persistence fails', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $originalSnapshot = $service->followUpSnapshot($application);
    $interviewId = $application->follow_up_interview_id;
    $eventCount = $application->events()->count('*');

    $connection = $application->getConnection();

    $connection->unprepared(
        "CREATE TEMP TRIGGER fail_interview_follow_up_communication_insert
        BEFORE INSERT ON job_application_events
        BEGIN
            SELECT RAISE(ABORT, 'Forced communication event failure');
        END"
    );

    try {
        expect(fn () => $service->register(
            $application,
            communicationData($application, [
                'status_to' => ApplicationStatus::WaitingFeedback->value,
                'next_step' => 'Updated communication follow up',
                'next_action_at' => '2026-08-25',
            ]),
        ))->toThrow(QueryException::class);

        $application->refresh();

        expect($application->follow_up_interview_id)
            ->toBe($interviewId)
            ->and($service->followUpSnapshot($application))
            ->toBe($originalSnapshot)
            ->and($application->events()->count('*'))
            ->toBe($eventCount);
    } finally {
        $connection->unprepared(
            'DROP TRIGGER IF EXISTS fail_interview_follow_up_communication_insert'
        );
    }
});

test('it registers communications before application creation without changing the current application', function (
    JobApplicationEventType $type,
) {
    $application = createCommunicationApplication(
        ApplicationStatus::Responded,
    );

    $service = app(ApplicationCommunicationService::class);
    $occurredAt = Carbon::parse('2026-07-31 10:00:00');
    $originalAttributes = $application->refresh()->getAttributes();

    expect($service->isHistorical($application, $occurredAt))
        ->toBeTrue()
        ->and($service->canUpdateFollowUp($application, $occurredAt))
        ->toBeFalse();

    $event = $service->register(
        $application,
        communicationData($application, [
            'communication_type' => $type->value,
            'occurred_at' => $occurredAt->toDateTimeString(),
            'next_step' => 'Historical next step',
            'next_action_at' => '2026-08-10',
            'follow_up_snapshot' => null,
        ]),
    );

    expect($event->refresh()->type)
        ->toBe($type)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with('unified communication types');

test('it resolves a known historical source status for communications before application creation', function () {
    $application = createCommunicationApplication(
        ApplicationStatus::Responded,
    );

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-07-30 10:00:00',
        'title' => 'Historical application status',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $event = app(ApplicationCommunicationService::class)->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-07-31 10:00:00',
        ]),
    );

    expect($event->refresh()->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it rejects explicit status changes for communications before application creation', function () {
    $application = createCommunicationApplication();

    $originalAttributes = $application->refresh()->getAttributes();
    $eventCount = $application->events()->count('*');

    try {
        app(ApplicationCommunicationService::class)->register(
            $application,
            communicationData($application, [
                'occurred_at' => '2026-07-31 10:00:00',
                'status_to' => ApplicationStatus::Responded->value,
            ]),
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'status_to' => [
                __('job-applications.validation.communication_status_change_not_allowed'),
            ],
        ]);
    }

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe($eventCount);
});

test('it preserves interview follow up ownership for communications before application creation', function () {
    $application = createCommunicationApplicationWithInterviewFollowUp();
    $service = app(ApplicationCommunicationService::class);

    $originalAttributes = $application->getAttributes();
    $interviewId = $application->follow_up_interview_id;

    expect($interviewId)->not->toBeNull();

    $event = $service->register(
        $application,
        communicationData($application, [
            'occurred_at' => '2026-07-31 10:00:00',
            'next_step' => 'Historical next step',
            'next_action_at' => '2026-08-10',
            'follow_up_snapshot' => null,
        ]),
    );

    expect($event->refresh()->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_interview_id)
        ->toBe($interviewId);
});

test('it preserves technical assessment follow up ownership when registering a communication before application creation', function (
    JobApplicationEventType $type,
) {
    $application = createCommunicationApplication(
        ApplicationStatus::TechnicalTest,
    );

    $assessment = $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => now(),
        'deadline_at' => '2026-08-15 23:59:00',
    ]);

    $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::TechnicalTest->nextStep(),
        '2026-08-15',
    );

    $application->refresh();

    $service = app(ApplicationCommunicationService::class);

    $originalAttributes = $application->getAttributes();
    $originalAssessmentAttributes = $assessment->refresh()->getAttributes();
    $originalSnapshot = $service->followUpSnapshot($application);
    $eventCount = $application->events()->count('*');

    $event = $service->register(
        $application,
        communicationData($application, [
            'communication_type' => $type->value,
            'occurred_at' => '2026-07-31 10:00:00',
            'next_step' => 'Historical communication follow up',
            'next_action_at' => '2026-08-10',
        ]),
    );

    expect($event->refresh()->type)
        ->toBe($type)
        ->and($event->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBeNull()
        ->and($event->next_action_at)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($assessment->refresh()->getAttributes())
        ->toBe($originalAssessmentAttributes)
        ->and($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->hasAutomaticFollowUp())
        ->toBeTrue()
        ->and($service->followUpSnapshot($application))
        ->toBe($originalSnapshot)
        ->and($application->events()->count('*'))
        ->toBe($eventCount + 1);
})->with('unified communication types');
