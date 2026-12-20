<?php

use App\Models\Contact;
use App\Models\JobApplication;
use App\Models\JobApplicationContact;
use Illuminate\Validation\ValidationException;

function createContactDeletionScenario(): array
{
    $firstApplication = JobApplication::query()->create([
        'company_id' => companyId('First Contact Deletion Company'),
        'job_title' => 'Backend Developer',
    ]);

    $secondApplication = JobApplication::query()->create([
        'company_id' => companyId('Second Contact Deletion Company'),
        'job_title' => 'Frontend Developer',
    ]);

    $firstPreviousPrimary = Contact::query()->create([
        'name' => 'First Previous Primary',
    ]);

    $secondPreviousPrimary = Contact::query()->create([
        'name' => 'Second Previous Primary',
    ]);

    $currentPrimary = Contact::query()->create([
        'name' => 'Shared Current Primary',
    ]);

    $firstApplication->contacts()->attach(
        $firstPreviousPrimary->id,
        ['is_primary' => true],
    );

    $secondApplication->contacts()->attach(
        $secondPreviousPrimary->id,
        ['is_primary' => true],
    );

    $firstApplication->contacts()->attach(
        $currentPrimary->id,
        ['is_primary' => true],
    );

    $secondApplication->contacts()->attach(
        $currentPrimary->id,
        ['is_primary' => true],
    );

    return [
        'firstApplication' => $firstApplication,
        'secondApplication' => $secondApplication,
        'firstPreviousPrimary' => $firstPreviousPrimary,
        'secondPreviousPrimary' => $secondPreviousPrimary,
        'currentPrimary' => $currentPrimary,
    ];
}

function contactDeletionRelationshipsSnapshot(): array
{
    return JobApplicationContact::query()
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();
}

test('it rejects a completely empty contact', function () {
    expect(fn () => Contact::query()->create())
        ->toThrow(ValidationException::class);

    expect(Contact::query()->count())->toBe(0);
});

test('it allows a contact with only one identifying detail', function () {
    $nameContact = Contact::query()->create([
        'name' => 'Name Only',
    ]);

    $organizationContact = Contact::query()->create([
        'organization' => 'Organization Only',
    ]);

    $emailContact = Contact::query()->create([
        'email' => 'contact@example.com',
    ]);

    $urlContact = Contact::query()->create([
        'url' => 'https://example.com/contact',
    ]);

    expect($nameContact->exists)
        ->toBeTrue()
        ->and($organizationContact->exists)
        ->toBeTrue()
        ->and($emailContact->exists)
        ->toBeTrue()
        ->and($urlContact->exists)
        ->toBeTrue();
});

test('it uses the name as the display name when available', function () {
    $contact = Contact::query()->create([
        'name' => 'Jane Doe',
        'organization' => 'Example Company',
        'email' => 'jane@example.com',
        'url' => 'https://example.com/jane',
    ]);

    expect($contact->display_name)->toBe('Jane Doe');
});

test('it falls back to email for the display name when the name is missing', function () {
    $contact = Contact::query()->create([
        'organization' => 'Example Company',
        'email' => 'jane@example.com',
        'url' => 'https://example.com/jane',
    ]);

    expect($contact->display_name)->toBe('jane@example.com');
});

test('it falls back to organization for the display name when name and email are missing', function () {
    $contact = Contact::query()->create([
        'organization' => 'Example Company',
        'url' => 'https://example.com/contact',
    ]);

    expect($contact->display_name)->toBe('Example Company');
});

test('it falls back to url for the display name when no other detail is available', function () {
    $contact = Contact::query()->create([
        'url' => 'https://example.com/contact',
    ]);

    expect($contact->display_name)->toBe('https://example.com/contact');
});

test('it restores the contact and all relationships when contact deletion fails', function () {
    $scenario = createContactDeletionScenario();

    $currentPrimary = $scenario['currentPrimary'];

    $originalContact = $currentPrimary->refresh()->getAttributes();
    $originalRelationships = contactDeletionRelationshipsSnapshot();

    expect($originalRelationships)->toHaveCount(4);

    Contact::deleted(
        function (Contact $record) use ($currentPrimary): void {
            if ($record->getKey() !== $currentPrimary->getKey()) {
                return;
            }

            expect(
                Contact::query()
                    ->whereKey($currentPrimary->getKey())
                    ->exists(),
            )->toBeFalse();

            expect(
                JobApplicationContact::query()
                    ->where('contact_id', $currentPrimary->getKey())
                    ->exists(),
            )->toBeFalse();

            expect(
                JobApplicationContact::query()
                    ->where('is_primary', true)
                    ->count('*'),
            )->toBe(2);

            throw new RuntimeException(
                'Simulated contact deletion failure.',
            );
        },
    );

    expect(fn () => Contact::destroy(
        $currentPrimary->getKey(),
    ))->toThrow(
        RuntimeException::class,
        'Simulated contact deletion failure.',
    );

    $restoredContact = Contact::query()->findOrFail(
        $currentPrimary->getKey(),
    );

    expect($restoredContact->getAttributes())
        ->toBe($originalContact)
        ->and(contactDeletionRelationshipsSnapshot())
        ->toBe($originalRelationships)
        ->and(Contact::query()->count('*'))
        ->toBe(3)
        ->and(JobApplication::query()->count('*'))
        ->toBe(2);
});

test('it restores all primary contact assignments when contact deletion is cancelled', function () {
    $scenario = createContactDeletionScenario();

    $currentPrimary = $scenario['currentPrimary'];

    $originalContact = $currentPrimary->refresh()->getAttributes();
    $originalRelationships = contactDeletionRelationshipsSnapshot();

    expect($originalRelationships)->toHaveCount(4);

    Contact::deleting(
        function (Contact $record) use (
            $scenario,
            $currentPrimary,
        ): ?bool {
            if ($record->getKey() !== $currentPrimary->getKey()) {
                return null;
            }

            expect(
                JobApplicationContact::query()
                    ->where(
                        'job_application_id',
                        $scenario['firstApplication']->getKey(),
                    )
                    ->where(
                        'contact_id',
                        $scenario['firstPreviousPrimary']->getKey(),
                    )
                    ->firstOrFail()
                    ->is_primary,
            )->toBeTrue();

            expect(
                JobApplicationContact::query()
                    ->where(
                        'job_application_id',
                        $scenario['secondApplication']->getKey(),
                    )
                    ->where(
                        'contact_id',
                        $scenario['secondPreviousPrimary']->getKey(),
                    )
                    ->firstOrFail()
                    ->is_primary,
            )->toBeTrue();

            return false;
        },
    );

    expect(fn () => Contact::destroy(
        $currentPrimary->getKey(),
    ))->toThrow(
        RuntimeException::class,
        'Transactional model deletion was cancelled.',
    );

    expect($currentPrimary->refresh()->getAttributes())
        ->toBe($originalContact)
        ->and(contactDeletionRelationshipsSnapshot())
        ->toBe($originalRelationships)
        ->and(Contact::query()->count('*'))
        ->toBe(3)
        ->and(JobApplication::query()->count('*'))
        ->toBe(2);
});

test('it restores the previous primary contact in every application when a shared primary is deleted', function () {
    $scenario = createContactDeletionScenario();

    $firstApplication = $scenario['firstApplication'];
    $secondApplication = $scenario['secondApplication'];
    $firstPreviousPrimary = $scenario['firstPreviousPrimary'];
    $secondPreviousPrimary = $scenario['secondPreviousPrimary'];
    $currentPrimary = $scenario['currentPrimary'];

    expect(Contact::destroy($currentPrimary->getKey()))
        ->toBe(1);

    $firstRelationship = JobApplicationContact::query()
        ->where('job_application_id', $firstApplication->getKey())
        ->where('contact_id', $firstPreviousPrimary->getKey())
        ->firstOrFail();

    $secondRelationship = JobApplicationContact::query()
        ->where('job_application_id', $secondApplication->getKey())
        ->where('contact_id', $secondPreviousPrimary->getKey())
        ->firstOrFail();

    expect($firstRelationship->is_primary)
        ->toBeTrue()
        ->and($secondRelationship->is_primary)
        ->toBeTrue()
        ->and(
            Contact::query()
                ->whereKey($currentPrimary->getKey())
                ->exists(),
        )
        ->toBeFalse()
        ->and(
            JobApplicationContact::query()
                ->where('contact_id', $currentPrimary->getKey())
                ->exists(),
        )
        ->toBeFalse()
        ->and(JobApplicationContact::query()->count('*'))
        ->toBe(2)
        ->and(Contact::query()->count('*'))
        ->toBe(2)
        ->and(JobApplication::query()->count('*'))
        ->toBe(2);
});
