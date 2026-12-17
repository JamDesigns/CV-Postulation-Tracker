<?php

use App\Enums\ApplicationStatus;
use App\Models\Company;
use App\Models\JobApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function companyId(string $name): int
{
    return (int) Company::query()
        ->firstOrCreate(['name' => $name])
        ->getKey();
}

function createLegacyApplication(array $attributes): JobApplication
{
    $application = new JobApplication($attributes);

    $application->status = ApplicationStatus::FollowUpSent;

    $application->saveQuietly();

    return $application->refresh();
}
