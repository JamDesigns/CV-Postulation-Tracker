<?php

namespace App\Filament\Resources\JobApplications\Tables;

use App\Enums\ApplicationContactRole;
use App\Enums\ApplicationContactSource;
use App\Enums\ApplicationRejectionReason;
use App\Enums\ApplicationStatus;
use App\Enums\CommunicationChannel;
use App\Enums\Currency;
use App\Enums\InterviewModality;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewType;
use App\Enums\JobApplicationEventType;
use App\Enums\NextActionUrgency;
use App\Enums\SourceType;
use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentType;
use App\Enums\WorkMode;
use App\Filament\Resources\Contacts\Schemas\ContactForm;
use App\Models\Contact;
use App\Models\JobApplication;
use App\Models\JobApplicationContact;
use App\Services\ApplicationCommunicationService;
use App\Services\ApplicationTransitionService;
use App\Services\InterviewLifecycleService;
use App\Services\TechnicalAssessmentLifecycleService;
use App\Support\CurrencyFormatter;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class JobApplicationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company.name')
                    ->label(__('companies.model_label'))
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->lineClamp(3),

                TextColumn::make('job_title')
                    ->label(__('job-applications.fields.job_title'))
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->lineClamp(3)
                    ->limit(50),

                TextColumn::make('status')
                    ->label(__('job-applications.fields.status'))
                    ->formatStateUsing(fn (ApplicationStatus|string|null $state): ?string => $state instanceof ApplicationStatus
                            ? $state->label()
                            : ApplicationStatus::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (ApplicationStatus|string|null $state): string => $state instanceof ApplicationStatus
                            ? $state->color()
                            : ApplicationStatus::tryFrom($state ?? '')?->color() ?? 'info')
                    ->sortable(),

                TextColumn::make('sent_at')
                    ->label(__('job-applications.fields.sent_at'))
                    ->wrapHeader()
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('next_action_at')
                    ->label(__('job-applications.fields.next_action_at'))
                    ->wrapHeader()
                    ->date('d/m/Y')
                    ->badge()
                    ->color(fn (JobApplication $record): string => $record->nextActionUrgencyColor())
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('source')
                    ->label(__('job-applications.fields.source'))
                    ->formatStateUsing(fn (SourceType|string|null $state): ?string => $state instanceof SourceType
                            ? $state->label()
                            : SourceType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable()
                    ->toggleable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('work_mode')
                    ->label(__('job-applications.fields.work_mode'))
                    ->formatStateUsing(fn (WorkMode|string|null $state): ?string => $state instanceof WorkMode
                            ? $state->label()
                            : WorkMode::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable(),

                TextColumn::make('location')
                    ->label(__('job-applications.fields.location'))
                    ->searchable()
                    ->wrap()
                    ->lineClamp(2),

                TextColumn::make('salary')
                    ->label(__('job-applications.fields.salary'))
                    ->state(function (JobApplication $record): ?string {
                        if ($record->salary_min === null) {
                            return null;
                        }

                        $currency = $record->currency instanceof Currency
                            ? $record->currency
                            : Currency::tryFrom((string) $record->currency);

                        if ($currency === null) {
                            return $record->salary_max === null
                                ? (string) $record->salary_min
                                : "{$record->salary_min} - {$record->salary_max}";
                        }

                        $salaryMin = CurrencyFormatter::format(
                            $record->salary_min,
                            $currency,
                        );

                        if ($record->salary_max === null) {
                            return $salaryMin;
                        }

                        $salaryMax = CurrencyFormatter::format(
                            $record->salary_max,
                            $currency,
                        );

                        return "{$salaryMin} - {$salaryMax}";
                    })
                    ->wrap()
                    ->placeholder('-')
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('salary_min', $direction)),

                TextColumn::make('cvVersion.name')
                    ->label(__('job-applications.fields.cv_version_id'))
                    ->searchable()
                    ->wrap()
                    ->lineClamp(3)
                    ->limit(50)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cv_pdf_file')
                    ->label(__('cv-versions.fields.pdf_path'))
                    ->state(fn ($record): ?string => $record->cvVersion?->pdf_path ? $record->cvVersion->pdfFriendlyName() : null)
                    ->placeholder('-')
                    ->icon(fn ($record): ?Heroicon => $record->cvVersion?->pdf_path ? Heroicon::ArrowTopRightOnSquare : null)
                    ->iconColor('primary')
                    ->url(fn ($record): ?string => $record->cvVersion?->pdf_path ? route('filament.admin.cv-versions.pdf', $record->cvVersion) : null)
                    ->openUrlInNewTab()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cv_docx_file')
                    ->label(__('cv-versions.fields.docx_path'))
                    ->state(fn ($record): ?string => $record->cvVersion?->docx_path ? $record->cvVersion->docxFriendlyName() : null)
                    ->placeholder('-')
                    ->icon(fn ($record): ?Heroicon => $record->cvVersion?->docx_path ? Heroicon::ArrowDownTray : null)
                    ->iconColor('primary')
                    ->url(fn ($record): ?string => $record->cvVersion?->docx_path ? route('filament.admin.cv-versions.docx', $record->cvVersion) : null)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('job-applications.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('job-applications.fields.updated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('job-applications.fields.status'))
                    ->options(ApplicationStatus::activeOptions()),

                SelectFilter::make('rejection_reason')
                    ->label(__('job-applications.fields.rejection_reason'))
                    ->options(ApplicationRejectionReason::options()),

                SelectFilter::make('next_action_urgency')
                    ->label(__('job-applications.fields.next_action_urgency'))
                    ->options(NextActionUrgency::options())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return match ($value) {
                            NextActionUrgency::Overdue->value => $query->where('next_action_at', '<', today(), 'and'),
                            NextActionUrgency::Today->value => $query->whereDate('next_action_at', '=', today(), 'and'),
                            NextActionUrgency::Upcoming->value => $query->where('next_action_at', '>', today(), 'and'),
                            NextActionUrgency::NoDate->value => $query->whereNull('next_action_at', 'and'),
                            default => $query,
                        };
                    }),

                SelectFilter::make('source')
                    ->label(__('job-applications.fields.source'))
                    ->options(SourceType::options()),

                SelectFilter::make('work_mode')
                    ->label(__('job-applications.fields.work_mode'))
                    ->options(WorkMode::options()),

                TernaryFilter::make('dossier_sent')
                    ->label(__('job-applications.fields.dossier_sent')),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),

                    EditAction::make(),

                    Action::make('registerCommunication')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.register_communication'))
                        ->icon(Heroicon::ArrowsRightLeft)
                        ->color('primary')
                        ->schema(fn (JobApplication $record): array => [
                            Hidden::make('follow_up_snapshot')
                                ->default(fn (): string => app(ApplicationCommunicationService::class)->followUpSnapshot($record)),

                            Grid::make(2)
                                ->schema([
                                    Select::make('communication_type')
                                        ->label(__('job-applications.quick_actions.fields.communication_type'))
                                        ->options(fn (): array => app(ApplicationCommunicationService::class)->communicationTypeOptions())
                                        ->default(JobApplicationEventType::CommunicationReceived->value)
                                        ->autofocus()
                                        ->required(),

                                    Select::make('communication_channel')
                                        ->label(__('job-applications.quick_actions.fields.communication_channel'))
                                        ->options(CommunicationChannel::options())
                                        ->required(),

                                    DateTimePicker::make('occurred_at')
                                        ->label(__('job-application-events.fields.occurred_at'))
                                        ->helperText(__('job-applications.quick_actions.helpers.communication_occurred_at'))
                                        ->seconds(false)
                                        ->minDate(fn () => $record->created_at?->copy()->startOfDay())
                                        ->maxDate(fn () => now())
                                        ->live()
                                        ->afterStateUpdated(function (Get $get, Set $set) use ($record): void {
                                            if (! self::canUpdateCommunicationFollowUp($record, $get)) {
                                                $set('status_to', null);
                                            }
                                        }),

                                    Select::make('contact_id')
                                        ->label(__('contacts.model_label'))
                                        ->options(
                                            fn (): array => $record
                                                ->contacts()
                                                ->get()
                                                ->mapWithKeys(
                                                    fn (Contact $contact): array => [
                                                        $contact->getKey() => $contact->display_name,
                                                    ],
                                                )
                                                ->all(),
                                        )
                                        ->searchable()
                                        ->nullable()
                                        ->createOptionForm([
                                            ...ContactForm::components(),

                                            Section::make(__('contacts.sections.relationship'))
                                                ->schema([
                                                    Select::make('role')
                                                        ->label(__('contacts.fields.role'))
                                                        ->options(ApplicationContactRole::options()),

                                                    Select::make('source')
                                                        ->label(__('contacts.fields.source'))
                                                        ->options(ApplicationContactSource::options()),

                                                    Toggle::make('is_primary')
                                                        ->label(__('contacts.fields.is_primary'))
                                                        ->inline(false)
                                                        ->default(false),

                                                    Textarea::make('context')
                                                        ->label(__('contacts.fields.context'))
                                                        ->rows(3)
                                                        ->extraAttributes([
                                                            'style' => 'max-height: 7rem; overflow-y: auto;',
                                                        ])
                                                        ->autosize()
                                                        ->columnSpanFull(),
                                                ])
                                                ->columns(3)
                                                ->columnSpanFull(),
                                        ])
                                        ->createOptionUsing(
                                            fn (array $data): int => self::createAndAttachContact(
                                                $record,
                                                $data,
                                            ),
                                        ),
                                ])
                                ->columnSpanFull(),

                            Textarea::make('communication_detail')
                                ->label(__('job-applications.quick_actions.fields.communication_detail'))
                                ->required()
                                ->rows(6)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize()
                                ->columnSpanFull(),

                            Section::make(__('job-applications.quick_actions.sections.communication_follow_up'))
                                ->schema([
                                    Select::make('status_to')
                                        ->label(__('job-applications.quick_actions.fields.status_to'))
                                        ->placeholder(__('job-applications.quick_actions.helpers.communication_no_status_change'))
                                        ->options(fn (): array => app(ApplicationTransitionService::class)->communicationTransitionOptions($record->status))
                                        ->visible(fn (): bool => app(ApplicationTransitionService::class)->communicationTransitionOptions($record->status) !== [])
                                        ->nullable(),

                                    Textarea::make('next_step')
                                        ->label(__('job-applications.quick_actions.fields.next_step'))
                                        ->default(fn (): ?string => $record->next_step)
                                        ->rows(3)
                                        ->extraAttributes([
                                            'style' => 'max-height: 7rem; overflow-y: auto;',
                                        ])
                                        ->autosize(),

                                    DatePicker::make('next_action_at')
                                        ->label(__('job-applications.quick_actions.fields.next_action_at'))
                                        ->default(fn (): ?string => $record->next_action_at?->toDateString()),
                                ])
                                ->visible(fn (Get $get): bool => self::canUpdateCommunicationFollowUp($record, $get))
                                ->columnSpanFull(),
                        ])
                        ->modalSubmitAction(
                            fn (Action $action): Action => $action->color('primary'),
                        )
                        ->action(function (JobApplication $record, array $data): void {
                            try {
                                app(ApplicationCommunicationService::class)->register($record, $data);
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('markAsSent')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.mark_as_sent'))
                        ->icon(Heroicon::PaperAirplane)
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (JobApplication $record): bool => app(ApplicationTransitionService::class)
                            ->canMarkAsSent($record->status) && $record->cv_version_id !== null
                        )
                        ->action(function ($record): void {
                            try {
                                $record->refresh();

                                $previousStatus = $record->status;
                                app(ApplicationTransitionService::class)
                                    ->ensureCanMarkAsSent($previousStatus);

                                app(ApplicationTransitionService::class)
                                    ->ensureHasCvVersion($record->cv_version_id);

                                $locale = app()->getLocale();
                                $nextStep = __(
                                    'job-applications.quick_actions.next_steps.send_follow_up',
                                    [],
                                    $locale,
                                );
                                $nextActionAt = today()->addDays(7);

                                $record->clearAutomaticFollowUp();

                                $record->forceFill([
                                    'status' => ApplicationStatus::Sent->value,
                                    'sent_at' => today(),
                                    'next_step' => $nextStep,
                                    'next_action_at' => $nextActionAt,
                                ])->save();

                                self::createApplicationEvent(
                                    $record,
                                    JobApplicationEventType::ApplicationSent,
                                    __(
                                        'job-application-events.types.application_sent',
                                        [],
                                        $locale,
                                    ),
                                    $nextStep,
                                    $previousStatus,
                                    ApplicationStatus::Sent,
                                    $nextActionAt,
                                );
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('registerInterview')
                        ->databaseTransaction()
                        ->label(__('interviews.actions.create'))
                        ->icon(Heroicon::OutlinedCalendarDays)
                        ->color('primary')
                        ->visible(fn (JobApplication $record): bool => self::canRegisterInterview($record))
                        ->schema([
                            Grid::make(2)
                                ->schema([
                                    Select::make('scheduling_type')
                                        ->label(__('interviews.fields.scheduling_type'))
                                        ->options(InterviewSchedulingType::options())
                                        ->default(InterviewSchedulingType::Scheduled->value)
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function (Set $set): void {
                                            $set('interview_at', null);
                                            $set('deadline_at', null);
                                        }),
                                    Select::make('interview_type')
                                        ->label(__('interviews.fields.interview_type'))
                                        ->options(InterviewType::options())
                                        ->default(InterviewType::Hr->value)
                                        ->required(),
                                    Select::make('interview_modality')
                                        ->label(__('interviews.fields.interview_modality'))
                                        ->options(InterviewModality::options())
                                        ->required(),
                                    DateTimePicker::make('received_at')
                                        ->label(__('interviews.fields.received_at'))
                                        ->helperText(__('interviews.helpers.received_at'))
                                        ->maxDate(now())
                                        ->seconds(false),
                                    DateTimePicker::make('interview_at')
                                        ->label(__('interviews.fields.interview_at'))
                                        ->visible(fn (Get $get): bool => $get('scheduling_type') === InterviewSchedulingType::Scheduled->value)
                                        ->required(fn (Get $get): bool => $get('scheduling_type') === InterviewSchedulingType::Scheduled->value)
                                        ->seconds(false),
                                    DateTimePicker::make('deadline_at')
                                        ->label(__('interviews.fields.deadline_at'))
                                        ->visible(fn (Get $get): bool => $get('scheduling_type') === InterviewSchedulingType::Asynchronous->value)
                                        ->required(fn (Get $get): bool => $get('scheduling_type') === InterviewSchedulingType::Asynchronous->value)
                                        ->seconds(false),
                                    TextInput::make('platform')
                                        ->label(__('interviews.fields.platform'))
                                        ->maxLength(255),
                                    TextInput::make('meeting_url')
                                        ->label(__('interviews.fields.meeting_url'))
                                        ->url()
                                        ->columnSpanFull(),
                                ]),
                            Textarea::make('notes')
                                ->label(__('interviews.fields.notes'))
                                ->rows(3)
                                ->autosize()
                                ->extraInputAttributes(['style' => 'max-height: 7rem;'])
                                ->columnSpanFull(),
                        ])
                        ->action(function (JobApplication $record, array $data): void {
                            try {
                                $record->refresh();

                                if (! self::canRegisterInterview($record)) {
                                    throw ValidationException::withMessages([
                                        'status' => __('interviews.validation.action_not_allowed'),
                                    ]);
                                }

                                app(InterviewLifecycleService::class)->register($record, $data);
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('registerTechnicalAssessment')
                        ->databaseTransaction()
                        ->label(__('technical-assessments.actions.create'))
                        ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                        ->color('primary')
                        ->visible(fn (JobApplication $record): bool => self::canRegisterTechnicalAssessment($record))
                        ->schema([
                            Grid::make(2)
                                ->schema([
                                    Select::make('test_type')
                                        ->label(__('technical-assessments.fields.test_type'))
                                        ->options(TechnicalAssessmentType::options())
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function (Set $set): void {
                                            $set('modality', null);
                                            $set('scheduled_at', null);
                                            $set('deadline_at', null);
                                        }),
                                    Select::make('modality')
                                        ->label(__('technical-assessments.fields.modality'))
                                        ->options(TechnicalAssessmentModality::options())
                                        ->visible(fn (Get $get): bool => $get('test_type') === TechnicalAssessmentType::Live->value)
                                        ->required(fn (Get $get): bool => $get('test_type') === TechnicalAssessmentType::Live->value),
                                    Select::make('direction')
                                        ->label(__('technical-assessments.fields.direction'))
                                        ->options(TechnicalAssessmentDirection::options())
                                        ->default(TechnicalAssessmentDirection::Received->value)
                                        ->required(),
                                    DateTimePicker::make('received_at')
                                        ->label(__('technical-assessments.fields.received_at'))
                                        ->helperText(__('technical-assessments.helpers.received_at'))
                                        ->maxDate(fn () => now())
                                        ->seconds(false),
                                    DateTimePicker::make('scheduled_at')
                                        ->label(__('technical-assessments.fields.scheduled_at'))
                                        ->visible(fn (Get $get): bool => $get('test_type') === TechnicalAssessmentType::Live->value)
                                        ->seconds(false),
                                    DateTimePicker::make('deadline_at')
                                        ->label(__('technical-assessments.fields.deadline_at'))
                                        ->visible(fn (Get $get): bool => $get('test_type') === TechnicalAssessmentType::AtHome->value)
                                        ->seconds(false),
                                    TextInput::make('source_url')
                                        ->label(__('technical-assessments.fields.source_url'))
                                        ->url()
                                        ->maxLength(2048),
                                    TextInput::make('delivery_url')
                                        ->label(__('technical-assessments.fields.delivery_url'))
                                        ->url()
                                        ->maxLength(2048),
                                ]),
                            Textarea::make('notes')
                                ->label(__('technical-assessments.fields.notes'))
                                ->rows(3)
                                ->autosize()
                                ->extraInputAttributes(['style' => 'max-height: 7rem;'])
                                ->columnSpanFull(),
                        ])
                        ->action(function (JobApplication $record, array $data): void {
                            try {
                                $record->refresh();

                                if (! self::canRegisterTechnicalAssessment($record)) {
                                    throw ValidationException::withMessages([
                                        'status' => __('technical-assessments.validation.action_not_allowed'),
                                    ]);
                                }

                                app(TechnicalAssessmentLifecycleService::class)->register($record, $data);
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('markAsTechnicalTest')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.mark_as_technical_test'))
                        ->icon(Heroicon::CodeBracketSquare)
                        ->color('primary')
                        ->schema([
                            Grid::make(2)
                                ->schema(fn (JobApplication $record): array => [
                                    Select::make('contact_id')
                                        ->label(__('contacts.model_label'))
                                        ->options(
                                            fn (JobApplication $record): array => $record
                                                ->contacts()
                                                ->get()
                                                ->mapWithKeys(
                                                    fn (Contact $contact): array => [
                                                        $contact->getKey() => $contact->display_name,
                                                    ],
                                                )
                                                ->all(),
                                        )
                                        ->default(
                                            fn (JobApplication $record): ?int => self::primaryContactId($record),
                                        )
                                        ->searchable()
                                        ->nullable()
                                        ->createOptionForm([
                                            ...ContactForm::components(),

                                            Section::make(__('contacts.sections.relationship'))
                                                ->schema([
                                                    Select::make('role')
                                                        ->label(__('contacts.fields.role'))
                                                        ->options(ApplicationContactRole::options()),

                                                    Select::make('source')
                                                        ->label(__('contacts.fields.source'))
                                                        ->options(ApplicationContactSource::options()),

                                                    Toggle::make('is_primary')
                                                        ->label(__('contacts.fields.is_primary'))
                                                        ->inline(false)
                                                        ->default(false),

                                                    Textarea::make('context')
                                                        ->label(__('contacts.fields.context'))
                                                        ->rows(3)
                                                        ->extraAttributes([
                                                            'style' => 'max-height: 7rem; overflow-y: auto;',
                                                        ])
                                                        ->autosize()
                                                        ->columnSpanFull(),
                                                ])
                                                ->columns(3)
                                                ->columnSpanFull(),
                                        ])
                                        ->createOptionUsing(
                                            fn (array $data): int => self::createAndAttachContact(
                                                $record,
                                                $data,
                                            ),
                                        ),

                                    Select::make('communication_channel')
                                        ->label(__('job-applications.quick_actions.fields.communication_channel'))
                                        ->options(CommunicationChannel::options())
                                        ->required(),
                                ])
                                ->columnSpanFull(),

                            Textarea::make('communication_detail')
                                ->label(__('job-applications.quick_actions.fields.communication_detail'))
                                ->required()
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize()
                                ->columnSpanFull(),

                            Textarea::make('next_step')
                                ->label(__('job-applications.quick_actions.fields.next_step'))
                                ->default(fn ($record): string => __(
                                    'job-applications.quick_actions.next_steps.complete_technical_test',
                                    [],
                                    app()->getLocale(),
                                ))
                                ->required()
                                ->rows(3)
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ])
                                ->autosize(),

                            DatePicker::make('next_action_at')
                                ->label(__('job-applications.quick_actions.fields.next_action_at'))
                                ->default(today()->addDays(7)),

                            Textarea::make('notes_to_append')
                                ->label(__('job-applications.quick_actions.fields.notes_to_append'))
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize(),
                        ])
                        ->visible(fn (JobApplication $record): bool => app(ApplicationTransitionService::class)
                            ->canMarkAsTechnicalTest($record->status)
                        )
                        ->modalSubmitAction(fn (Action $action): Action => $action->color('primary'))
                        ->action(function ($record, array $data): void {
                            try {
                                $record->refresh();

                                $previousStatus = $record->status;
                                app(ApplicationTransitionService::class)
                                    ->ensureCanMarkAsTechnicalTest($previousStatus);
                                $locale = app()->getLocale();

                                $nextStep = trim((string) ($data['next_step'] ?? ''));
                                $notes = trim((string) ($data['notes_to_append'] ?? ''));
                                $nextActionAt = $data['next_action_at'] ?? null;
                                $message = trim((string) $data['communication_detail']);
                                $communicationChannel = CommunicationChannel::from(
                                    $data['communication_channel'],
                                );

                                $contactId = $data['contact_id'] ?? null;

                                $record->clearAutomaticFollowUp();

                                $record->forceFill([
                                    'status' => ApplicationStatus::TechnicalTest->value,
                                    'next_step' => $nextStep,
                                    'next_action_at' => $nextActionAt,
                                ])->save();

                                self::createApplicationEvent(
                                    $record,
                                    JobApplicationEventType::TechnicalTest,
                                    __(
                                        'job-application-events.types.technical_test',
                                        [],
                                        $locale,
                                    ),
                                    self::eventBody($message, $notes),
                                    $previousStatus,
                                    ApplicationStatus::TechnicalTest,
                                    $nextActionAt,
                                    $contactId,
                                    false,
                                    $communicationChannel,
                                );
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('pauseApplication')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.pause_application'))
                        ->icon(Heroicon::PauseCircle)
                        ->color('gray')
                        ->schema([
                            Textarea::make('next_step')
                                ->label(__('job-applications.quick_actions.fields.next_step'))
                                ->default(fn ($record): string => __(
                                    'job-applications.quick_actions.next_steps.review_paused_application',
                                    [],
                                    app()->getLocale(),
                                ))
                                ->required()
                                ->rows(3)
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ])
                                ->autosize(),

                            DatePicker::make('next_action_at')
                                ->label(__('job-applications.quick_actions.fields.next_action_at')),

                            Textarea::make('notes_to_append')
                                ->label(__('job-applications.quick_actions.fields.notes_to_append'))
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize(),
                        ])
                        ->visible(fn (JobApplication $record): bool => app(ApplicationTransitionService::class)->canTransition(
                            $record->status,
                            ApplicationStatus::Paused,
                        )
                        )
                        ->modalSubmitAction(fn (Action $action): Action => $action->color('primary'))
                        ->action(function ($record, array $data): void {
                            try {
                                $record->refresh();

                                $previousStatus = $record->status;
                                app(ApplicationTransitionService::class)->ensureCanTransition(
                                    $previousStatus,
                                    ApplicationStatus::Paused,
                                );
                                $locale = app()->getLocale();

                                $nextStep = trim((string) ($data['next_step'] ?? ''));
                                $notes = trim((string) ($data['notes_to_append'] ?? ''));
                                $nextActionAt = $data['next_action_at'] ?? null;

                                $record->clearAutomaticFollowUp();

                                $record->forceFill([
                                    'status' => ApplicationStatus::Paused->value,
                                    'next_step' => $nextStep,
                                    'next_action_at' => $nextActionAt,
                                ])->save();

                                self::createApplicationEvent(
                                    $record,
                                    JobApplicationEventType::Paused,
                                    __(
                                        'job-application-events.types.paused',
                                        [],
                                        $locale,
                                    ),
                                    self::eventBody(null, $notes),
                                    $previousStatus,
                                    ApplicationStatus::Paused,
                                    $nextActionAt,
                                );
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('rejectApplication')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.reject_application'))
                        ->icon(Heroicon::XCircle)
                        ->color('danger')
                        ->schema([
                            Select::make('rejection_reason')
                                ->label(__('job-applications.fields.rejection_reason'))
                                ->options(ApplicationRejectionReason::options())
                                ->required(),

                            Textarea::make('notes_to_append')
                                ->label(__('job-applications.quick_actions.fields.notes_to_append'))
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize(),
                        ])
                        ->visible(fn (JobApplication $record): bool => app(ApplicationTransitionService::class)->canTransition(
                            $record->status,
                            ApplicationStatus::Rejected,
                        )
                        )
                        ->action(function ($record, array $data): void {
                            try {
                                $record->refresh();

                                $previousStatus = $record->status;
                                app(ApplicationTransitionService::class)->ensureCanTransition(
                                    $previousStatus,
                                    ApplicationStatus::Rejected,
                                );
                                $locale = app()->getLocale();
                                $notes = trim((string) ($data['notes_to_append'] ?? ''));

                                $record->clearAutomaticFollowUp();

                                $record->forceFill([
                                    'status' => ApplicationStatus::Rejected->value,
                                    'rejection_reason' => $data['rejection_reason'],
                                    'next_step' => null,
                                    'next_action_at' => null,
                                ])->save();

                                self::createApplicationEvent(
                                    $record,
                                    JobApplicationEventType::Rejected,
                                    __(
                                        'job-application-events.types.rejected',
                                        [],
                                        $locale,
                                    ),
                                    self::eventBody(null, $notes),
                                    $previousStatus,
                                    ApplicationStatus::Rejected,
                                    null,
                                );
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('markAsHired')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.mark_as_hired'))
                        ->icon(Heroicon::CheckCircle)
                        ->color('success')
                        ->schema([
                            Textarea::make('notes_to_append')
                                ->label(__('job-applications.quick_actions.fields.notes_to_append'))
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize(),
                        ])
                        ->visible(fn (JobApplication $record): bool => app(ApplicationTransitionService::class)->canTransition(
                            $record->status,
                            ApplicationStatus::Hired,
                        )
                        )
                        ->action(function ($record, array $data): void {
                            try {
                                $record->refresh();

                                $previousStatus = $record->status;
                                app(ApplicationTransitionService::class)->ensureCanTransition(
                                    $previousStatus,
                                    ApplicationStatus::Hired,
                                );
                                $locale = app()->getLocale();
                                $notes = trim((string) ($data['notes_to_append'] ?? ''));

                                $record->clearAutomaticFollowUp();

                                $record->forceFill([
                                    'status' => ApplicationStatus::Hired->value,
                                    'next_step' => null,
                                    'next_action_at' => null,
                                ])->save();

                                self::createApplicationEvent(
                                    $record,
                                    JobApplicationEventType::Hired,
                                    __(
                                        'job-application-events.types.hired',
                                        [],
                                        $locale,
                                    ),
                                    self::eventBody(null, $notes),
                                    $previousStatus,
                                    ApplicationStatus::Hired,
                                    null,
                                );
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    Action::make('reopenApplication')
                        ->databaseTransaction()
                        ->label(__('job-applications.actions.reopen_application'))
                        ->icon(Heroicon::ArrowPath)
                        ->color('primary')
                        ->schema([
                            Select::make('status_to')
                                ->label(__('job-applications.quick_actions.fields.status_to'))
                                ->options(fn (JobApplication $record): array => app(ApplicationTransitionService::class)
                                    ->reopenOptions($record->status)
                                )
                                ->default(ApplicationStatus::Sent->value)
                                ->required(),

                            Textarea::make('next_step')
                                ->label(__('job-applications.quick_actions.fields.next_step'))
                                ->default(fn ($record): string => __(
                                    'job-applications.quick_actions.next_steps.reopened_application',
                                    [],
                                    app()->getLocale(),
                                ))
                                ->required()
                                ->rows(3)
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ])
                                ->autosize(),

                            DatePicker::make('next_action_at')
                                ->label(__('job-applications.quick_actions.fields.next_action_at'))
                                ->default(today()->addDays(2)),

                            Textarea::make('notes_to_append')
                                ->label(__('job-applications.quick_actions.fields.notes_to_append'))
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->autosize(),
                        ])
                        ->visible(fn (JobApplication $record): bool => app(ApplicationTransitionService::class)
                            ->canReopen($record->status)
                        )
                        ->modalSubmitAction(fn (Action $action): Action => $action->color('primary'))
                        ->action(function ($record, array $data): void {
                            try {
                                $record->refresh();

                                $previousStatus = $record->status;
                                $locale = app()->getLocale();

                                $statusTo = $data['status_to'];
                                $destination = ApplicationStatus::from($statusTo);

                                app(ApplicationTransitionService::class)
                                    ->ensureCanReopenTo($previousStatus, $destination);
                                $nextStep = trim((string) ($data['next_step'] ?? ''));
                                $notes = trim((string) ($data['notes_to_append'] ?? ''));
                                $nextActionAt = $data['next_action_at'] ?? null;

                                $record->clearAutomaticFollowUp();

                                $record->forceFill([
                                    'status' => $statusTo,
                                    'next_step' => $nextStep,
                                    'next_action_at' => $nextActionAt,
                                ])->save();

                                self::createApplicationEvent(
                                    $record,
                                    JobApplicationEventType::Reopened,
                                    __(
                                        'job-application-events.types.reopened',
                                        [],
                                        $locale,
                                    ),
                                    self::eventBody(null, $notes),
                                    $previousStatus,
                                    $statusTo,
                                    $nextActionAt,
                                );
                            } catch (ValidationException $exception) {
                                self::notifyValidationFailure($exception);

                                throw $exception;
                            }
                        }),

                    DeleteAction::make()
                        ->databaseTransaction(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->databaseTransaction()
                        ->using(function ($records): void {
                            foreach ($records as $record) {
                                if (! $record->delete()) {
                                    throw new RuntimeException('Bulk application deletion was cancelled.');
                                }
                            }
                        }),
                ]),
            ]);
    }

    private static function canRegisterInterview(JobApplication $record): bool
    {
        return in_array($record->status, [
            ApplicationStatus::Pending,
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ], true);
    }

    private static function canRegisterTechnicalAssessment(JobApplication $record): bool
    {
        return in_array($record->status, [
            ApplicationStatus::Pending,
            ApplicationStatus::Sent,
            ApplicationStatus::Responded,
            ApplicationStatus::Interview,
            ApplicationStatus::TechnicalTest,
            ApplicationStatus::WaitingFeedback,
        ], true);
    }

    private static function notifyValidationFailure(ValidationException $exception): void
    {
        Notification::make()
            ->danger()
            ->title(collect($exception->errors())->flatten()->unique()->implode(' '))
            ->persistent()
            ->send();
    }

    private static function createAndAttachContact(
        JobApplication $record,
        array $data,
    ): int {
        return DB::transaction(function () use ($record, $data): int {
            $contact = Contact::query()->create([
                'name' => $data['name'] ?? null,
                'organization' => $data['organization'] ?? null,
                'url' => $data['url'] ?? null,
                'email' => $data['email'] ?? null,
            ]);

            $applicationContact = new JobApplicationContact([
                'role' => $data['role'] ?? null,
                'source' => $data['source'] ?? null,
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'context' => $data['context'] ?? null,
            ]);

            $applicationContact->job_application_id = $record->getKey();
            $applicationContact->contact_id = $contact->getKey();
            $applicationContact->save();

            return (int) $contact->getKey();
        });
    }

    private static function createApplicationEvent(
        JobApplication $record,
        JobApplicationEventType $type,
        string $title,
        ?string $body,
        ApplicationStatus|string|null $statusFrom,
        ApplicationStatus|string|null $statusTo,
        $nextActionAt = null,
        int|string|null $contactId = null,
        bool $fallbackToPrimaryContact = true,
        ?CommunicationChannel $communicationChannel = null,
    ): void {
        $contactId ??= $fallbackToPrimaryContact
            ? self::primaryContactId($record)
            : null;

        if ($contactId !== null && ! JobApplicationContact::query()
            ->where('job_application_id', $record->getKey())
            ->where('contact_id', $contactId)
            ->exists()) {
            throw ValidationException::withMessages([
                'contact_id' => __('contacts.validation.not_attached_to_application'),
            ]);
        }

        $occurredAt = now();

        if ($record->created_at !== null && $occurredAt->copy()->startOfDay()->lt($record->created_at->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'occurred_at' => __('job-application-events.validation.occurred_at_min_date'),
            ]);
        }

        $event = $record->events()->make([
            'type' => $type->value,
            'communication_channel' => $communicationChannel?->value,
            'occurred_at' => $occurredAt,
            'title' => $title,
            'body' => $body,
            'contact_id' => $contactId,
            'status_from' => self::statusValue($statusFrom),
            'status_to' => self::statusValue($statusTo),
            'next_action_at' => $nextActionAt,
        ]);

        $event->saveQuietly();
    }

    private static function canUpdateCommunicationFollowUp(
        JobApplication $record,
        Get $get,
    ): bool {
        $value = $get('occurred_at');

        try {
            $occurredAt = filled($value) ? Carbon::parse($value) : now();
        } catch (InvalidFormatException) {
            return false;
        }

        return app(ApplicationCommunicationService::class)->canUpdateFollowUp(
            $record,
            $occurredAt,
        );
    }

    private static function primaryContactId(JobApplication $record): ?int
    {
        $contactId = $record->contacts()
            ->wherePivot('is_primary', true)
            ->value('contacts.id');

        return $contactId !== null
            ? (int) $contactId
            : null;
    }

    private static function eventBody(?string $mainText, ?string $notes = null): ?string
    {
        $mainText = trim((string) $mainText);
        $notes = trim((string) $notes);

        if ($mainText === '') {
            return $notes !== '' ? $notes : null;
        }

        return $notes === ''
            ? $mainText
            : "{$mainText}\n\n{$notes}";
    }

    private static function statusValue(ApplicationStatus|string|null $status): ?string
    {
        if ($status instanceof ApplicationStatus) {
            return $status->value;
        }

        if ($status === null || $status === '') {
            return null;
        }

        return $status;
    }
}
