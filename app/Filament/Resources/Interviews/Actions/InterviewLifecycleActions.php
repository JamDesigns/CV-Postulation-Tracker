<?php

namespace App\Filament\Resources\Interviews\Actions;

use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Models\Interview;
use App\Services\InterviewLifecycleService;
use App\Services\InterviewTransitionService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class InterviewLifecycleActions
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
            'rescheduleInterview',
            InterviewEventType::Rescheduled,
            'heroicon-o-calendar-days',
            'info',
        )
            ->visible(
                fn (Interview $record): bool => $record->scheduling_type === InterviewSchedulingType::Scheduled
                    && app(InterviewTransitionService::class)
                        ->canReschedule($record->status),
            )
            ->schema([
                DateTimePicker::make('interview_at')
                    ->label(__('interviews.fields.interview_at'))
                    ->default(fn (Interview $record) => $record->interview_at)
                    ->seconds(false)
                    ->required(),

                ...self::eventFields(),
            ])
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
                        ->reschedule(
                            $record,
                            $data['interview_at'],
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
            'changeInterviewDeadline',
            InterviewEventType::DeadlineChanged,
            'heroicon-o-calendar-days',
            'info',
        )
            ->visible(
                fn (Interview $record): bool => $record->scheduling_type === InterviewSchedulingType::Asynchronous
                    && app(InterviewTransitionService::class)
                        ->canChangeDeadline($record->status),
            )
            ->schema([
                DateTimePicker::make('deadline_at')
                    ->label(__('interviews.fields.deadline_at'))
                    ->default(fn (Interview $record) => $record->deadline_at)
                    ->seconds(false)
                    ->required(),

                ...self::eventFields(),
            ])
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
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
            'startInterview',
            InterviewEventType::Started,
            'heroicon-o-play',
            'primary',
        )
            ->visible(
                fn (Interview $record): bool => app(InterviewTransitionService::class)
                    ->canStart($record->status),
            )
            ->schema(self::eventFields())
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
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
            'completeInterview',
            InterviewEventType::Completed,
            'heroicon-o-check-circle',
            'success',
        )
            ->visible(
                fn (Interview $record): bool => app(InterviewTransitionService::class)
                    ->canComplete($record->status),
            )
            ->schema(self::eventFields())
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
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
            'waitForInterviewFeedback',
            InterviewEventType::WaitingFeedback,
            'heroicon-o-clock',
            'warning',
        )
            ->visible(
                fn (Interview $record): bool => app(InterviewTransitionService::class)
                    ->canWaitForFeedback($record->status),
            )
            ->schema(self::eventFields())
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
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
            'registerInterviewResult',
            InterviewEventType::ResultReceived,
            'heroicon-o-clipboard-document-check',
            'success',
        )
            ->visible(
                fn (Interview $record): bool => app(InterviewTransitionService::class)
                    ->canRegisterResult($record->status),
            )
            ->schema([
                Select::make('result')
                    ->label(__('interviews.fields.result'))
                    ->options(
                        collect(InterviewResult::cases())
                            ->filter(
                                fn (InterviewResult $result): bool => $result->isFinal(),
                            )
                            ->mapWithKeys(
                                fn (InterviewResult $result): array => [
                                    $result->value => $result->label(),
                                ],
                            )
                            ->all(),
                    )
                    ->required()
                    ->native(false),

                ...self::eventFields(),
            ])
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
                        ->registerResult(
                            $record,
                            InterviewResult::from($data['result']),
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
            'cancelInterview',
            InterviewEventType::Cancelled,
            'heroicon-o-x-circle',
            'danger',
        )
            ->visible(
                fn (Interview $record): bool => app(InterviewTransitionService::class)
                    ->canCancel($record->status),
            )
            ->modalDescription(
                __('interviews.actions.cancel_description'),
            )
            ->schema(self::eventFields())
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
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
            'addInterviewComment',
            InterviewEventType::CommentAdded,
            'heroicon-o-chat-bubble-left-right',
            'gray',
        )
            ->schema(self::eventFields(notesRequired: true))
            ->action(function (Interview $record, array $data) use ($after): void {
                self::execute(
                    fn (): Interview => app(InterviewLifecycleService::class)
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
        InterviewEventType $type,
        string $icon,
        string $color,
    ): Action {
        return Action::make($name)
            ->label(
                __("interviews.actions.{$type->value}"),
            )
            ->modalHeading(
                __("interviews.actions.{$type->value}"),
            )
            ->icon($icon)
            ->color($color)
            ->databaseTransaction()
            ->successNotificationTitle(
                __('interviews.notifications.lifecycle_updated'),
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
                ->label(__('interviews.fields.occurred_at'))
                ->helperText(
                    __('interviews.helpers.occurred_at'),
                )
                ->maxDate(fn () => now())
                ->seconds(false),

            Textarea::make('notes')
                ->label(__('interviews.fields.notes'))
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
            $interview = $operation();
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

        if ($after !== null) {
            $after($interview);
        }

        Notification::make()
            ->success()
            ->title(
                __('interviews.notifications.lifecycle_updated'),
            )
            ->send();
    }
}
