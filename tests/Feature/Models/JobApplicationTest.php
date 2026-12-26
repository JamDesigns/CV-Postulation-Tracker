<?php

use App\Enums\ApplicationRejectionReason;
use App\Enums\ApplicationStatus;
use App\Enums\Currency;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewType;
use App\Enums\NextActionUrgency;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\CvVersion;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Models\TechnicalDossierVersion;
use App\Services\ExchangeRateService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\mock;

$ecbXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01"
    xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">
    <Cube>
        <Cube time="2026-08-13">
            <Cube currency="USD" rate="1.2000" />
            <Cube currency="GBP" rate="0.8000" />
        </Cube>
    </Cube>
</gesmes:Envelope>
XML;

beforeEach(function () {
    Cache::forget('ecb.exchange_rates.latest');
});

afterEach(function () {
    Carbon::setTestNow();
    app()->setLocale(config('app.locale'));
});

test('it removes the technical dossier when dossier sent is false', function () {
    $technicalDossierVersion = TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español',
        'version_label' => 'v1',
        'language' => 'spanish',
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'dossier_sent' => false,
        'technical_dossier_version_id' => $technicalDossierVersion->id,
    ]);

    expect($jobApplication->technical_dossier_version_id)->toBeNull();

    assertDatabaseHas('job_applications', [
        'id' => $jobApplication->id,
        'dossier_sent' => false,
        'technical_dossier_version_id' => null,
    ]);
});

test('it assigns the active technical dossier matching the CV language', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español inactivo',
        'version_label' => 'v1',
        'language' => 'spanish',
        'is_active' => false,
    ]);

    TechnicalDossierVersion::query()->create([
        'name' => 'English technical dossier',
        'version_label' => 'v1',
        'language' => 'english',
        'is_active' => true,
    ]);

    $activeSpanishDossier = TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español activo',
        'version_label' => 'v2',
        'language' => 'spanish',
        'is_active' => true,
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'dossier_sent' => true,
    ]);

    expect($jobApplication->technical_dossier_version_id)
        ->toBe($activeSpanishDossier->id);

    assertDatabaseHas('job_applications', [
        'id' => $jobApplication->id,
        'dossier_sent' => true,
        'technical_dossier_version_id' => $activeSpanishDossier->id,
    ]);
});

test('it leaves the technical dossier null when no active dossier matches the CV language', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español inactivo',
        'version_label' => 'v1',
        'language' => 'spanish',
        'is_active' => false,
    ]);

    TechnicalDossierVersion::query()->create([
        'name' => 'English technical dossier',
        'version_label' => 'v1',
        'language' => 'english',
        'is_active' => true,
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'dossier_sent' => true,
    ]);

    expect($jobApplication->technical_dossier_version_id)->toBeNull();

    assertDatabaseHas('job_applications', [
        'id' => $jobApplication->id,
        'dossier_sent' => true,
        'technical_dossier_version_id' => null,
    ]);
});

test('it returns no date urgency when the next action has no date', function () {
    $jobApplication = new JobApplication([
        'job_title' => 'Full Stack Developer',
    ]);

    expect($jobApplication->nextActionUrgency())
        ->toBe(NextActionUrgency::NoDate);
});

test('it returns overdue urgency when the next action date has passed', function () {
    Carbon::setTestNow('2026-08-04 12:00:00');

    $jobApplication = new JobApplication([
        'next_action_at' => '2026-08-03',
    ]);

    expect($jobApplication->nextActionUrgency())
        ->toBe(NextActionUrgency::Overdue);
});

test('it returns today urgency when the next action is today', function () {
    Carbon::setTestNow('2026-08-04 12:00:00');

    $jobApplication = new JobApplication([
        'next_action_at' => '2026-08-04',
    ]);

    expect($jobApplication->nextActionUrgency())
        ->toBe(NextActionUrgency::Today);
});

test('it returns upcoming urgency when the next action date is in the future', function () {
    Carbon::setTestNow('2026-08-04 12:00:00');

    $jobApplication = new JobApplication([
        'next_action_at' => '2026-08-05',
    ]);

    expect($jobApplication->nextActionUrgency())
        ->toBe(NextActionUrgency::Upcoming);
});

test('it stores the exchange rate snapshot when created with a salary', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $gbpRate = $jobApplication->exchangeRates()
        ->where('currency', Currency::GBP->value)
        ->firstOrFail();

    expect((float) $gbpRate->rate)
        ->toBe(0.6666666667)
        ->and($gbpRate->rate_date->toDateString())
        ->toBe('2026-08-13');

    assertDatabaseCount('job_application_exchange_rates', 3);
});

test('it preserves the historical rates when only the salary minimum changes', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $jobApplication->exchangeRates()
        ->where('currency', Currency::GBP->value)
        ->update(['rate' => 0.5]);

    $jobApplication->forceFill([
        'salary_min' => 43000,
    ])->save();

    $storedRate = $jobApplication->exchangeRates()
        ->where('currency', Currency::GBP->value)
        ->value('rate');

    expect((float) $storedRate)->toBe(0.5);

    assertDatabaseCount('job_application_exchange_rates', 3);
});

test('it preserves the historical rates when only the salary maximum changes', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_min' => 42000,
        'salary_max' => 50000,
        'currency' => Currency::USD,
    ]);

    $jobApplication->exchangeRates()
        ->where('currency', Currency::GBP->value)
        ->update(['rate' => 0.5]);

    $jobApplication->forceFill([
        'salary_max' => 55000,
    ])->save();

    $storedRate = $jobApplication->exchangeRates()
        ->where('currency', Currency::GBP->value)
        ->value('rate');

    expect((float) $storedRate)->toBe(0.5);

    assertDatabaseCount('job_application_exchange_rates', 3);
});

test('it allows a salary range when the maximum is greater than or equal to the minimum', function () {
    $jobApplication = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Test Company'),
            'job_title' => 'Full Stack Developer',
            'salary_min' => 42000,
            'salary_max' => 50000,
            'currency' => Currency::EUR,
        ]),
    );

    expect((float) $jobApplication->salary_min)
        ->toBe(42000.0)
        ->and((float) $jobApplication->salary_max)
        ->toBe(50000.0);
});

test('it rejects a salary maximum without a salary minimum', function () {
    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_max' => 50000,
        'currency' => Currency::EUR,
    ]))->toThrow(ValidationException::class);
});

test('it rejects a salary maximum lower than the salary minimum', function () {
    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_min' => 50000,
        'salary_max' => 42000,
        'currency' => Currency::EUR,
    ]))->toThrow(ValidationException::class);
});

test('it leaves the offer snapshot date null when no snapshot exists', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
    ]);

    expect($jobApplication->offer_snapshot)
        ->toBeNull()
        ->and($jobApplication->offer_snapshot_at)
        ->toBeNull();
});

test('it stores the offer snapshot date only when the snapshot is first added', function () {
    Carbon::setTestNow('2026-09-03 10:14:13');

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'offer_snapshot' => 'Original job offer.',
    ]);

    expect($jobApplication->offer_snapshot_at?->toDateTimeString())
        ->toBe('2026-09-03 10:14:13');

    Carbon::setTestNow('2026-09-04 12:00:00');

    $jobApplication->forceFill([
        'offer_snapshot' => 'Updated job offer.',
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->offer_snapshot)
        ->toBe('Updated job offer.')
        ->and($jobApplication->offer_snapshot_at?->toDateTimeString())
        ->toBe('2026-09-03 10:14:13');
});

test('it stores the application form snapshot as structured question and answer data', function () {
    $formSnapshot = [
        [
            'question' => 'Do you have authorization to work in Spain?',
            'answer' => 'Yes',
        ],
        [
            'question' => 'How many years of Angular experience do you have?',
            'answer' => '6+ years',
        ],
    ];

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'application_form_snapshot' => $formSnapshot,
    ]);

    $jobApplication->refresh();

    expect($jobApplication->application_form_snapshot)
        ->toBe($formSnapshot);
});

test('it replaces the historical rates when the source currency changes', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $jobApplication->forceFill([
        'currency' => Currency::GBP,
    ])->save();

    $eurRate = $jobApplication->exchangeRates()
        ->where('currency', Currency::EUR->value)
        ->value('rate');

    $usdRate = $jobApplication->exchangeRates()
        ->where('currency', Currency::USD->value)
        ->value('rate');

    $gbpRate = $jobApplication->exchangeRates()
        ->where('currency', Currency::GBP->value)
        ->value('rate');

    expect((float) $eurRate)->toBe(1.25)
        ->and((float) $usdRate)->toBe(1.5)
        ->and((float) $gbpRate)->toBe(1.0);

    assertDatabaseCount('job_application_exchange_rates', 3);
});

test('it deletes the exchange rates when the application is deleted', function () {
    $jobApplication = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Test Company'),
            'job_title' => 'Full Stack Developer',
            'salary_min' => 42000,
            'currency' => Currency::USD,
        ]),
    );

    $exchangeRate = $jobApplication->exchangeRates()->create([
        'currency' => Currency::EUR,
        'rate' => 0.85,
        'rate_date' => '2026-08-13',
    ]);

    JobApplication::query()
        ->whereKey($jobApplication->getKey())
        ->delete();

    assertDatabaseMissing('job_application_exchange_rates', [
        'id' => $exchangeRate->id,
    ]);
});

test('it creates the snapshot when a salary is added later', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'currency' => Currency::USD,
    ]);

    assertDatabaseCount('job_application_exchange_rates', 0);

    $jobApplication->forceFill([
        'salary_min' => 42000,
    ])->save();

    assertDatabaseCount('job_application_exchange_rates', 3);
});

test('it clears the snapshot when the salary is removed', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    assertDatabaseCount('job_application_exchange_rates', 3);

    $jobApplication->forceFill([
        'salary_min' => null,
    ])->save();

    assertDatabaseCount('job_application_exchange_rates', 0);
});

test('it allows a salary expectation range when the maximum is greater than or equal to the minimum', function () {
    $jobApplication = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Salary Expectation Company'),
            'job_title' => 'Full Stack Developer',
            'salary_expectation_min' => 40000,
            'salary_expectation_max' => 45000,
            'salary_expectation_currency' => Currency::EUR,
        ]),
    );

    expect((float) $jobApplication->salary_expectation_min)
        ->toBe(40000.0)
        ->and((float) $jobApplication->salary_expectation_max)
        ->toBe(45000.0)
        ->and($jobApplication->salary_expectation_currency)
        ->toBe(Currency::EUR);
});

test('it allows a single salary expectation without a maximum', function () {
    $jobApplication = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Single Salary Expectation Company'),
            'job_title' => 'Backend Developer',
            'salary_expectation_min' => 42000,
            'salary_expectation_currency' => Currency::EUR,
        ]),
    );

    expect((float) $jobApplication->salary_expectation_min)
        ->toBe(42000.0)
        ->and($jobApplication->salary_expectation_max)
        ->toBeNull()
        ->and($jobApplication->salary_expectation_currency)
        ->toBe(Currency::EUR);
});

test('it rejects a salary expectation maximum without a minimum', function () {
    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Invalid Salary Expectation Company'),
        'job_title' => 'Frontend Developer',
        'salary_expectation_max' => 45000,
        'salary_expectation_currency' => Currency::EUR,
    ]))->toThrow(ValidationException::class);
});

test('it rejects a salary expectation maximum lower than the minimum', function () {
    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Invalid Salary Expectation Range Company'),
        'job_title' => 'Angular Developer',
        'salary_expectation_min' => 45000,
        'salary_expectation_max' => 40000,
        'salary_expectation_currency' => Currency::EUR,
    ]))->toThrow(ValidationException::class);
});

test('it preserves the technical dossier already sent when the application is updated', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    $originalDossier = TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español',
        'version_label' => 'v1',
        'language' => 'spanish',
        'is_active' => true,
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Test Company'),
        'job_title' => 'Full Stack Developer',
        'dossier_sent' => true,
    ]);

    expect($jobApplication->technical_dossier_version_id)
        ->toBe($originalDossier->id);

    $newDossier = TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español',
        'version_label' => 'v2',
        'language' => 'spanish',
        'is_active' => true,
    ]);

    expect($newDossier->is_active)->toBeTrue()
        ->and($originalDossier->fresh()->is_active)->toBeFalse();

    $jobApplication->forceFill([
        'location' => 'Barcelona',
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->technical_dossier_version_id)
        ->toBe($originalDossier->id);
});

test('it assigns the active technical dossier when dossier sent is enabled later', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Backend ES',
        'language' => 'spanish',
    ]);

    $activeDossier = TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico backend',
        'version_label' => 'v1',
        'language' => 'spanish',
        'is_active' => true,
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Another Test Company'),
        'job_title' => 'Backend Developer',
        'dossier_sent' => false,
    ]);

    expect($jobApplication->technical_dossier_version_id)
        ->toBeNull();

    $jobApplication->forceFill([
        'dossier_sent' => true,
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->technical_dossier_version_id)
        ->toBe($activeDossier->id);
});

test('it reassigns the technical dossier when the CV changes', function () {
    $spanishCv = CvVersion::query()->create([
        'name' => 'CV Full Stack ES',
        'language' => 'spanish',
    ]);

    $englishCv = CvVersion::query()->create([
        'name' => 'CV Full Stack EN',
        'language' => 'english',
    ]);

    $spanishDossier = TechnicalDossierVersion::query()->create([
        'name' => 'Dosier técnico español',
        'version_label' => 'v1',
        'language' => 'spanish',
        'is_active' => true,
    ]);

    $englishDossier = TechnicalDossierVersion::query()->create([
        'name' => 'English technical dossier',
        'version_label' => 'v1',
        'language' => 'english',
        'is_active' => true,
    ]);

    $jobApplication = JobApplication::query()->create([
        'cv_version_id' => $spanishCv->id,
        'company_id' => companyId('CV Change Company'),
        'job_title' => 'Full Stack Developer',
        'dossier_sent' => true,
    ]);

    expect($jobApplication->technical_dossier_version_id)
        ->toBe($spanishDossier->id);

    $jobApplication->forceFill([
        'cv_version_id' => $englishCv->id,
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->technical_dossier_version_id)
        ->toBe($englishDossier->id);
});

test('it prevents the same CV version from being assigned to multiple applications', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Unique Application',
        'language' => 'spanish',
    ]);

    JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('First Company'),
        'job_title' => 'Full Stack Developer',
    ]);

    expect(fn () => JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Second Company'),
        'job_title' => 'Backend Developer',
    ]))->toThrow(ValidationException::class);
});

test('it allows a reusable CV version to be assigned to multiple applications', function () {
    $cvVersion = CvVersion::query()->create([
        'name' => 'CV Reusable Application',
        'language' => 'spanish',
        'is_reusable' => true,
    ]);

    $firstApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('First Reusable Company'),
        'job_title' => 'Full Stack Developer',
    ]);

    $secondApplication = JobApplication::query()->create([
        'cv_version_id' => $cvVersion->id,
        'company_id' => companyId('Second Reusable Company'),
        'job_title' => 'Backend Developer',
    ]);

    expect($firstApplication->cv_version_id)
        ->toBe($cvVersion->id)
        ->and($secondApplication->cv_version_id)
        ->toBe($cvVersion->id);
});

test('it allows multiple applications without a CV version', function () {
    $firstApplication = JobApplication::query()->create([
        'company_id' => companyId('First Pending Company'),
        'job_title' => 'Frontend Developer',
    ]);

    $secondApplication = JobApplication::query()->create([
        'company_id' => companyId('Second Pending Company'),
        'job_title' => 'Backend Developer',
    ]);

    expect($firstApplication->cv_version_id)
        ->toBeNull()
        ->and($secondApplication->cv_version_id)
        ->toBeNull();
});

test('it clears the next step and action date when the application reaches a final status', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Final Status Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Interview,
        'next_step' => 'Prepare next interview',
        'next_action_at' => '2026-08-25',
    ]);

    $jobApplication->forceFill([
        'status' => ApplicationStatus::Rejected,
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Rejected)
        ->and($jobApplication->next_step)
        ->toBeNull()
        ->and($jobApplication->next_action_at)
        ->toBeNull();
});

test('it stores and casts the rejection reason for a rejected application', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Rejected Application Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Rejected,
        'rejection_reason' => ApplicationRejectionReason::TechnicalFit,
    ]);

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Rejected)
        ->and($jobApplication->rejection_reason)
        ->toBe(ApplicationRejectionReason::TechnicalFit);

    assertDatabaseHas('job_applications', [
        'id' => $jobApplication->id,
        'status' => ApplicationStatus::Rejected->value,
        'rejection_reason' => ApplicationRejectionReason::TechnicalFit->value,
    ]);
});

test('it clears the rejection reason when the application is reopened', function () {
    $jobApplication = JobApplication::query()->create([
        'company_id' => companyId('Reopened Application Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Rejected,
        'rejection_reason' => ApplicationRejectionReason::CompanyRejection,
    ]);

    $jobApplication->forceFill([
        'status' => ApplicationStatus::Sent,
    ])->save();

    $jobApplication->refresh();

    expect($jobApplication->status)
        ->toBe(ApplicationStatus::Sent)
        ->and($jobApplication->rejection_reason)
        ->toBeNull();

    assertDatabaseHas('job_applications', [
        'id' => $jobApplication->id,
        'status' => ApplicationStatus::Sent->value,
        'rejection_reason' => null,
    ]);
});

test('it prevents duplicate applications without a URL for the same company and title', function () {
    $companyId = companyId('Duplicate Company');

    JobApplication::query()->create([
        'company_id' => $companyId,
        'job_title' => 'Full Stack Developer',
    ]);

    expect(fn () => JobApplication::query()->create([
        'company_id' => $companyId,
        'job_title' => 'Full Stack Developer',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('it prevents duplicate applications with the same URL for the same company and title', function () {
    $companyId = companyId('Duplicate URL Company');

    JobApplication::query()->create([
        'company_id' => $companyId,
        'job_title' => 'Backend Developer',
        'job_url' => 'https://example.com/jobs/backend-developer',
    ]);

    expect(fn () => JobApplication::query()->create([
        'company_id' => $companyId,
        'job_title' => 'Backend Developer',
        'job_url' => 'https://example.com/jobs/backend-developer',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('it allows the same job title for different companies', function () {
    $firstApplication = JobApplication::query()->create([
        'company_id' => companyId('First Same Title Company'),
        'job_title' => 'Frontend Developer',
    ]);

    $secondApplication = JobApplication::query()->create([
        'company_id' => companyId('Second Same Title Company'),
        'job_title' => 'Frontend Developer',
    ]);

    expect($firstApplication->job_title)
        ->toBe('Frontend Developer')
        ->and($secondApplication->job_title)
        ->toBe('Frontend Developer');
});

test('it allows the same company and job title when the URLs are different', function () {
    $companyId = companyId('Different URLs Company');

    $firstApplication = JobApplication::query()->create([
        'company_id' => $companyId,
        'job_title' => 'Backend Developer',
        'job_url' => 'https://example.com/jobs/backend-developer-1',
    ]);

    $secondApplication = JobApplication::query()->create([
        'company_id' => $companyId,
        'job_title' => 'Backend Developer',
        'job_url' => 'https://example.com/jobs/backend-developer-2',
    ]);

    expect($firstApplication->id)
        ->not->toBe($secondApplication->id);
});

test('it rejects creating an application with a legacy status', function () {
    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Legacy Status Creation Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::FollowUpSent,
    ]))->toThrow(ValidationException::class);

    assertDatabaseCount('job_applications', 0);
});

test('it rejects changing an active application to a legacy status', function () {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Legacy Status Transition Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::Sent,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();

    expect(fn () => $application->forceFill([
        'status' => ApplicationStatus::FollowUpSent,
    ])->save())->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it allows updating an existing legacy application without changing its status', function () {
    $application = createLegacyApplication([
        'company_id' => companyId('Legacy Status Update Company'),
        'job_title' => 'Full Stack Developer',
    ]);

    $application->forceFill([
        'job_title' => 'Senior Full Stack Developer',
    ])->save();

    $application->refresh();

    expect($application->status)
        ->toBe(ApplicationStatus::FollowUpSent)
        ->and($application->job_title)
        ->toBe('Senior Full Stack Developer');
});

test('it allows replacing a legacy status with an active status', function () {
    $application = createLegacyApplication([
        'company_id' => companyId('Legacy Status Replacement Company'),
        'job_title' => 'Full Stack Developer',
    ]);

    $application->forceFill([
        'status' => ApplicationStatus::Sent,
    ])->save();

    expect($application->refresh()->status)
        ->toBe(ApplicationStatus::Sent);
});

test('it allows creating an application with any active status', function (
    ApplicationStatus $status,
) {
    $application = JobApplication::query()->create([
        'company_id' => companyId('Active Status Creation Company'),
        'job_title' => 'Full Stack Developer',
        'status' => $status,
    ]);

    expect($application->refresh()->status)
        ->toBe($status);
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::WaitingFeedback,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it returns a translated validation error when assigning a legacy status', function (
    string $locale,
) {
    app()->setLocale($locale);

    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Legacy Status Validation Company'),
        'job_title' => 'Full Stack Developer',
        'status' => ApplicationStatus::FollowUpSent,
    ]))->toThrow(
        ValidationException::class,
        __('job-applications.validation.legacy_status_not_allowed'),
    );
})->with(require __DIR__.'/../../../config/locales.php');

test('it rolls back application creation when exchange rate persistence fails', function () {
    mock(ExchangeRateService::class)
        ->shouldReceive('replaceSnapshot')
        ->once()
        ->andThrow(new RuntimeException('Simulated exchange rate persistence failure.'));

    expect(fn () => JobApplication::query()->create([
        'company_id' => companyId('Application Creation Transaction Company'),
        'job_title' => 'Backend Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]))->toThrow(RuntimeException::class, 'Simulated exchange rate persistence failure.');

    assertDatabaseCount('job_applications', 0);
    assertDatabaseCount('job_application_exchange_rates', 0);
});

test('it rolls back application and exchange rate changes when snapshot replacement fails', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Application Update Transaction Company'),
        'job_title' => 'Backend Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();
    $originalRates = $application->exchangeRates()->orderBy('id', 'asc')->get()->toArray();

    expect($originalRates)->toHaveCount(3);

    mock(ExchangeRateService::class)
        ->shouldReceive('replaceSnapshot')
        ->once()
        ->andReturnUsing(function (JobApplication $record): void {
            $record->exchangeRates()->delete();
            $record->exchangeRates()->create([
                'currency' => Currency::EUR,
                'rate' => 1.25,
                'rate_date' => '2026-08-14',
            ]);

            throw new RuntimeException('Simulated partial exchange rate replacement failure.');
        });

    expect(fn () => $application->forceFill([
        'salary_min' => 45000,
        'currency' => Currency::GBP,
    ])->save())->toThrow(
        RuntimeException::class,
        'Simulated partial exchange rate replacement failure.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->exchangeRates()->orderBy('id', 'asc')->get()->toArray())
        ->toBe($originalRates);
});

test('it preserves the original currency and exchange rates when the ECB is unavailable', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::sequence()
            ->push($ecbXml)
            ->whenEmpty(Http::response('Service unavailable', 503)),
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Unavailable ECB Currency Change Company'),
        'job_title' => 'Backend Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $originalAttributes = $application->refresh()->getAttributes();
    $originalRates = $application->exchangeRates()->orderBy('id', 'asc')->get()->toArray();

    expect($originalRates)->toHaveCount(3);

    Cache::forget('ecb.exchange_rates.latest');

    expect(fn () => $application->forceFill([
        'currency' => Currency::GBP,
    ])->save())->toThrow(
        RuntimeException::class,
        'Unable to replace exchange rates after a currency change.',
    );

    expect($application->fresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and($application->exchangeRates()->orderBy('id', 'asc')->get()->toArray())
        ->toBe($originalRates);
});

test('it allows application creation without exchange rates when the ECB is unavailable', function () {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response('Service unavailable', 503),
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Unavailable ECB Application Creation Company'),
        'job_title' => 'Backend Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $application->refresh();

    expect($application->exists)
        ->toBeTrue()
        ->and((float) $application->salary_min)
        ->toBe(42000.0)
        ->and($application->currency)
        ->toBe(Currency::USD)
        ->and($application->exchangeRates()->count('*'))
        ->toBe(0);

    assertDatabaseCount('job_applications', 1);
    assertDatabaseCount('job_application_exchange_rates', 0);
});

function createApplicationWithInterviewFollowUp(): JobApplication
{
    $application = JobApplication::query()->create([
        'company_id' => companyId('Interview Follow Up Ownership Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $interview = $application->interviews()->create([
        'interview_type' => InterviewType::Hr,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_at' => '2026-11-20 10:00:00',
    ]);

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-11-20',
    );

    return $application->refresh();
}

test('it assigns interview follow up ownership', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();

    expect($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->followUpInterview->getKey())
        ->toBe($interview->getKey())
        ->and($application->status)
        ->toBe(ApplicationStatus::Interview)
        ->and($application->next_step)
        ->toBe(ApplicationStatus::Interview->nextStep())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-20');
});

test('it prevents mass assignment of interview follow up ownership', function () {
    $application = createApplicationWithInterviewFollowUp();

    expect($application->isFillable('follow_up_interview_id'))
        ->toBeFalse();
});

test('it preserves interview follow up ownership when unrelated attributes change', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interviewId = $application->follow_up_interview_id;

    $application->forceFill([
        'location' => 'Barcelona',
    ])->save();

    expect($application->refresh()->follow_up_interview_id)
        ->toBe($interviewId)
        ->and($application->location)
        ->toBe('Barcelona');
});

test('it clears interview follow up ownership when follow up attributes change manually', function (
    array $attributes,
) {
    $application = createApplicationWithInterviewFollowUp();

    $application->forceFill($attributes)->save();
    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBeNull();
})->with([
    'status' => [[
        'status' => ApplicationStatus::WaitingFeedback,
    ]],
    'next step' => [[
        'next_step' => 'Contact recruiter',
    ]],
    'next action date' => [[
        'next_action_at' => '2026-11-25',
    ]],
    'removed next action date' => [[
        'next_action_at' => null,
    ]],
]);

test('it preserves interview follow up ownership when follow up values remain unchanged', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interviewId = $application->follow_up_interview_id;

    $application->forceFill([
        'status' => ApplicationStatus::Interview,
        'next_step' => ApplicationStatus::Interview->nextStep(),
        'next_action_at' => '2026-11-20',
    ])->save();

    expect($application->refresh()->follow_up_interview_id)
        ->toBe($interviewId);
});

test('it clears interview follow up ownership when leaving interview related statuses', function (
    ApplicationStatus $status,
) {
    $application = createApplicationWithInterviewFollowUp();

    $application->forceFill([
        'status' => $status,
    ])->save();

    expect($application->refresh()->follow_up_interview_id)
        ->toBeNull()
        ->and($application->status)
        ->toBe($status);
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it clears interview follow up ownership and pending actions when reaching a final status', function (
    ApplicationStatus $status,
) {
    $application = createApplicationWithInterviewFollowUp();

    $application->forceFill([
        'status' => $status,
    ])->save();

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBeNull()
        ->and($application->next_action_at)
        ->toBeNull();
})->with([
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
]);

test('it supports explicitly clearing interview follow up ownership', function () {
    $application = createApplicationWithInterviewFollowUp();

    $originalStatus = $application->status;
    $originalNextStep = $application->next_step;
    $originalNextActionAt = $application->next_action_at?->toDateString();

    $application->load('followUpInterview');

    $application->clearInterviewFollowUp();

    expect($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->relationLoaded('followUpInterview'))
        ->toBeFalse()
        ->and($application->fresh()->follow_up_interview_id)
        ->not->toBeNull();

    $application->save();
    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->status)
        ->toBe($originalStatus)
        ->and($application->next_step)
        ->toBe($originalNextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($originalNextActionAt);
});

test('it updates automatically managed interview follow up without clearing ownership', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-11-25',
    );

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-25');
});

test('it preserves ownership when automatically moving to waiting feedback', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::WaitingFeedback->nextStep(),
        null,
    );

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBe($interview->getKey())
        ->and($application->status)
        ->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_action_at)
        ->toBeNull();
});

test('it allows transferring follow up ownership to another interview of the same application', function () {
    $application = createApplicationWithInterviewFollowUp();

    $application->load('followUpInterview');

    $secondInterview = $application->interviews()->create([
        'interview_type' => InterviewType::Technical,
        'scheduling_type' => InterviewSchedulingType::Scheduled,
        'interview_at' => '2026-11-25 10:00:00',
    ]);

    $application->saveInterviewFollowUp(
        $secondInterview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-11-25',
    );

    expect($application->follow_up_interview_id)
        ->toBe($secondInterview->getKey())
        ->and($application->followUpInterview->getKey())
        ->toBe($secondInterview->getKey())
        ->and($application->next_action_at?->toDateString())
        ->toBe('2026-11-25');
});

test('it rejects assigning follow up ownership to an interview from another application', function () {
    $application = createApplicationWithInterviewFollowUp();

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Foreign Interview Ownership Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $otherInterview = $otherApplication->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->saveInterviewFollowUp(
        $otherInterview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-11-25',
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it rejects directly assigning an interview belonging to another application', function () {
    $application = createApplicationWithInterviewFollowUp();

    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Invalid Direct Ownership Company'),
        'job_title' => 'Frontend Developer',
    ]);

    $otherInterview = $otherApplication->interviews()->create([
        'interview_type' => InterviewType::Hr,
    ]);

    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->forceFill([
        'follow_up_interview_id' => $otherInterview->getKey(),
    ])->save())->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it rejects assigning follow up ownership to an unsaved interview', function () {
    $application = createApplicationWithInterviewFollowUp();

    $interview = $application->interviews()->make([
        'interview_type' => InterviewType::Hr,
    ]);

    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-11-25',
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('it rejects automatic interview follow up for unsupported application statuses', function (
    ApplicationStatus $status,
) {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();

    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->saveInterviewFollowUp(
        $interview,
        $status,
        null,
        null,
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::TechnicalTest,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
    ApplicationStatus::FollowUpSent,
]);

test('it clears interview follow up ownership when the owning interview is deleted', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();

    $originalStatus = $application->status;
    $originalNextStep = $application->next_step;
    $originalNextActionAt = $application->next_action_at?->toDateString();

    Interview::destroy($interview->getKey());

    $application->refresh();

    expect($application->follow_up_interview_id)
        ->toBeNull()
        ->and($application->status)
        ->toBe($originalStatus)
        ->and($application->next_step)
        ->toBe($originalNextStep)
        ->and($application->next_action_at?->toDateString())
        ->toBe($originalNextActionAt);
});

test('it restores manual follow up handling after automatic persistence fails', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();

    JobApplication::updating(
        function (JobApplication $record) use ($application): void {
            if (
                $record->getKey() === $application->getKey()
                && $record->status === ApplicationStatus::WaitingFeedback
            ) {
                throw new RuntimeException(
                    'Simulated automatic follow up persistence failure.',
                );
            }
        },
    );

    expect(fn () => $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::WaitingFeedback->nextStep(),
        null,
    ))->toThrow(
        RuntimeException::class,
        'Simulated automatic follow up persistence failure.',
    );

    $application->refresh();

    $application->forceFill([
        'next_step' => 'Manual follow up after failure',
        'next_action_at' => '2026-11-26',
    ])->save();

    expect($application->refresh()->follow_up_interview_id)
        ->toBeNull()
        ->and($application->next_step)
        ->toBe('Manual follow up after failure');
});

function createJobApplicationTechnicalAssessment(JobApplication $application): TechnicalAssessment
{
    return $application->technicalAssessments()->create([
        'test_type' => TechnicalAssessmentType::AtHome,
        'direction' => TechnicalAssessmentDirection::Received,
        'status' => TechnicalAssessmentStatus::Pending,
        'result' => TechnicalAssessmentResult::Pending,
        'received_at' => '2026-11-20 09:00:00',
        'deadline_at' => '2026-11-25 23:59:00',
    ]);
}

function createApplicationWithTechnicalAssessmentFollowUp(): JobApplication
{
    $application = JobApplication::query()->create([
        'company_id' => companyId('Technical Assessment Follow Up Ownership Company'),
        'job_title' => 'Backend Developer',
        'status' => ApplicationStatus::Responded,
    ]);

    $assessment = createJobApplicationTechnicalAssessment($application);

    $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::TechnicalTest->nextStep(),
        '2026-11-25',
    );

    return $application->refresh();
}

test('it assigns technical assessment follow up ownership', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessment = $application->technicalAssessments()->sole();

    expect($application->follow_up_technical_assessment_id)
        ->toBe($assessment->getKey())
        ->and($application->followUpTechnicalAssessment->getKey())
        ->toBe($assessment->getKey())
        ->and($application->follow_up_interview_id)->toBeNull()
        ->and($application->hasAutomaticFollowUp())->toBeTrue()
        ->and($application->status)->toBe(ApplicationStatus::TechnicalTest)
        ->and($application->next_step)->toBe(ApplicationStatus::TechnicalTest->nextStep())
        ->and($application->next_action_at?->toDateString())->toBe('2026-11-25');
});

test('it prevents mass assignment of technical assessment follow up ownership', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();

    expect($application->isFillable('follow_up_technical_assessment_id'))->toBeFalse();
});

test('it rejects simultaneous follow up owners', function () {
    $application = createApplicationWithInterviewFollowUp();
    $assessment = createJobApplicationTechnicalAssessment($application);
    $application->refresh();
    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->forceFill([
        'follow_up_technical_assessment_id' => $assessment->getKey(),
    ])->save())->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())->toBe($originalAttributes);
});

test('it transfers follow up ownership between interviews and technical assessments', function () {
    $application = createApplicationWithInterviewFollowUp();
    $interview = $application->interviews()->sole();
    $assessment = createJobApplicationTechnicalAssessment($application);
    $application->refresh()->load(['followUpInterview', 'followUpTechnicalAssessment']);

    $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::TechnicalTest->nextStep(),
        '2026-11-25',
    );

    expect($application->relationLoaded('followUpInterview'))->toBeFalse()
        ->and($application->relationLoaded('followUpTechnicalAssessment'))->toBeFalse()
        ->and($application->followUpInterview)->toBeNull()
        ->and($application->followUpTechnicalAssessment->getKey())->toBe($assessment->getKey());

    $application->saveInterviewFollowUp(
        $interview,
        ApplicationStatus::Interview,
        ApplicationStatus::Interview->nextStep(),
        '2026-11-26',
    );

    expect($application->relationLoaded('followUpInterview'))->toBeFalse()
        ->and($application->relationLoaded('followUpTechnicalAssessment'))->toBeFalse()
        ->and($application->followUpTechnicalAssessment)->toBeNull()
        ->and($application->followUpInterview->getKey())->toBe($interview->getKey());

    expect($application->refresh()->follow_up_interview_id)->toBe($interview->getKey())
        ->and($application->follow_up_technical_assessment_id)->toBeNull()
        ->and($application->status)->toBe(ApplicationStatus::Interview);
});

test('it preserves technical assessment follow up ownership when unrelated attributes change', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessmentId = $application->follow_up_technical_assessment_id;

    $application->forceFill(['location' => 'Barcelona'])->save();

    expect($application->refresh()->follow_up_technical_assessment_id)->toBe($assessmentId);
});

test('it clears technical assessment ownership when follow up attributes change manually', function (array $attributes) {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $application->load('followUpTechnicalAssessment');

    $application->forceFill($attributes)->save();

    expect($application->relationLoaded('followUpTechnicalAssessment'))->toBeFalse()
        ->and($application->refresh()->follow_up_technical_assessment_id)->toBeNull()
        ->and($application->hasAutomaticFollowUp())->toBeFalse();
})->with([
    'status' => [['status' => ApplicationStatus::WaitingFeedback]],
    'next step' => [['next_step' => 'Contact recruiter']],
    'next action date' => [['next_action_at' => '2026-11-26']],
    'removed next action date' => [['next_action_at' => null]],
]);

test('it preserves technical assessment ownership when follow up values remain unchanged', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessmentId = $application->follow_up_technical_assessment_id;

    $application->forceFill([
        'status' => ApplicationStatus::TechnicalTest,
        'next_step' => ApplicationStatus::TechnicalTest->nextStep(),
        'next_action_at' => '2026-11-25',
    ])->save();

    expect($application->refresh()->follow_up_technical_assessment_id)->toBe($assessmentId);
});

test('it preserves technical assessment ownership when automatically moving to waiting feedback', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessment = $application->technicalAssessments()->sole();

    $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::WaitingFeedback->nextStep(),
        null,
    );

    expect($application->refresh()->follow_up_technical_assessment_id)->toBe($assessment->getKey())
        ->and($application->status)->toBe(ApplicationStatus::WaitingFeedback)
        ->and($application->next_action_at)->toBeNull();
});

test('it clears technical assessment ownership and pending actions when reaching a final status', function (ApplicationStatus $status) {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $application->forceFill(['status' => $status])->save();

    expect($application->refresh()->follow_up_technical_assessment_id)->toBeNull()
        ->and($application->next_step)->toBeNull()
        ->and($application->next_action_at)->toBeNull();
})->with([ApplicationStatus::Rejected, ApplicationStatus::Hired]);

test('it supports explicitly clearing technical assessment follow up ownership', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $originalStatus = $application->status;
    $originalNextStep = $application->next_step;
    $originalNextActionAt = $application->next_action_at?->toDateString();
    $application->load('followUpTechnicalAssessment');

    $application->clearTechnicalAssessmentFollowUp();

    expect($application->follow_up_technical_assessment_id)->toBeNull()
        ->and($application->relationLoaded('followUpTechnicalAssessment'))->toBeFalse()
        ->and($application->fresh()->follow_up_technical_assessment_id)->not->toBeNull();

    $application->save();

    expect($application->refresh()->hasAutomaticFollowUp())->toBeFalse()
        ->and($application->status)->toBe($originalStatus)
        ->and($application->next_step)->toBe($originalNextStep)
        ->and($application->next_action_at?->toDateString())->toBe($originalNextActionAt);
});

test('it clears automatic follow up regardless of owner type', function (string $owner) {
    $application = $owner === 'interview'
        ? createApplicationWithInterviewFollowUp()
        : createApplicationWithTechnicalAssessmentFollowUp();
    $application->load(['followUpInterview', 'followUpTechnicalAssessment']);

    expect($application->hasAutomaticFollowUp())->toBeTrue();

    $application->clearAutomaticFollowUp();

    expect($application->hasAutomaticFollowUp())->toBeFalse()
        ->and($application->relationLoaded('followUpInterview'))->toBeFalse()
        ->and($application->relationLoaded('followUpTechnicalAssessment'))->toBeFalse();

    $application->save();

    expect($application->refresh()->hasAutomaticFollowUp())->toBeFalse();
})->with(['interview', 'technical assessment']);

test('it rejects assigning follow up ownership to a technical assessment from another application', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $otherApplication = JobApplication::query()->create([
        'company_id' => companyId('Foreign Technical Assessment Ownership Company'),
        'job_title' => 'Frontend Developer',
        'status' => ApplicationStatus::Responded,
    ]);
    $assessment = createJobApplicationTechnicalAssessment($otherApplication);
    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::TechnicalTest->nextStep(),
        '2026-11-25',
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())->toBe($originalAttributes);

    expect(fn () => $application->forceFill([
        'follow_up_technical_assessment_id' => $assessment->getKey(),
    ])->save())->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())->toBe($originalAttributes);
});

test('it rejects assigning follow up ownership to an unsaved technical assessment', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessment = $application->technicalAssessments()->make();
    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::TechnicalTest,
        ApplicationStatus::TechnicalTest->nextStep(),
        '2026-11-25',
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())->toBe($originalAttributes);
});

test('it rejects automatic technical assessment follow up for unsupported application statuses', function (ApplicationStatus $status) {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessment = $application->technicalAssessments()->sole();
    $originalAttributes = $application->getAttributes();

    expect(fn () => $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        $status,
        null,
        null,
    ))->toThrow(ValidationException::class);

    expect($application->refresh()->getAttributes())->toBe($originalAttributes);
})->with([
    ApplicationStatus::Pending,
    ApplicationStatus::Sent,
    ApplicationStatus::Responded,
    ApplicationStatus::Interview,
    ApplicationStatus::Paused,
    ApplicationStatus::Rejected,
    ApplicationStatus::Hired,
    ApplicationStatus::FollowUpSent,
]);

test('it clears technical assessment ownership when the owning assessment is deleted', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessment = $application->technicalAssessments()->sole();
    $originalStatus = $application->status;
    $originalNextStep = $application->next_step;
    $originalNextActionAt = $application->next_action_at?->toDateString();

    TechnicalAssessment::destroy($assessment->getKey());

    expect($application->refresh()->follow_up_technical_assessment_id)->toBeNull()
        ->and($application->status)->toBe($originalStatus)
        ->and($application->next_step)->toBe($originalNextStep)
        ->and($application->next_action_at?->toDateString())->toBe($originalNextActionAt);
});

test('it restores manual technical assessment follow up handling after automatic persistence fails', function () {
    $application = createApplicationWithTechnicalAssessmentFollowUp();
    $assessment = $application->technicalAssessments()->sole();
    $originalAttributes = $application->getAttributes();

    JobApplication::updating(function (JobApplication $record) use ($application): void {
        if ($record->getKey() === $application->getKey() && $record->status === ApplicationStatus::WaitingFeedback) {
            throw new RuntimeException('Simulated technical assessment follow up persistence failure.');
        }
    });

    expect(fn () => $application->saveTechnicalAssessmentFollowUp(
        $assessment,
        ApplicationStatus::WaitingFeedback,
        ApplicationStatus::WaitingFeedback->nextStep(),
        null,
    ))->toThrow(RuntimeException::class, 'Simulated technical assessment follow up persistence failure.');

    expect($application->refresh()->getAttributes())->toBe($originalAttributes);

    $application->forceFill([
        'next_step' => 'Manual follow up after failure',
        'next_action_at' => '2026-11-26',
    ])->save();

    expect($application->refresh()->hasAutomaticFollowUp())->toBeFalse()
        ->and($application->next_step)->toBe('Manual follow up after failure');
});
