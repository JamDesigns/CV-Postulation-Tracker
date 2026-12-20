<?php

use App\Enums\Currency;
use App\Models\JobApplication;
use App\Models\JobApplicationExchangeRate;
use App\Services\ExchangeRateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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

test('it normalizes the ECB rates against the source currency', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $snapshot = app(ExchangeRateService::class)->snapshot(Currency::USD);

    expect($snapshot)
        ->not->toBeNull()
        ->and($snapshot['date'])->toBe('2026-08-13')
        ->and($snapshot['rates']['EUR'])->toBe(0.8333333333)
        ->and($snapshot['rates']['USD'])->toBe(1.0)
        ->and($snapshot['rates']['GBP'])->toBe(0.6666666667);
});

test('it caches the latest ECB rates', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $service = app(ExchangeRateService::class);

    $service->snapshot(Currency::USD);
    $service->snapshot(Currency::GBP);

    Http::assertSentCount(1);
});

test('it returns null when the ECB request fails', function () {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response(status: 500),
    ]);

    expect(app(ExchangeRateService::class)->snapshot(Currency::USD))
        ->toBeNull();
});

test('it uses the stored historical rate for an existing application', function () {
    $jobApplication = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Test Company'),
            'job_title' => 'Full Stack Developer',
            'salary_min' => 42000,
            'currency' => Currency::USD,
        ]),
    );

    $jobApplication->exchangeRates()->create([
        'currency' => Currency::GBP,
        'rate' => 0.75,
        'rate_date' => '2026-08-13',
    ]);

    Http::preventStrayRequests();

    $rate = app(ExchangeRateService::class)->rateFor(
        $jobApplication,
        Currency::USD,
        Currency::GBP,
    );

    expect($rate)->toBe(0.75);

    Http::assertNothingSent();
});

test('it replaces the complete exchange rate snapshot', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $application = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Snapshot Replacement Company'),
            'job_title' => 'Backend Developer',
            'salary_min' => 42000,
            'currency' => Currency::USD,
        ]),
    );

    $originalRate = $application->exchangeRates()->create([
        'currency' => Currency::GBP,
        'rate' => 0.75,
        'rate_date' => '2026-08-12',
    ]);

    app(ExchangeRateService::class)->replaceSnapshot($application);

    $rates = $application->exchangeRates()->get()->keyBy(
        fn (JobApplicationExchangeRate $rate): string => $rate->currency->value,
    );

    expect($rates)->toHaveCount(3)
        ->and($originalRate->fresh())->toBeNull()
        ->and((float) $rates['EUR']->rate)->toBe(0.8333333333)
        ->and((float) $rates['USD']->rate)->toBe(1.0)
        ->and((float) $rates['GBP']->rate)->toBe(0.6666666667);

    foreach ($rates as $rate) {
        expect($rate->rate_date->toDateString())->toBe('2026-08-13');
    }
});

test('it restores the original snapshot when exchange rate replacement fails', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Snapshot Rollback Company'),
        'job_title' => 'Backend Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $originalRates = $application->exchangeRates()
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

    expect($originalRates)->toHaveCount(3);

    $createdRates = 0;

    JobApplicationExchangeRate::created(
        function (JobApplicationExchangeRate $rate) use ($application, &$createdRates): void {
            if ($rate->job_application_id !== $application->getKey()) {
                return;
            }

            $createdRates++;

            if ($createdRates === 2) {
                throw new RuntimeException(
                    'Simulated exchange rate replacement failure.',
                );
            }
        },
    );

    expect(fn () => app(ExchangeRateService::class)->replaceSnapshot($application))->toThrow(
        RuntimeException::class,
        'Simulated exchange rate replacement failure.',
    );

    expect($createdRates)->toBe(2)
        ->and(
            $application->exchangeRates()
                ->orderBy('id', 'asc')
                ->get()
                ->toArray(),
        )
        ->toBe($originalRates);
});

test('it restores the original snapshot when exchange rate persistence is cancelled', function () use ($ecbXml) {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response($ecbXml),
    ]);

    $application = JobApplication::query()->create([
        'company_id' => companyId('Snapshot Cancellation Company'),
        'job_title' => 'Backend Developer',
        'salary_min' => 42000,
        'currency' => Currency::USD,
    ]);

    $originalRates = $application->exchangeRates()
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

    expect($originalRates)->toHaveCount(3);

    $attemptedRates = 0;

    JobApplicationExchangeRate::creating(
        function (JobApplicationExchangeRate $rate) use ($application, &$attemptedRates): ?bool {
            if ($rate->job_application_id !== $application->getKey()) {
                return null;
            }

            $attemptedRates++;

            return $attemptedRates === 2 ? false : null;
        },
    );

    expect(fn () => app(ExchangeRateService::class)->replaceSnapshot($application))->toThrow(
        RuntimeException::class,
        'Exchange rate snapshot persistence was cancelled.',
    );

    expect($attemptedRates)->toBe(2)
        ->and(
            $application->exchangeRates()
                ->orderBy('id', 'asc')
                ->get()
                ->toArray(),
        )
        ->toBe($originalRates);
});

test('it preserves compatible historical rates when the ECB is unavailable', function () {
    Http::fake([
        'https://www.ecb.europa.eu/*' => Http::response(
            'Service unavailable',
            503,
        ),
    ]);

    $application = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Preserved Historical Snapshot Company'),
            'job_title' => 'Backend Developer',
            'salary_min' => 42000,
            'currency' => Currency::USD,
        ]),
    );

    $application->exchangeRates()->createMany([
        [
            'currency' => Currency::EUR,
            'rate' => 0.85,
            'rate_date' => '2026-08-12',
        ],
        [
            'currency' => Currency::USD,
            'rate' => 1.0,
            'rate_date' => '2026-08-12',
        ],
        [
            'currency' => Currency::GBP,
            'rate' => 0.75,
            'rate_date' => '2026-08-12',
        ],
    ]);

    $application->refresh();

    $originalRates = $application->exchangeRates()
        ->orderBy('id', 'asc')
        ->get()
        ->toArray();

    app(ExchangeRateService::class)->replaceSnapshot($application);

    expect($originalRates)->toHaveCount(3)
        ->and(
            $application->exchangeRates()
                ->orderBy('id', 'asc')
                ->get()
                ->toArray(),
        )
        ->toBe($originalRates);
});

test('it removes the exchange rate snapshot when the application has no salary', function () {
    Http::preventStrayRequests();

    $application = JobApplication::withoutEvents(
        fn (): JobApplication => JobApplication::query()->create([
            'company_id' => companyId('Removed Salary Snapshot Company'),
            'job_title' => 'Backend Developer',
            'salary_min' => 42000,
            'currency' => Currency::USD,
        ]),
    );

    $application->exchangeRates()->create([
        'currency' => Currency::EUR,
        'rate' => 0.85,
        'rate_date' => '2026-08-12',
    ]);

    expect($application->exchangeRates()->count('*'))->toBe(1);

    $application->forceFill([
        'salary_min' => null,
    ])->saveQuietly();

    app(ExchangeRateService::class)->replaceSnapshot($application);

    expect($application->exchangeRates()->count('*'))->toBe(0);

    Http::assertNothingSent();
});
