<?php

use App\Enums\ApplicationStatus;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\JobApplications\RelationManagers\ContactsRelationManager;
use App\Models\Contact;
use App\Models\JobApplication;
use App\Models\JobApplicationContact;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\withoutExceptionHandling;

beforeEach(function (): void {
    Livewire::actingAs(User::factory()->create());
});

function createTransactionalContactRelationScenario(): array
{
    $application = JobApplication::query()->create([
        'company_id' => companyId('Transactional Contact Relation Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Pending,
    ]);

    $primaryContact = Contact::query()->create([
        'name' => 'Original Primary Contact',
    ]);

    $application->contacts()->attach(
        $primaryContact->getKey(),
        ['is_primary' => true],
    );

    return [
        'application' => $application->refresh(),
        'primaryContact' => $primaryContact,
    ];
}

function transactionalContactRelationSnapshot(
    JobApplication $application,
): array {
    return JobApplicationContact::query()
        ->where('job_application_id', $application->getKey())
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();
}

test('it rolls back contact creation when attaching the new contact fails', function () {
    $scenario = createTransactionalContactRelationScenario();

    $application = $scenario['application'];

    $originalApplication = $application->getAttributes();

    $originalContacts = Contact::query()
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

    $originalRelationships = transactionalContactRelationSnapshot(
        $application,
    );

    $attachmentAttempts = 0;

    JobApplicationContact::created(
        function (JobApplicationContact $record) use (
            $application,
            &$attachmentAttempts,
        ): void {
            if ($record->job_application_id !== $application->getKey()) {
                return;
            }

            $attachmentAttempts++;

            expect(
                Contact::query()
                    ->whereKey($record->contact_id)
                    ->exists(),
            )->toBeTrue();

            throw new RuntimeException(
                'Simulated new contact attachment failure.',
            );
        },
    );

    withoutExceptionHandling();

    expect(fn () => Livewire::test(
        ContactsRelationManager::class,
        [
            'ownerRecord' => $application,
            'pageClass' => EditJobApplication::class,
        ],
    )->callAction(
        TestAction::make('create')->table(),
        data: [
            'name' => 'New Primary Contact',
            'email' => 'new-primary@example.com',
            'is_primary' => true,
            'context' => 'Contact created during the transaction.',
        ],
    ))->toThrow(
        RuntimeException::class,
        'Simulated new contact attachment failure.',
    );

    expect($attachmentAttempts)
        ->toBe(1)
        ->and(
            Contact::query()
                ->orderBy('id', 'asc')
                ->get()
                ->toArray(),
        )
        ->toBe($originalContacts)
        ->and(transactionalContactRelationSnapshot($application))
        ->toBe($originalRelationships)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplication);
});

test('it creates and attaches a new primary contact successfully', function () {
    $scenario = createTransactionalContactRelationScenario();

    $application = $scenario['application'];
    $primaryContact = $scenario['primaryContact'];

    $originalApplication = $application->getAttributes();

    Livewire::test(
        ContactsRelationManager::class,
        [
            'ownerRecord' => $application,
            'pageClass' => EditJobApplication::class,
        ],
    )->callAction(
        TestAction::make('create')->table(),
        data: [
            'name' => 'New Primary Contact',
            'email' => 'new-primary@example.com',
            'is_primary' => true,
            'context' => 'New contact relationship.',
        ],
    )->assertHasNoFormErrors();

    $newContact = Contact::query()
        ->where('email', 'new-primary@example.com')
        ->sole();

    $originalRelationship = JobApplicationContact::query()
        ->where('job_application_id', $application->getKey())
        ->where('contact_id', $primaryContact->getKey())
        ->sole();

    $newRelationship = JobApplicationContact::query()
        ->where('job_application_id', $application->getKey())
        ->where('contact_id', $newContact->getKey())
        ->sole();

    expect($originalRelationship->is_primary)
        ->toBeFalse()
        ->and($newRelationship->is_primary)
        ->toBeTrue()
        ->and($newRelationship->previous_primary_contact_id)
        ->toBe($primaryContact->getKey())
        ->and($newRelationship->context)
        ->toBe('New contact relationship.')
        ->and($application->contacts()->count('*'))
        ->toBe(2)
        ->and(Contact::query()->count('*'))
        ->toBe(2)
        ->and($application->refresh()->getAttributes())
        ->toBe($originalApplication);
});

test('it preserves the original relationships when attaching an existing contact fails', function () {
    $scenario = createTransactionalContactRelationScenario();

    $application = $scenario['application'];

    $existingContact = Contact::query()->create([
        'name' => 'Existing Secondary Contact',
    ]);

    $originalContact = $existingContact
        ->refresh()
        ->getAttributes();

    $originalRelationships = transactionalContactRelationSnapshot(
        $application,
    );

    JobApplicationContact::created(
        function (JobApplicationContact $record) use (
            $application,
            $existingContact,
        ): void {
            if (
                $record->job_application_id === $application->getKey()
                && $record->contact_id === $existingContact->getKey()
            ) {
                throw new RuntimeException(
                    'Simulated existing contact attachment failure.',
                );
            }
        },
    );

    withoutExceptionHandling();

    expect(fn () => Livewire::test(
        ContactsRelationManager::class,
        [
            'ownerRecord' => $application,
            'pageClass' => EditJobApplication::class,
        ],
    )->callAction(
        TestAction::make('attach')->table(),
        data: [
            'recordId' => $existingContact->getKey(),
            'is_primary' => true,
            'context' => 'Existing contact relationship.',
        ],
    ))->toThrow(
        RuntimeException::class,
        'Simulated existing contact attachment failure.',
    );

    expect(transactionalContactRelationSnapshot($application))
        ->toBe($originalRelationships)
        ->and($existingContact->refresh()->getAttributes())
        ->toBe($originalContact)
        ->and(Contact::query()->count('*'))
        ->toBe(2);
});

test('it rolls back relationship editing when primary contact promotion fails', function () {
    $scenario = createTransactionalContactRelationScenario();

    $application = $scenario['application'];

    $secondaryContact = Contact::query()->create([
        'name' => 'Secondary Contact',
    ]);

    $application->contacts()->attach(
        $secondaryContact->getKey(),
        [
            'is_primary' => false,
            'context' => 'Original relationship context.',
        ],
    );

    $originalRelationships = transactionalContactRelationSnapshot(
        $application,
    );

    JobApplicationContact::updated(
        function (JobApplicationContact $record) use (
            $application,
            $secondaryContact,
        ): void {
            if (
                $record->job_application_id === $application->getKey()
                && $record->contact_id === $secondaryContact->getKey()
            ) {
                throw new RuntimeException(
                    'Simulated relationship editing failure.',
                );
            }
        },
    );

    withoutExceptionHandling();

    expect(fn () => Livewire::test(
        ContactsRelationManager::class,
        [
            'ownerRecord' => $application,
            'pageClass' => EditJobApplication::class,
        ],
    )->callAction(
        TestAction::make('editRelationship')->table(
            $secondaryContact,
        ),
        data: [
            'is_primary' => true,
            'context' => 'Updated relationship context.',
        ],
    ))->toThrow(
        RuntimeException::class,
        'Simulated relationship editing failure.',
    );

    expect(transactionalContactRelationSnapshot($application))
        ->toBe($originalRelationships);
});

test('it rolls back detachment when restoring the previous primary fails', function () {
    $scenario = createTransactionalContactRelationScenario();

    $application = $scenario['application'];
    $primaryContact = $scenario['primaryContact'];

    $newPrimaryContact = Contact::query()->create([
        'name' => 'Current Primary Contact',
    ]);

    $application->contacts()->attach(
        $newPrimaryContact->getKey(),
        ['is_primary' => true],
    );

    $originalRelationships = transactionalContactRelationSnapshot(
        $application,
    );

    JobApplicationContact::deleted(
        function (JobApplicationContact $record) use (
            $application,
            $primaryContact,
            $newPrimaryContact,
        ): void {
            if (
                $record->job_application_id !== $application->getKey()
                || $record->contact_id !== $newPrimaryContact->getKey()
            ) {
                return;
            }

            expect(
                JobApplicationContact::query()
                    ->where('job_application_id', $application->getKey())
                    ->where('contact_id', $primaryContact->getKey())
                    ->sole()
                    ->is_primary,
            )->toBeTrue();

            throw new RuntimeException(
                'Simulated contact detachment failure.',
            );
        },
    );

    withoutExceptionHandling();

    expect(fn () => Livewire::test(
        ContactsRelationManager::class,
        [
            'ownerRecord' => $application,
            'pageClass' => EditJobApplication::class,
        ],
    )->callAction(
        TestAction::make('detach')->table($newPrimaryContact),
    ))->toThrow(
        RuntimeException::class,
        'Simulated contact detachment failure.',
    );

    expect(transactionalContactRelationSnapshot($application))
        ->toBe($originalRelationships)
        ->and(Contact::query()->count('*'))
        ->toBe(2);
});
