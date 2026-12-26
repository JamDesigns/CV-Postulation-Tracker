<?php

namespace App\Filament\Resources\TechnicalAssessments\Pages;

use App\Filament\Resources\TechnicalAssessments\TechnicalAssessmentResource;
use App\Models\JobApplication;
use App\Services\TechnicalAssessmentLifecycleService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateTechnicalAssessment extends CreateRecord
{
    protected static string $resource = TechnicalAssessmentResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $jobApplication = JobApplication::query()
                ->find($data['job_application_id'] ?? null);

            if ($jobApplication === null) {
                throw ValidationException::withMessages([
                    'job_application_id' => __('validation.exists', [
                        'attribute' => __('technical-assessments.fields.job_application_id'),
                    ]),
                ]);
            }

            unset($data['job_application_id']);

            return app(TechnicalAssessmentLifecycleService::class)
                ->register($jobApplication, $data);
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title(
                    __('technical-assessments.notifications.lifecycle_error'),
                )
                ->body($exception->getMessage())
                ->persistent()
                ->send();

            throw $exception;
        }
    }
}
