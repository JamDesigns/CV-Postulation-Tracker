<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Services\LegacyApplicationStatusResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MigrateLegacyApplicationStatuses extends Command
{
    protected $signature = 'applications:migrate-legacy-statuses
                            {--apply : Apply the legacy status migration}';

    protected $description = 'Recover active application statuses from historical follow ups';

    public function handle(LegacyApplicationStatusResolver $resolver): int
    {
        if (! $this->option('apply')) {
            $this->warn('Migration requires the explicit --apply option.');

            $this->info(
                'Run applications:audit-legacy-statuses to review the proposed changes.'
            );

            return self::FAILURE;
        }

        try {
            return DB::transaction(function () use ($resolver): int {
                $applications = JobApplication::query()
                    ->where('status', ApplicationStatus::FollowUpSent->value)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();

                if ($applications->isEmpty()) {
                    $this->info('No applications with legacy statuses found.');

                    return self::SUCCESS;
                }

                $resolvedStatuses = [];
                $unresolvedIds = [];

                foreach ($applications as $application) {
                    $status = $resolver->resolve($application);

                    if ($status === null || $status->isLegacy()) {
                        $unresolvedIds[] = $application->getKey();

                        continue;
                    }

                    $resolvedStatuses[$application->getKey()] = $status;
                }

                if ($unresolvedIds !== []) {
                    $this->error(
                        'Migration cancelled. Some applications require manual review.'
                    );

                    $this->line(
                        'Unresolved application IDs: '.implode(', ', $unresolvedIds)
                    );

                    $this->info('No data has been modified.');

                    return self::FAILURE;
                }

                $distribution = [];

                foreach ($applications as $application) {
                    $status = $resolvedStatuses[$application->getKey()];

                    DB::table($application->getTable())
                        ->where(
                            $application->getKeyName(),
                            $application->getKey(),
                        )
                        ->update([
                            'status' => $status->value,
                        ]);

                    $distribution[$status->value] =
                        ($distribution[$status->value] ?? 0) + 1;
                }

                ksort($distribution);

                $rows = [];

                foreach ($distribution as $status => $count) {
                    $rows[] = [$status, $count];
                }

                $this->info('Migrated status distribution');

                $this->table([
                    'Status',
                    'Applications',
                ], $rows);

                $this->info(
                    sprintf(
                        '%d legacy applications migrated.',
                        $applications->count(),
                    )
                );

                return self::SUCCESS;
            });
        } catch (Throwable $exception) {
            report($exception);

            $this->error('Migration failed. All changes have been rolled back.');

            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
