<?php

namespace App\Filament\Resources\TechnicalAssessments\Pages;

use App\Filament\Resources\TechnicalAssessments\TechnicalAssessmentResource;
use App\Models\TechnicalAssessment;
use App\Services\TechnicalAssessmentLifecycleService;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditTechnicalAssessment extends EditRecord
{
    protected static string $resource = TechnicalAssessmentResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->databaseTransaction(),
        ];
    }

    protected function handleRecordUpdate(
        Model $record,
        array $data,
    ): Model {
        /** @var TechnicalAssessment $record */
        try {
            return app(TechnicalAssessmentLifecycleService::class)
                ->updateDetails($record, $data);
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
