<?php

namespace App\Filament\Resources\Interviews\Pages;

use App\Filament\Resources\Interviews\Actions\InterviewLifecycleActions;
use App\Filament\Resources\Interviews\InterviewResource;
use App\Models\Interview;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewInterview extends ViewRecord
{
    protected static string $resource = InterviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(
                InterviewLifecycleActions::make(
                    function (Interview $interview): void {
                        $this->getRecord()->refresh();

                        $this->dispatch('$refresh');
                    },
                ),
            )
                ->label(__('interviews.actions.lifecycle'))
                ->icon('heroicon-o-ellipsis-vertical')
                ->button(),

            EditAction::make(),
        ];
    }

    public function getTitle(): string
    {
        $jobApplication = $this->getRecord()->jobApplication;

        $recordTitle = collect([
            $jobApplication?->company?->name,
            $jobApplication?->job_title,
        ])
            ->filter()
            ->implode(' — ');

        return __('actions.view').' '.$recordTitle;
    }
}
