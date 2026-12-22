<?php

namespace App\Filament\Resources\Interviews\Schemas;

use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Models\Interview;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;

class InterviewInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make(__('interviews.sections.details'))
                    ->tabs([
                        Tabs\Tab::make(__('interviews.sections.main'))
                            ->schema([
                                TextEntry::make('jobApplication.company.name')
                                    ->label(__('companies.model_label'))
                                    ->placeholder('-'),

                                TextEntry::make('jobApplication.job_title')
                                    ->label(__('job-applications.fields.job_title'))
                                    ->placeholder('-'),

                                TextEntry::make('scheduling_type')
                                    ->label(__('interviews.fields.scheduling_type'))
                                    ->formatStateUsing(fn (InterviewSchedulingType|string|null $state): ?string => $state instanceof InterviewSchedulingType
                                            ? $state->label()
                                            : InterviewSchedulingType::tryFrom($state ?? '')?->label() ?? $state)
                                    ->badge()
                                    ->placeholder('-'),

                                TextEntry::make('interview_type')
                                    ->label(__('interviews.fields.interview_type'))
                                    ->formatStateUsing(fn (InterviewType|string|null $state): ?string => $state instanceof InterviewType
                                            ? $state->label()
                                            : InterviewType::tryFrom($state ?? '')?->label() ?? $state)
                                    ->badge()
                                    ->placeholder('-'),

                                TextEntry::make('interview_modality')
                                    ->label(__('interviews.fields.interview_modality'))
                                    ->formatStateUsing(fn (InterviewModality|string|null $state): ?string => $state instanceof InterviewModality
                                            ? $state->label()
                                            : InterviewModality::tryFrom($state ?? '')?->label() ?? $state)
                                    ->badge()
                                    ->placeholder('-'),

                                TextEntry::make('status')
                                    ->label(__('interviews.fields.status'))
                                    ->formatStateUsing(fn (InterviewStatus|string|null $state): ?string => $state instanceof InterviewStatus
                                            ? $state->label()
                                            : InterviewStatus::tryFrom($state ?? '')?->label() ?? $state)
                                    ->badge()
                                    ->color(fn (InterviewStatus|string|null $state): string => $state instanceof InterviewStatus
                                            ? $state->color()
                                            : InterviewStatus::tryFrom($state ?? '')?->color() ?? 'gray')
                                    ->placeholder('-'),

                                TextEntry::make('received_at')
                                    ->label(__('interviews.fields.received_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),

                                TextEntry::make('interview_at')
                                    ->label(__('interviews.fields.interview_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->visible(
                                        fn (Interview $record): bool => $record->scheduling_type !== InterviewSchedulingType::Asynchronous
                                            || $record->interview_at !== null,
                                    )
                                    ->placeholder('-'),

                                TextEntry::make('deadline_at')
                                    ->label(__('interviews.fields.deadline_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->visible(
                                        fn (Interview $record): bool => $record->scheduling_type === InterviewSchedulingType::Asynchronous
                                            || $record->deadline_at !== null,
                                    )
                                    ->placeholder('-'),

                                TextEntry::make('platform')
                                    ->label(__('interviews.fields.platform'))
                                    ->placeholder('-'),

                                TextEntry::make('meeting_url')
                                    ->label(__('interviews.fields.meeting_url'))
                                    ->url(
                                        fn (Interview $record): ?string => $record->meeting_url,
                                        shouldOpenInNewTab: true,
                                    )
                                    ->placeholder('-')
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tabs\Tab::make(__('interviews.sections.preparation'))
                            ->schema([
                                TextEntry::make('people')
                                    ->label(__('interviews.fields.people'))
                                    ->placeholder('-')
                                    ->columnSpanFull(),

                                TextEntry::make('expected_questions')
                                    ->label(__('interviews.fields.expected_questions'))
                                    ->placeholder('-')
                                    ->columnSpanFull(),

                                TextEntry::make('strengths_to_defend')
                                    ->label(__('interviews.fields.strengths_to_defend'))
                                    ->placeholder('-')
                                    ->columnSpanFull(),

                                TextEntry::make('risks_to_clarify')
                                    ->label(__('interviews.fields.risks_to_clarify'))
                                    ->placeholder('-')
                                    ->columnSpanFull(),
                            ]),

                        Tabs\Tab::make(__('interviews.sections.lifecycle'))
                            ->schema([
                                TextEntry::make('started_at')
                                    ->label(__('interviews.fields.started_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),

                                TextEntry::make('finished_at')
                                    ->label(__('interviews.fields.finished_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),

                                TextEntry::make('result_communicated_at')
                                    ->label(__('interviews.fields.result_communicated_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),

                                TextEntry::make('cancelled_at')
                                    ->label(__('interviews.fields.cancelled_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),
                            ])
                            ->columns(2),

                        Tabs\Tab::make(__('interviews.sections.result'))
                            ->schema([
                                TextEntry::make('result')
                                    ->label(__('interviews.fields.result'))
                                    ->formatStateUsing(fn (InterviewResult|string|null $state): ?string => $state instanceof InterviewResult
                                            ? $state->label()
                                            : InterviewResult::tryFrom($state ?? '')?->label() ?? $state)
                                    ->badge()
                                    ->color(fn (InterviewResult|string|null $state): string => $state instanceof InterviewResult
                                            ? $state->color()
                                            : InterviewResult::tryFrom($state ?? '')?->color() ?? 'info')
                                    ->placeholder('-'),

                                TextEntry::make('notes')
                                    ->label(__('interviews.fields.notes'))
                                    ->placeholder('-')
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tabs\Tab::make(__('interviews.sections.metadata'))
                            ->schema([
                                TextEntry::make('created_at')
                                    ->label(__('interviews.fields.created_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),

                                TextEntry::make('updated_at')
                                    ->label(__('interviews.fields.updated_at'))
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('-'),
                            ])
                            ->columns(2),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
