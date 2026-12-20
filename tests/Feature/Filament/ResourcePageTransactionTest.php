<?php

use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Interviews\Pages\CreateInterview;
use App\Filament\Resources\Interviews\Pages\EditInterview;
use App\Filament\Resources\JobApplications\Pages\CreateJobApplication;
use App\Filament\Resources\JobApplications\Pages\EditJobApplication;
use App\Filament\Resources\TechnicalAssessments\Pages\CreateTechnicalAssessment;
use App\Filament\Resources\TechnicalAssessments\Pages\EditTechnicalAssessment;

dataset('transactional resource pages', [
    'create job application' => [CreateJobApplication::class],
    'edit job application' => [EditJobApplication::class],
    'create interview' => [CreateInterview::class],
    'edit interview' => [EditInterview::class],
    'create technical assessment' => [CreateTechnicalAssessment::class],
    'edit technical assessment' => [EditTechnicalAssessment::class],
    'create contact' => [CreateContact::class],
    'edit contact' => [EditContact::class],
]);

test('resource pages explicitly enable database transactions', function (
    string $pageClass,
) {
    $reflection = new ReflectionClass($pageClass);

    $property = $reflection->getProperty(
        'hasDatabaseTransactions',
    );

    expect($property->getDeclaringClass()->getName())
        ->toBe($pageClass)
        ->and($property->getDefaultValue())
        ->toBeTrue();
})->with('transactional resource pages');
