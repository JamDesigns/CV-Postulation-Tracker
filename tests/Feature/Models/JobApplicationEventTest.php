<?php

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Contact;
use App\Models\CvVersion;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Services\InterviewLifecycleService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-01 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('it synchronizes the application when an event is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Interview scheduled',
        'status_to' => ApplicationStatus::Interview,
        'next_action_at' => '2026-08-20',
    ]);

    $jobApplication->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Pending)
        ->and($jobApplication->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($jobApplication->next_action_at->toDateString())
        ->toBe('2026-08-20');
});

test('it preserves the status and next step when the event has no destination status', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Sent,
        'next_step' => 'Custom next step',
        'next_action_at' => '2026-08-20',
    ]);

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Manual note',
        'next_action_at' => '2026-08-25',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($jobApplication->next_step)
        ->toBe('Custom next step')
        ->and($jobApplication->next_action_at->toDateString())
        ->toBe('2026-08-25');
});

test('it clears the next step and date for a final status', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Interview,
        'next_step' => 'Prepare interview',
        'next_action_at' => '2026-08-20',
    ]);

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::Rejected,
        'occurred_at' => now(),
        'title' => 'Application rejected',
        'status_to' => ApplicationStatus::Rejected,
        'next_action_at' => '2026-08-25',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Rejected)
        ->and($jobApplication->next_step)
        ->toBeNull()
        ->and($jobApplication->next_action_at)
        ->toBeNull();
});

test('it does not synchronize the application when an historical event is edited', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-20',
    ]);

    $jobApplication->forceFill([
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => 'Complete technical test',
        'next_action_at' => '2026-08-22',
    ])->save();

    $event->forceFill([
        'status_to' => ApplicationStatus::Hired,
        'next_action_at' => null,
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($jobApplication->next_step)
        ->toBe('Complete technical test')
        ->and($jobApplication->next_action_at->toDateString())
        ->toBe('2026-08-22');
});

test('it sets the application sent date when an event changes the status to sent', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Sent Event',
        'language' => 'spanish',
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-15 10:30:00',
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($jobApplication->sent_at?->toDateString())
        ->toBe('2026-08-15');
});

test('it preserves the existing application sent date when another event changes the status to sent', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Existing Sent Date',
        'language' => 'spanish',
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
        'sent_at' => '2026-08-10',
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-15 10:30:00',
        'title' => 'Application sent again',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->sent_at?->toDateString())
        ->toBe('2026-08-10');
});

test('it does not synchronize the application when an older historical event is created', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-22',
    ]);

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-10 10:00:00',
        'title' => 'Historical interview',
        'status_to' => ApplicationStatus::Interview,
        'next_action_at' => '2026-08-12',
    ]);

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($jobApplication->next_step)
        ->toBe(ApplicationStatus::Responded->nextStep())
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-08-22');
});

test('it derives the previous status chronologically for an historical event', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Status Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-10 10:00:00',
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
    ]);

    $historicalEvent = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Historical interview',
        'status_to' => ApplicationStatus::Interview,
    ]);

    expect($historicalEvent->status_from)
        ->toBe(ApplicationStatus::Sent);
});

test('it preserves an explicit previous status for an historical event', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Explicit Status Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
    ]);

    $historicalEvent = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-10 10:00:00',
        'title' => 'Historical note',
        'status_from' => ApplicationStatus::Sent,
    ]);

    expect($historicalEvent->status_from)
        ->toBe(ApplicationStatus::Sent);
});

test('it does not synchronize the application when a newer interview exists', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Event With Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-05 10:00:00',
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    app(InterviewLifecycleService::class)->register($jobApplication, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'received_at' => '2026-08-12 10:00:00',
        'interview_at' => '2026-08-20 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $historicalEvent = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-10 10:00:00',
        'title' => 'Historical response',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-12',
    ]);

    $jobApplication->refresh();

    expect($historicalEvent->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($jobApplication->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-08-20');
});

test('it derives the previous status from an earlier interview when creating an historical event', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Event After Interview Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-05 10:00:00',
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    app(InterviewLifecycleService::class)->register($jobApplication, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'received_at' => '2026-08-09 10:00:00',
        'interview_at' => '2026-08-10 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $jobApplication->events()->create([
        'type' => JobApplicationEventType::TechnicalTest,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Technical test assigned',
        'status_to' => ApplicationStatus::TechnicalTest,
        'next_action_at' => '2026-08-25',
    ]);

    $historicalEvent = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Historical note',
    ]);

    $jobApplication->refresh();

    expect($historicalEvent->status_from)
        ->toBe(ApplicationStatus::Interview)
        ->and($jobApplication->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($jobApplication->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it allows an event to reference a contact attached to its application', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Contact Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $contact = Contact::query()->create([
        'name' => 'Attached Contact',
    ]);

    $jobApplication->contacts()->attach($contact->id);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Contact event',
        'contact_id' => $contact->id,
    ]);

    expect($event->contact_id)
        ->toBe($contact->id)
        ->and($event->contact?->is($contact))
        ->toBeTrue();
});

test('it rejects a contact that is not attached to the event application', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Invalid Contact Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $contact = Contact::query()->create([
        'name' => 'Unattached Contact',
    ]);

    expect(fn () => $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Invalid contact event',
        'contact_id' => $contact->id,
    ]))->toThrow(ValidationException::class);
});

test('it rejects changing an event contact to one not attached to its application', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Changed Contact Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $attachedContact = Contact::query()->create([
        'name' => 'Attached Contact',
    ]);

    $unattachedContact = Contact::query()->create([
        'name' => 'Unattached Contact',
    ]);

    $jobApplication->contacts()->attach($attachedContact->id);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Original contact event',
        'contact_id' => $attachedContact->id,
    ]);

    $event->contact_id = $unattachedContact->id;

    expect(fn () => $event->save())
        ->toThrow(ValidationException::class);
});

test('it allows an historical event to be edited after its contact is detached', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Historical Contact Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $contact = Contact::query()->create([
        'name' => 'Historical Contact',
    ]);

    $jobApplication->contacts()->attach($contact->id);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Original historical event',
        'contact_id' => $contact->id,
    ]);

    $jobApplication->contacts()->detach($contact->id);

    $event->title = 'Updated historical event';
    $event->save();

    $event->refresh();

    expect($event->title)
        ->toBe('Updated historical event')
        ->and($event->contact_id)
        ->toBe($contact->id);
});

test('it preserves an event and clears its contact when the contact is deleted', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Deleted Contact Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $contact = Contact::query()->create([
        'name' => 'Deleted Contact',
    ]);

    $jobApplication->contacts()->attach($contact->id);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Event with deleted contact',
        'contact_id' => $contact->id,
    ]);

    $eventId = $event->id;

    $contact->delete();

    $event = $jobApplication->events()->findOrFail($eventId);

    expect($event->exists)
        ->toBeTrue()
        ->and($event->contact_id)
        ->toBeNull();
});

test('it casts the communication channel to its enum', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Communication Channel Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => now(),
        'title' => 'Communication received',
        'body' => 'Message received through LinkedIn.',
    ]);

    $event->refresh();

    expect($event->communication_channel)
        ->toBe(CommunicationChannel::Linkedin)
        ->and($event->getRawOriginal('communication_channel'))
        ->toBe(CommunicationChannel::Linkedin->value);
});

test('it casts the interview completed event type to its enum', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Interview Completed Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Interview,
    ]);

    $event = $jobApplication->events()->create([
        'type' => JobApplicationEventType::InterviewCompleted,
        'occurred_at' => now(),
        'title' => 'Interview completed',
    ]);

    $event->refresh();

    expect($event->type)
        ->toBe(JobApplicationEventType::InterviewCompleted)
        ->and($event->getRawOriginal('type'))
        ->toBe(JobApplicationEventType::InterviewCompleted->value);
});

test('it rejects creating an event with a legacy destination status', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Legacy Event Destination Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    expect(fn () => $application->events()->create([
        'type' => JobApplicationEventType::FollowUpSent,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Invalid legacy destination',
        'status_to' => ApplicationStatus::FollowUpSent,
    ]))->toThrow(ValidationException::class);

    expect($application->events()->count('*'))
        ->toBe(0)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it rejects changing an event destination to a legacy status', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Legacy Event Transition Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
    ]);

    $originalEventAttributes = $event->refresh()->getAttributes();
    $originalApplicationAttributes = $application->refresh()->getAttributes();

    expect(fn () => $event->forceFill([
        'status_to' => ApplicationStatus::FollowUpSent,
    ])->save())->toThrow(ValidationException::class);

    expect($event->refresh()->getAttributes())
        ->toBe($originalEventAttributes)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplicationAttributes);
});

test('it allows editing a historical event without changing its legacy destination', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Legacy Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $event = $application->events()->make([
        'type' => JobApplicationEventType::FollowUpSent,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Historical follow-up',
        'status_from' => ApplicationStatus::Sent,
        'status_to' => ApplicationStatus::FollowUpSent,
    ]);

    $event->saveQuietly();

    $originalApplicationAttributes = $application->refresh()->getAttributes();

    $event->forceFill([
        'body' => 'Updated historical communication details.',
    ])->save();

    $event->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::FollowUpSent)
        ->and($event->body)
        ->toBe('Updated historical communication details.')
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplicationAttributes);
});

test('it allows an event to reference a legacy source status', function () {
    $application = createLegacyApplication([
        'company_id' => companyId('Legacy Event Source Company'),
        'job_title' => 'Full Stack Developer',
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Response received',
        'status_from' => ApplicationStatus::FollowUpSent,
        'status_to' => ApplicationStatus::Responded,
    ]);

    $event->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::FollowUpSent)
        ->and($event->status_to)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->refresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it allows a follow-up event without changing the application status', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Follow Up Event Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::FollowUpSent,
        'occurred_at' => now(),
        'title' => 'Follow-up sent',
        'communication_channel' => CommunicationChannel::Email,
    ]);

    $event->refresh();

    expect($event->type)
        ->toBe(JobApplicationEventType::FollowUpSent)
        ->and($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($event->status_to)
        ->toBeNull()
        ->and($application->refresh()->status)
        ->toBe(ApplicationStatus::Responded);
});

test('it returns a translated validation error for a legacy event destination', function (
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $application = JobApplication::query()->create([
            'company_id' => companyId('Legacy Event Validation Company'),
            'job_title' => 'Full Stack Developer',
            'status' => ApplicationStatus::Sent,
        ]);

        expect(fn () => $application->events()->create([
            'type' => JobApplicationEventType::FollowUpSent,
            'communication_channel' => CommunicationChannel::Email,
            'occurred_at' => now(),
            'title' => 'Invalid legacy destination',
            'status_to' => ApplicationStatus::FollowUpSent,
        ]))->toThrow(
            ValidationException::class,
            __('job-application-events.validation.legacy_status_not_allowed'),
        );
    } finally {
        app()->setLocale($originalLocale);
    }
})->with(require __DIR__.'/../../../config/locales.php');

test('it does not synchronize the application when a newer assessment reception exists', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Event Before Assessment Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'received_at' => '2026-08-20 10:00:00',
        'deadline_at' => '2026-08-25 23:59:00',
    ]);

    // Reproduce the application state already persisted by the legacy workflow.
    $application->forceFill([
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => ApplicationStatus::TechnicalTest->nextStep(),
        'next_action_at' => '2026-08-25',
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Historical response',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-18',
    ]);

    $application->refresh();

    expect($application->getAttributes())->toBe($originalAttributes);

    expect($event->status_from)
        ->toBeNull()
        ->and($application->status)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it protects the application from events preceding assessment completion', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Event Before Assessment Completion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-10 10:00:00',
        'finished_at' => '2026-08-20 17:00:00',
    ]);

    // Reproduce the application state already persisted by the legacy workflow.
    $application->forceFill([
        'status' => ApplicationStatus::WaitingFeedback,
        'next_step' => ApplicationStatus::WaitingFeedback->nextStep(),
        'next_action_at' => null,
    ])->save();

    $originalAttributes = $application->refresh()->getAttributes();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Historical assessment note',
        'status_to' => ApplicationStatus::TechnicalTest,
        'next_action_at' => '2026-08-18',
    ]);

    $application->refresh();

    expect($application->getAttributes())->toBe($originalAttributes);

    expect($event->status_from)
        ->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::WaitingFeedback->nextStep())
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it derives the historical previous status from assessment completion', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Assessment Completion Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Finished,
        'received_at' => '2026-08-05 10:00:00',
        'finished_at' => '2026-08-10 17:00:00',
    ]);

    $application->events()->create([
        'type' => JobApplicationEventType::Hired,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Application hired',
        'status_to' => ApplicationStatus::Hired,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Historical note after assessment completion',
    ]);

    $application->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->status)
        ->toBe(ApplicationStatus::Hired)
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it synchronizes an event when cancelled activities have no newer effective interview activity', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Event With Cancelled Activities Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $application->interviews()->create([
        'interview_at' => '2026-08-20 10:00:00',
        'interview_type' => InterviewType::Hr,
        'status' => InterviewStatus::Cancelled,
        'received_at' => '2026-08-10 10:00:00',
        'cancelled_at' => '2026-08-12 10:00:00',
    ]);

    $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Cancelled,
        'received_at' => '2026-08-21 10:00:00',
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::Paused,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Application paused',
        'status_to' => ApplicationStatus::Paused,
        'next_action_at' => '2026-08-25',
    ]);

    $application->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->status)
        ->toBe(ApplicationStatus::Paused)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Paused->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it uses the current application status for a non historical event', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Current Event Status Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-05 10:00:00',
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $application->forceFill([
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review recruiter response',
        'next_action_at' => '2026-08-25',
    ])->save();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Current application note',
    ]);

    $application->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->next_step)
        ->toBe('Review recruiter response')
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it preserves the next action when a historical event has no destination status', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Event Next Action Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    Carbon::setTestNow('2026-08-31 09:00:00');

    $application->events()->create([
        'type' => JobApplicationEventType::ApplicationSent,
        'occurred_at' => '2026-08-05 10:00:00',
        'title' => 'Application sent',
        'status_to' => ApplicationStatus::Sent,
    ]);

    $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-20 10:00:00',
        'title' => 'Recruiter response',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-25',
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::FollowUpSent,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => '2026-08-15 10:00:00',
        'title' => 'Historical follow up',
        'next_action_at' => '2026-08-18',
    ]);

    $application->refresh();

    expect($event->status_from)
        ->toBe(ApplicationStatus::Sent)
        ->and($event->status_to)
        ->toBeNull()
        ->and($application->status)
        ->toBe(ApplicationStatus::Responded)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Responded->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it links the automatically generated event to its interview', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Linked Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_at' => '2026-08-06 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $event = $application->events()->sole();

    expect($event->type)
        ->toBe(JobApplicationEventType::InterviewScheduled)
        ->and($event->interview_id)
        ->toBe($interview->getKey())
        ->and($event->interview->is($interview))
        ->toBeTrue()
        ->and($interview->events()->sole()->is($event))
        ->toBeTrue()
        ->and($event->job_application_id)
        ->toBe($application->getKey());
});

test('it allows events without an associated interview', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Unlinked Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Independent event',
    ]);

    expect($event->fresh()->interview_id)
        ->toBeNull()
        ->and($event->interview)
        ->toBeNull();
});

test('it allows linking an event to an interview from the same application', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Valid Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_at' => '2026-08-06 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $event = $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Interview preparation note',
    ]);

    expect($event->fresh()->interview_id)
        ->toBe($interview->getKey())
        ->and($interview->events()->count('*'))
        ->toBe(2);
});

test('it rejects linking an event to an interview from another application', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Invalid Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Other Interview Event Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $otherApplication->interviews()->create([
        'interview_at' => '2026-08-06 10:30:00',
        'interview_type' => InterviewType::Hr,
        'result' => InterviewResult::Pending,
    ]);

    expect(fn () => $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Invalid interview association',
    ]))->toThrow(
        ValidationException::class,
        __('job-application-events.validation.interview_not_attached_to_application'),
    );

    expect($application->events()->count('*'))
        ->toBe(0);
});

test('it rejects linking an event to a nonexistent interview', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Missing Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    expect(fn () => $application->events()->create([
        'interview_id' => 999999,
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Nonexistent interview association',
    ]))->toThrow(
        ValidationException::class,
        __('job-application-events.validation.interview_not_attached_to_application'),
    );

    expect($application->events()->count('*'))
        ->toBe(0);
});

test('it revalidates the interview association when editing an event', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Editable Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Other Editable Interview Event Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_at' => '2026-08-06 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $otherInterview = $otherApplication->interviews()->create([
        'interview_at' => '2026-08-07 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $event = $interview->events()->sole();

    expect(fn () => $event->update([
        'interview_id' => $otherInterview->getKey(),
    ]))->toThrow(
        ValidationException::class,
        __('job-application-events.validation.interview_not_attached_to_application'),
    );

    expect($event->fresh()->interview_id)
        ->toBe($interview->getKey());
});

test('it revalidates the interview association when changing the event application', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Original Interview Event Application Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Destination Interview Event Application Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_at' => '2026-08-06 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $event = $interview->events()->sole();

    expect(fn () => $event->update([
        'job_application_id' => $otherApplication->getKey(),
    ]))->toThrow(
        ValidationException::class,
        __('job-application-events.validation.interview_not_attached_to_application'),
    );

    expect($event->fresh()->job_application_id)
        ->toBe($application->getKey())
        ->and($event->fresh()->interview_id)
        ->toBe($interview->getKey());
});

test('it preserves associated events when an interview is deleted', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Deleted Interview Event Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_at' => '2026-08-06 10:30:00',
        'interview_type' => InterviewType::Hr->value,
    ]);

    $event = $interview->events()->sole();

    $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Interview preparation note',
    ]);

    $originalAttributes = $event->getAttributes();

    Interview::destroy($interview->getKey());

    $event->refresh();

    $originalAttributes['interview_id'] = null;

    expect($event->getAttributes())
        ->toBe($originalAttributes)
        ->and($event->interview)
        ->toBeNull()
        ->and($application->interviews()->count('*'))
        ->toBe(0)
        ->and($application->events()->count('*'))
        ->toBe(2)
        ->and($application->events()->whereNull('interview_id')->count('*'))
        ->toBe(2);
});

test('it provides a translated validation message for invalid interview associations', function (string $locale) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $key = 'job-application-events.validation.interview_not_attached_to_application';

        expect(app('translator')->hasForLocale($key, $locale))
            ->toBeTrue();

        $application = JobApplication::query()->create([
            'company_id' => companyId('Translated Interview Event Company'),
            'job_title' => 'Backend Developer',
            'status' => ApplicationStatus::Responded,
        ]);

        expect(fn () => $application->events()->create([
            'interview_id' => 999999,
            'type' => JobApplicationEventType::ManualNote,
            'occurred_at' => now(),
            'title' => 'Invalid interview association',
        ]))->toThrow(
            ValidationException::class,
            __($key),
        );
    } finally {
        app()->setLocale($originalLocale);
    }
})->with(require __DIR__.'/../../../config/locales.php');

test('it rolls back event creation when application synchronization fails', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Event Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
        'next_step' => 'Send follow-up',
        'next_action_at' => '2026-08-20',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    JobApplication::updating(function (JobApplication $record) use ($application): void {
        if ($record->getKey() !== $application->getKey()) {
            return;
        }

        throw new RuntimeException(
            'Simulated application synchronization failure.',
        );
    });

    expect(fn () => $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-25',
    ]))->toThrow(
        RuntimeException::class,
        'Simulated application synchronization failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it rolls back event creation when application persistence is cancelled', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Cancelled Event Transaction Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
        'next_step' => 'Send follow-up',
        'next_action_at' => '2026-08-20',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    JobApplication::updating(
        function (JobApplication $record) use ($application): ?bool {
            if ($record->getKey() === $application->getKey()) {
                return false;
            }

            return null;
        },
    );

    expect(fn () => $application->events()->create([
        'type' => JobApplicationEventType::ResponseReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Response received',
        'status_to' => ApplicationStatus::Responded,
        'next_action_at' => '2026-08-25',
    ]))->toThrow(
        RuntimeException::class,
        'Transactional model persistence was cancelled.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->events()->count('*'))
        ->toBe(0);
});

test('it requires a communication channel when creating a communication event', function (
    JobApplicationEventType $type,
) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Required Communication Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    expect(fn () => $application->events()->create([
        'type' => $type,
        'occurred_at' => now(),
        'title' => 'Communication event',
    ]))->toThrow(
        ValidationException::class,
        __('job-application-events.validation.communication_channel_required'),
    );

    expect($application->events()->count('*'))
        ->toBe(0)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    JobApplicationEventType::CommunicationSent,
    JobApplicationEventType::CommunicationReceived,
    JobApplicationEventType::InquirySent,
    JobApplicationEventType::ResponseReceived,
    JobApplicationEventType::FollowUpSent,
]);

test('it persists every supported communication channel', function (
    CommunicationChannel $channel,
) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Supported Communication Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => $channel,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    expect($event->refresh()->communication_channel)
        ->toBe($channel)
        ->and($event->getRawOriginal('communication_channel'))
        ->toBe($channel->value);
})->with(CommunicationChannel::cases());

test('it allows a technical test event without a communication channel', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Optional Technical Test Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::TechnicalTest,
        'occurred_at' => now(),
        'title' => 'Technical test',
    ]);

    expect($event->refresh()->communication_channel)
        ->toBeNull();
});

test('it allows a technical test event with a communication channel', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Technical Test Communication Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::TechnicalTest,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Technical test',
    ]);

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Email);
});

test('it clears unsupported communication channels when creating events', function (
    JobApplicationEventType $type,
) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Unsupported Communication Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => $type,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Application event',
    ]);

    expect($event->refresh()->communication_channel)
        ->toBeNull()
        ->and($event->getRawOriginal('communication_channel'))
        ->toBeNull();
})->with([
    JobApplicationEventType::ManualNote,
    JobApplicationEventType::StatusChanged,
    JobApplicationEventType::ApplicationSent,
    JobApplicationEventType::InterviewScheduled,
    JobApplicationEventType::InterviewCompleted,
    JobApplicationEventType::InterviewRegistered,
    JobApplicationEventType::InterviewRescheduled,
    JobApplicationEventType::InterviewDeadlineChanged,
    JobApplicationEventType::InterviewResultReceived,
    JobApplicationEventType::InterviewCancelled,
    JobApplicationEventType::Paused,
    JobApplicationEventType::Rejected,
    JobApplicationEventType::Reopened,
    JobApplicationEventType::Hired,
]);

test('it clears the communication channel when changing to an unsupported event type', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Changed Event Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    $event->forceFill([
        'type' => JobApplicationEventType::ManualNote,
    ])->save();

    expect($event->refresh()->type)
        ->toBe(JobApplicationEventType::ManualNote)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it requires a communication channel when changing to a communication event type', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Changed Communication Type Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Manual note',
    ]);

    expect(fn () => $event->forceFill([
        'type' => JobApplicationEventType::CommunicationReceived,
    ])->save())->toThrow(
        ValidationException::class,
        __('job-application-events.validation.communication_channel_required'),
    );

    expect($event->refresh()->type)
        ->toBe(JobApplicationEventType::ManualNote)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it prevents removing a required communication channel', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Removed Communication Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    expect(fn () => $event->forceFill([
        'communication_channel' => null,
    ])->save())->toThrow(
        ValidationException::class,
        __('job-application-events.validation.communication_channel_required'),
    );

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Email);
});

test('it allows updating an existing communication channel', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Updated Communication Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Email,
        'occurred_at' => now(),
        'title' => 'Communication received',
    ]);

    $event->forceFill([
        'communication_channel' => CommunicationChannel::Whatsapp,
    ])->save();

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Whatsapp);
});

test('it preserves historical communication events without a channel when editing their details', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Communication Channel Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->make([
        'type' => JobApplicationEventType::CommunicationReceived,
        'occurred_at' => now(),
        'title' => 'Historical communication',
    ]);

    $event->saveQuietly();

    $event->forceFill([
        'title' => 'Updated historical communication',
        'body' => 'Additional historical details.',
    ])->save();

    expect($event->refresh()->communication_channel)
        ->toBeNull()
        ->and($event->title)
        ->toBe('Updated historical communication')
        ->and($event->body)
        ->toBe('Additional historical details.');
});

test('it allows adding a channel to a historical communication event', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Channel Recovery Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->make([
        'type' => JobApplicationEventType::ResponseReceived,
        'occurred_at' => now(),
        'title' => 'Historical response',
    ]);

    $event->saveQuietly();

    $event->forceFill([
        'communication_channel' => CommunicationChannel::Linkedin,
    ])->save();

    expect($event->refresh()->communication_channel)
        ->toBe(CommunicationChannel::Linkedin);
});

test('it requires a channel when changing the type of a historical communication event', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Communication Type Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $event = $application->events()->make([
        'type' => JobApplicationEventType::CommunicationReceived,
        'occurred_at' => now(),
        'title' => 'Historical communication',
    ]);

    $event->saveQuietly();

    expect(fn () => $event->forceFill([
        'type' => JobApplicationEventType::ResponseReceived,
    ])->save())->toThrow(
        ValidationException::class,
        __('job-application-events.validation.communication_channel_required'),
    );

    expect($event->refresh()->type)
        ->toBe(JobApplicationEventType::CommunicationReceived)
        ->and($event->communication_channel)
        ->toBeNull();
});

test('it provides a translated validation message for a missing communication channel', function (
    string $locale,
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $application = JobApplication::query()->create([
            'company_id' => companyId('Translated Communication Channel Company'),
            'job_title' => 'Backend Developer',
            'status' => ApplicationStatus::Sent,
        ]);

        $message = __('job-application-events.validation.communication_channel_required');

        expect($message)
            ->not->toBe('job-application-events.validation.communication_channel_required');

        expect(fn () => $application->events()->create([
            'type' => JobApplicationEventType::CommunicationReceived,
            'occurred_at' => now(),
            'title' => 'Communication received',
        ]))->toThrow(
            ValidationException::class,
            $message,
        );
    } finally {
        app()->setLocale($originalLocale);
    }
})->with(require __DIR__.'/../../../config/locales.php');

test('it preserves application follow-up when a linked lifecycle event is created', function (JobApplicationEventType $type) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Lifecycle Event Synchronization Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_type' => InterviewType::Hr->value,
        'interview_at' => '2026-08-06 10:30:00',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $event = $application->events()->create([
        'interview_id' => $interview->getKey(),
        'type' => $type,
        'occurred_at' => now(),
        'title' => 'Lifecycle event',
        'status_to' => ApplicationStatus::WaitingFeedback,
        'next_action_at' => '2026-08-25',
    ]);

    expect($event->refresh()->isInterviewLifecycleEvent())
        ->toBeTrue()
        ->and($event->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    JobApplicationEventType::InterviewScheduled,
    JobApplicationEventType::InterviewRegistered,
    JobApplicationEventType::InterviewRescheduled,
    JobApplicationEventType::InterviewDeadlineChanged,
    JobApplicationEventType::InterviewCompleted,
    JobApplicationEventType::InterviewResultReceived,
    JobApplicationEventType::InterviewCancelled,
]);

test('it releases interview follow-up ownership when an independent event changes the next action', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Independent Event Follow Up Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_type' => InterviewType::Hr->value,
        'interview_at' => '2026-08-06 10:30:00',
    ]);

    expect($application->refresh()->follow_up_interview_id)
        ->toBe($interview->getKey());

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => now(),
        'title' => 'Independent follow-up',
        'next_action_at' => '2026-08-25',
    ]);

    expect($application->refresh()->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-08-25');
});

test('it preserves application attributes when creating an event before application creation', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Registration Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review job offer',
        'next_action_at' => '2026-08-05',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => '2026-07-31 10:00:00',
        'title' => 'Initial recruiter contact',
        'body' => 'Initial contact before identifying the job offer.',
    ]);

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe('2026-08-01 09:00:00')
        ->and($event->status_from)
        ->toBeNull()
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it does not synchronize historical transitions before application creation', function (
    ApplicationStatus $destination,
) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Transition Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review job offer',
        'next_action_at' => '2026-08-05',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    $event = $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-07-31 10:00:00',
        'title' => 'Historical transition',
        'status_to' => $destination,
        'next_action_at' => '2026-08-10',
    ]);

    expect($event->refresh()->status_from)
        ->toBeNull()
        ->and($event->status_to)
        ->toBe($destination)
        ->and($event->next_action_at?->toDateString())
        ->toBe('2026-08-10')
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    ApplicationStatus::Sent,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it allows moving an existing event before application creation', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Event Editing Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
        'next_step' => 'Review job offer',
        'next_action_at' => '2026-08-05',
    ]);

    $event = $application->events()->create([
        'type' => JobApplicationEventType::CommunicationReceived,
        'communication_channel' => CommunicationChannel::Linkedin,
        'occurred_at' => now(),
        'title' => 'Initial recruiter contact',
    ]);

    $originalAttributes = $application->refresh()->getAttributes();
    $originalCreatedAt = $event->created_at->toDateTimeString();

    $event->forceFill([
        'occurred_at' => '2026-07-31 10:00:00',
        'body' => 'Corrected communication date.',
    ])->save();

    expect($event->refresh()->occurred_at?->toDateTimeString())
        ->toBe('2026-07-31 10:00:00')
        ->and($event->created_at?->toDateTimeString())
        ->toBe($originalCreatedAt)
        ->and($event->body)
        ->toBe('Corrected communication date.')
        ->and($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it preserves interview follow-up ownership when creating an event before application creation', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Historical Automatic Follow Up Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = app(InterviewLifecycleService::class)->register($application, [
        'scheduling_type' => InterviewSchedulingType::Scheduled->value,
        'interview_modality' => InterviewModality::Phone->value,
        'interview_type' => InterviewType::Hr->value,
        'interview_at' => '2026-08-06 10:30:00',
    ]);

    expect($application->refresh()->follow_up_interview_id)
        ->toBe($interview->getKey());

    $originalAttributes = $application->getAttributes();

    $application->events()->create([
        'type' => JobApplicationEventType::ManualNote,
        'occurred_at' => '2026-07-31 10:00:00',
        'title' => 'Historical follow-up',
        'status_to' => ApplicationStatus::Sent,
        'next_action_at' => '2026-08-25',
    ]);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->follow_up_interview_id)
        ->toBe($interview->getKey());
});
