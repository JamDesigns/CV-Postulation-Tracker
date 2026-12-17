<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Services\LegacyApplicationStatusResolver;
use Illuminate\Console\Command;

class AuditLegacyApplicationStatuses extends Command
{
    protected $signature = 'applications:audit-legacy-statuses';

    protected $description = 'Audit applications with legacy statuses without modifying stored data';

    public function handle(LegacyApplicationStatusResolver $resolver): int
    {
        $applications = JobApplication::query()
            ->with('company')
            ->where('status', ApplicationStatus::FollowUpSent->value)
            ->orderBy('id')
            ->get();

        if ($applications->isEmpty()) {
            $this->info('No applications with legacy statuses found.');

            return self::SUCCESS;
        }

        $rows = [];
        $distribution = [];
        $resolved = 0;
        $unresolved = 0;

        foreach ($applications as $application) {
            $status = $resolver->resolve($application);

            if ($status === null) {
                $unresolved++;
            } else {
                $resolved++;

                $distribution[$status->value] =
                    ($distribution[$status->value] ?? 0) + 1;
            }

            $rows[] = [
                $application->getKey(),
                $application->company?->name ?? '-',
                $application->job_title,
                $application->status->value,
                $status?->value ?? '-',
                $status === null
                    ? 'Manual review required'
                    : 'Resolved',
            ];
        }

        $this->table([
            'ID',
            'Company',
            'Job title',
            'Current status',
            'Proposed status',
            'Resolution',
        ], $rows);

        $this->newLine();
        $this->info('Audit summary');

        $this->table([
            'Metric',
            'Total',
        ], [
            ['Legacy applications', $applications->count()],
            ['Resolved', $resolved],
            ['Manual review required', $unresolved],
        ]);

        if ($distribution !== []) {
            ksort($distribution);

            $distributionRows = [];

            foreach ($distribution as $status => $count) {
                $distributionRows[] = [$status, $count];
            }

            $this->newLine();
            $this->info('Proposed status distribution');

            $this->table([
                'Status',
                'Applications',
            ], $distributionRows);
        }

        if ($unresolved > 0) {
            $this->newLine();
            $this->warn(
                'Some applications require manual review before migration.'
            );
        }

        $this->newLine();
        $this->info('Audit completed. No data has been modified.');

        return self::SUCCESS;
    }
}
