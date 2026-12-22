<?php

namespace App\Filament\Resources\Interviews\RelationManagers;

use App\Enums\InterviewEventType;
use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Models\InterviewEvent;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class InterviewEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'history';

    public static function getTitle(
        Model $ownerRecord,
        string $pageClass,
    ): string {
        return __('interviews.sections.history');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('occurred_at')
                    ->label(__('interviews.fields.occurred_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader(),

                TextColumn::make('type')
                    ->label(__('interviews.history.fields.type'))
                    ->formatStateUsing(fn (InterviewEventType|string|null $state): ?string => $state instanceof InterviewEventType
                            ? $state->label()
                            : InterviewEventType::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewEventType|string|null $state): string => $state instanceof InterviewEventType
                            ? $state->color()
                            : InterviewEventType::tryFrom($state ?? '')?->color() ?? 'gray')
                    ->sortable(),

                TextColumn::make('status_from')
                    ->label(__('interviews.history.fields.status_from'))
                    ->formatStateUsing(fn (InterviewStatus|string|null $state): ?string => $state instanceof InterviewStatus
                            ? $state->label()
                            : InterviewStatus::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewStatus|string|null $state): string => $state instanceof InterviewStatus
                            ? $state->color()
                            : InterviewStatus::tryFrom($state ?? '')?->color() ?? 'gray')
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('status_to')
                    ->label(__('interviews.history.fields.status_to'))
                    ->formatStateUsing(fn (InterviewStatus|string|null $state): ?string => $state instanceof InterviewStatus
                            ? $state->label()
                            : InterviewStatus::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewStatus|string|null $state): string => $state instanceof InterviewStatus
                            ? $state->color()
                            : InterviewStatus::tryFrom($state ?? '')?->color() ?? 'gray')
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('result_from')
                    ->label(__('interviews.history.fields.result_from'))
                    ->formatStateUsing(fn (InterviewResult|string|null $state): ?string => $state instanceof InterviewResult
                            ? $state->label()
                            : InterviewResult::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewResult|string|null $state): string => $state instanceof InterviewResult
                            ? $state->color()
                            : InterviewResult::tryFrom($state ?? '')?->color() ?? 'info')
                    ->placeholder('-')
                    ->wrapHeader()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('result_to')
                    ->label(__('interviews.history.fields.result_to'))
                    ->formatStateUsing(fn (InterviewResult|string|null $state): ?string => $state instanceof InterviewResult
                            ? $state->label()
                            : InterviewResult::tryFrom($state ?? '')?->label() ?? $state)
                    ->badge()
                    ->color(fn (InterviewResult|string|null $state): string => $state instanceof InterviewResult
                            ? $state->color()
                            : InterviewResult::tryFrom($state ?? '')?->color() ?? 'info')
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('changes')
                    ->label(__('interviews.history.fields.changes'))
                    ->state(
                        fn (InterviewEvent $record): array => self::formatChanges($record->changes),
                    )
                    ->listWithLineBreaks()
                    ->wrap()
                    ->placeholder('-'),

                TextColumn::make('notes')
                    ->label(__('interviews.fields.notes'))
                    ->wrap()
                    ->placeholder('-'),

                TextColumn::make('created_at')
                    ->label(__('interviews.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('interviews.history.fields.type'))
                    ->options(InterviewEventType::options()),

                SelectFilter::make('status_to')
                    ->label(__('interviews.history.fields.status_to'))
                    ->options(InterviewStatus::options()),

                SelectFilter::make('result_to')
                    ->label(__('interviews.history.fields.result_to'))
                    ->options(InterviewResult::options()),
            ])
            ->defaultSort(
                fn (Builder $query): Builder => $query
                    ->orderBy('occurred_at', 'desc')
                    ->orderBy('id', 'desc'),
            )
            ->emptyStateHeading(
                __('interviews.history.empty'),
            )
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    private static function formatChanges(?array $changes): array
    {
        if (empty($changes)) {
            return [];
        }

        $formatted = [];

        foreach ($changes as $field => $change) {
            if (in_array($field, ['status', 'result'], true)) {
                continue;
            }

            if (! is_array($change)) {
                continue;
            }

            $labelKey = "interviews.fields.{$field}";
            $label = __($labelKey);

            if ($label === $labelKey) {
                $label = $field;
            }

            $previous = self::formatValue(
                $field,
                $change['old'] ?? null,
            );

            $current = self::formatValue(
                $field,
                $change['new'] ?? null,
            );

            $formatted[] = "{$label}: {$previous} → {$current}";
        }

        return $formatted;
    }

    private static function formatValue(
        string $field,
        mixed $value,
    ): string {
        if ($value === null || $value === '') {
            return '-';
        }

        if (! is_scalar($value)) {
            return json_encode(
                $value,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ) ?: '-';
        }

        $value = (string) $value;

        return match ($field) {
            'scheduling_type' => InterviewSchedulingType::tryFrom($value)?->label() ?? $value,

            'interview_type' => InterviewType::tryFrom($value)?->label() ?? $value,

            'interview_modality' => InterviewModality::tryFrom($value)?->label() ?? $value,

            'received_at',
            'interview_at',
            'deadline_at',
            'started_at',
            'finished_at',
            'result_communicated_at',
            'cancelled_at' => self::formatDate($value),

            default => $value,
        };
    }

    private static function formatDate(string $value): string
    {
        try {
            return Carbon::parse($value)->format('d/m/Y H:i');
        } catch (InvalidFormatException) {
            return $value;
        }
    }
}
