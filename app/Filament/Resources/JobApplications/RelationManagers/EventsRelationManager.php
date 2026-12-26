<?php

namespace App\Filament\Resources\JobApplications\RelationManagers;

use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\JobApplicationEventType;
use App\Filament\Resources\JobApplications\Pages\ViewJobApplication;
use App\Models\Contact;
use App\Models\JobApplicationEvent;
use App\Services\ApplicationTimelineService;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('job-application-events.navigation.label');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('type')
                    ->label(__('job-application-events.fields.type'))
                    ->options(fn (?JobApplicationEvent $record): array => self::manualEventTypeOptions($record))
                    ->default(JobApplicationEventType::ManualNote->value)
                    ->required()
                    ->autofocus()
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        if (! self::supportsCommunicationChannel($state)) {
                            $set('communication_channel', null);
                        }
                    }),

                DateTimePicker::make('occurred_at')
                    ->label(__('job-application-events.fields.occurred_at'))
                    ->default(now())
                    ->required()
                    ->rules([
                        function (): \Closure {
                            return function (string $attribute, mixed $value, \Closure $fail): void {
                                $createdAt = $this->getOwnerRecord()->created_at;

                                if (
                                    filled($value)
                                    && $createdAt !== null
                                    && Carbon::parse($value)->startOfDay()->lt($createdAt->startOfDay())
                                ) {
                                    $fail(__('job-application-events.validation.occurred_at_min_date'));
                                }
                            };
                        },
                    ])
                    ->seconds(false)
                    ->live()
                    ->afterStateUpdated(function (
                        Set $set,
                        $state,
                        ?JobApplicationEvent $record,
                    ): void {
                        if (blank($state)) {
                            $set('status_from', null);

                            return;
                        }

                        $timeline = app(ApplicationTimelineService::class);

                        $status = $timeline->resolveStatusFrom(
                            $this->getOwnerRecord(),
                            Carbon::parse($state),
                            excludedRecord: $record,
                        );

                        $set('status_from', $status?->value);
                    }),

                TextInput::make('title')
                    ->label(__('job-application-events.fields.title'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(
                        fn (Get $get): int => self::supportsCommunicationChannel($get('type'))
                            ? 1
                            : 2,
                    ),

                Select::make('communication_channel')
                    ->label(__('job-application-events.fields.communication_channel'))
                    ->options(CommunicationChannel::options())
                    ->visible(
                        fn (Get $get): bool => self::supportsCommunicationChannel($get('type')),
                    )
                    ->required(
                        fn (Get $get, ?JobApplicationEvent $record): bool => self::requiresCommunicationChannel(
                            $get('type'),
                            $record,
                        ),
                    )
                    ->validationMessages([
                        'required' => __('job-application-events.validation.communication_channel_required'),
                    ]),

                Select::make('contact_id')
                    ->label(__('contacts.model_label'))
                    ->relationship(
                        name: 'contact',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->whereHas(
                                'jobApplications',
                                fn (Builder $query): Builder => $query
                                    ->whereKey($this->getOwnerRecord()->getKey()),
                            ),
                    )
                    ->getOptionLabelFromRecordUsing(
                        fn (Contact $record): string => $record->display_name,
                    )
                    ->searchable([
                        'name',
                        'organization',
                        'email',
                        'url',
                    ])
                    ->preload()
                    ->nullable(),

                DatePicker::make('next_action_at')
                    ->label(__('job-application-events.fields.next_action_at')),

                Select::make('status_from')
                    ->label(__('job-application-events.fields.status_from'))
                    ->options(ApplicationStatus::options())
                    ->default(function (Get $get): ?string {
                        $occurredAt = $get('occurred_at');

                        if (blank($occurredAt)) {
                            return null;
                        }

                        $timeline = app(ApplicationTimelineService::class);

                        return $timeline->resolveStatusFrom(
                            $this->getOwnerRecord(),
                            Carbon::parse($occurredAt),
                        )?->value;
                    })
                    ->disabled()
                    ->dehydrated(),

                Select::make('status_to')
                    ->label(__('job-application-events.fields.status_to'))
                    ->options(fn (?JobApplicationEvent $record): array => $record?->status_to === ApplicationStatus::FollowUpSent
                            ? ApplicationStatus::options()
                            : ApplicationStatus::activeOptions()
                    )
                    ->disabled(fn (?JobApplicationEvent $record): bool => $record?->status_to === ApplicationStatus::FollowUpSent
                    )
                    ->nullable(),

                Textarea::make('body')
                    ->label(__('job-application-events.fields.body'))
                    ->rows(6)
                    ->extraAttributes([
                        'style' => 'max-height: 7rem; overflow-y: auto;',
                    ])
                    ->autosize()
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('job-application-events.model.label'))
            ->pluralModelLabel(__('job-application-events.model.plural_label'))
            ->heading(__('job-application-events.navigation.label'))
            ->emptyStateHeading(__('job-application-events.empty'))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label(__('job-application-events.fields.occurred_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader(),

                TextColumn::make('type')
                    ->label(__('job-application-events.fields.type'))
                    ->formatStateUsing(fn (JobApplicationEventType|string|null $state): ?string => $state instanceof JobApplicationEventType
                            ? $state->label()
                            : JobApplicationEventType::tryFrom((string) $state)?->label() ?? $state)
                    ->badge()
                    ->sortable(),

                TextColumn::make('communication_channel')
                    ->label(__('job-application-events.fields.communication_channel'))
                    ->formatStateUsing(
                        fn (CommunicationChannel|string|null $state): ?string => $state instanceof CommunicationChannel
                            ? $state->label()
                            : CommunicationChannel::tryFrom((string) $state)?->label(),
                    )
                    ->badge()
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('title')
                    ->label(__('job-application-events.fields.title'))
                    ->searchable()
                    ->wrap()
                    ->lineClamp(2),

                TextColumn::make('contact.display_name')
                    ->label(__('contacts.model_label'))
                    ->placeholder('-')
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('body')
                    ->label(__('job-application-events.fields.body'))
                    ->limit(80)
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('status_from')
                    ->label(__('job-application-events.fields.status_from'))
                    ->formatStateUsing(fn (ApplicationStatus|string|null $state): ?string => $state instanceof ApplicationStatus
                            ? $state->label()
                            : ApplicationStatus::tryFrom((string) $state)?->label() ?? $state)
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status_to')
                    ->label(__('job-application-events.fields.status_to'))
                    ->formatStateUsing(fn (ApplicationStatus|string|null $state): ?string => $state instanceof ApplicationStatus
                            ? $state->label()
                            : ApplicationStatus::tryFrom((string) $state)?->label() ?? $state)
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('next_action_at')
                    ->label(__('job-application-events.fields.next_action_at'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable()
                    ->wrapHeader(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->databaseTransaction()
                    ->label(__('job-application-events.actions.create'))
                    ->mutateDataUsing(function (array $data): array {
                        self::ensureManualEventType($data['type'] ?? null);

                        return $data;
                    })
                    ->after(fn () => $this
                        ->dispatch('job-application-updated')
                        ->to(ViewJobApplication::class)),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->modalHeading(__('job-application-events.actions.view')),
                    EditAction::make()
                        ->databaseTransaction()
                        ->visible(fn (JobApplicationEvent $record): bool => ! self::isProtectedEvent($record))
                        ->mutateDataUsing(function (array $data, JobApplicationEvent $record): array {
                            self::ensureEditableEvent($record);
                            self::ensureManualEventType($data['type'] ?? null);

                            return $data;
                        }),
                    DeleteAction::make()
                        ->databaseTransaction()
                        ->visible(fn (JobApplicationEvent $record): bool => ! self::isProtectedEvent($record))
                        ->before(fn (JobApplicationEvent $record) => self::ensureEditableEvent($record)),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(fn (JobApplicationEvent $record): bool => ! self::isProtectedEvent($record))
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->databaseTransaction()
                        ->using(function (Collection|LazyCollection $records): void {
                            foreach ($records as $record) {
                                self::ensureEditableEvent($record);
                            }

                            foreach ($records as $record) {
                                /** @var Model $record */
                                if (! $record->delete()) {
                                    throw new RuntimeException(
                                        'Bulk application event deletion was cancelled.',
                                    );
                                }
                            }
                        }),
                ]),
            ]);
    }

    private static function manualEventTypeOptions(?JobApplicationEvent $record): array
    {
        return collect(JobApplicationEventType::cases())
            ->filter(fn (JobApplicationEventType $type): bool => ! $type->isAutomaticallyManagedEvent()
                || $record?->type === $type)
            ->mapWithKeys(fn (JobApplicationEventType $type): array => [$type->value => $type->label()])
            ->all();
    }

    private static function isProtectedEvent(JobApplicationEvent $record): bool
    {
        return $record->type->isAutomaticallyManagedEvent();
    }

    private static function ensureEditableEvent(JobApplicationEvent $record): void
    {
        $record->refresh();

        if (self::isProtectedEvent($record)) {
            self::rejectProtectedEvent();
        }
    }

    private static function ensureManualEventType(JobApplicationEventType|string|null $type): void
    {
        if (self::resolveEventType($type)?->isAutomaticallyManagedEvent()) {
            self::rejectProtectedEvent();
        }
    }

    private static function rejectProtectedEvent(): never
    {
        $message = __('job-application-events.validation.event_managed_automatically');

        Notification::make()
            ->danger()
            ->title($message)
            ->persistent()
            ->send();

        throw ValidationException::withMessages(['type' => $message]);
    }

    private static function supportsCommunicationChannel(
        JobApplicationEventType|string|null $type,
    ): bool {
        return self::resolveEventType($type)?->supportsCommunicationChannel()
            ?? false;
    }

    private static function requiresCommunicationChannel(
        JobApplicationEventType|string|null $type,
        ?JobApplicationEvent $record,
    ): bool {
        $eventType = self::resolveEventType($type);

        if (! $eventType?->requiresCommunicationChannel()) {
            return false;
        }

        if (
            $record !== null
            && $record->exists
            && $record->type === $eventType
            && $record->communication_channel === null
        ) {
            return false;
        }

        return true;
    }

    private static function resolveEventType(
        JobApplicationEventType|string|null $type,
    ): ?JobApplicationEventType {
        if ($type instanceof JobApplicationEventType) {
            return $type;
        }

        return filled($type)
            ? JobApplicationEventType::tryFrom($type)
            : null;
    }
}
