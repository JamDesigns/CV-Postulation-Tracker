<?php

namespace App\Filament\Resources\JobApplications\RelationManagers;

use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\Interviews\Actions\InterviewLifecycleActions;
use App\Filament\Resources\Interviews\InterviewResource;
use App\Filament\Resources\Interviews\Schemas\InterviewForm;
use App\Filament\Resources\JobApplications\Pages\ViewJobApplication;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Services\InterviewLifecycleService;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class InterviewsRelationManager extends RelationManager
{
    protected static string $relationship = 'interviews';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('interviews.plural_model_label');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(InterviewForm::components(false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('interviews.model_label'))
            ->pluralModelLabel(__('interviews.plural_model_label'))
            ->heading(__('interviews.plural_model_label'))
            ->emptyStateHeading(__('interviews.empty.heading'))
            ->emptyStateDescription(__('interviews.empty.description'))
            ->columns([
                TextColumn::make('scheduling_type')
                    ->label(__('interviews.fields.scheduling_type'))
                    ->formatStateUsing(fn (InterviewSchedulingType|string|null $state): ?string => $state instanceof InterviewSchedulingType
                            ? $state->label()
                            : InterviewSchedulingType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable()
                    ->wrapHeader()
                    ->placeholder('-'),

                TextColumn::make('interview_at')
                    ->label(__('interviews.fields.interview_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader()
                    ->placeholder('-'),

                TextColumn::make('deadline_at')
                    ->label(__('interviews.fields.deadline_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader()
                    ->placeholder('-'),

                TextColumn::make('interview_type')
                    ->label(__('interviews.fields.interview_type'))
                    ->formatStateUsing(fn (InterviewType|string|null $state): ?string => $state instanceof InterviewType
                            ? $state->label()
                            : InterviewType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable(),

                TextColumn::make('interview_modality')
                    ->label(__('interviews.fields.interview_modality'))
                    ->formatStateUsing(fn (InterviewModality|string|null $state): ?string => $state instanceof InterviewModality
                            ? $state->label()
                            : InterviewModality::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('status')
                    ->label(__('interviews.fields.status'))
                    ->formatStateUsing(fn (InterviewStatus|string|null $state): ?string => $state instanceof InterviewStatus
                            ? $state->label()
                            : InterviewStatus::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewStatus|string|null $state): string => $state instanceof InterviewStatus
                            ? $state->color()
                            : InterviewStatus::tryFrom($state ?? '')?->color() ?? 'gray')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('result')
                    ->label(__('interviews.fields.result'))
                    ->formatStateUsing(fn (InterviewResult|string|null $state): ?string => $state instanceof InterviewResult
                            ? $state->label()
                            : InterviewResult::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewResult|string|null $state): string => $state instanceof InterviewResult
                            ? $state->color()
                            : InterviewResult::tryFrom($state ?? '')?->color() ?? 'info')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('received_at')
                    ->label(__('interviews.fields.received_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('started_at')
                    ->label(__('interviews.fields.started_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('finished_at')
                    ->label(__('interviews.fields.finished_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('result_communicated_at')
                    ->label(__('interviews.fields.result_communicated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cancelled_at')
                    ->label(__('interviews.fields.cancelled_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('platform')
                    ->label(__('interviews.fields.platform'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                CreateAction::make()
                    ->databaseTransaction()
                    ->label(__('interviews.actions.create'))
                    ->modalHeading(__('interviews.actions.create'))
                    ->using(function (array $data): Interview {
                        /** @var JobApplication $jobApplication */
                        $jobApplication = $this->getOwnerRecord();

                        return $this->executeLifecycleOperation(
                            fn (): Interview => app(InterviewLifecycleService::class)
                                ->register($jobApplication, $data),
                        );
                    })
                    ->after(fn () => $this->refreshJobApplication()),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->url(fn (Interview $record): string => InterviewResource::getUrl(
                            'view',
                            ['record' => $record],
                        )),

                    EditAction::make()
                        ->databaseTransaction()
                        ->using(
                            fn (Interview $record, array $data): Interview => $this->executeLifecycleOperation(
                                fn (): Interview => app(InterviewLifecycleService::class)
                                    ->updateDetails($record, $data),
                            ),
                        )
                        ->after(fn () => $this->refreshJobApplication()),

                    ...InterviewLifecycleActions::make(
                        fn (Interview $interview) => $this->refreshJobApplication(),
                    ),

                    DeleteAction::make()
                        ->databaseTransaction()
                        ->after(fn () => $this->refreshJobApplication()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    private function executeLifecycleOperation(Closure $operation): Interview
    {
        try {
            return $operation();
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

    private function refreshJobApplication(): void
    {
        $this->getOwnerRecord()->refresh();

        $this->dispatch('job-application-updated')
            ->to(ViewJobApplication::class);
    }
}
