<?php

namespace App\Filament\Resources\Interviews\Tables;

use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Filament\Resources\Interviews\Actions\InterviewLifecycleActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use RuntimeException;

class InterviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('jobApplication.company.name')
                    ->label(__('companies.model_label'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('jobApplication.job_title')
                    ->label(__('job-applications.fields.job_title'))
                    ->searchable()
                    ->wrap()
                    ->lineClamp(2)
                    ->limit(45),

                TextColumn::make('scheduling_type')
                    ->label(__('interviews.fields.scheduling_type'))
                    ->formatStateUsing(fn (InterviewSchedulingType|string|null $state): ?string => $state instanceof InterviewSchedulingType
                            ? $state->label()
                            : InterviewSchedulingType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable()
                    ->wrapHeader()
                    ->placeholder('-'),

                TextColumn::make('interview_at')
                    ->label(__('interviews.fields.interview_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader()
                    ->placeholder('-'),

                TextColumn::make('deadline_at')
                    ->label(__('interviews.fields.deadline_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader()
                    ->placeholder('-'),

                TextColumn::make('interview_type')
                    ->label(__('interviews.fields.interview_type'))
                    ->formatStateUsing(fn (InterviewType|string|null $state): ?string => $state instanceof InterviewType
                            ? $state->label()
                            : InterviewType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable(),

                TextColumn::make('interview_modality')
                    ->label(__('interviews.fields.interview_modality'))
                    ->formatStateUsing(fn (InterviewModality|string|null $state): ?string => $state instanceof InterviewModality
                            ? $state->label()
                            : InterviewModality::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->sortable()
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
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('result')
                    ->label(__('interviews.fields.result'))
                    ->formatStateUsing(fn (InterviewResult|string|null $state): ?string => $state instanceof InterviewResult
                            ? $state->label()
                            : InterviewResult::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewResult|string|null $state): string => $state instanceof InterviewResult
                            ? $state->color()
                            : InterviewResult::tryFrom($state ?? '')?->color() ?? 'info')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('received_at')
                    ->label(__('interviews.fields.received_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('started_at')
                    ->label(__('interviews.fields.started_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('finished_at')
                    ->label(__('interviews.fields.finished_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('result_communicated_at')
                    ->label(__('interviews.fields.result_communicated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cancelled_at')
                    ->label(__('interviews.fields.cancelled_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('platform')
                    ->label(__('interviews.fields.platform'))
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('interviews.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('interviews.fields.updated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('scheduling_type')
                    ->label(__('interviews.fields.scheduling_type'))
                    ->options(InterviewSchedulingType::options()),

                SelectFilter::make('interview_type')
                    ->label(__('interviews.fields.interview_type'))
                    ->options(InterviewType::options()),

                SelectFilter::make('interview_modality')
                    ->label(__('interviews.fields.interview_modality'))
                    ->options(InterviewModality::options()),

                SelectFilter::make('status')
                    ->label(__('interviews.fields.status'))
                    ->options(InterviewStatus::options()),

                SelectFilter::make('result')
                    ->label(__('interviews.fields.result'))
                    ->options(InterviewResult::options()),

                Filter::make('interview_at')
                    ->label(__('interviews.fields.interview_at'))
                    ->schema([
                        DatePicker::make('interview_from')
                            ->label(__('interviews.fields.interview_from')),

                        DatePicker::make('interview_until')
                            ->label(__('interviews.fields.interview_until')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['interview_from'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('interview_at', '>=', $date),
                            )
                            ->when(
                                $data['interview_until'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('interview_at', '<=', $date),
                            );
                    }),

                Filter::make('deadline_at')
                    ->label(__('interviews.fields.deadline_at'))
                    ->schema([
                        DatePicker::make('deadline_from')
                            ->label(__('interviews.fields.deadline_from')),

                        DatePicker::make('deadline_until')
                            ->label(__('interviews.fields.deadline_until')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['deadline_from'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('deadline_at', '>=', $date),
                            )
                            ->when(
                                $data['deadline_until'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('deadline_at', '<=', $date),
                            );
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),

                    ...InterviewLifecycleActions::make(),

                    DeleteAction::make()
                        ->databaseTransaction(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->databaseTransaction()
                        ->using(function (Collection|LazyCollection $records): void {
                            foreach ($records as $record) {
                                /** @var Model $record */
                                if (! $record->delete()) {
                                    throw new RuntimeException(
                                        'Bulk interview deletion was cancelled.',
                                    );
                                }
                            }
                        }),
                ]),
            ]);
    }
}
