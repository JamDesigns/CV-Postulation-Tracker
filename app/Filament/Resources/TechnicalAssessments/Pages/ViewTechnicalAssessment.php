<?php

namespace App\Filament\Resources\TechnicalAssessments\Pages;

use App\Filament\Resources\TechnicalAssessments\Actions\TechnicalAssessmentLifecycleActions;
use App\Filament\Resources\TechnicalAssessments\TechnicalAssessmentResource;
use App\Models\TechnicalAssessment;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTechnicalAssessment extends ViewRecord
{
    protected static string $resource = TechnicalAssessmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(
                TechnicalAssessmentLifecycleActions::make(
                    function (TechnicalAssessment $assessment): void {
                        $this->getRecord()->refresh();

                        $this->dispatch('$refresh');
                    },
                ),
            )
                ->label(__('technical-assessments.actions.lifecycle'))
                ->icon('heroicon-o-ellipsis-vertical')
                ->button(),

            EditAction::make(),
        ];
    }
}
