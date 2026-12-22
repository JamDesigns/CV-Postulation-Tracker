<?php

namespace App\Filament\Resources\Interviews\Pages;

use App\Filament\Resources\Interviews\InterviewResource;
use App\Models\JobApplication;
use App\Services\InterviewLifecycleService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateInterview extends CreateRecord
{
    protected static string $resource = InterviewResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $jobApplication = JobApplication::query()
                ->find($data['job_application_id'] ?? null);

            if ($jobApplication === null) {
                throw ValidationException::withMessages([
                    'job_application_id' => __('validation.exists', [
                        'attribute' => __('interviews.fields.job_application_id'),
                    ]),
                ]);
            }

            unset($data['job_application_id']);

            return app(InterviewLifecycleService::class)
                ->register($jobApplication, $data);
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title(
                    __('interviews.notifications.lifecycle_error'),
                )
                ->body($exception->getMessage())
                ->persistent()
                ->send();

            throw $exception;
        }
    }
}
