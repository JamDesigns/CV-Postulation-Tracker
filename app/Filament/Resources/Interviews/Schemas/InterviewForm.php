<?php

namespace App\Filament\Resources\Interviews\Schemas;

use App\Enums\InterviewModality;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewType;
use App\Models\Interview;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class InterviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components(self::components());
    }

    public static function components(bool $includeJobApplicationSelect = true): array
    {
        return [
            Tabs::make(__('interviews.sections.form'))
                ->tabs([
                    Tabs\Tab::make(__('interviews.sections.main'))
                        ->schema([
                            ...($includeJobApplicationSelect ? [
                                Select::make('job_application_id')
                                    ->label(__('interviews.fields.job_application_id'))
                                    ->relationship(
                                        'jobApplication',
                                        'job_title',
                                        modifyQueryUsing: fn (Builder $query): Builder => $query
                                            ->leftJoin(
                                                'companies',
                                                'companies.id',
                                                '=',
                                                'job_applications.company_id',
                                            )
                                            ->select('job_applications.*')
                                            ->with('company'),
                                    )
                                    ->getOptionLabelFromRecordUsing(
                                        fn ($record): string => "{$record->company?->name} - {$record->job_title}",
                                    )
                                    ->searchable([
                                        'companies.name',
                                        'job_applications.job_title',
                                    ])
                                    ->preload()
                                    ->required()
                                    ->disabled(
                                        fn (?Interview $record): bool => $record !== null,
                                    )
                                    ->dehydrated(
                                        fn (?Interview $record): bool => $record === null,
                                    )
                                    ->autofocus()
                                    ->columnSpan(2),
                            ] : []),

                            Select::make('scheduling_type')
                                ->label(__('interviews.fields.scheduling_type'))
                                ->options(InterviewSchedulingType::options())
                                ->default(InterviewSchedulingType::Scheduled->value)
                                ->required(
                                    fn (?Interview $record): bool => $record === null,
                                )
                                ->disabled(
                                    fn (?Interview $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (?Interview $record): bool => $record === null,
                                )
                                ->live()
                                ->afterStateUpdated(
                                    function (Set $set, $state): void {
                                        if ($state === InterviewSchedulingType::Scheduled->value) {
                                            $set('deadline_at', null);
                                        }

                                        if ($state === InterviewSchedulingType::Asynchronous->value) {
                                            $set('interview_at', null);
                                        }
                                    },
                                ),

                            Select::make('interview_type')
                                ->label(__('interviews.fields.interview_type'))
                                ->options(InterviewType::options())
                                ->default(InterviewType::Hr->value)
                                ->required(),

                            Select::make('interview_modality')
                                ->label(__('interviews.fields.interview_modality'))
                                ->options(InterviewModality::options())
                                ->required(
                                    fn (?Interview $record): bool => $record === null
                                        || filled($record->interview_modality),
                                ),

                            DateTimePicker::make('received_at')
                                ->label(__('interviews.fields.received_at'))
                                ->helperText(
                                    __('interviews.helpers.received_at'),
                                )
                                ->maxDate(fn () => now())
                                ->seconds(false)
                                ->disabled(
                                    fn (?Interview $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (?Interview $record): bool => $record === null,
                                ),

                            DateTimePicker::make('interview_at')
                                ->label(__('interviews.fields.interview_at'))
                                ->seconds(false)
                                ->visible(
                                    fn (Get $get): bool => self::hasSchedulingType(
                                        $get('scheduling_type'),
                                        InterviewSchedulingType::Scheduled,
                                    ),
                                )
                                ->required(
                                    fn (Get $get, ?Interview $record): bool => $record === null
                                        && self::hasSchedulingType(
                                            $get('scheduling_type'),
                                            InterviewSchedulingType::Scheduled,
                                        ),
                                )
                                ->disabled(
                                    fn (?Interview $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (Get $get, ?Interview $record): bool => $record === null
                                        && self::hasSchedulingType(
                                            $get('scheduling_type'),
                                            InterviewSchedulingType::Scheduled,
                                        ),
                                )
                                ->rules([
                                    fn (Get $get, $record, $livewire): Closure => function (
                                        string $attribute,
                                        $value,
                                        Closure $fail,
                                    ) use ($get, $record, $livewire): void {
                                        $jobApplicationId = $livewire instanceof RelationManager
                                            ? $livewire->getOwnerRecord()->getKey()
                                            : $get('job_application_id');

                                        $interviewType = $get('interview_type');

                                        if (
                                            blank($jobApplicationId)
                                            || blank($interviewType)
                                            || blank($value)
                                        ) {
                                            return;
                                        }

                                        $query = Interview::query()
                                            ->where('job_application_id', $jobApplicationId)
                                            ->where('interview_type', $interviewType)
                                            ->where(
                                                'interview_at',
                                                Carbon::parse($value)->format('Y-m-d H:i:s'),
                                            );

                                        if ($record !== null) {
                                            $query->whereKeyNot($record->getKey());
                                        }

                                        if ($query->exists()) {
                                            $fail(__('interviews.validation.duplicate'));
                                        }
                                    },
                                ]),

                            DateTimePicker::make('deadline_at')
                                ->label(__('interviews.fields.deadline_at'))
                                ->seconds(false)
                                ->visible(
                                    fn (Get $get): bool => self::hasSchedulingType(
                                        $get('scheduling_type'),
                                        InterviewSchedulingType::Asynchronous,
                                    ),
                                )
                                ->required(
                                    fn (Get $get, ?Interview $record): bool => $record === null
                                        && self::hasSchedulingType(
                                            $get('scheduling_type'),
                                            InterviewSchedulingType::Asynchronous,
                                        ),
                                )
                                ->disabled(
                                    fn (?Interview $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (Get $get, ?Interview $record): bool => $record === null
                                        && self::hasSchedulingType(
                                            $get('scheduling_type'),
                                            InterviewSchedulingType::Asynchronous,
                                        ),
                                ),

                            TextInput::make('platform')
                                ->label(__('interviews.fields.platform'))
                                ->maxLength(255),

                            TextInput::make('meeting_url')
                                ->label(__('interviews.fields.meeting_url'))
                                ->url()
                                ->columnSpan(2),
                        ])
                        ->columns(3),

                    Tabs\Tab::make(__('interviews.sections.preparation'))
                        ->schema([
                            Textarea::make('people')
                                ->label(__('interviews.fields.people'))
                                ->rows(3)
                                ->autosize()
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ]),

                            Textarea::make('expected_questions')
                                ->label(__('interviews.fields.expected_questions'))
                                ->rows(3)
                                ->autosize()
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ]),

                            Textarea::make('strengths_to_defend')
                                ->label(__('interviews.fields.strengths_to_defend'))
                                ->rows(3)
                                ->autosize()
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ]),

                            Textarea::make('risks_to_clarify')
                                ->label(__('interviews.fields.risks_to_clarify'))
                                ->rows(3)
                                ->autosize()
                                ->extraAttributes([
                                    'style' => 'max-height: 7rem; overflow-y: auto;',
                                ]),
                        ])
                        ->columns(2),

                    Tabs\Tab::make(__('interviews.sections.notes'))
                        ->schema([
                            Textarea::make('notes')
                                ->label(__('interviews.fields.notes'))
                                ->rows(4)
                                ->autosize()
                                ->extraAttributes([
                                    'style' => 'max-height: 10rem; overflow-y: auto;',
                                ])
                                ->columnSpanFull(),
                        ]),
                ])
                ->columnSpanFull(),
        ];
    }

    private static function hasSchedulingType(
        InterviewSchedulingType|string|null $value,
        InterviewSchedulingType $type,
    ): bool {
        return $value === $type || $value === $type->value;
    }
}
