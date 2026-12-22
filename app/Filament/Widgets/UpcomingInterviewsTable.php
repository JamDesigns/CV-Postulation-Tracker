<?php

namespace App\Filament\Widgets;

use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\JobApplications\JobApplicationResource;
use App\Models\Interview;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class UpcomingInterviewsTable extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('dashboard.widgets.upcoming_interviews.heading'))
            ->emptyStateHeading(__('dashboard.widgets.upcoming_interviews.empty'))
            ->query(
                Interview::query()
                    ->with('jobApplication.company')
                    ->upcoming()
            )
            ->defaultSort(
                fn (Builder $query): Builder => $query
                    ->orderByRaw('COALESCE(interview_at, deadline_at) ASC')
                    ->orderBy('id', 'asc'),
            )
            ->recordUrl(
                fn (Interview $record): ?string => $record->jobApplication
                    ? JobApplicationResource::getUrl(
                        'view',
                        ['record' => $record->jobApplication],
                    )
                    : null,
            )
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('jobApplication.job_title')
                    ->label(__('dashboard.widgets.upcoming_interviews.application'))
                    ->searchable()
                    ->limit(35),

                TextColumn::make('jobApplication.company.name')
                    ->label(__('dashboard.widgets.upcoming_interviews.company'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('scheduling_type')
                    ->label(__('interviews.fields.scheduling_type'))
                    ->formatStateUsing(fn (InterviewSchedulingType|string|null $state): ?string => $state instanceof InterviewSchedulingType
                            ? $state->label()
                            : InterviewSchedulingType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->placeholder('-'),

                TextColumn::make('planning_date')
                    ->label(__('dashboard.widgets.upcoming_interviews.planning_date'))
                    ->state(
                        fn (Interview $record): ?Carbon => $record->getPlanningDate(),
                    )
                    ->dateTime('d/m/Y H:i')
                    ->sortable(
                        query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                            'COALESCE(interview_at, deadline_at) '
                            .($direction === 'desc' ? 'DESC' : 'ASC'),
                        ),
                    )
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('interview_type')
                    ->label(__('dashboard.widgets.upcoming_interviews.type'))
                    ->formatStateUsing(fn (InterviewType|string|null $state): ?string => $state instanceof InterviewType
                            ? $state->label()
                            : InterviewType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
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
                    ->placeholder('-'),

                TextColumn::make('people')
                    ->label(__('dashboard.widgets.upcoming_interviews.people'))
                    ->limit(40)
                    ->wrap()
                    ->toggleable(),
            ]);
    }
}
