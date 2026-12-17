<?php

namespace App\Filament\Resources\JobApplications\Schemas;

use App\Enums\ApplicationRejectionReason;
use App\Enums\ApplicationStatus;
use App\Enums\BaseProfile;
use App\Enums\Currency;
use App\Enums\CvLanguage;
use App\Enums\SourceType;
use App\Enums\WorkMode;
use App\Filament\Resources\Companies\Schemas\CompanyForm;
use App\Models\CvVersion;
use App\Models\JobApplication;
use App\Models\TechnicalDossierVersion;
use App\Services\ApplicationTransitionService;
use App\Services\ExchangeRateService;
use App\Support\CurrencyFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

class JobApplicationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make(__('job-applications.sections.form'))
                    ->tabs([
                        Tabs\Tab::make(__('job-applications.sections.main'))
                            ->schema([
                                Select::make('company_id')
                                    ->label(__('companies.model_label'))
                                    ->relationship('company', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->createOptionForm(CompanyForm::components())
                                    ->autofocus()
                                    ->required(),

                                TextInput::make('job_title')
                                    ->label(__('job-applications.fields.job_title'))
                                    ->required()
                                    ->maxLength(255)
                                    ->rule(fn (Get $get, $record) => Rule::unique('job_applications', 'job_title')
                                        ->where(fn (Builder $query): Builder => $query
                                            ->where('company_id', $get('company_id'))
                                            ->when(
                                                filled($get('job_url')),
                                                fn (Builder $query): Builder => $query->where('job_url', $get('job_url')),
                                                fn (Builder $query): Builder => $query->whereNull('job_url'),
                                            ))
                                        ->ignore($record))
                                    ->validationMessages([
                                        'unique' => __('job-applications.validation.duplicate'),
                                    ]),

                                Select::make('status')
                                    ->label(__('job-applications.fields.status'))
                                    ->options(function (?JobApplication $record): array {
                                        if ($record === null) {
                                            return ApplicationStatus::activeOptions();
                                        }

                                        $currentStatus = $record->status;

                                        $options = [
                                            $currentStatus->value => $currentStatus->label(),
                                        ];

                                        $transitionService = app(ApplicationTransitionService::class);

                                        if ($transitionService->canReopen($currentStatus)) {
                                            return $options;
                                        }

                                        return $options + $transitionService
                                            ->transitionOptions($currentStatus);
                                    })
                                    ->default(ApplicationStatus::Pending->value)
                                    ->required()
                                    ->live(),

                                DatePicker::make('sent_at')
                                    ->label(__('job-applications.fields.sent_at'))
                                    ->live(),

                                Select::make('rejection_reason')
                                    ->label(__('job-applications.fields.rejection_reason'))
                                    ->options(ApplicationRejectionReason::options())
                                    ->required(
                                        fn (Get $get): bool => $get('status')
                                            === ApplicationStatus::Rejected->value,
                                    )
                                    ->visible(
                                        fn (Get $get): bool => $get('status')
                                            === ApplicationStatus::Rejected->value,
                                    )
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tabs\Tab::make(__('job-applications.sections.offer'))
                            ->schema([
                                TextInput::make('job_url')
                                    ->label(__('job-applications.fields.job_url'))
                                    ->url()
                                    ->columnSpanFull(),

                                Select::make('source')
                                    ->label(__('job-applications.fields.source'))
                                    ->options(SourceType::options())
                                    ->default(SourceType::Linkedin->value)
                                    ->required(),

                                Select::make('work_mode')
                                    ->label(__('job-applications.fields.work_mode'))
                                    ->options(WorkMode::options())
                                    ->default(WorkMode::Remote->value)
                                    ->required(),

                                TextInput::make('location')
                                    ->label(__('job-applications.fields.location'))
                                    ->maxLength(255),

                                Section::make(__('job-applications.fields.salary'))
                                    ->schema([
                                        Grid::make(5)
                                            ->schema([
                                                TextInput::make('salary_min')
                                                    ->label(__('job-applications.fields.minimum'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step(0.01)
                                                    ->live()
                                                    ->afterStateUpdated(function ($state, Set $set): void {
                                                        if (blank($state)) {
                                                            $set('salary_max', null);
                                                        }
                                                    }),

                                                TextInput::make('salary_max')
                                                    ->label(__('job-applications.fields.maximum'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step(0.01)
                                                    ->gte('salary_min')
                                                    ->validationMessages([
                                                        'gte' => __('job-applications.validation.salary_max_gte_min'),
                                                    ])
                                                    ->disabled(fn (Get $get): bool => blank($get('salary_min')))
                                                    ->dehydrated()
                                                    ->live(),

                                                Select::make('currency')
                                                    ->label(__('job-applications.fields.currency'))
                                                    ->options(Currency::options())
                                                    ->default(fn (): string => Currency::localForLocale()->value)
                                                    ->live(),

                                                Text::make(
                                                    fn (Get $get, ?JobApplication $record): string => self::salaryConversion(
                                                        $get,
                                                        $record,
                                                    ),
                                                )
                                                    ->visible(fn (Get $get): bool => self::shouldShowSalaryConversion($get))
                                                    ->color('gray')
                                                    ->extraAttributes([
                                                        'class' => 'block pt-0 lg:pt-8 text-sm',
                                                    ])
                                                    ->columnSpan(2),
                                            ]),
                                    ])
                                    ->columnSpanFull(),

                                Section::make(__('job-applications.fields.salary_expectation'))
                                    ->schema([
                                        Grid::make(5)
                                            ->schema([
                                                TextInput::make('salary_expectation_min')
                                                    ->label(__('job-applications.fields.minimum'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step(0.01)
                                                    ->live()
                                                    ->afterStateUpdated(function ($state, Set $set): void {
                                                        if (blank($state)) {
                                                            $set('salary_expectation_max', null);
                                                        }
                                                    }),

                                                TextInput::make('salary_expectation_max')
                                                    ->label(__('job-applications.fields.maximum'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step(0.01)
                                                    ->gte('salary_expectation_min')
                                                    ->validationMessages([
                                                        'gte' => __('job-applications.validation.salary_expectation_max_gte_min'),
                                                    ])
                                                    ->disabled(fn (Get $get): bool => blank($get('salary_expectation_min')))
                                                    ->dehydrated(),

                                                Select::make('salary_expectation_currency')
                                                    ->label(__('job-applications.fields.currency'))
                                                    ->options(Currency::options())
                                                    ->default(
                                                        fn (Get $get): string => $get('currency')
                                                            ?: Currency::localForLocale()->value,
                                                    ),
                                            ]),
                                    ])
                                    ->columnSpanFull(),

                                Textarea::make('main_stack')
                                    ->label(__('job-applications.fields.main_stack'))
                                    ->rows(3)
                                    ->autosize()
                                    ->extraAttributes([
                                        'style' => 'max-height: 7rem; overflow-y: auto;',
                                    ])
                                    ->columnSpanFull(),
                            ])
                            ->columns(3),

                        Tabs\Tab::make(__('job-applications.sections.snapshot'))
                            ->schema([
                                Section::make(__('job-applications.sections.offer_snapshot'))
                                    ->schema([
                                        Textarea::make('offer_snapshot')
                                            ->label(__('job-applications.fields.offer_snapshot'))
                                            ->rows(3)
                                            ->autosize()
                                            ->extraAttributes([
                                                'style' => 'max-height: 7rem; overflow-y: auto;',
                                            ])
                                            ->columnSpanFull(),
                                    ])
                                    ->columnSpanFull(),

                                Section::make(__('job-applications.sections.application_form_snapshot'))
                                    ->schema([
                                        Textarea::make('application_form_import')
                                            ->label(__('job-applications.fields.application_form_import'))
                                            ->helperText(__('job-applications.application_form_import.helper'))
                                            ->rows(3)
                                            ->extraAttributes([
                                                'style' => 'max-height: 7rem; overflow-y: auto;',
                                            ])
                                            ->autosize()
                                            ->dehydrated(false)
                                            ->afterContent(
                                                Action::make('importApplicationForm')
                                                    ->label(__('job-applications.actions.import_application_form'))
                                                    ->action(function (Get $schemaGet, Set $schemaSet): void {
                                                        $rawJson = trim((string) $schemaGet('application_form_import'));

                                                        try {
                                                            $items = json_decode(
                                                                $rawJson,
                                                                true,
                                                                512,
                                                                JSON_THROW_ON_ERROR,
                                                            );
                                                        } catch (\JsonException) {
                                                            Notification::make()
                                                                ->title(__('job-applications.application_form_import.invalid_json'))
                                                                ->danger()
                                                                ->send();

                                                            return;
                                                        }

                                                        if (! is_array($items) || ! array_is_list($items)) {
                                                            Notification::make()
                                                                ->title(__('job-applications.application_form_import.invalid_structure'))
                                                                ->danger()
                                                                ->send();

                                                            return;
                                                        }

                                                        $normalizedItems = [];

                                                        foreach ($items as $item) {
                                                            if (
                                                                ! is_array($item)
                                                                || ! array_key_exists('question', $item)
                                                                || ! array_key_exists('answer', $item)
                                                                || ! is_string($item['question'])
                                                                || ! is_string($item['answer'])
                                                            ) {
                                                                Notification::make()
                                                                    ->title(__('job-applications.application_form_import.invalid_structure'))
                                                                    ->danger()
                                                                    ->send();

                                                                return;
                                                            }

                                                            $normalizedItems[] = [
                                                                'question' => trim($item['question']),
                                                                'answer' => trim($item['answer']),
                                                            ];
                                                        }

                                                        $schemaSet('application_form_snapshot', $normalizedItems);
                                                        $schemaSet('application_form_import', null);

                                                        Notification::make()
                                                            ->title(__('job-applications.application_form_import.success'))
                                                            ->success()
                                                            ->send();
                                                    }),
                                            )
                                            ->columnSpanFull(),

                                        Repeater::make('application_form_snapshot')
                                            ->label(__('job-applications.fields.application_form_snapshot'))
                                            ->schema([
                                                Textarea::make('question')
                                                    ->label(__('job-applications.fields.application_form_question'))
                                                    ->rows(1)
                                                    ->autosize()
                                                    ->required()
                                                    ->extraAttributes([
                                                        'style' => 'max-height: 6rem; overflow-y: auto;',
                                                    ])
                                                    ->live(onBlur: true),

                                                Textarea::make('answer')
                                                    ->label(__('job-applications.fields.application_form_answer'))
                                                    ->rows(1)
                                                    ->autosize()
                                                    ->extraAttributes([
                                                        'style' => 'max-height: 6rem; overflow-y: auto;',
                                                    ])
                                                    ->required(),
                                            ])
                                            ->columns(2)
                                            ->defaultItems(0)
                                            ->collapsible()
                                            ->itemLabel(
                                                fn (array $state): ?string => filled($state['question'] ?? null)
                                                    ? $state['question']
                                                    : null,
                                            )
                                            ->addActionLabel(__('job-applications.actions.add_application_form_item'))
                                            ->columnSpanFull(),
                                    ])
                                    ->columnSpanFull(),
                            ]),

                        Tabs\Tab::make(__('job-applications.sections.candidate_materials'))
                            ->schema([
                                Select::make('cv_version_id')
                                    ->label(__('job-applications.fields.cv_version_id'))
                                    ->relationship('cvVersion', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->createOptionForm([
                                        Tabs::make(__('cv-versions.sections.form'))
                                            ->tabs([
                                                Tabs\Tab::make(__('cv-versions.sections.main'))
                                                    ->schema([
                                                        TextInput::make('name')
                                                            ->label(__('cv-versions.fields.name'))
                                                            ->required()
                                                            ->autofocus()
                                                            ->maxLength(255)
                                                            ->rule(Rule::unique('cv_versions', 'name'))
                                                            ->validationMessages([
                                                                'unique' => __('cv-versions.validation.name_unique'),
                                                            ])
                                                            ->columnSpanFull(),

                                                        Select::make('language')
                                                            ->label(__('cv-versions.fields.language'))
                                                            ->options(CvLanguage::options())
                                                            ->required()
                                                            ->default(CvLanguage::Spanish->value),

                                                        Select::make('base_profile')
                                                            ->label(__('cv-versions.fields.base_profile'))
                                                            ->options(BaseProfile::options())
                                                            ->required()
                                                            ->default(BaseProfile::FullStack->value),
                                                    ])
                                                    ->columns(2),

                                                Tabs\Tab::make(__('cv-versions.sections.files'))
                                                    ->schema([
                                                        FileUpload::make('pdf_path')
                                                            ->label(__('cv-versions.fields.pdf_path'))
                                                            ->extraAttributes(['class' => 'compact-file-upload'])
                                                            ->disk('local')
                                                            ->directory('cv-versions/pdf')
                                                            ->acceptedFileTypes(['application/pdf'])
                                                            ->downloadable()
                                                            ->openable(),

                                                        FileUpload::make('docx_path')
                                                            ->label(__('cv-versions.fields.docx_path'))
                                                            ->extraAttributes(['class' => 'compact-file-upload'])
                                                            ->disk('local')
                                                            ->directory('cv-versions/docx')
                                                            ->acceptedFileTypes([
                                                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                                                'application/zip',
                                                                'application/x-zip',
                                                                'application/x-zip-compressed',
                                                                'application/octet-stream',
                                                                '.docx',
                                                            ])
                                                            ->mimeTypeMap([
                                                                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                                            ])
                                                            ->rules(['extensions:docx'])
                                                            ->downloadable(),
                                                    ])
                                                    ->columns(2),

                                                Tabs\Tab::make(__('cv-versions.sections.adaptation'))
                                                    ->schema([
                                                        Textarea::make('highlighted_stack')
                                                            ->label(__('cv-versions.fields.highlighted_stack'))
                                                            ->rows(3)
                                                            ->extraAttributes([
                                                                'style' => 'max-height: 7rem; overflow-y: auto;',
                                                            ])
                                                            ->autosize(),

                                                        Textarea::make('highlighted_experience')
                                                            ->label(__('cv-versions.fields.highlighted_experience'))
                                                            ->rows(3)
                                                            ->extraAttributes([
                                                                'style' => 'max-height: 7rem; overflow-y: auto;',
                                                            ])
                                                            ->autosize(),

                                                        Textarea::make('adaptation_notes')
                                                            ->label(__('cv-versions.fields.adaptation_notes'))
                                                            ->rows(3)
                                                            ->extraAttributes([
                                                                'style' => 'max-height: 7rem; overflow-y: auto;',
                                                            ])
                                                            ->autosize()
                                                            ->columnSpanFull(),
                                                    ])
                                                    ->columns(2),
                                            ])
                                            ->columnSpanFull(),
                                    ])
                                    ->createOptionUsing(function (Select $component, array $data, Schema $schema) {
                                        $record = $component->getRelationship()->newModelInstance();

                                        $record->fill($data);
                                        $record->save();

                                        $schema->model($record)->saveRelationships();

                                        return $record->getKey();
                                    })
                                    ->createOptionAction(fn (Action $action): Action => $action
                                        ->label(__('cv-versions.actions.create'))
                                        ->modalHeading(__('cv-versions.actions.create')))
                                    ->required(fn (Get $get): bool => filled($get('sent_at')) || in_array(
                                        ApplicationStatus::tryFrom((string) $get('status')),
                                        [
                                            ApplicationStatus::Sent,
                                            ApplicationStatus::Responded,
                                            ApplicationStatus::Interview,
                                            ApplicationStatus::TechnicalTest,
                                            ApplicationStatus::WaitingFeedback,
                                            ApplicationStatus::Hired,
                                        ],
                                        true,
                                    ))
                                    ->live(),

                                Grid::make(1)
                                    ->schema([
                                        Toggle::make('dossier_sent')
                                            ->label(__('job-applications.fields.dossier_sent'))
                                            ->default(false)
                                            ->live()
                                            ->disabled(fn (Get $get): bool => $get('cv_version_id') === null || $get('cv_version_id') === ''),

                                        Text::make(fn (Get $get, $record = null): string => self::technicalDossierVersionPreviewLabel(
                                            $get('cv_version_id'),
                                            $record,
                                        ))
                                            ->color('gray')
                                            ->visible(fn (Get $get): bool => (bool) $get('dossier_sent')),
                                    ])
                                    ->columnSpan(1),

                                Textarea::make('adaptation_summary')
                                    ->label(__('job-applications.fields.adaptation_summary'))
                                    ->rows(3)
                                    ->extraAttributes([
                                        'style' => 'max-height: 7rem; overflow-y: auto;',
                                    ])
                                    ->autosize()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tabs\Tab::make(__('job-applications.sections.follow_up'))
                            ->schema([
                                DatePicker::make('next_action_at')
                                    ->label(__('job-applications.fields.next_action_at')),

                                Textarea::make('next_step')
                                    ->label(__('job-applications.fields.next_step'))
                                    ->rows(3)
                                    ->extraAttributes([
                                        'style' => 'max-height: 7rem; overflow-y: auto;',
                                    ])
                                    ->autosize()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    private static function technicalDossierVersionPreviewLabel(int|string|null $cvVersionId, $record = null): string
    {
        if (
            $record?->technicalDossierVersion
            && (string) $record->cv_version_id === (string) $cvVersionId
        ) {
            return self::technicalDossierVersionLabel($record->technicalDossierVersion);
        }

        return self::activeTechnicalDossierVersionLabelForCv($cvVersionId) ?? __('job-applications.fields.no_active_dossier_for_cv_language');
    }

    private static function activeTechnicalDossierVersionLabelForCv(int|string|null $cvVersionId): ?string
    {
        if ($cvVersionId === null || $cvVersionId === '') {
            return null;
        }

        $cvVersion = CvVersion::query()
            ->whereKey($cvVersionId)
            ->first();

        if (! $cvVersion) {
            return null;
        }

        $language = $cvVersion->language instanceof CvLanguage
            ? $cvVersion->language->value
            : (string) $cvVersion->language;

        $technicalDossierVersion = TechnicalDossierVersion::query()
            ->where('language', '=', $language, 'and')
            ->where('is_active', '=', true, 'and')
            ->orderBy('published_at', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if (! $technicalDossierVersion) {
            return null;
        }

        return self::technicalDossierVersionLabel($technicalDossierVersion);
    }

    private static function technicalDossierVersionLabel(TechnicalDossierVersion $technicalDossierVersion): string
    {
        return "{$technicalDossierVersion->name} {$technicalDossierVersion->version_label}";
    }

    private static function shouldShowSalaryConversion(Get $get): bool
    {
        $currency = Currency::tryFrom((string) $get('currency'));

        return filled($get('salary_min'))
            && $currency !== null
            && $currency !== Currency::localForLocale();
    }

    private static function salaryConversion(
        Get $get,
        ?JobApplication $jobApplication,
    ): string {
        $sourceCurrency = Currency::tryFrom((string) $get('currency'));
        $targetCurrency = Currency::localForLocale();

        if ($sourceCurrency === null) {
            return '';
        }

        $rate = app(ExchangeRateService::class)->rateFor(
            $jobApplication,
            $sourceCurrency,
            $targetCurrency,
        );

        if ($rate === null) {
            return __('job-applications.salary_conversion.rate_unavailable');
        }

        $salaryMin = CurrencyFormatter::format(
            (float) $get('salary_min') * $rate,
            $targetCurrency,
        );

        $salaryMax = filled($get('salary_max'))
            ? CurrencyFormatter::format(
                (float) $get('salary_max') * $rate,
                $targetCurrency,
            )
            : null;

        $amount = $salaryMax === null
            ? $salaryMin
            : "{$salaryMin} – {$salaryMax}";

        return __(
            'job-applications.salary_conversion.equivalent',
            ['amount' => $amount],
        );
    }
}
