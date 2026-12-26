<?php

namespace App\Filament\Resources\TechnicalAssessments\Actions;

use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentType;
use App\Models\TechnicalAssessment;
use App\Services\TechnicalAssessmentLifecycleService;
use App\Services\TechnicalAssessmentTransitionService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class TechnicalAssessmentLifecycleActions
{
    /**
     * @return array<Action>
     */
    public static function make(?Closure $after = null): array
    {
        return [
            self::reschedule($after),
            self::changeDeadline($after),
            self::start($after),
            self::complete($after),
            self::waitForFeedback($after),
            self::registerResult($after),
            self::cancel($after),
            self::addComment($after),
        ];
    }

    public static function reschedule(?Closure $after = null): Action
    {
        return self::base(
            'rescheduleTechnicalAssessment',
            TechnicalAssessmentEventType::Rescheduled,
            'heroicon-o-calendar-days',
            'info',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => $record->test_type === TechnicalAssessmentType::Live
                    && app(TechnicalAssessmentTransitionService::class)
                        ->canReschedule($record->status),
            )
            ->schema([
                DateTimePicker::make('scheduled_at')
                    ->label(__('technical-assessments.fields.scheduled_at'))
                    ->default(fn (TechnicalAssessment $record) => $record->scheduled_at)
                    ->seconds(false)
                    ->required(),

                ...self::eventFields(),
            ])
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->reschedule(
                            $record,
                            $data['scheduled_at'],
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function changeDeadline(?Closure $after = null): Action
    {
        return self::base(
            'changeTechnicalAssessmentDeadline',
            TechnicalAssessmentEventType::DeadlineChanged,
            'heroicon-o-calendar-days',
            'info',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => $record->test_type === TechnicalAssessmentType::AtHome
                    && app(TechnicalAssessmentTransitionService::class)
                        ->canChangeDeadline($record->status),
            )
            ->schema([
                DateTimePicker::make('deadline_at')
                    ->label(__('technical-assessments.fields.deadline_at'))
                    ->default(fn (TechnicalAssessment $record) => $record->deadline_at)
                    ->seconds(false)
                    ->required(),

                ...self::eventFields(),
            ])
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->changeDeadline(
                            $record,
                            $data['deadline_at'],
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function start(?Closure $after = null): Action
    {
        return self::base(
            'startTechnicalAssessment',
            TechnicalAssessmentEventType::Started,
            'heroicon-o-play',
            'primary',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => app(TechnicalAssessmentTransitionService::class)
                    ->canStart($record->status),
            )
            ->schema(self::eventFields())
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->start(
                            $record,
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function complete(?Closure $after = null): Action
    {
        return self::base(
            'completeTechnicalAssessment',
            TechnicalAssessmentEventType::Completed,
            'heroicon-o-check-circle',
            'success',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => app(TechnicalAssessmentTransitionService::class)
                    ->canComplete($record->status),
            )
            ->schema(self::eventFields())
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->complete(
                            $record,
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function waitForFeedback(?Closure $after = null): Action
    {
        return self::base(
            'waitForTechnicalAssessmentFeedback',
            TechnicalAssessmentEventType::WaitingFeedback,
            'heroicon-o-clock',
            'warning',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => app(TechnicalAssessmentTransitionService::class)
                    ->canWaitForFeedback($record->status),
            )
            ->schema(self::eventFields())
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->waitForFeedback(
                            $record,
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function registerResult(?Closure $after = null): Action
    {
        return self::base(
            'registerTechnicalAssessmentResult',
            TechnicalAssessmentEventType::ResultReceived,
            'heroicon-o-clipboard-document-check',
            'success',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => app(TechnicalAssessmentTransitionService::class)
                    ->canRegisterResult($record->status),
            )
            ->schema([
                Select::make('result')
                    ->label(__('technical-assessments.fields.result'))
                    ->options(
                        collect(TechnicalAssessmentResult::cases())
                            ->filter(
                                fn (TechnicalAssessmentResult $result): bool => $result !== TechnicalAssessmentResult::Pending,
                            )
                            ->mapWithKeys(
                                fn (TechnicalAssessmentResult $result): array => [
                                    $result->value => $result->label(),
                                ],
                            )
                            ->all(),
                    )
                    ->required()
                    ->native(false),

                ...self::eventFields(),
            ])
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->registerResult(
                            $record,
                            TechnicalAssessmentResult::from($data['result']),
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function cancel(?Closure $after = null): Action
    {
        return self::base(
            'cancelTechnicalAssessment',
            TechnicalAssessmentEventType::Cancelled,
            'heroicon-o-x-circle',
            'danger',
        )
            ->visible(
                fn (TechnicalAssessment $record): bool => app(TechnicalAssessmentTransitionService::class)
                    ->canCancel($record->status),
            )
            ->modalDescription(
                __('technical-assessments.actions.cancel_description'),
            )
            ->schema(self::eventFields())
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->cancel(
                            $record,
                            $data['occurred_at'] ?? null,
                            $data['notes'] ?? null,
                        ),
                    $after,
                );
            });
    }

    public static function addComment(?Closure $after = null): Action
    {
        return self::base(
            'addTechnicalAssessmentComment',
            TechnicalAssessmentEventType::CommentAdded,
            'heroicon-o-chat-bubble-left-right',
            'gray',
        )
            ->schema(self::eventFields(notesRequired: true))
            ->action(function (TechnicalAssessment $record, array $data) use ($after): void {
                self::execute(
                    fn (): TechnicalAssessment => app(TechnicalAssessmentLifecycleService::class)
                        ->addComment(
                            $record,
                            $data['notes'],
                            $data['occurred_at'] ?? null,
                        ),
                    $after,
                );
            });
    }

    private static function base(
        string $name,
        TechnicalAssessmentEventType $type,
        string $icon,
        string $color,
    ): Action {
        return Action::make($name)
            ->label(
                __("technical-assessments.actions.{$type->value}"),
            )
            ->modalHeading(
                __("technical-assessments.actions.{$type->value}"),
            )
            ->icon($icon)
            ->color($color)
            ->databaseTransaction()
            ->successNotificationTitle(
                __('technical-assessments.notifications.lifecycle_updated'),
            );
    }

    /**
     * @return array<DateTimePicker|Textarea>
     */
    private static function eventFields(
        bool $notesRequired = false,
    ): array {
        return [
            DateTimePicker::make('occurred_at')
                ->label(__('technical-assessments.fields.occurred_at'))
                ->helperText(
                    __('technical-assessments.helpers.occurred_at'),
                )
                ->maxDate(fn () => now())
                ->seconds(false),

            Textarea::make('notes')
                ->label(__('technical-assessments.fields.notes'))
                ->required($notesRequired)
                ->rows(3)
                ->autosize()
                ->extraInputAttributes([
                    'style' => 'max-height: 7rem;',
                ])
                ->columnSpanFull(),
        ];
    }

    private static function execute(
        Closure $operation,
        ?Closure $after,
    ): void {
        try {
            $assessment = $operation();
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

        if ($after !== null) {
            $after($assessment);
        }

        Notification::make()
            ->success()
            ->title(
                __('technical-assessments.notifications.lifecycle_updated'),
            )
            ->send();
    }
}
