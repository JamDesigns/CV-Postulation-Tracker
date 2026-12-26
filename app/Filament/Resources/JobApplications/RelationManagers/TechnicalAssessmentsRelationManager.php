<?php

namespace App\Filament\Resources\JobApplications\RelationManagers;

use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Filament\Resources\JobApplications\Pages\ViewJobApplication;
use App\Filament\Resources\TechnicalAssessments\Actions\TechnicalAssessmentLifecycleActions;
use App\Filament\Resources\TechnicalAssessments\Schemas\TechnicalAssessmentForm;
use App\Filament\Resources\TechnicalAssessments\Schemas\TechnicalAssessmentInfolist;
use App\Filament\Resources\TechnicalAssessments\TechnicalAssessmentResource;
use App\Models\JobApplication;
use App\Models\TechnicalAssessment;
use App\Services\TechnicalAssessmentLifecycleService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TechnicalAssessmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'technicalAssessments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('technical-assessments.plural_model_label');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(TechnicalAssessmentForm::components(false));
    }

    public function infolist(Schema $schema): Schema
    {
        return TechnicalAssessmentInfolist::configure($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('technical-assessments.model_label'))
            ->pluralModelLabel(__('technical-assessments.plural_model_label'))
            ->heading(__('technical-assessments.plural_model_label'))
            ->emptyStateHeading(__('technical-assessments.empty.heading'))
            ->emptyStateDescription(__('technical-assessments.empty.description'))
            ->columns([
                TextColumn::make('test_type')
                    ->label(__('technical-assessments.fields.test_type'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentType|string|null $state): ?string => $state instanceof TechnicalAssessmentType
                            ? $state->label()
                            : TechnicalAssessmentType::tryFrom($state ?? '')?->label(),
                    )
                    ->badge()
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('technical-assessments.fields.status'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentStatus|string|null $state): ?string => $state instanceof TechnicalAssessmentStatus
                            ? $state->label()
                            : TechnicalAssessmentStatus::tryFrom($state ?? '')?->label(),
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentStatus|string|null $state): string => $state instanceof TechnicalAssessmentStatus
                            ? $state->color()
                            : TechnicalAssessmentStatus::tryFrom($state ?? '')?->color() ?? 'info',
                    )
                    ->sortable(),

                TextColumn::make('result')
                    ->label(__('technical-assessments.fields.result'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentResult|string|null $state): ?string => $state instanceof TechnicalAssessmentResult
                            ? $state->label()
                            : TechnicalAssessmentResult::tryFrom($state ?? '')?->label(),
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentResult|string|null $state): string => $state instanceof TechnicalAssessmentResult
                            ? $state->color()
                            : TechnicalAssessmentResult::tryFrom($state ?? '')?->color() ?? 'info',
                    ),

                TextColumn::make('scheduled_at')
                    ->label(__('technical-assessments.fields.scheduled_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('deadline_at')
                    ->label(__('technical-assessments.fields.deadline_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('received_at')
                    ->label(__('technical-assessments.fields.received_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('started_at')
                    ->label(__('technical-assessments.fields.started_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('finished_at')
                    ->label(__('technical-assessments.fields.finished_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('result_communicated_at')
                    ->label(__('technical-assessments.fields.result_communicated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cancelled_at')
                    ->label(__('technical-assessments.fields.cancelled_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                CreateAction::make()
                    ->databaseTransaction()
                    ->label(__('technical-assessments.actions.create'))
                    ->modalHeading(__('technical-assessments.actions.create'))
                    ->using(function (array $data): TechnicalAssessment {
                        /** @var JobApplication $jobApplication */
                        $jobApplication = $this->getOwnerRecord();

                        return $this->executeLifecycleOperation(
                            fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                                ->register($jobApplication, $data),
                        );
                    })
                    ->after(fn () => $this->refreshJobApplication()),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->modalHeading(__('technical-assessments.actions.view')),

                    Action::make('openDetails')
                        ->label(__('technical-assessments.actions.open_details'))
                        ->icon(Heroicon::ArrowTopRightOnSquare)
                        ->url(
                            fn (TechnicalAssessment $record): string => TechnicalAssessmentResource::getUrl(
                                'view',
                                ['record' => $record],
                            ),
                        ),

                    EditAction::make()
                        ->databaseTransaction()
                        ->using(
                            fn (TechnicalAssessment $record, array $data): TechnicalAssessment => $this->executeLifecycleOperation(
                                fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                                    ->updateDetails($record, $data),
                            ),
                        )
                        ->after(fn () => $this->refreshJobApplication()),

                    ...TechnicalAssessmentLifecycleActions::make(
                        fn (TechnicalAssessment $assessment) => $this->refreshJobApplication(),
                    ),

                    DeleteAction::make()
                        ->databaseTransaction()
                        ->after(fn () => $this->refreshJobApplication()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    private function executeLifecycleOperation(Closure $operation): TechnicalAssessment
    {
        try {
            return $operation();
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

    private function refreshJobApplication(): void
    {
        $this->getOwnerRecord()->refresh();

        $this->dispatch('job-application-updated')
            ->to(ViewJobApplication::class);
    }
}
