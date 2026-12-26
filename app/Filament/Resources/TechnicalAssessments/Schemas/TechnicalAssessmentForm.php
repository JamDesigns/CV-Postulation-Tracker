<?php

namespace App\Filament\Resources\TechnicalAssessments\Schemas;

use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentType;
use App\Models\TechnicalAssessment;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class TechnicalAssessmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components(self::components());
    }

    public static function components(bool $includeJobApplicationSelect = true): array
    {
        return [
            Tabs::make(__('technical-assessments.sections.form'))
                ->tabs([
                    Tabs\Tab::make(__('technical-assessments.sections.main'))
                        ->schema([
                            ...($includeJobApplicationSelect ? [
                                Select::make('job_application_id')
                                    ->label(__('technical-assessments.fields.job_application_id'))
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
                                    ->autofocus()
                                    ->required()
                                    ->disabled(
                                        fn (?TechnicalAssessment $record): bool => $record !== null,
                                    )
                                    ->dehydrated(
                                        fn (?TechnicalAssessment $record): bool => $record === null,
                                    )
                                    ->columnSpanFull(),
                            ] : []),

                            Select::make('test_type')
                                ->label(__('technical-assessments.fields.test_type'))
                                ->options(TechnicalAssessmentType::options())
                                ->required()
                                ->disabled(
                                    fn (?TechnicalAssessment $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (?TechnicalAssessment $record): bool => $record === null,
                                )
                                ->live()
                                ->afterStateUpdated(function (Set $set): void {
                                    $set('modality', null);
                                    $set('scheduled_at', null);
                                    $set('deadline_at', null);
                                }),

                            Select::make('modality')
                                ->label(__('technical-assessments.fields.modality'))
                                ->options(TechnicalAssessmentModality::options())
                                ->required(
                                    fn (Get $get, ?TechnicalAssessment $record): bool => self::hasTestType(
                                        $get('test_type'),
                                        TechnicalAssessmentType::Live,
                                    ) && (
                                        $record === null
                                        || $record->modality !== null
                                    ),
                                )
                                ->visible(
                                    fn (Get $get): bool => self::hasTestType(
                                        $get('test_type'),
                                        TechnicalAssessmentType::Live,
                                    ),
                                )
                                ->dehydrated(
                                    fn (Get $get, ?TechnicalAssessment $record): bool => self::hasTestType(
                                        $get('test_type'),
                                        TechnicalAssessmentType::Live,
                                    ) && (
                                        $record === null
                                        || $record->modality !== null
                                        || filled($get('modality'))
                                    ),
                                ),

                            Select::make('direction')
                                ->label(__('technical-assessments.fields.direction'))
                                ->options(TechnicalAssessmentDirection::options())
                                ->default(TechnicalAssessmentDirection::Received->value)
                                ->required(),
                        ])
                        ->columns(2),

                    Tabs\Tab::make(__('technical-assessments.sections.dates'))
                        ->schema([
                            DateTimePicker::make('received_at')
                                ->label(__('technical-assessments.fields.received_at'))
                                ->helperText(
                                    fn (?TechnicalAssessment $record): ?string => $record === null
                                        ? __('technical-assessments.helpers.received_at')
                                        : null,
                                )
                                ->maxDate(fn () => now())
                                ->seconds(false)
                                ->disabled(
                                    fn (?TechnicalAssessment $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (?TechnicalAssessment $record): bool => $record === null,
                                ),

                            DateTimePicker::make('scheduled_at')
                                ->label(__('technical-assessments.fields.scheduled_at'))
                                ->seconds(false)
                                ->visible(
                                    fn (Get $get): bool => self::hasTestType(
                                        $get('test_type'),
                                        TechnicalAssessmentType::Live,
                                    ),
                                )
                                ->disabled(
                                    fn (?TechnicalAssessment $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (Get $get, ?TechnicalAssessment $record): bool => $record === null
                                        && self::hasTestType(
                                            $get('test_type'),
                                            TechnicalAssessmentType::Live,
                                        ),
                                ),

                            DateTimePicker::make('deadline_at')
                                ->label(__('technical-assessments.fields.deadline_at'))
                                ->seconds(false)
                                ->visible(
                                    fn (Get $get): bool => self::hasTestType(
                                        $get('test_type'),
                                        TechnicalAssessmentType::AtHome,
                                    ),
                                )
                                ->disabled(
                                    fn (?TechnicalAssessment $record): bool => $record !== null,
                                )
                                ->dehydrated(
                                    fn (Get $get, ?TechnicalAssessment $record): bool => $record === null
                                        && self::hasTestType(
                                            $get('test_type'),
                                            TechnicalAssessmentType::AtHome,
                                        ),
                                ),
                        ])
                        ->columns(2),

                    Tabs\Tab::make(__('technical-assessments.sections.documentation'))
                        ->schema([
                            TextInput::make('source_url')
                                ->label(__('technical-assessments.fields.source_url'))
                                ->url()
                                ->maxLength(2048),

                            TextInput::make('delivery_url')
                                ->label(__('technical-assessments.fields.delivery_url'))
                                ->url()
                                ->maxLength(2048),

                            Textarea::make('notes')
                                ->label(__('technical-assessments.fields.notes'))
                                ->rows(5)
                                ->extraAttributes([
                                    'style' => 'max-height: 12rem; overflow-y: auto;',
                                ])
                                ->autosize()
                                ->columnSpanFull(),
                        ])
                        ->columns(2),
                ])
                ->columnSpanFull(),
        ];
    }

    private static function hasTestType(
        TechnicalAssessmentType|string|null $value,
        TechnicalAssessmentType $type,
    ): bool {
        return $value === $type || $value === $type->value;
    }
}
